<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SupportAccessController;
use App\Models\Attestation;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Services\CompanySignUp;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The subdomain decides the company: atlas.tadbir-rh.ma works on Atlas's data,
 * for guests too (sign-in page, careers page, logo). Unknown subdomain: 404.
 *
 * Runs after the session starts and before sign-in checks and route model
 * binding (priority list in bootstrap/app.php), so both already see it.
 *
 * The bare domain has no company: only the platform's own pages answer there
 * (PLATFORM_ROUTES); anything else sends visitors to "find your space", and
 * users still signed in there to the same page in their company's space.
 *
 * On a host without subdomains (CompanyHost::single()) every company shares
 * one address and singleAddress() decides instead: a public link names its
 * company, otherwise it is the signed-in user's. Once chosen, both ways
 * share inSpace(): the same company filter, the same checks after it.
 */
class ResolveCompanyFromHost
{
    /** Routes that work without a company (on the bare domain). */
    public const PLATFORM_ROUTES = ['home', 'terms', 'security', 'contact', 'contact.send', 'guides.show', 'sitemap', 'signup', 'signup.check', 'signup.store', 'login', 'workspace.find', 'locale.update', 'calendar.feed', 'api.docs', 'pwa.manifest', 'pwa.icon'];

    /** One address: the public site, the same for everyone, signed in or not. */
    private const SITE_ROUTES = [...self::SITE_ROUTES_ONLINE, 'calendar.feed', 'api.docs'];

    /** One address: before signing in, so before a company is known. */
    private const GUEST_ROUTES = [...self::PASSWORD_ROUTES, 'two-factor.challenge', 'two-factor.verify', 'locale.update', 'pwa.manifest', 'pwa.icon'];

    /** A forgotten password, or the first one (invitation). */
    private const PASSWORD_ROUTES = ['password.request', 'password.email', 'password.reset', 'password.store'];

    /**
     * On a client's own server: what belongs to the platform doesn't exist
     * (public site, sign-up, demo, billing, support visits). The export of all
     * the data (admin.subscription.export) stays.
     */
    private const NOT_ON_PREMISE = [
        'platform.*', ...self::SITE_ROUTES_ONLINE, 'signup.welcome', 'demo.enter', 'support.start', 'admin.privacy.support.*',
        'admin.subscription.show', 'admin.subscription.cycle', 'admin.subscription.invoice', 'admin.subscription.closure.*',
    ];

    private const SITE_ROUTES_ONLINE = ['terms', 'security', 'contact', 'contact.send', 'guides.show', 'sitemap', 'signup', 'signup.check', 'signup.store', 'workspace.find'];

    /** Request attribute holding the space's Company (EnsureCompanyNotSuspended reads it). */
    public const COMPANY = 'company';

    public function handle(Request $request, Closure $next): Response
    {
        if (CompanyHost::onPremise()) {
            abort_if($request->routeIs(...self::NOT_ON_PREMISE), 404);

            // The one company, signed in or not: its name and logo from the sign-in page on.
            return $this->inSpace($request, $next, Company::query()->findOrFail(Company::FIRST));
        }

        if (CompanyHost::isAdmin($request)) {
            return $this->admin($request, $next);
        }

        if (CompanyHost::single()) {
            return $this->singleAddress($request, $next);
        }

        $slug = CompanyHost::slugFrom($request->getHost());

        if ($slug === null) {
            return $this->platform($request, $next);
        }

        $company = Company::query()->where('slug', $slug)->first();
        abort_if($company === null, 404);

        return $this->inSpace($request, $next, $company);
    }

