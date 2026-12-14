<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SupportAccessController;
use App\Models\Company;
use App\Models\Invoice;
use App\Services\CompanyUsage;
use App\Services\PlatformStats;
use App\Support\CompanyHost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The platform's companies list (8.29): counts and dates only, never a
 * company's personal data (no names, e-mails or employee records).
 */
class PlatformCompanyController extends Controller
{
    public const STATUSES = [Company::ACTIVE => 'Active', Company::SUSPENDED => 'Suspendue', Company::CLOSED => 'Fermée', Company::DEMO => 'Démo publique'];

    public const CYCLES = [Company::MONTHLY => 'Mensuel', Company::YEARLY => 'Annuel'];

    public const SORTS = ['name' => 'Nom', 'newest' => 'Inscription récente', 'employees' => 'Employés actifs', 'activity' => 'Dernière activité'];

    public function index(Request $request, CompanyHost $host): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')) ?: null,
            'status' => array_key_exists((string) $request->query('status'), self::STATUSES) ? $request->query('status') : null,
            'cycle' => array_key_exists((string) $request->query('cycle'), self::CYCLES) ? $request->query('cycle') : null,
            'activity' => $request->query('activity') === 'inactive' ? 'inactive' : null,
            'sort' => array_key_exists((string) $request->query('sort'), self::SORTS) ? $request->query('sort') : 'name',
        ];

        $companies = Company::query()
            ->withCount(['users as active_employees_count' => fn ($query) => $query->whereNull('deactivated_at')])
            ->when($filters['search'], function ($query, string $search) {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('slug', 'like', $like));
            })
            ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status))
            // Closed accounts (8.36) and the public demo (9.5) only when asked for.
            ->when(! $filters['status'], fn ($query) => $query->whereNotIn('status', [Company::CLOSED, Company::DEMO]))
            ->when($filters['cycle'], fn ($query, string $cycle) => $query->where('billing_cycle', $cycle))
            // Nobody used the space lately: the dashboard's "à risque" (8.31).
            ->when($filters['activity'], fn ($query) => PlatformStats::whereInactive($query))
            ->when($filters['sort'] === 'name', fn ($query) => $query->orderBy('name'))
            ->when($filters['sort'] === 'newest', fn ($query) => $query->latest('created_at'))
            ->when($filters['sort'] === 'employees', fn ($query) => $query->orderByDesc('active_employees_count')->orderBy('name'))
            // Never-active companies last.
            ->when($filters['sort'] === 'activity', fn ($query) => $query->orderByRaw('last_active_at is null')->orderByDesc('last_active_at'))
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'url' => $host->url($company),
                'status' => $company->status,
                'billing_cycle' => $company->billing_cycle,
                'active_employees' => $company->active_employees_count,
                'signed_up_at' => $company->created_at?->toIso8601String(),
                'last_active_at' => $company->last_active_at?->toIso8601String(),
            ]);

        return Inertia::render('Platform/Companies', [
            'companies' => $companies,
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'cycles' => self::CYCLES,
            'sorts' => self::SORTS,
            'inactiveAfterDays' => PlatformStats::INACTIVE_AFTER_DAYS,
        ]);
    }

    /** One company (8.30): its usage per module, sign-in figures and status. Still counts only. */
    public function show(Company $company, CompanyHost $host, CompanyUsage $usage): Response
    {
        return Inertia::render('Platform/Company', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'url' => $host->url($company),
                'status' => $company->status,
                'billing_cycle' => $company->billing_cycle,
                'next_billing_cycle' => $company->next_billing_cycle,
                'next_billing_cycle_on' => $company->next_billing_cycle_on?->toDateString(),
                'signed_up_at' => $company->created_at?->toIso8601String(),
                'last_active_at' => $company->last_active_at?->toIso8601String(),
                'suspended_at' => $company->suspended_at?->toIso8601String(),
                'support_access_until' => $company->allowsSupportAccess() ? $company->support_access_until->toIso8601String() : null,
                // Closing (8.36): data deleted on deletion_on; closed_at once done.
                'deletion_on' => $company->deletion_on?->toDateString(),
                'closed_at' => $company->closed_at?->toIso8601String(),
            ],
            'users' => $usage->users($company),
            'usage' => $usage->perMonth($company),
            // The latest invoices (8.33) and their payment (8.35).
            'invoices' => $company->invoices()->latest('issued_on')->latest('id')->limit(24)->get()->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'kind' => Invoice::KINDS[$invoice->kind],
                'from' => $invoice->period_start->toDateString(),
                'to' => $invoice->period_end->toDateString(),
                'employees' => $invoice->employees,
                'unit_price' => $invoice->unit_price,
                'months' => $invoice->months,
                'amount' => $invoice->amount,
                'issued_on' => $invoice->issued_on->toDateString(),
                'due_on' => $invoice->due_on->toDateString(),
                'status' => $invoice->status(),
                'paid_on' => $invoice->paid_on?->toDateString(),
                'payment_method' => $invoice->payment_method ? Invoice::METHODS[$invoice->payment_method] ?? $invoice->payment_method : null,
                'payment_reference' => $invoice->payment_reference,
                'paid_recorded_by' => $invoice->paid_recorded_by,
            ]),
            // Its space is read-only until this invoice is paid (8.35).
            'overdue' => $company->overdueInvoice()?->number,
            'paymentMethods' => Invoice::METHODS,
            'activeUserDays' => CompanyUsage::ACTIVE_USER_DAYS,
            'statuses' => self::STATUSES,
            'cycles' => self::CYCLES,
        ]);
    }

    public function suspend(Company $company): RedirectResponse
    {
        abort_if($company->isSuspended(), 409);
        $company->suspend();

        return back()->with('success', "{$company->name} est suspendue : son espace affiche « compte suspendu ».");
    }

    /**
     * "Voir en tant que" (8.32): only while the company's Administrateur allows
     * it; opens its space read-only through a one-time link.
     */
    public function support(Request $request, Company $company, CompanyHost $host): SymfonyResponse
    {
        if (! $company->allowsSupportAccess()) {
            return back()->with('error', "{$company->name} n'autorise pas l'accès du support.");
        }

        $admin = $request->user('platform');

        return Inertia::location($host->url($company, SupportAccessController::link($company, $admin->id, $admin->name)));
    }

    /** One of its invoices as a PDF (8.34): the platform issued it. */
    public function invoice(Company $company, int $invoice): HttpResponse
    {
        $invoice = $company->invoices()->findOrFail($invoice);

        return $invoice->pdf()->download($invoice->fileName());
    }

    /** A payment received outside the app (8.35): marks the invoice paid; a read-only space opens again. */
    public function markPaid(Request $request, Company $company, int $invoice): RedirectResponse
    {
        $invoice = $company->invoices()->findOrFail($invoice);
        abort_if($invoice->paid_on !== null, 409);

        $data = $request->validate([
            'paid_on' => ['required', 'date', 'after_or_equal:'.$invoice->issued_on->toDateString(), 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(Invoice::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
        ], [], ['paid_on' => 'date de paiement', 'method' => 'moyen de paiement', 'reference' => 'référence']);

        $invoice->markPaid($data['paid_on'], $data['method'], $data['reference'] ?? null, $request->user('platform')->name);

        return back()->with('success', "Facture {$invoice->number} marquée payée.");
    }

    /** A payment recorded by mistake. */
    public function markUnpaid(Company $company, int $invoice): RedirectResponse
    {
        $invoice = $company->invoices()->findOrFail($invoice);
        abort_if($invoice->paid_on === null, 409);
        $invoice->markUnpaid();

        return back()->with('success', "Paiement de la facture {$invoice->number} annulé.");
    }

    public function reactivate(Company $company): RedirectResponse
    {
        abort_unless($company->isSuspended(), 409);
        $company->reactivate();

        return back()->with('success', "{$company->name} est réactivée.");
    }
}
