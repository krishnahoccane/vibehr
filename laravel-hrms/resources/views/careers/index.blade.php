@extends('layouts.public')
@section('title', 'Open Positions — ' . $branding['company_name'])

@section('content')
<div class="flex flex-col md:flex-row md:items-end justify-between gap-4 pb-8 border-b border-slate-200 mb-8">
    <div class="max-w-2xl">
        <h1 class="font-display text-3xl font-bold tracking-tight text-slate-900">Open Positions at {{ $branding['company_name'] }}</h1>
        <p class="text-slate-600 mt-2">Apply online with mobile OTP verification and follow every stage of your application in real time.</p>
    </div>
    <a href="{{ route('careers.track.form') }}" class="px-4 py-2.5 border border-slate-300 bg-white text-slate-800 text-sm font-medium rounded-md hover:bg-slate-50 whitespace-nowrap shrink-0">
        Track Existing Application
    </a>
</div>

<div class="divide-y divide-slate-200 bg-white border border-slate-200 rounded-lg">
    @forelse($jobs as $job)
        <div class="p-6 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-slate-50/70 transition-colors">
            <div>
                <h2 class="font-display text-lg font-semibold text-slate-900">{{ $job->title }}</h2>
                <div class="text-xs text-slate-500 mt-1 flex flex-wrap items-center gap-2">
                    <span>{{ $job->department }}</span>
                    <span>·</span>
                    <span>{{ $job->location }}</span>
                    <span>·</span>
                    <span>{{ ucfirst(str_replace('_', ' ', $job->employment_type)) }}</span>
                    <span>·</span>
                    <span>{{ ucfirst($job->work_mode) }}</span>
                    @if($job->salary_range)
                        <span>·</span>
                        <span class="font-mono">{{ $job->salary_range }}</span>
                    @endif
                </div>
                <p class="text-sm text-slate-600 mt-2 max-w-2xl">{{ $job->summary }}</p>
            </div>
            <a href="{{ route('careers.show', $job->slug) }}" class="px-5 py-2.5 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95 whitespace-nowrap shrink-0">
                View &amp; Apply
            </a>
        </div>
    @empty
        <div class="p-12 text-center text-slate-500">There are currently no active job openings. Please check back soon.</div>
    @endforelse
</div>
@endsection
