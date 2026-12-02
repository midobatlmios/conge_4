<?php

use App\Models\Company;
use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/*
 * 8.31: the platform dashboard. Its numbers are the companies list's.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

function dashboardAdminUrl(string $path = '/'): string
{
    return rtrim('http://'.CompanyHost::adminHost().'/'.ltrim($path, '/'), '/');
}

beforeEach(function () {
    $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(12, 0));

    // A: monthly, used today, one account deactivated (2 active employees).
    $this->a->company->forceFill(['billing_cycle' => Company::MONTHLY, 'last_active_at' => now()])->save();
    $this->a->employee->forceFill(['deactivated_at' => now()])->save();
    // B: yearly, never used (3 active employees): "à risque".
    $this->b->company->forceFill(['billing_cycle' => Company::YEARLY, 'last_active_at' => null])->save();
    // C: signed up 2 months ago, suspended, quiet for a month (3): not billed, not "à risque".
    $this->travel(-2)->months();
    $this->c = CompanyPeople::for(Company::create(['name' => 'Société C', 'slug' => 'societe-c', 'billing_cycle' => Company::MONTHLY]));
    $this->travelBack();
    $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(12, 0));
    $this->c->company->suspend();
    $this->c->company->forceFill(['last_active_at' => now()->subMonth()])->save();
    // D: yearly, last used 20 days ago (3): "à risque".
    $this->d = CompanyPeople::for(Company::create(['name' => 'Société D', 'slug' => 'societe-d', 'billing_cycle' => Company::YEARLY]));
    $this->d->company->forceFill(['last_active_at' => now()->subDays(20)])->save();

    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));
});

test('only platform admins see the dashboard', function () {
    Auth::guard('platform')->logout();

    $this->actingAs($this->a->admin)->get(dashboardAdminUrl())->assertRedirect(dashboardAdminUrl('/login'));
});

test('the dashboard counts companies, employees, revenue, sign-ups and companies at risk', function () {
    $this->get(dashboardAdminUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Platform/Dashboard')
        ->where('stats.companies', ['total' => 4, 'active' => 3, 'suspended' => 1])
        ->where('stats.employees', ['total' => 11, 'billable' => 8])
        // Monthly: A, 2 × 50. Yearly: B + D, 6 × 40. Suspended C is not billed.
        ->where('stats.revenue.monthly', ['companies' => 1, 'employees' => 2, 'amount' => 100, 'price' => 50])
        ->where('stats.revenue.yearly', ['companies' => 2, 'employees' => 6, 'amount' => 240, 'price' => 40])
        ->where('stats.revenue.total', 340)
        ->has('stats.signups', 12)
        ->where('stats.signups.11', ['month' => now()->format('Y-m'), 'count' => 3])
        ->where('stats.signups.9', ['month' => now()->subMonthsNoOverflow(2)->format('Y-m'), 'count' => 1])
        // Never used first, then the quietest.
        ->where('stats.at_risk.count', 2)
        ->where('stats.at_risk.companies.0.slug', 'societe-b')
        ->where('stats.at_risk.companies.1.slug', 'societe-d')
        ->where('inactiveAfterDays', 14));
});

test('the dashboard numbers match the companies list', function () {
    $stats = $this->get(dashboardAdminUrl())->viewData('page')['props']['stats'];
    $list = fn (string $query) => $this->get(dashboardAdminUrl('/entreprises?'.$query))->assertOk()->viewData('page')['props']['companies'];

    expect($list('')['total'])->toBe($stats['companies']['total'])
        ->and(collect($list('')['data'])->sum('active_employees'))->toBe($stats['employees']['total'])
        ->and($list('status=active')['total'])->toBe($stats['companies']['active'])
        ->and(collect($list('status=active')['data'])->sum('active_employees'))->toBe($stats['employees']['billable'])
        ->and($list('status=suspended')['total'])->toBe($stats['companies']['suspended'])
        ->and($list('status=active&cycle=yearly')['total'])->toBe($stats['revenue']['yearly']['companies'])
        ->and($list('status=active&activity=inactive')['total'])->toBe($stats['at_risk']['count'])
        ->and(collect($list('status=active&activity=inactive')['data'])->pluck('slug')->sort()->values()->all())->toBe(['societe-b', 'societe-d'])
        // Without the status, the suspended quiet company is listed too.
        ->and($list('activity=inactive')['total'])->toBe(3);
});
