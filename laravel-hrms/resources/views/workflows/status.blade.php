@extends('layouts.admin')

@section('title', 'Workflow Status — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Workflow Dashboard / Status')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Workflow Status</h1>
        <p class="text-sm text-slate-500 mt-1">Track every form entry across all workflow stages, filter by form or status, and configure displayed columns.</p>
    </div>

    @include('workflows.partials.nav')

    <form method="GET" class="bg-white border border-slate-200 rounded-lg p-4 flex flex-wrap items-center gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Entry code, submitter name, email..." class="px-3 py-1.5 border border-slate-300 rounded text-xs w-56">
        <select name="form_id" class="px-3 py-1.5 border border-slate-300 bg-white rounded text-xs">
            <option value="">All Forms</option>
            @foreach($forms as $f)
                <option value="{{ $f->id }}" {{ request('form_id') == $f->id ? 'selected' : '' }}>{{ $f->name }}</option>
            @endforeach
        </select>
        <select name="status" class="px-3 py-1.5 border border-slate-300 bg-white rounded text-xs">
            <option value="">All Statuses</option>
            @foreach(['pending_approval'=>'Pending Approval','pending_input'=>'Pending User Input','waiting_form'=>'Waiting on Form','in_progress'=>'In Progress','completed'=>'Completed','rejected'=>'Rejected','expired'=>'Expired'] as $sk => $sl)
                <option value="{{ $sk }}" {{ request('status') === $sk ? 'selected' : '' }}>{{ $sl }}</option>
            @endforeach
        </select>
        <label class="inline-flex items-center gap-1.5 text-xs text-slate-600">
            <input type="hidden" name="show_submitter" value="0">
            <input type="checkbox" name="show_submitter" value="1" {{ $displayConfig['show_submitter'] ? 'checked' : '' }} class="rounded border-slate-300">
            Show Submitter
        </label>
        <label class="inline-flex items-center gap-1.5 text-xs text-slate-600">
            <input type="hidden" name="show_last_updated" value="0">
            <input type="checkbox" name="show_last_updated" value="1" {{ $displayConfig['show_last_updated'] ? 'checked' : '' }} class="rounded border-slate-300">
            Show Last Updated
        </label>
        <button type="submit" class="px-3.5 py-1.5 bg-slate-900 text-white text-xs font-medium rounded hover:bg-slate-800">Apply</button>
    </form>

    <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-5 py-3 font-medium">Entry Code</th>
                        <th class="px-4 py-3 font-medium">Form</th>
                        @if($displayConfig['show_submitter'])
                            <th class="px-4 py-3 font-medium">Submitter</th>
                        @endif
                        @foreach($displayConfig['displayed_fields'] as $df)
                            <th class="px-4 py-3 font-medium capitalize">{{ str_replace('_', ' ', $df) }}</th>
                        @endforeach
                        <th class="px-4 py-3 font-medium">Current Step</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        @if($displayConfig['show_last_updated'])
                            <th class="px-4 py-3 font-medium">Last Updated</th>
                        @endif
                        <th class="px-5 py-3 font-medium text-right">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($entries as $entry)
                        @php
                            $tone = $entry->statusTone();
                            $toneCls = $tone === 'emerald' ? 'text-emerald-700' : ($tone === 'red' ? 'text-red-700' : ($tone === 'amber' ? 'text-amber-700' : 'text-blue-700'));
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-900">{{ $entry->entry_code }}</td>
                            <td class="px-4 py-3.5 text-xs text-slate-700">{{ $entry->form->name ?? 'Form' }}</td>
                            @if($displayConfig['show_submitter'])
                                <td class="px-4 py-3.5 text-xs text-slate-600">{{ $entry->submitter_name ?: '—' }}</td>
                            @endif
                            @foreach($displayConfig['displayed_fields'] as $df)
                                @php $cellVal = $entry->data_json[$df] ?? null; @endphp
                                <td class="px-4 py-3.5 text-xs text-slate-600">
                                    @if(\App\Services\FormWorkflowEngine::isSafeAttachmentPath($cellVal))
                                        <span class="inline-flex items-center gap-1.5">
                                            <span class="font-mono text-[11px] text-slate-700 truncate max-w-[130px]" title="{{ basename((string) $cellVal) }}">{{ basename((string) $cellVal) }}</span>
                                            @if(\App\Services\FormWorkflowEngine::isInlineViewableAttachment((string) $cellVal))
                                                <a href="{{ route('admin.workflows.file', ['entry' => $entry, 'field' => $df, 'inline' => 1]) }}"
                                                   target="_blank" rel="noopener noreferrer"
                                                   class="text-blue-700 font-medium hover:underline">View</a>
                                            @else
                                                <a href="{{ route('admin.workflows.file', ['entry' => $entry, 'field' => $df]) }}"
                                                   class="text-slate-700 font-medium hover:underline">Download</a>
                                            @endif
                                        </span>
                                    @else
                                        {{ $cellVal !== null && $cellVal !== '' ? (is_scalar($cellVal) ? $cellVal : json_encode($cellVal)) : '—' }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-4 py-3.5 text-xs text-slate-700">{{ $entry->current_step_name ?: 'Finished' }}</td>
                            <td class="px-4 py-3.5 text-xs font-semibold {{ $toneCls }}">{{ $entry->statusLabel() }}</td>
                            @if($displayConfig['show_last_updated'])
                                <td class="px-4 py-3.5 font-mono text-xs text-slate-500">{{ $entry->updated_at->format('M d, H:i') }}</td>
                            @endif
                            <td class="px-5 py-3.5 text-right">
                                <a href="{{ route('admin.workflows.show', $entry) }}" class="text-xs font-medium text-blue-700 hover:underline">View Details</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-6 py-10 text-center text-slate-500 text-sm">No workflow entries found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($entries->hasPages())
            <div class="px-6 py-3 border-t border-slate-200">{{ $entries->links() }}</div>
        @endif
    </div>
</div>
@endsection
