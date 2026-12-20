<?php

namespace App\Services;

use App\Enums\StaffCategory;
use App\Models\Departure;
use App\Models\EmploymentContract;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The final settlement (solde de tout compte) of a departure (roadmap 7.1b),
 * as gross amounts HR checks and may change before locking:
 *
 * - salary of the last month, pro rata of its calendar days, unless that
 *   month is already on a locked payslip;
 * - leave not taken (indemnité compensatrice, art. 251): days available on the
 *   last day × monthly salary ÷ 26 (as payroll counts a day);
 * - notice not worked, when the employer waived it: days × salary ÷ 30;
 * - dismissal indemnity (art. 52–53), for a dismissal after 6 months: hours per
 *   year of service by band (96 / 144 / 192 / 240) × salary ÷ 191;
 * - other sums (bonus, negotiated indemnity…), 0 until HR types them.
 *
 * Figures in config/offboarding.php and config/payroll.php.
 */
class FinalSettlement
{
    public function __construct(private LeaveCalculator $calculator) {}

    /**
     * @return array{lines: list<array{key: string, label: string, basis: string, computed: float, amount: float}>, warnings: list<string>, computed_on: string}
     */
    public function compute(Departure $departure): array
    {
        $user = $departure->user;
        $lastDay = $departure->last_day->copy()->startOfDay();
        $contract = $this->contractOn($user, $lastDay);
        $gross = (float) ($contract?->gross_salary ?? 0);
        $warnings = $gross > 0 ? [] : ['Salaire brut du contrat manquant : les montants sont à 0, saisissez-les ou complétez le contrat puis recalculez.'];
        $money = fn (float $amount) => number_format($amount, 2, ',', ' ').' DH';

        $lines = [$this->lastMonth($user, $lastDay, $gross, $money)];

        // Leave not taken on the last day.
        $year = $lastDay->year;
        $days = max(0.0, $this->calculator->forUser($user)->availableDays($user, $year, $lastDay)
            - $this->calculator->forUser($user)->usedDaysUntil($user->id, $year, $lastDay));
        $perDay = config('payroll.days_per_month', 26);
        $lines[] = $this->line('leave', 'Indemnité compensatrice de congés payés', $days * $gross / $perDay,
            str_replace('.', ',', (string) $days)." jour(s) non pris × ({$money($gross)} ÷ {$perDay})");

        if ($departure->reason->hasNotice() && ! $departure->notice_worked && $departure->notice_days > 0) {
            $divisor = config('offboarding.notice_day_divisor');
            $lines[] = $this->line('notice', 'Indemnité compensatrice de préavis', $departure->notice_days * $gross / $divisor,
                "{$departure->notice_days} jour(s) de préavis non effectué × ({$money($gross)} ÷ {$divisor})");
        }

        if ($departure->reason->hasSeverance()) {
            $months = $this->seniorityMonths($user, $lastDay);
            if ($months >= config('offboarding.severance_min_months')) {
                $hours = $this->severanceHours($months / 12);
                $perMonth = config('offboarding.hours_per_month');
                $lines[] = $this->line('severance', 'Indemnité de licenciement (art. 53)', $hours * $gross / $perMonth,
                    self::seniorityText($months)." d'ancienneté → ".str_replace('.', ',', (string) round($hours, 2))." heures × ({$money($gross)} ÷ {$perMonth})");
            } else {
                $warnings[] = "Moins de 6 mois d'ancienneté : pas d'indemnité légale de licenciement.";
            }
        }

        $lines[] = $this->line('other', 'Autres sommes (prime, indemnité négociée…)', 0, 'À saisir par le service RH');

        return ['lines' => $lines, 'warnings' => $warnings, 'computed_on' => today()->toDateString()];
    }

    /** Notice suggested for a reason, from the staff category and the seniority on a date (décret 2-04-469). */
    public function suggestedNoticeDays(User $user, \Carbon\CarbonInterface|string|null $on = null): int
    {
        $on = Carbon::parse($on ?? today());
        $category = $this->contractOn($user, $on)?->category ?? StaffCategory::Employee;
        $months = $this->seniorityMonths($user, $on);

        foreach (config("offboarding.notice_days.{$category->value}") as $limit => $days) {
            if ($limit === '' || $months < (int) $limit) {
                return $days;
            }
        }

        return 0;
    }

    /** Full months from the hire date (or first contract) to the last day. */
    public function seniorityMonths(User $user, Carbon $lastDay): int
    {
        $start = $user->hire_date ?? $user->contracts->last()?->start_date;

        return $start ? max(0, (int) floor(Carbon::parse($start)->diffInMonths($lastDay->copy()->addDay()))) : 0;
    }

    public static function seniorityText(int $months): string
    {
        $years = intdiv($months, 12);
        $rest = $months % 12;

        return collect([$years ? $years.' an'.($years > 1 ? 's' : '') : null, $rest ? "{$rest} mois" : null])->filter()->implode(' ') ?: '0 mois';
    }

    /** Hours of salary for a seniority in years (fractions pro rata), band by band. */
    public function severanceHours(float $years): float
    {
        $hours = 0.0;
        $from = 0;
        foreach (config('offboarding.severance_hours') as $upTo => $perYear) {
            $to = $upTo === '' ? INF : (int) $upTo;
            $hours += max(0, min($years, $to) - $from) * $perYear;
            if ($years <= $to) {
                break;
            }
            $from = $to;
        }

        return $hours;
    }

    /** The contract in force on a day: the latest one started by then. */
    private function contractOn(User $user, Carbon $day): ?EmploymentContract
    {
        return $user->contracts->first(fn (EmploymentContract $contract) => $contract->start_date->lte($day)) ?? $user->contracts->last();
    }

    /** @return array{key: string, label: string, basis: string, computed: float, amount: float} */
    private function lastMonth(User $user, Carbon $lastDay, float $gross, \Closure $money): array
    {
        $month = $lastDay->copy()->startOfMonth();
        $label = 'Salaire du mois de '.$month->locale('fr')->translatedFormat('F Y').' (prorata)';
        $paid = Payslip::where('user_id', $user->id)
            ->whereHas('run', fn ($run) => $run->whereDate('month', $month->toDateString())->where('status', 'locked'))
            ->exists();

        if ($paid) {
            return $this->line('salary', $label, 0, 'Déjà payé sur le bulletin validé du mois');
        }

        $days = $lastDay->day;
        $inMonth = $lastDay->daysInMonth;

        return $this->line('salary', $label, $gross * $days / $inMonth, "{$money($gross)} × {$days}/{$inMonth} jours");
    }

    /** @return array{key: string, label: string, basis: string, computed: float, amount: float} */
    private function line(string $key, string $label, float $amount, string $basis): array
    {
        $amount = round($amount, 2);

        return ['key' => $key, 'label' => $label, 'basis' => $basis, 'computed' => $amount, 'amount' => $amount];
    }
}
