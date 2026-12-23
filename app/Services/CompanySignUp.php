<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * A company signs itself up (8.25): the company with its defaults, its first
 * Admin, the e-mail to verify that Admin's address, and a one-time link that
 * signs them in on their new subdomain (sessions belong to each host).
 *
 * Defaults: today's payroll rates and Morocco's national holidays (Company
 * model), the leave rules of config/conge.php (no overrides yet), and a
 * settings row with the company's name, the default color and no logo.
 */
class CompanySignUp
{
    /** How long the "sign me in on my new address" link works. */
    public const WELCOME_MINUTES = 10;

    /**
     * @param  array{company_name: string, slug: string, name: string, email: string, password: string, billing_cycle: string}  $data
     * @return array{company: Company, admin: User, welcomeUrl: string}
     */
    public function handle(array $data, string $locale = 'fr'): array
    {
        [$company, $admin] = DB::transaction(function () use ($data, $locale) {
            $company = Company::create([
                'name' => $data['company_name'],
                'slug' => $data['slug'],
                'status' => Company::ACTIVE,
                'billing_cycle' => $data['billing_cycle'],
                // A yearly company's paid year starts the day it signs up.
                'billing_year_starts_on' => $data['billing_cycle'] === Company::YEARLY ? today() : null,
                'terms_accepted_at' => now(),
            ]);

            $admin = app(CurrentCompany::class)->run($company, function () use ($data, $company, $locale) {
                CompanySetting::create(['name' => $company->name]);

                $admin = (new User)->forceFill([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => Role::Admin,
                    'locale' => $locale,
                    // The one account that must prove its address (User::booted).
                    'email_verified_at' => null,
                ]);
                $admin->save();

                return $admin;
            });

            return [$company, $admin];
        });

        // The company exists from here on: whatever stops the e-mail, the
        // sign-up goes on, and the next page offers to send it again.
        try {
            // Links in the e-mail point to the new subdomain.
            app(CurrentCompany::class)->run($company, fn () => $admin->sendEmailVerificationNotification());
            $emailed = true;
        } catch (Throwable $e) {
            report($e);
            $emailed = false;
        }

        return ['company' => $company, 'admin' => $admin, 'welcomeUrl' => $this->welcomeUrl($company, $admin, $emailed)];
    }

    /**
     * Who a welcome token signs in, once, and whether their verification
     * e-mail left; null when unknown, used or expired.
     *
     * @return array{user_id: int, emailed: bool}|null
     */
    public static function redeem(string $token): ?array
    {
        return Cache::pull(self::cacheKey($token));
    }

    /** The company a welcome token opens, without using it up. */
    public static function companyIdFor(string $token): ?int
    {
        $userId = Cache::get(self::cacheKey($token))['user_id'] ?? null;

        return $userId === null ? null : User::query()->withoutGlobalScope(CompanyScope::class)->whereKey($userId)->value('company_id');
    }

    private function welcomeUrl(Company $company, User $admin, bool $emailed): string
    {
        $token = Str::random(48);
        Cache::put(self::cacheKey($token), ['user_id' => $admin->id, 'emailed' => $emailed], now()->addMinutes(self::WELCOME_MINUTES));

        return app(CompanyHost::class)->url($company, "/bienvenue/{$token}");
    }

    private static function cacheKey(string $token): string
    {
        return 'signup-welcome:'.hash('sha256', $token);
    }
}
