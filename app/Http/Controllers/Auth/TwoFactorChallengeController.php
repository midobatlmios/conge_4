<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use App\Support\LoginLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second step of signing in: the password was right (LoginRequest), the
 * person is still a guest until a code is accepted here.
 */
class TwoFactorChallengeController extends Controller
{
    private const KEY = 'two_factor_pending';

    private const MINUTES = 10;

    public static function start(Request $request, User $user, bool $remember): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, ['user_id' => $user->id, 'remember' => $remember, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        return $this->pending($request) === null ? to_route('login') : Inertia::render('auth/two-factor-challenge');
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:50']]);

        $user = $this->pending($request);
        if ($user === null) {
            return to_route('login')->with('status', __('Votre connexion a expiré, recommencez.'));
        }

        $lock = LoginLock::twoFactor($user);
        if (! $lock->attempt()) {
            throw ValidationException::withMessages(['code' => $lock->message()]);
        }

        if (! $twoFactor->verify($user, $request->string('code')->toString())) {
            $lock->failed();

            throw ValidationException::withMessages(['code' => __('Ce code n’est pas valable.')]);
        }

        $lock->clear();
        $remember = $request->session()->pull(self::KEY)['remember'];
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        CompanyHost::forgetOthersIntended($request, admin: false);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** Whose password was just accepted here; null when nobody's, too long ago, or no longer allowed in. */
    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get(self::KEY);
        if (! is_array($pending) || $pending['until'] < now()->getTimestamp()) {
            return null;
        }

        // On one address no company is known yet: the account says which.
        $company = app(CurrentCompany::class);
        $user = User::query()->withoutGlobalScopes()
            ->when($company->isSet(), fn ($query) => $query->where('company_id', $company->id()))
            ->find($pending['user_id']);

        return $user?->isActive() && $user->hasTwoFactor() ? $user : null;
    }
}
