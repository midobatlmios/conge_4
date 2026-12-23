<?php

use App\Models\Demande;
use App\Models\Department;
use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkShift;
use App\Notifications\AppNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\PlansShifts;

/*
 * 7.10, the Planning page: who sees whom, the week by team, and changing one
 * person's day. The week of Monday 1 June 2026, seen on Wednesday 3 June.
 */

uses(RefreshDatabase::class, PlansShifts::class);

beforeEach(function () {
    Carbon::setTestNow('2026-06-03 10:00');
    $this->hr = User::factory()->create(['role' => 'rh', 'name' => 'Rania RH', 'department_id' => null]);
    $this->manager = User::factory()->create(['name' => 'Karim Chef', 'department_id' => null]);
    $this->amina = User::factory()->create(['name' => 'Amina', 'manager_id' => $this->manager->id, 'department_id' => null, 'hire_date' => '2020-01-01']);
    $this->bilal = User::factory()->create(['name' => 'Bilal', 'department_id' => null, 'hire_date' => '2020-01-01']);
    $this->other = User::factory()->create(['name' => 'Omar Ailleurs', 'department_id' => null]);
    $this->team = $this->plan($this->amina, $this->twoShifts());
    [$this->morning, $this->afternoon] = [WorkShift::firstWhere('name', 'Matin'), WorkShift::firstWhere('name', 'Après-midi')];
    $this->team->update(['name' => 'Équipe A']);
    $this->team->join($this->bilal, '2026-06-01');
});

/** The rows of the board, by name. */
function boardOf($test, User $viewer, string $query = ''): Illuminate\Support\Collection
{
    $groups = $test->actingAs($viewer)->get("/planning{$query}")->assertOk()->inertiaPage()['props']['groups'];

    return collect($groups)->flatMap(fn (array $group) => $group['people'])->keyBy('name');
}

test('a week shows each person\'s hours by team, with the headcount of each shift', function () {
    $response = $this->actingAs($this->hr)->get('/planning')->assertOk();

    expect($response->inertiaPage()['props']['week'])->toBe('2026-06-01')
        ->and(collect($response->inertiaPage()['props']['groups'])->pluck('name')->all())->toBe(['Équipe A', null]);

    $team = $response->inertiaPage()['props']['groups'][0];
    $days = collect($team['people'][0]['days']);
    expect($team['people'][0]['name'])->toBe('Amina')
        ->and($days->pluck('shift.name')->all())->toBe(['Matin', 'Matin', 'Matin', 'Matin', 'Matin', 'Matin', null])
        ->and($days[0]['shift']['hours'])->toBe('06:00–14:00')
        ->and($team['people'][0]['minutes'])->toBe(6 * 8 * 60)
        ->and($team['counts'])->toHaveCount(1)
        ->and($team['counts'][0]['days'])->toBe([2, 2, 2, 2, 2, 2, 0]);

    // The next week, the team is on the afternoon.
    expect(boardOf($this, $this->hr, '?semaine=2026-06-10')['Bilal']['days'][0]['shift']['name'])->toBe('Après-midi');
    // Without a team: the company's usual hours, Monday to Friday.
    expect(collect(boardOf($this, $this->hr)['Omar Ailleurs']['days'])->where('usual', true)->whereNotNull('shift'))->toHaveCount(5);
});

test('someone away is shown as such to everyone, never why, and leaves the headcount', function () {
    Demande::create(['user_id' => $this->bilal->id, 'date_demande' => '2026-05-01', 'date_debut' => '2026-06-01', 'date_fin' => '2026-06-02', 'type_conge' => 'maladie', 'etat' => 'acceptée']);

    $response = $this->actingAs($this->amina)->get('/planning')->assertOk();
    $team = $response->inertiaPage()['props']['groups'][0];
    $bilal = collect($team['people'])->firstWhere('name', 'Bilal');

    expect(collect($bilal['days'])->pluck('away')->all())->toBe(['full', 'full', null, null, null, null, null])
        ->and($team['counts'][0]['days'])->toBe([1, 1, 2, 2, 2, 2, 0]);
    // The page's shared leave rules name every type of leave: look at the board only.
    expect(json_encode($response->inertiaPage()['props']['groups']))->not->toContain('maladie')->not->toContain('leave');
});

