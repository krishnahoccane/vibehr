@extends('layouts.installer')
@section('step_number', '6')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 6: Theme, Login Page, Menu Style &amp; Company Information</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Personalize the look, navigation style, login experience, and company profile for your HRMS. Completing this step locks the web installer.</p>

<form method="POST" action="{{ route('install.step6.save') }}" enctype="multipart/form-data" class="space-y-8">
    @csrf

    {{-- 1. Company Information --}}
    <div class="space-y-4">
        <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Company Information</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
                <input type="text" name="company_name" value="{{ old('company_name') }}" placeholder="Enter your company name" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Company Tagline</label>
                <input type="text" name="company_tagline" value="{{ old('company_tagline', 'Modern People Operations & Talent Acquisition') }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">HR Contact Email</label>
                <input type="email" name="company_email" value="{{ old('company_email') }}" placeholder="hr@company.com" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Phone Number</label>
                <input type="text" name="company_phone" value="{{ old('company_phone') }}" placeholder="+1 (512) 555-0190" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Company Website</label>
                <input type="url" name="company_website" value="{{ old('company_website') }}" placeholder="https://company.com" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Company Logo (PNG/JPG/SVG, optional)</label>
                <input type="file" name="company_logo" accept=".png,.jpg,.jpeg,.svg,.webp" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white">
            </div>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Office Address</label>
            <input type="text" name="company_address" value="{{ old('company_address') }}" placeholder="400 Congress Ave, Austin, TX" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>

    {{-- 2. Theme Selection --}}
    <div class="space-y-3">
        <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Select Color Theme</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($themes as $key => $theme)
                <label class="relative block border border-slate-200 rounded-md p-3.5 cursor-pointer hover:border-slate-400 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50/40">
                    <input type="radio" name="ui_theme" value="{{ $key }}" {{ old('ui_theme', 'slate-cobalt') === $key ? 'checked' : '' }} class="sr-only">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="w-5 h-5 rounded-sm border border-black/10 inline-block" style="background-color: {{ $theme['accent_hex'] }}"></span>
                        <span class="text-xs font-semibold text-slate-900">{{ $theme['name'] }}</span>
                    </div>
                    <p class="text-[11px] text-slate-500 leading-relaxed">{{ $theme['description'] }}</p>
                </label>
            @endforeach
        </div>
    </div>

    {{-- 3. Menu / Navigation Style --}}
    <div class="space-y-3">
        <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Select Menu / Navigation Style</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach($menuStyles as $key => $style)
                <label class="relative block border border-slate-200 rounded-md p-3.5 cursor-pointer hover:border-slate-400 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50/40">
                    <input type="radio" name="menu_style" value="{{ $key }}" {{ old('menu_style', 'sidebar-light') === $key ? 'checked' : '' }} class="sr-only">
                    <div class="text-xs font-semibold text-slate-900">{{ $style['name'] }}</div>
                    <p class="text-[11px] text-slate-500 mt-1">{{ $style['description'] }}</p>
                </label>
            @endforeach
        </div>
    </div>

    {{-- 4. Login Page Style --}}
    <div class="space-y-3">
        <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Select Login Page Style</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach($loginStyles as $key => $style)
                <label class="relative block border border-slate-200 rounded-md p-3.5 cursor-pointer hover:border-slate-400 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50/40">
                    <input type="radio" name="login_style" value="{{ $key }}" {{ old('login_style', 'split-brand') === $key ? 'checked' : '' }} class="sr-only">
                    <div class="text-xs font-semibold text-slate-900">{{ $style['name'] }}</div>
                    <p class="text-[11px] text-slate-500 mt-1">{{ $style['description'] }}</p>
                </label>
            @endforeach
        </div>
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <a href="{{ route('install.step5') }}" class="text-sm text-slate-600 hover:text-slate-900">Back</a>
        <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
            Finish Installation &amp; Launch HRMS
        </button>
    </div>
</form>
@endsection
