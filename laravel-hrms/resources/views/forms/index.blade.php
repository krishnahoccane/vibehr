@extends('layouts.admin')

@section('title', 'Forms & Workflow Rules — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Forms & Post-Submission Workflows')

@section('header_actions')
    @if(auth()->user()->hasPermission('forms.manage'))
        <a href="{{ route('admin.forms.create') }}" class="px-4 py-2 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95 whitespace-nowrap">+ Create Form</a>
    @endif
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Forms &amp; Post-Submission Automation</h1>
            <p class="text-sm text-slate-500 mt-1">Manage Form Submission Settings, Confirmations, Notifications, and Multi-Step Workflows for every HRMS form.</p>
        </div>
        <a href="{{ route('admin.workflows.inbox') }}" class="px-3.5 py-2 border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 text-xs font-medium rounded-md whitespace-nowrap">
            Open Workflow Dashboard &rarr;
        </a>
    </div>

    <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3 font-medium">Form Name</th>
                        <th class="px-4 py-3 font-medium">Category</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium text-center">Confirmations</th>
                        <th class="px-4 py-3 font-medium text-center">Notifications</th>
                        <th class="px-4 py-3 font-medium text-center">Workflow Steps</th>
                        <th class="px-4 py-3 font-medium text-right">Entries</th>
                        <th class="px-6 py-3 font-medium text-right">Settings &amp; Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($forms as $form)
                        @php
                            $confCount = count($form->confirmations());
                            $notifCount = count($form->notifications());
                            $stepCount = count($form->workflowSteps());
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                                <div class="font-medium text-slate-900">{{ $form->name }}</div>
                                <div class="text-xs text-slate-500 mt-0.5 line-clamp-1">{{ $form->description }}</div>
                                <div class="text-[11px] font-mono text-slate-400 mt-0.5">/forms/{{ $form->slug }}</div>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600 capitalize">{{ str_replace('_', ' ', $form->category) }}</td>
                            <td class="px-4 py-4 text-xs font-semibold {{ $form->status === 'active' ? 'text-emerald-700' : 'text-slate-400' }}">
                                {{ ucfirst($form->status) }}
                            </td>
                            <td class="px-4 py-4 text-center font-mono text-xs">
                                <a href="{{ route('admin.forms.edit', ['form' => $form, 'tab' => 'confirmations']) }}" class="text-blue-700 hover:underline">{{ $confCount }}</a>
                            </td>
                            <td class="px-4 py-4 text-center font-mono text-xs">
                                <a href="{{ route('admin.forms.edit', ['form' => $form, 'tab' => 'notifications']) }}" class="text-blue-700 hover:underline">{{ $notifCount }}</a>
                            </td>
                            <td class="px-4 py-4 text-center font-mono text-xs">
                                <a href="{{ route('admin.forms.edit', ['form' => $form, 'tab' => 'workflow']) }}" class="text-blue-700 hover:underline font-semibold">{{ $stepCount }}</a>
                            </td>
                            <td class="px-4 py-4 text-right font-mono text-xs font-semibold text-slate-800">
                                <a href="{{ route('admin.workflows.status', ['form_id' => $form->id]) }}" class="hover:underline">{{ $form->entries_count }}</a>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap space-x-2.5 text-xs">
                                <a href="{{ route('forms.public.show', $form) }}" target="_blank" class="text-slate-600 hover:text-slate-900 hover:underline">Submit Form</a>
                                <a href="{{ route('admin.forms.edit', ['form' => $form, 'tab' => 'submission']) }}" class="text-blue-700 font-medium hover:underline">Settings</a>
                                <a href="{{ route('admin.forms.edit', ['form' => $form, 'tab' => 'workflow']) }}" class="text-indigo-700 font-medium hover:underline">Workflow</a>
                                @if(!$form->is_system && auth()->user()->hasPermission('forms.manage'))
                                    <form method="POST" action="{{ route('admin.forms.destroy', $form) }}" class="inline" onsubmit="return confirm('Delete this form and all entries?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-700 hover:underline">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-10 text-center text-slate-500">No forms configured yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