test('an employee sees their team, their department and the people they manage, nobody else', function () {
    expect(boardOf($this, $this->amina)->keys()->all())->toEqualCanonicalizing(['Amina', 'Bilal'])
        ->and(boardOf($this, $this->manager)->keys()->all())->toEqualCanonicalizing(['Amina', 'Karim Chef'])
        ->and(boardOf($this, $this->other)->keys()->all())->toBe(['Omar Ailleurs'])
        ->and(boardOf($this, $this->hr)->keys())->toHaveCount(5);

    $department = Department::create(['name' => 'Atelier']);
    $this->other->update(['department_id' => $department->id]);
    $this->bilal->update(['department_id' => $department->id]);
    expect(boardOf($this, $this->other)->keys()->all())->toEqualCanonicalizing(['Omar Ailleurs', 'Bilal']);

    // Filters are for those who see everyone.
    expect(boardOf($this, $this->hr, "?equipe={$this->team->id}")->keys()->all())->toEqualCanonicalizing(['Amina', 'Bilal'])
        ->and(boardOf($this, $this->hr, '?equipe=aucune')->keys())->toHaveCount(3)
        ->and(boardOf($this, $this->hr, "?departement={$department->id}")->keys()->all())->toEqualCanonicalizing(['Omar Ailleurs', 'Bilal']);
});

test('an address with anything else than a week and a team shows this week, everyone', function () {
    foreach (['?semaine=hier&equipe=', '?semaine[]=2026-06-10&equipe[]=1', '?semaine=2026-13-45'] as $query) {
        expect(boardOf($this, $this->hr, $query)->keys()->all())->toEqualCanonicalizing(['Amina', 'Bilal', 'Karim Chef', 'Omar Ailleurs', 'Rania RH'])
            ->and($this->get("/planning{$query}")->inertiaPage()['props']['week'])->toBe('2026-06-01');
        $this->get("/planning/pdf{$query}")->assertOk();
    }
});

test('my planning: the next two weeks from today, with what changed and why', function () {
    ShiftChange::create(['user_id' => $this->amina->id, 'date' => '2026-06-05', 'shift' => null, 'reason' => 'Échange avec Bilal']);

    $mine = collect($this->actingAs($this->amina)->get('/planning')->inertiaPage()['props']['mine']);
    expect($mine)->toHaveCount(14)
        ->and($mine[0]['date'])->toBe('2026-06-03')
        ->and($mine[2]['shift'])->toBeNull()
        ->and($mine[2]['change']['reason'])->toBe('Échange avec Bilal')
        ->and($mine[2]['change']['instead_of']['name'])->toBe('Matin');

    // A colleague sees the day off, not the reason.
    expect(boardOf($this, $this->bilal)['Amina']['days'][4]['change'])->toMatchArray(['reason' => null]);
});

test('HR and the manager change a day, and the employee is told', function () {
    Notification::fake();
    $change = fn (User $by, array $data) => $this->actingAs($by)->post('/planning/changements', ['user_id' => $this->amina->id, 'date' => '2026-06-04', 'work_shift_id' => $this->afternoon->id, ...$data]);

    $change($this->manager, ['reason' => 'Renfort'])->assertSessionHasNoErrors();
    expect(boardOf($this, $this->hr)['Amina']['days'][3])->toMatchArray(['extra' => false])
        ->and(boardOf($this, $this->hr)['Amina']['days'][3]['shift']['name'])->toBe('Après-midi');
    Notification::assertSentTo($this->amina, AppNotice::class, fn (AppNotice $notice) => str_contains($notice->toArray($this->amina)['message'], '04/06/2026 change : Après-midi, 14:00–22:00'));

    // Choosing the usual hours again removes the change.
    $change($this->hr, ['work_shift_id' => $this->morning->id])->assertSessionHasNoErrors();
    expect(ShiftChange::count())->toBe(0);

    // A day off; then a shift on a day off, as overtime.
    $change($this->hr, ['work_shift_id' => null])->assertSessionHasNoErrors();
    expect(ShiftChange::sole()->shift)->toBeNull();
    $change($this->hr, ['date' => '2026-06-07', 'work_shift_id' => $this->morning->id, 'extra' => true])->assertSessionHasNoErrors();
    expect(ShiftChange::whereDate('date', '2026-06-07')->sole()->extra)->toBeTrue();
    // « Extra » means nothing on a working day.
    $change($this->hr, ['date' => '2026-06-05', 'extra' => true])->assertSessionHasNoErrors();
    expect(ShiftChange::whereDate('date', '2026-06-05')->sole()->extra)->toBeFalse();

    $this->actingAs($this->hr)->delete('/planning/changements/'.ShiftChange::whereDate('date', '2026-06-07')->sole()->id)->assertRedirect();
    expect(ShiftChange::whereDate('date', '2026-06-07')->exists())->toBeFalse();
});

