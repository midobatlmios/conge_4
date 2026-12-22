<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\ExpenseReport;
use App\Models\PersonalDataAccess;
use App\Notifications\AppNotice;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expense reports (roadmap 7.3). The employee adds expenses with a receipt and
 * sends the report; the manager (or today's delegate), then HR, approve or
 * refuse it (who may: ExpenseReport). Approved, it is paid back on the next
 * payslip (PayrollRunController::generate), or outside payroll.
 */
class ExpenseReportController extends Controller
{
    private const WITH = ['user:id,name,manager_id', 'items', 'payslip.run'];

    /** « Notes de frais »: one's own, and those waiting for one's decision. */
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Expenses/Index', [
            'reports' => ExpenseReport::with(self::WITH)->where('user_id', $user->id)->latest('id')->get()->map->summary(),
            'toDecide' => ExpenseReport::with([...self::WITH, 'user.manager'])
                ->whereIn('status', ['submitted', 'manager_approved'])
                ->oldest('submitted_at')
                ->get()
                ->filter(fn (ExpenseReport $report) => $report->canBeDecidedBy($user))
                ->values()
                ->map->summary(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateTitle($request);
        $report = ExpenseReport::create(['user_id' => $request->user()->id, 'title' => $validated['title'], 'status' => 'draft']);

        return redirect("/notes-de-frais/{$report->id}");
    }

    public function show(Request $request, ExpenseReport $report): Response
    {
        $viewer = $request->user();
        abort_unless($report->canBeViewedBy($viewer), 403);
        $report->load([...self::WITH, 'managerDecider:id,name', 'decider:id,name']);

        return Inertia::render('Expenses/Show', [
            'report' => $report->summary() + [
                'refusal_reason' => $report->refusal_reason,
                'manager_decided_by' => $report->managerDecider?->name,
                'manager_decided_on' => $report->manager_decided_at?->toDateString(),
                'decided_by' => $report->decider?->name,
                'decided_on' => $report->decided_at?->toDateString(),
                'items' => $report->items->map->present()->all(),
            ],
            'can' => [
                'edit' => $report->canBeEditedBy($viewer),
                'decide' => $report->canBeDecidedBy($viewer),
                'refuse' => $report->canBeRefusedBy($viewer),
                // The HR step also settles the amounts.
                'adjust' => $report->canBeDecidedBy($viewer) && $viewer->isHr() && $report->status === 'manager_approved',
            ],
            'categories' => $report->canBeEditedBy($viewer) ? ExpenseCategory::forCompany() : [],
            'maxKb' => config('conge.document_max_kb'),
        ]);
    }

    public function update(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_unless($report->canBeEditedBy($request->user()), 403);
        $report->update($this->validateTitle($request));

        return back()->with('success', 'Note de frais enregistrée.');
    }

    public function destroy(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_unless($report->canBeEditedBy($request->user()), 403);
        $report->delete();

        return redirect('/notes-de-frais')->with('success', 'Note de frais supprimée.');
    }

    public function storeItem(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_unless($report->canBeEditedBy($request->user()), 403);

        $validated = $request->validate([
            'expense_category_id' => ['required', 'integer', ExpenseCategory::existsInCompany()],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'receipt' => ['required', 'file', 'mimes:'.implode(',', config('conge.document_mimes')), 'max:'.config('conge.document_max_kb')],
        ], [
            'spent_on.before_or_equal' => 'La date de la dépense ne peut pas être dans le futur.',
            'receipt.required' => 'Ajoutez la photo ou le PDF du justificatif.',
            'receipt.mimes' => 'Le justificatif doit être un PDF ou une image (JPG, PNG).',
            'receipt.max' => 'Le justificatif ne doit pas dépasser '.(config('conge.document_max_kb') / 1024).' Mo.',
        ], [
            'expense_category_id' => 'catégorie', 'spent_on' => 'date', 'description' => 'description', 'amount' => 'montant', 'receipt' => 'justificatif',
        ]);

        $category = ExpenseCategory::findOrFail($validated['expense_category_id']);
        $amount = round((float) $validated['amount'], 2);
        $file = $request->file('receipt');

        $report->items()->create([
            'expense_category_id' => $category->id,
            'category' => $category->name,
            'ceiling' => $category->ceiling,
            'spent_on' => $validated['spent_on'],
            'description' => $validated['description'] ?? null,
            'amount' => $amount,
            'approved_amount' => $category->ceiling === null ? $amount : min($amount, $category->ceiling),
            'receipt_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            // Random file name: the original one never reaches the disk.
            'receipt_path' => $file->storeAs(
                app(CurrentCompany::class)->storagePath("expenses/{$report->user_id}"),
                Str::uuid().'.'.strtolower($file->getClientOriginalExtension()),
                ExpenseItem::DISK,
            ),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        return back()->with('success', 'Dépense ajoutée.');
    }

    public function destroyItem(Request $request, ExpenseItem $item): RedirectResponse
    {
        abort_unless($item->report->canBeEditedBy($request->user()), 403);
        $item->delete();

        return back()->with('success', 'Dépense retirée.');
    }

    /** Opens the receipt in the browser under its original name. */
    public function receipt(Request $request, ExpenseItem $item): StreamedResponse
    {
        abort_unless($item->report->canBeViewedBy($request->user()), 403);
        PersonalDataAccess::record($request->user(), $item->report->user, 'expense_receipt', $item->report->title);

        return Storage::disk(ExpenseItem::DISK)->response(
            $item->receipt_path,
            $item->receipt_name,
            ['Content-Type' => $item->mime_type, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    /** The employee sends it: to their manager, or straight to HR without an active one. */
    public function submit(Request $request, ExpenseReport $report): RedirectResponse
    {
        $user = $request->user();
        abort_unless($report->canBeEditedBy($user), 403);
        if (! $report->items()->exists()) {
            return back()->with('error', 'Ajoutez au moins une dépense avant d’envoyer la note.');
        }

        $manager = $user->approvingManager();
        $report->update([
            'status' => $manager ? 'submitted' : 'manager_approved',
            'submitted_at' => now(),
            'manager_decided_by' => null, 'manager_decided_at' => null,
            'decided_by' => null, 'decided_at' => null, 'refusal_reason' => null,
        ]);

        $notice = new AppNotice(':name a envoyé une note de frais à valider : :title.', ['name' => $user->name, 'title' => $report->title], "/notes-de-frais/{$report->id}");
        $manager ? $manager->approvalRecipient($user)->notify($notice) : Notification::send(AppNotice::hr($user), $notice);

        return back()->with('success', 'Note de frais envoyée.');
    }

    /** The manager's approval sends it to HR; HR's settles the amounts and makes it payable. */
    public function approve(Request $request, ExpenseReport $report): RedirectResponse
    {
        $user = $request->user();
        abort_unless($report->canBeDecidedBy($user), 403);

        if ($report->status === 'submitted' && $report->user->approvingManager()) {
            $report->update(['status' => 'manager_approved', 'manager_decided_by' => $user->id, 'manager_decided_at' => now()]);
            Notification::send(AppNotice::hr($user, $report->user), new AppNotice(
                'Une note de frais de :name attend votre décision : :title.',
                ['name' => $report->user->name, 'title' => $report->title],
                "/notes-de-frais/{$report->id}",
            ));

            return back()->with('success', 'Note de frais acceptée et transmise à RH.');
        }

        $validated = $request->validate([
            'amounts' => ['array'],
            'amounts.*' => ['required', 'numeric', 'min:0'],
        ], [], ['amounts.*' => 'montant accepté']);
        $items = $report->items()->get();
        foreach ($items as $item) {
            if (round((float) ($validated['amounts'][$item->id] ?? 0), 2) > $item->amount) {
                return back()->withErrors(["amounts.{$item->id}" => 'Le montant accepté ne peut pas dépasser le montant de la dépense.']);
            }
        }

        DB::transaction(function () use ($user, $report, $items, $validated) {
            foreach ($items as $item) {
                if (isset($validated['amounts'][$item->id])) {
                    $item->update(['approved_amount' => round((float) $validated['amounts'][$item->id], 2)]);
                }
            }
            $report->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()]);
        });
        $report->user->notify(new AppNotice(
            'Votre note de frais « :title » est acceptée : :amount DH seront remboursés avec votre prochaine paie.',
            ['title' => $report->title, 'amount' => number_format($report->load('items')->approvedTotal(), 2, ',', ' ')],
            "/notes-de-frais/{$report->id}",
        ));

        return back()->with('success', 'Note de frais acceptée : elle sera ajoutée au prochain bulletin.');
    }

    public function refuse(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_unless($report->canBeRefusedBy($request->user()), 403);
        $validated = $request->validate(['refusal_reason' => ['required', 'string', 'max:500']], [], ['refusal_reason' => 'motif']);

        $report->update(['status' => 'refused', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'refusal_reason' => $validated['refusal_reason']]);
        $report->user->notify(new AppNotice('Votre note de frais « :title » est refusée.', ['title' => $report->title], "/notes-de-frais/{$report->id}"));

        return back()->with('success', 'Note de frais refusée.');
    }

    /** HR and Paie: what waits for HR, what is to be paid back, the latest ones, and the categories. */
    public function manage(Request $request): Response
    {
        $reports = fn () => ExpenseReport::with(self::WITH)->whereNotNull('submitted_at');

        return Inertia::render('Admin/Expenses', [
            'waiting' => $reports()->whereIn('status', ['submitted', 'manager_approved'])->oldest('submitted_at')->get()->map->summary(),
            'toPay' => $reports()->awaitingPayment()->oldest('decided_at')->get()->map->summary(),
            'recent' => $reports()->where(fn ($q) => $q->where('status', 'refused')->orWhereNotNull('payslip_id')->orWhereNotNull('paid_outside_on'))
                ->latest('decided_at')->limit(30)->get()->map->summary(),
            'categories' => ExpenseCategory::forCompany(),
        ]);
    }

    /** Paid back by cash or transfer (someone without a payslip, an urgent case): it leaves payroll. */
    public function payOutside(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_if($report->user_id === $request->user()->id, 403);
        abort_unless($report->status === 'approved' && $report->payslip_id === null && $report->paid_outside_on === null, 403);
        $validated = $request->validate(['paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [], ['paid_on' => 'date du remboursement']);
        $report->update(['paid_outside_on' => $validated['paid_on']]);

        return back()->with('success', 'Note de frais marquée comme remboursée.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        ExpenseCategory::forCompany(); // the defaults first, for a new company
        ExpenseCategory::create($this->validateCategory($request));

        return back()->with('success', 'Catégorie ajoutée.');
    }

    public function updateCategory(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $category->update($this->validateCategory($request, $category));

        return back()->with('success', 'Catégorie enregistrée. Les dépenses déjà saisies gardent leur plafond.');
    }

    public function destroyCategory(ExpenseCategory $category): RedirectResponse
    {
        $category->delete();

        return back()->with('success', 'Catégorie supprimée.');
    }

    /** @return array{title: string} */
    private function validateTitle(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:100']], [], ['title' => 'intitulé']);
    }

    /** @return array<string, mixed> */
    private function validateCategory(Request $request, ?ExpenseCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', ExpenseCategory::uniqueInCompany('name')->ignore($category?->id)],
            'ceiling' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
        ], [], ['name' => 'nom', 'ceiling' => 'plafond']);
    }
}
