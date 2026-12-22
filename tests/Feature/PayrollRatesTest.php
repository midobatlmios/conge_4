<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\EmploymentContract;
use App\Models\User;
use App\Services\PayslipCalculator;
use App\Support\CurrentCompany;
use App\Support\PayrollRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\TwoCompanies;

/* 8.15: each company keeps its own payroll rates, edited by its Administrateur; the legal ones depend on the year. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** Payslip figures of a 10 000 DH employee hired in 2020, in the current company. */
function monthFigures(User $employee, string $month = '2026-06-01'): array
{
    $calculator = app(PayslipCalculator::class);
    $user = User::with(['contracts', 'careerChanges', 'profile'])->find($employee->id);

    return $calculator->compute($calculator->inputs($user, now()->parse($month)), now()->parse($month));
}

/** What the "Taux de paie" page sends back when nothing is changed. */
function ratesForm(int $year): array
{
    $rates = test()->get("/admin/payroll-rates?year={$year}")->assertOk()->inertiaPage()['props']['rates'];
    $rates['employer'] = collect($rates['employer'])->mapWithKeys(fn ($e) => [$e['key'] => $e['rate']])->all();

    return $rates;
}

/** The migration that turns each company's full copy of the rates into its changes by year. */
function ratesMigration(): object
{
    return require database_path('migrations/2026_12_23_000004_keep_only_changed_payroll_rates_by_year.php');
}

/** Annual IR of a year's barème, before the family deduction. */
function annualTax(int $year, float $taxable): float
{
    foreach (PayrollRates::legal($year)['ir_brackets'] as [$upTo, $rate, $deduction]) {
        if ($taxable / 12 <= $upTo + 0.0001) {
            return round($taxable * $rate - $deduction * 12, 2);
        }
    }
}

