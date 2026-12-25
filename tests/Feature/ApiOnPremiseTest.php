<?php

use App\Models\ApiKey;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CallsApi;
use Tests\Concerns\OnPremise;

/* The API (T7) on a client's own server: the same, without a public demo. */

uses(RefreshDatabase::class, OnPremise::class, CallsApi::class);

test('the documentation opens, a key works, and there is no demo', function () {
    $api = rtrim(config('app.url'), '/').'/api/v1';
    $key = $this->apiKey();

    $this->artisan('demo:refresh')->assertSuccessful();
    expect(Company::count())->toBe(1)->and(ApiKey::demoText())->toBeNull();

    $this->get('/documentation-api')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ApiDocumentation')->where('demo', null)->where('spec.servers', [['url' => $api]]));
    $this->getJson('/api/v1/openapi.json')->assertOk()->assertJsonPath('servers.0.url', $api);
    $this->api($key)->assertOk()->assertJsonPath('data.company', Company::findOrFail(Company::FIRST)->name);
    $this->api($key, '/employees')->assertOk()->assertJsonPath('next', null);
});
