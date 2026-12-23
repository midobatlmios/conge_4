<?php

use App\Enums\Role;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\Holiday;
use App\Models\ShiftChange;
use App\Models\User;
use App\Services\AttendanceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PlansShifts;

uses(RefreshDatabase::class, PlansShifts::class);

// Wednesday 10 June 2026; tracked since the 1st. Usual hours: 08:30–12:30 / 14:00–18:00.
beforeEach(function () {
    $this->travelTo('2026-06-10 09:00:00');
    CompanySetting::create(['name' => 'Atlas', 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-01']);
    $this->user = User::factory()->create(['role' => Role::User, 'hire_date' => '2020-01-01']);
});

function punch(User $user, string $date, string $in, ?string $out): AttendanceRecord
{
    return AttendanceRecord::create(['user_id' => $user->id, 'date' => $date, 'clock_in' => $in, 'clock_out' => $out]);
}

function dayRow(User $user, string $date): array
{
    return app(AttendanceCalculator::class)->days(collect([$user]), now()->parse($date), now()->parse($date))[$user->id][0];
}

test('a night is one day, from the evening to the next morning', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Nuit', '22:00', '06:00')));
    punch($this->user, '2026-06-01', '22:05', '06:00');
    punch($this->user, '2026-06-02', '00:30', '06:00');   // very late: after midnight
    punch($this->user, '2026-06-03', '22:00', '08:00');   // two hours more in the morning
    punch($this->user, '2026-06-04', '20:00', '06:00');   // two hours before: one by day, one at night

    expect(dayRow($this->user, '2026-06-01'))->toMatchArray(['status' => 'present', 'expected' => 480, 'worked' => 475, 'late' => 0])
        ->and(dayRow($this->user, '2026-06-02'))->toMatchArray(['worked' => 330, 'late' => 150])
        ->and(dayRow($this->user, '2026-06-03'))->toMatchArray(['worked' => 600, 'overtime' => ['25' => 120, '50' => 0, '100' => 0]])
        ->and(dayRow($this->user, '2026-06-04')['overtime'])->toBe(['25' => 60, '50' => 60, '100' => 0]);
});

test('the button follows the night: arrival in the evening, departure the next morning', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Nuit', '22:00', '06:00')));
    $press = fn (string $what) => $this->actingAs($this->user)->post("/pointage/{$what}");

    $this->travelTo('2026-06-10 21:58:00');
    $press('arrivee')->assertSessionHas('success');
    $this->travelTo('2026-06-11 03:00:00');
    expect(dayRow($this->user, '2026-06-10')['status'])->toBe('in_progress');
    $press('arrivee')->assertSessionHas('error');
    $this->travelTo('2026-06-11 06:03:00');
    $press('depart')->assertSessionHas('success', 'Départ pointé à 06:03. Bonne journée !');
    expect(AttendanceRecord::sole())->clock_in->toBe('21:58')->clock_out->toBe('06:03')
        ->and(dayRow($this->user, '2026-06-10')['worked'])->toBe(485);

    // Not again for tonight before 18:00.
    $press('arrivee')->assertSessionHas('error', 'Votre journée commence à 22:00 : vous pourrez pointer à partir de 18:00.');
    $press('depart')->assertSessionHas('error');
    $this->actingAs($this->user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('attendance.action', null)->where('attendance.opens_at', '18:00')->where('attendance.shift.hours', '22:00–06:00'));
    expect(AttendanceRecord::count())->toBe(1);

    // Late, after midnight: still last evening's shift.
    $this->travelTo('2026-06-12 00:20:00');
    expect(dayRow($this->user, '2026-06-11')['status'])->toBe('not_yet');
    $press('arrivee')->assertSessionHas('success');
    expect(AttendanceRecord::latest('id')->first()->date->toDateString())->toBe('2026-06-11');

    // Not coming at all: absent once the night is over.
    $this->travelTo('2026-06-13 05:59:00');
    expect(dayRow($this->user, '2026-06-12')['status'])->toBe('not_yet');
    $this->travelTo('2026-06-13 06:01:00');
    expect(dayRow($this->user, '2026-06-12')['status'])->toBe('absent');
});

