<?php

namespace App\Http\Controllers;

use App\Models\ApplicationStatusHistory;
use App\Models\HrmsForm;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Services\FirebaseOtpService;
use App\Services\FormWorkflowEngine;
use App\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class CareerPortalController extends Controller
{
    public function __construct(private readonly FirebaseOtpService $firebaseOtp)
    {
    }

    public function index(): View
    {
        $jobs = JobPosting::active()
            ->withCount('applications')
            ->latest()
            ->get();

        $companyName = Setting::getValue('company_name', config('app.name'));

        return view('careers.index', compact('jobs', 'companyName'));
    }

    /**
     * Identifies the primary visible mobile/phone field key to pair with Country ISD + OTP widget, if present.
     *
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function resolveMobileFieldKey(array $fields): ?string
    {
        foreach ($fields as $field) {
            if (! empty($field['hidden'])) {
                continue;
            }
            $key = (string) ($field['key'] ?? '');
            $type = (string) ($field['type'] ?? 'text');
            if ($key !== '' && ($key === 'mobile_number' || $key === 'phone' || $type === 'phone')) {
                return $key;
            }
        }

        return null;
    }

    public function show(JobPosting $job, Request $request): View
    {
        abort_unless($job->isActive(), 404);
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $firebaseConfig = Setting::firebasePublicConfig();
        $applicationForm = $job->resolvedApplicationForm();
        $formFields = $applicationForm ? $applicationForm->fields() : [];
        $mobileFieldKey = $this->resolveMobileFieldKey($formFields);
        $formSettings = $applicationForm ? $applicationForm->submissionSettings() : [];
        $otpRequired = $mobileFieldKey !== null
            && ! empty($firebaseConfig['enabled'])
            && ! empty($formSettings['require_mobile_otp']);

        $prefill = $applicationForm
            ? FormWorkflowEngine::resolveQueryPrefillValues($applicationForm, $request, [
                'job_title' => $job->title,
                'department' => $job->department,
            ])
            : [];

        return view('careers.apply', compact(
            'job',
            'firebaseConfig',
            'applicationForm',
            'formFields',
            'mobileFieldKey',
            'otpRequired',
            'prefill'
        ));
    }

    /**
     * Normalizes country ISD code + local number (or raw E.164 phone) into strict E.164 format.
     */
    private function normalizePhoneNumber(?string $mobileNumber, ?string $countryCode = null, ?string $localNumber = null): string
    {
        $raw = trim((string) $mobileNumber);
        $code = preg_replace('/[^\d+]/', '', trim((string) $countryCode)) ?? '';
        $local = preg_replace('/\D+/', '', trim((string) $localNumber)) ?? '';

        if ($code !== '' && $local !== '') {
            if (! str_starts_with($code, '+')) {
                $code = '+' . ltrim($code, '+');
            }

            return $code . $local;
        }

        if ($raw === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        return $digits !== '' ? '+' . $digits : '';
    }

    /**
     * Checks whether a mobile number has already been verified in this session or a prior application.
     */
    private function isMobileAlreadyVerified(Request $request, string $mobileNumber): bool
    {
        if ($mobileNumber === '') {
            return false;
        }

        $sessionVerified = (array) $request->session()->get('verified_mobiles', []);
        if (in_array($mobileNumber, $sessionVerified, true)) {
            return true;
        }

        return JobApplication::where('mobile_number', $mobileNumber)
            ->where('mobile_verified', true)
            ->exists();
    }

    /**
     * AJAX endpoint to check whether a phone number is already verified so the UI can hide "Send OTP" and show "Verified".
     */
    public function checkMobile(Request $request): JsonResponse
    {
        $mobile = $this->normalizePhoneNumber(
            $request->input('mobile_number'),
            $request->input('country_code'),
            $request->input('local_mobile_number')
        );

        if ($mobile === '' || ! preg_match('/^\+\d{7,16}$/', $mobile)) {
            return response()->json([
                'verified' => false,
                'mobile_number' => $mobile,
            ]);
        }

        return response()->json([
            'verified' => $this->isMobileAlreadyVerified($request, $mobile),
            'mobile_number' => $mobile,
        ]);
    }

    /**
     * Submits a candidate application driven dynamically by the job's selected Job Application Form.
     */
    public function apply(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($job->isActive(), 404);

        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $appForm = $job->resolvedApplicationForm();
        $formFields = $appForm ? $appForm->fields() : [];
        $mobileFieldKey = $this->resolveMobileFieldKey($formFields);
        $formSettings = $appForm ? $appForm->submissionSettings() : [];
        $otpEnabledGlobal = Setting::getValue('firebase_otp_enabled', '1') === '1';
        $otpRequired = $mobileFieldKey !== null
            && $otpEnabledGlobal
            && ! empty($formSettings['require_mobile_otp']);

        $normalizedMobile = '';
        $alreadyVerified = false;
        if ($mobileFieldKey !== null) {
            $normalizedMobile = $this->normalizePhoneNumber(
                $request->input('mobile_number'),
                $request->input('country_code'),
                $request->input('local_mobile_number')
            );
            $request->merge(['mobile_number' => $normalizedMobile]);
            $alreadyVerified = $this->isMobileAlreadyVerified($request, $normalizedMobile);
        }

        $rules = [];
        $customMessages = [];

        foreach ($formFields as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $label = (string) ($field['label'] ?? $key);
            $type = (string) ($field['type'] ?? 'text');
            $isHidden = ! empty($field['hidden']);
            $isRequired = ! empty($field['required']);

            if ($isHidden) {
                $rules["fields.{$key}"] = ['nullable', 'string', 'max:2000'];
                continue;
            }

            if ($key === $mobileFieldKey) {
                $mobileReq = ($isRequired || $otpRequired) ? 'required' : 'nullable';
                $rules['country_code'] = [$mobileReq, 'string', 'regex:/^\+\d{1,4}$/'];
                $rules['local_mobile_number'] = [$mobileReq, 'string', 'regex:/^[\d\s\-()]{6,15}$/'];
                $rules['mobile_number'] = [$mobileReq, 'string', 'regex:/^\+\d{7,16}$/'];
                $rules['firebase_id_token'] = [($otpRequired && ! $alreadyVerified) ? 'required' : 'nullable', 'string'];

                $customMessages['country_code.required'] = 'Please select a country ISD code.';
                $customMessages['local_mobile_number.required'] = "Please enter your {$label}.";
                $customMessages['local_mobile_number.regex'] = "Please enter a valid {$label} (6 to 15 digits).";
                $customMessages['firebase_id_token.required'] = 'Please verify your mobile number via OTP before submitting.';
                continue;
            }

            $fieldRules = [$isRequired ? 'required' : 'nullable'];
            if ($type === 'email') {
                $fieldRules[] = 'email';
                $fieldRules[] = 'max:180';
            } elseif ($type === 'url') {
                $fieldRules[] = 'url';
                $fieldRules[] = 'max:500';
            } elseif ($type === 'number') {
                $fieldRules[] = 'numeric';
            } elseif ($type === 'date') {
                $fieldRules[] = 'date';
            } elseif ($type === 'file') {
                $allowedExt = FormWorkflowEngine::allowedFileExtensionsForField($field);
                $fieldRules[] = 'file';
                $fieldRules[] = 'mimes:' . implode(',', $allowedExt);
                $fieldRules[] = 'max:10240';
                $customMessages["fields.{$key}.mimes"] = "{$label} must be an allowed file type (" . implode(', ', $allowedExt) . ').';
                $customMessages["fields.{$key}.max"] = "{$label} may not be larger than 10 MB.";
            } else {
                $fieldRules[] = 'string';
                $fieldRules[] = 'max:2500';
            }

            $rules["fields.{$key}"] = $fieldRules;
            $customMessages["fields.{$key}.required"] = "Please complete {$label}.";
        }

        $data = $request->validate($rules, $customMessages);

        $firebaseUid = null;
        $verifiedMobile = $normalizedMobile;

        if ($otpRequired) {
            if ($alreadyVerified && empty($data['firebase_id_token'])) {
                $firebaseUid = JobApplication::where('mobile_number', $verifiedMobile)
                    ->where('mobile_verified', true)
                    ->whereNotNull('firebase_uid')
                    ->value('firebase_uid');
            } else {
                try {
                    $verified = $this->firebaseOtp->verifyIdToken(
                        (string) $data['firebase_id_token'],
                        $data['mobile_number']
                    );
                    $firebaseUid = $verified['uid'];
                    $verifiedMobile = $verified['phone_number'];
                } catch (Throwable $e) {
                    return back()->withInput()->withErrors([
                        'mobile_number' => $e->getMessage(),
                    ]);
                }
            }

            $sessionVerified = (array) $request->session()->get('verified_mobiles', []);
            if (! in_array($verifiedMobile, $sessionVerified, true)) {
                $sessionVerified[] = $verifiedMobile;
                $request->session()->put('verified_mobiles', $sessionVerified);
            }
        }

        if ($mobileFieldKey !== null && $verifiedMobile !== '' && JobApplication::where('job_posting_id', $job->id)->where('mobile_number', $verifiedMobile)->exists()) {
            return back()->withInput()->withErrors([
                'mobile_number' => 'An application for this role already exists with this mobile number.',
            ]);
        }

        $rawFields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
        $submittedFormValues = [];
        $firstFilePath = null;
        $resumePath = null;
        $firstEmail = '';
        $firstText = '';
        $firstPhone = $verifiedMobile;

        foreach ($formFields as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $type = (string) ($field['type'] ?? 'text');
            $isHidden = ! empty($field['hidden']);

            if ($key === $mobileFieldKey) {
                $submittedFormValues[$key] = $verifiedMobile;
                continue;
            }

            if ($type === 'file' && ! $isHidden) {
                if ($request->hasFile("fields.{$key}") && $appForm) {
                    $stored = FormWorkflowEngine::storeUploadedFormFile($request->file("fields.{$key}"), $appForm->id);
                    $submittedFormValues[$key] = $stored;
                    if ($firstFilePath === null) {
                        $firstFilePath = $stored;
                    }
                    if ($key === 'resume' && $resumePath === null) {
                        $resumePath = $stored;
                    }
                } else {
                    $submittedFormValues[$key] = '';
                }
            } else {
                $val = trim((string) ($rawFields[$key] ?? ''));
                $submittedFormValues[$key] = $val;
                if ($type === 'email' && $firstEmail === '' && $val !== '') {
                    $firstEmail = $val;
                }
                if ($type === 'text' && $firstText === '' && $val !== '' && ! $isHidden) {
                    $firstText = $val;
                }
                if ($type === 'phone' && $firstPhone === '' && $val !== '') {
                    $firstPhone = $val;
                }
            }
        }

        $applicantName = ($submittedFormValues['full_name'] ?? '') !== ''
            ? $submittedFormValues['full_name']
            : (($submittedFormValues['name'] ?? '') !== '' ? $submittedFormValues['name'] : ($firstText !== '' ? $firstText : 'Candidate'));
        $applicantEmail = ($submittedFormValues['email'] ?? '') !== '' ? $submittedFormValues['email'] : $firstEmail;
        $applicantMobile = $firstPhone !== '' ? $firstPhone : ('N/A-' . strtoupper(Str::random(6)));
        $applicantPortfolio = $submittedFormValues['portfolio_url'] ?? $submittedFormValues['linkedin_url'] ?? $submittedFormValues['website'] ?? null;
        $applicantCoverLetter = $submittedFormValues['cover_letter'] ?? $submittedFormValues['cover_note'] ?? null;
        $applicantResume = $resumePath ?? $firstFilePath;

        $jobWorkflow = WorkflowService::forJob($job);
        $initialStage = WorkflowService::initialStage($jobWorkflow);
        $initialStatusKey = (string) ($initialStage['key'] ?? 'applied');

        $application = DB::transaction(function () use (
            $job,
            $applicantName,
            $applicantEmail,
            $applicantMobile,
            $otpRequired,
            $alreadyVerified,
            $firebaseUid,
            $applicantPortfolio,
            $applicantResume,
            $applicantCoverLetter,
            $initialStatusKey
        ) {
            $app = JobApplication::create([
                'tracking_code' => JobApplication::generateTrackingCode(),
                'job_posting_id' => $job->id,
                'full_name' => Str::limit($applicantName, 140, ''),
                'email' => Str::limit($applicantEmail, 160, ''),
                'mobile_number' => Str::limit($applicantMobile, 24, ''),
                'mobile_verified' => $otpRequired || $alreadyVerified,
                'firebase_uid' => $firebaseUid,
                'mobile_verified_at' => ($otpRequired || $alreadyVerified) ? now() : null,
                'experience_years' => 0,
                'current_company' => null,
                'expected_salary' => null,
                'portfolio_url' => $applicantPortfolio ?: null,
                'resume_path' => $applicantResume,
                'cover_letter' => $applicantCoverLetter ?: null,
                'status' => $initialStatusKey,
            ]);

            ApplicationStatusHistory::create([
                'job_application_id' => $app->id,
                'from_status' => null,
                'to_status' => $initialStatusKey,
                'notes' => ($otpRequired || $alreadyVerified)
                    ? 'Application submitted with verified mobile number.'
                    : 'Application submitted via public careers portal.',
                'visible_to_candidate' => true,
            ]);

            return $app;
        });

        // Trigger post-submission Confirmations, Instant Notifications, and Multi-Step Workflow for the Job's Selected Application Form
        $confirmationMessage = "Application received. Your tracking ID is {$application->tracking_code}.";
        try {
            if ($appForm) {
                $formPayload = array_merge($submittedFormValues, [
                    'full_name' => $submittedFormValues['full_name'] ?? $application->full_name,
                    'email' => $submittedFormValues['email'] ?? $application->email,
                    'mobile_number' => $submittedFormValues['mobile_number'] ?? $application->mobile_number,
                    'job_title' => ($submittedFormValues['job_title'] ?? '') !== '' ? $submittedFormValues['job_title'] : $job->title,
                    'department' => ($submittedFormValues['department'] ?? '') !== '' ? $submittedFormValues['department'] : $job->department,
                    'tracking_code' => $application->tracking_code,
                ]);

                $wfResult = FormWorkflowEngine::submitForm($appForm, $formPayload, [
                    'job_posting_id' => $job->id,
                    'job_application_id' => $application->id,
                    'submitter_name' => $application->full_name,
                    'submitter_email' => $application->email ?: ($appForm->submitterEmail ?? ''),
                ]);

                $conf = $wfResult['confirmation'] ?? [];
                if (! empty($conf['message'])) {
                    $confirmationMessage = $conf['message'];
                }
                if (($conf['type'] ?? '') === 'redirect' && ! empty($conf['redirect_url']) && preg_match('#^https?://#i', (string) $conf['redirect_url'])) {
                    return redirect()->away((string) $conf['redirect_url']);
                }
            }
        } catch (Throwable) {
            // Do not roll back committed candidate application if workflow automation encounters a transient error.
        }

        return redirect()->route('careers.track', $application->tracking_code)
            ->with('success', $confirmationMessage);
    }

    public function trackForm(Request $request): View|RedirectResponse
    {
        if ($request->filled('code')) {
            return redirect()->route('careers.track', strtoupper(trim($request->string('code')->toString())));
        }

        return view('careers.track', ['application' => null]);
    }

    public function track(string $trackingCode): View|\Illuminate\Http\Response
    {
        $normalizedCode = strtoupper(trim($trackingCode));

        $application = JobApplication::with(['jobPosting', 'statusHistories' => function ($q) {
            $q->where('visible_to_candidate', true)->orderByDesc('created_at');
        }])->where('tracking_code', $normalizedCode)->first();

        if (! $application) {
            return response()->view('careers.track-not-found', [
                'enteredCode' => $normalizedCode,
            ], 404);
        }

        $stages = $application->pipelineStages();

        return view('careers.track', compact('application', 'stages'));
    }

    /**
     * Real-time status polling endpoint consumed by the candidate tracking page.
     */
    public function trackStatusJson(string $trackingCode): JsonResponse
    {
        WorkflowService::ensureSchema();

        $application = JobApplication::with(['jobPosting', 'statusHistories' => function ($q) {
            $q->where('visible_to_candidate', true)->orderByDesc('created_at');
        }])->where('tracking_code', strtoupper(trim($trackingCode)))->first();

        if (! $application) {
            return response()->json([
                'error' => 'Incorrect application tracking number.',
            ], 404);
        }

        return response()->json([
            'tracking_code' => $application->tracking_code,
            'candidate_name' => $application->full_name,
            'job_title' => $application->jobPosting->title,
            'status' => (string) $application->status,
            'status_label' => $application->statusLabel(),
            'status_description' => $application->statusDescription(),
            'step_index' => $application->stepIndex(),
            'interview_at' => $application->interview_at?->toIso8601String(),
            'interview_location' => $application->interview_location,
            'updated_at' => $application->updated_at->toIso8601String(),
            'timeline' => $application->statusHistories->map(fn ($h) => [
                'to_status' => $application->stageLabelFor($h->to_status),
                'notes' => $h->notes,
                'timestamp' => $h->created_at->format('M d, Y H:i'),
            ]),
        ]);
    }
}
