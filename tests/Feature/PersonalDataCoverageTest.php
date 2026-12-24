<?php

use App\Enums\Role;
use App\Models\ApprovalDelegation;
use App\Models\AttendanceCorrection;
use App\Models\Attestation;
use App\Models\BenefitPlan;
use App\Models\Candidate;
use App\Models\CandidateInterview;
use App\Models\CareerChange;
use App\Models\Checklist;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\Departure;
use App\Models\DisciplinaryCase;
use App\Models\EmployeeDocument;
use App\Models\EmploymentContract;
use App\Models\EquipmentHandover;
use App\Models\EquipmentItem;
use App\Models\ExpenseReport;
use App\Models\JobOffer;
use App\Models\Loan;
use App\Models\MedicalVisit;
use App\Models\Objective;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PersonalDataAccess;
use App\Models\Review;
use App\Models\ReviewCampaign;
use App\Models\ShiftChange;
use App\Models\Skill;
use App\Models\Training;
use App\Models\User;
use App\Models\WorkAccident;
use App\Models\WorkTeam;
use App\Services\DataRetention;
use App\Services\PersonalDataExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Law 09-08 (T4): nothing held about an employee may be missing from the
 * export of their data, or still name them once they are anonymized.
 *
 * A new table about people fails the first test: add it to PERSON_TABLES, to
 * PersonalDataExport, to DataRetention::anonymize() (and ANONYMIZED_VERSION),
 * and to everythingAbout() below.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    Storage::fake(Candidate::DISK);
});

/** Columns that say who did something for someone else: the account they point to is what gets renamed. */
const ACTORS = [
    'created_by', 'updated_by', 'decided_by', 'revoked_by', 'requested_by', 'handled_by', 'done_by', 'started_by', 'valide_par', 'settlement_locked_by',
    'uploaded_by', 'assessed_by', 'returned_to', 'handed_by', 'manager_decided_by', 'recorded_by', 'locked_by', 'prepared_by', 'reviewed_by', 'closed_by',
    'interviewer_id', 'hiring_manager_id', 'owner_user_id',
];

/** Table => its section in the export (PersonalDataExport::data()), or why it is not there. */
const PERSON_TABLES = [
    'approval_delegations' => 'delegations',
    'attendance_corrections' => 'corrections_de_pointage',
    'attendance_records' => 'pointages',
    'attestations' => 'attestations',
    'benefit_memberships' => 'retraite_et_mutuelle',
    'candidate_interviews' => 'candidature',
    'candidate_stage_changes' => '— steps of the application, only counted in statistics',
    'candidates' => 'candidature',
    'career_changes' => 'evolution_de_carriere',
    'checklist_tasks' => 'arrivee_et_depart',
    'checklists' => 'arrivee_et_depart',
    'demande_documents' => 'demandes_de_conge',
    'demande_events' => '— who changed the leave request; the request itself is there',
    'demandes' => 'demandes_de_conge',
    'departures' => 'depart',
    'disciplinary_cases' => 'sanctions_disciplinaires',
    'employee_document_versions' => 'documents',
    'employee_documents' => 'documents',
    'employee_import_runs' => '— files HR imported: counts only',
    'employee_profiles' => 'donnees_personnelles',
    'employee_skills' => 'competences',
    'employment_contracts' => 'contrats',
    'equipment_assignments' => 'materiel',
    'equipment_handovers' => 'materiel',
    'expense_items' => 'notes_de_frais',
    'expense_reports' => 'notes_de_frais',
    'hr_files' => '— files, in documents/',
    'invitation_tokens' => '— a one-time link, deleted when used',
    'loan_payments' => 'prets_et_avances',
    'loans' => 'prets_et_avances',
    'medical_visits' => 'visites_medicales',
    'notifications' => '— copies of what the other sections say',
    'objectives' => 'objectifs',
    'password_reset_tokens' => '— a one-time link',
    'payslips' => 'bulletins_de_paie',
    'personal_data_accesses' => 'consultations',
    'privacy_acceptances' => 'notices_acceptees',
    'reminder_logs' => '— that an e-mail was sent, and when',
    'reviews' => 'entretiens_annuels',
    'sessions' => '— technical, short-lived',
    'shift_changes' => 'equipes',
    'training_participants' => 'formations',
    'users' => 'compte',
    'work_accidents' => 'accidents_du_travail',
    'work_team_members' => 'equipes',
];

