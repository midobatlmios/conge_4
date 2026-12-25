<?php

namespace App\Http\Middleware;

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "api.permission:employees": the key sent must have been given that kind of data (T7). */
class EnsureApiPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $key = $request->attributes->get(AuthenticateApiKey::KEY);

        if (! $key instanceof ApiKey || ! $key->allows(ApiPermission::from($permission))) {
            throw new ApiProblem('missing_permission');
        }

        return $next($request);
    }
}
