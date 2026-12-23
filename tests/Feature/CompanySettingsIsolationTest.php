<?php

use App\Models\CompanySetting;
use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 8.8: each company has its own details, branding and logo. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** @return array<string, string> */
function settingsFor(string $name, string $color): array
{
    return ['name' => $name, 'address' => '1 rue X', 'city' => 'Rabat', 'signatory_name' => 'X', 'brand_color' => $color, 'ice' => $name === 'Atlas Distribution' ? '001111111000011' : '002222222000022'];
}

beforeEach(function () {
    Storage::fake(CompanySetting::DISK);
    $this->actingAs($this->a->hr)->put('/admin/company', settingsFor('Atlas Distribution', '#1D4E89'))->assertSessionHasNoErrors();
    $this->actingAs($this->b->hr)->put('/admin/company', settingsFor('Bennani Textile', '#0F7B3F'))->assertSessionHasNoErrors();
});

test('each company saves its own settings row', function () {
    expect(CompanySetting::withoutGlobalScopes()->orderBy('company_id')->pluck('name', 'company_id')->all())
        ->toBe([$this->a->company->id => 'Atlas Distribution', $this->b->company->id => 'Bennani Textile']);
});

test('every page shows the signed-in person\'s own company branding', function () {
    $this->actingAs($this->a->employee)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('brand.name', 'Atlas Distribution')->where('brand.color', '#1D4E89'));

    $this->actingAs($this->b->employee)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('brand.name', 'Bennani Textile')->where('brand.color', '#0F7B3F'));
    $this->actingAs($this->b->hr);
    $this->assertCannotSee($this->get('/admin/company'), 'Atlas Distribution', '001111111000011');
    $this->assertCannotSee($this->get('/manifest.webmanifest'), 'Atlas Distribution');
});

test('each company sees its own logo, and removing one keeps the other', function () {
    $this->actingAs($this->a->hr)->post('/admin/company/logo', ['logo' => UploadedFile::fake()->image('a.png', 120, 60)]);
    $this->actingAs($this->b->hr)->get('/brand/logo')->assertNotFound();

    $this->post('/admin/company/logo', ['logo' => UploadedFile::fake()->image('b.png', 240, 60)]);
    $this->delete('/admin/company/logo');
    $this->get('/brand/logo')->assertNotFound();

    $this->actingAs($this->a->hr)->get('/brand/logo')->assertOk();
});

test('visitors see the branding of the company whose address they open', function () {
    auth()->logout();

    $this->get($this->a->url('/login'))->assertInertia(fn ($page) => $page->where('brand.name', 'Atlas Distribution'));
    $this->get($this->b->url('/login'))->assertInertia(fn ($page) => $page->where('brand.name', 'Bennani Textile'));
    // The bare domain belongs to no company.
    $this->assertCannotSee($this->get(config('app.url').'/login'), 'Atlas Distribution', 'Bennani Textile');
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');
