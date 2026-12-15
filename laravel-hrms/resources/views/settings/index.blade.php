@extends('layouts.admin')
@section('title', 'Settings — Meridian HRMS')
@section('breadcrumb', 'HR Workspace / System Settings')

@section('content')
<div class="mb-6">
    <h1 class="font-display text-2xl font-bold text-slate-900">System Settings</h1>
    <p class="text-sm text-slate-500 mt-1">Manage Firebase Phone Auth credentials for candidate mobile OTP, SMTP mail, and optional Redis.</p>
</div>

<div class="space-y-6 max-w-4xl">
    {{-- Firebase Mobile OTP Configuration --}}
    <form method="POST" action="{{ route('admin.settings.firebase') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-4">
        @csrf
        <div class="flex items-start justify-between border-b border-slate-200 pb-4">
            <div>
                <h2 class="font-display text-base font-semibold text-slate-900">Firebase Mobile OTP Configuration</h2>
                <p class="text-xs text-slate-500 mt-0.5">Used on the public candidate application form to verify applicant mobile numbers via Firebase Phone Auth.</p>
            </div>
            <label class="flex items-center gap-2 text-xs font-medium text-slate-700">
                <input type="checkbox" name="firebase_otp_enabled" value="1" {{ $firebase['enabled'] ? 'checked' : '' }} class="rounded border-slate-300 text-blue-700">
                Require Mobile OTP
            </label>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Firebase API Key</label>
                <input type="text" name="firebase_api_key" value="{{ old('firebase_api_key', $firebase['apiKey']) }}" placeholder="AIzaSy..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Auth Domain</label>
                <input type="text" name="firebase_auth_domain" value="{{ old('firebase_auth_domain', $firebase['authDomain']) }}" placeholder="your-project.firebaseapp.com" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Project ID</label>
                <input type="text" name="firebase_project_id" value="{{ old('firebase_project_id', $firebase['projectId']) }}" placeholder="your-project-id" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Storage Bucket</label>
                <input type="text" name="firebase_storage_bucket" value="{{ old('firebase_storage_bucket', $firebase['storageBucket']) }}" placeholder="your-project.appspot.com" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Messaging Sender ID</label>
                <input type="text" name="firebase_messaging_sender_id" value="{{ old('firebase_messaging_sender_id', $firebase['messagingSenderId']) }}" placeholder="104829104829" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">App ID</label>
                <input type="text" name="firebase_app_id" value="{{ old('firebase_app_id', $firebase['appId']) }}" placeholder="1:104829104829:web:..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
        </div>

        <div class="flex justify-end pt-2">
            <button type="submit" class="px-5 py-2 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
                Save Firebase OTP Details
            </button>
        </div>
    </form>

    {{-- SMTP Settings --}}
    <form method="POST" action="{{ route('admin.settings.smtp') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-4">
        @csrf
        <div class="border-b border-slate-200 pb-4">
            <h2 class="font-display text-base font-semibold text-slate-900">SMTP Mail Settings</h2>
            <p class="text-xs text-slate-500 mt-0.5">Outbound email credentials for automated workflow status alerts.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host</label>
                <input type="text" name="mail_host" value="{{ $smtp['host'] }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
                <input type="number" name="mail_port" value="{{ $smtp['port'] }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Username</label>
                <input type="text" name="mail_username" value="{{ $smtp['username'] }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">New Password (optional)</label>
                <input type="password" name="mail_password" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">From Address</label>
                <input type="email" name="mail_from_address" value="{{ $smtp['from_address'] }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <input type="hidden" name="mail_encryption" value="{{ $smtp['encryption'] ?? 'tls' }}">
        </div>
        <div class="flex justify-end pt-2">
            <button type="submit" class="px-5 py-2 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800">
                Update SMTP
            </button>
        </div>
    </form>

    {{-- Optional Redis Settings --}}
    <form method="POST" action="{{ route('admin.settings.redis') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-4">
        @csrf
        <div class="flex items-start justify-between border-b border-slate-200 pb-4">
            <div>
                <h2 class="font-display text-base font-semibold text-slate-900">Redis Cache &amp; Session Driver (Optional)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Optional performance layer; disables cleanly back to MySQL database sessions.</p>
            </div>
            <label class="flex items-center gap-2 text-xs font-medium text-slate-700">
                <input type="checkbox" name="redis_enabled" value="1" {{ $redis['enabled'] ? 'checked' : '' }} class="rounded border-slate-300 text-blue-700">
                Enable Redis
            </label>
        </div>
        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Host</label>
                <input type="text" name="redis_host" value="{{ $redis['host'] }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
                <input type="number" name="redis_port" value="{{ $redis['port'] }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
                <input type="password" name="redis_password" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
        </div>
        <div class="flex justify-end pt-2">
            <button type="submit" class="px-5 py-2 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800">
                Save Redis Settings
            </button>
        </div>
    </form>
</div>
@endsection
