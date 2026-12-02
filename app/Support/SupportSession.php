<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A platform admin looking at a company's space as support (8.32): signed in
 * as the company's Administrateur, read-only, until expires_at. Kept in the
 * session of the company's subdomain (EnforceSupportSession checks it on
 * every request).
 */
class SupportSession
{
    public const KEY = 'platform_support';

    /** A visit lasts at most this long (and never beyond the company's permission). */
    public const MAX_MINUTES = 60;

    /** @return array{platform_admin_id: int, name: string, company_id: int, user_id: int, expires_at: string}|null */
    public static function current(): ?array
    {
        $request = request();

        return $request->hasSession() ? $request->session()->get(self::KEY) : null;
    }

    public static function active(): bool
    {
        return self::current() !== null;
    }

    public static function name(): ?string
    {
        return self::current()['name'] ?? null;
    }

    public static function expiresAt(): ?Carbon
    {
        return ($at = self::current()['expires_at'] ?? null) ? Carbon::parse($at) : null;
    }
}
