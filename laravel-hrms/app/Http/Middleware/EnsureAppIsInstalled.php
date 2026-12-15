<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppIsInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        $lockFile = storage_path('installed');
        $envFlag = filter_var(env('APP_INSTALLED', false), FILTER_VALIDATE_BOOLEAN);

        if (! file_exists($lockFile) && ! $envFlag) {
            return redirect()->route('install.step1');
        }

        return $next($request);
    }
}
