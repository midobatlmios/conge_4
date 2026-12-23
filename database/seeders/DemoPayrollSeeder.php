<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StaffCategory;
use App\Models\BenefitPlan;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\ExpenseReport;
use App\Models\Loan;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\LoanSchedule;
use App\Services\PayslipCalculator;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo payroll and expense reports (7.3, 7.4): last year's twelve months
 * validated, so the yearly tax return and the summaries have figures, with a
 * pension and a health plan (7.8) and a loan being paid back (7.9), and
 * expense reports at every step. Does nothing when a payroll already exists.
 */
class DemoPayrollSeeder extends Seeder
{
    public function run(PayslipCalculator $calculator, LoanSchedule $loans): void
    {
        app(CurrentCompany::class)->set(DemoSeeder::$companyId);
        if (PayrollRun::exists()) {
            return;
        }

        $account = fn (string $name) => User::where('email', "{$name}@".DemoSeeder::$domain)->first();
        $people = User::with(['contracts', 'careerChanges', 'profile', 'department'])->where('email', 'like', '%@'.DemoSeeder::$domain)->orderBy('id')->get();
        $this->benefits($people);
        $this->loans($account('employe'), $account('rh'));
        foreach (range(1, 12) as $month) {
            $day = Carbon::create(now()->year - 1, $month);
            $paid = $day->copy()->endOfMonth();
            $run = PayrollRun::create(['month' => $day, 'status' => 'ready', 'prepared_by' => $account('paie')?->id, 'prepared_at' => $paid]);
            $due = $loans->due($run);
            foreach ($people as $person) {
                if ($inputs = $calculator->inputs($person, $day)) {
                    $inputs['loans'] = $due[$person->id] ?? [];
                    $run->payslips()->create(['user_id' => $person->id, 'inputs' => $inputs, 'figures' => [...$calculator->compute($inputs, $day), 'employee' => $calculator->employee($person)]]);
                }
            }
            $loans->record($run, $account('rh') ?? $people->first());
            $run->update(['status' => 'locked', 'locked_by' => $account('rh')?->id, 'locked_at' => $paid]);
        }
        // An advance to deduct from this month's payslip.
        if ($someone = $people->first(fn (User $person) => $person->role === Role::User && $person->id !== $account('employe')?->id && ! $person->deactivated_at && $calculator->ordinaryNet($person) > 2000)) {
            Loan::create(['user_id' => $someone->id, 'kind' => 'avance', 'amount' => 1500, 'instalment' => 1500, 'granted_on' => today(), 'first_month' => today()->startOfMonth()]);
        }

        // Colleagues without an HR role, so the HR account can decide on their reports.
        $employee = $account('employe');
        $others = $people->filter(fn (User $person) => $person->role === Role::User && $person->manager_id && $person->id !== $employee?->id && ! $person->deactivated_at);
        $this->expenses($employee, $others->values()->all(), $account('rh'));
    }

    /**
     * CIMR for managers (cadres), a health insurance for everyone, since the start of last year.
     *
     * @param  \Illuminate\Support\Collection<int, User>  $people
     */
    private function benefits(\Illuminate\Support\Collection $people): void
    {
        $start = Carbon::create(now()->year - 1);
        $pension = BenefitPlan::create(['kind' => 'retraite', 'name' => 'CIMR Al Kamil', 'contract_number' => 'CIMR-10452', 'base' => 'brut', 'employee_share' => 6, 'employer_share' => 7.8]);
        $health = BenefitPlan::create(['kind' => 'sante', 'name' => 'Mutuelle santé', 'contract_number' => 'MS-2207', 'base' => 'brut', 'employee_share' => 1.5, 'employer_share' => 2]);
        foreach ($people as $person) {
            $from = $person->hire_date && $person->hire_date->gt($start) ? $person->hire_date : $start;
            $plans = $person->currentContract()?->category === StaffCategory::Executive ? [$pension, $health] : [$health];
            foreach ($plans as $plan) {
                $plan->memberships()->create([
                    'user_id' => $person->id, 'member_number' => sprintf('%s-%04d', $plan->is($pension) ? 'C' : 'M', $person->id),
                    'starts_on' => $from, 'ends_on' => $person->deactivated_at?->gt($from) ? $person->deactivated_at->copy()->subDay() : null,
                ]);
            }
        }
    }

    /** A loan since last October, a few instalments already deducted by the payroll. */
    private function loans(?User $employee, ?User $hr): void
    {
        if ($employee) {
            Loan::create(['user_id' => $employee->id, 'kind' => 'pret', 'reason' => 'Frais de scolarité', 'amount' => 6000, 'instalment' => 400, 'granted_on' => Carbon::create(now()->year - 1, 9, 20), 'first_month' => Carbon::create(now()->year - 1, 10), 'created_by' => $hr?->id]);
        }
    }

    /** @param  list<User>  $people */
    private function expenses(?User $employee, array $people, ?User $hr): void
    {
        $categories = ExpenseCategory::forCompany()->keyBy('name');
        $categories['Repas']->update(['ceiling' => 150]);
        $categories['Hébergement']->update(['ceiling' => 700]);
        $reports = [
            [$employee, 'Salon professionnel à Tanger', 'draft', [['Transport', 320], ['Repas', 95]]],
            [$employee, 'Visite client à Rabat', 'approved', [['Carburant et péage', 260], ['Repas', 180]]],
            [$people[0] ?? null, 'Tournée fournisseurs', 'submitted', [['Hébergement', 850], ['Repas', 120]]],
            [$people[1] ?? null, 'Fournitures de bureau', 'manager_approved', [['Fournitures', 430]]],
        ];
        foreach ($reports as [$user, $title, $status, $lines]) {
            if (! $user) {
                continue;
            }
            $report = ExpenseReport::create([
                'user_id' => $user->id, 'title' => $title, 'status' => $status,
                'submitted_at' => $status === 'draft' ? null : now()->subDays(5),
                ...(in_array($status, ['manager_approved', 'approved'], true) ? ['manager_decided_by' => $user->manager_id, 'manager_decided_at' => now()->subDays(4)] : []),
                ...($status === 'approved' ? ['decided_by' => $hr?->id, 'decided_at' => now()->subDays(3)] : []),
            ]);
            foreach ($lines as [$name, $amount]) {
                $category = $categories[$name];
                $content = DemoSeeder::pdf("Justificatif - {$name}");
                Storage::disk(ExpenseItem::DISK)->put($path = app(CurrentCompany::class)->storagePath("expenses/{$user->id}/".Str::uuid().'.pdf'), $content);
                $report->items()->create([
                    'expense_category_id' => $category->id, 'category' => $name, 'ceiling' => $category->ceiling,
                    'spent_on' => today()->subDays(8), 'amount' => $amount, 'approved_amount' => min($amount, $category->ceiling ?? $amount),
                    'receipt_path' => $path, 'receipt_name' => Str::slug($name).'.pdf', 'mime_type' => 'application/pdf', 'size' => strlen($content),
                ]);
            }
        }
    }
}