/** @return list<string> Tables about a person, read from the schema. */
function tablesAboutPeople(): array
{
    $tables = array_diff(array_column(Schema::getTables(), 'name'), ['platform_admins']);
    $people = [];
    foreach ($tables as $table) {
        $linked = collect(Schema::getForeignKeys($table))->where('foreign_table', 'users')->flatMap(fn ($key) => $key['columns']);
        // Without a foreign key: notifications, sessions, files, tokens, the access log.
        $named = array_intersect(Schema::getColumnListing($table), ['user_id', 'employee_id', 'subject_id', 'notifiable_id', 'attachable_id', 'email']);
        if ($linked->merge($named)->diff(ACTORS)->isNotEmpty()) {
            $people[] = $table;
        }
    }
    // Rows of theirs (the tasks of a checklist). An account's own links are the lines above.
    foreach ($tables as $table) {
        $parents = collect(Schema::getForeignKeys($table))->pluck('foreign_table')->intersect(array_diff($people, ['users']));
        if ($parents->isNotEmpty() && ! in_array($table, $people, true)) {
            $people[] = $table;
        }
    }
    sort($people);

    return array_values(array_diff($people, ['company_settings']));
}

/** One employee with a row in every table of PERSON_TABLES, each free text naming them. */
function everythingAbout(User $person, User $hr): void
{
    $said = 'Dit par Zineb Marqueur (ZM998877)';
    $file = function (string $path, string $disk = 'uploads'): array {
        Storage::disk($disk)->put($path, 'Zineb Marqueur');

        return ['original_name' => 'Zineb Marqueur.pdf', 'path' => $path, 'mime_type' => 'application/pdf', 'size' => 14];
    };
    $make = fn (string $class, array $attributes) => tap((new $class)->forceFill($attributes))->save();
    $mine = ['user_id' => $person->id];

    $person->profile()->create(['cin' => 'ZM998877', 'cnss_number' => '987654321', 'address' => $said, 'personal_email' => 'zineb@perso.test', 'rib' => '011780000012345678901234', 'emergency_contact_name' => $said]);
    $make(EmployeeDocument::class, [...$mine, 'category' => 'contrat', 'title' => $said, 'tags' => ['Marqueuse'], ...$file('a/doc.pdf')])
        ->replaceFile([...$file('a/doc-2.pdf'), 'uploaded_by' => $hr->id, 'document_date' => '2011-01-01', 'expires_on' => null]);
    $make(EmploymentContract::class, [...$mine, 'type' => 'cdi', 'start_date' => '2010-01-01', 'job_title' => 'Marqueuse', 'notes' => $said, 'gross_salary' => '12345']);
    $make(CareerChange::class, [...$mine, 'kind' => 'promotion', 'effective_date' => '2011-01-01', 'job_title' => 'Marqueuse', 'notes' => $said]);
    $make(Attestation::class, [...$mine, 'type' => 'travail', 'status' => 'demandee', 'purpose' => $said, 'snapshot' => ['employee' => ['name' => 'Zineb Marqueur']]]);

    $leave = Demande::create([...$mine, 'date_demande' => '2012-02-01', 'date_debut' => '2012-03-05', 'date_fin' => '2012-03-06', 'type_conge' => 'annuel', 'etat' => 'acceptée', 'comment' => $said]);
    $leave->update(['comment' => $said.' !']); // its history keeps the old text
    $make(DemandeDocument::class, ['demande_id' => $leave->id, ...$file('a/leave.pdf')]);
    $make(ApprovalDelegation::class, ['manager_id' => $person->id, 'delegate_id' => $hr->id, 'starts_on' => '2012-01-01', 'ends_on' => '2012-01-02']);
    DB::table('attendance_records')->insert(['company_id' => $person->company_id, ...$mine, 'date' => '2012-01-03', 'clock_in' => '08:30', 'source' => 'web']);
    $make(AttendanceCorrection::class, [...$mine, 'date' => '2012-01-03', 'clock_in' => '08:30', 'reason' => $said, 'status' => 'refused', 'refusal_reason' => $said]);
    $make(ShiftChange::class, [...$mine, 'date' => '2012-01-04', 'shift' => null, 'reason' => $said]);
    DB::table('work_team_members')->insert(['company_id' => $person->company_id, ...$mine, 'work_team_id' => WorkTeam::create(['name' => 'Matin'])->id, 'starts_on' => '2012-01-01']);

    $run = $make(PayrollRun::class, ['month' => '2012-06-01', 'status' => 'locked']);
    $slip = $make(Payslip::class, [...$mine, 'payroll_run_id' => $run->id,
        'inputs' => ['bonuses' => [['label' => $said, 'amount' => 100]], 'benefits' => [['label' => 'CIMR', 'number' => 'ADH-555-ZM']]],
        'figures' => ['gross' => 10000, 'net' => 8000, 'bonuses' => [['label' => $said, 'amount' => 100]], 'employee' => ['name' => 'Zineb Marqueur', 'matricule' => 'MAT-ZM-1', 'job_title' => 'Marqueuse', 'department' => 'Ventes', 'hire_date' => '2010-01-01', 'cin' => 'ZM998877', 'cnss_number' => '987654321']],
    ]);
    $report = $make(ExpenseReport::class, [...$mine, 'title' => $said, 'status' => 'approved', 'payslip_id' => $slip->id]);
    $receipt = $file('a/receipt.pdf');
    DB::table('expense_items')->insert(['company_id' => $person->company_id, 'expense_report_id' => $report->id, 'category' => 'Repas', 'spent_on' => '2012-05-01', 'description' => $said, 'amount' => 10, 'approved_amount' => 10, 'receipt_path' => $receipt['path'], 'receipt_name' => $receipt['original_name'], 'mime_type' => 'application/pdf', 'size' => 14]);
    $loan = $make(Loan::class, [...$mine, 'kind' => 'pret', 'reason' => $said, 'amount' => 1000, 'instalment' => 100, 'granted_on' => '2012-06-01', 'first_month' => '2012-06-01']);
    $loan->payments()->create(['amount' => 100, 'paid_on' => '2012-07-01', 'note' => $said]);
    $plan = BenefitPlan::create(['kind' => 'retraite', 'name' => 'CIMR', 'base' => 'brut', 'employee_share' => 6, 'employer_share' => 7.8]);
    $plan->memberships()->create([...$mine, 'starts_on' => '2012-01-01', 'member_number' => 'ADH-555-ZM']);

    $campaign = $make(ReviewCampaign::class, ['year' => 2012, 'status' => 'closed']);
    $make(Review::class, [...$mine, 'review_campaign_id' => $campaign->id, 'status' => 'closed', 'overall_rating' => 'atteint', ...array_fill_keys(['self_assessment', 'self_wishes', 'manager_feedback', 'strengths', 'improvements', 'training_needs', 'employee_comment', 'recommendation_reason'], $said), 'recommendation' => 'promotion', 'recommended_job_title' => 'Marqueuse', 'recommended_salary' => 14000]);
    $make(Objective::class, [...$mine, 'year' => 2012, 'title' => $said, 'target' => $said, 'weight' => 100, 'rating_comment' => $said]);
    $skill = Skill::create(['name' => 'Excel']);
    DB::table('employee_skills')->insert(['company_id' => $person->company_id, ...$mine, 'skill_id' => $skill->id, 'level' => 2, 'assessed_on' => '2012-01-01']);
    $session = Training::create(['year' => 2012, 'title' => 'Excel'])->sessions()->create(['starts_on' => '2012-02-01', 'ends_on' => '2012-02-02', 'hours' => 12, 'cost' => 0, 'status' => 'realisee']);
    DB::table('training_participants')->insert(['company_id' => $person->company_id, ...$mine, 'training_session_id' => $session->id, 'status' => 'present']);

    $checklist = Checklist::create([...$mine, 'kind' => 'depart', 'reference_date' => '2012-12-31']);
    $checklist->tasks()->create(['title' => $said, 'owner' => 'rh', 'due_on' => '2012-12-31']);
    $make(Departure::class, [...$mine, 'reason' => 'demission', 'notified_on' => '2012-11-30', 'last_day' => '2012-12-31', 'notes' => $said, 'settlement' => ['lines' => [['label' => $said, 'amount' => 1]]]]);

    $case = DisciplinaryCase::create([...$mine, 'sanction' => 'avertissement', 'facts_on' => '2012-06-01', 'noticed_on' => '2012-06-01', 'facts' => $said, 'decided_on' => '2012-06-05', 'notified_on' => '2012-06-06', 'grounds' => $said]);
    MedicalVisit::create([...$mine, 'kind' => 'periodique', 'planned_on' => '2012-06-01', 'restrictions' => $said]);
    WorkAccident::create([...$mine, 'kind' => 'travail', 'occurred_at' => '2012-06-01 09:00', 'place' => 'Dépôt', 'circumstances' => $said, 'injuries' => $said, 'reported_on' => '2012-06-01']);
    $case->files()->create($file('a/case.pdf'));
    $handover = EquipmentHandover::create([...$mine, 'handed_on' => '2012-06-01', 'notes' => $said]);
    $handover->files()->create($file('a/handover.pdf'));
    $handover->assignments()->create(['equipment_item_id' => EquipmentItem::create(['kind' => 'badge', 'name' => 'Badge 1'])->id, 'condition_out' => 'bon', 'return_notes' => $said]);

    $offer = JobOffer::create(['title' => 'Vendeuse', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'closed']);
    $cv = $file('a/cv.pdf', Candidate::DISK);
    $candidate = $make(Candidate::class, ['job_offer_id' => $offer->id, 'name' => 'Zineb Marqueur', 'email' => 'zineb@perso.test', 'message' => $said, 'stage' => 'hired', 'hired_user_id' => $person->id, 'cv_path' => $cv['path'], 'cv_original_name' => 'Zineb Marqueur.pdf']);
    $make(CandidateInterview::class, ['candidate_id' => $candidate->id, 'scheduled_at' => '2009-12-15 10:00', 'comment' => $said]);
    DB::table('candidate_stage_changes')->insertOrIgnore(['company_id' => $person->company_id, 'candidate_id' => $candidate->id, 'to_stage' => 'hired', 'changed_at' => now()]);

    DB::table('reminder_logs')->insert(['company_id' => $person->company_id, ...$mine, 'type' => 'x', 'sent_on' => '2012-01-01']);
    DB::table('employee_import_runs')->insert(['company_id' => $person->company_id, ...$mine, 'file_name' => 'a.xlsx', 'file_hash' => 'x', 'read_count' => 1, 'created_count' => 0, 'updated_count' => 0, 'unchanged_count' => 0, 'rejected_count' => 0]);
    foreach ([$person, $hr] as $reader) {
        DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => User::class, 'notifiable_id' => $reader->id, 'data' => json_encode(['title' => 'Demande de Zineb Marqueur']), 'created_at' => '2012-02-01']);
    }
    DB::table('sessions')->insert(['id' => 'abc', ...$mine, 'payload' => 'x', 'last_activity' => 1]);
    DB::table('password_reset_tokens')->insert(['email' => $person->email, 'token' => 'x']);
    DB::table('invitation_tokens')->insert(['email' => $person->email, 'token' => 'x']);
    PersonalDataAccess::record($hr, $person, 'view');
}

