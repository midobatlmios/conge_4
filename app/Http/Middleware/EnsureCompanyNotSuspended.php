<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A company suspended by the platform (8.30): every page of its space,
 * for guests and signed-in users alike, shows "compte suspendu" instead.
 * Signing out and the logo still work, and so does checking an attestation:
 * the bank reading it is not the customer, and it stays genuine.
 * Its data is kept as it is.
 *
 * Runs after HandleInertiaRequests, so the page has the shared props
 * (brand, language, signed-in user).
 */
class EnsureCompanyNotSuspended
{
    private const ALLOWED = ['logout', 'brand.logo', 'pwa.*', 'locale.update', 'attestations.verify'];

    public function handle(Request $request, Closure $next): Response
    {
        // The subdomain's company, set by ResolveCompanyFromHost.
        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);

        if (! $company instanceof Company || ! $company->isSuspended() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Le compte de cette entreprise est suspendu.'], 403);
        }

        return Inertia::render('CompanySuspended')->toResponse($request)->setStatusCode(403);
    }
}
