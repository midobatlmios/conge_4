<?php

namespace App\Http\Controllers;

use App\Enums\LoanKind;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\PayslipCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Loans and salary advances (roadmap 7.9). Admin and RH record them, never
 * their own; Paie reads them, and may change one month's deduction on the
 * payslip. The payroll deducts them until paid off (App\Services\LoanSchedule).
 */
class LoanController extends Controller
{
    public function __construct(private readonly PayslipCalculator $calculator) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Loans', [
            'loans' => Loan::with(['user:id,name,deactivated_at', 'payments.payslip.run'])->orderByDesc('granted_on')->orderByDesc('id')->get()
                ->map(fn (Loan $loan) => $loan->present() + ['name' => $loan->user->name, 'left' => ! $loan->user->isActive(), 'own' => $loan->user_id === $request->user()->id]),
            'people' => User::active()->whereKeyNot($request->user()->id)->orderBy('name')->get(['id', 'name']),
            'kinds' => LoanKind::options(),
            'employee' => $request->integer('employe') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = User::findOrFail($request->validate([
            'user_id' => ['required', 'integer', User::existsInCompany()->whereNull('deactivated_at')],
        ], [], ['user_id' => 'employé'])['user_id']);
        abort_if($user->is($request->user()), 403);

        $loan = Loan::create($this->validateLoan($request, $user) + ['user_id' => $user->id, 'created_by' => $request->user()->id]);
        PersonalDataAccess::record($request->user(), $user, 'loan', "Ajout : {$loan->kind->label()}");

        return back()->with('success', $loan->kind === LoanKind::Loan ? 'Prêt enregistré : il sera retenu chaque mois sur le bulletin.' : 'Avance enregistrée : elle sera retenue sur le bulletin.');
    }

    /** Once something is paid back, only the pace and the reason still change. */
    public function update(Request $request, Loan $loan): RedirectResponse
    {
        $this->authorizeChange($request, $loan);
        $validated = $this->validateLoan($request, $loan->user, $loan);
        $loan->update($validated);
        PersonalDataAccess::record($request->user(), $loan->user, 'loan', "Modification : {$loan->kind->label()}");

        return back()->with('success', 'Modifications enregistrées.');
    }

    /** An input mistake, while nothing has been paid back. */
    public function destroy(Request $request, Loan $loan): RedirectResponse
    {
        $this->authorizeChange($request, $loan);
        if ($loan->payments()->exists()) {
            throw ValidationException::withMessages(['loan' => __('Des remboursements sont déjà enregistrés : il ne peut plus être supprimé.')]);
        }
        $loan->delete();
        PersonalDataAccess::record($request->user(), $loan->user, 'loan', "Suppression : {$loan->kind->label()}");

        return back()->with('success', 'Supprimé.');
    }

    /** Paid back directly: cash, transfer, on departure… */
    public function storePayment(Request $request, Loan $loan): RedirectResponse
    {
        $this->authorizeChange($request, $loan);

        DB::transaction(function () use ($request, $loan) {
            // Locked, so two repayments cannot go below zero together.
            Loan::whereKey($loan->id)->lockForUpdate()->first();
            $balance = $loan->load('payments')->balance();
            $validated = $request->validate([
                'amount' => ['required', 'numeric', 'min:0.01', "max:{$balance}"],
                'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$loan->granted_on->toDateString()],
                'note' => ['nullable', 'string', 'max:200'],
            ], ['amount.max' => __('Il reste :amount DH à rembourser.', ['amount' => self::money($balance)])], ['amount' => 'montant', 'paid_on' => 'date', 'note' => 'remarque']);
            $loan->payments()->create($validated + ['recorded_by' => $request->user()->id]);
        });
        PersonalDataAccess::record($request->user(), $loan->user, 'loan', 'Remboursement enregistré');

        return back()->with('success', 'Remboursement enregistré.');
    }

    /** One typed by mistake. Those of a validated payslip are final. */
    public function destroyPayment(Request $request, LoanPayment $payment): RedirectResponse
    {
        $this->authorizeChange($request, $payment->loan);
        abort_if($payment->payslip_id !== null, 403);
        $payment->delete();
        PersonalDataAccess::record($request->user(), $payment->loan->user, 'loan', 'Remboursement supprimé');

        return back()->with('success', 'Remboursement supprimé.');
    }

    private function authorizeChange(Request $request, Loan $loan): void
    {
        abort_if($loan->user_id === $request->user()->id, 403);
    }

    /** @return array<string, mixed> */
    private function validateLoan(Request $request, User $user, ?Loan $loan = null): array
    {
        $started = $loan?->payments()->exists() ?? false;
        $kind = $started ? $loan->kind : LoanKind::tryFrom((string) $request->input('kind'));
        $isLoan = $kind === LoanKind::Loan;

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:100'],
            ...($started ? [] : [
                'kind' => ['required', Rule::enum(LoanKind::class)],
                'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
                'granted_on' => ['required', 'date_format:Y-m-d'],
                'first_month' => ['required', 'date_format:Y-m'],
            ]),
            ...($isLoan ? ['instalment' => ['required', 'numeric', 'min:1', 'max:'.($started ? (float) $loan->amount : max(1, (float) $request->input('amount')))]] : []),
        ], ['instalment.max' => __('La retenue mensuelle ne peut pas dépasser le montant du prêt.')], [
            'kind' => 'type', 'reason' => 'motif', 'amount' => 'montant', 'granted_on' => 'date de versement', 'first_month' => 'premier mois de retenue', 'instalment' => 'retenue mensuelle',
        ]);

        if (! $started) {
            if ($validated['first_month'] < substr($validated['granted_on'], 0, 7)) {
                throw ValidationException::withMessages(['first_month' => __('La première retenue ne peut pas précéder le versement.')]);
            }
            $validated['first_month'] = Carbon::createFromFormat('!Y-m', $validated['first_month'])->toDateString();
        }

        if ($isLoan) {
            $this->refuseAboveTenth($user, (float) $validated['instalment'], $loan);
        } elseif (! $started) {
            // An advance is salary already earned: deducted in one go.
            $validated['instalment'] = $validated['amount'];
        }

        return $validated;
    }

    /** Code du travail, art. 386: a tenth of the salary at most, all the employee's loans together. */
    private function refuseAboveTenth(User $user, float $instalment, ?Loan $loan): void
    {
        $net = $this->calculator->ordinaryNet($user->loadMissing(['contracts', 'careerChanges', 'profile']));
        if ($net === null) {
            return;
        }
        $others = $user->loans()->with('payments')->where('kind', LoanKind::Loan)->when($loan, fn ($query) => $query->whereKeyNot($loan->id))->get()
            ->filter(fn (Loan $other) => $other->balance() > 0)->sum(fn (Loan $other) => (float) $other->instalment);
        $max = max(0, floor(round(($net * Loan::MAX_SHARE - $others) * 100, 4)) / 100);

        if ($instalment > $max) {
            throw ValidationException::withMessages(['instalment' => __('Un dixième du salaire net au plus, tous prêts réunis (Code du travail, art. 386) : :amount DH par mois pour cet employé.', ['amount' => self::money($max)])]);
        }
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 2, ',', ' ');
    }
}
