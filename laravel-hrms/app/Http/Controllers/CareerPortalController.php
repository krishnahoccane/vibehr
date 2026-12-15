<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationStatusHistory;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Services\FirebaseOtpService;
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

    public function show(JobPosting $job): View
    {
        abort_unless($job->isActive(), 404);
        $firebaseConfig = Setting::firebasePublicConfig();

        return view('careers.apply', compact('job', 'firebaseConfig'));
    }

    /**
     * Submits a candidate application after verifying the Firebase Phone Auth OTP ID token.
     */
    public function apply(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($job->isActive(), 404);

        $otpRequired = Setting::getValue('firebase_otp_enabled', '1') === '1';

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'max:160'],
            'mobile_number' => ['required', 'string', 'max:24'],
            'firebase_id_token' => [$otpRequired ? 'required' : 'nullable', 'string'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:50'],
            'current_company' => ['nullable', 'string', 'max:140'],
            'expected_salary' => ['nullable', 'string', 'max:80'],
            'portfolio_url' => ['nullable', 'url', 'max:255'],
            'cover_letter' => ['nullable', 'string', 'max:2500'],
            'resume' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
        ]);

        $firebaseUid = null;
        $verifiedMobile = $data['mobile_number'];

        if ($otpRequired) {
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

        if (JobApplication::where('job_posting_id', $job->id)->where('mobile_number', $verifiedMobile)->exists()) {
            return back()->withInput()->withErrors([
                'mobile_number' => 'An application for this role already exists with this verified mobile number.',
            ]);
        }

        $resumePath = $request->hasFile('resume')
            ? $request->file('resume')->store('resumes', 'public')
            : null;

        $application = DB::transaction(function () use ($job, $data, $verifiedMobile, $otpRequired, $firebaseUid, $resumePath) {
            $app = JobApplication::create([
                'tracking_code' => JobApplication::generateTrackingCode(),
                'job_posting_id' => $job->id,
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'mobile_number' => $verifiedMobile,
                'mobile_verified' => $otpRequired,
                'firebase_uid' => $firebaseUid,
                'mobile_verified_at' => $otpRequired ? now() : null,
                'experience_years' => $data['experience_years'],
                'current_company' => $data['current_company'] ?? null,
                'expected_salary' => $data['expected_salary'] ?? null,
                'portfolio_url' => $data['portfolio_url'] ?? null,
                'resume_path' => $resumePath,
                'cover_letter' => $data['cover_letter'] ?? null,
                'status' => ApplicationStatus::APPLIED->value,
            ]);

            ApplicationStatusHistory::create([
                'job_application_id' => $app->id,
                'from_status' => null,
                'to_status' => ApplicationStatus::APPLIED->value,
                'notes' => 'Application submitted and mobile number verified via OTP.',
                'visible_to_candidate' => true,
            ]);

            return $app;
        });

        return redirect()->route('careers.track', $application->tracking_code)
            ->with('success', "Application received. Your tracking ID is {$application->tracking_code}.");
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

        $stages = ApplicationStatus::pipelineStages();

        return view('careers.track', compact('application', 'stages'));
    }

    /**
     * Real-time status polling endpoint consumed by the candidate tracking page.
     */
    public function trackStatusJson(string $trackingCode): JsonResponse
    {
        $application = JobApplication::with(['jobPosting:id,title,department,location', 'statusHistories' => function ($q) {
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
            'status' => $application->status->value,
            'status_label' => $application->status->label(),
            'status_description' => $application->status->description(),
            'step_index' => $application->status->stepIndex(),
            'interview_at' => $application->interview_at?->toIso8601String(),
            'interview_location' => $application->interview_location,
            'updated_at' => $application->updated_at->toIso8601String(),
            'timeline' => $application->statusHistories->map(fn ($h) => [
                'to_status' => ApplicationStatus::from($h->to_status)->label(),
                'notes' => $h->notes,
                'timestamp' => $h->created_at->format('M d, Y H:i'),
            ]),
        ]);
    }
}
