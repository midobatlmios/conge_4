<?php

use App\Services\TwoFactor;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->a->company->forceFill(['security_settings' => ['two_factor' => 'all', 'max_attempts' => 3, 'password_min_length' => 14]])->save();
});

test('a company\'s rules apply to its own accounts only', function () {
    $this->actingAs($this->a->employee)->get('/dashboard')->assertRedirect('/settings/two-factor');
    $this->actingAs($this->b->employee)->get('/dashboard')->assertOk();

    $new = ['current_password' => 'password', 'password' => 'dix-lettres', 'password_confirmation' => 'dix-lettres'];
    $this->actingAs($this->a->employee)->put('/settings/password', $new)->assertSessionHasErrors('password');
    $this->actingAs($this->b->employee)->put('/settings/password', $new)->assertSessionHasNoErrors();
});

test('the rules page shows and changes one company', function () {
    $page = $this->actingAs($this->b->admin)->get('/admin/securite')->assertInertia(fn (Assert $page) => $page->where('policy.password_min_length', 8)->where('twoFactor.total', 3));
    $this->assertCannotSee($page, $this->a->hr->name);

    $this->put('/admin/securite', ['password_min_length' => 9, 'password_mixed' => false, 'password_expiry_days' => null, 'max_attempts' => 5, 'lockout_minutes' => 1, 'two_factor' => 'none'])->assertSessionHasNoErrors();
    expect($this->a->company->fresh()->security_settings['password_min_length'])->toBe(14)
        ->and($this->b->company->fresh()->security_settings['password_min_length'])->toBe(9);
});

test('the second step signs in to the account\'s own company', function () {
    $user = $this->b->employee;
    app(TwoFactor::class)->begin($user);
    app(TwoFactor::class)->confirm($user, Totp::code($user->two_factor_secret, Totp::step()));
    $this->travel(2)->minutes();

    $this->post($this->b->url('/login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
    app('auth')->forgetGuards();
    $this->get($this->b->url('/two-factor-challenge'))->assertInertia(fn (Assert $page) => $page->component('auth/two-factor-challenge'));
    app('auth')->forgetGuards();
    $this->post($this->b->url('/two-factor-challenge'), ['code' => Totp::code($user->two_factor_secret, Totp::step())])->assertSessionHasNoErrors();
    app('auth')->forgetGuards();
    $this->get($this->b->url('/dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.user.email', $user->email));
});
