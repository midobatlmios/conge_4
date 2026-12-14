<?php

use App\Models\Company;
use App\Models\Invoice;
use App\Models\PlatformAdmin;
use App\Services\PlatformStats;
use App\Services\SetupChecklist;
use App\Support\CurrentCompany;
use Database\Seeders\DemoPlatformSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/* 8.37: the demo platform — ten companies, their invoices and a platform administrator. */

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    $this->seed(DemoSeeder::class);
    $this->seed(DemoPlatformSeeder::class);
    $this->companies = Company::query()->orderBy('id')->get()->keyBy('slug');
});

test('ten companies of different sizes and cycles, and a platform administrator', function () {
    expect($this->companies->keys()->all())->toBe(['atlas', 'riad-conseil', 'clinique-andalous', 'boulangeries-zitoun', 'studio-nour', 'sahara-logistique', 'hotel-mogador', 'ecole-orangers', 'textile-souss', 'oasis-pharma'])
        ->and($this->companies->map(fn (Company $company) => $company->users()->count())->all())
        ->toBe(['atlas' => 27, 'riad-conseil' => 7, 'clinique-andalous' => 18, 'boulangeries-zitoun' => 10, 'studio-nour' => 3, 'sahara-logistique' => 80, 'hotel-mogador' => 42, 'ecole-orangers' => 33, 'textile-souss' => 61, 'oasis-pharma' => 24])
        ->and($this->companies['riad-conseil']->billing_cycle)->toBe(Company::YEARLY);

    $admin = PlatformAdmin::where('email', DemoPlatformSeeder::ADMIN_EMAIL)->sole();
    expect(Hash::check(DemoPlatformSeeder::ADMIN_PASSWORD, $admin->password))->toBeTrue();
});

test('a year of invoices, numbered in order, mostly paid', function () {
    $invoices = Invoice::withoutGlobalScopes()->orderBy('id')->get();

    // Numbers follow the issue dates, as the daily command would have made them.
    expect($invoices->pluck('issued_on')->map->toDateString()->all())->toBe($invoices->sortBy('number')->pluck('issued_on')->map->toDateString()->values()->all())
        ->and($invoices->where('company_id', Company::FIRST)->where('kind', Invoice::MONTH)->count())->toBe(13)
        ->and($invoices->where('company_id', $this->companies['studio-nour']->id))->toBeEmpty()
        ->and($invoices->whereNotNull('paid_on')->count())->toBeGreaterThan(intdiv($invoices->count() * 3, 4));

    // The yearly company: its year, and a complement for the people who joined.
    $riad = $invoices->where('company_id', $this->companies['riad-conseil']->id);
    expect($riad->where('kind', Invoice::YEAR)->count())->toBe(1)
        ->and($riad->where('kind', Invoice::ADJUSTMENT)->sum('employees'))->toBe(2);
});

test('one late payer in read-only, one inactive company, one suspended, one still setting up', function () {
    $overdue = $this->companies->map(fn (Company $company) => $company->overdueInvoice() !== null)->filter()->keys()->all();
    expect($overdue)->toBe(['clinique-andalous']);

    $stats = app(PlatformStats::class)->all();
    expect($stats['companies']['active'])->toBe(9)
        ->and($stats['companies']['suspended'])->toBe(1)
        ->and(collect($stats['at_risk']['companies'])->pluck('name')->all())->toBe(['Boulangeries Zitoun'])
        ->and($stats['revenue']['total'])->toBeGreaterThan(0);

    $nour = $this->companies['studio-nour'];
    $admin = $nour->users()->where('role', 'admin')->sole();
    expect(app(CurrentCompany::class)->run($nour, fn () => app(SetupChecklist::class)->for($admin)))->not->toBeNull();
});
