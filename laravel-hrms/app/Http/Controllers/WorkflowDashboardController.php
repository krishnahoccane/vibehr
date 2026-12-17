<?php

namespace App\Http\Controllers;

use App\Models\FormEntry;
use App\Models\HrmsForm;
use App\Models\WorkflowActivityLog;
use App\Services\FormWorkflowEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkflowDashboardController extends Controller
{
    /**
     * Workflow Inbox: Pending Approval, User Input, and Form Submission tasks assigned to the current user/role.
     */
    public function inbox(Request $request): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        FormWorkflowEngine::processExpirations();

        $user = auth()->user();
        $forms = HrmsForm::orderBy('name')->get(['id', 'name', 'slug']);

        $query = FormEntry::with('form')
            ->whereIn('workflow_status', ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook'])
            ->latest('step_started_at');

        if ($request->filled('form_id')) {
            $query->where('form_id', (int) $request->query('form_id'));
        }
        if ($request->filled('step_type')) {
            $query->where('current_step_type', (string) $request->query('step_type'));
        }

        $entries = $query->get()->filter(fn (FormEntry $e) => $e->isAssignedTo($user))->values();

        return view('workflows.inbox', compact('entries', 'forms'));
    }

    /**
     * Submit Page: Publish active forms for workflow submissions.
     */
    public function submit(): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $forms = HrmsForm::where('status', 'active')
            ->withCount('entries')
            ->orderBy('name')
            ->get();

        return view('workflows.submit', compact('forms'));
    }

    /**
     * Status Page: Filterable table of all workflow entries with display configuration.
     */
    public function status(Request $request): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        FormWorkflowEngine::processExpirations();

        $forms = HrmsForm::orderBy('name')->get();
        $selectedForm = $request->filled('form_id') ? $forms->firstWhere('id', (int) $request->query('form_id')) : null;

        $query = FormEntry::with('form')->latest();

        if ($selectedForm) {
            $query->where('form_id', $selectedForm->id);
        }
        if ($request->filled('status')) {
            $query->where('workflow_status', (string) $request->query('status'));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->query('q'));
            $query->where(function ($sub) use ($q) {
                $sub->where('entry_code', 'like', "%{$q}%")
                    ->orWhere('submitter_name', 'like', "%{$q}%")
                    ->orWhere('submitter_email', 'like', "%{$q}%");
            });
        }

        $entries = $query->paginate(20)->withQueryString();

        $displayConfig = [
            'show_submitter' => $request->has('show_submitter')
                ? $request->boolean('show_submitter')
                : ($selectedForm?->dashboardDisplay()['show_submitter'] ?? true),
            'show_last_updated' => $request->has('show_last_updated')
                ? $request->boolean('show_last_updated')
                : ($selectedForm?->dashboardDisplay()['show_last_updated'] ?? true),
            'displayed_fields' => $selectedForm?->dashboardDisplay()['displayed_fields'] ?? [],
        ];

        return view('workflows.status', compact('entries', 'forms', 'selectedForm', 'displayConfig'));
    }

    /**
     * Activity Page: Complete chronological history across all workflow runs.
     */
    public function activity(Request $request): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $forms = HrmsForm::orderBy('name')->get(['id', 'name']);

        $query = WorkflowActivityLog::with(['entry.form'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->filled('event_type')) {
            $query->where('event_type', (string) $request->query('event_type'));
        }
        if ($request->filled('form_id')) {
            $formId = (int) $request->query('form_id');
            $query->whereHas('entry', fn ($q) => $q->where('form_id', $formId));
        }

        $logs = $query->paginate(30)->withQueryString();

        return view('workflows.activity', compact('logs', 'forms'));
    }

    /**
     * Reports Page: Workflow performance metrics, turnaround time, and approval ratios.
     */
    public function reports(): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $allEntries = FormEntry::with('form')->get();
        $total = $allEntries->count();
        $completed = $allEntries->where('workflow_status', 'completed')->count();
        $rejected = $allEntries->where('workflow_status', 'rejected')->count();
        $pending = $allEntries->whereIn('workflow_status', ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook', 'in_progress'])->count();
        $expired = $allEntries->where('workflow_status', 'expired')->count();

        $completedWithDuration = $allEntries->filter(fn (FormEntry $e) => $e->completed_at !== null);
        $avgHours = $completedWithDuration->count() > 0
            ? round($completedWithDuration->avg(fn (FormEntry $e) => $e->created_at->diffInMinutes($e->completed_at) / 60), 1)
            : 0.0;

        $approvalsCount = WorkflowActivityLog::where('event_type', 'approved')->count();
        $rejectionsCount = WorkflowActivityLog::where('event_type', 'rejected')->count();
        $emailsSent = WorkflowActivityLog::where('event_type', 'notification_sent')->count();
        $webhooksSent = WorkflowActivityLog::whereIn('event_type', ['webhook_sent', 'incoming_webhook_received', 'incoming_webhook_entry'])->count();

        $perForm = HrmsForm::withCount([
            'entries',
            'entries as completed_count' => fn ($q) => $q->where('workflow_status', 'completed'),
            'entries as pending_count' => fn ($q) => $q->whereIn('workflow_status', ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook', 'in_progress']),
            'entries as rejected_count' => fn ($q) => $q->where('workflow_status', 'rejected'),
        ])->orderByDesc('entries_count')->get();

        $bottlenecks = FormEntry::selectRaw('current_step_name, current_step_type, COUNT(*) as pending_total')
            ->whereIn('workflow_status', ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook'])
            ->whereNotNull('current_step_name')
            ->groupBy('current_step_name', 'current_step_type')
            ->orderByDesc('pending_total')
            ->limit(8)
            ->get();

        return view('workflows.reports', compact(
            'total',
            'completed',
            'rejected',
            'pending',
            'expired',
            'avgHours',
            'approvalsCount',
            'rejectionsCount',
            'emailsSent',
            'webhooksSent',
            'perForm',
            'bottlenecks'
        ));
    }

    /**
     * Workflow Details Page: Individual entry view, active step action panel, and full audit trail.
     */
    public function show(FormEntry $entry): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $entry->load(['form', 'activityLogs', 'jobPosting', 'jobApplication', 'parentEntry']);
        $currentStep = $entry->currentStepConfig();
        $canAct = $entry->isAssignedTo(auth()->user());
        $steps = $entry->form ? $entry->form->workflowSteps() : [];
        $attachments = FormWorkflowEngine::resolveEntryAttachments($entry);

        return view('workflows.show', compact('entry', 'currentStep', 'canAct', 'steps', 'attachments'));
    }

    public function actApproval(Request $request, FormEntry $entry): RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        abort_unless($entry->isAssignedTo(auth()->user()), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'comments' => ['nullable', 'string', 'max:2000'],
            'fields' => ['nullable', 'array'],
        ]);

        $step = $entry->currentStepConfig();
        if (! empty($step['require_comments']) && trim((string) ($data['comments'] ?? '')) === '') {
            return back()->withInput()->withErrors(['comments' => 'Reviewer comments are required for this approval step.']);
        }

        $entry->load('form');
        $editedFields = (array) ($data['fields'] ?? []);
        $fieldsByKey = collect($entry->form ? $entry->form->fields() : [])->keyBy('key');
        foreach ((array) ($step['editable_fields'] ?? []) as $ek) {
            $fDef = $fieldsByKey->get($ek);
            if ($fDef && ($fDef['type'] ?? '') === 'file') {
                if ($request->hasFile("fields.{$ek}")) {
                    $allowedExt = FormWorkflowEngine::allowedFileExtensionsForField($fDef);
                    $request->validate([
                        "fields.{$ek}" => ['file', 'mimes:' . implode(',', $allowedExt), 'max:10240'],
                    ]);
                    $editedFields[$ek] = FormWorkflowEngine::storeUploadedFormFile($request->file("fields.{$ek}"), (int) $entry->form_id);
                } else {
                    unset($editedFields[$ek]);
                }
            }
        }

        $res = FormWorkflowEngine::processApproval(
            $entry,
            $data['decision'],
            $data['comments'] ?? null,
            $editedFields,
            auth()->user()
        );

        if (! $res['ok']) {
            return back()->withErrors(['decision' => $res['message']]);
        }

        return redirect()->route('admin.workflows.show', $entry)->with('success', $res['message']);
    }

    public function actUserInput(Request $request, FormEntry $entry): RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        abort_unless($entry->isAssignedTo(auth()->user()), 403);

        $data = $request->validate([
            'fields' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:1500'],
        ]);

        $entry->load('form');
        $step = $entry->currentStepConfig();
        $editedFields = (array) ($data['fields'] ?? []);
        $fieldsByKey = collect($entry->form ? $entry->form->fields() : [])->keyBy('key');
        foreach ((array) ($step['editable_fields'] ?? []) as $ek) {
            $fDef = $fieldsByKey->get($ek);
            if ($fDef && ($fDef['type'] ?? '') === 'file') {
                if ($request->hasFile("fields.{$ek}")) {
                    $allowedExt = FormWorkflowEngine::allowedFileExtensionsForField($fDef);
                    $request->validate([
                        "fields.{$ek}" => ['file', 'mimes:' . implode(',', $allowedExt), 'max:10240'],
                    ]);
                    $editedFields[$ek] = FormWorkflowEngine::storeUploadedFormFile($request->file("fields.{$ek}"), (int) $entry->form_id);
                } else {
                    unset($editedFields[$ek]);
                }
            }
        }

        $res = FormWorkflowEngine::processUserInput(
            $entry,
            $editedFields,
            $data['note'] ?? null,
            auth()->user()
        );

        if (! $res['ok']) {
            return back()->withInput()->withErrors(['fields' => $res['message']]);
        }

        return redirect()->route('admin.workflows.show', $entry)->with('success', $res['message']);
    }

    /**
     * Securely serves or previews an uploaded form file stored on the private local disk to authorized workflow reviewers.
     */
    public function downloadFile(Request $request, FormEntry $entry, string $field): StreamedResponse|BinaryFileResponse
    {
        abort_unless(preg_match('/^[a-zA-Z0-9_\-]+$/', $field) === 1, 404);

        $entry->load(['form', 'jobApplication']);
        $data = is_array($entry->data_json) ? $entry->data_json : [];
        $path = (string) ($data[$field] ?? '');
        if ($path === '' && ($field === 'resume' || $field === 'cv') && is_string($entry->jobApplication?->resume_path)) {
            $path = (string) $entry->jobApplication->resume_path;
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
     * Allows an authenticated admin/reviewer to test or manually deliver a JSON payload to a paused Incoming Webhook step.
     */
    public function actIncomingWebhook(Request $request, FormEntry $entry): RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        abort_unless($entry->isAssignedTo(auth()->user()), 403);

        $data = $request->validate([
            'payload_json' => ['required', 'string', 'max:20000'],
        ]);

        $decoded = json_decode($data['payload_json'], true);
        if (! is_array($decoded)) {
            return back()->withInput()->withErrors(['payload_json' => 'Please enter a valid JSON object payload.']);
        }

        $res = FormWorkflowEngine::resumeIncomingWebhook($entry->load('form'), $decoded, 'application/json (Admin Simulator)', auth()->user());
        if (! $res['ok']) {
            $errMsg = (string) ($res['message'] ?? 'Unable to resume workflow.');
            if (! empty($res['errors'])) {
                $errMsg .= ' ' . implode(' ', array_values($res['errors']));
            }

            return back()->withInput()->withErrors(['payload_json' => $errMsg]);
        }

        return redirect()->route('admin.workflows.show', $entry)
            ->with('success', 'Incoming webhook payload applied (' . count($res['updated_fields'] ?? []) . ' fields updated) and workflow resumed.');
    }

    public function restart(FormEntry $entry): RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $entry->load('form');
        $entry->update([
            'workflow_status' => 'in_progress',
            'current_step_id' => null,
            'current_step_name' => null,
            'current_step_type' => null,
            'completed_at' => null,
        ]);

        FormWorkflowEngine::log($entry, 'workflow_restarted', 'Workflow restarted from Step 1 by administrator.', 'info', [], auth()->user());
        FormWorkflowEngine::advanceWorkflow($entry, null, auth()->user());

        return redirect()->route('admin.workflows.show', $entry)->with('success', 'Workflow restarted from Step 1.');
    }
}
