<?php

use App\Enums\Role;
use App\Models\CompanySetting;
use App\Models\Holiday;
use App\Models\ShiftChange;
use App\Models\Site;
use App\Models\User;
use App\Models\WorkCycle;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Services\LeaveCalculator;
use App\Services\WorkPlanning;
use App\Support\ShiftTimes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\PlansShifts;

uses(RefreshDatabase::class, PlansShifts::class);

// Wednesday 10 June 2026.
beforeEach(function () {
    $this->travelTo('2026-06-10 09:00:00');
    $this->user = User::factory()->create(['role' => Role::User, 'hire_date' => '2020-01-01']);
});

/** What is planned on some days: "Matin", or "-" for a day off. */
function planned(?User $user, string ...$dates): string
{
    return implode(' ', array_map(
        fn (string $date) => app(WorkPlanning::class)->day(Carbon::parse($date), $user?->id, $user?->site_id)->shift?->name ?? '-',
        $dates,
    ));
}

function works(?User $user, string $date): bool
{
    return app(LeaveCalculator::class)->forUser($user)->isWorkingDay($date);
}

test('the hours of a shift: over midnight, with or without a break', function () {
    $day = ShiftTimes::from(['name' => 'Jour', 'starts_at' => '08:30', 'ends_at' => '18:00', 'break_start' => '12:30', 'break_end' => '14:00']);
    $night = ShiftTimes::from(['name' => 'Nuit', 'starts_at' => '22:00', 'ends_at' => '06:00', 'break_start' => '02:00', 'break_end' => '02:30']);
    $late = ShiftTimes::from(['name' => 'Soir', 'starts_at' => '18:00', 'ends_at' => '02:00', 'break_start' => '23:45', 'break_end' => '00:15']);
    $noBreak = ShiftTimes::from(['name' => 'Matin', 'starts_at' => '06:00', 'ends_at' => '14:00', 'break_start' => null, 'break_end' => null]);

    expect([$day->start, $day->end, $day->length(), $day->crossesMidnight()])->toBe([510, 1080, 480, false])
        ->and([$night->start, $night->end, $night->breakStart, $night->breakEnd, $night->length()])->toBe([1320, 1800, 1560, 1590, 450])
        ->and([$late->breakStart, $late->breakEnd, $late->length()])->toBe([1425, 1455, 450])
        ->and([$noBreak->breakStart, $noBreak->breakEnd, $noBreak->length()])->toBe([600, 600, 480])
        ->and($night->hours())->toBe('22:00–06:00');
});

test('without any planning, everyone has the usual hours of the company', function () {
    CompanySetting::create(['name' => 'Atlas', 'work_start' => '09:00', 'lunch_start' => '13:00', 'lunch_end' => '14:00', 'work_end' => '18:00']);
    $day = app(WorkPlanning::class)->dayOf($this->user, Carbon::parse('2026-06-10'));

    expect($day->shift->hours())->toBe('09:00–18:00')
        ->and($day->shift->length())->toBe(480)
        ->and($day->usual)->toBeTrue()
        ->and(works($this->user, '2026-06-13'))->toBeFalse()   // Saturday
        ->and(works($this->user, '2026-07-30'))->toBeFalse();  // Fête du Trône

    // New hours count at once.
    CompanySetting::current()->update(['work_start' => '08:00']);
    expect(app(WorkPlanning::class)->dayOf($this->user, Carbon::parse('2026-06-10'))->shift->hours())->toBe('08:00–18:00');
});

test('a team follows its rotation week after week, the other team the opposite one', function () {
    $cycle = $this->twoShifts();
    [$a, $b] = [WorkTeam::create(['name' => 'A']), WorkTeam::create(['name' => 'B'])];
    $other = User::factory()->create();
    $a->join($this->user, '2026-06-01');
    $b->join($other, '2026-06-01');
    $cycle->assign($a, '2026-06-01');
    $cycle->assign($b, '2026-06-01', firstDay: 7);

    // Mondays, a Saturday, a Sunday; the third week is the first again.
    expect(planned($this->user, '2026-06-01', '2026-06-06', '2026-06-07', '2026-06-08', '2026-06-15', '2027-06-07'))
        ->toBe('Matin Matin - Après-midi Matin Après-midi')
        ->and(planned($other, '2026-06-01', '2026-06-08', '2026-06-15'))->toBe('Après-midi Matin Après-midi')
        // Before the team had a cycle, and people without a team: the usual hours.
        ->and(planned($this->user, '2026-05-29'))->toBe("Horaire de l'entreprise")
        ->and(works($this->user, '2026-06-13'))->toBeTrue()
        ->and(works(User::factory()->create(), '2026-06-13'))->toBeFalse();
});