test('nobody else changes a day, nor their own, nor a day of leave or a past one', function () {
    $change = fn (User $by, User $person, string $date = '2026-06-04') => $this->actingAs($by)->post('/planning/changements', ['user_id' => $person->id, 'date' => $date, 'work_shift_id' => $this->afternoon->id]);

    $change($this->amina, $this->bilal)->assertForbidden();
    $change($this->amina, $this->amina)->assertForbidden();
    $change($this->hr, $this->hr)->assertForbidden();
    $change($this->manager, $this->bilal)->assertForbidden();
    $change(User::factory()->create(['role' => 'paie']), $this->amina)->assertForbidden();

    // The past is for HR.
    $change($this->manager, $this->amina, '2026-06-02')->assertSessionHasErrors('date');
    $change($this->hr, $this->amina, '2026-06-02')->assertSessionHasNoErrors();

    Demande::create(['user_id' => $this->amina->id, 'date_demande' => '2026-05-01', 'date_debut' => '2026-06-08', 'date_fin' => '2026-06-09', 'type_conge' => 'annuel', 'etat' => 'acceptée']);
    $change($this->hr, $this->amina, '2026-06-09')->assertSessionHasErrors('date');
    expect(ShiftChange::count())->toBe(1);
});

test('a shift cannot start before the one of the day before ends', function () {
    $night = $this->shift('Nuit', '22:00', '06:30');
    $change = fn (string $date, int $shift) => $this->actingAs($this->hr)->post('/planning/changements', ['user_id' => $this->amina->id, 'date' => $date, 'work_shift_id' => $shift]);

    // Friday's morning starts at 06:00, before the night of Thursday ends.
    $change('2026-06-04', $night->id)->assertSessionHasErrors('work_shift_id');
    // Before a day off, it is fine.
    $change('2026-06-06', $night->id)->assertSessionHasNoErrors();
});

test('the sheet to post shows the same people, with their rest days', function () {
    $pdf = $this->actingAs($this->hr)->get("/planning/pdf?semaine=2026-06-01&equipe={$this->team->id}")->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');

    $html = view('pdf.planning', [
        'company' => App\Models\CompanySetting::current()->only(App\Models\CompanySetting::FIELDS), 'logo' => null, 'monday' => Carbon::parse('2026-06-01'),
        'days' => app(App\Services\PlanningBoard::class)->days(Carbon::parse('2026-06-01')),
        'groups' => app(App\Services\PlanningBoard::class)->week(User::whereKey([$this->amina->id, $this->other->id])->get(), Carbon::parse('2026-06-01'), $this->hr),
    ])->render();
    expect($html)->toContain('Planning du 1 au 7 juin 2026', 'Équipe A', 'Sans équipe', 'Matin', '06:00–14:00', 'Repos', 'Lundi 1');
});

test('nothing is planned before someone\'s first day or after their last', function () {
    $this->bilal->update(['hire_date' => '2026-06-03']);
    App\Models\Departure::create(['user_id' => $this->amina->id, 'reason' => 'demission', 'notified_on' => '2026-05-01', 'last_day' => '2026-06-04']);

    $board = boardOf($this, $this->hr);
    expect(collect($board['Bilal']['days'])->pluck('employed')->all())->toBe([false, false, true, true, true, true, true])
        ->and(collect($board['Amina']['days'])->pluck('employed')->all())->toBe([true, true, true, true, false, false, false])
        ->and($board['Amina']['days'][4]['shift'])->toBeNull();
});
