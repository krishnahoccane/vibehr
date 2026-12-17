<?php

namespace App\Http\Controllers;

use App\Models\ApplicationStatusHistory;
use App\Models\FormEntry;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Services\FormWorkflowEngine;
use App\Services\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        WorkflowService::ensureSchema();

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
        $statusOptions = WorkflowService::allDistinctStageOptions();

        return view('applications.index', compact('applications', 'jobs', 'statusOptions'));
    }

    public function show(JobApplication $application): View
    {
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();
        $application->load(['jobPosting', 'assignee', 'statusHistories.actor']);
        $pipelineStages = $application->pipelineStages();
        $allowedTransitions = $application->allowedTransitions();
        $workflowEntry = FormEntry::with('form')->where('job_application_id', $application->id)->latest()->first();

        if ($workflowEntry) {
            $attachments = FormWorkflowEngine::resolveEntryAttachments($workflowEntry);
        } else {
            $attachments = [];
            $resumePath = (string) ($application->resume_path ?? '');
            $safeResume = FormWorkflowEngine::isSafeAttachmentPath($resumePath) ? $resumePath : '';
            $exists = $safeResume !== '' && Storage::disk('local')->exists($safeResume);
            $attachments[] = [
                'key' => 'resume',
                'label' => 'Resume / CV',
                'path' => $safeResume,
                'filename' => $safeResume !== '' ? basename($safeResume) : '',
                'exists' => $exists,
                'size_label' => '',
                'is_inline' => $safeResume !== '' && FormWorkflowEngine::isInlineViewableAttachment($safeResume),
                'is_image' => $safeResume !== '' && FormWorkflowEngine::isImageAttachment($safeResume),
                'required' => true,
            ];
        }

        return view('applications.show', compact('application', 'pipelineStages', 'allowedTransitions', 'workflowEntry', 'attachments'));
    }

    /**
     * Securely previews or downloads an attachment associated with a job application.
     */
    public function viewAttachment(Request $request, JobApplication $application, string $field = 'resume'): StreamedResponse|BinaryFileResponse
    {
        abort_unless(preg_match('/^[a-zA-Z0-9_\-]+$/', $field) === 1, 404);

        $path = '';
        if ($field === 'resume' && is_string($application->resume_path) && $application->resume_path !== '') {
            $path = $application->resume_path;
        }

        if ($path === '') {
            $workflowEntry = FormEntry::where('job_application_id', $application->id)->latest()->first();
            $data = is_array($workflowEntry?->data_json) ? $workflowEntry->data_json : [];
            $path = (string) ($data[$field] ?? '');
        }

        abort_unless(
            FormWorkflowEngine::isSafeAttachmentPath($path) && Storage::disk('local')->exists($path),
            404
        );

        $storageRoot = realpath(Storage::disk('local')->path(''));
        $absPath = realpath(Storage::disk('local')->path($path));
        abort_unless($storageRoot !== false && $absPath !== false && str_starts_with($absPath, $storageRoot . DIRECTORY_SEPARATOR), 404);

        if ($request->boolean('inline') && FormWorkflowEngine::isInlineViewableAttachment($path)) {
            return response()->file($absPath, [
                'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return Storage::disk('local')->download($path, basename($path));
    }

    /**
     * Enforces job-specific (or default) workflow transitions, logs timestamped audit trail, and emails candidate via SMTP.
     */
    public function transition(Request $request, JobApplication $application): RedirectResponse
    {
        WorkflowService::ensureSchema();
        $application->loadMissing('jobPosting');

        $data = $request->validate([
            'to_status' => ['required', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'interview_at' => ['nullable', 'date'],
            'interview_location' => ['nullable', 'string', 'max:180'],
            'visible_to_candidate' => ['nullable', 'boolean'],
        ]);

        $allowed = $application->allowedTransitions();
        $targetStage = null;
        foreach ($allowed as $candidateStage) {
            if (($candidateStage['key'] ?? '') === $data['to_status']) {
                $targetStage = $candidateStage;
                break;
            }
        }

        if (! $targetStage) {
            return back()->withErrors([
                'to_status' => sprintf(
                    'Workflow rule violation: cannot move from %s directly to %s in this job\'s workflow.',
                    $application->statusLabel(),
                    $application->stageLabelFor($data['to_status'])
                ),
            ]);
        }

        if (! empty($targetStage['requires_offer_approval'])
            && ! $request->user()->hasPermission('applications.approve_offer')) {
            abort(403, 'You do not have permission to approve offers or finalize hires.');
        }

        $previousStatus = (string) $application->status;
        $targetKey = (string) $targetStage['key'];
        $targetLabel = (string) $targetStage['label'];
        $targetDesc = (string) ($targetStage['description'] ?? '');

        DB::transaction(function () use ($application, $previousStatus, $targetStage, $targetKey, $targetDesc, $data, $request) {
            $updatePayload = ['status' => $targetKey];

            if (! empty($targetStage['requires_interview']) || ! empty($data['interview_at']) || ! empty($data['interview_location'])) {
                if (! empty($data['interview_at'])) {
                    $updatePayload['interview_at'] = $data['interview_at'];
                }
                if (! empty($data['interview_location'])) {
                    $updatePayload['interview_location'] = $data['interview_location'];
                }
            }

            $application->update($updatePayload);

            ApplicationStatusHistory::create([
                'job_application_id' => $application->id,
                'from_status' => $previousStatus,
                'to_status' => $targetKey,
                'notes' => ! empty($data['notes']) ? $data['notes'] : ($targetDesc !== '' ? $targetDesc : "Moved to {$targetStage['label']}."),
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
                . "has moved to: {$targetLabel}.\n\n"
                . (! empty($data['notes']) ? "Note from HR: {$data['notes']}\n\n" : '')
                . "Track your live status here: {$trackingUrl}\n",
                function ($message) use ($application, $targetLabel) {
                    $message->to($application->email)
                        ->subject("Application Update ({$application->tracking_code}): {$targetLabel}");
                }
            );
        } catch (\Throwable) {
            // Mail failures should not roll back a committed workflow transition.
        }

        return redirect()->route('admin.applications.show', $application)
            ->with('success', "Application moved to {$targetLabel}.");
    }
}
