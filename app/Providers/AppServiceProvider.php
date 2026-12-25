<?php

namespace App\Providers;

use App\Auth\CompanyUserProvider;
use App\Http\Middleware\AuthenticateApiKey;
use App\Models\ApiKey;
use App\Models\Company;
use App\Models\User;
use App\Services\WorkPlanning;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use App\Support\PayrollRates;
use App\Support\SecurityPolicy;
use App\Support\SupportSession;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request or queued job, never carried over to the next.
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(LeaveRules::class);
        $this->app->scoped(PayrollRates::class);
        $this->app->scoped(CompanyHost::class);
        $this->app->scoped(WorkPlanning::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Behind a client's reverse proxy (on-premise): the visitor's own address
        // (access log, sign-in lock) and https come from its headers.
        if (filled($proxies = config('app.trusted_proxies'))) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', (string) $proxies)));
        }

        Auth::provider('company-eloquent', fn (Application $app, array $config) => new CompanyUserProvider($app['hash'], $config['model']));

        // Every form that sets a password follows the company's rules.
        Password::defaults(fn () => SecurityPolicy::for()->passwordRule());

        // The API (T7): so many calls a minute for each key, wherever they come from. The demo's key
        // is everyone's: there, for each visitor.
        RateLimiter::for('api', function (Request $request) {
            $key = $request->attributes->get(AuthenticateApiKey::KEY);

            return $key instanceof ApiKey && $key->prefix !== ApiKey::DEMO_PREFIX
                ? Limit::perMinute(config('api.calls_per_minute'))->by("key:{$key->id}")
                : Limit::perMinute(config('api.demo_calls_per_minute'))->by("demo:{$request->ip()}");
        });

        // Links point to the current company's subdomain, also from commands
        // and queued e-mails (which only know APP_URL).
        // Routes tied to a host (admin.{domain}, 8.28) keep it.
        URL::formatHostUsing(fn (string $root, ?Route $route = null) => $route?->getDomain() !== null
            ? $root
            : app(CompanyHost::class)->rootFor(app(CurrentCompany::class)->id(), $root));

        // Queued jobs and notifications carry the company they were dispatched
        // from, and run in it: a queue worker has no logged-in user.
        Queue::createPayloadUsing(fn () => ['company_id' => app(CurrentCompany::class)->id()]);
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => app(CurrentCompany::class)->beginJob($event->job->payload()['company_id'] ?? null));
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], fn () => app(CurrentCompany::class)->endJob());

        // Sign-ins to a company space, counted on the platform's company page
        // (8.30). A plain update: no events, updated_at untouched.
        Event::listen(Login::class, function (Login $event) {
            // A support visit (8.32) is not the Administrateur signing in.
            if ($event->user instanceof User && ! SupportSession::active()) {
                User::withoutGlobalScopes()->whereKey($event->user->getAuthIdentifier())->toBase()->update(['last_login_at' => now()]);
            }
        });

        // The public demo (9.5): its accounts are fictitious, no e-mail ever
        // leaves for them (reminders, notices, links). Returning false cancels it.
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $to = array_map(fn ($address) => strtolower($address->getAddress()), [...$event->message->getTo(), ...$event->message->getCc(), ...$event->message->getBcc()]);

            return $to === [] || DB::table('users')->join('companies', 'companies.id', '=', 'users.company_id')
                ->whereIn('users.email', $to)->where('companies.status', Company::DEMO)->count() < count($to);
        });
    }
}
