<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationStatusHistory;
use App\Models\JobApplication;
use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $query = JobApplication::with(['jobPosting', 'assignee'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('job_id')) {
            $query->where('job_posting_id', $request->integer('job_id'));
        }

        if ($request->filled('search')) {
            $term = '%' . trim($request->string('search')->toString()) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'like', $term)
                  ->orWhere('email', 'like', $term)
                  ->orWhere('tracking_code', 'like', $term)
                  ->orWhere('mobile_number', 'like', $term);
            });
        }

        $applications = $query->paginate(20)->withQueryString();
        $jobs = JobPosting::orderBy('title')->get(['id', 'title', 'code']);
        $statuses = ApplicationStatus::cases();

        return view('applications.index', compact('applications', 'jobs', 'statuses'));
    }

    public function show(JobApplication $application): View
    {
        $application->load(['jobPosting', 'assignee', 'statusHistories.actor']);
        $allowedTransitions = $application->status->allowedTransitions();

        return view('applications.show', compact('application', 'allowedTransitions'));
    }

    /**
     * Enforces workflow transitions, logs timestamped audit trail, and emails candidate via SMTP.
     */
    public function transition(Request $request, JobApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'to_status' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'interview_at' => ['nullable', 'date'],
            'interview_location' => ['nullable', 'string', 'max:180'],
            'visible_to_candidate' => ['nullable', 'boolean'],
        ]);

        $targetStatus = ApplicationStatus::tryFrom($data['to_status']);
        if (! $targetStatus) {
            return back()->withErrors(['to_status' => 'Invalid target workflow status.']);
        }

        if (! $application->status->canTransitionTo($targetStatus)) {
            return back()->withErrors([
                'to_status' => sprintf(
                    'Workflow rule violation: cannot move from %s directly to %s.',
                    $application->status->label(),
                    $targetStatus->label()
                ),
            ]);
        }

        if (in_array($targetStatus, [ApplicationStatus::OFFER_EXTENDED, ApplicationStatus::HIRED], true)
            && ! $request->user()->hasPermission('applications.approve_offer')) {
            abort(403, 'You do not have permission to approve offers or finalize hires.');
        }

        $previousStatus = $application->status;

        DB::transaction(function () use ($application, $previousStatus, $targetStatus, $data, $request) {
            $updatePayload = ['status' => $targetStatus->value];

            if ($targetStatus === ApplicationStatus::INTERVIEW_SCHEDULED) {
                $updatePayload['interview_at'] = $data['interview_at'] ?? null;
                $updatePayload['interview_location'] = $data['interview_location'] ?? null;
            }

            $application->update($updatePayload);

            ApplicationStatusHistory::create([
                'job_application_id' => $application->id,
                'from_status' => $previousStatus->value,
                'to_status' => $targetStatus->value,
                'notes' => $data['notes'] ?? $targetStatus->description(),
                'visible_to_candidate' => (bool) ($data['visible_to_candidate'] ?? true),
                'changed_by' => $request->user()->id,
            ]);
        });

        // Notify candidate via configured SMTP server (non-blocking if SMTP not yet verified)
        try {
            $trackingUrl = route('careers.track', $application->tracking_code);
            Mail::raw(
                "Hello {$application->full_name},\n\n"
                . "Your application ({$application->tracking_code}) for {$application->jobPosting->title} "
                . "has moved to: {$targetStatus->label()}.\n\n"
                . (! empty($data['notes']) ? "Note from HR: {$data['notes']}\n\n" : '')
                . "Track your live status here: {$trackingUrl}\n",
                function ($message) use ($application, $targetStatus) {
                    $message->to($application->email)
                        ->subject("Application Update ({$application->tracking_code}): {$targetStatus->label()}");
                }
            );
        } catch (\Throwable) {
            // Mail failures should not roll back a committed workflow transition.
        }

        return redirect()->route('admin.applications.show', $application)
            ->with('success', "Application moved to {$targetStatus->label()}.");
    }
}
