<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Invoice;
use App\Services\Subscription;
use App\Support\CompanyHost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's "Abonnement" page (8.27, Administrateur only): its plan and
 * billing cycle, its active employees, the next invoices (estimated), the
 * invoices issued (8.34, PDF) and a change of cycle, which waits for the next renewal.
 */
class SubscriptionController extends Controller
{
    public function show(Subscription $subscription): Response
    {
        $company = $subscription->company();
        $subscription->applyDueChange($company);
        $year = $subscription->currentYear($company);

        return Inertia::render('Admin/Subscription', [
            'company' => [
                'name' => $company->name,
                'address' => app(CompanyHost::class)->url($company),
                'signed_up_on' => $company->created_at?->toDateString(),
                'cycle' => $company->billing_cycle,
                'year' => $year ? ['from' => $year[0]->toDateString(), 'to' => $year[1]->toDateString()] : null,
                'pending' => $company->next_billing_cycle
                    ? ['cycle' => $company->next_billing_cycle, 'on' => $company->next_billing_cycle_on?->toDateString()]
                    : null,
                'renewal' => $subscription->renewal($company)->toDateString(),
            ],
            // Closing the account (8.36): asked, or not.
            'closure' => $company->isClosing() ? [
                'requested_at' => $company->closure_requested_at?->toIso8601String(),
                'requested_by' => $company->closure_requested_by,
                'deletion_on' => $company->deletion_on->toDateString(),
            ] : null,
            'closureDays' => (int) config('billing.closure_days'),
            'prices' => Subscription::prices(),
            'employees' => $subscription->activeEmployees(),
            'invoices' => $subscription->nextInvoices($company),
            // The invoices already issued (8.34), newest first, each downloadable as a PDF.
            'issued' => Invoice::query()->latest('issued_on')->latest('id')->limit(36)->get()->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'kind' => $invoice->kind,
                'from' => $invoice->period_start->toDateString(),
                'to' => $invoice->period_end->toDateString(),
                'employees' => $invoice->employees,
                'amount' => $invoice->amount,
                'issued_on' => $invoice->issued_on->toDateString(),
                'due_on' => $invoice->due_on->toDateString(),
                // Paid, to pay, or late (8.35).
                'status' => $invoice->status(),
                'paid_on' => $invoice->paid_on?->toDateString(),
            ]),
        ]);
    }

    /** One of the company's invoices as a PDF (another company's: 404, by the company filter). */
    public function invoice(Invoice $invoice): HttpResponse
    {
        return $invoice->pdf()->download($invoice->fileName());
    }

    public function updateCycle(Request $request, Subscription $subscription): RedirectResponse
    {
        $cycle = $request->validate(['cycle' => ['required', Rule::in([Company::MONTHLY, Company::YEARLY])]])['cycle'];
        $company = $subscription->company();
        $subscription->changeCycle($company, $cycle);

        return back()->with('success', $company->next_billing_cycle === null
            ? 'Votre formule reste inchangée.'
            : 'Changement de formule enregistré : il prendra effet au prochain renouvellement.');
    }
}