function zineb(): User
{
    return User::factory()->create(['name' => 'Zineb Marqueur', 'email' => 'zineb.marqueur@societe.test', 'role' => Role::User, 'matricule' => 'MAT-ZM-1', 'job_title' => 'Marqueuse', 'calendar_token' => 'jeton-zm', 'deactivated_at' => now()->subYears(11)]);
}

/** @return list<string> "table.column" (or file) still holding one of $words, encrypted columns included. */
function whereIs(array $words): array
{
    $found = [];
    foreach (array_column(Schema::getTables(), 'name') as $table) {
        foreach (DB::table($table)->get() as $row) {
            foreach ((array) $row as $column => $value) {
                if (! is_string($value)) {
                    continue;
                }
                $text = str_starts_with($value, 'eyJpdiI') ? Crypt::decryptString($value) : $value;
                if (Str::contains($text, $words, ignoreCase: true)) {
                    $found[] = "{$table}.{$column}";
                }
            }
        }
    }
    foreach (['uploads', Candidate::DISK] as $disk) {
        foreach (Storage::disk($disk)->allFiles() as $path) {
            if (Str::contains((string) Storage::disk($disk)->get($path), $words, ignoreCase: true)) {
                $found[] = "{$disk}:{$path}";
            }
        }
    }

    return array_values(array_unique($found));
}

