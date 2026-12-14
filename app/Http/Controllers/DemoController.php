<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveCompanyFromHost;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * « Essayer la démo » (9.5): signs the visitor into the public demo company
 * (demo.{domain}) as one of its fictitious people, without any sign-up. The
 * space is read-only (EnforceDemoReadOnly), so there is nothing to protect.
 */
class DemoController extends Controller
{
    /** Who the visitor can be: the demo account's login (before the @) => label. */
    public const PROFILES = ['employe' => 'Employé', 'manager' => 'Manager', 'rh' => 'RH', 'admin' => 'Administrateur'];

    /** The profile the home page button opens: RH sees the day-to-day work. */
    public const DEFAULT_PROFILE = 'rh';

    public function enter(Request $request, string $profile): RedirectResponse
    {
        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);
        abort_unless($company instanceof Company && $company->isDemo(), 404);

        $user = User::query()->where('email', 'like', $profile.'@%')->whereNull('deactivated_at')->firstOrFail();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
