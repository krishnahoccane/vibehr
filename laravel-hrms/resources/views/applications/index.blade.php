@extends('layouts.admin')
@section('title', 'Applications — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Applications')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
    <div>
        <h1 class="font-display text-2xl font-bold text-slate-900">Job Applications</h1>
        <p class="text-sm text-slate-500 mt-1">Review OTP-verified candidate submissions and advance them through the hiring workflow.</p>
    </div>
    <form method="GET" class="flex flex-wrap items-center gap-2">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Name, tracking ID, mobile..." class="px-3 py-2 border border-slate-300 rounded-md text-sm bg-white w-56">
        <select name="job_id" onchange="this.form.submit()" class="px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
            <option value="">All Jobs</option>
            @foreach($jobs as $job)
                <option value="{{ $job->id }}" {{ (string) request('job_id') === (string) $job->id ? 'selected' : '' }}>{{ $job->title }}</option>
            @endforeach
        </select>
        <select name="status" onchange="this.form.submit()" class="px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
            <option value="">All Workflow Stages</option>
            @foreach($statusOptions as $key => $label)
                <option value="{{ $key }}" {{ request('status') === $key ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </form>
</div>

<div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
            <tr>
                <th class="px-6 py-3 font-medium">Candidate</th>
                <th class="px-4 py-3 font-medium">Job Opening</th>
                <th class="px-4 py-3 font-medium">Mobile Verification</th>
                <th class="px-4 py-3 font-medium">Workflow Stage</th>
                <th class="px-6 py-3 font-medium text-right">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @forelse($applications as $app)
                <tr class="hover:bg-slate-50">
                    <td class="px-6 py-4">
                        <div class="font-medium text-slate-900">{{ $app->full_name }}</div>
                        <div class="font-mono text-xs text-slate-500">{{ $app->tracking_code }} · {{ $app->email }}</div>
                    </td>
                    <td class="px-4 py-4 text-slate-700">
                        <div>{{ $app->jobPosting->title }}</div>
                        @if($app->jobPosting->usesCustomWorkflow())
                            <div class="text-[11px] text-blue-700">Custom Workflow</div>
                        @endif
                    </td>
                    <td class="px-4 py-4 text-xs">
                        <div class="font-mono text-slate-800">{{ $app->mobile_number }}</div>
                        <div class="{{ $app->mobile_verified ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ $app->mobile_verified ? 'OTP Verified' : 'Unverified' }}
                        </div>
                    </td>
                    <td class="px-4 py-4 text-xs font-medium text-slate-900">{{ $app->statusLabel() }}</td>
                    <td class="px-6 py-4 text-right">
                        <a href="{{ route('admin.applications.show', $app) }}" class="text-xs font-medium text-blue-700 hover:underline">Manage Workflow</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-6 py-10 text-center text-slate-500">No applications match the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $applications->links() }}</div>
@endsection