const ZINEB = ['Zineb', 'Marqueu', 'ZM998877', '987654321', 'MAT-ZM-1', 'ADH-555-ZM', '011780000012345678901234', 'jeton-zm'];

test('no table about people is forgotten: exported, or explained', function () {
    expect(tablesAboutPeople())->toBe(array_keys(PERSON_TABLES));

    $sections = array_keys(app(PersonalDataExport::class)->data(User::factory()->create(), byHr: true));
    $named = array_filter(PERSON_TABLES, fn (string $section) => ! str_starts_with($section, '—'));
    expect(array_values(array_diff($named, $sections)))->toBe([]);
});

test('the test person has a row in every one of these tables, so the next tests check them all', function () {
    $hr = User::factory()->create(['role' => Role::Hr]);
    everythingAbout(zineb(), $hr);

    $empty = array_filter(array_keys(PERSON_TABLES), fn (string $table) => DB::table($table)->doesntExist());
    expect(array_values($empty))->toBe([]);
});

test('the export holds every section, and only HR\'s has HR\'s own notes', function () {
    $hr = User::factory()->create(['role' => Role::Hr]);
    $person = zineb();
    everythingAbout($person, $hr);

    $byHr = app(PersonalDataExport::class)->data($person, byHr: true);
    foreach (array_unique(array_filter(PERSON_TABLES, fn (string $section) => ! str_starts_with($section, '—'))) as $section) {
        expect($byHr[$section])->not->toBeEmpty("Section {$section} is empty");
    }

    // Their own copy: no proposal, no interviewer's comment, no unfinished settlement.
    $own = app(PersonalDataExport::class)->data($person);
    expect($own['entretiens_annuels'][0])->not->toHaveKey('salaire_propose')
        ->and($own['candidature'][0])->not->toHaveKey('entretiens')
        ->and($own['depart'][0]['solde_de_tout_compte'])->toBeNull()
        ->and($own['depart'][0])->not->toHaveKey('remarques')
        ->and($own['bulletins_de_paie'][0]['detail']['net'])->toEqual(8000);

    // What is still under way is not in it.
    PayrollRun::query()->update(['status' => 'draft']);
    Review::query()->update(['status' => 'manager']);
    $own = app(PersonalDataExport::class)->data($person->fresh());
    expect($own['bulletins_de_paie'])->toBe([])->and($own['entretiens_annuels'])->toBe([]);

    $zip = new ZipArchive;
    $zip->open($path = app(PersonalDataExport::class)->zip($person, byHr: true));
    expect($zip->getFromName('resume.pdf'))->toStartWith('%PDF')
        ->and(collect(range(0, $zip->numFiles - 1))->contains(fn (int $i) => str_starts_with((string) $zip->getNameIndex($i), 'documents/candidature/')))->toBeTrue();
    $zip->close();
    unlink($path);
});

