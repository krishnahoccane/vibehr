@extends('layouts.admin')

@section('title', 'Workflow Reports — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Workflow Dashboard / Reports')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Workflow Performance Reports</h1>
        <p class="text-sm text-slate-500 mt-1">Completion rates, turnaround times, approval vs rejection ratios, bottleneck steps, and automation delivery stats.</p>
    </div>

    @include('workflows.partials.nav')

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-200 rounded-lg p-5">
            <div class="text-xs text-slate-500 font-medium">Total Workflow Entries</div>
            <div class="mt-2 text-2xl font-bold font-mono text-slate-900">{{ $total }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ $pending }} in progress · {{ $expired }} expired</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-5">
            <div class="text-xs text-slate-500 font-medium">Completion Rate</div>
            <div class="mt-2 text-2xl font-bold font-mono text-emerald-700">{{ $total > 0 ? round(($completed / $total) * 100) : 0 }}%</div>
            <div class="mt-1 text-xs text-slate-500">{{ $completed }} completed · {{ $rejected }} rejected</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-5">
            <div class="text-xs text-slate-500 font-medium">Avg. Completion Time</div>
            <div class="mt-2 text-2xl font-bold font-mono text-slate-900">{{ $avgHours }}h</div>
            <div class="mt-1 text-xs text-slate-500">{{ $approvalsCount }} approvals · {{ $rejectionsCount }} rejections</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-5">
            <div class="text-xs text-slate-500 font-medium">Automated Actions</div>
            <div class="mt-2 text-2xl font-bold font-mono text-blue-700">{{ $emailsSent + $webhooksSent }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ $emailsSent }} emails · {{ $webhooksSent }} webhooks</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Entries by Form</h2>
            <div class="space-y-3">
                @foreach($perForm as $f)
                    <div class="flex items-center justify-between text-xs border-b border-slate-100 pb-2.5 last:border-0">
                        <div>
                            <div class="font-medium text-slate-900">{{ $f->name }}</div>
                            <div class="text-slate-500">{{ $f->completed_count }} completed · {{ $f->pending_count }} pending · {{ $f->rejected_count }} rejected</div>
                        </div>
                        <span class="font-mono font-semibold text-slate-900">{{ $f->entries_count }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Current Step Bottlenecks</h2>
            @if($bottlenecks->isEmpty())
                <p class="text-xs text-slate-500">No pending bottlenecks — all workflow steps are moving smoothly.</p>
            @else
                <div class="space-y-3">
                    @foreach($bottlenecks as $b)
                        <div class="flex items-center justify-between text-xs border-b border-slate-100 pb-2.5 last:border-0">
                            <div>
                                <div class="font-medium text-slate-900">{{ $b->current_step_name }}</div>
                                <div class="text-slate-500 capitalize">{{ str_replace('_', ' ', (string) $b->current_step_type) }}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 font-mono font-semibold">{{ $b->pending_total }} waiting</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
