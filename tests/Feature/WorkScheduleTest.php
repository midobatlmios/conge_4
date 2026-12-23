<?php

use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkCycle;
use App\Models\WorkPeriod;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Notifications\AppNotice;
use App\Services\WorkingTimeChecks;
use App\Services\WorkPlanning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\PlansShifts;

/*
 * 7.10, « Horaires et équipes »: shifts, cycles, teams and what they follow.
 * What was worked never changes with a later edit.
 */

uses(RefreshDatabase::class, PlansShifts::class);

beforeEach(function () {
    Carbon::setTestNow('2026-06-03 10:00'); // a Wednesday
    $this->hr = User::factory()->create(['role' => 'rh', 'name' => 'Rania RH']);
    $this->amina = User::factory()->create(['name' => 'Amina', 'hire_date' => '2020-01-01']);
    $this->bilal = User::factory()->create(['name' => 'Bilal', 'hire_date' => '2020-01-01']);
    $this->hoursOn = fn (User $person, string $day) => app(WorkPlanning::class)->dayOf($person, Carbon::parse($day))->shift?->hours();
});

/** The message of a notice someone got. */
function noticeOf(User $person, string $text): Closure
{
    return fn (AppNotice $notice) => str_contains($notice->toArray($person)['message'], $text);
}

test('HR writes shifts; their break is inside them and they last 16 hours at most', function () {
    $save = fn (array $data) => $this->actingAs($this->hr)->post('/admin/horaires', ['name' => 'Matin', 'color' => 'amber', 'starts_at' => '06:00', 'ends_at' => '14:00', ...$data]);

    $save([])->assertSessionHasNoErrors();
    $save([])->assertSessionHasErrors('name'); // taken
    $save(['name' => 'B', 'ends_at' => '06:00'])->assertSessionHasErrors('ends_at');
    $save(['name' => 'B', 'ends_at' => '23:00'])->assertSessionHasErrors('ends_at');
    $save(['name' => 'B', 'break_start' => '15:00', 'break_end' => '15:30'])->assertSessionHasErrors('break_start');
    $save(['name' => 'B', 'break_start' => '10:00'])->assertSessionHasErrors('break_end');
    $save(['name' => 'B', 'color' => 'pink'])->assertSessionHasErrors('color');
    $save(['name' => 'Nuit', 'starts_at' => '22:00', 'ends_at' => '06:00', 'break_start' => '01:30', 'break_end' => '02:00'])->assertSessionHasNoErrors();

    expect(WorkShift::firstWhere('name', 'Nuit')->times()->length())->toBe(7 * 60 + 30);
});

test('new hours of a shift apply from the day chosen, not before, and the team is told', function () {
    Notification::fake();
    $team = $this->plan($this->amina, $this->twoShifts());
    $morning = WorkShift::firstWhere('name', 'Matin');
    ShiftChange::create(['user_id' => $this->bilal->id, 'date' => '2026-06-20', 'work_shift_id' => $morning->id, 'shift' => $morning->snapshot()]);
    $save = fn (array $data) => $this->actingAs($this->hr)->put("/admin/horaires/{$morning->id}", ['name' => 'Matin', 'color' => 'amber', 'starts_at' => '07:00', 'ends_at' => '15:00', ...$data]);

    $save([])->assertSessionHasErrors('applies_from'); // a team follows it
    $save(['applies_from' => '2026-06-15'])->assertSessionHasNoErrors();

    expect(($this->hoursOn)($this->amina, '2026-06-01'))->toBe('06:00–14:00')
        ->and(($this->hoursOn)($this->amina, '2026-06-15'))->toBe('07:00–15:00')
        ->and(($this->hoursOn)($this->bilal, '2026-06-20'))->toBe('07:00–15:00');
    Notification::assertSentTo($this->amina, AppNotice::class, noticeOf($this->amina, 'Vos horaires de travail changent à partir du 15/06/2026'));
    Notification::assertNotSentTo($this->bilal, AppNotice::class);

    // Only its name: nobody's hours change.
    Notification::fake();
    $save(['name' => 'Équipe du matin', 'starts_at' => '07:00', 'ends_at' => '15:00', 'applies_from' => '2026-06-03'])->assertSessionHasNoErrors();
    Notification::assertNothingSent();

    $this->actingAs($this->hr)->delete("/admin/horaires/{$morning->id}")->assertSessionHasErrors('shift');
    expect($team->exists)->toBeTrue();
});

