<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\ExpenseReport;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayslipCalculator;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo payroll and expense reports (7.3, 7.4): last year's twelve months
 * validated, so the yearly tax return and the summaries have figures, and
 * expense reports at every step. Does nothing when a payroll already exists.
 */
class DemoPayrollSeeder extends Seeder
{
    public function run(PayslipCalculator $calculator): void
    {
        app(CurrentCompany::class)->set(DemoSeeder::$companyId);
        if (PayrollRun::exists()) {
            return;
        }

        $account = fn (string $name) => User::where('email', "{$name}@".DemoSeeder::$domain)->first();
        $people = User::with(['contracts', 'careerChanges', 'profile', 'department'])->where('email', 'like', '%@'.DemoSeeder::$domain)->orderBy('id')->get();
        foreach (range(1, 12) as $month) {
            $day = Carbon::create(now()->year - 1, $month);
            $paid = $day->copy()->endOfMonth();
            $run = PayrollRun::create(['month' => $day, 'status' => 'locked', 'prepared_by' => $account('paie')?->id, 'prepared_at' => $paid, 'locked_by' => $account('rh')?->id, 'locked_at' => $paid]);
            foreach ($people as $person) {
                if ($inputs = $calculator->inputs($person, $day)) {
                    $run->payslips()->create(['user_id' => $person->id, 'inputs' => $inputs, 'figures' => [...$calculator->compute($inputs, $day), 'employee' => $calculator->employee($person)]]);
                }
            }
        }

        // Colleagues without an HR role, so the HR account can decide on their reports.
        $employee = $account('employe');
        $others = $people->filter(fn (User $person) => $person->role === Role::User && $person->manager_id && $person->id !== $employee?->id && ! $person->deactivated_at);
        $this->expenses($employee, $others->values()->all(), $account('rh'));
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
