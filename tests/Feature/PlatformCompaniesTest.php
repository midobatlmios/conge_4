<?php

use App\Models\Company;
use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;

/*
 * 8.29: the platform's companies list on admin.{domain}. Counts and dates
 * only, never a company's personal data.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

function companiesUrl(string $query = ''): string
{
    return 'http://'.CompanyHost::adminHost().'/entreprises'.($query === '' ? '' : '?'.$query);
}

/** Signed in to the platform guard only: the default (web) guard stays as it is in real requests. */
function signInPlatformAdmin(): void
{
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));
}

test('only platform admins see the companies list', function () {
    $this->get(companiesUrl())->assertRedirect('http://'.CompanyHost::adminHost().'/login');
    $this->actingAs($this->a->admin)->get(companiesUrl())->assertRedirect('http://'.CompanyHost::adminHost().'/login');
});

test('the list shows each company with its counts and no personal data', function () {
    $this->a->employee->forceFill(['deactivated_at' => now()])->save();
    $this->b->company->update(['billing_cycle' => Company::YEARLY]);
    $this->b->company->forceFill(['last_active_at' => now()->subDay()])->save();
    signInPlatformAdmin();

    $response = $this->get(companiesUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Platform/Companies')
        ->where('companies.total', 2)
        ->where('companies.data.0.slug', $this->a->company->slug)
        ->where('companies.data.0.active_employees', 2)
        ->where('companies.data.0.last_active_at', null)
        ->where('companies.data.0.url', fn (string $url) => str_starts_with($url, 'http://'.$this->a->company->slug.'.'))
        ->where('companies.data.1.name', 'Société B')
        ->where('companies.data.1.active_employees', 3)
        ->where('companies.data.1.billing_cycle', Company::YEARLY)
        ->where('companies.data.1.last_active_at', fn (?string $at) => $at !== null));

    foreach ([$this->a, $this->b] as $people) {
        foreach ([$people->admin, $people->hr, $people->employee] as $user) {
            $response->assertDontSee($user->email)->assertDontSee($user->name);
        }
    }
});

test('the list is searched, filtered and sorted', function () {
    $this->b->company->update(['billing_cycle' => Company::YEARLY, 'status' => Company::SUSPENDED]);
    signInPlatformAdmin();

    $slugs = fn (string $query) => collect($this->get(companiesUrl($query))->assertOk()->viewData('page')['props']['companies']['data'])->pluck('slug')->all();

    expect($slugs('search=soci'))->toBe(['societe-b'])
        ->and($slugs('search=societe-b'))->toBe(['societe-b'])
        ->and($slugs('search=nothing-like-it'))->toBe([])
        ->and($slugs('status=suspended'))->toBe(['societe-b'])
        ->and($slugs('status=active'))->toBe([$this->a->company->slug])
        ->and($slugs('cycle=yearly'))->toBe(['societe-b'])
        ->and($slugs('cycle=monthly&status=suspended'))->toBe([])
        ->and($slugs('status=bogus'))->toHaveCount(2);

    $this->b->company->forceFill(['last_active_at' => now()])->save();
    expect($slugs('sort=activity'))->toBe(['societe-b', $this->a->company->slug]);

    $this->a->employee->forceFill(['deactivated_at' => now()])->save();
    expect($slugs('sort=employees'))->toBe(['societe-b', $this->a->company->slug]);
});

test('using a company space records its last activity, at most every 15 minutes', function () {
    $this->get($this->a->url('/login'))->assertOk();
    expect($this->a->company->fresh()->last_active_at)->toBeNull(); // guests don't count

    $this->travelTo(now()->startOfMinute());
    $this->actingAs($this->a->employee)->get($this->a->url('/dashboard'))->assertOk();
    $first = $this->a->company->fresh()->last_active_at;
    expect($first)->not->toBeNull()
        ->and($this->b->company->fresh()->last_active_at)->toBeNull();

    $this->travel(10)->minutes();
    $this->actingAs($this->a->employee)->get($this->a->url('/dashboard'));
    expect($this->a->company->fresh()->last_active_at->equalTo($first))->toBeTrue();

    $this->travel(6)->minutes();
    $this->actingAs($this->a->employee)->get($this->a->url('/dashboard'));
    expect($this->a->company->fresh()->last_active_at->gt($first))->toBeTrue();
});