test('a cycle has a shift at least, whole weeks when weekly, and shifts that follow each other', function () {
    [$morning, $night] = [$this->shift('Matin', '05:00', '13:00')->id, $this->shift('Nuit', '22:00', '06:00')->id];
    $save = fn (array $days, array $data = []) => $this->actingAs($this->hr)->post('/admin/cycles', ['name' => 'Cycle', 'weekly' => true, 'works_holidays' => false, 'days' => $days, ...$data]);

    $save(array_fill(0, 7, null))->assertSessionHasErrors('days');
    $save(array_fill(0, 6, $morning))->assertSessionHasErrors('days');
    $save([$morning, 999])->assertSessionHasErrors('days');
    // The night ends at 06:00, the morning starts at 05:00; the last day is followed by the first.
    $save([$night, $morning, null, null, null, null, null])->assertSessionHasErrors('days');
    $save([$morning, null, null, null, null, null, $night])->assertSessionHasErrors('days');
    $save([$morning, $night, null, null, null, null, null])->assertSessionHasNoErrors();
    $save([$morning, $morning, null, null], ['name' => '2 sur 4', 'weekly' => false])->assertSessionHasNoErrors();

    expect(WorkCycle::firstWhere('name', 'Cycle')->days)->toBe([$morning, $night, null, null, null, null, null]);
});

