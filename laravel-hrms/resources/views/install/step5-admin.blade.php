@extends('layouts.installer')
@section('step_number', '5')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 5: Create Super Admin Account</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Provision the primary administrator account. Completing this step locks the web installer.</p>

<form method="POST" action="{{ route('install.step5.save') }}" class="space-y-4">
    @csrf
    <div>
        <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
        <input type="text" name="company_name" value="{{ old('company_name', 'Meridian Technologies') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
    </div>
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Full Name</label>
            <input type="text" name="name" value="{{ old('name') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Work Email</label>
            <input type="email" name="email" value="{{ old('email') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password (min 8 chars)</label>
            <input type="password" name="password" required minlength="8" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Confirm Password</label>
            <input type="password" name="password_confirmation" required minlength="8" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <a href="{{ route('install.step4') }}" class="text-sm text-slate-600 hover:text-slate-900">Back</a>
        <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
            Finish Installation
        </button>
    </div>
</form>
@endsection
