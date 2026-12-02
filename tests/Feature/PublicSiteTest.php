<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.24: the bare domain is the public site; a company's subdomain opens the app. */

uses(RefreshDatabase::class, TwoCompanies::class);

function platformUrl(string $path): string
{
    return rtrim(config('app.url'), '/').$path;
}

test('the bare domain shows the public site with the prices', function () {
    config(['billing.monthly_price' => 50, 'billing.yearly_price' => 40]);

    $this->get(platformUrl('/'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Site/Home')
        ->where('prices', ['monthly' => 50, 'yearly' => 40])
        ->where('domain', config('app.domain'))
        // No company here: its name and colors never show.
        ->where('brand.name', null));
});

test('the public site opens in the visitor\'s language', function () {
    $this->put(platformUrl('/locale'), ['locale' => 'ar']);

    $this->get(platformUrl('/'))->assertInertia(fn ($page) => $page->component('Site/Home')->where('locale', 'ar'));
});

test('"/" on a company\'s address opens the app', function () {
    $this->get($this->a->url('/'))->assertRedirect($this->a->url('/login'));
    $this->actingAs($this->a->employee)->get($this->a->url('/'))->assertRedirect($this->a->url('/dashboard'));
});

test('"Créer mon espace" belongs to the bare domain', function () {
    $this->get(platformUrl('/creer-mon-espace'))->assertOk()->assertInertia(fn ($page) => $page->component('Site/Signup'));
    $this->get($this->a->url('/creer-mon-espace'))->assertRedirect(platformUrl('/creer-mon-espace'));
});
