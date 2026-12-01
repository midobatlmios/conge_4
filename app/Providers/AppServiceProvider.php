<?php

namespace App\Providers;

use App\Auth\CompanyUserProvider;
use App\Support\CurrentCompany;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request or queued job, never carried over to the next.
        $this->app->scoped(CurrentCompany::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('company-eloquent', fn (Application $app, array $config) => new CompanyUserProvider($app['hash'], $config['model']));
    }
}
