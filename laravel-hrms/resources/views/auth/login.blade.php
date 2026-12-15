<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Admin Sign In — Meridian HRMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-6">
    <div class="w-full max-w-md bg-white border border-slate-200 rounded-lg p-8">
        <h1 class="text-xl font-bold text-slate-900">Sign in to Meridian HRMS</h1>
        <p class="text-sm text-slate-500 mt-1 mb-6">Access the HR workspace using your staff credentials.</p>

        @if($errors->any())
            <div class="mb-4 px-4 py-3 border border-red-200 bg-red-50 text-red-800 text-sm rounded-md">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.submit') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Work Email</label>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="remember" class="rounded border-slate-300"> Keep me signed in
            </label>
            <button type="submit" class="w-full py-2.5 px-4 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800">
                Sign In
            </button>
        </form>
        <div class="mt-6 pt-4 border-t border-slate-200 text-center">
            <a href="{{ route('careers.index') }}" class="text-xs text-blue-700 hover:underline">Return to Public Careers Portal</a>
        </div>
    </div>
</body>
</html>
