@extends('layouts.admin')

@section('title', 'Workflow Entry ' . $entry->entry_code . ' — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Workflow Dashboard / ' . $entry->entry_code)

@section('header_actions')
    <a href="{{ route('admin.workflows.status') }}" class="text-xs font-medium text-slate-600 hover:text-slate-900">&larr; Back to Status</a>
    @if(auth()->user()->hasPermission('forms.manage'))
        <form method="POST" action="{{ route('admin.workflows.restart', $entry) }}" onsubmit="return confirm('Restart this workflow from Step 1?');">
            @csrf
            <button type="submit" class="px-3 py-1.5 border border-slate-300 bg-white text-xs font-medium text-slate-700 rounded-md hover:bg-slate-50">Restart Workflow</button>
        </form>
    @endif
@endsection

@section('content')
@php
    $data = is_array($entry->data_json) ? $entry->data_json : [];
    $fieldsByKey = collect($entry->form ? $entry->form->fields() : [])->keyBy('key');
@endphp

<div class="space-y-6">
    @include('workflows.partials.nav')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            {{-- Header & Step Stepper --}}
            <div class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
                <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-4">
                    <div>
                        <div class="font-mono text-xs text-slate-500">{{ $entry->entry_code }} · {{ $entry->form->name ?? 'Form' }}</div>
                        <h1 class="font-display text-xl font-bold text-slate-900 mt-0.5">{{ $entry->submitter_name ?: 'Form Entry' }}</h1>
                        <div class="text-xs text-slate-500">{{ $entry->submitter_email }} · Submitted {{ $entry->created_at->format('M d, Y H:i') }}</div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-slate-500">Workflow Status</div>
                        <div class="text-sm font-semibold text-slate-900">{{ $entry->statusLabel() }}</div>
                        @if($entry->step_due_at)
                            <div class="text-[11px] font-mono text-slate-500 mt-0.5">Due {{ $entry->step_due_at->format('M d, Y') }}</div>
                        @endif
                    </div>
                </div>

                @if(count($steps) > 0)
                    <ol class="flex flex-wrap items-center gap-2">
                        @foreach($steps as $idx => $st)
                            @php $isCurrent = ($st['id'] ?? '') === $entry->current_step_id; @endphp
                            <li class="px-2.5 py-1.5 rounded border text-xs {{ $isCurrent ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold' : 'border-slate-200 bg-slate-50 text-slate-600' }}">
                                <span class="font-mono text-[10px] mr-1">0{{ $idx + 1 }}</span>{{ $st['name'] ?? 'Step' }}
                            </li>
                            @if($idx < count($steps) - 1)
                                <span class="text-slate-300 text-xs">&rarr;</span>
                            @endif
                        @endforeach
                    </ol>
                @endif

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm pt-2">
                    @foreach($data as $k => $v)
                        @php
                            $fMeta = $fieldsByKey->get($k);
                            $isFileField = (($fMeta['type'] ?? '') === 'file') || (is_string($v) && str_starts_with($v, 'form-uploads/'));
                        @endphp
                        <div class="border border-slate-100 rounded p-3 bg-slate-50/50">
                            <dt class="text-[11px] font-medium text-slate-500">{{ $fMeta['label'] ?? ucwords(str_replace('_', ' ', $k)) }}</dt>
                            <dd class="text-slate-900 mt-0.5 whitespace-pre-line break-words">
                                @if($isFileField && is_string($v) && str_starts_with($v, 'form-uploads/'))
                                    <div class="flex flex-wrap items-center justify-between gap-2 mt-1">
                                        <span class="font-mono text-xs text-slate-700 truncate">{{ basename($v) }}</span>
                                        <a href="{{ route('admin.workflows.file', ['entry' => $entry, 'field' => $k]) }}"
                                           class="inline-flex items-center px-2.5 py-1 rounded border border-slate-300 bg-white text-xs font-medium text-blue-700 hover:bg-blue-50">
                                            Download File
                                        </a>
                                    </div>
                                @else
                                    {{ is_scalar($v) ? $v : json_encode($v) }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            {{-- Activity & Approval History --}}
            <div class="bg-white border border-slate-200 rounded-lg p-6">
                <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Workflow Activity &amp; Approval History</h2>
                <ol class="space-y-3.5">
                    @foreach($entry->activityLogs as $log)
                        <li class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-slate-900">{{ ucwords(str_replace('_', ' ', $log->event_type)) }} @if($log->step_name) — {{ $log->step_name }} @endif</span>
                                <span class="font-mono text-slate-400">{{ $log->created_at->format('M d, Y H:i') }}</span>
                            </div>
                            <p class="text-sm text-slate-600 mt-1">{{ $log->notes }}</p>
                            <div class="text-[11px] text-slate-400 mt-0.5">By {{ $log->actor_name }}</div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        {{-- Right Column: Active Step Interactive Action Panel --}}
        <div class="bg-white border border-slate-200 rounded-lg p-6 h-fit space-y-4">
            <h2 class="font-display text-base font-semibold text-slate-900">Active Step Action</h2>

            @if(!$currentStep)
                <div class="p-4 rounded-md border border-slate-200 bg-slate-50 text-xs text-slate-600">
                    This workflow entry is currently <strong>{{ $entry->statusLabel() }}</strong> with no pending interactive step.
                </div>
            @elseif(!$canAct)
                <div class="p-4 rounded-md border border-amber-200 bg-amber-50 text-xs text-amber-800">
                    Waiting on assigned reviewer(s) for step <strong>{{ $currentStep['name'] }}</strong>.
                </div>
            @elseif(($currentStep['type'] ?? '') === 'approval')
                <div class="text-xs text-slate-600 bg-amber-50/70 border border-amber-200 rounded p-3">
                    <div class="font-semibold text-amber-900">{{ $currentStep['name'] }}</div>
                    <p class="mt-1">{{ $currentStep['instructions'] ?? 'Approve or reject this submission.' }}</p>
                </div>
                <form method="POST" action="{{ route('admin.workflows.approve', $entry) }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    @foreach((array) ($currentStep['editable_fields'] ?? []) as $ek)
                        @php $efMeta = $fieldsByKey->get($ek) ?? []; @endphp
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">{{ $efMeta['label'] ?? ucwords(str_replace('_', ' ', $ek)) }} (Editable)</label>
                            @if(($efMeta['type'] ?? '') === 'file')
                                <input type="file" name="fields[{{ $ek }}]" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white">
                            @else
                                <input type="text" name="fields[{{ $ek }}]" value="{{ $data[$ek] ?? '' }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                            @endif
                        </div>
                    @endforeach
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Approval / Rejection Comments @if(!empty($currentStep['require_comments'])) <span class="text-red-500">*</span> @endif</label>
                        <textarea name="comments" rows="3" {{ !empty($currentStep['require_comments']) ? 'required' : '' }} placeholder="Enter decision notes..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm"></textarea>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <button type="submit" name="decision" value="approve" class="py-2.5 px-4 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold rounded-md">Approve</button>
                        <button type="submit" name="decision" value="reject" class="py-2.5 px-4 bg-red-700 hover:bg-red-800 text-white text-xs font-semibold rounded-md">Reject</button>
                    </div>
                </form>
            @elseif(($currentStep['type'] ?? '') === 'user_input')
                <div class="text-xs text-slate-600 bg-blue-50/70 border border-blue-200 rounded p-3">
                    <div class="font-semibold text-blue-900">{{ $currentStep['name'] }}</div>
                    <p class="mt-1">{{ $currentStep['instructions'] ?? 'Update the editable fields below to advance the workflow.' }}</p>
                </div>
                <form method="POST" action="{{ route('admin.workflows.input', $entry) }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    @foreach((array) ($currentStep['editable_fields'] ?? []) as $ek)
                        @php
                            $efMeta = $fieldsByKey->get($ek) ?? [];
                            $isReq = in_array($ek, (array) ($currentStep['required_fields'] ?? []), true);
                        @endphp
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">
                                {{ $efMeta['label'] ?? ucwords(str_replace('_', ' ', $ek)) }}
                                @if($isReq) <span class="text-red-500">*</span> @endif
                            </label>
                            @if(($efMeta['type'] ?? '') === 'file')
                                <input type="file" name="fields[{{ $ek }}]" {{ ($isReq && empty($data[$ek])) ? 'required' : '' }} class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white">
                                @if(!empty($data[$ek]))
                                    <p class="text-[11px] text-slate-500 mt-1">Current: {{ basename((string) $data[$ek]) }}</p>
                                @endif
                            @else
                                <textarea name="fields[{{ $ek }}]" rows="2" {{ $isReq ? 'required' : '' }} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ $data[$ek] ?? '' }}</textarea>
                            @endif
                        </div>
                    @endforeach
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Update Note (optional)</label>
                        <input type="text" name="note" placeholder="Summary of changes..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                    </div>
                    <button type="submit" class="w-full py-2.5 px-4 hrms-accent-bg text-white text-xs font-semibold rounded-md hover:opacity-95">Submit Input &amp; Continue</button>
                </form>
            @elseif(($currentStep['type'] ?? '') === 'form_submission')
                @php $targetSlug = $currentStep['target_form_slug'] ?? ''; @endphp
                <div class="text-xs text-violet-900 bg-violet-50 border border-violet-200 rounded p-3.5 space-y-2">
                    <div class="font-semibold">{{ $currentStep['name'] }}</div>
                    <p>{{ $currentStep['submission_instructions'] ?? 'Submit the connected form to automatically resume this workflow.' }}</p>
                    @if($targetSlug)
                        <a href="{{ route('forms.public.show', ['form' => $targetSlug, 'parent_entry' => $entry->entry_code]) }}"
                           class="inline-block mt-2 px-4 py-2 bg-violet-700 hover:bg-violet-800 text-white text-xs font-semibold rounded-md">
                            Open Connected Form &rarr;
                        </a>
                    @endif
                </div>
            @elseif(($currentStep['type'] ?? '') === 'incoming_webhook')
                @php
                    $cbUrl = url('/api/webhooks/entries/' . $entry->entry_code . '/steps/' . ($currentStep['id'] ?? ''));
                @endphp
                <div class="text-xs text-teal-900 bg-teal-50 border border-teal-200 rounded p-3.5 space-y-2">
                    <div class="font-semibold">{{ $currentStep['name'] }} (Paused for External Callback)</div>
                    <p>Send an authenticated HTTP POST (JSON, form-urlencoded, or multipart/form-data) to resume this workflow:</p>
                    <div class="font-mono text-[11px] bg-white border border-teal-200 rounded p-2 break-all select-all text-slate-800">{{ $cbUrl }}</div>
                    <div class="text-[11px] text-teal-800">Headers: <code>X-Webhook-Key</code> &amp; <code>X-Webhook-Secret</code> (or HMAC <code>X-Webhook-Signature</code>)</div>
                </div>
                <form method="POST" action="{{ route('admin.workflows.incoming_webhook', $entry) }}" class="space-y-3 pt-2 border-t border-slate-200">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Simulate Incoming Webhook Payload (JSON)</label>
                        <textarea name="payload_json" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-xs font-mono" placeholder='{"status": "verified", "notes": "External check passed"}'>{{ old('payload_json', '{}') }}</textarea>
                    </div>
                    <button type="submit" class="w-full py-2.5 px-4 bg-teal-700 hover:bg-teal-800 text-white text-xs font-semibold rounded-md">Deliver Payload &amp; Resume Workflow</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
