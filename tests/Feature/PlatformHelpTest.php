<?php

use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * 8.39: the platform administration's "Aide" page, with the billing rules
 * read from config/billing.php.
 */

uses(RefreshDatabase::class);

function platformHelpUrl(string $path = '/aide'): string
{
    return 'http://'.CompanyHost::adminHost().$path;
}

test('only platform admins see the help page', function () {
    $this->get(platformHelpUrl())->assertRedirect(platformHelpUrl('/login'));
});

test('the help page shows the prices and delays that apply', function () {
    config(['billing.monthly_price' => 55, 'billing.read_only_after_days' => 10]);
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));

    $this->get(platformHelpUrl())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Platform/Help')
            ->where('billing.monthly_price', 55)
            ->where('billing.read_only_after_days', 10)
            ->where('billing.closure_days', 30)
            ->has('inactiveAfterDays'));
});
