<?php

namespace App\Services;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Models\Attestation;
use App\Models\BenefitMembership;
use App\Models\CareerChange;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\DisciplinaryCase;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentHandover;
use App\Models\ExpenseItem;
use App\Models\ExpenseReport;
use App\Models\HrFile;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\MedicalVisit;
use App\Models\PersonalDataAccess;
use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkAccident;
use App\Models\WorkTeamMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Everything the app holds about one person (right of access, loi 09-08
 * art. 7), as a ZIP: a readable summary (resume.html), the same data as JSON
 * (donnees.json) and their files (documents/).
 */
class PersonalDataExport
{
    /**
     * @param  bool  $byHr  HR exports it on request: the disciplinary file is
     *                      added. The employee's own download only says it
     *                      exists on request (roadmap 7.5: HR only).
     * @return string Path of a temporary .zip file
     */
    public function zip(User $user, bool $byHr = false): string
    {
        $data = $this->data($user, $byHr);
        $path = tempnam(sys_get_temp_dir(), 'export');

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('donnees.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('resume.html', view('privacy.export', ['data' => $data])->render());

        foreach ($user->documents()->get() as $document) {
            $this->addFile($zip, EmployeeDocument::DISK, $document->path, "documents/dossier/{$document->id}-{$document->original_name}");
        }

        $certificates = DemandeDocument::whereIn('demande_id', $user->demandes()->pluck('id'))->get();
        foreach ($certificates as $certificate) {
            $this->addFile($zip, DemandeDocument::DISK, $certificate->path, "documents/justificatifs/{$certificate->id}-{$certificate->original_name}");
        }

        $receipts = ExpenseItem::whereHas('report', fn ($query) => $query->where('user_id', $user->id))->get();
        foreach ($receipts as $receipt) {
            $this->addFile($zip, ExpenseItem::DISK, $receipt->receipt_path, "documents/frais/{$receipt->id}-{$receipt->receipt_name}");
        }

        $records = [...$user->medicalVisits()->get(), ...$user->workAccidents()->get(), ...$user->equipmentHandovers()->get(), ...($byHr ? $this->sanctions($user) : [])];
        foreach ($records as $record) {
            foreach ($record->files as $file) {
                $this->addFile($zip, HrFile::DISK, $file->path, 'documents/'.Str::slug($record->accessLabel()).'/'.$file->id.'-'.$file->original_name);
            }
        }

        $zip->close();

        return $path;
    }

    public static function fileName(User $user): string
    {
        return 'mes-donnees-'.Str::slug($user->name).'-'.now()->format('Y-m-d').'.zip';
    }

    /** @return Collection<int, DisciplinaryCase> Sanctions the employee received: not a case under way or dropped. */
    private function sanctions(User $user): Collection
    {
        return $user->disciplinaryCases()->whereNotNull('notified_on')->with('files')->get();
    }

    /** @return array<string, mixed> */
    public function data(User $user, bool $byHr = false): array
    {
        $user->loadMissing(['department:id,name', 'manager:id,name', 'profile']);
        $date = fn ($value) => $value ? Carbon::parse($value)->toDateString() : null;

        return [
            'exporte_le' => now()->toIso8601String(),
            'compte' => [
                'nom' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->label(),
                'matricule' => $user->matricule,
                'poste' => $user->job_title,
                'departement' => $user->department?->name,
                'responsable' => $user->manager?->name,
                'date_embauche' => $date($user->hire_date),
                'cree_le' => $date($user->created_at),
                'desactive_le' => $date($user->deactivated_at),
                'notice_acceptee_le' => $date($user->privacy_acknowledged_at),
            ],
            'donnees_personnelles' => $user->profile ? collect(EmployeeProfile::FIELDS)->mapWithKeys(fn (string $field) => [
                $field => match (true) {
                    $user->profile->{$field} instanceof Gender || $user->profile->{$field} instanceof MaritalStatus => $user->profile->{$field}->label(),
                    $user->profile->{$field} instanceof Carbon => $user->profile->{$field}->toDateString(),
                    default => $user->profile->{$field},
                },
            ])->all() : null,
            'contrats' => $user->contracts->map(fn (EmploymentContract $c) => [
                'type' => $c->type->label(),
                'categorie' => $c->category?->label(),
                'poste' => $c->job_title,
                'salaire_brut_mensuel' => $c->gross_salary === null ? null : (float) $c->gross_salary,
                'debut' => $date($c->start_date),
                'fin' => $date($c->end_date),
                'fin_periode_essai' => $date($c->trial_end),
            ])->all(),
            'evolution_de_carriere' => $user->careerChanges()->get()->map(fn (CareerChange $change) => [
                'date_effet' => $date($change->effective_date),
                'type' => $change->kind->label(),
                'poste' => $change->job_title === null ? null : ['avant' => $change->previous_job_title, 'apres' => $change->job_title],
                'departement' => $change->department_changed ? ['avant' => $change->previous_department, 'apres' => $change->department] : null,
                'categorie' => $change->category === null ? null : ['avant' => $change->previous_category?->label(), 'apres' => $change->category->label()],
                'salaire_brut_mensuel' => $change->gross_salary === null ? null : [
                    'avant' => $change->previous_gross_salary === null ? null : (float) $change->previous_gross_salary,
                    'apres' => (float) $change->gross_salary,
                ],
                'remarques' => $change->notes,
            ])->all(),
            'bulletins_de_paie' => \App\Models\Payslip::with('run')->where('user_id', $user->id)->get()->map(fn ($p) => [
                'mois' => $p->run->month->format('Y-m'), 'statut' => $p->run->status, 'brut' => $p->figures['gross'], 'net' => $p->figures['net'],
            ])->all(),
            'retraite_et_mutuelle' => $user->benefitMemberships()->with('plan')->get()->map(fn (BenefitMembership $m) => [
                'regime' => $m->plan->name, 'type' => $m->plan->kind->label(), 'numero_adherent' => $m->member_number, 'du' => $date($m->starts_on), 'au' => $date($m->ends_on),
            ])->all(),
            'prets_et_avances' => $user->loans()->with('payments')->get()->map(fn (Loan $loan) => [
                'type' => $loan->kind->label(), 'motif' => $loan->reason, 'montant' => (float) $loan->amount, 'verse_le' => $date($loan->granted_on), 'retenue_mensuelle' => (float) $loan->instalment,
                'reste_a_rembourser' => $loan->balance(),
                'remboursements' => $loan->payments->map(fn (LoanPayment $payment) => ['le' => $date($payment->paid_on), 'montant' => (float) $payment->amount])->all(),
            ])->all(),
            'equipes' => $user->workTeams()->with('team')->get()->map(fn (WorkTeamMember $m) => [
                'equipe' => $m->team->name, 'du' => $date($m->starts_on), 'au' => $date($m->ends_on),
            ])->all(),
            'changements_de_planning' => $user->shiftChanges()->get()->map(fn (ShiftChange $c) => [
                'jour' => $date($c->date), 'horaire' => $c->times() === null ? 'Repos' : $c->times()->name.' '.$c->times()->hours(), 'en_plus' => $c->extra, 'motif' => $c->reason,
            ])->all(),
            'pointages' => $user->attendanceRecords()->orderBy('date')->get()->map(fn ($r) => [
                'jour' => $date($r->date), 'arrivee' => $r->clock_in, 'depart' => $r->clock_out, 'corrige' => $r->source === 'correction',
            ])->all(),
            'demandes_de_conge' => $user->demandes()->orderBy('date_debut')->get()->map(fn (Demande $d) => [
                'type' => $d->type_conge->label(),
                'du' => $date($d->date_debut),
                'au' => $date($d->date_fin),
                'jours' => $d->nbr_jours,
                'etat' => $d->etat->value,
                'commentaire' => $d->comment,
                'motif_responsable' => $d->manager_comment,
            ])->all(),
            'notes_de_frais' => ExpenseReport::with(['items', 'payslip.run'])->where('user_id', $user->id)->oldest()->get()->map(fn (ExpenseReport $r) => [
                'intitule' => $r->title,
                'statut' => $r->summary()['status_label'],
                'motif_de_refus' => $r->refusal_reason,
                'depenses' => $r->items->map(fn (ExpenseItem $i) => [
                    'date' => $date($i->spent_on), 'categorie' => $i->category, 'description' => $i->description, 'montant' => $i->amount, 'montant_accepte' => $i->approved_amount,
                ])->all(),
            ])->all(),
            'formations' => collect(\App\Http\Controllers\TrainingController::history($user))->map(fn (array $t) => [
                'intitule' => $t['title'], 'du' => $t['starts_on'], 'au' => $t['ends_on'], 'statut' => $t['status_label'], 'heures_suivies' => $t['hours'],
            ])->all(),
            'competences' => collect(\App\Http\Controllers\TrainingController::skillsOf($user))->map(fn (array $s) => [
                'competence' => $s['name'], 'niveau' => $s['level_label'], 'evaluee_le' => $s['assessed_on'],
            ])->all(),
            'materiel' => $user->equipmentHandovers()->with('assignments.item')->get()->flatMap(fn (EquipmentHandover $h) => $h->assignments->map(fn (EquipmentAssignment $a) => [
                'materiel' => $a->item->label(), 'remis_le' => $date($h->handed_on), 'rendu_le' => $date($a->returned_on), 'etat_au_retour' => $a->condition_in?->label(),
            ]))->all(),
            'visites_medicales' => $user->medicalVisits()->get()->map(fn (MedicalVisit $v) => [
                'type' => $v->kind->label(), 'rendez_vous' => $date($v->planned_on), 'faite_le' => $date($v->done_on),
                'aptitude' => $v->result?->label(), 'amenagements' => $v->restrictions, 'prochaine' => $date($v->next_due_on),
            ])->all(),
            'accidents_du_travail' => $user->workAccidents()->get()->map(fn (WorkAccident $a) => [
                'type' => $a->kind->label(), 'le' => $a->occurred_at->format('Y-m-d H:i'), 'lieu' => $a->place, 'circonstances' => $a->circumstances, 'lesions' => $a->injuries,
                'declare_a_l_assureur_le' => $date($a->insurer_declared_on), 'arret_du' => $date($a->stop_from), 'arret_au' => $date($a->stop_to), 'gueri_ou_consolide_le' => $date($a->healed_on),
            ])->all(),
            'sanctions_disciplinaires' => $byHr ? $this->sanctions($user)->map(fn (DisciplinaryCase $c) => [
                'numero' => $c->number, 'sanction' => $c->sanctionLabel(), 'faits' => $c->facts, 'faits_du' => $date($c->facts_on),
                'motifs' => $c->grounds, 'decidee_le' => $date($c->decided_on), 'remise_le' => $date($c->notified_on), 'annulee_le' => $date($c->closed_on),
            ])->all() : [['information' => 'Communiquées sur demande au service RH.']],
            'attestations' => $user->attestations()->latest()->get()->map(fn (Attestation $a) => [
                'type' => $a->type->label(),
                'numero' => $a->number,
                'statut' => $a->status->label(),
                'motif' => $a->purpose,
                'demandee_le' => $date($a->created_at),
                'delivree_le' => $date($a->issued_at),
                'revoquee_le' => $date($a->revoked_at),
            ])->all(),
            'documents' => $user->documents()->get()->map(fn (EmployeeDocument $doc) => [
                'type' => $doc->category->label(),
                'intitule' => $doc->title,
                'fichier' => $doc->original_name,
                'expire_le' => $date($doc->expires_on),
            ])->all(),
            // Who in HR looked at or changed this person's data.
            'consultations' => PersonalDataAccess::with('actor:id,name')
                ->where('subject_id', $user->id)
                // A case under way is not announced by its log lines.
                ->when(! $byHr, fn ($query) => $query->whereNotIn('action', ['disciplinary', 'disciplinary_file']))
                ->latest('created_at')
                ->limit(500)
                ->get()
                ->map(fn (PersonalDataAccess $access) => [
                    'le' => $access->created_at->toIso8601String(),
                    'par' => $access->actor_id === null ? null : $access->actorName(),
                    'action' => PersonalDataAccess::ACTIONS[$access->action] ?? $access->action,
                    'detail' => $access->detail,
                ])->all(),
        ];
    }

    private function addFile(ZipArchive $zip, string $disk, string $path, string $name): void
    {
        if (Storage::disk($disk)->exists($path)) {
            $zip->addFromString($name, Storage::disk($disk)->get($path));
        }
    }
}
