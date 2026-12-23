<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\CurrentCompany;
use App\Support\LoginLock;
use App\Support\SecurityPolicy;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Show the password reset page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            // Invitation e-mail of an imported employee: their first password.
            'invitation' => $request->boolean('invitation'),
            // On one address the company isn't known yet: no hint, the rules still apply.
            'passwordRules' => app(CurrentCompany::class)->has() ? SecurityPolicy::for()->passwordHint() : null,
        ]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        // Invitation links come from their own broker (7-day tokens, own table).
        $status = Password::broker($request->boolean('invitation') ? 'invitations' : null)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                // Only here, once the link is known to be right: before, the answer would let anyone test passwords.
                if (SecurityPolicy::for($user->company_id)->get('password_expiry_days') !== null && Hash::check($request->password, $user->password)) {
                    throw ValidationException::withMessages(['password' => __('Choisissez un mot de passe différent de l’actuel.')]);
                }

                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                // The link proves who they are; codes of the second step stay locked if they were.
                LoginLock::password($user->company_id, $user->email)->clear();

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        if ($status == Password::PasswordReset) {
            return to_route('login')->with('status', __($status));
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}
