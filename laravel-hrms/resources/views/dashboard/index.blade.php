@extends('layouts.admin')
@section('title', 'Dashboard — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Dashboard')

@section('header_actions')
    @if(auth()->user()->hasPermission('jobs.create'))
        <a href="{{ route('admin.jobs.create') }}" class="px-4 py-2 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95 whitespace-nowrap">
            Create Job Opening
        </a>
    @endif
@endsection

@section('content')
<div class="mb-8">
    <h1 class="font-display text-2xl font-bold text-slate-900">Recruitment Dashboard</h1>
    <p class="text-sm text-slate-500 mt-1">Real-time overview of open requisitions, candidate funnel, and workflow activity.</p>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <div class="bg-white border border-slate-200 rounded-lg p-5">
        <div class="text-xs font-medium text-slate-500">Active Jobs</div>
        <div class="mt-2 text-2xl font-bold font-mono text-slate-900">{{ $metrics['active_jobs'] }}</div>
        <div class="mt-1 text-xs text-slate-500">{{ $metrics['inactive_jobs'] }} inactive</div>
    </div>
    <div class="bg-white border border-slate-200 rounded-lg p-5">
        <div class="text-xs font-medium text-slate-500">Total Applicants</div>
        <div class="mt-2 text-2xl font-bold font-mono text-slate-900">{{ $metrics['total_applications'] }}</div>
        <div class="mt-1 text-xs text-slate-500">Across all openings</div>
    </div>
    <div class="bg-white border border-slate-200 rounded-lg p-5">
        <div class="text-xs font-medium text-slate-500">Interviews Scheduled</div>
        <div class="mt-2 text-2xl font-bold font-mono text-slate-900">{{ $metrics['interviews_scheduled'] }}</div>
        <div class="mt-1 text-xs text-slate-500">{{ $metrics['offers_extended'] }} offers extended</div>
    </div>
    <div class="bg-white border border-slate-200 rounded-lg p-5">
        <div class="text-xs font-medium text-slate-500">Candidates Hired</div>
        <div class="mt-2 text-2xl font-bold font-mono text-emerald-700">{{ $metrics['hired_count'] }}</div>
        <div class="mt-1 text-xs text-slate-500">{{ $metrics['roles_count'] }} configured RBAC roles</div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-display text-base font-semibold text-slate-900">Recent Applications</h2>
            <a href="{{ route('admin.applications.index') }}" class="text-xs font-medium text-blue-700 hover:underline">View all</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3 font-medium">Candidate</th>
                        <th class="px-4 py-3 font-medium">Role</th>
                        <th class="px-4 py-3 font-medium">Stage</th>
                        <th class="px-6 py-3 font-medium text-right">Applied</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($recentApplications as $app)
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-3">
                                <a href="{{ route('admin.applications.show', $app) }}" class="font-medium text-slate-900 hover:text-blue-700">{{ $app->full_name }}</a>
                                <div class="font-mono text-xs text-slate-500">{{ $app->tracking_code }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $app->jobPosting->title }}</td>
                            <td class="px-4 py-3 text-xs font-medium text-slate-800">{{ $app->status->label() }}</td>
                            <td class="px-6 py-3 text-right font-mono text-xs text-slate-500">{{ $app->created_at->format('M d, Y') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-8 text-center text-slate-500">No applications received yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-lg p-6">
        <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Hiring Funnel</h2>
        <div class="space-y-3">
            @foreach($stageCounts as $row)
                <div>
                    <div class="flex items-center justify-between text-xs mb-1">
                        <span class="text-slate-700 font-medium">{{ $row['label'] }}</span>
                        <span class="font-mono text-slate-900">{{ $row['count'] }}</span>
                    </div>
                    @php
                        $pct = $metrics['total_applications'] > 0 ? round(($row['count'] / $metrics['total_applications']) * 100) : 0;
                    @endphp
                    <div class="h-2 bg-slate-100 rounded overflow-hidden">
                        <div class="h-full bg-blue-700" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
