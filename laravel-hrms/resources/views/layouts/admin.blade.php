<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Meridian HRMS')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Public Sans', sans-serif; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex">
    <aside class="w-64 bg-white border-r border-slate-200 flex flex-col shrink-0">
        <div class="h-16 px-6 flex items-center border-b border-slate-200">
            <a href="{{ route('admin.dashboard') }}" class="font-display text-lg font-bold tracking-tight text-slate-900 whitespace-nowrap">
                Meridian HRMS
            </a>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 text-sm font-medium">
            @if(auth()->user()->hasPermission('dashboard.view'))
                <a href="{{ route('admin.dashboard') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('admin.dashboard') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">Dashboard</a>
            @endif
            @if(auth()->user()->hasPermission('jobs.view'))
                <a href="{{ route('admin.jobs.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('admin.jobs.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">Jobs</a>
            @endif
            @if(auth()->user()->hasPermission('applications.view'))
                <a href="{{ route('admin.applications.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('admin.applications.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">Applications</a>
            @endif
            @if(auth()->user()->hasPermission('roles.view'))
                <a href="{{ route('admin.roles.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('admin.roles.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">Roles &amp; Permissions</a>
            @endif
            @if(auth()->user()->hasPermission('settings.view'))
                <a href="{{ route('admin.settings.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('admin.settings.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">Settings</a>
            @endif
            <div class="pt-4 mt-4 border-t border-slate-200">
                <a href="{{ route('careers.index') }}" target="_blank" class="block px-3 py-2 rounded-md text-blue-700 hover:bg-blue-50">Public Careers Portal</a>
            </div>
        </nav>
        <div class="p-4 border-t border-slate-200 text-xs text-slate-600">
            <div class="font-medium text-slate-900 truncate">{{ auth()->user()->name }}</div>
            <div class="text-slate-500 mb-3">{{ auth()->user()->role->name }}</div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full py-1.5 px-3 border border-slate-200 rounded-md text-slate-700 hover:bg-slate-100 font-medium">Sign out</button>
            </form>
        </div>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
        <header class="h-16 bg-white border-b border-slate-200 px-8 flex items-center justify-between gap-6">
            <div class="text-sm text-slate-500 truncate">@yield('breadcrumb', 'Workspace')</div>
            <div class="flex items-center gap-3 shrink-0">@yield('header_actions')</div>
        </header>

        <main class="flex-1 p-8 max-w-7xl w-full mx-auto">
            @if(session('success'))
                <div class="mb-6 px-4 py-3 border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm rounded-md">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="mb-6 px-4 py-3 border border-red-200 bg-red-50 text-red-800 text-sm rounded-md">
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</body>
</html>