    /** The request works on $company: its data only, its users only. */
    private function inSpace(Request $request, Closure $next, Company $company): Response
    {
        // A closed account (8.36) has no space any more.
        abort_if($company->status === Company::CLOSED, 404);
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
     * The platform administration (8.28), admin.{domain} or /plateforme: its
     * own routes only, no company, and no company user — signed-in people
     * there use the "platform" guard.
     */
    private function admin(Request $request, Closure $next): Response
    {
        abort_unless($request->routeIs('platform.*'), 404);

        return $this->outside($request, $next);
    }

    /** A page of the platform itself: nobody is signed in to a company there. */
    private function outside(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->hasUser()) {
            Auth::guard('web')->forgetUser();
        }

        return app(CurrentCompany::class)->outside(fn () => $next($request));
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

    /** One address for every company: who is asking, or the link, says which one. */
    private function singleAddress(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::SITE_ROUTES)) {
            return $this->outside($request, $next);
        }

        // A public link first: it opens its own company, whoever is signed in.
        $company = $this->namedByLink($request) ?? Company::query()->find(Auth::guard('web')->user()?->company_id);

        // Someone trying the demo can leave it: back to the public site, or to
        // their own account (signing in, an invitation, a new password).
        if ($company?->isDemo() && ($request->routeIs('home', ...self::PASSWORD_ROUTES) || $request->is('login'))) {
            $company = null;
        }

        // "/" is the app for people signed in, the public site for everyone else.
        if ($company === null && ($request->routeIs('home') || $request->is('login'))) {
            return $this->outside($request, $next);
        }

        // Careers pages opened from the app: the address bar must hold a link
        // that works for anyone (it gets copied into ads and messages).
        if ($company !== null && $request->routeIs('careers.*') && $request->isMethod('GET') && ! $request->has(CompanyHost::SPACE)) {
            return redirect()->away($request->url().'?'.CompanyHost::SPACE.'='.$company->slug);
        }

        if ($company !== null) {
            return $this->inSpace($request, $next, $company);
        }

        if ($request->routeIs(...self::GUEST_ROUTES)) {
            return $this->asGuest($request, $next);
        }

        // An unknown code still gets its answer: "not issued by a company here".
        if ($request->routeIs('attestations.verify')) {
            return $next($request);
        }

        // Public pages of a company that none is named for, or an expired link.
        abort_if($request->routeIs('careers.*', 'brand.logo', 'signup.welcome', 'support.start', 'demo.enter'), 404);

        // Everything else needs an account: sign in, then come back here.
        throw new AuthenticationException('Unauthenticated.', ['web'], route('login'));
    }

    /**
     * Before signing in. A password reset writes to the account and e-mails
     * it: that happens in the company of the address typed, without saying so
     * (no COMPANY attribute: a page must not tell whose address it is).
     */
    private function asGuest(Request $request, Closure $next): Response
    {
        $email = $request->routeIs('password.email', 'password.store') ? $request->input('email') : null;
        $companyId = is_string($email)
            ? User::query()->withoutGlobalScope(CompanyScope::class)->where('email', $email)->value('company_id')
            : null;

        $visit = fn () => $this->outside($request, $next);

        return $companyId === null ? $visit() : app(CurrentCompany::class)->run((int) $companyId, $visit);
    }

    /** One address: the company a public link belongs to, null when it names none. */
    private function namedByLink(Request $request): ?Company
    {
        $token = $request->route('token');

        $id = match (true) {
            $request->routeIs('attestations.verify') => Attestation::query()->withoutGlobalScope(CompanyScope::class)
                ->where('verification_code', Attestation::normalizeCode((string) $request->route('code')))->value('company_id'),
            $request->routeIs('signup.welcome') => CompanySignUp::companyIdFor((string) $token),
            $request->routeIs('support.start') => SupportAccessController::companyIdFor((string) $token),
            default => null,
        };

        return match (true) {
            $id !== null => Company::query()->find($id),
            $request->routeIs('demo.enter') => Company::query()->where('status', Company::DEMO)->first(),
            $request->routeIs('careers.*', 'brand.logo', 'pwa.*') && is_string($request->query(CompanyHost::SPACE)) => Company::query()
                ->where('slug', $request->query(CompanyHost::SPACE))->firstOrFail(),
            default => null,
        };
    }
}
