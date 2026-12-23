<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class EmailVerificationNotificationController extends Controller
{
    /**
     * The e-mail could not be sent: the page's status (auth/verify-email.tsx),
     * and the session key that keeps it there until one is. Not a flash
     * message: after a sign-up the browser loads that page twice.
     */
    public const FAILED = 'verification-link-failed';

    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            report($e);

            $request->session()->put(self::FAILED, true);

            return back();
        }

        $request->session()->forget(self::FAILED);

        return back()->with('status', 'verification-link-sent');
    }
}
