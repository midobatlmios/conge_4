<?php

use App\Models\ApiKey;
use App\Models\ApprovalDelegation;
use App\Models\AttendanceCorrection;
use App\Models\Attestation;
use App\Models\BenefitMembership;
use App\Models\BenefitPlan;
use App\Models\Candidate;
use App\Models\CandidateInterview;
use App\Models\CareerChange;
use App\Models\Checklist;
use App\Models\ChecklistTask;
use App\Models\ChecklistTemplateItem;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\Department;
use App\Models\Departure;
use App\Models\DisciplinaryCase;
use App\Models\EmployeeDocument;
use App\Models\EmployeeDocumentVersion;
use App\Models\EmployeeImportRun;
use App\Models\EmploymentContract;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentHandover;
use App\Models\EquipmentItem;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\ExpenseReport;
use App\Models\Holiday;
use App\Models\HrFile;
use App\Models\Invoice;
use App\Models\JobOffer;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\MedicalVisit;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\ProcessingActivity;
use App\Models\Review;
use App\Models\ReviewCampaign;
use App\Models\ShiftChange;
use App\Models\Site;
use App\Models\Skill;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\WorkAccident;
use App\Models\WorkCycle;
use App\Models\WorkPeriod;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CallsApi;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/*
 * 8.22, safety audit: generated from the route list. Every route that takes a
 * record in its URL is called by company B's Administrateur (the widest
 * rights) with a record of company A: the answer must be 404 or 403, whatever
 * the method. The API (T7), where nobody is signed in, is called with a key of
 * company B. A new route with a record type not listed below fails here until a
 * company-A example is added.
 */

uses(RefreshDatabase::class, TwoCompanies::class, CallsApi::class);