test('a shift that starts at midnight is clocked from the evening before', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Nuit', '00:00', '08:00'), 7));

    $this->travelTo('2026-06-10 23:45:00');
    $this->actingAs($this->user)->post('/pointage/arrivee')->assertSessionHas('success');
    $this->travelTo('2026-06-11 08:05:00');
    $this->actingAs($this->user)->post('/pointage/depart')->assertSessionHas('success');

    expect(AttendanceRecord::sole()->date->toDateString())->toBe('2026-06-11')
        ->and(dayRow($this->user, '2026-06-11'))->toMatchArray(['status' => 'present', 'worked' => 500, 'late' => 0])
        ->and(dayRow($this->user, '2026-06-11')['overtime'])->toBe(['25' => 5, '50' => 15, '100' => 0]);
});

test('a forgotten departure does not hold back the next arrival', function () {
    $this->plan($this->user, $this->twoShifts(), firstDay: 7);   // afternoons from 1 June, mornings from the 8th
    ShiftChange::create(['user_id' => $this->user->id, 'date' => '2026-06-09', 'shift' => $this->shift('Soir', '14:00', '22:00')->snapshot()]);
    punch($this->user, '2026-06-09', '14:00', null);

    // 04:00: two hours before their next shift, they are not at work since yesterday 14:00.
    $this->travelTo('2026-06-10 04:01:00');
    $this->actingAs($this->user)->post('/pointage/arrivee')->assertSessionHas('success');
    expect(AttendanceRecord::orderBy('date')->get()->map(fn ($r) => $r->date->toDateString().' '.$r->clock_in)->all())
        ->toBe(['2026-06-09 14:00', '2026-06-10 04:01']);

    // Someone working late on the usual hours can clock out after midnight; from 16 hours on, it was forgotten.
    $other = User::factory()->create(['hire_date' => '2020-01-01']);
    $record = punch($other, '2026-06-09', '14:00', null);
    $this->travelTo('2026-06-10 00:40:00');
    $this->actingAs($other)->post('/pointage/depart')->assertSessionHas('success');
    expect($record->fresh()->clock_out)->toBe('00:40')
        ->and(dayRow($other, '2026-06-09'))->toMatchArray(['worked' => 640, 'expected' => 480])
        ->and(dayRow($other, '2026-06-09')['overtime'])->toBe(['25' => 0, '50' => 160, '100' => 0]);

    $record->fresh()->update(['clock_out' => null]);
    $this->travelTo('2026-06-10 06:00:00');
    $this->actingAs($other)->post('/pointage/depart')->assertSessionHas('error');
    expect(dayRow($other, '2026-06-09')['status'])->toBe('missing_out');
});

test('overtime and absences are counted against each person’s own hours', function () {
    $this->plan($this->user, $this->twoShifts());
    $other = User::factory()->create(['hire_date' => '2020-01-01']);
    foreach ([$this->user, $other] as $person) {
        punch($person, '2026-06-02', '06:00', '15:00');
        punch($person, '2026-06-06', '06:00', '14:00');   // Saturday
    }

    expect(dayRow($this->user, '2026-06-02'))->toMatchArray(['worked' => 540, 'overtime' => ['25' => 60, '50' => 0, '100' => 0]])
        ->and(dayRow($this->user, '2026-06-02')['shift']['name'])->toBe('Matin')
        ->and(dayRow($other, '2026-06-02'))->toMatchArray(['worked' => 480 - 30, 'overtime' => ['25' => 0, '50' => 0, '100' => 0], 'shift' => null])
        // The team works on Saturdays; for the others it is a day off.
        ->and(dayRow($this->user, '2026-06-06')['overtime'])->toBe(['25' => 0, '50' => 0, '100' => 0])
        ->and(dayRow($other, '2026-06-06')['overtime'])->toBe(['25' => 0, '50' => 480, '100' => 0]);
});

test('a day off, and a shift asked on top of the week', function () {
    $this->plan($this->user, $this->twoShifts());
    $long = $this->shift('Renfort', '14:00', '23:00', '18:00', '18:30');
    ShiftChange::create(['user_id' => $this->user->id, 'date' => '2026-06-03', 'shift' => null]);
    ShiftChange::create(['user_id' => $this->user->id, 'date' => '2026-06-07', 'shift' => $long->snapshot(), 'extra' => true]);
    ShiftChange::create(['user_id' => $this->user->id, 'date' => '2026-05-31', 'shift' => $long->snapshot(), 'extra' => true]);
    punch($this->user, '2026-06-07', '14:30', '23:00');

    expect(dayRow($this->user, '2026-06-03'))->toMatchArray(['status' => 'rest', 'expected' => 0])
        // The planned break is left out; two hours at night; no lateness, nothing expected.
        ->and(dayRow($this->user, '2026-06-07'))->toMatchArray(['worked' => 480, 'late' => 0, 'expected' => 0, 'extra' => true])
        ->and(dayRow($this->user, '2026-06-07')['overtime'])->toBe(['25' => 0, '50' => 360, '100' => 120]);

    AttendanceRecord::query()->delete();
    expect(dayRow($this->user, '2026-06-07')['status'])->toBe('rest');
});

