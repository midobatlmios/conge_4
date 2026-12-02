<?php

namespace App\Support;

use App\Models\Company;

/**
 * The current company's payroll rates (same shape as config/payroll.php).
 *
 * Each company gets a copy of config/payroll.php when it is created, then its
 * Admin keeps them up to date (finance law, CNSS decisions) on the "Taux de
 * paie" page. A rate missing from the company's copy (added to the config
 * later) falls back to the config value.
 */
class PayrollRates
{
    /** @var array<int, array<string, mixed>> Rates by company. */
    private array $rates = [];

    public function __construct(private readonly CurrentCompany $current) {}

    public static function get(string $key): mixed
    {
        return app(self::class)->all()[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $companyId = $this->current->idOrFail();

        return $this->rates[$companyId] ??= array_replace(
            config('payroll'),
            (array) Company::query()->whereKey($companyId)->value('payroll_settings'),
        );
    }

    public function flush(): void
    {
        $this->rates = [];
    }
}
