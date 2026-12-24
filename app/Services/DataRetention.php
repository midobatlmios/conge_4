<?php

namespace App\Services;

use App\Enums\LeaveType;
use App\Models\Candidate;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\DemandeEvent;
use App\Models\EmployeeDocument;
use App\Models\EquipmentHandover;
use App\Models\ExpenseReport;
use App\Models\Loan;
use App\Models\Objective;
use App\Models\Payslip;
use App\Models\PersonalDataAccess;
use App\Models\Review;
use App\Models\User;
use App\Support\RetentionRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Retention of personal data (loi 09-08), periods in App\Support\RetentionRules:
 * 1. medical certificates of sick leave, some years after the leave;
 * 2. personal data, document folder, attestations, disciplinary cases and
 *    medical visits of a former employee, and the application they were hired
 *    on, some years after departure;
 * 3. then the former employee's identity (anonymization) and accident files. Leave history stays
 *    for payroll and statistics, without a name; so do payslip amounts.
 * due() lists what is due; apply() does it and logs each step. Never run by
 * itself: the Administrateur confirms.
 *
 * A new table about an employee must be treated here (or explained) and in
 * PersonalDataExport: PersonalDataCoverageTest lists every one.
 */
class DataRetention
{
    /**
     * What anonymize() erases. Add one when it erases more: people anonymized
     * by an older version are then due again. 1: payslips, reviews,
     * departure, loans, corrections, checklists and mentions (T4).
     */
    public const ANONYMIZED_VERSION = 1;