test('nothing left behind: once anonymized, no text or file names the person, and the amounts stay', function () {
    $hr = User::factory()->create(['role' => Role::Hr, 'name' => 'Nadia Rahmouni']);
    $person = zineb();
    everythingAbout($person, $hr);
    expect(whereIs(ZINEB))->not->toBeEmpty();

    app(DataRetention::class)->apply($hr);

    expect(whereIs(ZINEB))->toBe([]);

    $slip = Payslip::sole();
    expect($slip->figures['net'])->toEqual(8000)
        ->and($slip->figures['employee']['name'])->toBe("Ancien employé n° {$person->id}")
        ->and($slip->figures['employee']['department'])->toBe('Ventes')
        ->and(Demande::count())->toBe(1)
        ->and(Loan::sole()->payments()->count())->toBe(1)
        ->and(Review::sole()->overall_rating)->not->toBeNull()
        ->and($person->fresh()->anonymized_version)->toBe(DataRetention::ANONYMIZED_VERSION);

    // Done: not due again.
    expect(collect(app(DataRetention::class)->due())->map->count()->sum())->toBe(0);
});

test('someone anonymized by an older version is listed again, and cleaned only once confirmed', function () {
    $hr = User::factory()->create(['role' => Role::Hr]);
    $person = zineb();
    everythingAbout($person, $hr);
    $when = now()->subMonths(3)->startOfSecond();
    $person->forceFill(['name' => "Ancien employé n° {$person->id}", 'email' => "ancien-{$person->id}@anonymise.invalid", 'matricule' => null, 'job_title' => null, 'anonymized_at' => $when, 'anonymized_version' => 0])->save();
    DB::table('password_reset_tokens')->delete();
    DB::table('invitation_tokens')->delete();

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/admin/privacy')
        ->assertInertia(fn ($page) => $page->where('due.anonymize.0.again', true));
    expect(Payslip::sole()->figures['employee']['name'])->toBe('Zineb Marqueur');

    app(DataRetention::class)->apply($hr);

    expect(whereIs(ZINEB))->toBe([])
        ->and($person->fresh()->anonymized_at->equalTo($when))->toBeTrue();
});

