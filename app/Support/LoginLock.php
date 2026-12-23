<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Locks an account's sign-in after too many wrong tries (SecurityPolicy). By
 * account, not by IP address: changing address gives no extra tries. Unknown
 * e-mails lock the same way, so a lock doesn't say that an account exists.
 */
class LoginLock
{
    /** Tries are counted together over at least this long. */
    private const WINDOW_MINUTES = 15;

    /** A six-digit code is easier to guess than a password: never a shorter lock. */
    private const TWO_FACTOR_MINUTES = 15;

    private function __construct(private readonly string $key, private readonly int $max, private readonly int $minutes) {}

    public static function password(?int $companyId, string $email): self
    {
        $policy = SecurityPolicy::for($companyId);

        return new self('login:'.($companyId ?? 0).':'.sha1(Str::lower(trim($email))), $policy->get('max_attempts'), $policy->get('lockout_minutes'));
    }

    public static function twoFactor(User $user): self
    {
        $policy = SecurityPolicy::for($user->company_id);

        return new self('two-factor:'.$user->id, $policy->get('max_attempts'), max(self::TWO_FACTOR_MINUTES, $policy->get('lockout_minutes')));
    }

    /** A new password or a reset by HR: the person can sign in at once. */
    public static function release(User $user): void
    {
        self::password($user->company_id, $user->email)->clear();
        self::twoFactor($user)->clear();
    }

    /** Seconds left while locked, 0 when not. */
    public function secondsLeft(): int
    {
        $until = Cache::get($this->key.':locked');

        return $until === null ? 0 : max(0, $until - Carbon::now()->getTimestamp());
    }

    /**
     * Counts a try before it is checked, so that many sent at the same moment
     * don't all go through. False: refused, the account is locked.
     */
    public function attempt(): bool
    {
        if ($this->secondsLeft() > 0) {
            return false;
        }

        if (RateLimiter::hit($this->key, max(self::WINDOW_MINUTES, $this->minutes) * 60) > $this->max) {
            $this->lock();

            return false;
        }

        return true;
    }

    /** The try was wrong: locks if it was the last one allowed. */
    public function failed(): void
    {
        if (RateLimiter::attempts($this->key) >= $this->max) {
            $this->lock();
        }
    }

    public function clear(): void
    {
        RateLimiter::clear($this->key);
        Cache::forget($this->key.':locked');
    }

    public function message(): string
    {
        $seconds = $this->secondsLeft();

        return $seconds > 90
            ? __('auth.throttle_minutes', ['minutes' => (int) ceil($seconds / 60)])
            : __('auth.throttle', ['seconds' => $seconds]);
    }

    private function lock(): void
    {
        Cache::put($this->key.':locked', Carbon::now()->getTimestamp() + $this->minutes * 60, $this->minutes * 60);
        RateLimiter::clear($this->key);
    }
}