test('work on a public holiday is counted apart for a team planned on it', function () {
    Holiday::create(['name' => 'Fête', 'date' => '2026-06-04', 'recurring' => false]);
    $this->plan($this->user, $this->weekOf($this->shift('Matin', '06:00', '14:00'), 6, worksHolidays: true));
    $stayed = User::factory()->create(['hire_date' => '2020-01-01']);
    $this->plan($stayed, App\Models\WorkCycle::sole());
    $usual = User::factory()->create(['hire_date' => '2020-01-01']);
    punch($this->user, '2026-06-04', '06:00', '15:00');
    punch($usual, '2026-06-04', '09:00', '11:00');

    expect(dayRow($this->user, '2026-06-04'))->toMatchArray(['holiday' => 540, 'worked' => 540, 'expected' => 480, 'overtime' => ['25' => 60, '50' => 0, '100' => 0]])
        ->and(dayRow($stayed, '2026-06-04'))->toMatchArray(['status' => 'rest', 'expected' => 0, 'holiday' => 0])
        // Not planned: overtime, as on any day off.
        ->and(dayRow($usual, '2026-06-04'))->toMatchArray(['holiday' => 0, 'overtime' => ['25' => 0, '50' => 120, '100' => 0]])
        ->and(app(AttendanceCalculator::class)->totals([dayRow($this->user, '2026-06-04')])['holiday'])->toBe(540);
});

test('half a day of leave takes the shift before or after its break', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Nuit', '22:00', '06:00', '02:00', '02:30')));
    Demande::create(['user_id' => $this->user->id, 'type_conge' => 'annuel', 'date_debut' => '2026-06-02', 'date_fin' => '2026-06-03',
        'start_half' => true, 'end_half' => true, 'date_demande' => '2026-05-01', 'etat' => 'acceptée']);
    punch($this->user, '2026-06-02', '22:00', '02:00');
    punch($this->user, '2026-06-03', '02:35', '06:00');

    expect(dayRow($this->user, '2026-06-02'))->toMatchArray(['leave_part' => 'afternoon_off', 'expected' => 240, 'worked' => 240, 'late' => 0])
        ->and(dayRow($this->user, '2026-06-03'))->toMatchArray(['leave_part' => 'morning_off', 'expected' => 210, 'worked' => 205, 'late' => 0]);
});

test('a correction may end the next morning for a night, not for a day', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Nuit', '22:00', '06:00')));
    $ask = fn (User $user, string $in, string $out) => $this->actingAs($user)
        ->post('/pointage/corrections', ['date' => '2026-06-08', 'clock_in' => $in, 'clock_out' => $out, 'reason' => 'Oubli']);

    $ask($this->user, '22:00', '06:15')->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create(['role' => Role::Hr]))->put('/pointage/corrections/'.AttendanceCorrection::sole()->id.'/approve')->assertSessionHas('success');
    expect(dayRow($this->user, '2026-06-08'))->toMatchArray(['worked' => 495, 'source' => 'correction']);

    $other = User::factory()->create(['hire_date' => '2020-01-01']);
    $ask($other, '08:30', '08:00')->assertSessionHasErrors(['clock_out' => "Le départ doit suivre l'arrivée."]);
    $ask($other, '08:30', '08:30')->assertSessionHasErrors('clock_out');
    $ask($other, '08:30', '18:30')->assertSessionHasNoErrors();
});

test('HR’s board does not wait for a shift that starts later', function () {
    $this->plan($this->user, $this->twoShifts(), firstDay: 0);   // afternoons this week
    $hr = User::factory()->create(['role' => Role::Hr, 'name' => 'RH', 'hire_date' => '2020-01-01']);
    $names = fn () => collect(App\Http\Controllers\AttendanceReportController::today(app(AttendanceCalculator::class))['not_yet'])->pluck('id')->all();

    expect($names())->toBe([$hr->id]);
    $this->travelTo('2026-06-10 14:00:00');
    expect($names())->toEqualCanonicalizing([$hr->id, $this->user->id]);
});
