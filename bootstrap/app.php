<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\EnforceAccountSecurity;
use App\Http\Middleware\EnforceDemoReadOnly;
use App\Http\Middleware\EnforceSupportSession;
use App\Http\Middleware\EnforceUnpaidReadOnly;
use App\Http\Middleware\EnsureApiPermission;
use App\Http\Middleware\EnsureCompanyNotSuspended;
use App\Http\Middleware\EnsurePrivacyAcknowledged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveCompanyFromHost;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SetLocale;
use App\Support\ApiProblem;
use App\Support\CompanyHost;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // The request's company (8.23), from the subdomain or the sign-in: after the session starts, before
        // sign-in checks and route model binding.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ResolveCompanyFromHost::class);

        // The API (T7): the company comes from the key, and what the key may read is checked before
        // looking for a record, so a refusal never tells which numbers exist.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: AuthenticateApiKey::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureApiPermission::class);

        $middleware->web(append: [
            ResolveCompanyFromHost::class,
            SetLocale::class,
            EnsureUserIsActive::class,
            EnsurePrivacyAcknowledged::class,
            // Expired password, two-step sign-in to set up: the company's rules.
            EnforceAccountSecurity::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // After HandleInertiaRequests: its page needs the shared props (8.30).
            EnsureCompanyNotSuspended::class,
            // A platform admin's support visit: read-only, time-limited (8.32).
            EnforceSupportSession::class,
            // An invoice unpaid too long: the space is read-only until it is paid (8.35).
            EnforceUnpaidReadOnly::class,
            // The public demo (9.5): read-only for everyone.
            EnforceDemoReadOnly::class,
        ]);

        // Signed in to the platform administration (admin.{domain}, 8.28): its
        // sign-in page leads to its own home. Its guests: AuthenticatePlatformAdmin.
        $middleware->redirectUsersTo(fn (Request $request) => CompanyHost::isAdmin($request) ? route('platform.dashboard') : route('dashboard'));

        $middleware->alias(
            [
                'role' => RoleMiddleware::class,
                'api.permission' => EnsureApiPermission::class,
            ]
        );

    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Sends errors to Sentry when SENTRY_LARAVEL_DSN is set; does nothing otherwise.
        Integration::handles($exceptions);

        // The API answers errors in its own format, never with a page (T7).
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*') ? ApiProblem::answer($e) : null);
    })->create();
