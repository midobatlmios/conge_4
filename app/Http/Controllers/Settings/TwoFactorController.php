<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\TwoFactor;
use App\Support\LoginLock;
use App\Support\SecurityPolicy;
use App\Support\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** One's own two-step sign-in. Turning it on or off and new recovery codes ask for the password. */
class TwoFactorController extends Controller
{
    /** Session key of the recovery codes, shown once right after they are made. */
    private const CODES = 'recovery_codes';

    public function show(Request $request, TwoFactor $twoFactor): Response
    {
        $user = $request->user();
        // The support (8.32) sees the Administrateur's pages, never their secrets.
        $support = SupportSession::active();

        return Inertia::render('settings/two-factor', [
            'enabled' => $user->hasTwoFactor(),
            'required' => SecurityPolicy::for()->requiresTwoFactor($user),
            'setup' => $user->two_factor_secret !== null && ! $user->hasTwoFactor() && ! $support ? $twoFactor->setup($user) : null,
            'recoveryCodes' => $support ? null : $request->session()->get(self::CODES),
            'codesLeft' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    public function start(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $this->checkPassword($request);
        // Never replace a working set-up without turning it off first.
        abort_if($request->user()->hasTwoFactor(), 409);
        $twoFactor->begin($request->user());

        return to_route('two-factor.show');
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        abort_if($request->user()->hasTwoFactor() || $request->user()->two_factor_secret === null, 409);

        $lock = LoginLock::twoFactor($request->user());
        if (! $lock->attempt()) {
            throw ValidationException::withMessages(['code' => $lock->message()]);
        }

        $codes = $twoFactor->confirm($request->user(), $request->string('code')->toString());
        if ($codes === null) {
            $lock->failed();

            throw ValidationException::withMessages(['code' => __('Ce code n’est pas valable. Vérifiez l’heure de votre téléphone et réessayez.')]);
        }
        $lock->clear();

        return to_route('two-factor.show')->with(self::CODES, $codes)->with('success', 'Double authentification activée.');
    }

    public function recoveryCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $this->checkPassword($request);
        abort_unless($request->user()->hasTwoFactor(), 409);

        return to_route('two-factor.show')->with(self::CODES, $twoFactor->newRecoveryCodes($request->user()));
    }

    public function destroy(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $this->checkPassword($request);

        if (SecurityPolicy::for()->requiresTwoFactor($request->user())) {
            throw ValidationException::withMessages(['password' => __('Votre entreprise demande la double authentification : elle ne peut pas être désactivée.')]);
        }

        $twoFactor->disable($request->user());

        return to_route('two-factor.show')->with('success', 'Double authentification désactivée.');
    }

    private function checkPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'current_password']]);
    }
}