test('a team follows a cycle from a day on, and another one after it', function () {
    Notification::fake();
    $cycle = $this->twoShifts();
    $day = $this->weekOf($this->shift('Journée', '09:00', '15:00'));
    $team = WorkTeam::create(['name' => 'Équipe A']);
    $assign = fn (array $data) => $this->actingAs($this->hr)->post('/admin/periodes', ['work_team_id' => $team->id, 'work_cycle_id' => $cycle->id, 'first' => 0, ...$data]);

    $this->actingAs($this->hr)->post("/admin/equipes/{$team->id}/membres", ['user_ids' => [$this->amina->id], 'starts_on' => '2026-06-01'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->amina, AppNotice::class, noticeOf($this->amina, 'Vous rejoignez l\'équipe « Équipe A » à partir du 01/06/2026'));

    // From a Wednesday, in the second week of the cycle.
    $assign(['starts_on' => '2026-06-03', 'first' => 1])->assertSessionHasNoErrors();
    expect(($this->hoursOn)($this->amina, '2026-06-03'))->toBe('14:00–22:00')
        ->and(($this->hoursOn)($this->amina, '2026-06-07'))->toBeNull()
        ->and(($this->hoursOn)($this->amina, '2026-06-08'))->toBe('06:00–14:00');
    Notification::assertSentTo($this->amina, AppNotice::class, noticeOf($this->amina, 'à partir du 03/06/2026'));
    $assign(['starts_on' => '2026-06-03', 'first' => 2])->assertSessionHasErrors('first');

    // Two weeks of other hours (Ramadan), then the cycle goes on where it would have been.
    $assign(['work_cycle_id' => $day->id, 'starts_on' => '2026-06-15', 'ends_on' => '2026-06-28'])->assertSessionHasNoErrors();
    $timeline = $this->actingAs($this->hr)->get('/admin/horaires')->inertiaPage()['props']['teams'][0]['timeline'];
    expect(collect($timeline)->map(fn (array $s) => [$s['cycle'], $s['from'], $s['to']])->all())->toBe([
        ['2×8', '2026-06-03', '2026-06-14'], ['Journée 5 jours', '2026-06-15', '2026-06-28'], ['2×8', '2026-06-29', null],
    ])->and(($this->hoursOn)($this->amina, '2026-06-16'))->toBe('09:00–15:00');

    // Given again from the same day: it replaces, without piling up.
    $assign(['work_cycle_id' => $day->id, 'starts_on' => '2026-06-15', 'ends_on' => '2026-07-05'])->assertSessionHasNoErrors();
    expect(WorkPeriod::count())->toBe(2);

    // Stopped before its first day: it never applied.
    $period = WorkPeriod::whereDate('starts_on', '2026-06-15')->sole();
    $this->actingAs($this->hr)->delete("/admin/periodes/{$period->id}", ['last_day' => '2026-06-14'])->assertRedirect();
    expect(WorkPeriod::count())->toBe(1);
    $this->actingAs($this->hr)->delete('/admin/periodes/'.WorkPeriod::sole()->id, ['last_day' => '2026-06-30'])->assertRedirect();
    expect(($this->hoursOn)($this->amina, '2026-06-30'))->not->toBeNull()
        ->and(app(WorkPlanning::class)->dayOf($this->amina, Carbon::parse('2026-07-01'))->usual)->toBeTrue();
});

test('hours without a team are for everyone who is in none', function () {
    Notification::fake();
    $cycle = $this->weekOf($this->shift('Ramadan', '09:00', '15:00'));
    $this->plan($this->bilal, $this->twoShifts());

    $this->actingAs($this->hr)->post('/admin/periodes', ['work_team_id' => null, 'work_cycle_id' => $cycle->id, 'starts_on' => '2026-06-08', 'ends_on' => '2026-07-07', 'first' => 0])->assertSessionHasNoErrors();

    expect(($this->hoursOn)($this->amina, '2026-06-08'))->toBe('09:00–15:00')
        ->and(($this->hoursOn)($this->bilal, '2026-06-08'))->toBe('14:00–22:00')
        ->and(app(WorkPlanning::class)->dayOf($this->amina, Carbon::parse('2026-07-08'))->usual)->toBeTrue();
    Notification::assertSentTo($this->amina, AppNotice::class, noticeOf($this->amina, '08/06/2026'));
    Notification::assertNotSentTo([$this->bilal, $this->hr], AppNotice::class); // not concerned; the author
});

test('a followed cycle keeps its number of days and its past', function () {
    $cycle = $this->twoShifts();
    $this->plan($this->amina, $cycle);
    $days = $cycle->days;
    $save = fn (array $data) => $this->actingAs($this->hr)->put("/admin/cycles/{$cycle->id}", ['name' => '2×8', 'weekly' => true, 'works_holidays' => false, 'days' => $days, ...$data]);

    $save(['days' => array_slice($days, 0, 7), 'applies_from' => '2026-06-08'])->assertSessionHasErrors('days');
    $save([])->assertSessionHasErrors('applies_from');

    // No more Saturdays, from the next week on.
    $save(['days' => array_map(fn ($id, $i) => $i % 7 === 5 ? null : $id, $days, array_keys($days)), 'applies_from' => '2026-06-08'])->assertSessionHasNoErrors();
    expect(($this->hoursOn)($this->amina, '2026-06-06'))->toBe('06:00–14:00')
        ->and(($this->hoursOn)($this->amina, '2026-06-13'))->toBeNull();

    $this->actingAs($this->hr)->delete("/admin/cycles/{$cycle->id}")->assertSessionHasErrors('cycle');
});

test('people leave a team after a last day; a team that has worked is kept', function () {
    Notification::fake();
    $team = $this->plan($this->amina, $this->twoShifts());
    $member = WorkTeamMember::sole();

    $this->actingAs($this->hr)->delete("/admin/equipes/{$team->id}")->assertSessionHasErrors('team');
    $this->actingAs($this->hr)->delete("/admin/equipes/membres/{$member->id}", ['last_day' => '2026-06-05'])->assertSessionHasNoErrors();
    expect(($this->hoursOn)($this->amina, '2026-06-05'))->toBe('06:00–14:00')
        ->and(app(WorkPlanning::class)->teamOn($this->amina->id, '2026-06-06'))->toBeNull();
    Notification::assertSentTo($this->amina, AppNotice::class, noticeOf($this->amina, 'dernier jour avec elle est le 05/06/2026'));

    // A mistake: never in the team, which can then go.
    $other = WorkTeam::create(['name' => 'Équipe B']);
    $other->join($this->bilal, '2026-06-10');
    $this->actingAs($this->hr)->delete('/admin/equipes/membres/'.$other->members()->sole()->id, ['last_day' => '2026-06-03'])->assertSessionHasNoErrors();
    expect($other->members()->count())->toBe(0);
    $this->actingAs($this->hr)->delete("/admin/equipes/{$other->id}")->assertSessionHasNoErrors();
    expect(WorkTeam::count())->toBe(1);
});

test('a ready-made rotation creates its shifts, its cycle and teams that relay each other', function (string $model, int $teams, bool $everyDay) {
    WorkShift::create(['name' => 'Matin', 'color' => 'rose', 'starts_at' => '05:00', 'ends_at' => '13:00']); // kept as it is
    WorkTeam::create(['name' => 'équipe a']);

    $this->actingAs($this->hr)->post('/admin/cycles/modeles', ['model' => $model])->assertSessionHasNoErrors();
    $this->actingAs($this->hr)->post('/admin/cycles/modeles', ['model' => $model])->assertSessionHasErrors('model');

    expect(WorkTeam::count())->toBe($teams + 1)
        ->and(WorkTeam::where('name', 'Équipe B')->exists())->toBeTrue()
        ->and(WorkShift::firstWhere('name', 'Matin')->starts_at)->toBe('05:00');

    // Every day of six weeks, no two teams have the same shift; around the clock, every shift is held.
    $people = WorkTeam::has('periods')->get()->map(function (WorkTeam $team) {
        $team->join($person = User::factory()->create(['hire_date' => '2020-01-01']), '2026-06-01');

        return $person;
    });
    for ($day = Carbon::parse('2026-06-01'); $day->lt('2026-07-13'); $day->addDay()) {
        $names = $people->map(fn (User $person) => app(WorkPlanning::class)->dayOf($person, $day)->shift?->name)->filter();
        expect($names->unique()->count())->toBe($names->count());
        if ($everyDay) {
            expect($names)->toHaveCount(3);
        }
    }
})->with([['2x8', 2, false], ['3x8', 3, false], ['continu', 4, true]]);

test('the Labour Code reminders', function () {
    $keys = fn (WorkCycle $cycle) => collect(WorkingTimeChecks::of($cycle))->map(fn (array $note) => strtr($note['key'], collect($note['params'])->mapWithKeys(fn ($v, $k) => [":{$k}" => (string) $v])->all()));
    $day = $this->shift('Journée', '08:30', '18:00', '12:30', '14:00');
    $friday = $this->shift('Vendredi', '08:30', '17:30', '12:30', '14:30');

    // An office week with a longer break on Fridays is not a relay.
    $office = WorkCycle::create(['name' => 'Bureau', 'weekly' => true, 'days' => [$day->id, $day->id, $day->id, $day->id, $friday->id, null, null]]);
    expect($keys($office))->toBeEmpty();

    // Six days of 8 h: 48 h a week.
    expect($keys($this->twoShifts()))->toHaveCount(1)
        ->and($keys(WorkCycle::firstWhere('name', '2×8'))[0])->toContain('48 h par semaine', 'art. 184');

    // Nights then a long day, no day off.
    $night = $this->shift('Nuit', '21:00', '06:00');
    $long = $this->shift('Longue', '10:00', '21:30', '14:00', '15:15');
    $notes = $keys(WorkCycle::create(['name' => 'Dur', 'weekly' => false, 'days' => [$night->id, $long->id]]))->implode("\n");
    expect($notes)->toContain('« Longue » dure 10 h 15', '« Nuit » dure 9 h', 'La pause de « Longue »', 'Aucun jour de repos', 'Seulement 4 h de repos entre « Nuit » et « Longue »');
});

test('Paie reads the page and changes nothing; employees do not see it', function () {
    $paie = User::factory()->create(['role' => 'paie']);
    $shift = $this->shift('Matin', '06:00', '14:00');

    $this->actingAs($paie)->get('/admin/horaires')->assertOk();
    $this->actingAs($paie)->post('/admin/horaires', [])->assertForbidden();
    $this->actingAs($paie)->delete("/admin/horaires/{$shift->id}")->assertForbidden();
    $this->actingAs($paie)->post('/admin/periodes', [])->assertForbidden();
    $this->actingAs($this->amina)->get('/admin/horaires')->assertForbidden();
});