beforeEach(function () {
    $this->travelTo('2026-07-10');
    foreach ([$this->a, $this->b] as $people) {
        app(CurrentCompany::class)->run($people->company, function () use ($people) {
            $people->employee->forceFill(['hire_date' => '2020-01-01'])->save();
            EmploymentContract::create(['user_id' => $people->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2020-01-01']);
        });
    }
});

test('each year has the figures of its finance law', function () {
    // Annual limit => rate, as the law states them (CGI art. 73-I and 247-XXXXVII).
    $scales = [
        2025 => [[40000, 0], [60000, 10], [80000, 20], [100000, 30], [180000, 34], [null, 37]],
        2026 => [[40000, 0], [60000, 10], [80000, 20], [100000, 30], [180000, 34], [null, 37]],
        2027 => [[60000, 0], [80000, 10], [100000, 20], [180000, 34], [null, 37]],
        2028 => [[60000, 0], [100000, 10], [200000, 25], [null, 37]],
        2029 => [[60000, 0], [130000, 10], [200000, 20], [null, 35]],
        2030 => [[60000, 0], [150000, 10], [200000, 20], [null, 30]],
        2031 => [[60000, 0], [150000, 10], [500000, 20], [null, 30]],
        2032 => [[60000, 0], [150000, 10], [500000, 20], [null, 30]],
    ];

    foreach ($scales as $year => $expected) {
        $brackets = PayrollRates::legal($year)['ir_brackets'];
        expect(array_map(fn ($b) => [$b[0] === PHP_FLOAT_MAX ? null : (int) round($b[0] * 12), (int) round($b[1] * 100)], $brackets))->toBe($expected);

        // The amounts to deduct make the tax continuous: the same on both sides of every limit.
        foreach (array_slice($brackets, 0, -1) as $i => [$upTo, $rate, $deduction]) {
            [, $nextRate, $nextDeduction] = $brackets[$i + 1];
            expect($upTo * $rate - $deduction)->toEqualWithDelta($upTo * $nextRate - $nextDeduction, 0.001, "{$year}, bracket {$i}");
        }
    }

    // Family deduction: 500 DH a year per dependent, 600 since 2026, 700 since 2027.
    expect(collect([2025, 2026, 2027, 2031])->map(fn ($year) => (int) round(PayrollRates::legal($year)['family_deduction_per_person'] * 12))->all())->toBe([500, 600, 700, 700])
        ->and(PayrollRates::legal(2026)['professional_expenses']['high_rate'])->toBe(0.25)
        ->and(PayrollRates::legal(2027)['professional_expenses'])->toMatchArray(['low_rate' => 0.45, 'high_rate' => 0.45, 'cap_monthly' => 35000 / 12])
        // Example of the DGI circular n° 737: 96 000 DH taxable, 10 800 DH of tax in 2026.
        ->and(annualTax(2026, 96000))->toBe(10800.0)
        ->and(annualTax(2027, 96000))->toBe(5200.0);
});

test('a payslip uses the rates of its month\'s year', function () {
    app(CurrentCompany::class)->run($this->a->company, function () {
        $this->a->employee->profile()->updateOrCreate([], ['marital_status' => 'marie', 'children_count' => 2]);

        // 10 000 + 10 % seniority = 11 000 gross; CNSS 268.80 and AMO 248.60 in both years.
        $december = monthFigures($this->a->employee, '2026-12-01');
        $january = monthFigures($this->a->employee, '2027-01-01');

        // 2026: 25 % = 2 750; 7 732.60 × 30 % − 1 500 = 819.78; − 3 × 50.
        expect($december)->toMatchArray(['gross' => 11000.0, 'cnss' => 268.8, 'amo' => 248.6, 'professional_expenses' => 2750.0, 'taxable' => 7732.6, 'family_deduction' => 150.0, 'ir' => 669.78])
            // 2027: 45 % capped at 2 916.67; 7 565.93 × 20 % − 1 166.67 = 346.52; − 3 × 58.33.
            ->and($january)->toMatchArray(['gross' => 11000.0, 'cnss' => 268.8, 'amo' => 248.6, 'professional_expenses' => 2916.67, 'taxable' => 7565.93, 'family_deduction' => 175.0, 'ir' => 171.52]);
    });
});

test('a new company has the legal rates, with no change of its own', function () {
    $company = Company::create(['name' => 'Nouvelle', 'slug' => 'nouvelle']);

    expect($company->payroll_settings)->toBeNull()
        ->and(app(CurrentCompany::class)->run($company, fn () => app(PayrollRates::class)->forYear(2027)))->toBe(PayrollRates::legal(2027));
});

test('saving a year unchanged stores nothing and keeps every payslip figure', function () {
    $months = ['2025-06-01', '2026-06-01', '2027-06-01', '2031-06-01'];
    $figures = fn () => app(CurrentCompany::class)->run($this->a->company, fn () => array_map(fn ($month) => monthFigures($this->a->employee, $month), $months));
    $before = $figures();

    $this->actingAs($this->a->admin);
    foreach (PayrollRates::years() as $year) {
        $this->put('/admin/payroll-rates', ratesForm($year))->assertSessionHasNoErrors();
    }

    expect(Company::find($this->a->company->id)->payroll_settings)->toBeEmpty()
        ->and($figures())->toEqual($before);
});

test('a company\'s new rates apply to its payslips only', function () {
    $this->actingAs($this->b->admin);
    $this->put('/admin/payroll-rates', [...ratesForm(2026), 'cnss_employee_rate' => 5, 'cnss_ceiling' => 7000])->assertSessionHasNoErrors();

    $current = app(CurrentCompany::class);
    // B: 5 % of 7 000 (the gross with 10 % seniority is above the new ceiling). A: 4.48 % of 6 000.
    expect($current->run($this->b->company, fn () => monthFigures($this->b->employee))['cnss'])->toEqual(350.0)
        ->and($current->run($this->a->company, fn () => monthFigures($this->a->employee))['cnss'])->toEqual(268.8);

    $this->actingAs($this->a->admin)->get('/admin/payroll-rates')->assertInertia(fn ($page) => $page
        ->where('rates.year', 2026)->where('rates.cnss_employee_rate', 4.48)->where('rates.cnss_ceiling', 6000));
});

test('a company\'s change carries on until a law or the company changes that rate', function () {
    $this->actingAs($this->a->admin);
    $this->put('/admin/payroll-rates', [...ratesForm(2026), 'cnss_ceiling' => 7000, 'family_deduction_annual' => 660])->assertSessionHasNoErrors();
    expect(array_keys(Company::find($this->a->company->id)->payroll_settings[2026]))->toEqualCanonicalizing(['cnss_ceiling', 'family_deduction_per_person']);

    $rate = fn (string $key, int $year) => app(CurrentCompany::class)->run($this->a->company, fn () => PayrollRates::get($key, $year));

    // Not in 2025; in 2027 the law sets the family deduction again, not the ceiling.
    expect($rate('cnss_ceiling', 2025))->toEqual(6000)
        ->and($rate('cnss_ceiling', 2026))->toEqual(7000)
        ->and($rate('cnss_ceiling', 2028))->toEqual(7000)
        ->and($rate('family_deduction_per_person', 2026) * 12)->toEqualWithDelta(660, 0.001)
        ->and($rate('family_deduction_per_person', 2027) * 12)->toEqualWithDelta(700, 0.001);

    // Back to the legal ceiling from 2028; then 2026 back to the law: nothing of its own is left there.
    $this->put('/admin/payroll-rates', [...ratesForm(2028), 'cnss_ceiling' => 6000])->assertSessionHasNoErrors();
    expect($rate('cnss_ceiling', 2027))->toEqual(7000)->and($rate('cnss_ceiling', 2028))->toEqual(6000);

    $this->put('/admin/payroll-rates', [...ratesForm(2026), 'cnss_ceiling' => 6000, 'family_deduction_annual' => 600])->assertSessionHasNoErrors();
    expect(array_keys(Company::find($this->a->company->id)->payroll_settings))->toBe([2028]);
});

test('only the known years have a page', function () {
    $this->actingAs($this->a->admin)->get('/admin/payroll-rates?year=1999')->assertInertia(fn ($page) => $page->where('rates.year', 2026)->where('years', range(2025, 2031)));
    $this->put('/admin/payroll-rates', [...ratesForm(2026), 'year' => 1999])->assertSessionHasErrors('year');
});

test('the seniority bonus does not depend on the order MySQL keeps the rates in', function () {
    // MySQL sorts the keys of a JSON object: 2, 5, 12, 20, 25.
    $this->a->company->forceFill(['payroll_settings' => [2025 => ['seniority' => [2 => 0.05, 5 => 0.11, 12 => 0.15, 20 => 0.20, 25 => 0.25]]]])->save();

    // Hired in January 2020: 6 years in June 2026.
    expect(app(CurrentCompany::class)->run($this->a->company, fn () => monthFigures($this->a->employee))['seniority_rate'])->toEqual(0.11);
});

test('the full copies kept until now become the changes the company made', function () {
    $copy = fn (array $changes) => json_encode([...array_diff_key(config('payroll'), ['first_year' => 1, 'years' => 1]), ...$changes]);
    $settings = fn (Company $company) => DB::table('companies')->where('id', $company->id)->value('payroll_settings');
    DB::table('companies')->where('id', $this->a->company->id)->update(['payroll_settings' => $copy([])]);
    // B had its own CNSS ceiling; its seniority is the default one, in MySQL's order.
    DB::table('companies')->where('id', $this->b->company->id)->update(['payroll_settings' => $copy(['cnss_ceiling' => 7000, 'seniority' => [2 => 0.05, 5 => 0.10, 12 => 0.15, 20 => 0.20, 25 => 0.25]])]);

    ratesMigration()->up();

    expect($settings($this->a->company))->toBeNull()
        ->and(json_decode($settings($this->b->company), true))->toBe([2025 => ['cnss_ceiling' => 7000]]);

    app(PayrollRates::class)->flush();
    $rates = app(CurrentCompany::class)->run($this->b->company, fn () => app(PayrollRates::class)->forYear(2027));
    expect($rates)->toEqual([...PayrollRates::legal(2027), 'cnss_ceiling' => 7000]);

    ratesMigration()->down();
    expect(json_decode($settings($this->b->company), true))->toMatchArray(['cnss_ceiling' => 7000, 'cnss_employee_rate' => 0.0448]);
});

test('IR brackets must rise and only the last one is open', function () {
    $this->actingAs($this->a->admin);
    $rates = ratesForm(2027);
    $rates['ir_brackets'][2]['upper_annual'] = 1000;

    $this->put('/admin/payroll-rates', $rates)->assertSessionHasErrors('ir_brackets');
});

test('only the Administrateur sees and changes the rates', function () {
    foreach ([$this->a->hr, $this->a->employee, User::factory()->create(['role' => Role::Payroll])] as $user) {
        $this->actingAs($user)->get('/admin/payroll-rates')->assertForbidden();
        $this->actingAs($user)->put('/admin/payroll-rates', [])->assertForbidden();
    }
});
