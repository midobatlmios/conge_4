<?php

use App\Enums\Role;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\DisciplinaryCase;
use App\Models\EmploymentContract;
use App\Models\HrFile;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\HrTodo;
use App\Services\PayslipCalculator;
use App\Services\PersonalDataExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.5: disciplinary cases, their legal steps, who sees them, and the unpaid days of a suspension. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00'); // a Monday
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Karim Alaoui', 'hire_date' => '2020-01-01']);
});

function openCase(User $by, User $employee, array $data = []): DisciplinaryCase
{
    test()->actingAs($by)->post('/admin/disciplinaire', [
        'user_id' => $employee->id, 'sanction' => 'avertissement', 'facts_on' => '2026-06-10', 'noticed_on' => '2026-06-11', 'facts' => 'Retards répétés.', ...$data,
    ])->assertSessionHasNoErrors();

    return DisciplinaryCase::latest('id')->firstOrFail();
}

/** A sanction already given to the employee. */
function givenSanction(User $employee, string $sanction, string $on, array $data = []): DisciplinaryCase
{
    $case = new DisciplinaryCase(['user_id' => $employee->id, 'sanction' => $sanction, 'facts_on' => $on, 'noticed_on' => $on, 'facts' => 'x', 'decided_on' => $on, 'notified_on' => $on, 'grounds' => 'x', ...$data]);
    $case->refreshRank();
    $case->save();

    return $case;
}

function companyReady(): void
{
    CompanySetting::current()->fill([
        'name' => 'Atlas', 'address' => '1 rue A', 'city' => 'Casablanca', 'ice' => '001234567000012', 'cnss_number' => '1234567',
        'signatory_name' => 'Nadia B.', 'signatory_title' => 'DRH',
    ])->save();
}

test('a warning goes from the facts to the decision given to the employee, without a hearing', function () {
    $case = openCase($this->hr, $this->employee);
    expect($case->number)->toBe('DISC-2026-001')
        ->and($case->needsHearing())->toBeFalse()
        ->and($case->state()[0])->toBe('open');

    $this->put("/admin/disciplinaire/{$case->id}/decision", ['decided_on' => '2026-06-15', 'grounds' => 'Trois retards sans motif.'])->assertSessionHasNoErrors();
    expect($case->fresh()->nextDeadline())->toBe(['label' => 'Remettre la décision', 'due_on' => '2026-06-17', 'overdue' => false]);

    $this->put("/admin/disciplinaire/{$case->id}/remise", ['notified_on' => '2026-06-15', 'notified_by' => 'main'])->assertSessionHasNoErrors();
    expect($case->fresh()->state()[0])->toBe('notified')
        ->and($case->fresh()->warnings())->toBe([]);

    // The employee has it: nothing changes any more, and it cannot be erased.
    $this->put("/admin/disciplinaire/{$case->id}/decision", ['decided_on' => '2026-06-15', 'grounds' => 'Autre'])->assertSessionHasErrors('case');
    $this->delete("/admin/disciplinaire/{$case->id}")->assertSessionHasErrors('case');
    expect(openCase($this->hr, $this->employee)->number)->toBe('DISC-2026-002');
});

test('a suspension is refused without the hearing of article 62, and beyond 8 days', function () {
    $case = openCase($this->hr, $this->employee, ['sanction' => 'mise_a_pied']);
    $decision = ['decided_on' => '2026-06-15', 'grounds' => 'Insultes.', 'suspension_from' => '2026-06-22', 'suspension_days' => 3];

    expect($case->nextDeadline())->toBe(['label' => "Entendre l'employé", 'due_on' => '2026-06-19', 'overdue' => false]);
    $this->put("/admin/disciplinaire/{$case->id}/decision", $decision)->assertSessionHasErrors('decided_on');

    $this->put("/admin/disciplinaire/{$case->id}/entretien", ['hearing_outcome' => 'tenu', 'hearing_held_on' => '2026-06-15'])->assertSessionHasErrors('minutes');
    $this->put("/admin/disciplinaire/{$case->id}/entretien", ['hearing_outcome' => 'tenu', 'hearing_held_on' => '2026-06-15', 'minutes' => 'Il reconnaît les faits.', 'staff_representative' => 'Omar T.'])->assertSessionHasNoErrors();

    $this->put("/admin/disciplinaire/{$case->id}/decision", ['suspension_days' => 9] + $decision)->assertSessionHasErrors('suspension_days');
    $this->put("/admin/disciplinaire/{$case->id}/decision", ['suspension_days' => 8] + $decision)->assertSessionHasNoErrors();
    expect($case->fresh()->suspension_to->toDateString())->toBe('2026-06-29')
        ->and($case->fresh()->suspensionDays())->toBe(8);
});

