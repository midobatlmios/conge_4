<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform administration pages (8.28): a platform admin must be signed in.
 *
 * Unlike "auth:platform", this leaves the default guard on "web", so
 * $request->user() and every company middleware never see a PlatformAdmin
 * (they read it with $request->user('platform') when they need to).
 */
class AuthenticatePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('platform')->check()) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 401);

        return redirect()->guest(route('platform.login'));
    }
}