    /** @return array{certificates: Collection, documents: Collection, personal: Collection, anonymize: Collection, candidates: Collection} */
    public function due(): array
    {
        $years = RetentionRules::all();

        return [
            'certificates' => DemandeDocument::query()
                ->whereHas('demande', fn (Builder $q) => $q
                    ->where('type_conge', LeaveType::Sick)
                    ->whereDate('date_fin', '<', today()->subYears($years['medical_certificates_years'])))
                ->with('demande.user:id,name')
                ->get(),
            'documents' => $this->dueDocuments($years['personal_data_years']),
            'personal' => User::query()
                ->whereNotNull('deactivated_at')
                ->where('deactivated_at', '<', now()->subYears($years['personal_data_years']))
                ->where(fn (Builder $q) => $q->has('profile')->orHas('documents')->orHas('attestations')
                    ->orHas('disciplinaryCases')->orHas('medicalVisits')
                    ->orWhereIn('id', Candidate::query()->whereNotNull('hired_user_id')->select('hired_user_id')))
                ->get(['id', 'name', 'deactivated_at']),
            'anonymize' => User::query()
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $new) => $new->whereNull('anonymized_at')
                        ->where('deactivated_at', '<', now()->subYears($years['anonymize_after_years'])))
                    // Done by an older version that left some of it.
                    ->orWhere(fn (Builder $old) => $old->whereNotNull('anonymized_at')->where('anonymized_version', '<', self::ANONYMIZED_VERSION)))
                ->get(['id', 'name', 'deactivated_at', 'anonymized_at']),
            'candidates' => Candidate::query()
                ->where('stage', '!=', 'hired')
                ->where('created_at', '<', now()->subYears($years['candidates_years']))
                ->get(['id', 'name', 'created_at', 'cv_path']),
        ];
    }

    /**
     * Folder documents of a type kept less long than the folder
     * (RetentionRules::documents()), of people whose folder is not due yet.
     *
     * @return Collection<int, EmployeeDocument>
     */
    private function dueDocuments(int $folderYears): Collection
    {
        $types = RetentionRules::documents();
        if ($types === []) {
            return new Collection;
        }

        return EmployeeDocument::query()
            ->whereHas('user', fn (Builder $q) => $q->where('deactivated_at', '>=', now()->subYears($folderYears)))
            ->where(function (Builder $q) use ($types) {
                foreach ($types as $type => $years) {
                    $q->orWhere(fn (Builder $one) => $one->where('category', $type)
                        ->whereHas('user', fn (Builder $user) => $user->where('deactivated_at', '<', now()->subYears($years))));
                }
            })
            ->with('user:id,name,deactivated_at')
            ->get();
    }

    /** @return array{certificates: int, documents: int, personal: int, anonymize: int, candidates: int} How many of each were handled. */
    public function apply(?User $by): array
    {
        $due = $this->due();

        foreach ($due['certificates'] as $certificate) {
            $owner = $certificate->demande->user;
            $certificate->delete(); // the file goes with it
            PersonalDataAccess::record($by, $owner, 'retention', 'Certificat médical supprimé (fin de la durée de conservation)');
        }

        foreach ($due['documents'] as $document) {
            $document->delete(); // its files, older versions included, go with it
            PersonalDataAccess::record($by, $document->user, 'retention', "Document supprimé : {$document->label()} (fin de la durée de conservation)");
        }

        foreach ($due['personal'] as $person) {
            $this->erasePersonalData($person);
            PersonalDataAccess::record($by, $person, 'retention', 'Données personnelles, dossier et attestations supprimés');
        }

        // The CV file goes with each application.
        $due['candidates']->each->delete();

        foreach ($due['anonymize'] as $person) {
            $this->anonymize($person);
            PersonalDataAccess::record($by, $person, 'retention', 'Ancien employé anonymisé');
        }

        return array_map(fn (Collection $items) => $items->count(), $due);
    }

    private function erasePersonalData(User $person): void
    {
        $person->profile?->delete();
        // One by one so each file is deleted with its record.
        $person->documents()->get()->each->delete();
        $person->attestations()->delete();
        // The application they were hired on, its CV and its interviews.
        Candidate::query()->where('hired_user_id', $person->id)->get()->each->delete();
        // Disciplinary cases and medical visits, each with its files.
        $person->disciplinaryCases()->get()->each->delete();
        $person->medicalVisits()->get()->each->delete();
    }

    /** Keeps the account and its leave history for statistics, without anything that identifies the person. */
    private function anonymize(User $person): void
    {
        DB::transaction(function () use ($person) {
            // due() reads a few columns only: the e-mail and matricule are needed here.
            $person->refresh();
            $known = $this->identifiers($person);
            $this->erasePersonalData($person);
            $this->anonymizePayslips($person, [...$known['names'], ...$known['numbers']]);
            $this->eraseMentions($person, $known['names']);

            $leaveIds = $person->demandes()->pluck('id');
            DemandeDocument::whereIn('demande_id', $leaveIds)->get()->each->delete();
            // Receipts are kept as long as accounts are (10 years), then go with their report.
            ExpenseReport::where('user_id', $person->id)->get()->each->delete();
            // Accident files (a rent may still be paid) and signed equipment papers stay until now.
            $person->workAccidents()->get()->each->delete();
            $person->equipmentHandovers()->get()->each(function (EquipmentHandover $handover) {
                $handover->files()->get()->each->delete();
                $handover->update(['notes' => null]);
                $handover->assignments()->update(['return_notes' => null]);
            });
            // Query updates: the audit trail must not copy the erased comments again.
            Demande::whereIn('id', $leaveIds)->update(['comment' => null, 'manager_comment' => null]);
            DemandeEvent::where('employee_id', $person->id)->update(['changes' => null]);
            $person->contracts()->update(['notes' => null, 'job_title' => null, 'gross_salary' => null]);
            $person->careerChanges()->update(['notes' => null, 'previous_job_title' => null, 'job_title' => null, 'previous_gross_salary' => null, 'gross_salary' => null]);
            $person->shiftChanges()->update(['reason' => null]);
            $person->loans()->get()->each(function (Loan $loan) {
                $loan->update(['reason' => null]);
                $loan->payments()->update(['note' => null]);
            });
            $person->benefitMemberships()->update(['member_number' => null]);
            // The reason and dates stay for turnover figures.
            $person->departures()->update(['settlement' => null, 'notes' => null]);
            $person->attendanceCorrections()->delete();
            // Tasks go with them.
            $person->checklists()->get()->each->delete();
            // The ratings stay, not what was written.
            Review::where('user_id', $person->id)->update(array_fill_keys([
                'self_assessment', 'self_wishes', 'manager_feedback', 'strengths', 'improvements', 'training_needs', 'employee_comment',
                'recommended_job_title', 'recommended_salary', 'recommendation_reason',
            ], null));
            Objective::where('user_id', $person->id)->delete();

            $person->notifications()->delete();
            DB::table('sessions')->where('user_id', $person->id)->delete();
            DB::table('password_reset_tokens')->where('email', $person->email)->delete();
            DB::table('invitation_tokens')->where('email', $person->email)->delete();

            $person->forceFill([
                'name' => "Ancien employé n° {$person->id}",
                'email' => "ancien-{$person->id}@anonymise.invalid",
                'matricule' => null,
                'job_title' => null,
                'manager_id' => null,
                'password' => Str::random(40),
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'calendar_token' => null,
                'last_login_at' => null,
                'anonymized_at' => $person->anonymized_at ?? now(),
                'anonymized_version' => self::ANONYMIZED_VERSION,
            ])->save();
        });
    }

    /**
     * What names the person in free text, also as printed on their payslips
     * (an account anonymized before lost its name already): names and
     * e-mail, then identity numbers.
     *
     * @return array{names: list<string>, numbers: list<string>}
     */
    private function identifiers(User $person): array
    {
        $printed = Payslip::where('user_id', $person->id)->get()->map(fn (Payslip $payslip) => $payslip->figures['employee'] ?? []);
        $clean = fn (array $values): array => collect($values)
            ->filter(fn ($value) => is_string($value) && mb_strlen($value) >= 3 && ! str_starts_with($value, 'Ancien employé n°') && ! str_ends_with($value, '@anonymise.invalid'))
            ->unique()->values()->all();

        return [
            'names' => $clean([$person->name, $person->email, ...$printed->pluck('name')]),
            // A short number (matricule "120") would match amounts and dates.
            'numbers' => array_values(array_filter(
                $clean([$person->matricule, $person->profile?->cin, $person->profile?->cnss_number, ...$printed->flatMap(fn (array $employee) => [$employee['matricule'] ?? null, $employee['cin'] ?? null, $employee['cnss_number'] ?? null])]),
                fn (string $value) => ! ctype_digit($value) || strlen($value) >= 6,
            )),
        ];
    }

    /**
     * The amounts stay (accounts, yearly totals), without who was paid.
     *
     * @param  list<string>  $known
     */
    private function anonymizePayslips(User $person, array $known): void
    {
        $clean = function (mixed $value, int|string|null $key = null) use (&$clean, $known): mixed {
            return match (true) {
                is_array($value) => collect($value)->map(fn ($item, $k) => $clean($item, $k))->all(),
                // The member number of a retirement or health plan.
                $key === 'number' => null,
                is_string($value) => str_ireplace($known, '…', $value),
                default => $value,
            };
        };

        foreach (Payslip::where('user_id', $person->id)->get() as $payslip) {
            $figures = $clean($payslip->figures);
            $figures['employee'] = [
                ...($figures['employee'] ?? []),
                'name' => "Ancien employé n° {$person->id}", 'matricule' => null, 'job_title' => null, 'hire_date' => null, 'cin' => null, 'cnss_number' => null,
            ];
            $payslip->update(['inputs' => $clean($payslip->inputs), 'figures' => $figures]);
        }
    }

    /**
     * Their colleagues' old notifications name them ("Demande de …"). Only up
     * to a year after they left: someone hired since may have the same name.
     *
     * @param  list<string>  $names
     */
    private function eraseMentions(User $person, array $names): void
    {
        $until = ($person->deactivated_at ?? now())->copy()->addYear();
        foreach ($names as $name) {
            // As the JSON holds it; instr() because LIKE treats its backslashes differently per database.
            $written = trim((string) json_encode($name), '"');
            DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->whereIn('notifiable_id', User::query()->select('id'))
                ->where('created_at', '<=', $until)
                ->whereRaw('instr(data, ?) > 0', [$written])
                ->delete();
        }
    }
}
