<?php

namespace App\Http\Controllers;

use App\Models\HrmsForm;
use App\Models\JobPosting;
use App\Services\FormWorkflowEngine;
use App\Services\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

class JobController extends Controller
{
    public function index(Request $request): View
    {
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $query = JobPosting::with('applicationForm')->withCount('applications')->latest();

        if ($request->filled('status') && in_array($request->string('status')->toString(), ['active', 'inactive'], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $term = '%' . trim($request->string('search')->toString()) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                  ->orWhere('department', 'like', $term)
                  ->orWhere('code', 'like', $term);
            });
        }

        $jobs = $query->paginate(15)->withQueryString();

        return view('jobs.index', compact('jobs'));
    }

    public function create(): View
    {
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $availableForms = HrmsForm::where('status', 'active')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();
        $defaultFormId = $availableForms->firstWhere('slug', 'job-application')?->id;

        $job = new JobPosting([
            'use_default_workflow' => true,
            'application_form_id' => $defaultFormId,
        ]);
        $defaultWorkflow = WorkflowService::defaultWorkflow();
        $jobWorkflowStages = $defaultWorkflow;

        return view('jobs.create', compact('job', 'defaultWorkflow', 'jobWorkflowStages', 'availableForms'));
    }

    public function store(Request $request): RedirectResponse
    {
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $data = $this->validateJob($request);
        $workflowPayload = $this->extractWorkflowPayload($request);
        if ($workflowPayload instanceof RedirectResponse) {
            return $workflowPayload;
        }

        $code = 'JOB-' . now()->format('Y') . '-' . str_pad((string) (JobPosting::max('id') + 1), 3, '0', STR_PAD_LEFT);
        $slug = Str::slug($data['title']) . '-' . strtolower(Str::random(5));

        JobPosting::create([
            ...$data,
            ...$workflowPayload,
            'code' => $code,
            'slug' => $slug,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.jobs.index')
            ->with('success', "Job opening '{$data['title']}' published.");
    }

    public function edit(JobPosting $job): View
    {
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $availableForms = HrmsForm::where('status', 'active')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();
        $defaultWorkflow = WorkflowService::defaultWorkflow();
        $jobWorkflowStages = $job->usesCustomWorkflow()
            ? WorkflowService::normalizeStages($job->custom_workflow)
            : $defaultWorkflow;

        return view('jobs.create', compact('job', 'defaultWorkflow', 'jobWorkflowStages', 'availableForms'));
    }

    public function update(Request $request, JobPosting $job): RedirectResponse
    {
        WorkflowService::ensureSchema();
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $data = $this->validateJob($request);
        $workflowPayload = $this->extractWorkflowPayload($request);
        if ($workflowPayload instanceof RedirectResponse) {
            return $workflowPayload;
        }

        $job->update([
            ...$data,
            ...$workflowPayload,
        ]);

        return redirect()->route('admin.jobs.index')
            ->with('success', "Job '{$job->title}' updated.");
    }

    public function toggleStatus(JobPosting $job): RedirectResponse
    {
        $nextStatus = $job->status === 'active' ? 'inactive' : 'active';
        $job->update(['status' => $nextStatus]);

        return back()->with('success', "Job '{$job->title}' marked as {$nextStatus}.");
    }

    public function destroy(JobPosting $job): RedirectResponse
    {
        $title = $job->title;
        $job->delete();

        return redirect()->route('admin.jobs.index')
            ->with('success', "Job '{$title}' deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateJob(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'department' => ['required', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:120'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,internship'],
            'work_mode' => ['required', 'in:onsite,hybrid,remote'],
            'salary_range' => ['nullable', 'string', 'max:100'],
            'openings' => ['required', 'integer', 'min:1', 'max:200'],
            'summary' => ['required', 'string', 'max:600'],
            'description' => ['required', 'string'],
            'requirements' => ['required', 'string'],
            'status' => ['required', 'in:active,inactive'],
            'application_form_id' => ['nullable', 'integer', 'exists:hrms_forms,id'],
            'closes_at' => ['nullable', 'date'],
        ]);
    }

    /**
     * Parses use_default_workflow toggle and validates custom workflow stages if custom mode is selected.
     *
     * @return array<string, mixed>|RedirectResponse
     */
    private function extractWorkflowPayload(Request $request): array|RedirectResponse
    {
        $useDefault = $request->boolean('use_default_workflow', true);

        if ($useDefault) {
            return [
                'use_default_workflow' => true,
                'custom_workflow' => null,
            ];
        }

        $decoded = json_decode((string) $request->input('custom_workflow_json', '[]'), true);
        if (! is_array($decoded)) {
            return back()->withInput()->withErrors([
                'custom_workflow_json' => 'Please define valid custom workflow stages or enable Use Default Workflow.',
            ]);
        }

        try {
            $normalized = WorkflowService::validateAndNormalizeStages($decoded);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors([
                'custom_workflow_json' => $e->getMessage(),
            ]);
        }

        return [
            'use_default_workflow' => false,
            'custom_workflow' => $normalized,
        ];
    }
}
