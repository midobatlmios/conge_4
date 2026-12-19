<?php

namespace Database\Seeders\Concerns;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\User;
use App\Services\LeaveCalculator;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * About a year of realistic leave per person, within the rules (annual leave
 * only once earned, certificates, CNSS filing), shared by DemoSeeder and
 * BulkDemoSeeder. The using class sets $calculator and $hr (who decides).
 */
trait GeneratesLeaveHistory
{
    private LeaveCalculator $calculator;

    private User $hr;

    /**
     * $months of leave per person (a year by default), never overlapping and
     * within the rules: annual leave only once earned, exceptional leave with
     * its certificate, past leave decided, upcoming leave still waiting.
     */
    private function leaveHistory(User $person, int $months = 12): void
    {
        $hire = Carbon::parse($person->hire_date);
        $cursor = now()->subMonths($months)->max($hire->copy()->addWeeks(2))->startOfDay();
        $end = $person->isActive() ? now()->addWeeks(6) : Carbon::parse($person->deactivated_at)->subDay();
        $annualByYear = [];

        while (true) {
            $cursor->addDays(mt_rand(35, 80));
            $start = $this->nextWorkingDay($cursor);

            if ($start->gte($end)) {
                break;
            }

            $type = $this->pickType($person, $start, $annualByYear);
            // Nobody declares a sick leave in advance.
            if ($type === LeaveType::Sick && $start->gt(today())) {
                $type = LeaveType::Recovery;
            }
            $days = match ($type) {
                LeaveType::Annual => mt_rand(2, 6),
                LeaveType::Sick => mt_rand(1, 6),
                LeaveType::Unpaid, LeaveType::Recovery => 1,
                LeaveType::Birth, LeaveType::Death => 3,
                LeaveType::Marriage => 4,
            };

            $leaveEnd = $type === LeaveType::Sick
                ? $start->copy()->addDays($days - 1)  // sick leave runs in calendar days
                : $this->addWorkingDays($start, $days);

            if ($type === LeaveType::Annual) {
                $annualByYear[$start->year] = ($annualByYear[$start->year] ?? 0) + $days;
            }

            $this->createLeave($person, $type, $start, $leaveEnd);
            $cursor = $leaveEnd->copy();
        }
    }

    /** @param array<int, int> $annualByYear */
    private function pickType(User $person, Carbon $start, array $annualByYear): LeaveType
    {
        $eligible = Carbon::parse($person->hire_date)->addMonths(LeaveRules::get('eligibility_months'));
        // Stay under what is earned (from the hire date, with carry-over) by then, or by today
        // for upcoming leave: the balance shown today must never go negative.
        $earned = $this->calculator->availableDays($person, $start->year, $start->copy()->min(now()));
        $canTakeAnnual = $start->gte($eligible) && ($annualByYear[$start->year] ?? 0) + 6 <= min(14, $earned);

        if ($canTakeAnnual && mt_rand(1, 100) <= 70) {
            return LeaveType::Annual;
        }

        // Everything else: mostly recovery days, some sick leave, a little unpaid leave.
        $roll = mt_rand(1, 100);

        return match (true) {
            $roll <= 30 => LeaveType::Sick,
            $roll <= 75 => LeaveType::Recovery,
            $roll <= 93 => LeaveType::Unpaid,
            default => LeaveType::Death,
        };
    }

    private function createLeave(User $person, LeaveType $type, Carbon $start, Carbon $end): Demande
    {
        $hasManager = $person->manager_id !== null;
        $past = $end->lt(today());
        $roll = mt_rand(1, 100);

        $status = match (true) {
            $past && $roll <= 8 && ! $type->isDeclared() => LeaveStatus::Refused,
            $past && $roll <= 12 => LeaveStatus::Cancelled,
            $past, $start->lte(today()) => LeaveStatus::Accepted,
            $type->isDeclared() => LeaveStatus::Pending,
            // Most upcoming leave is already decided; a few still wait.
            $roll <= 15 => LeaveStatus::Pending,
            $roll <= 25 && $hasManager => LeaveStatus::ManagerApproved,
            default => LeaveStatus::Accepted,
        };

        $demande = new Demande;
        $demande->forceFill([
            'user_id' => $person->id,
            'type_conge' => $type,
            'date_debut' => $start->toDateString(),
            'date_fin' => $end->toDateString(),
            'start_half' => false,
            'end_half' => false,
            'date_demande' => $type->isDeclared() ? $start->toDateString() : $start->copy()->subDays(mt_rand(7, 30))->min(today())->toDateString(),
            'etat' => $status,
            'valide_par' => in_array($status, [LeaveStatus::Accepted, LeaveStatus::Refused, LeaveStatus::Cancelled], true) ? $this->hr->id : null,
            'comment' => match ($type) {
                LeaveType::Recovery => 'Récupération du samedi travaillé (inventaire).',
                LeaveType::Death => 'Décès d\'un proche.',
                default => null,
            },
            'manager_comment' => null,
        ])->save();

        // Certificates for the leave types that need one, once it is accepted or still waiting.
        if ($demande->needsDocument() && $status !== LeaveStatus::Refused) {
            $this->addCertificate($demande, $type === LeaveType::Sick ? 'Certificat médical' : 'Justificatif');
        }

        // CNSS dossiers of past long sick leave were filed a few days after.
        if ($demande->needsCnssFiling() && $past && $status === LeaveStatus::Accepted) {
            $demande->forceFill(['cnss_filed_on' => $start->copy()->addDays(mt_rand(3, 15))->min(today())->toDateString()])->save();
        }

        return $demande;
    }

    private function addCertificate(Demande $demande, string $title): void
    {
        $path = app(CurrentCompany::class)->storagePath("documents/{$demande->id}/").Str::uuid().'.pdf';
        $content = DemoSeeder::pdf("{$title} - {$demande->user->name}");
        Storage::disk(DemandeDocument::DISK)->put($path, $content);

        $demande->documents()->create([
            'uploaded_by' => $demande->user_id,
            'original_name' => Str::slug($title).'.pdf',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => strlen($content),
        ]);
    }

    private function nextWorkingDay(Carbon $day): Carbon
    {
        $day = $day->copy()->startOfDay();
        while (! $this->calculator->isWorkingDay($day)) {
            $day->addDay();
        }

        return $day;
    }

    /** The day on which $days working days starting on $start end. */
    private function addWorkingDays(Carbon $start, int $days): Carbon
    {
        $day = $start->copy();
        $counted = $this->calculator->isWorkingDay($day) ? 1 : 0;

        while ($counted < $days) {
            $day->addDay();
            if ($this->calculator->isWorkingDay($day)) {
                $counted++;
            }
        }

        return $day;
    }
}
