@extends('layouts.public')
@section('title', 'Track Application Status — ' . $branding['company_name'])

@section('content')
<div class="max-w-3xl mx-auto">
    <h1 class="font-display text-2xl font-bold text-slate-900">Real-Time Application Status Tracker</h1>
    <p class="text-sm text-slate-600 mt-1 mb-6">Enter your unique tracking code to follow your live status as HR progresses your application.</p>

    <form method="GET" action="{{ route('careers.track.form') }}" class="flex gap-2 mb-8">
        <input type="text" name="code" value="{{ $application?->tracking_code ?? request('code') }}" placeholder="APP-2026-12345" required
            class="flex-1 px-4 py-2.5 border border-slate-300 bg-white rounded-md text-sm font-mono uppercase">
        <button type="submit" class="px-5 py-2.5 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">
            Track Status
        </button>
    </form>

    @if($application)
        <div class="bg-white border border-slate-200 rounded-lg p-6 space-y-6" data-tracking-code="{{ $application->tracking_code }}">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                <div>
                    <div class="font-mono text-xs text-slate-500">{{ $application->tracking_code }}</div>
                    <h2 class="font-display text-xl font-bold text-slate-900 mt-0.5">{{ $application->full_name }}</h2>
                    <div class="text-sm text-slate-600">{{ $application->jobPosting->title }} · {{ $application->jobPosting->department }}</div>
                </div>
                <div class="text-right">
                    <div class="text-xs text-slate-500">Current Stage</div>
                    <div id="live-status-label" class="text-base font-semibold text-blue-700">{{ $application->statusLabel() }}</div>
                    <div id="live-updated-at" class="font-mono text-[11px] text-slate-400 mt-0.5">Live sync enabled</div>
                </div>
            </div>

            <ol id="workflow-stepper" class="grid grid-cols-2 md:grid-cols-{{ min(max(count($stages), 2), 6) }} gap-2">
                @foreach($stages as $idx => $stage)
                    @php
                        $currentIdx = $application->stepIndex();
                        $done = $currentIdx >= $idx && $currentIdx !== -1;
                    @endphp
                    <li data-stage-index="{{ $idx }}" class="border rounded-md p-2.5 text-xs {{ $done ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold' : 'border-slate-200 bg-slate-50 text-slate-500' }}">
                        <div class="font-mono text-[10px]">0{{ $idx + 1 }}</div>
                        <div class="mt-0.5 leading-snug">{{ $stage['label'] }}</div>
                    </li>
                @endforeach
            </ol>

            <div>
                <h3 class="font-display text-sm font-semibold text-slate-900 mb-3">Status Updates</h3>
                <ul id="live-timeline" class="divide-y divide-slate-200 border border-slate-200 rounded-md">
                    @foreach($application->statusHistories as $item)
                        <li class="p-4">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-900">{{ $application->stageLabelFor($item->to_status) }}</span>
                                <span class="font-mono text-slate-500">{{ $item->created_at->format('M d, Y H:i') }}</span>
                            </div>
                            <p class="text-sm text-slate-600 mt-1">{{ $item->notes }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <script>
        (function () {
            const code = @json($application->tracking_code);
            const endpoint = @json(route('careers.track.json', $application->tracking_code));

            async function pollStatus() {
                try {
                    const res = await fetch(endpoint, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const data = await res.json();
                    document.getElementById('live-status-label').textContent = data.status_label;
                    document.getElementById('live-updated-at').textContent = 'Synced ' + new Date().toLocaleTimeString();

                    document.querySelectorAll('#workflow-stepper [data-stage-index]').forEach(function (el) {
                        const idx = parseInt(el.getAttribute('data-stage-index'), 10);
                        const active = data.step_index >= idx && data.step_index !== -1;
                        el.className = 'border rounded-md p-2.5 text-xs ' + (active
                            ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold'
                            : 'border-slate-200 bg-slate-50 text-slate-500');
                    });

                    const timelineEl = document.getElementById('live-timeline');
                    timelineEl.innerHTML = data.timeline.map(function (entry) {
                        const div = document.createElement('div');
                        div.textContent = entry.notes || '';
                        const safeNotes = div.innerHTML;
                        return '<li class="p-4"><div class="flex items-center justify-between text-xs">'
                            + '<span class="font-semibold text-slate-900">' + entry.to_status + '</span>'
                            + '<span class="font-mono text-slate-500">' + entry.timestamp + '</span></div>'
                            + '<p class="text-sm text-slate-600 mt-1">' + safeNotes + '</p></li>';
                    }).join('');
                } catch (e) {
                    // Silent retry on next poll interval
                }
            }

            setInterval(pollStatus, 5000);
        })();
        </script>
    @endif
</div>
@endsection
