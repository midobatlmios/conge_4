<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\User;
use App\Support\QrCode;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Two-step sign-in of an account: an authenticator app's code after the
 * password, or one of the recovery codes (each works once). On once a first
 * code proved that the app is set up (User::hasTwoFactor()).
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    /** Starts the set-up with a new secret; the account signs in as before until confirm(). */
    public function begin(User $user): void
    {
        $user->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }

    /**
     * What the person puts in their app.
     *
     * @return array{qr: string, secret: string}
     */
    public function setup(User $user): array
    {
        $issuer = CompanySetting::current()->name ?: config('app.name');

        return [
            'qr' => QrCode::dataUri(Totp::uri($user->two_factor_secret, $issuer, $user->email)),
            'secret' => implode(' ', str_split($user->two_factor_secret, 4)),
        ];
    }

    /** @return list<string>|null The recovery codes, readable only now; null when $code is wrong. */
    public function confirm(User $user, string $code): ?array
    {
        if (! $this->verifyCode($user, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()]);

        return $this->newRecoveryCodes($user);
    }

    /** @return list<string> New codes, the old ones stop working. */
    public function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODES));
        $user->forceFill(['two_factor_recovery_codes' => array_map(self::hash(...), $codes)])->save();

        return $codes;
    }

    /** A code from the app or a recovery code, used up by this call. */
    public function verify(User $user, string $code): bool
    {
        return $this->verifyCode($user, $code) || $this->useRecoveryCode($user, $code);
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }

    private function verifyCode(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        $step = $user->two_factor_secret !== null && preg_match('/^\d{6}$/', $code) ? Totp::matchingStep($user->two_factor_secret, $code) : null;

        // One query decides: of two sign-ins with the same code, one passes.
        return $step !== null && User::query()->withoutGlobalScopes()->whereKey($user->id)
            ->where(fn ($query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->toBase()->update(['two_factor_last_step' => $step]) === 1;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $fresh = User::query()->withoutGlobalScopes()->lockForUpdate()->find($user->id);
            $codes = $fresh->two_factor_recovery_codes ?? [];
            $left = array_values(array_diff($codes, [self::hash($code)]));

            if (count($left) === count($codes)) {
                return false;
            }

            return $fresh->forceFill(['two_factor_recovery_codes' => $left])->save();
        });
    }

    private static function hash(string $code): string
    {
        return hash('sha256', preg_replace('/[^A-Z0-9]/', '', Str::upper($code)));
    }
}
