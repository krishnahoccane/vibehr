@extends('layouts.installer')
@section('step_number', '2')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 2: Connect MySQL Database</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Enter your MySQL 8 credentials. Submitting tests the connection, writes .env, runs migrations, and seeds roles.</p>

<form method="POST" action="{{ route('install.step2.save') }}" class="space-y-4">
    @csrf
    <div class="grid grid-cols-3 gap-4">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">Database Host</label>
            <input type="text" name="db_host" value="{{ old('db_host', '127.0.0.1') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="db_port" value="{{ old('db_port', 3306) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
        </div>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-700 mb-1">Database Name</label>
        <input type="text" name="db_database" value="{{ old('db_database', 'meridian_hrms') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
    </div>
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Username</label>
            <input type="text" name="db_username" value="{{ old('db_username', 'root') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
            <input type="password" name="db_password" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <a href="{{ route('install.step1') }}" class="text-sm text-slate-600 hover:text-slate-900">Back</a>
        <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
            Test Connection &amp; Run Migrations
        </button>
    </div>
</form>
@endsection
