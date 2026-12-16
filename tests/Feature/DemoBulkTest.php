<?php

use App\Models\Company;
use App\Models\Demande;
use App\Models\EmployeeProfile;
use App\Models\Invoice;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Rules\MoroccanRib;
use App\Services\LeaveCalculator;
use App\Support\CurrentCompany;
use Database\Seeders\BulkDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/* demo:bulk: many fictional companies, each with valid people and history, added and removed safely. */

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    Storage::fake('local');
});

function bulkCompanies()
{
    return Company::whereIn('id', User::withoutGlobalScope(CompanyScope::class)->where('email', 'like', '%'.BulkDemoSeeder::MARK)->distinct()->pluck('company_id'))->get();
}

test('it adds companies full of valid people and history, and sends nothing', function () {
    Mail::fake();
    Notification::fake();

    $this->artisan('demo:bulk', ['--companies' => 2, '--min' => 10, '--max' => 12, '--seed' => 7])->assertSuccessful();

    $companies = bulkCompanies();
    expect($companies)->toHaveCount(2)
        ->and(Company::whereKey(Company::FIRST)->exists())->toBeTrue();

    foreach ($companies as $company) {
        app(CurrentCompany::class)->run($company, function () use ($company) {
            $domain = $company->slug.BulkDemoSeeder::MARK;
            $people = User::all();

            // The easy logins, everyone in this company only, managers from the same company.
            expect($people->count())->toBeBetween(10, 12)
                ->and($people->pluck('email'))->toContain("admin@{$domain}", "rh@{$domain}", "manager@{$domain}", "employe@{$domain}")
                ->and(User::withoutGlobalScope(CompanyScope::class)->whereIn('id', $people->pluck('manager_id')->filter())->pluck('company_id')->unique()->all())->toBe([$company->id]);

            // Leave within the rules: no one's balance is below zero.
            $calculator = app(LeaveCalculator::class);
            foreach ($people->filter->isActive() as $person) {
                expect($calculator->balance($person)['remainingDays'])->toBeGreaterThanOrEqual(0, "{$person->email} is over their allowance");
            }

            // Personal data the app's own rules accept, a contract each, some leave and invoices.
            foreach (EmployeeProfile::whereNotNull('rib')->get() as $profile) {
                expect(Validator::make(['rib' => $profile->rib], ['rib' => [new MoroccanRib]])->passes())->toBeTrue();
            }
            expect(User::doesntHave('contracts')->count())->toBe(0)
                ->and(Demande::count())->toBeGreaterThan(0)
                ->and(Invoice::withoutGlobalScopes()->where('company_id', $company->id)->count())->toBeGreaterThan(0);
        });
    }

    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

test('--remove takes only the bulk companies away', function () {
    $this->artisan('demo:bulk', ['--companies' => 1, '--min' => 10, '--max' => 10, '--seed' => 3])->assertSuccessful();
    $id = bulkCompanies()->sole()->id;

    $this->artisan('demo:bulk', ['--remove' => true, '--no-interaction' => true])->assertSuccessful();

    expect(bulkCompanies())->toHaveCount(0)
        ->and(Company::find($id))->toBeNull()
        ->and(User::withoutGlobalScope(CompanyScope::class)->where('company_id', $id)->count())->toBe(0)
        ->and(Company::whereKey(Company::FIRST)->exists())->toBeTrue();
});

test('it never runs in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:bulk', ['--companies' => 1])->assertFailed();

    expect(bulkCompanies())->toHaveCount(0);
});
