<?php

namespace App\Support;

use App\Models\Company;

/**
 * The payroll rates of a year, for the current company.
 *
 * The legal rates come from config/payroll.php (first year, then what each
 * finance law changed). The company's Admin can change them on the "Taux de
 * paie" page; companies.payroll_settings keeps only those changes, by the year
 * they apply from: {"2027": {"cnss_ceiling": 7000}}.
 *
 * For each rate, the latest change up to the year wins, whether it comes from
 * the law or from the company, and the company's wins within the same year. So
 * a company's own rate carries on into the next years until a new law changes
 * that rate, or the company does.
 */
class PayrollRates
{
    /** @var array<string, array<string, mixed>> Rates by company and year. */
    private array $rates = [];

    public function __construct(private readonly CurrentCompany $current) {}

    public static function get(string $key, int $year): mixed
    {
        return app(self::class)->forYear($year)[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function forYear(int $year): array
    {
        $companyId = $this->current->idOrFail();

        return $this->rates["{$companyId}-{$year}"] ??= self::merge(
            $year,
            (array) Company::query()->whereKey($companyId)->value('payroll_settings'),
        );
    }

    /**
     * The rates of the law for a year, without any company's changes.
     *
     * @return array<string, mixed>
     */
    public static function legal(int $year): array
    {
        return self::merge($year, []);
    }

    /** @return list<int> Years with their own page: from the first one known to the last law, next year at least. */
    public static function years(): array
    {
        return range((int) config('payroll.first_year'), max(today()->year + 1, ...array_keys(config('payroll.years'))));
    }

    /**
     * Saves a company's rates for a year: only what differs from the rates
     * it would have that year anyway.
     *
     * @param  array<string, mixed>  $rates
     */
    public static function store(Company $company, int $year, array $rates): void
    {
        $settings = (array) $company->payroll_settings;
        unset($settings[$year]);

        $without = self::merge($year, $settings);
        $changes = array_filter($rates, fn (mixed $value, string $key) => self::comparable($value) !== self::comparable($without[$key] ?? null), ARRAY_FILTER_USE_BOTH);
        if ($changes !== []) {
            $settings[$year] = $changes;
        }

        ksort($settings);
        $company->payroll_settings = $settings;
        $company->save();
    }

    public function flush(): void
    {
        $this->rates = [];
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $own  The company's changes by year.
     * @return array<string, mixed>
     */
    private static function merge(int $year, array $own): array
    {
        $config = config('payroll');
        $law = $config['years'];
        $first = (int) $config['first_year'];
        $rates = array_diff_key($config, ['first_year' => true, 'years' => true]);

        $steps = array_unique([$first, ...array_keys($law), ...array_keys($own)]);
        sort($steps);
        foreach ($steps as $step) {
            // Months before the first year use its rates.
            if ($step <= max($year, $first)) {
                $rates = array_replace($rates, $law[$step] ?? [], $own[$step] ?? []);
            }
        }

        // MySQL sorts the keys of a stored JSON object ("2", "5", "12"…): put back the
        // order PayslipCalculator relies on, highest seniority first.
        krsort($rates['seniority']);

        return $rates;
    }

    /** A rate in a form two equal values share: 5 and 5.0, 1/3 and 0.333333, keys in any order. */
    private static function comparable(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);

            return array_map(self::comparable(...), $value);
        }

        return is_int($value) || is_float($value) ? sprintf('%.6f', $value) : $value;
    }
}
