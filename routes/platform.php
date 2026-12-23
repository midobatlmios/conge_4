<?php

use App\Http\Controllers\Platform\PlatformAuthController;
use App\Http\Controllers\Platform\PlatformCompanyController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Platform\PlatformHelpController;
use App\Http\Middleware\AuthenticatePlatformAdmin;
use App\Support\CompanyHost;
use Illuminate\Support\Facades\Route;

/*
 * The platform administration (8.28): admin.{domain} only, its own
 * "platform" guard and platform_admins table. No company is set here, and
 * company pages don't answer on this host (ResolveCompanyFromHost).
 * Required before the other routes so these win on this host.
 * On a host without subdomains: under /plateforme (CompanyHost::single()).
 */
$place = CompanyHost::single() ? Route::prefix(CompanyHost::PLATFORM_PATH) : Route::domain(CompanyHost::adminHost());

$place->name('platform.')->group(function () {
    Route::middleware('guest:platform')->group(function () {
        Route::get('login', [PlatformAuthController::class, 'create'])->name('login');
        Route::post('login', [PlatformAuthController::class, 'store'])->name('login.store');
    });

    Route::middleware(AuthenticatePlatformAdmin::class)->group(function () {
        Route::get('/', PlatformDashboardController::class)->name('dashboard');
        Route::get('entreprises', [PlatformCompanyController::class, 'index'])->name('companies.index');
        Route::get('entreprises/{company}', [PlatformCompanyController::class, 'show'])->name('companies.show');
        Route::post('entreprises/{company}/suspendre', [PlatformCompanyController::class, 'suspend'])->name('companies.suspend');
        Route::post('entreprises/{company}/reactiver', [PlatformCompanyController::class, 'reactivate'])->name('companies.reactivate');
        Route::post('entreprises/{company}/support', [PlatformCompanyController::class, 'support'])->name('companies.support');
        Route::get('entreprises/{company}/factures/{invoice}', [PlatformCompanyController::class, 'invoice'])->whereNumber('invoice')->name('companies.invoice');
        Route::post('entreprises/{company}/factures/{invoice}/paiement', [PlatformCompanyController::class, 'markPaid'])->whereNumber('invoice')->name('companies.invoice.paid');
        Route::delete('entreprises/{company}/factures/{invoice}/paiement', [PlatformCompanyController::class, 'markUnpaid'])->whereNumber('invoice')->name('companies.invoice.unpaid');
        Route::get('aide', PlatformHelpController::class)->name('help');
        Route::post('logout', [PlatformAuthController::class, 'destroy'])->name('logout');
    });
});