test('a suspension cannot fall on accepted leave', function () {
    $case = openCase($this->hr, $this->employee, ['sanction' => 'mise_a_pied']);
    $case->update(['hearing_outcome' => 'tenu', 'hearing_held_on' => '2026-06-15', 'minutes' => 'x']);
    Demande::create(['user_id' => $this->employee->id, 'date_demande' => '2026-06-01', 'date_debut' => '2026-06-24', 'date_fin' => '2026-06-26', 'type_conge' => 'annuel', 'etat' => 'acceptée']);

    $this->put("/admin/disciplinaire/{$case->id}/decision", ['decided_on' => '2026-06-15', 'grounds' => 'x', 'suspension_from' => '2026-06-22', 'suspension_days' => 3])
        ->assertSessionHasErrors('suspension_from');
});

test('the second reprimand within a year needs a hearing; an old or cancelled one does not count', function () {
    givenSanction($this->employee, 'blame', '2025-05-01'); // more than a year ago
    $cancelled = givenSanction($this->employee, 'blame', '2026-02-01', ['closed_on' => '2026-02-10', 'closed_reason' => 'Erreur']);

    $first = openCase($this->hr, $this->employee, ['sanction' => 'blame']);
    expect($first->reprimand_rank)->toBe(1)->and($first->needsHearing())->toBeFalse();
    $first->delete();

    $cancelled->update(['closed_on' => null]);
    $second = openCase($this->hr, $this->employee, ['sanction' => 'blame']);
    expect($second->reprimand_rank)->toBe(2)
        ->and($second->sanctionLabel())->toBe('Blâme (2e)')
        ->and($second->needsHearing())->toBeTrue();
});

test('missed deadlines are recorded as they happened and shown', function () {
    $case = openCase($this->hr, $this->employee, ['sanction' => 'mise_a_pied', 'facts_on' => '2026-06-01', 'noticed_on' => '2026-06-01']);
    $case->update(['hearing_outcome' => 'absent', 'hearing_held_on' => '2026-06-12', 'decided_on' => '2026-06-12', 'suspension_from' => '2026-06-22', 'suspension_to' => '2026-06-22', 'notified_on' => '2026-06-15']);

    expect($case->warnings())->toHaveCount(3)
        ->and($case->warnings()[0])->toContain('09/06/2026')
        ->and($case->warnings()[1])->toContain("l'inspecteur du travail")
        ->and($case->warnings()[2])->toContain('48 heures');
});

test('only Admin and RH see a case: not the employee, their manager, Paie, or RH about another RH', function () {
    $manager = User::factory()->create(['role' => Role::User]);
    $this->employee->update(['manager_id' => $manager->id]);
    $payroll = User::factory()->create(['role' => Role::Payroll]);
    $case = openCase($this->hr, $this->employee, ['facts' => 'Faits confidentiels']);

    foreach ([$this->employee, $manager, $payroll] as $outsider) {
        $this->actingAs($outsider)->get('/admin/disciplinaire')->assertForbidden();
        $this->get("/admin/disciplinaire/{$case->id}")->assertForbidden();
    }
    // Paie reads the employee's file, without this part.
    $this->actingAs($payroll)->get("/admin/users/{$this->employee->id}")
        ->assertInertia(fn (Assert $page) => $page->where('disciplinaryCases', null)->where('health', null));
    $this->actingAs($this->hr)->get("/admin/users/{$this->employee->id}")
        ->assertInertia(fn (Assert $page) => $page->has('disciplinaryCases', 1)->missing('disciplinaryCases.0.facts'));

    // A case about someone in HR is for the Administrateur only, and never for oneself.
    $this->actingAs($this->hr)->post('/admin/disciplinaire', ['user_id' => $this->admin->id, 'sanction' => 'blame', 'facts_on' => '2026-06-10', 'noticed_on' => '2026-06-10', 'facts' => 'x'])->assertForbidden();
    $aboutHr = openCase($this->admin, $this->hr);
    $this->actingAs($this->hr)->get("/admin/disciplinaire/{$aboutHr->id}")->assertForbidden();
    $this->get('/admin/disciplinaire')->assertInertia(fn (Assert $page) => $page->has('cases', 1)->where('cases.0.id', $case->id));
    $this->actingAs($this->admin)->get('/admin/disciplinaire')->assertInertia(fn (Assert $page) => $page->has('cases', 2));
});

test('the facts are encrypted, and each access is logged', function () {
    $case = openCase($this->hr, $this->employee, ['facts' => 'Faits confidentiels']);
    $this->get("/admin/disciplinaire/{$case->id}")->assertOk();

    expect(DB::table('disciplinary_cases')->value('facts'))->not->toContain('confidentiels')
        ->and($case->toArray())->not->toHaveKey('facts')
        ->and(PersonalDataAccess::where('action', 'disciplinary')->where('subject_id', $this->employee->id)->count())->toBe(2);
});

