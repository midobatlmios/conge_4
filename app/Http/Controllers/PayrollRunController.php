<?php

namespace App\Http\Controllers;

use App\Models\BenefitMembership;
use App\Models\ExpenseReport;
use App\Models\Loan;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Notifications\AppNotice;
use App\Services\LoanSchedule;
use App\Services\PayrollJournal;
use App\Services\PayslipCalculator;
use App\Support\PayrollRates;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Monthly payroll. Paie (or RH / Admin) prepares the month: one payslip per
 * employee with a salary, overtime pre-filled from attendance and adjustable;
 * registered loans and advances deducted (7.9); then sends it for validation. RH or Admin — not the person who prepared it —
 * validates and locks it: payslips become final and employees see them.
 */
class PayrollRunController extends Controller
{
    public function __construct(private readonly PayslipCalculator $calculator, private readonly LoanSchedule $loans) {}

    public function index(Request $request): Response
    {
        $month = $this->month($request);
        $run = PayrollRun::with(['preparer:id,name', 'locker:id,name'])->whereDate('month', $month)->first();
        $payslips = $run ? $run->payslips()->with('user:id,name')->get()->sortBy('user.name')->values() : collect();

        return Inertia::render('Admin/Payslips', [
            'month' => $month->format('Y-m'),
            'run' => $run ? [
                'id' => $run->id,
                'status' => $run->status,
                'status_label' => PayrollRun::STATUS_LABELS[$run->status],
                'prepared_by' => $run->preparer?->name,
                'prepared_by_id' => $run->prepared_by,
                'prepared_at' => $run->prepared_at?->toIso8601String(),
                'locked_by' => $run->locker?->name,
                'locked_at' => $run->locked_at?->toIso8601String(),
            ] : null,
            'payslips' => $payslips->map(fn (Payslip $p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'name' => $p->user?->name ?? $p->figures['employee']['name'],
                'inputs' => [
                    'overtime_hours' => $p->inputs['overtime_hours'],
                    'overtime_from_attendance' => $p->inputs['overtime_from_attendance'],
                    'holiday_hours' => $p->inputs['holiday_hours'] ?? 0,
                    'holiday_from_attendance' => $p->inputs['holiday_from_attendance'] ?? 0,
                    'unpaid_days' => $p->inputs['unpaid_days'] ?? 0,
                    'unpaid_from_leave' => $p->inputs['unpaid_from_leave'] ?? 0,
                    'unpaid_from_hr' => $p->inputs['unpaid_from_hr'] ?? 0,
                    'absent_days' => $p->inputs['absent_days'] ?? 0,
                    'absent_from_attendance' => $p->inputs['absent_from_attendance'] ?? 0,
                    'bonuses' => $p->inputs['bonuses'] ?? [],
                    'advances' => $p->inputs['advances'] ?? [],
                    'loans' => $p->inputs['loans'] ?? [],
                ],
                // Loans, advances and plans the salary did not allow to deduct in full (7.8, 7.9).
                'reduced' => collect($p->figures['loan_lines'] ?? [])->contains(fn (array $line) => $line['amount'] < $line['wanted'])
                    || collect($p->figures['benefit_lines'] ?? [])->contains(fn (array $line) => $line['amount'] < $line['due']),
                'adjusted' => array_keys(array_filter($p->inputs['adjusted'] ?? ['overtime' => $p->inputs['overtime_adjusted'] ?? false])),
                ...collect(['absence_deduction' => 0, 'holiday_work' => 0, 'taxable_bonuses' => 0, 'exempt_allowances' => 0, 'reimbursements' => 0, 'advances' => 0, 'benefits' => 0, ...$p->figures])
                    ->only(['base', 'absence_deduction', 'seniority', 'overtime', 'holiday_work', 'taxable_bonuses', 'exempt_allowances', 'reimbursements', 'advances', 'gross', 'cnss', 'amo', 'benefits', 'ir', 'net', 'employer_total', 'cost', 'employed_days', 'month_days'])->all(),
            ]),
            'missing' => $run && ! $run->isLocked() ? $this->withoutSalary($month) : [],
            // Expense reports approved since the payslips were calculated (7.3): "Recalculer" adds them.
            'expensesWaiting' => $run?->status === 'draft' ? ExpenseReport::awaitingPayment()->whereIn('user_id', $payslips->pluck('user_id'))->count() : 0,
            // A loan, an advance or a plan changed since: "Recalculer" too.
            'outdated' => $run?->status === 'draft' ? $this->outdated($run, $payslips) : 0,
            'bonusPresets' => PayrollRates::get('bonus_presets', $month->year),
            'runs' => PayrollRun::orderByDesc('month')->limit(12)->get()->map(fn (PayrollRun $r) => [
                'month' => $r->month->format('Y-m'), 'status_label' => PayrollRun::STATUS_LABELS[$r->status],
            ]),
        ]);
    }

