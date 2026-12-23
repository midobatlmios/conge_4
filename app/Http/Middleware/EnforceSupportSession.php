<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SupportAccessController;
use App\Models\Company;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A platform admin's support visit (8.32) is read-only and time-limited:
 * - it ends (written to the access log, signed out) when its time is up,
 *   when the company withdraws its permission, or on signing out;
 * - nothing can be changed: every request other than GET is refused.
 */
class EnforceSupportSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $support = SupportSession::current();

        // The platform's own pages, when they share this address: nobody is in a
        // company's space there. The visit goes on, or ends, on its next page.
        if ($support === null || app(CurrentCompany::class)->isOutside()) {
            return $next($request);
        }

        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);
        $why = match (true) {
            ! $company instanceof Company || $company->id !== $support['company_id'] => 'Sortie de l\'espace',
            Auth::guard('web')->id() !== $support['user_id'] => 'Session terminée',
            SupportSession::expiresAt()->isPast() => 'Durée écoulée',
            ! $company->allowsSupportAccess() => 'Accès retiré par l\'entreprise',
            $request->routeIs('logout') => 'Déconnexion du support',
            default => null,
        };

        if ($why !== null) {
            SupportAccessController::end($request, $why);

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'La consultation du support est terminée.'], 401)
                : redirect()->route('login')->with('status', 'La consultation du support est terminée.');
        }

        if (! $request->isMethodSafe() && ! $request->routeIs('support.exit')) {
            $message = 'Lecture seule : le support ne peut rien modifier.';

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $message], 403)
                : back()->with('error', $message);
        }

        return $next($request);
    }
}
