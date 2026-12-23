<?php

namespace App\Support;

use App\Models\Company;
use App\Models\User;
use Illuminate\Validation\Rules\Password;

/**
 * A company's sign-in rules: what it changed (companies.security_settings)
 * over DEFAULTS. Password::defaults() reads them (AppServiceProvider), so
 * every form that sets a password follows the current company's rules.
 */
class SecurityPolicy
{
    /** Who must use two-step sign-in. */
    public const NOBODY = 'none';

    /** Admin, RH and Paie: the accounts that see everyone's data. */
    public const HR = 'hr';

    public const EVERYONE = 'all';

    public const DEFAULTS = [
        'password_min_length' => 8,
        // Upper and lower case letters and a number.
        'password_mixed' => false,
        // null: never expires.
        'password_expiry_days' => null,
        'max_attempts' => 5,
        'lockout_minutes' => 1,
        'two_factor' => self::NOBODY,
    ];

    /** @param  array<string, mixed>  $values */
    private function __construct(private readonly array $values) {}

    /** The rules of $companyId, by default the current company; the defaults without one. */
    public static function for(?int $companyId = null): self
    {
        $companyId ??= app(CurrentCompany::class)->id();
        $changed = $companyId === null ? [] : (array) Company::query()->find($companyId, ['id', 'security_settings'])?->security_settings;

        return new self([...self::DEFAULTS, ...array_intersect_key($changed, self::DEFAULTS)]);
    }

    public function get(string $key): mixed
    {
        return $this->values[$key];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function passwordRule(): Password
    {
        $rule = Password::min($this->values['password_min_length']);

        return $this->values['password_mixed'] ? $rule->mixedCase()->numbers() : $rule;
    }

    /**
     * For the hint under password fields.
     *
     * @return array{min: int, mixed: bool}
     */
    public function passwordHint(): array
    {
        return ['min' => $this->values['password_min_length'], 'mixed' => $this->values['password_mixed']];
    }

    public function passwordExpired(User $user): bool
    {
        $days = $this->values['password_expiry_days'];
        $since = $user->password_changed_at ?? $user->created_at;

        return $days !== null && $since !== null && $since->copy()->addDays($days)->isPast();
    }

    public function requiresTwoFactor(User $user): bool
    {
        return match ($this->values['two_factor']) {
            self::EVERYONE => true,
            self::HR => $user->canViewHr(),
            default => false,
        };
    }
}
