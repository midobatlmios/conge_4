<?php

namespace App\Support;

use App\Models\Company;
use InvalidArgumentException;

/**
 * The current company's leave rules: what it changed (companies.leave_settings)
 * over the defaults of config/conge.php. Defaults are read live, so a test's
 * config([...]) still applies to a company that kept them.
 *
 * Other settings in config/conge.php are the platform's, the same for every
 * company: upload limits, legal periods (CNSS), reminders. Data retention has
 * its own: RetentionRules.
 */
class LeaveRules
{
    /** The rules a company may change. */
    public const KEYS = [
        'max_days_per_year', 'seniority_bonus_days', 'seniority_years', 'max_days_with_seniority',
        'carry_over_expiry', 'eligibility_months', 'counted_types', 'fixed_deductions',
        'half_day_types', 'document_types', 'sick_leave_backdate_days', 'type_limits', 'working_days',
        'coverage_threshold',
    ];

    /** @var array<int, array<string, mixed>> Changed rules by company. */
    private array $overrides = [];

    public function __construct(private readonly CurrentCompany $current) {}

    public static function get(string $key): mixed
    {
        return app(self::class)->value($key);
    }

    public function value(string $key): mixed
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new InvalidArgumentException("[{$key}] is not a leave rule a company can change.");
        }

        // No company (visitors' pages): the defaults.
        $companyId = $this->current->id();
        $overrides = $companyId === null ? [] : $this->overrides[$companyId] ??= (array) Company::query()->whereKey($companyId)->value('leave_settings');

        return array_key_exists($key, $overrides) ? $overrides[$key] : config("conge.{$key}");
    }

    public function flush(): void
    {
        $this->overrides = [];
    }
}
