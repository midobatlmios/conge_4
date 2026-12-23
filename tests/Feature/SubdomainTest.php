<?php

use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/*
 * 8.23: each company works on its own subdomain ({slug}.{app.domain}); the
 * bare domain belongs to no company and sends visitors to their space.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

function bareDomain(string $path): string
{
    return rtrim(config('app.url'), '/').$path;
}

test('company #1 works on its subdomain', function () {
    $this->actingAs($this->a->employee)->get($this->a->url('/dashboard'))->assertOk();
    $this->get($this->a->url('/login'))->assertRedirect();

    auth()->logout();
    $this->get($this->a->url('/login'))->assertOk()->assertInertia(fn ($page) => $page->component('auth/login'));
});

test('an unknown subdomain is not found', function () {
    $this->get(str_replace($this->a->company->slug.'.', 'inconnue.', $this->a->url('/login')))->assertNotFound();
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('a user of another company is a guest on this address, and never sees its data', function () {
    $this->actingAs($this->b->hr)->get($this->a->url('/admin/users'))->assertRedirect($this->a->url('/login'));
    $this->actingAs($this->b->hr)->get($this->b->url('/admin/users'))->assertOk();
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('links point to the current company\'s address, also outside requests', function () {
    $current = app(CurrentCompany::class);

    expect($current->run($this->b->company, fn () => route('dashboard')))->toBe($this->b->url('/dashboard'))
        ->and($current->run($this->a->company, fn () => url('/demandes')))->toBe($this->a->url('/demandes'))
        ->and(route('home'))->toBe(rtrim(config('app.url'), '/'));
});

test('the bare domain asks for the space\'s address and sends the visitor there', function () {
    $this->get(bareDomain('/login'))->assertOk()->assertInertia(fn ($page) => $page->component('auth/find-workspace'));

    $this->post(bareDomain('/espace'), ['workspace' => $this->b->company->slug], ['X-Inertia' => 'true'])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', $this->b->url('/login'));

    // The full address works too.
    $this->post(bareDomain('/espace'), ['workspace' => $this->b->url('/login')], ['X-Inertia' => 'true'])
        ->assertHeader('X-Inertia-Location', $this->b->url('/login'));

    $this->post(bareDomain('/espace'), ['workspace' => 'inconnue'])->assertSessionHasErrors('workspace');
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('company pages on the bare domain send guests to "find your space"', function () {
    $this->get(bareDomain('/dashboard'))->assertRedirect(bareDomain('/login'));
    $this->get(bareDomain('/carrieres'))->assertRedirect(bareDomain('/login'));
    $this->get(bareDomain('/'))->assertOk();
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('someone still signed in on the bare domain goes to the same page in their space', function () {
    $this->actingAs($this->b->employee)->get(bareDomain('/demandes?annee=2026'))
        ->assertRedirect($this->b->url('/demandes?annee=2026'));
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');