    /** Creates the month's payroll (draft) with a payslip per employee who has a salary. */
    public function prepare(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        abort_if($month->gt(today()->startOfMonth()), 422, 'La paie d’un mois futur ne peut pas être préparée.');

        if (PayrollRun::whereDate('month', $month)->exists()) {
            return back()->with('error', 'La paie de ce mois existe déjà.');
        }

        $run = PayrollRun::create(['month' => $month->toDateString(), 'status' => 'draft', 'prepared_by' => $request->user()->id, 'prepared_at' => now()]);
        $count = $this->generate($run);

        return back()->with('success', "Paie préparée : {$count} bulletin(s).");
    }

    /** Reads the employees' files and attendance again; overtime adjusted by hand is kept. */
    public function recalculate(Request $request, PayrollRun $run): RedirectResponse
    {
        abort_unless($run->status === 'draft', 403);
        $this->generate($run);

        return back()->with('success', 'Bulletins recalculés.');
    }

    /**
     * Paie adjusts a payslip: unpaid / absent days and overtime (pre-filled from
     * leave and attendance), bonuses and allowances, advances and loan instalments.
     */
    public function updateInputs(Request $request, Payslip $payslip): RedirectResponse
    {
        abort_unless($payslip->run->status === 'draft', 403);
        $validated = $request->validate([
            'unpaid_days' => ['required', 'numeric', 'min:0', 'max:31'],
            'absent_days' => ['required', 'numeric', 'min:0', 'max:31'],
            'overtime_hours.25' => ['required', 'numeric', 'min:0', 'max:300'],
            'overtime_hours.50' => ['required', 'numeric', 'min:0', 'max:300'],
            'overtime_hours.100' => ['required', 'numeric', 'min:0', 'max:300'],
            'holiday_hours' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'bonuses' => ['array', 'max:10'],
            'bonuses.*.label' => ['required', 'string', 'max:60'],
            'bonuses.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'bonuses.*.taxable' => ['required', 'boolean'],
            'advances' => ['array', 'max:5'],
            'advances.*.label' => ['required', 'string', 'max:60'],
            'advances.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            // This month's deduction for registered loans and advances: 0 puts it off.
            'loans' => ['array'],
            'loans.*.loan_id' => ['required', 'integer'],
            'loans.*.amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ], [], [
            'unpaid_days' => 'jours sans solde', 'absent_days' => "jours d'absence",
            'overtime_hours.25' => 'heures à +25 %', 'overtime_hours.50' => 'heures à +50 %', 'overtime_hours.100' => 'heures à +100 %', 'holiday_hours' => 'heures de jour férié',
            'bonuses.*.label' => 'libellé', 'bonuses.*.amount' => 'montant', 'advances.*.label' => 'libellé', 'advances.*.amount' => 'montant', 'loans.*.amount' => 'montant',
        ]);

        $inputs = $payslip->inputs;
        $inputs['overtime_hours'] = array_map(fn ($hours) => round((float) $hours, 2), $validated['overtime_hours']);
        $inputs['holiday_hours'] = round((float) ($validated['holiday_hours'] ?? $inputs['holiday_hours'] ?? 0), 2);
        $inputs['unpaid_days'] = round((float) $validated['unpaid_days'], 1);
        $inputs['absent_days'] = round((float) $validated['absent_days'], 1);
        $inputs['adjusted'] = [
            'overtime' => $inputs['overtime_hours'] != ($inputs['overtime_from_attendance'] ?? []),
            'holiday' => $inputs['holiday_hours'] != ($inputs['holiday_from_attendance'] ?? 0),
            'unpaid' => $inputs['unpaid_days'] != ($inputs['unpaid_from_leave'] ?? 0) + ($inputs['unpaid_from_hr'] ?? 0),
            'absent' => $inputs['absent_days'] != ($inputs['absent_from_attendance'] ?? 0),
        ];
        $inputs['bonuses'] = array_values($validated['bonuses'] ?? []);
        $inputs['advances'] = array_values($validated['advances'] ?? []);
        $amounts = array_column($validated['loans'] ?? [], 'amount', 'loan_id');
        $inputs['loans'] = array_map(fn (array $loan) => [...$loan, 'amount' => round(min((float) ($amounts[$loan['loan_id']] ?? $loan['amount']), $loan['balance']), 2)], $inputs['loans'] ?? []);

        // Advances cannot exceed what is left to pay.
        $figures = $this->calculator->compute($inputs, $payslip->run->month);
        if ($figures['net'] < 0) {
            return back()->withErrors(['advances' => 'Les avances dépassent le net à payer ('.number_format($figures['net_before_advances'], 2, ',', ' ').' DH).']);
        }

        // Raised by hand above what the salary allows: say so rather than deduct less silently.
        foreach ($figures['loan_lines'] as $i => $line) {
            if ($line['amount'] < $line['wanted'] && $line['wanted'] > $inputs['loans'][$i]['due']) {
                return back()->withErrors(['loans' => __('« :loan » : :amount DH au plus ce mois-ci (un dixième du salaire net pour les prêts, art. 386).', ['loan' => $line['label'], 'amount' => number_format($line['amount'], 2, ',', ' ')])]);
            }
        }

        $payslip->update(['inputs' => $inputs, 'figures' => [...$payslip->figures, ...$figures]]);

        return back()->with('success', 'Bulletin mis à jour.');
    }

