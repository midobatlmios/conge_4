<?php

use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;

/*
 * 8.28: the platform administration lives on admin.{domain}, with its own
 * table and guard. Company users can't reach it, and platform admins can't
 * reach company pages.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

function adminUrl(string $path = '/'): string
{
    return CompanyHost::adminUrl($path);
}

function platformAdmin(): PlatformAdmin
{
    return PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']);
}

test('a guest on the admin host is sent to the platform sign-in page', function () {
    $this->get(adminUrl('/'))->assertRedirect(adminUrl('/login'));

    $this->get(adminUrl('/login'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Platform/Login'));
});

test('a platform admin signs in and sees the platform home', function () {
    $admin = platformAdmin();

    $this->post(adminUrl('/login'), ['email' => 'owner@platform.test', 'password' => 'a-long-password'])
        ->assertRedirect(adminUrl('/'));

    $this->assertAuthenticatedAs($admin, 'platform');
    $this->assertGuest('web');
    expect($admin->fresh()->last_login_at)->not->toBeNull();

    $this->get(adminUrl('/'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Platform/Dashboard')
        ->where('stats.companies.total', 2)
        ->where('platformAdmin.email', 'owner@platform.test')
        ->where('auth.user', null));

    $this->post(adminUrl('/logout'))->assertRedirect(adminUrl('/login'));
    $this->assertGuest('platform');
});

test('a wrong password is refused, then sign-in is rate-limited', function () {
    platformAdmin();

    foreach (range(1, 5) as $i) {
        $this->post(adminUrl('/login'), ['email' => 'owner@platform.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
    }

    $this->post(adminUrl('/login'), ['email' => 'owner@platform.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
    $this->assertGuest('platform');
});

test('company users cannot sign in to or reach the platform administration', function () {
    // Their own (right) password, on the admin host: not a platform account.
    $this->post(adminUrl('/login'), ['email' => $this->a->admin->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest('platform');

    // Signed in to their company: still a guest on the admin host.
    $this->actingAs($this->a->admin)->get(adminUrl('/'))->assertRedirect(adminUrl('/login'));
    $this->assertGuest('platform');
});

test('company pages do not answer on the admin host', function () {
    foreach (['/dashboard', '/demandes', '/admin/users', '/creer-mon-espace', '/brand/logo'] as $path) {
        $this->actingAs($this->a->admin)->get(adminUrl($path))->assertNotFound();
    }
});

test('platform pages do not answer on a company host or the bare domain', function () {
    $this->post($this->a->url('/logout'))->assertStatus(302); // the company's own logout, not the platform's
    $this->get($this->a->url('/login'))->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    $this->get('http://'.CompanyHost::domain().'/login')->assertInertia(fn (Assert $page) => $page->component('auth/find-workspace'));
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('platform admins cannot sign in to or reach company pages', function () {
    platformAdmin();

    $this->post(adminUrl('/login'), ['email' => 'owner@platform.test', 'password' => 'a-long-password']);
    $this->assertAuthenticated('platform');

    // Signed in on the admin host: a guest in the company's space.
    $this->get($this->a->url('/dashboard'))->assertRedirect($this->a->url('/login'));
    $this->assertGuest('web');

    // Their platform credentials don't open a company account either.
    $this->post($this->a->url('/login'), ['email' => 'owner@platform.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
    $this->assertGuest('web');
});

test('platform:admin creates an administrator, then changes their password', function () {
    $this->artisan('platform:admin', ['email' => 'Owner@Platform.test', '--name' => 'Owner'])
        ->expectsQuestion('Mot de passe (12 caractères minimum)', 'a-long-password')
        ->expectsQuestion('Confirmez le mot de passe', 'a-long-password')
        ->assertSuccessful();

    $admin = PlatformAdmin::where('email', 'owner@platform.test')->sole();
    expect($admin->name)->toBe('Owner')
        ->and(Auth::guard('platform')->validate(['email' => 'owner@platform.test', 'password' => 'a-long-password']))->toBeTrue();

    $this->artisan('platform:admin', ['email' => 'owner@platform.test'])
        ->expectsConfirmation('owner@platform.test est déjà administrateur. Changer son mot de passe ?', 'yes')
        ->expectsQuestion('Mot de passe (12 caractères minimum)', 'another-long-one')
        ->expectsQuestion('Confirmez le mot de passe', 'another-long-one')
        ->assertSuccessful();

    expect(PlatformAdmin::count())->toBe(1)
        ->and(Auth::guard('platform')->validate(['email' => 'owner@platform.test', 'password' => 'another-long-one']))->toBeTrue();
});

test('platform:admin refuses a short password', function () {
    $this->artisan('platform:admin', ['email' => 'owner@platform.test', '--name' => 'Owner'])
        ->expectsQuestion('Mot de passe (12 caractères minimum)', 'short')
        ->assertFailed();

    expect(PlatformAdmin::count())->toBe(0);
});
