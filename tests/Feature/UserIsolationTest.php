<?php

use App\Models\User;
use App\Support\CompanyHost;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TwoCompanies;

/*
 * 8.5: users belong to their company. Company B's people never see company
 * A's, and the places with nobody logged in yet (sign-in, password reset,
 * calendar feeds, careers page, scheduled commands) still work without
 * any fallback company.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

test('company B gets 404 on company A\'s employee pages', function () {
    $employeeA = $this->a->employee;

    foreach ([$this->b->admin, $this->b->hr] as $user) {
        $this->assertNotFoundFor($user, "/admin/users/{$employeeA->id}", "/admin/users/{$employeeA->id}/data-export");
    }
    $this->actingAs($this->a->hr)->get("/admin/users/{$employeeA->id}")->assertOk();
});

test('company B\'s user list, team and org chart show none of company A\'s people', function () {
    $nameA = $this->a->employee->name;
    $this->assertStringContainsString($nameA, json_encode($this->actingAs($this->a->admin)->get('/admin/users')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->actingAs($this->b->admin);
    foreach (['/admin/users', '/organigramme', '/equipe'] as $url) {
        $this->assertCannotSee($this->get($url), $nameA, $this->a->employee->email, $this->a->hr->email);
    }
});

test('a user created by company B\'s HR joins company B', function () {
    $this->actingAs($this->b->hr)->post('/admin/users', [
        'name' => 'Sara', 'email' => 'sara@b.test', 'password' => 'password123', 'role' => 'user', 'hire_date' => '2024-01-08',
    ])->assertSessionHasNoErrors();

    expect(User::withoutGlobalScopes()->where('email', 'sara@b.test')->value('company_id'))->toBe($this->b->company->id);
});

test('company B cannot pick company A\'s people as manager', function () {
    $this->actingAs($this->b->hr)->put("/admin/users/{$this->b->employee->id}", [
        'name' => $this->b->employee->name, 'email' => $this->b->employee->email, 'role' => 'user',
        'hire_date' => '2024-01-08', 'manager_id' => $this->a->hr->id,
    ])->assertSessionHasErrors('manager_id');
});

test('anyone signs in on their company\'s address and then works in their own company', function () {
    $this->post($this->b->url('/login'), ['email' => $this->b->employee->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect($this->b->url('/dashboard'));

    $this->assertAuthenticatedAs($this->b->employee);
    expect(User::pluck('company_id')->unique()->all())->toBe([$this->b->company->id]);
});

test('nobody signs in on another company\'s address, nor on the bare domain', function () {
    $this->post($this->a->url('/login'), ['email' => $this->b->employee->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(config('app.url').'/login', ['email' => $this->b->employee->email, 'password' => 'password'])->assertNotFound();
    $this->assertGuest();
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('a password reset reaches the user only from their company\'s address', function () {
    Notification::fake();

    $this->post($this->a->url('/forgot-password'), ['email' => $this->b->employee->email]);
    Notification::assertNothingSent();

    $this->post($this->b->url('/forgot-password'), ['email' => $this->b->employee->email]);
    Notification::assertSentTo($this->b->employee, ResetPassword::class, function (ResetPassword $notification) {
        // The link in the e-mail opens on company B's address.
        return str_starts_with($notification->toMail($this->b->employee)->actionUrl, $this->b->url('/reset-password/'));
    });
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('a calendar feed opens without signing in, with the owner\'s company', function () {
    $this->b->employee->forceFill(['calendar_token' => str_repeat('b', 48)])->save();
    $path = '/calendrier/abonnement/'.str_repeat('b', 48).'/me.ics';

    $this->get($this->b->url($path))->assertOk();
    if (! CompanyHost::single()) {
        $this->get($this->a->url($path))->assertNotFound();
    }
    // Links handed out before subdomains are on the bare domain: they keep working.
    $this->get(config('app.url').$path)->assertOk();
});

test('the careers page opens for visitors on the company\'s address', function () {
    $this->get($this->b->url('/carrieres'))->assertOk();
    // The request leaves no company behind.
    expect(app(App\Support\CurrentCompany::class)->id())->toBeNull();
});

test('the daily reminders run for each company', function () {
    $this->artisan('reminders:send', ['--dry-run' => true])
        ->expectsOutputToContain($this->a->company->name)
        ->expectsOutputToContain($this->b->company->name)
        ->assertSuccessful();
});