/** @return array<class-string<Model>, Model> One record of each kind, in company A. */
function companyARecords(CompanyPeople $a): array
{
    $employee = $a->employee;
    $hr = $a->hr;
    $at = ['created_at' => now(), 'updated_at' => now()];
    $make = fn (string $class, array $attributes) => tap((new $class)->forceFill($attributes))->save();

    $demande = Demande::create(['user_id' => $employee->id, 'date_demande' => '2026-02-01', 'date_debut' => '2026-03-02', 'date_fin' => '2026-03-04', 'type_conge' => 'annuel', 'etat' => 'en attente']);
    $campaign = $make(ReviewCampaign::class, ['year' => 2026, 'status' => 'open']);
    $offer = JobOffer::create(['title' => 'Offre A', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now()]);
    $candidate = Candidate::create(['job_offer_id' => $offer->id, 'name' => 'Candidat A', 'email' => 'candidat@a.test', 'stage' => 'new']);
    $run = $make(PayrollRun::class, ['month' => '2026-06-01', 'status' => 'draft']);
    $expenses = ExpenseReport::create(['user_id' => $employee->id, 'title' => 'Frais A', 'status' => 'submitted', 'submitted_at' => now()]);
    $training = Training::create(['year' => 2026, 'title' => 'Formation A']);
    $checklist = Checklist::create(['user_id' => $employee->id, 'kind' => 'arrivee', 'reference_date' => '2026-06-01']);

    $case = DisciplinaryCase::create(['user_id' => $employee->id, 'sanction' => 'avertissement', 'facts_on' => '2026-06-01', 'noticed_on' => '2026-06-01', 'facts' => 'x']);
    $item = EquipmentItem::create(['kind' => 'badge', 'name' => 'Badge A']);
    $handover = EquipmentHandover::create(['user_id' => $employee->id, 'handed_on' => '2026-06-01']);

    $plan = BenefitPlan::create(['kind' => 'retraite', 'name' => 'CIMR A', 'base' => 'brut', 'employee_share' => 6, 'employer_share' => 7.8]);
    $loan = Loan::create(['user_id' => $employee->id, 'kind' => 'pret', 'amount' => 1000, 'instalment' => 100, 'granted_on' => '2026-06-01', 'first_month' => '2026-06-01']);

    $morning = WorkShift::create(['name' => 'Matin A', 'color' => 'sky', 'starts_at' => '06:00', 'ends_at' => '14:00']);
    $cycle = WorkCycle::create(['name' => 'Cycle A', 'weekly' => true, 'days' => [$morning->id, null, null, null, null, null, null]]);
    $team = WorkTeam::create(['name' => 'Équipe A']);

    $document = $make(EmployeeDocument::class, ['user_id' => $employee->id, 'category' => 'contrat', 'original_name' => 'a.pdf', 'path' => 'companies/1/employee-documents/a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);

    $records = [
        User::class => $employee,
        ApiKey::class => tap(new ApiKey(['name' => 'Logiciel A', 'purpose' => 'x', 'permissions' => ['employees'], 'expires_on' => today()->addYear()]))->issue(),
        Demande::class => $demande,
        DemandeDocument::class => $make(DemandeDocument::class, ['demande_id' => $demande->id, 'original_name' => 'a.pdf', 'path' => 'companies/1/documents/a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]),
        EmployeeDocument::class => $document,
        EmployeeDocumentVersion::class => $document->versions()->create(['version' => 1, 'original_name' => 'a0.pdf', 'path' => 'companies/1/employee-documents/a0.pdf', 'mime_type' => 'application/pdf', 'size' => 1]),
        ApprovalDelegation::class => ApprovalDelegation::create(['manager_id' => $hr->id, 'delegate_id' => $a->admin->id, 'starts_on' => '2026-06-15', 'ends_on' => '2026-06-26', 'created_by' => $hr->id]),
        AttendanceCorrection::class => $make(AttendanceCorrection::class, ['user_id' => $employee->id, 'date' => '2026-06-09', 'clock_in' => '08:30', 'reason' => 'x', 'status' => 'pending']),
        ReviewCampaign::class => $campaign,
        Review::class => $make(Review::class, ['review_campaign_id' => $campaign->id, 'user_id' => $employee->id, 'status' => 'self']),
        JobOffer::class => $offer,
        Candidate::class => $candidate,
        CandidateInterview::class => $make(CandidateInterview::class, ['candidate_id' => $candidate->id, 'scheduled_at' => '2026-12-15 10:00:00']),
        PayrollRun::class => $run,
        Payslip::class => $make(Payslip::class, ['payroll_run_id' => $run->id, 'user_id' => $employee->id, 'inputs' => [], 'figures' => []]),
        Attestation::class => Attestation::create(['user_id' => $employee->id, 'type' => 'travail', 'status' => 'demandee', 'requested_by' => $employee->id]),
        EmploymentContract::class => EmploymentContract::create(['user_id' => $employee->id, 'type' => 'cdi', 'start_date' => '2020-01-01']),
        CareerChange::class => $make(CareerChange::class, ['user_id' => $employee->id, 'kind' => 'promotion', 'effective_date' => '2026-06-01', ...$at]),
        Holiday::class => Holiday::create(['name' => 'Fête A', 'date' => '2026-06-10', 'recurring' => false]),
        Site::class => Site::create(['name' => 'Site A']),
        Department::class => Department::create(['name' => 'Département A']),
        Checklist::class => $checklist,
        ChecklistTask::class => ChecklistTask::create(['checklist_id' => $checklist->id, 'title' => 'Tâche A', 'owner' => 'rh', 'due_on' => '2026-06-01']),
        ChecklistTemplateItem::class => ChecklistTemplateItem::create(['kind' => 'arrivee', 'title' => 'Modèle A', 'owner' => 'rh', 'due_days' => 0]),
        Departure::class => Departure::create(['user_id' => $employee->id, 'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => '2026-06-30']),
        DisciplinaryCase::class => $case,
        HrFile::class => $case->files()->create(['original_name' => 'a.pdf', 'path' => 'companies/1/hr-files/a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]),
        EmployeeImportRun::class => EmployeeImportRun::create(['user_id' => $hr->id, 'file_name' => 'a.xlsx', 'file_hash' => str_repeat('a', 64), 'read_count' => 1, 'created_count' => 0, 'updated_count' => 0, 'unchanged_count' => 0, 'rejected_count' => 1, 'rejects_path' => 'companies/1/imports/rejets/a.xlsx']),
        EquipmentItem::class => $item,
        EquipmentHandover::class => $handover,
        EquipmentAssignment::class => $handover->assignments()->create(['equipment_item_id' => $item->id, 'condition_out' => 'bon']),
        MedicalVisit::class => MedicalVisit::create(['user_id' => $employee->id, 'kind' => 'periodique', 'planned_on' => '2026-06-01']),
        WorkAccident::class => WorkAccident::create(['user_id' => $employee->id, 'kind' => 'travail', 'occurred_at' => '2026-06-01 09:00', 'place' => 'A', 'circumstances' => 'x', 'reported_on' => '2026-06-01']),
        BenefitPlan::class => $plan,
        BenefitMembership::class => $plan->memberships()->create(['user_id' => $employee->id, 'starts_on' => '2026-01-01']),
        Loan::class => $loan,
        ProcessingActivity::class => ProcessingActivity::register()->first(),
        LoanPayment::class => $loan->payments()->create(['amount' => 100, 'paid_on' => '2026-06-01']),
        WorkShift::class => $morning,
        WorkCycle::class => $cycle,
        WorkTeam::class => $team,
        WorkTeamMember::class => $team->members()->create(['user_id' => $employee->id, 'starts_on' => '2026-06-01']),
        WorkPeriod::class => $cycle->assign($team, '2026-06-01'),
        ShiftChange::class => ShiftChange::create(['user_id' => $employee->id, 'date' => '2026-06-02', 'shift' => null]),
        ExpenseReport::class => $expenses,
        ExpenseItem::class => $expenses->items()->create(['category' => 'Repas', 'spent_on' => '2026-06-01', 'amount' => 10, 'approved_amount' => 10, 'receipt_path' => 'companies/1/expenses/a.pdf', 'receipt_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]),
        ExpenseCategory::class => ExpenseCategory::create(['name' => 'Catégorie A']),
        Skill::class => Skill::create(['name' => 'Compétence A']),
        Training::class => $training,
        TrainingSession::class => $training->sessions()->create(['starts_on' => '2026-06-01', 'ends_on' => '2026-06-02', 'hours' => 12]),
        Invoice::class => Invoice::create(['kind' => 'month', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'employees' => 3, 'unit_price' => 50, 'months' => 1, 'amount' => 150, 'company_name' => 'A', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-16']),
    ];

    foreach ($records as $class => $record) {
        expect($record->company_id)->toBe($a->company->id, "{$class} fixture is not in company A");
    }

    return $records;
}

test('company B\'s Administrateur gets 404 or 403 on every route given a company-A record', function () {
    Storage::fake('uploads');
    $records = app(CurrentCompany::class)->run($this->a->company, fn () => companyARecords($this->a));

    $checked = 0;
    $leaks = [];
    $missing = [];
    $this->actingAs($this->b->admin);
    $key = ['HTTP_AUTHORIZATION' => 'Bearer '.$this->apiKey($this->b->company)];

    foreach (Route::getRoutes() as $route) {
        /** @var RoutingRoute $route */
        // The platform administration (admin.{domain}) works across companies on
        // purpose, for platform admins only: PlatformAdminTest, PlatformCompany*Test.
        if (str_starts_with((string) $route->getName(), 'platform.')) {
            continue;
        }

        $bound = collect($route->signatureParameters(['subClass' => Model::class]))
            ->mapWithKeys(fn (ReflectionParameter $p) => [$p->getName() => $p->getType()?->getName()]);
        if ($bound->isEmpty()) {
            continue;
        }

        $parameters = [];
        foreach ($route->parameterNames() as $name) {
            $class = $bound[$name] ?? null;
            if ($class === null) {
                continue 2; // a plain string parameter (token, slug): covered by the module's own tests
            }
            if (! isset($records[$class])) {
                $missing[] = "{$route->uri()} needs a company-A {$class}";

                continue 2;
            }
            $parameters[$name] = $records[$class]->getKey();
        }

        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
        $url = url(strtr('/'.$route->uri(), collect($parameters)->mapWithKeys(fn ($id, $name) => ['{'.$name.'}' => $id])->all()));
        $status = $this->call($method, $url, server: str_starts_with((string) $route->getName(), 'api.') ? $key : [])->getStatusCode();
        $checked++;

        if (! in_array($status, [403, 404], true)) {
            $leaks[] = "{$method} {$route->uri()} → {$status}";
        }
    }

    expect($missing)->toBe([], 'Routes with a record type this audit has no company-A example of')
        ->and($leaks)->toBe([], 'Routes company B can reach with company A\'s records')
        ->and($checked)->toBeGreaterThan(40);
});

test('uploaded files are never served straight from the disk', function () {
    Storage::disk('uploads')->put('companies/1/documents/secret.pdf', 'x');

    $this->actingAs($this->b->admin)->get('/storage/companies/1/documents/secret.pdf')->assertNotFound();
    expect(config('filesystems.disks.local.serve'))->toBeFalse();
});
