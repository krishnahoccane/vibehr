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

    private const STANDARD_APPLY_FIELD_KEYS = [
        'full_name',
        'email',
        'mobile_number',
        'phone',
        'portfolio_url',
        'cover_letter',
        'job_title',
        'department',
        'tracking_code',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractExtraFormFields(?HrmsForm $form): array
    {
        if (! $form) {
            return [];
        }

        return array_values(array_filter($form->fields(), function ($field) {
            $key = strtolower(trim((string) ($field['key'] ?? '')));

            return $key !== '' && ! in_array($key, self::STANDARD_APPLY_FIELD_KEYS, true);
        }));
    }

    public function show(JobPosting $job): View
    {
        abort_unless($job->isActive(), 404);
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $firebaseConfig = Setting::firebasePublicConfig();
        $applicationForm = $job->resolvedApplicationForm();
        $extraFormFields = $this->extractExtraFormFields($applicationForm);

        return view('careers.apply', compact('job', 'firebaseConfig', 'applicationForm', 'extraFormFields'));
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
     * Submits a candidate application after verifying the Firebase Phone Auth OTP ID token
     * (or accepting a phone number that has already been verified).
     */
    public function apply(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($job->isActive(), 404);

        $otpRequired = Setting::getValue('firebase_otp_enabled', '1') === '1';

        $normalizedMobile = $this->normalizePhoneNumber(
            $request->input('mobile_number'),
            $request->input('country_code'),
            $request->input('local_mobile_number')
        );

        $request->merge(['mobile_number' => $normalizedMobile]);

        $alreadyVerified = $this->isMobileAlreadyVerified($request, $normalizedMobile);

        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();
        $appForm = $job->resolvedApplicationForm();
        $extraFormFields = $this->extractExtraFormFields($appForm);

        $rules = [
            'full_name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'max:160'],
            'country_code' => ['required', 'string', 'regex:/^\+\d{1,4}$/'],
            'local_mobile_number' => ['required', 'string', 'regex:/^[\d\s\-()]{6,15}$/'],
            'mobile_number' => ['required', 'string', 'regex:/^\+\d{7,16}$/'],
            'firebase_id_token' => [($otpRequired && ! $alreadyVerified) ? 'required' : 'nullable', 'string'],
            'portfolio_url' => ['required', 'url', 'max:255'],
            'resume' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'cover_letter' => ['nullable', 'string', 'max:2500'],
        ];

        $customMessages = [
            'country_code.required' => 'Please select a country ISD code.',
            'local_mobile_number.required' => 'Please enter your mobile number.',
            'local_mobile_number.regex' => 'Please enter a valid mobile number (6 to 15 digits).',
            'firebase_id_token.required' => 'Please verify your mobile number via OTP before submitting.',
            'resume.required' => 'Please upload your Resume / CV (PDF, DOC, or DOCX).',
            'portfolio_url.required' => 'Please enter your Portfolio or LinkedIn URL.',
        ];

        foreach ($extraFormFields as $field) {
            $key = (string) ($field['key'] ?? '');
            $label = (string) ($field['label'] ?? $key);
            $type = (string) ($field['type'] ?? 'text');
            $fieldRules = [! empty($field['required']) ? 'required' : 'nullable'];
            if ($type === 'email') {
                $fieldRules[] = 'email';
            } elseif ($type === 'url') {
                $fieldRules[] = 'url';
            } elseif ($type === 'number') {
                $fieldRules[] = 'numeric';
            } elseif ($type === 'date') {
                $fieldRules[] = 'date';
            } elseif ($type === 'file') {
                $allowedExt = FormWorkflowEngine::allowedFileExtensionsForField($field);
                $fieldRules[] = 'file';
                $fieldRules[] = 'mimes:' . implode(',', $allowedExt);
                $fieldRules[] = 'max:10240';
                $customMessages["custom_fields.{$key}.mimes"] = "{$label} must be an allowed file type (" . implode(', ', $allowedExt) . ').';
                $customMessages["custom_fields.{$key}.max"] = "{$label} may not be larger than 10 MB.";
            } else {
                $fieldRules[] = 'string';
                $fieldRules[] = 'max:2000';
            }
            $rules["custom_fields.{$key}"] = $fieldRules;
            $customMessages["custom_fields.{$key}.required"] = "Please complete {$label}.";
        }

        $data = $request->validate($rules, $customMessages);

        $firebaseUid = null;
        $verifiedMobile = $data['mobile_number'];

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

        if (JobApplication::where('job_posting_id', $job->id)->where('mobile_number', $verifiedMobile)->exists()) {
            return back()->withInput()->withErrors([
                'mobile_number' => 'An application for this role already exists with this verified mobile number.',
            ]);
        }

        $resumePath = $request->file('resume')->store('resumes', 'public');
        $jobWorkflow = WorkflowService::forJob($job);
        $initialStage = WorkflowService::initialStage($jobWorkflow);
        $initialStatusKey = (string) ($initialStage['key'] ?? 'applied');

        $application = DB::transaction(function () use ($job, $data, $verifiedMobile, $otpRequired, $alreadyVerified, $firebaseUid, $resumePath, $initialStatusKey) {
            $app = JobApplication::create([
                'tracking_code' => JobApplication::generateTrackingCode(),
                'job_posting_id' => $job->id,
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'mobile_number' => $verifiedMobile,
                'mobile_verified' => $otpRequired || $alreadyVerified,
                'firebase_uid' => $firebaseUid,
                'mobile_verified_at' => ($otpRequired || $alreadyVerified) ? now() : null,
                'experience_years' => 0,
                'current_company' => null,
                'expected_salary' => null,
                'portfolio_url' => $data['portfolio_url'],
                'resume_path' => $resumePath,
                'cover_letter' => $data['cover_letter'] ?? null,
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
                $rawCustom = is_array($data['custom_fields'] ?? null) ? $data['custom_fields'] : [];
                $submittedCustom = [];
                foreach ($extraFormFields as $ef) {
                    $efKey = (string) ($ef['key'] ?? '');
                    if ($efKey === '') {
                        continue;
                    }
                    if (($ef['type'] ?? '') === 'file') {
                        if ($request->hasFile("custom_fields.{$efKey}")) {
                            $submittedCustom[$efKey] = FormWorkflowEngine::storeUploadedFormFile(
                                $request->file("custom_fields.{$efKey}"),
                                $appForm->id
                            );
                        } else {
                            $submittedCustom[$efKey] = '';
                        }
                    } else {
                        $submittedCustom[$efKey] = $rawCustom[$efKey] ?? '';
                    }
                }
                $formPayload = array_merge($submittedCustom, [
                    'full_name' => $application->full_name,
                    'email' => $application->email,
                    'mobile_number' => $application->mobile_number,
                    'job_title' => $job->title,
                    'department' => $job->department,
                    'portfolio_url' => $application->portfolio_url,
                    'cover_letter' => $application->cover_letter ?? '',
                    'tracking_code' => $application->tracking_code,
                ]);

                $wfResult = FormWorkflowEngine::submitForm($appForm, $formPayload, [
                    'job_posting_id' => $job->id,
                    'job_application_id' => $application->id,
                    'submitter_name' => $application->full_name,
                    'submitter_email' => $application->email,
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
