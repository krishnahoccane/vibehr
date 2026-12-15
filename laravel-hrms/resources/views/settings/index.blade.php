@extends('layouts.admin')
@section('title', 'Settings — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Settings / ' . ucfirst($activeTab))

@section('content')
<div class="mb-6">
    <h1 class="font-display text-2xl font-bold text-slate-900">System Settings</h1>
    <p class="text-sm text-slate-500 mt-1">Manage appearance, company branding, Firebase Mobile OTP, SMTP mail, and optional Redis.</p>
</div>

{{-- Settings Sub-Navigation Tabs --}}
<div class="flex flex-wrap items-center gap-1 border-b border-slate-200 mb-6">
    @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('admin.settings.appearance.edit') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors {{ $activeTab === 'appearance' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            Appearance
        </a>
    @endif
    <a href="{{ route('admin.settings.index', ['tab' => 'firebase']) }}"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors {{ $activeTab === 'firebase' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
        Firebase OTP
    </a>
    <a href="{{ route('admin.settings.index', ['tab' => 'smtp']) }}"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors {{ $activeTab === 'smtp' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
        SMTP Mail
    </a>
    <a href="{{ route('admin.settings.index', ['tab' => 'redis']) }}"
        class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors {{ $activeTab === 'redis' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
        Redis
    </a>
</div>

<div class="space-y-6 max-w-4xl">
    @if($activeTab === 'appearance' && auth()->user()->isSuperAdmin())
        {{-- Settings > Appearance (Super Admin Only) --}}
        <form method="POST" action="{{ route('admin.settings.appearance') }}" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-lg p-6 space-y-7">
            @csrf
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                <div>
                    <h2 class="font-display text-base font-semibold text-slate-900">Appearance &amp; Company Branding</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Super Admins can change the color theme, navigation menu style, login page style, and company details anytime.</p>
                </div>
                <a href="{{ route('login') }}" target="_blank" class="text-xs font-medium hrms-accent-text hover:underline whitespace-nowrap shrink-0">View Login Page &rarr;</a>
            </div>

            {{-- Company Information --}}
            <div class="space-y-4">
                <h3 class="font-display text-sm font-semibold text-slate-900">Company Information</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
                        <input type="text" name="company_name" value="{{ old('company_name', $branding['company_name']) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Company Tagline</label>
                        <input type="text" name="company_tagline" value="{{ old('company_tagline', $branding['company_tagline']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">HR Contact Email</label>
                        <input type="email" name="company_email" value="{{ old('company_email', $branding['company_email']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Phone Number</label>
                        <input type="text" name="company_phone" value="{{ old('company_phone', $branding['company_phone']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Company Website</label>
                        <input type="url" name="company_website" value="{{ old('company_website', $branding['company_website']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Company Logo (PNG/JPG/SVG)</label>
                        <input type="file" name="company_logo" accept=".png,.jpg,.jpeg,.svg,.webp" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Office Address</label>
                    <input type="text" name="company_address" value="{{ old('company_address', $branding['company_address']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
            </div>

            {{-- Color Theme Cards --}}
            <div class="space-y-3">
                <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Color Theme</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach($themes as $key => $theme)
                        <label class="relative block border border-slate-200 rounded-md p-3.5 cursor-pointer hover:border-slate-400 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50/40">
                            <input type="radio" name="ui_theme" value="{{ $key }}" {{ old('ui_theme', $branding['ui_theme']) === $key ? 'checked' : '' }} class="sr-only">
                            <div class="flex items-center gap-2 mb-1.5">
                                <span class="w-4 h-4 rounded-sm border border-black/15 inline-block shrink-0" style="background-color: {{ $theme['accent_hex'] }}"></span>
                                <span class="text-xs font-semibold text-slate-900">{{ $theme['name'] }}</span>
                            </div>
                            <p class="text-[11px] text-slate-500 leading-relaxed">{{ $theme['description'] }}</p>
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Menu / Navigation Style Cards --}}
            <div class="space-y-3">
                <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Menu / Navigation Style</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach($menuStyles as $key => $style)
                        <label class="relative block border border-slate-200 rounded-md p-3.5 cursor-pointer hover:border-slate-400 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50/40">
                            <input type="radio" name="menu_style" value="{{ $key }}" {{ old('menu_style', $branding['menu_style']) === $key ? 'checked' : '' }} class="sr-only">
                            <div class="text-xs font-semibold text-slate-900">{{ $style['name'] }}</div>
                            <p class="text-[11px] text-slate-500 mt-1">{{ $style['description'] }}</p>
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Login Page Style Cards --}}
            <div class="space-y-3">
                <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Login Page Style</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach($loginStyles as $key => $style)
                        <label class="relative block border border-slate-200 rounded-md p-3.5 cursor-pointer hover:border-slate-400 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50/40">
                            <input type="radio" name="login_style" value="{{ $key }}" {{ old('login_style', $branding['login_style']) === $key ? 'checked' : '' }} class="sr-only">
                            <div class="text-xs font-semibold text-slate-900">{{ $style['name'] }}</div>
                            <p class="text-[11px] text-slate-500 mt-1">{{ $style['description'] }}</p>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="flex justify-end pt-2 border-t border-slate-200">
                <button type="submit" class="px-5 py-2.5 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">
                    Save Appearance &amp; Company Info
                </button>
            </div>
        </form>
    @elseif($activeTab === 'smtp')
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
    @elseif($activeTab === 'redis')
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
    @else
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
                <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">
                    Save Firebase OTP Details
                </button>
            </div>
        </form>
    @endif
</div>
@endsection