test('a cycle that is not made of weeks moves through them', function () {
    // Two mornings, two nights, two days off.
    [$m, $n] = [$this->shift('Matin', '06:00', '14:00')->id, $this->shift('Nuit', '22:00', '06:00')->id];
    $cycle = WorkCycle::create(['name' => 'Continu', 'weekly' => false, 'works_holidays' => true, 'days' => [$m, $m, $n, $n, null, null]]);
    $team = WorkTeam::create(['name' => 'A']);
    $team->join($this->user, '2026-06-01');
    $cycle->assign($team, '2026-06-03', firstDay: 4);

    expect(planned($this->user, '2026-06-03', '2026-06-04', '2026-06-05', '2026-06-06', '2026-06-07', '2026-06-08', '2026-06-09'))
        ->toBe('- - Matin Matin Nuit Nuit -')
        // 14 weeks later, to the day: 98 days is 16 cycles and 2 days.
        ->and(planned($this->user, '2026-09-09', '2026-09-11'))->toBe('Matin Nuit');
});

test('public holidays: off, unless the cycle works on them; never a day of leave', function () {
    $site = Site::create(['name' => 'Agadir']);
    Holiday::create(['name' => 'Fête locale', 'date' => '2026-06-17', 'recurring' => false, 'site_id' => $site->id]);
    $cycle = $this->twoShifts();
    $team = WorkTeam::create(['name' => 'A']);
    $team->join($this->user, '2026-06-01');
    $team->join($local = User::factory()->create(['site_id' => $site->id]), '2026-06-01');
    $cycle->assign($team, '2026-06-01');

    expect(planned($this->user, '2026-07-30', '2026-06-17'))->toBe('- Matin')
        ->and(planned($local, '2026-06-17'))->toBe('-');

    $cycle->update(['works_holidays' => true]);
    $cycle->applyFrom('2026-06-10');
    $day = app(WorkPlanning::class)->dayOf($local, Carbon::parse('2026-06-17'));
    expect($day->shift->name)->toBe('Matin')
        ->and($day->holiday)->toBeTrue()
        ->and(works($local, '2026-06-17'))->toBeFalse()
        ->and(works($this->user, '2026-06-17'))->toBeTrue();
});

test('the period that started last wins, and hands back when it ends', function () {
    $cycle = $this->twoShifts();
    $short = WorkCycle::create(['name' => 'Ramadan', 'weekly' => true,
        'days' => [...array_fill(0, 5, $this->shift('Ramadan', '09:00', '15:00')->id), null, null]]);
    $team = WorkTeam::create(['name' => 'A']);
    $team->join($this->user, '2026-06-01');
    $cycle->assign($team, '2026-06-01');
    $short->assign($team, '2026-06-09', '2026-06-12', firstDay: 1);
    $short->assign(null, '2026-06-08', '2026-06-14');
    $colleague = User::factory()->create();

    expect(planned($this->user, '2026-06-08', '2026-06-09', '2026-06-12', '2026-06-13'))->toBe('Après-midi Ramadan Ramadan Après-midi')
        // Hours of the whole company: only for people without a team.
        ->and(planned($colleague, '2026-06-05', '2026-06-08', '2026-06-13', '2026-06-15'))
        ->toBe("Horaire de l'entreprise Ramadan - Horaire de l'entreprise")
        ->and(planned(null, '2026-06-08'))->toBe('Ramadan');
});

test('new hours apply from a day on: the days before keep theirs', function () {
    $cycle = $this->twoShifts();
    $team = WorkTeam::create(['name' => 'A']);
    $team->join($this->user, '2026-06-01');
    $period = $cycle->assign($team, '2026-06-01');
    $hours = fn (string $date) => app(WorkPlanning::class)->dayOf($this->user, Carbon::parse($date))->shift?->hours();

    $morning = WorkShift::firstWhere('name', 'Matin');
    $morning->update(['starts_at' => '07:00', 'ends_at' => '15:00']);
    $morning->applyFrom('2026-06-17');
    expect($hours('2026-06-16'))->toBe('06:00–14:00')
        ->and($hours('2026-06-17'))->toBe('07:00–15:00')
        ->and($hours('2026-06-22'))->toBe('14:00–22:00')
        ->and($hours('2026-06-29'))->toBe('07:00–15:00')
        ->and($period->fresh()->versions)->toHaveCount(2);

    // Earlier than the last change: both versions after that day follow.
    $morning->update(['starts_at' => '05:00', 'ends_at' => '13:00']);
    $morning->applyFrom('2026-06-16');
    expect([$hours('2026-06-15'), $hours('2026-06-16'), $hours('2026-06-17')])->toBe(['06:00–14:00', '05:00–13:00', '05:00–13:00']);

    // Saturdays off from July.
    $cycle->update(['days' => array_map(fn ($id, $i) => $i % 7 === 5 ? null : $id, $cycle->days, array_keys($cycle->days))]);
    $cycle->applyFrom('2026-07-01');
    expect($hours('2026-06-27'))->toBe('14:00–22:00')->and($hours('2026-07-04'))->toBeNull();
});

