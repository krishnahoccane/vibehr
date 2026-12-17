@extends('layouts.admin')
@section('title', "Application {$application->tracking_code} — " . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . " / Applications / {$application->tracking_code}")

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white border border-slate-200 rounded-lg p-6">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4 mb-5">
                <div>
                    <h1 class="font-display text-xl font-bold text-slate-900">{{ $application->full_name }}</h1>
                    <p class="text-sm text-slate-600 mt-0.5">
                        {{ $application->jobPosting->title }} · <span class="font-mono text-xs">{{ $application->tracking_code }}</span>
                        · <span class="text-xs {{ $application->jobPosting->usesCustomWorkflow() ? 'text-blue-700 font-medium' : 'text-slate-500' }}">{{ $application->jobPosting->usesCustomWorkflow() ? 'Custom Job Workflow' : 'Default Workflow' }}</span>
                    </p>
                </div>
                <div class="text-right">
                    <div class="text-xs text-slate-500">Current Stage</div>
                    <div class="text-sm font-semibold text-blue-700">{{ $application->statusLabel() }}</div>
                </div>
            </div>

            @if(!empty($workflowEntry))
                <div class="mb-5 p-3.5 rounded-md border border-indigo-200 bg-indigo-50/70 flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div>
                        <span class="font-semibold text-indigo-950">Automated Post-Submission Workflow ({{ $workflowEntry->entry_code }})</span>
                        <span class="text-indigo-800 ml-1">· {{ $workflowEntry->statusLabel() }} @if($workflowEntry->current_step_name) ({{ $workflowEntry->current_step_name }}) @endif</span>
                    </div>
                    <a href="{{ route('admin.workflows.show', $workflowEntry) }}" class="font-semibold text-indigo-700 hover:underline whitespace-nowrap">Open Workflow Details &amp; Inbox Action &rarr;</a>
                </div>
            @endif

            {{-- Dynamic Job Workflow Stepper --}}
            @if(count($pipelineStages) > 0)
                @php $currentIdx = $application->stepIndex(); @endphp
                <ol class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-{{ min(max(count($pipelineStages), 2), 6) }} gap-2 mb-6">
                    @foreach($pipelineStages as $idx => $stage)
                        @php $reached = $currentIdx >= $idx && $currentIdx !== -1; @endphp
                        <li class="border rounded-md p-2 text-xs {{ $reached ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold' : 'border-slate-200 bg-slate-50 text-slate-500' }}">
                            <div class="font-mono text-[10px]">0{{ $idx + 1 }}</div>
                            <div class="truncate mt-0.5" title="{{ $stage['label'] }}">{{ $stage['label'] }}</div>
                        </li>
                    @endforeach
                </ol>
            @endif

            <dl class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-xs text-slate-500">Email Address</dt>
                    <dd class="font-medium text-slate-900 mt-0.5">{{ $application->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">Mobile (Firebase OTP)</dt>
                    <dd class="font-mono text-slate-900 mt-0.5">
                        {{ $application->mobile_number }}
                        <span class="text-xs font-sans {{ $application->mobile_verified ? 'text-emerald-700' : 'text-amber-700' }}">
                            ({{ $application->mobile_verified ? 'Verified' : 'Unverified' }})
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">Portfolio / LinkedIn</dt>
                    <dd class="text-slate-900 mt-0.5 truncate">
                        @if($application->portfolio_url)
                            <a href="{{ $application->portfolio_url }}" target="_blank" rel="noopener noreferrer" class="text-blue-700 hover:underline">{{ $application->portfolio_url }}</a>
                        @else
                            <span class="text-slate-400">Not provided</span>
                        @endif
                    </dd>
                </div>
                @php
                    $attachments = $attachments ?? [];
                    $attachmentsByKey = collect($attachments)->keyBy('key');
                    $resumeAtt = $attachmentsByKey->get('resume');
                @endphp
                <div>
                    <dt class="text-xs text-slate-500">Resume / CV</dt>
                    <dd class="text-slate-900 mt-0.5">
                        @if($application->resume_path)
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs text-slate-700">{{ basename($application->resume_path) }}</span>
                                @if(!$resumeAtt || $resumeAtt['exists'])
                                    <a href="{{ route('admin.applications.attachment', ['application' => $application, 'field' => 'resume', 'inline' => 1]) }}"
                                       target="_blank" rel="noopener noreferrer"
                                       class="px-2 py-0.5 rounded border border-blue-200 bg-blue-50 text-[11px] font-medium text-blue-700 hover:bg-blue-100">
                                        View
                                    </a>
                                    <a href="{{ route('admin.applications.attachment', ['application' => $application, 'field' => 'resume']) }}"
                                       class="px-2 py-0.5 rounded border border-slate-300 bg-white text-[11px] font-medium text-slate-700 hover:bg-slate-100">
                                        Download
                                    </a>
                                @else
                                    <span class="text-[11px] text-amber-700">(Missing on disk)</span>
                                @endif
                            </div>
                        @else
                            <span class="text-slate-400">Not uploaded</span>
                        @endif
                    </dd>
                </div>
            </dl>

            @if($application->cover_letter)
                <div class="mt-5 pt-5 border-t border-slate-200">
                    <div class="text-xs font-medium text-slate-500 mb-1.5">Candidate Statement</div>
                    <p class="text-sm text-slate-700 whitespace-pre-line">{{ $application->cover_letter }}</p>
                </div>
            @endif

            @if(count($attachments) > 0)
                <div class="mt-5 pt-5 border-t border-slate-200">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-3">Application Attachments &amp; Form Files</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($attachments as $att)
                            <div class="border border-slate-200 rounded-md p-3 bg-slate-50/60 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-800">{{ $att['label'] }}</span>
                                    @if($att['exists'] && !empty($att['size_label']))
                                        <span class="text-[11px] font-mono text-slate-500">{{ $att['size_label'] }}</span>
                                    @elseif(empty($att['path']))
                                        <span class="text-[11px] text-slate-400">Not uploaded</span>
                                    @elseif(!$att['exists'])
                                        <span class="text-[11px] text-amber-700">Missing</span>
                                    @endif
                                </div>
                                @if(!empty($att['path']))
                                    <div class="font-mono text-xs text-slate-600 truncate" title="{{ $att['filename'] }}">{{ $att['filename'] }}</div>
                                @endif
                                @if($att['exists'] && $att['is_image'])
                                    <a href="{{ route('admin.applications.attachment', ['application' => $application, 'field' => $att['key'], 'inline' => 1]) }}"
                                       target="_blank" rel="noopener noreferrer" class="block">
                                        <img src="{{ route('admin.applications.attachment', ['application' => $application, 'field' => $att['key'], 'inline' => 1]) }}"
                                             alt="{{ $att['filename'] }}" loading="lazy"
                                             class="max-h-32 w-full object-contain rounded border border-slate-200 bg-white p-1">
                                    </a>
                                @endif
                                @if($att['exists'])
                                    <div class="flex items-center gap-2">
                                        @if($att['is_inline'])
                                            <a href="{{ route('admin.applications.attachment', ['application' => $application, 'field' => $att['key'], 'inline' => 1]) }}"
                                               target="_blank" rel="noopener noreferrer"
                                               class="px-2.5 py-1 rounded border border-blue-200 bg-blue-50 text-xs font-medium text-blue-700 hover:bg-blue-100">
                                                View File
                                            </a>
                                        @endif
                                        <a href="{{ route('admin.applications.attachment', ['application' => $application, 'field' => $att['key']]) }}"
                                           class="px-2.5 py-1 rounded border border-slate-300 bg-white text-xs font-medium text-slate-700 hover:bg-slate-100">
                                            Download
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($workflowEntry) && is_array($workflowEntry->data_json))
                @php
                    $skipKeys = ['full_name', 'email', 'mobile_number', 'portfolio_url', 'cover_letter', 'job_title', 'department', 'job_code', 'resume'];
                    $extraCustomData = collect($workflowEntry->data_json)->filter(function ($val, $key) use ($skipKeys, $attachmentsByKey) {
                        return !in_array((string) $key, $skipKeys, true)
                            && !$attachmentsByKey->has((string) $key)
                            && !\App\Services\FormWorkflowEngine::isSafeAttachmentPath($val)
                            && $val !== null && $val !== '';
                    });
                    $wfFieldsByKey = collect($workflowEntry->form ? $workflowEntry->form->fields() : [])->keyBy('key');
                @endphp
                @if($extraCustomData->isNotEmpty())
                    <div class="mt-5 pt-5 border-t border-slate-200">
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-3">Additional Submitted Form Fields</div>
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                            @foreach($extraCustomData as $ck => $cv)
                                @php $cfMeta = $wfFieldsByKey->get($ck); @endphp
                                <div class="border border-slate-100 rounded p-2.5 bg-slate-50/50">
                                    <dt class="text-[11px] font-medium text-slate-500">{{ $cfMeta['label'] ?? ucwords(str_replace('_', ' ', (string) $ck)) }}</dt>
                                    <dd class="text-slate-900 mt-0.5 text-xs whitespace-pre-line break-words">{{ is_scalar($cv) ? $cv : json_encode($cv) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endif
            @endif
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Workflow Audit Trail</h2>
            <ol class="space-y-4">
                @foreach($application->statusHistories as $entry)
                    <li class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-900">{{ $application->stageLabelFor($entry->to_status) }}</span>
                            <span class="font-mono text-slate-500">{{ $entry->created_at->format('M d, Y H:i') }}</span>
                        </div>
                        <p class="text-sm text-slate-600 mt-1">{{ $entry->notes }}</p>
                        <div class="text-xs text-slate-400 mt-1">
                            Updated by {{ $entry->actor?->name ?? 'Candidate Portal' }} · {{ $entry->visible_to_candidate ? 'Visible to candidate' : 'Internal note' }}
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-lg p-6 h-fit">
        <h2 class="font-display text-base font-semibold text-slate-900 mb-1">Advance Workflow</h2>
        <p class="text-xs text-slate-500 mb-4">Only valid next stages from <strong>{{ $application->statusLabel() }}</strong> in this job's workflow are permitted.</p>

        @if(count($allowedTransitions) > 0)
            <form method="POST" action="{{ route('admin.applications.transition', $application) }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Next Stage</label>
                    <select name="to_status" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                        @foreach($allowedTransitions as $next)
                            <option value="{{ $next['key'] }}">{{ $next['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Interview Date &amp; Time (if scheduling)</label>
                    <input type="datetime-local" name="interview_at" value="{{ optional($application->interview_at)->format('Y-m-d\TH:i') }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Interview Link / Room</label>
                    <input type="text" name="interview_location" value="{{ $application->interview_location }}" placeholder="Meet link or conference room" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Workflow Notes</label>
                    <textarea name="notes" rows="3" placeholder="Provide feedback or next-step instructions..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm"></textarea>
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="visible_to_candidate" value="1" checked class="rounded border-slate-300">
                    Show update on candidate real-time tracker
                </label>
                <button type="submit" class="w-full py-2.5 px-4 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">
                    Update Workflow Stage
                </button>
            </form>
        @else
            <div class="text-sm text-slate-600 bg-slate-50 border border-slate-200 rounded-md p-4">
                This application has reached a terminal workflow state ({{ $application->statusLabel() }}).
            </div>
        @endif
    </div>
</div>
@endsection
