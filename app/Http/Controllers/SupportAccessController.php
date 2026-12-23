<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Middleware\ResolveCompanyFromHost;
use App\Models\Company;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Support access (8.32), on the company's side.
 *
 * - The Administrateur allows it for a few days, or withdraws it (allow/revoke).
 * - A platform admin starts a visit from the administration: a one-time link
 *   (link()) opens the company's space signed in as its Administrateur,
 *   read-only, for at most SupportSession::MAX_MINUTES (start).
 * - Every step is written to the company's access log.
 */
class SupportAccessController extends Controller
{
    /** How long the Administrateur may allow it for, in days. */
    public const DAYS = [1, 3, 7];

    /** The one-time link is valid this long. */
    private const LINK_SECONDS = 120;

    public function allow(Request $request): RedirectResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'in:'.implode(',', self::DAYS)]])['days'];
        $company = $this->company($request);
        $until = now()->addDays($days);

        $company->forceFill(['support_access_until' => $until])->save();
        PersonalDataAccess::record($request->user(), null, 'support_allow', 'Jusqu\'au '.$until->format('d/m/Y H:i'));

        return back()->with('success', 'Le support peut consulter votre espace, en lecture seule, jusqu\'au '.$until->format('d/m/Y à H:i').'.');
    }

    public function revoke(Request $request): RedirectResponse
    {
        $company = $this->company($request);

        if ($company->allowsSupportAccess()) {
            $company->forceFill(['support_access_until' => null])->save();
            PersonalDataAccess::record($request->user(), null, 'support_revoke');
        }

        return back()->with('success', 'L\'accès du support est retiré.');
    }

    /** For the platform: a one-time link that starts a visit of $company's space. */
    public static function link(Company $company, int $platformAdminId, string $name): string
    {
        $token = Str::random(48);
        Cache::put('support-access:'.$token, ['company_id' => $company->id, 'platform_admin_id' => $platformAdminId, 'name' => $name], self::LINK_SECONDS);

        return '/support/'.$token;
    }

    /** The company a link() visits, without using it up; null when unknown, used or expired. */
    public static function companyIdFor(string $token): ?int
    {
        return Cache::get('support-access:'.$token)['company_id'] ?? null;
    }

    public function start(Request $request, string $token): RedirectResponse
    {
        $company = $this->company($request);
        $link = Cache::pull('support-access:'.$token);

        abort_unless(is_array($link) && $link['company_id'] === $company->id, 404);
        abort_unless($company->allowsSupportAccess(), 403, 'L\'entreprise n\'autorise plus l\'accès du support.');

        $admin = User::query()->where('role', Role::Admin)->whereNull('deactivated_at')->orderBy('id')->first();
        abort_if($admin === null, 403, 'Cette entreprise n\'a pas d\'administrateur actif.');

        $expires = now()->addMinutes(SupportSession::MAX_MINUTES)->min($company->support_access_until);

        self::freshSession($request);
        $request->session()->put(SupportSession::KEY, [
            'platform_admin_id' => $link['platform_admin_id'],
            'name' => $link['name'],
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'expires_at' => $expires->toIso8601String(),
        ]);
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        PersonalDataAccess::record(null, null, 'support_start', 'Jusqu\'à '.$expires->format('H:i').', en lecture seule');

        return redirect()->route('dashboard');
    }

    /** The support leaves: back to the platform's page of this company. */
    public function exit(Request $request): RedirectResponse
    {
        abort_unless(SupportSession::active(), 404);
        $company = $this->company($request);

        self::end($request, 'Quittée par le support');

        return redirect()->away(route('platform.companies.show', $company));
    }

    /** Ends the visit: written to the log, signed out. */
    public static function end(Request $request, string $why): void
    {
        PersonalDataAccess::record(null, null, 'support_end', $why);

        self::freshSession($request);
    }

    /**
     * Whoever is signed in to a company on this browser is signed out. When
     * the administration shares this session (one address), the platform
     * admin making the visit stays signed in to it.
     */
    private static function freshSession(Request $request): void
    {
        $admin = CompanyHost::single() ? Auth::guard('platform')->user() : null;

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($admin !== null) {
            Auth::guard('platform')->login($admin);
        }
    }

    private function company(Request $request): Company
    {
        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);
        abort_unless($company instanceof Company, 404);

        return $company;
    }
}
