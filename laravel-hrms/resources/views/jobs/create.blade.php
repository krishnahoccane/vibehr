@extends('layouts.admin')
@section('title', ($job->exists ? 'Edit Job' : 'Create Job') . ' — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Jobs / ' . ($job->exists ? $job->code : 'Create'))

@php
    $useDefaultWorkflow = old(
        'use_default_workflow',
        $job->exists ? ($job->use_default_workflow ? '1' : '0') : '1'
    ) == '1';

    $oldCustomJson = old('custom_workflow_json');
    $initialJobStages = $jobWorkflowStages;
    if (is_string($oldCustomJson) && $oldCustomJson !== '') {
        $parsedOld = json_decode($oldCustomJson, true);
        if (is_array($parsedOld) && count($parsedOld) > 0) {
            $initialJobStages = $parsedOld;
        }
    }

    $selectedFormId = (string) old('application_form_id', $job->application_form_id ?? '');
    $formsMetaMap = [];
    foreach (($availableForms ?? collect()) as $af) {
        $wf = $af->workflowSettings();
        $formsMetaMap[(string) $af->id] = [
            'name' => $af->name,
            'description' => $af->description ?: 'Custom HRMS form',
            'fields' => count($af->fields()),
            'steps' => count($wf['steps'] ?? []),
            'confirmations' => count($af->confirmations()),
            'notifications' => count($af->notifications()),
            'edit_url' => route('admin.forms.edit', $af),
        ];
    }
@endphp

