<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public demo (9.5) is read-only for everyone, however they signed in:
 * visitors look around, open the PDFs and exports (GET), but nothing they
 * submit is saved. Same answer as an unpaid space (8.35): a message, no change.
 */
class EnforceDemoReadOnly
{
    /** Still allowed: signing in and out, the language, and marking a notification read (their own view). */
    private const ALLOWED = ['logout', 'locale.update', 'notifications.read'];

    private const ALLOWED_PATHS = ['login'];

    public const MESSAGE = 'Démo en lecture seule : rien n’est enregistré. Créez votre espace pour utiliser l’application avec vos données.';

    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);

        if (! ($company instanceof Company && $company->isDemo()) || $request->isMethodSafe() || $request->routeIs(...self::ALLOWED) || $request->is(...self::ALLOWED_PATHS)) {
            return $next($request);
        }

        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => self::MESSAGE], 403)
            : back()->with('error', self::MESSAGE);
    }
}
