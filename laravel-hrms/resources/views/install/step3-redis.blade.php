@extends('layouts.installer')
@section('step_number', '3')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 3: Connect Redis (Optional)</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Accelerate sessions and caching with Redis, or skip this step to use MySQL database storage.</p>

<form method="POST" action="{{ route('install.step3.save') }}" class="space-y-4">
    @csrf
    <div class="grid grid-cols-3 gap-4">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">Redis Host</label>
            <input type="text" name="redis_host" value="{{ old('redis_host', '127.0.0.1') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="redis_port" value="{{ old('redis_port', 6379) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
        </div>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-700 mb-1">Password (Leave blank if none)</label>
        <input type="password" name="redis_password" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <a href="{{ route('install.step2') }}" class="text-sm text-slate-600 hover:text-slate-900">Back</a>
        <div class="flex items-center gap-3">
            <button type="submit" form="skip-redis-form" class="px-4 py-2.5 border border-slate-300 text-slate-700 text-sm font-medium rounded-md hover:bg-slate-50">
                Skip Redis
            </button>
            <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
                Connect Redis
            </button>
        </div>
    </div>
</form>

<form id="skip-redis-form" method="POST" action="{{ route('install.step3.skip') }}" class="hidden">@csrf</form>
@endsection