test('the three papers print once their step is recorded', function () {
    companyReady();
    $case = openCase($this->hr, $this->employee, ['sanction' => 'mise_a_pied']);
    $this->get("/admin/disciplinaire/{$case->id}/convocation")->assertNotFound();
    $this->get("/admin/disciplinaire/{$case->id}/proces-verbal")->assertNotFound();
    $this->get("/admin/disciplinaire/{$case->id}/decision")->assertNotFound();

    $this->put("/admin/disciplinaire/{$case->id}/convocation", ['convoked_on' => '2026-06-12', 'hearing_at' => '2026-06-15T09:30', 'hearing_place' => 'Bureau RH'])->assertSessionHasNoErrors();
    $this->put("/admin/disciplinaire/{$case->id}/entretien", ['hearing_outcome' => 'tenu', 'hearing_held_on' => '2026-06-15', 'minutes' => 'Explications.'])->assertSessionHasNoErrors();
    $this->put("/admin/disciplinaire/{$case->id}/decision", ['decided_on' => '2026-06-15', 'grounds' => 'Motifs.', 'suspension_from' => '2026-06-22', 'suspension_days' => 2])->assertSessionHasNoErrors();

    foreach (['convocation', 'proces-verbal', 'decision'] as $paper) {
        $this->get("/admin/disciplinaire/{$case->id}/{$paper}")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
    $html = view('pdf.disciplinary-decision', [
        'company' => CompanySetting::current()->only(CompanySetting::FIELDS), 'logo' => null, 'case' => $case->fresh(),
        'employee' => ['civility' => 'Monsieur', 'name' => 'Karim Alaoui', 'matricule' => null, 'job_title' => null],
    ])->render();
    expect($html)->toContain('mise à pied de 2 jours')->toContain('du 22/06/2026 au 23/06/2026 inclus');
});

test('a signed copy is stored privately and goes with the case', function () {
    Storage::fake('uploads');
    $case = openCase($this->hr, $this->employee);
    $this->post("/admin/disciplinaire/{$case->id}/fichiers", ['title' => 'Décision signée', 'file' => UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $file = HrFile::sole();
    Storage::disk('uploads')->assertExists($file->path);

    $this->get("/admin/fichiers-rh/{$file->id}")->assertOk();
    $this->actingAs($this->employee)->get("/admin/fichiers-rh/{$file->id}")->assertForbidden();

    $this->actingAs($this->hr)->delete("/admin/disciplinaire/{$case->id}")->assertSessionHasNoErrors();
    expect(HrFile::count())->toBe(0);
    Storage::disk('uploads')->assertMissing($file->path);
});

test('the days of a suspension are unpaid once, with or without attendance, and Paie is not told why', function () {
    EmploymentContract::create(['user_id' => $this->employee->id, 'type' => 'cdi', 'gross_salary' => '10000', 'start_date' => '2020-01-01']);
    // Friday to Tuesday: three working days.
    $case = givenSanction($this->employee, 'mise_a_pied', '2026-06-10', ['suspension_from' => '2026-06-19', 'suspension_to' => '2026-06-23']);
    $this->travelTo('2026-07-02 10:00:00');
    $inputs = fn () => app(PayslipCalculator::class)->inputs($this->employee->fresh(), Carbon::parse('2026-06-01'));

    expect($inputs())->toMatchArray(['unpaid_days' => 3.0, 'unpaid_from_leave' => 0.0, 'unpaid_from_hr' => 3, 'absent_days' => 0.0]);

    // Attendance tracked and nothing clocked: those three days are not counted a second time.
    CompanySetting::current()->fill(['attendance_started_on' => '2026-06-15'])->save();
    app(App\Services\AttendanceCalculator::class)->refresh();
    $absent = $inputs()['absent_days'];
    $case->update(['closed_on' => '2026-07-01', 'closed_reason' => 'Annulée']);
    expect($inputs()['absent_days'])->toBe($absent + 3)
        ->and($inputs()['unpaid_days'])->toBe(0.0);
});

test('the morning summary lists the step by number, without the name, and only for who may handle it', function () {
    openCase($this->hr, $this->employee, ['sanction' => 'mise_a_pied']);
    $aboutHr = openCase($this->admin, $this->hr, ['sanction' => 'mise_a_pied']);
    $todo = app(HrTodo::class);

    $forHr = collect($todo->administration($this->hr))->where('group', 'Procédures disciplinaires');
    expect($forHr)->toHaveCount(1)
        ->and(json_encode($forHr))->not->toContain('Karim')
        ->and(collect($todo->administration($this->admin))->pluck('params.number'))->toContain($aboutHr->number)
        ->and($todo->administration($this->employee))->toBe([]);
});

test('the employee\'s own export only says the disciplinary file is given on request; HR\'s export holds the sanctions received', function () {
    givenSanction($this->employee, 'avertissement', '2026-05-01', ['facts' => 'Sanction reçue']);
    openCase($this->hr, $this->employee, ['facts' => 'Dossier en cours']);
    $export = app(PersonalDataExport::class);

    $own = json_encode($export->data($this->employee), JSON_UNESCAPED_UNICODE);
    $byHr = json_encode($export->data($this->employee, byHr: true), JSON_UNESCAPED_UNICODE);
    expect($own)->toContain('sur demande au service RH')->not->toContain('Sanction reçue')->not->toContain('Dossier disciplinaire')
        ->and($byHr)->toContain('Sanction reçue')->not->toContain('Dossier en cours');
});
