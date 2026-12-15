<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HRMS Installation — Step @yield('step_number')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Public Sans', sans-serif; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen py-10 px-4">
    <div class="max-w-3xl mx-auto">
        <div class="mb-8">
            <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">HRMS Installation</h1>
            <p class="text-sm text-slate-500 mt-1">Configure your Laravel &amp; MySQL environment step by step.</p>
        </div>

        @php
            $steps = [
                1 => 'Prerequisites',
                2 => 'MySQL Database',
                3 => 'Redis (Optional)',
                4 => 'SMTP Mail',
                5 => 'Super Admin',
                6 => 'Theme & Company',
            ];
            $current = (int) trim($__env->yieldContent('step_number', '1'));
        @endphp

        <ol class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-2 mb-8">
            @foreach($steps as $num => $label)
                <li class="border rounded-md px-3 py-2.5 text-xs {{ $num === $current ? 'border-blue-700 bg-white text-slate-900 font-semibold' : ($num < $current ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100/60 text-slate-500') }}">
                    <div class="font-mono text-[11px]">Step {{ $num }}</div>
                    <div class="truncate mt-0.5">{{ $label }}</div>
                </li>
            @endforeach
        </ol>

        @if(session('success'))
            <div class="mb-6 px-4 py-3 border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm rounded-md">{{ session('success') }}</div>
        @endif
        @if(session('info'))
            <div class="mb-6 px-4 py-3 border border-blue-200 bg-blue-50 text-blue-800 text-sm rounded-md">{{ session('info') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-6 px-4 py-3 border border-red-200 bg-red-50 text-red-800 text-sm rounded-md">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="bg-white border border-slate-200 rounded-lg p-8">
            @yield('content')
        </div>
    </div>
</body>
</html>
