@extends('layouts.installer')
@section('step_number', '4')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 4: SMTP Mail Credentials</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Configure outbound SMTP for interview invitations and real-time candidate workflow notifications.</p>

<form method="POST" action="{{ route('install.step4.save') }}" class="space-y-4">
    @csrf
    <div class="grid grid-cols-3 gap-4">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host</label>
            <input type="text" name="mail_host" value="{{ old('mail_host', 'smtp.mailgun.org') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="mail_port" value="{{ old('mail_port', 587) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
        </div>
    </div>
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Username</label>
            <input type="text" name="mail_username" value="{{ old('mail_username') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Password</label>
            <input type="password" name="mail_password" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>
    <div class="grid grid-cols-3 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Encryption</label>
            <select name="mail_encryption" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                <option value="tls">TLS</option>
                <option value="ssl">SSL</option>
                <option value="none">None</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Email</label>
            <input type="email" name="mail_from_address" value="{{ old('mail_from_address', 'hr@company.com') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Name</label>
            <input type="text" name="mail_from_name" value="{{ old('mail_from_name') }}" placeholder="Company HR Team" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <a href="{{ route('install.step3') }}" class="text-sm text-slate-600 hover:text-slate-900">Back</a>
        <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
            Verify SMTP &amp; Continue
        </button>
    </div>
</form>
@endsection
