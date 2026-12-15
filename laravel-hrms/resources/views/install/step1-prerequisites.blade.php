@extends('layouts.installer')
@section('step_number', '1')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 1: Server &amp; PHP Prerequisites</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Verify PHP version, required MySQL extensions, and writable storage directories before installation.</p>

<div class="space-y-6">
    <div class="border border-slate-200 rounded-md divide-y divide-slate-200">
        <div class="px-4 py-3 flex items-center justify-between text-sm">
            <span class="font-medium text-slate-800">PHP Version (&gt;= 8.2.0)</span>
            <span class="font-mono text-xs {{ $phpVersionOk ? 'text-emerald-700' : 'text-red-700' }}">
                {{ PHP_VERSION }} — {{ $phpVersionOk ? 'Passed' : 'Upgrade Required' }}
            </span>
        </div>
        @foreach($extensions as $ext)
            <div class="px-4 py-2.5 flex items-center justify-between text-sm">
                <span class="text-slate-700">PHP Extension: <code class="font-mono text-xs">{{ $ext['name'] }}</code></span>
                <span class="text-xs font-medium {{ $ext['loaded'] ? 'text-emerald-700' : 'text-red-700' }}">
                    {{ $ext['loaded'] ? 'Installed' : 'Missing' }}
                </span>
            </div>
        @endforeach
    </div>

    <div class="border border-slate-200 rounded-md divide-y divide-slate-200">
        @foreach($directories as $dir)
            <div class="px-4 py-2.5 flex items-center justify-between text-sm">
                <span class="font-mono text-xs text-slate-700">{{ $dir['path'] }}</span>
                <span class="text-xs font-medium {{ $dir['writable'] ? 'text-emerald-700' : 'text-red-700' }}">
                    {{ $dir['writable'] ? 'Writable' : 'Permission Denied' }}
                </span>
            </div>
        @endforeach
    </div>

    <div class="flex justify-end pt-2">
        @if($allPassed)
            <a href="{{ route('install.step2') }}" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
                Continue to Database Setup
            </a>
        @else
            <button type="button" onclick="window.location.reload()" class="px-5 py-2.5 bg-slate-900 text-white text-sm font-medium rounded-md">
                Re-check Requirements
            </button>
        @endif
    </div>
</div>
@endsection
