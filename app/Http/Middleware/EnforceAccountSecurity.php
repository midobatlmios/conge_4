<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\SecurityPolicy;
use App\Support\SupportSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The company's sign-in rules (SecurityPolicy) on accounts already signed in:
 * an expired password, or two-step sign-in required but not set up, leads
 * every page to where it is fixed. Not for support visits (read-only, on
 * someone else's account) or the public demo.
 */
class EnforceAccountSecurity
{
    /** Routes reachable before: fixing it, leaving, and what comes first (address to verify, notice to accept). */
    private const ALLOWED = [
        'password.edit', 'password.update', 'two-factor.*', 'logout', 'locale.update', 'verification.*',
        'privacy.notice', 'privacy.acknowledge', 'notifications.*', 'attestations.verify', 'brand.logo', 'pwa.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);

        if (! $user || ! $company instanceof Company || $company->isDemo() || SupportSession::active() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        $policy = SecurityPolicy::for($company->id);
        [$route, $message] = match (true) {
            $policy->passwordExpired($user) => ['password.edit', 'Votre mot de passe a expiré : choisissez-en un nouveau pour continuer.'],
            $policy->requiresTwoFactor($user) && ! $user->hasTwoFactor() => ['two-factor.show', 'Votre entreprise demande la double authentification : activez-la pour continuer.'],
            default => [null, null],
        };

        if ($route === null) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => __($message)], 403);
        }

        return redirect()->route($route)->with('error', $message);
    }
}