test('a payslip of someone anonymized still opens, without a hire date', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $person = User::factory()->create(['deactivated_at' => now()->subYears(11)]);
    $run = tap((new PayrollRun)->forceFill(['month' => '2012-06-01', 'status' => 'locked']))->save();
    $figures = app(App\Services\PayslipCalculator::class);
    $person->contracts()->create(['type' => 'cdi', 'start_date' => '2010-01-01', 'gross_salary' => '9000']);
    $person->forceFill(['hire_date' => '2010-01-01', 'deactivated_at' => null])->save();
    $inputs = $figures->inputs($person->fresh(), Illuminate\Support\Carbon::parse('2012-06-01'));
    $slip = tap((new Payslip)->forceFill(['payroll_run_id' => $run->id, 'user_id' => $person->id, 'inputs' => $inputs, 'figures' => [...$figures->compute($inputs, Illuminate\Support\Carbon::parse('2012-06-01')), 'employee' => ['name' => $person->name, 'matricule' => 'M1', 'job_title' => 'Chef', 'department' => null, 'hire_date' => '2010-01-01', 'cin' => 'A1', 'cnss_number' => '1', 'category' => null]]]))->save();
    $person->forceFill(['deactivated_at' => now()->subYears(11)])->save();

    app(DataRetention::class)->apply($admin);

    $html = view('pdf.payslip', ['p' => $slip->fresh()->figures, 'month' => $run->month, 'company' => App\Models\CompanySetting::current(), 'logo' => null])->render();
    expect($html)->toContain("Ancien employé n° {$person->id}")->not->toContain(now()->format('d/m/Y'));
});
