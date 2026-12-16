@extends('layouts.admin')

@section('title', 'Submit Form — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Workflow Dashboard / Submit')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Submit a Workflow Form</h1>
        <p class="text-sm text-slate-500 mt-1">Launch any published HRMS form to trigger its configured confirmations, notifications, and workflow steps.</p>
    </div>

    @include('workflows.partials.nav')

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($forms as $form)
            <div class="bg-white border border-slate-200 rounded-lg p-5 flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-center justify-between gap-2 text-[11px] font-mono uppercase text-slate-400">
                        <span>{{ str_replace('_', ' ', $form->category) }}</span>
                        <span>{{ count($form->workflowSteps()) }} steps</span>
                    </div>
                    <h2 class="font-display text-base font-semibold text-slate-900 mt-1">{{ $form->name }}</h2>
                    <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">{{ $form->description ?: 'No description provided.' }}</p>
                </div>
                <div class="flex items-center justify-between pt-3 border-t border-slate-100">
                    <span class="text-[11px] text-slate-500 font-mono">{{ $form->entries_count }} submissions</span>
                    <a href="{{ route('forms.public.show', $form) }}" class="px-3.5 py-1.5 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95">Open Form &rarr;</a>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
