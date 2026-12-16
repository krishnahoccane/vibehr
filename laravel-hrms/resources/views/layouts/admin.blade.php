<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $branding['company_name'])</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root { --hrms-accent: {{ $branding['theme']['accent_hex'] }}; }
        body { font-family: 'Public Sans', sans-serif; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
        .hrms-accent-bg { background-color: var(--hrms-accent); }
        .hrms-accent-text { color: var(--hrms-accent); }
    </style>
</head>
@php
    $menuStyle = $branding['menu_style'] ?? 'sidebar-light';
    $theme = $branding['theme'];
    $isHorizontal = $menuStyle === 'top-horizontal';
    $isDarkSidebar = $menuStyle === 'sidebar-dark';
    $isCompact = $menuStyle === 'sidebar-compact';
@endphp
<body class="{{ $theme['canvas_bg'] }} text-slate-900 min-h-screen {{ $isHorizontal ? 'flex flex-col' : 'flex' }}">
    @if($isHorizontal)
        <header class="{{ $theme['panel_dark'] }} text-white border-b border-white/10">
            <div class="max-w-7xl mx-auto px-6 h-16 flex items-center justify-between gap-8">
                <a href="{{ route('admin.dashboard') }}" class="font-display text-base font-bold tracking-tight whitespace-nowrap shrink-0 flex items-center gap-2.5">
                    @if(!empty($branding['company_logo_url']))
                        <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-7 w-7 rounded object-contain bg-white/90 p-0.5">
                    @endif
                    <span>{{ $branding['company_name'] }}</span>
                </a>
                <nav class="flex items-center gap-6 text-sm font-medium text-white/80 overflow-x-auto">
                    @if(auth()->user()->hasPermission('dashboard.view'))
                        <a href="{{ route('admin.dashboard') }}" class="whitespace-nowrap {{ request()->routeIs('admin.dashboard') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Dashboard</a>
                    @endif
                    @if(auth()->user()->hasPermission('jobs.view'))
                        <a href="{{ route('admin.jobs.index') }}" class="whitespace-nowrap {{ request()->routeIs('admin.jobs.*') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Jobs</a>
                    @endif
                    @if(auth()->user()->hasPermission('applications.view'))
                        <a href="{{ route('admin.applications.index') }}" class="whitespace-nowrap {{ request()->routeIs('admin.applications.*') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Applications</a>
                    @endif
                    @if(auth()->user()->hasPermission('forms.view'))
                        <a href="{{ route('admin.forms.index') }}" class="whitespace-nowrap {{ request()->routeIs('admin.forms.*') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Forms</a>
                    @endif
                    @if(auth()->user()->hasPermission('workflows.inbox') || auth()->user()->hasPermission('workflows.status'))
                        <a href="{{ route('admin.workflows.inbox') }}" class="whitespace-nowrap {{ request()->routeIs('admin.workflows.*') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Workflows</a>
                    @endif
                    @if(auth()->user()->hasPermission('roles.view'))
                        <a href="{{ route('admin.roles.index') }}" class="whitespace-nowrap {{ request()->routeIs('admin.roles.*') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Roles</a>
                    @endif
                    @if(auth()->user()->hasPermission('settings.view'))
                        <a href="{{ route('admin.settings.index') }}" class="whitespace-nowrap {{ request()->routeIs('admin.settings.*') ? 'text-white underline underline-offset-8' : 'hover:text-white' }}">Settings</a>
                    @endif
                </nav>
                <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 text-xs font-medium bg-white/10 hover:bg-white/20 rounded-md whitespace-nowrap">Sign out</button>
                </form>
            </div>
        </header>
    @else
        <aside class="{{ $isCompact ? 'w-24' : 'w-64' }} {{ $isDarkSidebar ? $theme['panel_dark'] . ' text-white border-r border-white/10' : 'bg-white text-slate-900 border-r border-slate-200' }} flex flex-col shrink-0">
            <div class="h-16 px-4 flex items-center {{ $isCompact ? 'justify-center' : '' }} border-b {{ $isDarkSidebar ? 'border-white/10' : 'border-slate-200' }}">
                <a href="{{ route('admin.dashboard') }}" class="font-display text-base font-bold tracking-tight whitespace-nowrap truncate flex items-center gap-2">
                    @if(!empty($branding['company_logo_url']))
                        <img src="{{ $branding['company_logo_url'] }}" alt="{{ $branding['company_name'] }}" class="h-7 w-7 rounded object-contain shrink-0 {{ $isDarkSidebar ? 'bg-white/90 p-0.5' : '' }}">
                    @endif
                    <span>{{ $isCompact ? strtoupper(substr($branding['company_name'], 0, 2)) : $branding['company_name'] }}</span>
                </a>
            </div>
            @php
                $navActive = $isDarkSidebar ? 'bg-white/15 text-white' : 'hrms-accent-bg text-white';
                $navIdle = $isDarkSidebar ? 'text-white/75 hover:bg-white/10 hover:text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900';
            @endphp
            <nav class="flex-1 px-2.5 py-4 space-y-1 text-sm font-medium">
                @if(auth()->user()->hasPermission('dashboard.view'))
                    <a href="{{ route('admin.dashboard') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.dashboard') ? $navActive : $navIdle }}">{{ $isCompact ? 'Home' : 'Dashboard' }}</a>
                @endif
                @if(auth()->user()->hasPermission('jobs.view'))
                    <a href="{{ route('admin.jobs.index') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.jobs.*') ? $navActive : $navIdle }}">Jobs</a>
                @endif
                @if(auth()->user()->hasPermission('applications.view'))
                    <a href="{{ route('admin.applications.index') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.applications.*') ? $navActive : $navIdle }}">{{ $isCompact ? 'Apps' : 'Applications' }}</a>
                @endif
                @if(auth()->user()->hasPermission('forms.view'))
                    <a href="{{ route('admin.forms.index') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.forms.*') ? $navActive : $navIdle }}">{{ $isCompact ? 'Forms' : 'Forms & Rules' }}</a>
                @endif
                @if(auth()->user()->hasPermission('workflows.inbox') || auth()->user()->hasPermission('workflows.status'))
                    <a href="{{ route('admin.workflows.inbox') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.workflows.*') ? $navActive : $navIdle }}">{{ $isCompact ? 'Flow' : 'Workflow Dashboard' }}</a>
                @endif
                @if(auth()->user()->hasPermission('roles.view'))
                    <a href="{{ route('admin.roles.index') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.roles.*') ? $navActive : $navIdle }}">{{ $isCompact ? 'RBAC' : 'Roles & Permissions' }}</a>
                @endif
                @if(auth()->user()->hasPermission('settings.view'))
                    <a href="{{ route('admin.settings.index') }}" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ request()->routeIs('admin.settings.*') ? $navActive : $navIdle }}">Settings</a>
                @endif
                <div class="pt-4 mt-4 border-t {{ $isDarkSidebar ? 'border-white/10' : 'border-slate-200' }}">
                    <a href="{{ route('careers.index') }}" target="_blank" class="block px-3 py-2 rounded-md {{ $isCompact ? 'text-center text-xs' : '' }} {{ $isDarkSidebar ? 'text-white/80 hover:bg-white/10' : 'hrms-accent-text hover:bg-slate-100' }}">{{ $isCompact ? 'Portal' : 'Public Careers Portal' }}</a>
                </div>
            </nav>
            <div class="p-3.5 border-t {{ $isDarkSidebar ? 'border-white/10 text-white/75' : 'border-slate-200 text-slate-600' }} text-xs">
                @if(!$isCompact)
                    <div class="font-medium {{ $isDarkSidebar ? 'text-white' : 'text-slate-900' }} truncate">{{ auth()->user()->name }}</div>
                    <div class="opacity-75 mb-3">{{ auth()->user()->role->name }}</div>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full py-1.5 px-2.5 border {{ $isDarkSidebar ? 'border-white/20 text-white hover:bg-white/10' : 'border-slate-200 text-slate-700 hover:bg-slate-100' }} rounded-md font-medium">Sign out</button>
                </form>
            </div>
        </aside>
    @endif

    <div class="flex-1 flex flex-col min-w-0">
        <header class="h-14 bg-white border-b border-slate-200 px-8 flex items-center justify-between gap-6">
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
