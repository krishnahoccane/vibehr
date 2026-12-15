<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            abort(403, 'Account is inactive or unauthenticated.');
        }

        if (! $user->hasPermission($permission)) {
            abort(403, "Missing required permission: {$permission}");
        }

        return $next($request);
    }
}
