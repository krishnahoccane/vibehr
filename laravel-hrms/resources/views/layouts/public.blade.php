<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $branding['company_name'] . ' Careers')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root { --hrms-accent: {{ $branding['theme']['accent_hex'] }}; }
        body { font-family: 'Public Sans', sans-serif; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', sans-serif; }
        .hrms-accent-bg { background-color: var(--hrms-accent); }
        .hrms-accent-text { color: var(--hrms-accent); }
    </style>
</head>
<body class="{{ $branding['theme']['canvas_bg'] }} text-slate-900 min-h-screen flex flex-col">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-6 h-16 flex items-center justify-between gap-8">
            <a href="{{ route('careers.index') }}" class="font-display text-lg font-bold text-slate-900 whitespace-nowrap shrink-0 flex items-center gap-2.5">
                @if(!empty($branding['company_logo_url']))
                    <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-7 w-7 rounded object-contain">
                @endif
                <span>{{ $branding['company_name'] }}</span>
            </a>
            <nav class="flex items-center gap-6 text-sm font-medium text-slate-600">
                <a href="{{ route('careers.index') }}" class="hover:text-slate-900 whitespace-nowrap">Open Positions</a>
                <a href="{{ route('careers.track.form') }}" class="hover:text-slate-900 whitespace-nowrap">Track Application</a>
            </nav>
            @auth
                <a href="{{ route('admin.dashboard') }}" class="px-4 py-2 text-xs font-medium hrms-accent-bg text-white rounded-md hover:opacity-95 whitespace-nowrap shrink-0">
                    Dashboard
                </a>
            @else
                <a href="{{ route('login') }}" class="px-4 py-2 text-xs font-medium bg-slate-900 text-white rounded-md hover:bg-slate-800 whitespace-nowrap shrink-0">
                    Login
                </a>
            @endauth
        </div>
    </header>

    <main class="flex-1 max-w-6xl w-full mx-auto px-6 py-10">
        @if(session('success'))
            <div class="mb-6 px-4 py-3 border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm rounded-md">{{ session('success') }}</div>
        @endif
        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500">
        &copy; {{ date('Y') }} {{ $branding['company_name'] }}. All rights reserved.
    </footer>
</body>
</html>
