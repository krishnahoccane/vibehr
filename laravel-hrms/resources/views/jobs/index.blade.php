@extends('layouts.admin')
@section('title', 'Jobs — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Jobs')

@section('header_actions')
    @if(auth()->user()->hasPermission('jobs.create'))
        <a href="{{ route('admin.jobs.create') }}" class="px-4 py-2 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95 whitespace-nowrap">
            Create Job
        </a>
    @endif
@endsection

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
    <div>
        <h1 class="font-display text-2xl font-bold text-slate-900">Job Openings</h1>
        <p class="text-sm text-slate-500 mt-1">Manage active and inactive positions and monitor live applicant counts.</p>
    </div>
    <form method="GET" class="flex items-center gap-2">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search title, code, department..." class="px-3 py-2 border border-slate-300 rounded-md text-sm bg-white w-64">
        <select name="status" onchange="this.form.submit()" class="px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
            <option value="">All Statuses</option>
            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
    </form>
</div>

<div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
            <tr>
                <th class="px-6 py-3 font-medium">Position</th>
                <th class="px-4 py-3 font-medium">Department · Location</th>
                <th class="px-4 py-3 font-medium">Status</th>
                <th class="px-4 py-3 font-medium text-right">Applicants</th>
                <th class="px-6 py-3 font-medium text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @forelse($jobs as $job)
                <tr class="hover:bg-slate-50">
                    <td class="px-6 py-4">
                        <div class="font-medium text-slate-900">{{ $job->title }}</div>
                        <div class="font-mono text-xs text-slate-500">
                            {{ $job->code }} · {{ ucfirst(str_replace('_', ' ', $job->employment_type)) }}
                            · <span class="font-sans {{ $job->usesCustomWorkflow() ? 'text-blue-700 font-medium' : 'text-slate-500' }}">{{ $job->usesCustomWorkflow() ? 'Custom Workflow (' . count($job->custom_workflow) . ' stages)' : 'Default Workflow' }}</span>
                            · <span class="font-sans text-slate-600">Form: {{ $job->applicationForm?->name ?? 'Default Application Form' }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-4 text-slate-600">{{ $job->department }} · {{ $job->location }}</td>
                    <td class="px-4 py-4 text-xs font-medium {{ $job->status === 'active' ? 'text-emerald-700' : 'text-slate-500' }}">
                        {{ ucfirst($job->status) }}
                    </td>
                    <td class="px-4 py-4 text-right font-mono font-semibold text-slate-900">
                        <a href="{{ route('admin.applications.index', ['job_id' => $job->id]) }}" class="hover:text-blue-700 underline-offset-2 hover:underline">
                            {{ $job->applications_count }}
                        </a>
                    </td>
                    <td class="px-6 py-4 text-right whitespace-nowrap space-x-3">
                        <form method="POST" action="{{ route('admin.jobs.toggle', $job) }}" class="inline">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="text-xs font-medium text-slate-700 hover:text-slate-900 underline-offset-2 hover:underline">
                                {{ $job->status === 'active' ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                        <a href="{{ route('admin.jobs.edit', $job) }}" class="text-xs font-medium text-blue-700 hover:underline">Edit</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-6 py-10 text-center text-slate-500">No job openings found. Create your first job opening to start receiving applications.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $jobs->links() }}</div>
@endsection
