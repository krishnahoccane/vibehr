@extends('layouts.admin')

@section('title', 'Workflow Inbox — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Workflow Dashboard / Inbox')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Workflow Inbox</h1>
        <p class="text-sm text-slate-500 mt-1">Pending Approval, User Input, and Linked Form tasks assigned to your account or role.</p>
    </div>

    @include('workflows.partials.nav')

    <form method="GET" class="flex flex-wrap items-center gap-2.5">
        <select name="form_id" onchange="this.form.submit()" class="px-3 py-2 border border-slate-300 bg-white rounded-md text-xs">
            <option value="">All Forms</option>
            @foreach($forms as $f)
                <option value="{{ $f->id }}" {{ request('form_id') == $f->id ? 'selected' : '' }}>{{ $f->name }}</option>
            @endforeach
        </select>
        <select name="step_type" onchange="this.form.submit()" class="px-3 py-2 border border-slate-300 bg-white rounded-md text-xs">
            <option value="">All Pending Step Types</option>
            <option value="approval" {{ request('step_type') === 'approval' ? 'selected' : '' }}>Approval Tasks</option>
            <option value="user_input" {{ request('step_type') === 'user_input' ? 'selected' : '' }}>User Input Tasks</option>
            <option value="form_submission" {{ request('step_type') === 'form_submission' ? 'selected' : '' }}>Form Submission Tasks</option>
        </select>
    </form>

    <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3 font-medium">Entry</th>
                        <th class="px-4 py-3 font-medium">Form</th>
                        <th class="px-4 py-3 font-medium">Current Step</th>
                        <th class="px-4 py-3 font-medium">Submitter</th>
                        <th class="px-4 py-3 font-medium">Due Date</th>
                        <th class="px-6 py-3 font-medium text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($entries as $entry)
                        @php $overdue = $entry->step_due_at && $entry->step_due_at->isPast(); @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4 font-mono text-xs font-semibold text-slate-900">{{ $entry->entry_code }}</td>
                            <td class="px-4 py-4 text-slate-700">{{ $entry->form->name ?? 'Form' }}</td>
                            <td class="px-4 py-4">
                                <div class="text-xs font-semibold text-slate-900">{{ $entry->current_step_name }}</div>
                                <div class="text-[11px] text-amber-700 capitalize">{{ str_replace('_', ' ', (string) $entry->current_step_type) }}</div>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600">
                                <div>{{ $entry->submitter_name }}</div>
                                <div class="text-slate-400">{{ $entry->submitter_email }}</div>
                            </td>
                            <td class="px-4 py-4 font-mono text-xs {{ $overdue ? 'text-red-700 font-semibold' : 'text-slate-600' }}">
                                {{ $entry->step_due_at ? $entry->step_due_at->format('M d, Y') . ($overdue ? ' (Overdue)' : '') : '—' }}
                            </td>
                            <td class="px-6 py-4 text-right">
                                <a href="{{ route('admin.workflows.show', $entry) }}" class="px-3 py-1.5 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95 whitespace-nowrap">Review &amp; Act</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500 text-sm">
                                Your workflow inbox is clear — no pending tasks assigned right now.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
