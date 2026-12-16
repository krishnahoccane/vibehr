@extends('layouts.public')

@section('title', 'Submission Confirmed — ' . $form->name)

@section('content')
<div class="max-w-2xl mx-auto bg-white border border-slate-200 rounded-xl p-8 space-y-6">
    <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <div class="text-xs font-mono uppercase tracking-wider text-emerald-700 font-semibold">{{ $confirmation['name'] ?? 'Submission Confirmed' }}</div>
            <h1 class="font-display text-2xl font-bold text-slate-900 mt-1">{{ $form->name }}</h1>
        </div>
        <span class="px-2.5 py-1 rounded border border-slate-200 bg-slate-50 font-mono text-xs text-slate-700">{{ $entry->entry_code }}</span>
    </div>

    <div class="p-4 rounded-md border border-emerald-200 bg-emerald-50 text-emerald-900 text-sm {{ !empty($confirmation['disable_auto_format']) ? '' : 'whitespace-pre-line leading-relaxed' }}">
        {{ $confirmation['message'] }}
    </div>

    <div class="grid grid-cols-2 gap-4 text-xs bg-slate-50 border border-slate-200 rounded-md p-4">
        <div>
            <div class="text-slate-500">Workflow Status</div>
            <div class="font-semibold text-slate-900 mt-0.5">{{ $entry->statusLabel() }}</div>
        </div>
        <div>
            <div class="text-slate-500">Active Step</div>
            <div class="font-semibold text-slate-900 mt-0.5">{{ $entry->current_step_name ?? 'Workflow Complete' }}</div>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
        <a href="{{ route('forms.public.show', $form) }}" class="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline">&larr; Submit another entry</a>
        @auth
            <a href="{{ route('admin.workflows.show', $entry) }}" class="px-4 py-2 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95">
                View Workflow Details &rarr;
            </a>
        @endauth
    </div>
</div>
@endsection
