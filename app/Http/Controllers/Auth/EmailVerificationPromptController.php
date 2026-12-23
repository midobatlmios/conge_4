<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationPromptController extends Controller
{
    /**
     * Show the email verification prompt page.
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        $failed = $request->session()->has(EmailVerificationNotificationController::FAILED);

        return Inertia::render('auth/verify-email', [
            'status' => $failed ? EmailVerificationNotificationController::FAILED : $request->session()->get('status'),
        ]);
    }
}
