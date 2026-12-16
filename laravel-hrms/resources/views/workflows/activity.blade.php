@extends('layouts.admin')

@section('title', 'Workflow Activity — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Workflow Dashboard / Activity')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Workflow Activity Log</h1>
        <p class="text-sm text-slate-500 mt-1">Complete audit history of form submissions, confirmations, notifications, approvals, user inputs, and webhook deliveries.</p>
    </div>

    @include('workflows.partials.nav')

    <form method="GET" class="flex flex-wrap items-center gap-2.5">
        <select name="form_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-slate-300 bg-white rounded text-xs">
            <option value="">All Forms</option>
            @foreach($forms as $f)
                <option value="{{ $f->id }}" {{ request('form_id') == $f->id ? 'selected' : '' }}>{{ $f->name }}</option>
            @endforeach
        </select>
        <select name="event_type" onchange="this.form.submit()" class="px-3 py-1.5 border border-slate-300 bg-white rounded text-xs">
            <option value="">All Event Types</option>
            @foreach(['entry_created','confirmation_shown','notification_sent','step_started','approved','rejected','user_input_saved','webhook_sent','form_requested','form_submitted','step_skipped','step_expired','workflow_completed'] as $ev)
                <option value="{{ $ev }}" {{ request('event_type') === $ev ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $ev)) }}</option>
            @endforeach
        </select>
    </form>

    <div class="bg-white border border-slate-200 rounded-lg divide-y divide-slate-200">
        @forelse($logs as $log)
            <div class="p-4 flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <a href="{{ route('admin.workflows.show', $log->form_entry_id) }}" class="font-mono font-semibold text-blue-700 hover:underline">{{ $log->entry->entry_code ?? ('#' . $log->form_entry_id) }}</a>
                        <span class="text-slate-400">·</span>
                        <span class="font-medium text-slate-700">{{ $log->entry->form->name ?? 'Form' }}</span>
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px]">{{ $log->event_type }}</span>
                        @if($log->step_name)
                            <span class="text-slate-500">Step: <strong>{{ $log->step_name }}</strong></span>
                        @endif
                    </div>
                    <p class="text-sm text-slate-700">{{ $log->notes }}</p>
                    <div class="text-[11px] text-slate-400">Actor: {{ $log->actor_name }}</div>
                </div>
                <div class="font-mono text-xs text-slate-500 whitespace-nowrap">{{ $log->created_at->format('M d, Y H:i') }}</div>
            </div>
        @empty
            <div class="p-10 text-center text-sm text-slate-500">No workflow activity recorded yet.</div>
        @endforelse
    </div>

    @if($logs->hasPages())
        <div>{{ $logs->links() }}</div>
    @endif
</div>
@endsection
