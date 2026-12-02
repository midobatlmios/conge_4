<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('company #1 exists, active, after the migrations', function () {
    $company = Company::find(Company::FIRST);

    expect($company)->not->toBeNull()
        ->and($company->status)->toBe(Company::ACTIVE)
        ->and($company->slug)->not->toBe('');
});

test('the settings row saved from the Entreprise page belongs to company #1', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Hr]))
        ->put('/admin/company', ['name' => 'Atlas Distribution', 'address' => '45 bd Abdelmoumen', 'city' => 'Casablanca', 'signatory_name' => 'N. El Amrani'])
        ->assertSessionHasNoErrors();

    $settings = CompanySetting::current();
    expect($settings->company_id)->toBe(Company::FIRST)
        ->and(Company::find(Company::FIRST)->settings->is($settings))->toBeTrue();
});

test('a new user belongs to company #1', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);

    expect($admin->company_id)->toBe(Company::FIRST)
        ->and($admin->company->is(Company::find(Company::FIRST)))->toBeTrue();
});

test('the migrations name company #1 after the existing settings and attach settings and users to it', function () {
    $user = User::factory()->create();
    // Back to before multi-company, whatever migrations came after it.
    $steps = DB::table('migrations')->where('migration', '>=', '2026_12_20_000000_create_companies')->count();
    $this->artisan('migrate:rollback', ['--step' => $steps])->assertSuccessful();
    DB::table('company_settings')->insert(['name' => 'Société Atlas Distribution', 'created_at' => '2026-01-15 09:00:00', 'updated_at' => now()]);

    $this->artisan('migrate')->assertSuccessful();

    $company = Company::findOrFail(Company::FIRST);
    expect($company->name)->toBe('Société Atlas Distribution')
        ->and($company->slug)->toBe('societe-atlas-distribution')
        ->and($company->created_at->toDateString())->toBe('2026-01-15')
        ->and(DB::table('company_settings')->value('company_id'))->toBe(Company::FIRST)
        ->and(DB::table('users')->where('id', $user->id)->value('company_id'))->toBe(Company::FIRST);
});
