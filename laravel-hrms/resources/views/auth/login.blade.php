<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — {{ $branding['company_name'] }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root { --hrms-accent: {{ $branding['theme']['accent_hex'] }}; }
        body { font-family: 'Public Sans', sans-serif; }
        h1, h2, .font-display { font-family: 'Plus Jakarta Sans', sans-serif; }
        .hrms-accent-bg { background-color: var(--hrms-accent); }
        .hrms-accent-text { color: var(--hrms-accent); }
    </style>
</head>
@php
    $style = $branding['login_style'] ?? 'split-brand';
    $theme = $branding['theme'];
@endphp
<body class="{{ $theme['canvas_bg'] }} min-h-screen text-slate-900">
    @if($style === 'split-brand')
        <div class="min-h-screen grid grid-cols-1 lg:grid-cols-2">
            <div class="{{ $theme['panel_dark'] }} text-white p-12 flex flex-col justify-between">
                <div>
                    <div class="font-display text-2xl font-bold tracking-tight flex items-center gap-3">
                        @if(!empty($branding['company_logo_url']))
                            <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-9 w-9 rounded object-contain bg-white/95 p-1">
                        @endif
                        <span>{{ $branding['company_name'] }}</span>
                    </div>
                    <p class="text-white/75 text-sm mt-2 max-w-md">{{ $branding['company_tagline'] }}</p>
                </div>
                <div class="space-y-4 max-w-md">
                    <h2 class="font-display text-3xl font-bold leading-tight">Unified HR Operations &amp; Candidate Workflow</h2>
                    <p class="text-sm text-white/70">Manage requisitions, role-based permissions, OTP-verified applications, and interview schedules in one workspace.</p>
                </div>
                <div class="text-xs text-white/60">
                    {{ $branding['company_address'] ?: $branding['company_email'] }}
                </div>
            </div>
            <div class="flex items-center justify-center p-8 bg-white">
                <div class="w-full max-w-md">
                    <h1 class="font-display text-2xl font-bold text-slate-900">Staff Sign In</h1>
                    <p class="text-sm text-slate-500 mt-1 mb-6">Enter your work credentials to continue.</p>
                    @include('auth._form')
                </div>
            </div>
        </div>
    @elseif($style === 'editorial-sidebar')
        <div class="min-h-screen grid grid-cols-1 lg:grid-cols-12">
            <div class="lg:col-span-5 bg-white border-r border-slate-200 p-10 flex flex-col justify-between">
                <div class="font-display text-lg font-bold text-slate-900 flex items-center gap-2.5">
                    @if(!empty($branding['company_logo_url']))
                        <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-8 w-8 rounded object-contain">
                    @endif
                    <span>{{ $branding['company_name'] }}</span>
                </div>
                <div class="max-w-sm w-full mx-auto py-8">
                    <h1 class="font-display text-2xl font-bold text-slate-900">Welcome back</h1>
                    <p class="text-sm text-slate-500 mt-1 mb-6">Sign in to manage hiring workflows and team roles.</p>
                    @include('auth._form')
                </div>
                <div class="text-xs text-slate-500">{{ $branding['company_email'] }}</div>
            </div>
            <div class="hidden lg:flex lg:col-span-7 {{ $theme['panel_dark'] }} text-white p-14 items-end">
                <div class="max-w-lg">
                    <div class="text-xs font-medium text-white/70 mb-2">Human Resource Management Suite</div>
                    <h2 class="font-display text-3xl font-bold leading-snug">{{ $branding['company_tagline'] }}</h2>
                </div>
            </div>
        </div>
    @elseif($style === 'elevated-banner')
        <div class="min-h-screen flex flex-col">
            <div class="{{ $theme['panel_dark'] }} text-white pt-14 pb-28 px-6 text-center">
                <div class="font-display text-2xl font-bold inline-flex items-center justify-center gap-3">
                    @if(!empty($branding['company_logo_url']))
                        <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-9 w-9 rounded object-contain bg-white/95 p-1">
                    @endif
                    <span>{{ $branding['company_name'] }}</span>
                </div>
                <p class="text-sm text-white/75 mt-1">{{ $branding['company_tagline'] }}</p>
            </div>
            <div class="-mt-20 px-6 pb-12 flex-1 flex items-start justify-center">
                <div class="w-full max-w-md bg-white border border-slate-200 rounded-lg p-8 shadow-sm">
                    <h1 class="font-display text-xl font-bold text-slate-900">Sign in to HR Workspace</h1>
                    <p class="text-sm text-slate-500 mt-1 mb-6">Authorized personnel only.</p>
                    @include('auth._form')
                </div>
            </div>
        </div>
    @else
        {{-- centered-card --}}
        <div class="min-h-screen flex items-center justify-center p-6">
            <div class="w-full max-w-md bg-white border border-slate-200 rounded-lg p-8">
                <div class="font-display text-lg font-bold hrms-accent-text flex items-center gap-2.5">
                    @if(!empty($branding['company_logo_url']))
                        <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-8 w-8 rounded object-contain">
                    @endif
                    <span>{{ $branding['company_name'] }}</span>
                </div>
                <h1 class="font-display text-xl font-bold text-slate-900 mt-2">Sign in to your account</h1>
                <p class="text-sm text-slate-500 mt-1 mb-6">{{ $branding['company_tagline'] }}</p>
                @include('auth._form')
            </div>
        </div>
    @endif
</body>
</html>
