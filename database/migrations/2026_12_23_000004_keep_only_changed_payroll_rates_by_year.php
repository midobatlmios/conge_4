<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Payroll rates by year: a company kept a full copy of the rates, so a new
 * finance law could not reach it. It now keeps only the rates its Admin
 * changed, by the year they apply from (App\Support\PayrollRates). What
 * differs from the copy it was given is one of those changes, kept from 2025,
 * the first year known: its open months are calculated as before, until a law
 * changes that rate.
 */
return new class extends Migration
{
    private const FIRST_YEAR = 2025;

    public function up(): void
    {
        $given = $this->given();

        foreach (DB::table('companies')->whereNotNull('payroll_settings')->get(['id', 'payroll_settings']) as $company) {
            $copy = (array) json_decode($company->payroll_settings, true);
            $changes = array_filter(
                array_intersect_key($copy, $given),
                fn (mixed $value, string $key) => $this->comparable($value) !== $this->comparable($given[$key]),
                ARRAY_FILTER_USE_BOTH,
            );

            DB::table('companies')->where('id', $company->id)->update([
                'payroll_settings' => $changes === [] ? null : json_encode([self::FIRST_YEAR => $changes]),
            ]);
        }
    }

    /** Back to a full copy, with the changes made for the first year only. */
    public function down(): void
    {
        foreach (DB::table('companies')->get(['id', 'payroll_settings']) as $company) {
            $changes = (array) json_decode((string) $company->payroll_settings, true);

            DB::table('companies')->where('id', $company->id)->update([
                'payroll_settings' => json_encode(array_replace($this->given(), $changes[self::FIRST_YEAR] ?? [])),
            ]);
        }
    }

    /** @return array<string, mixed> config/payroll.php as it was copied to each company until now. */
    private function given(): array
    {
        return [
            'monthly_hours' => 191,
            'days_per_month' => 26,
            'bonus_presets' => [
                ['label' => 'Prime de rendement', 'taxable' => true],
                ['label' => 'Prime exceptionnelle', 'taxable' => true],
                ['label' => 'Indemnité de transport', 'taxable' => false],
                ['label' => 'Prime de panier', 'taxable' => false],
            ],
            'overtime_rates' => ['25' => 1.25, '50' => 1.50, '100' => 2.00],
            'seniority' => [25 => 0.25, 20 => 0.20, 12 => 0.15, 5 => 0.10, 2 => 0.05],
            'cnss_employee_rate' => 0.0448,
            'cnss_ceiling' => 6000,
            'amo_employee_rate' => 0.0226,
            'employer' => [
                'cnss' => ['label' => 'CNSS prestations sociales', 'rate' => 0.0898, 'capped' => true],
                'family' => ['label' => 'Allocations familiales', 'rate' => 0.0640, 'capped' => false],
                'training' => ['label' => 'Taxe de formation professionnelle', 'rate' => 0.0160, 'capped' => false],
                'amo' => ['label' => 'AMO (dont participation)', 'rate' => 0.0411, 'capped' => false],
            ],
            'professional_expenses' => ['threshold_monthly' => 6500, 'low_rate' => 0.35, 'high_rate' => 0.25, 'cap_monthly' => 35000 / 12],
            'ir_brackets' => [
                [40000 / 12, 0.00, 0],
                [60000 / 12, 0.10, 4000 / 12],
                [80000 / 12, 0.20, 10000 / 12],
                [100000 / 12, 0.30, 18000 / 12],
                [180000 / 12, 0.34, 22000 / 12],
                [PHP_FLOAT_MAX, 0.37, 27400 / 12],
            ],
            'family_deduction_per_person' => 500 / 12,
            'family_deduction_max_persons' => 6,
        ];
    }

    /** Same form for equal values: 5 and 5.0, keys in any order (MySQL sorts them). */
    private function comparable(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);

            return array_map($this->comparable(...), $value);
        }

        return is_int($value) || is_float($value) ? sprintf('%.6f', $value) : $value;
    }
};