    /** Paie sends the month for validation. */
    public function submit(Request $request, PayrollRun $run): RedirectResponse
    {
        abort_unless($run->status === 'draft', 403);
        $negative = $run->payslips()->get()->filter(fn (Payslip $p) => $p->figures['net'] < 0)->map(fn (Payslip $p) => $p->figures['employee']['name']);
        if ($negative->isNotEmpty()) {
            return back()->with('error', __('Net à payer négatif : corrigez les avances de :names.', ['names' => $negative->implode(', ')]));
        }
        if ($conflicts = $this->loans->conflicts($run)) {
            return back()->with('error', __('Un prêt ou une avance a changé depuis le calcul (:names) : cliquez sur « Recalculer ».', ['names' => implode(', ', $conflicts)]));
        }
        $run->update(['status' => 'ready', 'prepared_by' => $request->user()->id, 'prepared_at' => now()]);
        \Illuminate\Support\Facades\Notification::send(AppNotice::hr($request->user()), new AppNotice('La paie de :month est prête à être validée.', [
            'month' => $run->month->format('m/Y'),
        ], '/admin/payslips?month='.$run->month->format('Y-m')));

        return back()->with('success', 'Paie envoyée pour validation à RH.');
    }

    /** Back to preparation (before it is locked). */
    public function reopen(PayrollRun $run): RedirectResponse
    {
        abort_unless($run->status === 'ready', 403);
        $run->update(['status' => 'draft']);

        return back()->with('success', 'Paie rouverte pour modification.');
    }

