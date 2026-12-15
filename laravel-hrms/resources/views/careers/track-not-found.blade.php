@extends('layouts.public')
@section('title', 'Incorrect Tracking Number — ' . $branding['company_name'])

@section('content')
<div class="max-w-2xl mx-auto py-8">
    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
        {{-- Top Accent Strip --}}
        <div class="h-1.5 w-full hrms-accent-bg"></div>

        <div class="p-8 sm:p-10">
            {{-- Icon + Status Header --}}
            <div class="flex flex-col items-center text-center">
                <div class="w-14 h-14 rounded-full bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-700 mb-5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.3-4.3"></path>
                        <path d="M11 8v3"></path>
                        <path d="M11 14h.01"></path>
                    </svg>
                </div>

                <div class="text-xs font-mono uppercase tracking-wider text-amber-700 font-semibold">Tracking Lookup Failed</div>
                <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 mt-1.5">
                    Incorrect Application Tracking Number
                </h1>
                <p class="text-sm text-slate-600 mt-2.5 max-w-md leading-relaxed">
                    We couldn&rsquo;t locate a candidate record at <strong class="text-slate-900">{{ $branding['company_name'] }}</strong> matching the tracking code you entered.
                </p>

                @if(!empty($enteredCode))
                    <div class="mt-5 inline-flex items-center gap-2.5 px-4 py-2 rounded-md border border-slate-200 bg-slate-50">
                        <span class="text-xs text-slate-500">Entered Code:</span>
                        <span class="font-mono text-sm font-semibold text-slate-900 tracking-wide">{{ $enteredCode }}</span>
                    </div>
                @endif
            </div>

            {{-- Try Another Tracking Number Form --}}
            <div class="mt-8 pt-7 border-t border-slate-200">
                <label for="retry-tracking-code" class="block text-xs font-semibold text-slate-700 mb-2">
                    Try another application tracking number
                </label>
                <form method="GET" action="{{ route('careers.track.form') }}" class="flex flex-col sm:flex-row gap-2.5">
                    <input
                        id="retry-tracking-code"
                        type="text"
                        name="code"
                        value="{{ $enteredCode ?? '' }}"
                        placeholder="APP-{{ date('Y') }}-12345"
                        required
                        autofocus
                        class="flex-1 px-4 py-2.5 border border-slate-300 bg-white rounded-md text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-slate-900/15 focus:border-slate-500"
                    >
                    <button type="submit" class="px-5 py-2.5 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95 whitespace-nowrap shrink-0">
                        Check Tracking ID
                    </button>
                </form>
            </div>

            {{-- Helpful Verification Checklist --}}
            <div class="mt-6 rounded-lg border border-slate-200 bg-slate-50/70 p-5">
                <h2 class="font-display text-xs font-semibold uppercase tracking-wide text-slate-700 mb-3">
                    Quick things to check
                </h2>
                <ul class="space-y-2 text-xs text-slate-600">
                    <li class="flex items-start gap-2.5">
                        <span class="font-mono text-slate-400 mt-0.5">01</span>
                        <span>Confirm the format starts with <code class="font-mono text-slate-800 bg-white px-1.5 py-0.5 rounded border border-slate-200">APP-{{ date('Y') }}-XXXXX</code> including hyphens.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="font-mono text-slate-400 mt-0.5">02</span>
                        <span>Check for commonly confused characters (such as the number <code class="font-mono text-slate-800">0</code> vs. letter <code class="font-mono text-slate-800">O</code>) and extra spaces.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="font-mono text-slate-400 mt-0.5">03</span>
                        <span>Copy the tracking ID directly from your submission confirmation screen or email from {{ $branding['company_name'] }}.</span>
                    </li>
                </ul>
            </div>

            {{-- Bottom Navigation Actions --}}
            <div class="mt-7 pt-6 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('careers.index') }}" class="px-4 py-2 border border-slate-300 bg-white text-slate-800 text-xs font-medium rounded-md hover:bg-slate-50 whitespace-nowrap">
                    &larr; Browse Open Positions
                </a>
                <div class="flex items-center gap-4 text-xs">
                    @if(!empty($branding['company_email']))
                        <a href="mailto:{{ $branding['company_email'] }}?subject={{ rawurlencode('Application Tracking Assistance (' . ($enteredCode ?? '') . ')') }}"
                           class="font-medium hrms-accent-text hover:underline whitespace-nowrap">
                            Contact {{ $branding['company_name'] }} HR
                        </a>
                    @endif
                    <a href="{{ route('careers.track.form') }}" class="text-slate-500 hover:text-slate-800 whitespace-nowrap">
                        Clear Search
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
