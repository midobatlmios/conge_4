<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\Invoice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An invoice still unpaid billing.read_only_after_days after its due date
 * (8.35): the company's space is read-only until a platform admin marks it
 * paid. Everyone can still sign in, look and export (GET); creating and
 * changing are refused, with a banner saying why (shared prop `unpaid`).
 */
class EnforceUnpaidReadOnly
{
    /** The overdue invoice, looked up once per request (null: none). */
    public const INVOICE = 'unpaid_invoice';

    /** Still allowed: signing in and out, own password, two-step sign-in and language, the notice to accept, ending what others can see (support access, a connected program's key), closing the account. */
    private const ALLOWED = [
        'logout', 'locale.update', 'password.email', 'password.store', 'password.update', 'two-factor.*', 'verification.send',
        'privacy.acknowledge', 'support.exit', 'admin.privacy.support.*', 'admin.api.destroy',
        // Leaving stays possible (8.36).
        'admin.subscription.closure.*',
    ];

    private const ALLOWED_PATHS = ['login', 'confirm-password', 'two-factor-challenge'];

    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);
        $invoice = $company instanceof Company ? $company->overdueInvoice() : null;
        $request->attributes->set(self::INVOICE, $invoice);

        if ($invoice === null || $request->isMethodSafe() || $request->routeIs(...self::ALLOWED) || $request->is(...self::ALLOWED_PATHS)) {
            return $next($request);
        }

        $message = self::message($invoice);

        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => $message], 403)
            : back()->with('error', $message);
    }

    public static function message(Invoice $invoice): string
    {
        return "Espace en lecture seule : la facture {$invoice->number} n'est pas réglée. Vous pouvez consulter et exporter, mais pas créer ni modifier.";
    }
}