    /** RH or Admin validates: payslips become final and visible to employees. */
    public function lock(Request $request, PayrollRun $run): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isHr() && $run->status === 'ready', 403);

        if ($run->prepared_by === $user->id) {
            return back()->with('error', 'La paie doit être validée par une autre personne que celle qui l’a préparée.');
        }

        if ($conflicts = $this->loans->conflicts($run)) {
            return back()->with('error', __('Un prêt ou une avance a changé depuis le calcul (:names) : rouvrez la paie, puis cliquez sur « Recalculer ».', ['names' => implode(', ', $conflicts)]));
        }

        DB::transaction(function () use ($run, $user) {
            $run->update(['status' => 'locked', 'locked_by' => $user->id, 'locked_at' => now()]);
            $this->loans->record($run, $user);
        });
        foreach ($run->payslips()->with('user')->get() as $payslip) {
            $payslip->user?->notify(new AppNotice('Votre bulletin de paie de :month est disponible.', ['month' => $run->month->format('m/Y')], '/settings/payslips'));
        }

        return back()->with('success', 'Paie validée : les employés peuvent consulter leur bulletin.');
    }

    /** The month's payroll journal and CNSS list (Excel), for the accountant. */
    public function journal(PayrollRun $run, PayrollJournal $journal): BinaryFileResponse
    {
        return response()->download($journal->toXlsx($run), PayrollJournal::fileName($run))->deleteFileAfterSend();
    }

    /** The month's CNSS declaration file (e-BDS layout), to check on Damancom before sending. */
    public function cnssFile(PayrollRun $run, \App\Services\CnssDeclarationFile $file): \Illuminate\Http\Response
    {
        return response($file->build($run), 200, [
            'Content-Type' => 'text/plain; charset=US-ASCII',
            'Content-Disposition' => 'attachment; filename="'.\App\Services\CnssDeclarationFile::fileName($run).'"',
        ]);
    }

    /** A payslip as PDF: HR, Paie and Admin; the employee only once the month is locked. */
    public function pdf(Request $request, Payslip $payslip)
    {
        $user = $request->user();
        abort_unless($user->canViewHr() || ($payslip->user_id === $user->id && $payslip->run->isLocked()), 403);

        if ($payslip->user_id !== $user->id) {
            PersonalDataAccess::record($user, $payslip->user, 'payslip_pdf', $payslip->run->month->format('m/Y'));
        }

        return self::renderPdf($payslip)->download($payslip->fileName());
    }

    /** The employee's own locked payslips (Paramètres → Mes bulletins). */
    public function own(Request $request): Response
    {
        return Inertia::render('settings/payslips', [
            // Yearly income summaries (7.4).
            'years' => TaxReturnController::completeYears($request->user()),
            // Their retirement and health plans (7.8), loans and advances (7.9).
            'benefits' => $request->user()->benefitMemberships()->open()->with('plan')->get()->map(fn (BenefitMembership $membership) => $membership->summary()),
            'loans' => $request->user()->loans()->with('payments.payslip.run')->get()->map(fn (Loan $loan) => $loan->present()),
            'payslips' => Payslip::with('run')
                ->where('user_id', $request->user()->id)
                ->whereHas('run', fn ($query) => $query->where('status', 'locked'))
                ->get()
                ->sortByDesc(fn (Payslip $p) => $p->run->month)
                ->values()
                ->map(fn (Payslip $p) => ['id' => $p->id, 'month' => $p->run->month->format('Y-m'), 'gross' => $p->figures['gross'], 'net' => $p->figures['net']]),
        ]);
    }

    public static function renderPdf(Payslip $payslip): \Barryvdh\DomPDF\PDF
    {
        $company = \App\Models\CompanySetting::current();

        return Pdf::loadView('pdf.payslip', ['p' => $payslip->figures, 'month' => $payslip->run->month, 'company' => $company, 'logo' => $company->logoDataUri()])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true);
    }

    /**
     * (Re)builds the payslips of a draft month from the employees' files.
     *
     * @return int How many payslips the month has.
     */
    private function generate(PayrollRun $run): int
    {
        $month = $run->month;

        return DB::transaction(function () use ($run, $month) {
            $existing = $run->payslips()->get()->keyBy('user_id');
            $kept = [];
            // Approved expense reports not paid back yet, or already on this month's payslips (7.3).
            $expenses = ExpenseReport::with('items')->where('status', 'approved')->whereNull('paid_outside_on')
                ->where(fn ($q) => $q->whereNull('payslip_id')->orWhereIn('payslip_id', $existing->pluck('id')))
                ->oldest('decided_at')->get()->groupBy('user_id');
            $loans = $this->loans->due($run);

            foreach ($this->employees($month) as $user) {
                $inputs = $this->calculator->inputs($user, $month);
                if ($inputs === null) {
                    continue;
                }

                $inputs['loans'] = $loans[$user->id] ?? [];

                // What Paie entered or changed by hand stays as it is.
                $previous = $existing[$user->id]->inputs ?? null;
                if ($previous) {
                    $adjusted = $previous['adjusted'] ?? ['overtime' => $previous['overtime_adjusted'] ?? false];
                    foreach (['overtime' => 'overtime_hours', 'holiday' => 'holiday_hours', 'unpaid' => 'unpaid_days', 'absent' => 'absent_days'] as $flag => $key) {
                        if (($adjusted[$flag] ?? false) && array_key_exists($key, $previous)) {
                            $inputs[$key] = $previous[$key];
                            $inputs['adjusted'][$flag] = true;
                        }
                    }
                    $inputs['bonuses'] = $previous['bonuses'] ?? [];
                    $inputs['advances'] = $previous['advances'] ?? [];
                    $changed = collect($previous['loans'] ?? [])->filter(fn (array $loan) => $loan['amount'] != $loan['due'])->pluck('amount', 'loan_id');
                    $inputs['loans'] = array_map(fn (array $loan) => [...$loan, 'amount' => min($changed[$loan['loan_id']] ?? $loan['due'], $loan['balance'])], $inputs['loans']);
                }

                $reports = $expenses[$user->id] ?? collect();
                $inputs['reimbursements'] = $reports->map(fn (ExpenseReport $report) => [
                    'report_id' => $report->id, 'label' => "Remboursement de frais : {$report->title}", 'amount' => $report->approvedTotal(),
                ])->values()->all();

                $figures = [...$this->calculator->compute($inputs, $month), 'employee' => $this->calculator->employee($user)];
                $payslip = Payslip::updateOrCreate(['payroll_run_id' => $run->id, 'user_id' => $user->id], ['inputs' => $inputs, 'figures' => $figures]);
                ExpenseReport::whereKey($reports->pluck('id')->all())->update(['payslip_id' => $payslip->id]);
                $kept[] = $user->id;
            }

            $run->payslips()->whereNotIn('user_id', $kept)->delete();

            return count($kept);
        });
    }

    /**
     * Payslips whose loans, advances or plans are no longer those of the employee.
     *
     * @param  Collection<int, Payslip>  $payslips
     */
    private function outdated(PayrollRun $run, Collection $payslips): int
    {
        $loans = $this->loans->due($run);
        $users = User::with('benefitMemberships.plan')->findMany($payslips->pluck('user_id'))->keyBy('id');
        // The amount Paie chose for this month is not a change.
        $basis = fn (array $lines) => array_map(fn (array $line) => Arr::except($line, 'amount'), $lines);

        return $payslips->filter(fn (Payslip $p) => isset($users[$p->user_id]) && (
            $basis($p->inputs['loans'] ?? []) != $basis($loans[$p->user_id] ?? [])
            || ($p->inputs['benefits'] ?? []) != $this->calculator->benefits($users[$p->user_id], $run->month)
        ))->count();
    }

    /** Everyone employed at some point of the month. */
    private function employees(Carbon $month)
    {
        $end = $month->copy()->endOfMonth();

        return User::with(['contracts', 'careerChanges', 'profile', 'department:id,name', 'benefitMemberships.plan'])
            ->where(fn ($q) => $q->whereNull('deactivated_at')->orWhere('deactivated_at', '>', $month))
            ->where(fn ($q) => $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $end))
            ->orderBy('name')
            ->get();
    }

    /** @return list<array{id: int, name: string}> Employees of the month left out for lack of a salary. */
    private function withoutSalary(Carbon $month): array
    {
        return $this->employees($month)
            ->filter(fn (User $user) => $this->calculator->inputs($user, $month) === null && $user->salaryOn($month->copy()->endOfMonth()->startOfDay()) === null)
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->values()
            ->all();
    }

    private function month(Request $request): Carbon
    {
        $value = (string) $request->input('month');

        return preg_match('/^\d{4}-\d{2}$/', $value)
            ? Carbon::createFromFormat('Y-m-d', "{$value}-01")->startOfDay()
            : today()->startOfMonth();
    }
}