test('changing team: one at a time, from a day on', function () {
    $cycle = $this->twoShifts();
    [$a, $b, $c] = [WorkTeam::create(['name' => 'A']), WorkTeam::create(['name' => 'B']), WorkTeam::create(['name' => 'C'])];
    $a->join($this->user, '2026-06-01');
    $b->join($this->user, '2026-07-01');
    $cycle->assign($a, '2026-06-01');

    $c->join($this->user, '2026-06-15');   // before the change planned to B, which goes
    expect($this->user->workTeams()->get()->map(fn ($m) => [$m->work_team_id, $m->starts_on->toDateString(), $m->ends_on?->toDateString()])->all())
        ->toBe([[$c->id, '2026-06-15', null], [$a->id, '2026-06-01', '2026-06-14']])
        ->and(planned($this->user, '2026-06-13', '2026-06-15'))->toBe("Après-midi Horaire de l'entreprise");
});

test('a day changed for one person comes first', function () {
    $cycle = $this->twoShifts();
    $team = WorkTeam::create(['name' => 'A']);
    $team->join($this->user, '2026-06-01');
    $cycle->assign($team, '2026-06-01');
    $afternoon = WorkShift::firstWhere('name', 'Après-midi');
    $change = fn (string $date, ?WorkShift $shift, bool $extra = false) => ShiftChange::create([
        'user_id' => $this->user->id, 'date' => $date, 'work_shift_id' => $shift?->id, 'shift' => $shift?->snapshot(), 'extra' => $extra]);

    $change('2026-06-16', $afternoon);
    $change('2026-06-17', null);
    $change('2026-06-21', $afternoon, extra: true);
    $change('2026-07-30', $afternoon);

    expect(planned($this->user, '2026-06-15', '2026-06-16', '2026-06-17', '2026-06-21'))->toBe('Matin Après-midi - Après-midi')
        ->and(works($this->user, '2026-06-17'))->toBeFalse()
        // On top of the week: not a day of leave. On a public holiday: planned, but not a day of leave either.
        ->and(works($this->user, '2026-06-21'))->toBeFalse()
        ->and(works($this->user, '2026-07-30'))->toBeFalse()
        ->and(app(WorkPlanning::class)->dayOf($this->user, Carbon::parse('2026-07-30'))->holiday)->toBeTrue()
        ->and(planned(User::factory()->create(), '2026-06-16'))->toBe("Horaire de l'entreprise");
});

test('leave counts the days someone was to work', function () {
    $cycle = $this->twoShifts();
    $team = WorkTeam::create(['name' => 'A']);
    $team->join($this->user, '2026-06-01');
    $cycle->assign($team, '2026-06-01');
    $leaves = app(LeaveCalculator::class);

    // Monday 8 to Sunday 14 June: six days for the team, five for the others.
    expect($leaves->forUser($this->user)->leaveDays('2026-06-08', '2026-06-14'))->toBe(6.0)
        ->and($leaves->forUser($this->user->id)->leaveDays('2026-06-08', '2026-06-14'))->toBe(6.0)
        ->and($leaves->forUser(null)->leaveDays('2026-06-08', '2026-06-14'))->toBe(5.0)
        ->and($leaves->forUser($this->user)->forSite(null)->leaveDays('2026-06-08', '2026-06-14'))->toBe(5.0);
});

test('the leave forms get the same working days as the server', function () {
    $planning = app(WorkPlanning::class);
    expect($planning->calendarOf($this->user))->toBeNull();

    $cycle = $this->twoShifts();
    [$a, $b] = [WorkTeam::create(['name' => 'A']), WorkTeam::create(['name' => 'B'])];
    $a->join($this->user, '2026-06-01');
    $b->join($this->user, '2026-08-05');
    $cycle->assign($a, '2026-06-03', firstDay: 9);
    $cycle->assign($b, '2026-06-01', '2026-12-31');
    $cycle->assign(null, '2026-09-01');
    $cycle->update(['days' => array_map(fn ($id, $i) => $i % 7 === 5 ? null : $id, $cycle->days, array_keys($cycle->days))]);
    $cycle->applyFrom('2026-07-08');
    ShiftChange::create(['user_id' => $this->user->id, 'date' => '2026-06-18', 'shift' => null]);

    $calendar = $planning->calendarOf($this->user);
    $holidays = Holiday::keys();
    for ($day = Carbon::parse('2026-05-20'); $day->lt('2027-02-01'); $day->addDay()) {
        $date = $day->toDateString();
        // What lib/leave.ts does.
        $cycleOf = collect($calendar['cycles'])->first(fn (array $c) => $c['from'] <= $date && ($c['to'] === null || $date <= $c['to']));
        $planned = $calendar['changes'][$date] ?? ($cycleOf
            ? $cycleOf['days'][(int) Carbon::parse($cycleOf['from'])->diffInDays($day) % strlen($cycleOf['days'])] === '1'
            : $day->isWeekday());

        expect($planned && ! in_array($day->format('m-d'), $holidays, true))->toBe(works($this->user, $date), $date);
    }
});