@section('content')
<div class="max-w-4xl">
    <h1 class="font-display text-2xl font-bold text-slate-900 mb-6">{{ $job->exists ? "Edit {$job->title}" : 'Create Job Opening' }}</h1>

    <form method="POST" action="{{ $job->exists ? route('admin.jobs.update', $job) : route('admin.jobs.store') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        @csrf
        @if($job->exists) @method('PUT') @endif

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Job Title</label>
            <input type="text" name="title" value="{{ old('title', $job->title) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Department</label>
                <input type="text" name="department" value="{{ old('department', $job->department) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Location</label>
                <input type="text" name="location" value="{{ old('location', $job->location) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Employment Type</label>
                <select name="employment_type" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    @foreach(['full_time' => 'Full Time', 'part_time' => 'Part Time', 'contract' => 'Contract', 'internship' => 'Internship'] as $val => $label)
                        <option value="{{ $val }}" {{ old('employment_type', $job->employment_type) === $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Work Mode</label>
                <select name="work_mode" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    @foreach(['hybrid' => 'Hybrid', 'onsite' => 'On-site', 'remote' => 'Remote'] as $val => $label)
                        <option value="{{ $val }}" {{ old('work_mode', $job->work_mode) === $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Openings</label>
                <input type="number" name="openings" min="1" value="{{ old('openings', $job->openings ?? 1) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    <option value="active" {{ old('status', $job->status ?? 'active') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ old('status', $job->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Salary Range (Optional)</label>
                <input type="text" name="salary_range" value="{{ old('salary_range', $job->salary_range) }}" placeholder="$95,000 - $125,000" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Closing Date (Optional)</label>
                <input type="date" name="closes_at" value="{{ old('closes_at', optional($job->closes_at)->format('Y-m-d')) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Short Summary</label>
            <textarea name="summary" rows="2" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('summary', $job->summary) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Role Description</label>
            <textarea name="description" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('description', $job->description) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Key Requirements</label>
            <textarea name="requirements" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('requirements', $job->requirements) }}</textarea>
        </div>

        {{-- Job Application Form Selection --}}
        <div class="pt-5 border-t border-slate-200 space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-base font-semibold text-slate-900">Job Application Form</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Choose which HRMS application form candidates fill out when applying for this job, including its custom fields, confirmations, notifications, and post-submission workflow.</p>
                </div>
                @if(auth()->user()->hasPermission('forms.view'))
                    <a href="{{ route('admin.forms.index') }}" class="text-xs font-medium hrms-accent-text hover:underline whitespace-nowrap">Manage Forms &rarr;</a>
                @endif
            </div>

            <div>
                <label for="job-application-form-select" class="block text-xs font-medium text-slate-700 mb-1">Select Application Form</label>
                <select id="job-application-form-select" name="application_form_id" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    <option value="">System Default (Standard Job Application Form)</option>
                    @foreach(($availableForms ?? collect()) as $af)
                        @php
                            $afFieldsCount = count($af->fields());
                            $afStepsCount = count($af->workflowSettings()['steps'] ?? []);
                        @endphp
                        <option value="{{ $af->id }}" {{ $selectedFormId === (string) $af->id ? 'selected' : '' }}>
                            {{ $af->name }} ({{ ucfirst(str_replace('_', ' ', $af->category)) }} · {{ $afFieldsCount }} fields · {{ $afStepsCount }} workflow steps)
                        </option>
                    @endforeach
                </select>
                @error('application_form_id')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div id="selected-form-summary-card" class="rounded-md border border-slate-200 bg-slate-50/70 px-4 py-3 text-xs text-slate-600 flex flex-wrap items-center justify-between gap-2">
                <div id="selected-form-summary-text">Using the system default Job Application Form.</div>
                <a id="selected-form-edit-link" href="{{ route('admin.forms.index') }}" class="hidden font-medium hrms-accent-text hover:underline whitespace-nowrap">Configure Selected Form &rarr;</a>
            </div>
        </div>

        {{-- Per-Job Application Workflow Configuration --}}
        <div class="pt-5 border-t border-slate-200 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="font-display text-base font-semibold text-slate-900">Application Workflow</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Use the company default workflow or disable it to design a custom hiring pipeline for this job posting.</p>
                </div>
                <label class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-md border border-slate-200 bg-slate-50 cursor-pointer select-none">
                    <input type="hidden" name="use_default_workflow" value="0">
                    <input type="checkbox" id="use-default-workflow-toggle" name="use_default_workflow" value="1" {{ $useDefaultWorkflow ? 'checked' : '' }} class="rounded border-slate-300 text-blue-700">
                    <span class="text-xs font-semibold text-slate-800">Use Default Workflow</span>
                </label>
            </div>

            {{-- Default Workflow Preview (shown when enabled) --}}
            <div id="default-workflow-preview-panel" class="{{ $useDefaultWorkflow ? '' : 'hidden' }} rounded-md border border-slate-200 bg-slate-50/70 p-4 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-medium text-slate-700">Inheriting Default Application Workflow</span>
                    @if(auth()->user()->hasPermission('settings.view'))
                        <a href="{{ route('admin.settings.index', ['tab' => 'workflow']) }}" class="text-xs font-medium hrms-accent-text hover:underline">Manage Default Workflow in Settings &rarr;</a>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @php
                        $defaultPipeline = array_values(array_filter($defaultWorkflow, fn ($s) => empty($s['is_negative'])));
                        $defaultExits = array_values(array_filter($defaultWorkflow, fn ($s) => ! empty($s['is_negative'])));
                    @endphp
                    @foreach($defaultPipeline as $idx => $stage)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border text-xs font-medium {{ ! empty($stage['is_terminal']) ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-slate-300 bg-white text-slate-800' }}">
                            <span class="font-mono text-[10px] opacity-60">0{{ $idx + 1 }}</span>
                            <span>{{ $stage['label'] }}</span>
                        </span>
                        @if($idx < count($defaultPipeline) - 1)
                            <span class="text-slate-400 text-xs">&rarr;</span>
                        @endif
                    @endforeach
                </div>
                @if(count($defaultExits) > 0)
                    <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-200/70">
                        <span class="text-[11px] text-slate-500">Exit outcomes:</span>
                        @foreach($defaultExits as $exitStage)
                            <span class="inline-flex items-center px-2 py-0.5 rounded border border-red-200 bg-red-50 text-red-700 text-[11px] font-medium">{{ $exitStage['label'] }}</span>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Custom Job Workflow Builder (shown when default toggle is disabled) --}}
            <div id="custom-workflow-editor-panel" class="{{ $useDefaultWorkflow ? 'hidden' : '' }} rounded-md border border-blue-200 bg-blue-50/20 p-4 space-y-3">
                <div>
                    <div class="text-xs font-semibold text-slate-900">Custom Workflow for This Job</div>
                    <p class="text-[11px] text-slate-500 mt-0.5">Add, rename, reorder, or remove stages. Only applications for this job posting will use this custom workflow.</p>
                </div>

                @include('partials.workflow-builder', [
                    'builderId' => 'job-workflow-builder',
                    'inputName' => 'custom_workflow_json',
                    'initialStages' => $initialJobStages,
                    'resetStages' => $defaultWorkflow,
                    'resetLabel' => 'Copy Stages from Default Workflow',
                ])
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
            <a href="{{ route('admin.jobs.index') }}" class="px-4 py-2 text-sm text-slate-600">Cancel</a>
            <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">
                {{ $job->exists ? 'Update Job' : 'Publish Job' }}
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    const toggle = document.getElementById('use-default-workflow-toggle');
    const defaultPanel = document.getElementById('default-workflow-preview-panel');
    const customPanel = document.getElementById('custom-workflow-editor-panel');
    if (!toggle || !defaultPanel || !customPanel) return;

    function syncPanels() {
        const useDefault = toggle.checked;
        defaultPanel.classList.toggle('hidden', !useDefault);
        customPanel.classList.toggle('hidden', useDefault);
        customPanel.querySelectorAll('input[required], select[required]').forEach(function (el) {
            el.disabled = useDefault;
        });
    }

    toggle.addEventListener('change', syncPanels);
    syncPanels();
})();

(function () {
    const select = document.getElementById('job-application-form-select');
    const summaryText = document.getElementById('selected-form-summary-text');
    const editLink = document.getElementById('selected-form-edit-link');
    const formsMap = @json($formsMetaMap);
    if (!select || !summaryText) return;

    function syncFormSummary() {
        const meta = formsMap[select.value];
        if (!meta) {
            summaryText.textContent = 'Using the system default Job Application Form with built-in candidate fields.';
            if (editLink) editLink.classList.add('hidden');
            return;
        }
        summaryText.textContent = meta.name + ' — ' + meta.description + ' (' + meta.fields + ' fields, ' + meta.confirmations + ' confirmations, ' + meta.notifications + ' notifications, ' + meta.steps + ' workflow steps).';
        if (editLink && meta.edit_url) {
            editLink.href = meta.edit_url;
            editLink.classList.remove('hidden');
        }
    }

    select.addEventListener('change', syncFormSummary);
    syncFormSummary();
})();
</script>
@endsection
