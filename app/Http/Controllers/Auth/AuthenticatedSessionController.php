<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        // Bare domain: no company to sign in to, ask for the space's address.
        // On one address, everyone signs in here: the account says which company.
        if (! app(CurrentCompany::class)->isSet() && ! CompanyHost::single()) {
            return Inertia::render('auth/find-workspace', ['domain' => CompanyHost::domain()]);
        }

        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        if ($user = $request->authenticate()) {
            TwoFactorChallengeController::start($request, $user, $request->boolean('remember'));

            return to_route('two-factor.challenge');
        }

        $request->session()->regenerate();
        CompanyHost::forgetOthersIntended($request, admin: false);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
