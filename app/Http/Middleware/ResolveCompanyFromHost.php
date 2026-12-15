<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The subdomain decides the company: atlas.conge.ma works on Atlas's data,
 * for guests too (sign-in page, careers page, logo). Unknown subdomain: 404.
 *
 * Runs after the session starts and before sign-in checks and route model
 * binding (priority list in bootstrap/app.php), so both already see it.
 *
 * The bare domain has no company: only the platform's own pages answer there
 * (PLATFORM_ROUTES); anything else sends visitors to "find your space", and
 * users still signed in there to the same page in their company's space.
 */
class ResolveCompanyFromHost
{
    /** Routes that work without a company (on the bare domain). */
    public const PLATFORM_ROUTES = ['home', 'terms', 'security', 'contact', 'contact.send', 'guides.show', 'sitemap', 'signup', 'signup.check', 'signup.store', 'login', 'workspace.find', 'locale.update', 'calendar.feed', 'pwa.manifest', 'pwa.icon'];

    /** Request attribute holding the subdomain's Company (EnsureCompanyNotSuspended reads it). */
    public const COMPANY = 'company';

    public function handle(Request $request, Closure $next): Response
    {
        if (CompanyHost::isAdmin($request->getHost())) {
            return $this->admin($request, $next);
        }

        $slug = CompanyHost::slugFrom($request->getHost());

        if ($slug === null) {
            return $this->platform($request, $next);
        }

        $company = Company::query()->where('slug', $slug)->first();
        // A closed account (8.36) has no space any more.
        abort_if($company === null || $company->status === Company::CLOSED, 404);
        $request->attributes->set(self::COMPANY, $company);

        return app(CurrentCompany::class)->run($company, function () use ($request, $next, $company) {
            // Sign-in only finds this company's users (CompanyUserProvider);
            // anyone else (a user set directly, in tests) is a guest here.
            if (Auth::hasUser() && Auth::user()->company_id !== $company->id) {
                Auth::forgetUser();
            }

            $response = $next($request);

            // For the platform's companies list (8.29): a date, never who.
            // Support visits (8.32) are not the company's own activity.
            if (! $company->isSuspended() && ! SupportSession::active() && Auth::guard('web')->check()) {
                $company->recordActivity();
            }

            return $response;
        });
    }

    /**
     * admin.{domain}, the platform administration (8.28): its own routes only
     * (registered on that host), no company, and no company user — signed-in
     * people there use the "platform" guard.
     */
    private function admin(Request $request, Closure $next): Response
    {
        abort_unless($request->routeIs('platform.*'), 404);

        if (Auth::guard('web')->hasUser()) {
            Auth::guard('web')->forgetUser();
        }

        return $next($request);
    }

    private function platform(Request $request, Closure $next): Response
    {
        if (in_array($request->route()?->getName(), self::PLATFORM_ROUTES, true)) {
            return $next($request);
        }

        abort_unless($request->isMethod('GET'), 404);

        // Signed in here before subdomains existed: same page, in their own space
        // (where they sign in again: the session cookie belongs to each host).
        if ($user = Auth::user()) {
            return redirect()->away(app(CompanyHost::class)->url($user->company, $request->getRequestUri()));
        }

        return redirect()->route('login');
    }
}
