<?php

namespace App\Http\Middleware;

use App\Services\PrivacyNotices;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until a signed-in employee has accepted the data protection notice
 * (loi 09-08, art. 5) in its version in force, every page leads to it.
 * Signing out still works.
 */
class EnsurePrivacyAcknowledged
{
    /** Routes reachable before accepting (the notification bell keeps working on the notice page; the attestation check is public). */
    private const ALLOWED = ['privacy.*', 'logout', 'verification.*', 'notifications.*', 'attestations.verify'];

    public function __construct(private readonly CurrentCompany $current, private readonly PrivacyNotices $notices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // An address still to verify (a company's sign-up) comes first: the
        // "verified" middleware sends them to verify it.
        if (! $user || ! $user->hasVerifiedEmail() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        $company = $this->current->has() ? $this->current->get() : null;
        // Nothing can be accepted there: the visitor is the support, or the public demo.
        if ($company === null || $company->isDemo() || SupportSession::active()) {
            return $next($request);
        }
        // The app's own text changed since: its new version is written now.
        if ($company->privacy_text_version < PrivacyNotices::TEXT_VERSION) {
            $this->notices->current($company);
        }
        if ($user->hasAcceptedNotice($company)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Veuillez d\'abord prendre connaissance de la notice de protection des données.'], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('privacy.notice');
    }
}
