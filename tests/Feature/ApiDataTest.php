<?php

use App\Enums\ApiPermission;
use App\Models\AttendanceRecord;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\Department;
use App\Models\Departure;
use App\Models\Holiday;
use App\Models\Site;
use App\Models\User;
use App\Services\LeaveCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CallsApi;
use Tests\Concerns\PlansShifts;

/*
 * What the API answers (T7): employees, leave, who is away each day, balances.
 * The key itself is tested in ApiAccessTest, other companies in ApiIsolationTest.
 */

uses(RefreshDatabase::class, CallsApi::class, PlansShifts::class);

// Wednesday 10 June 2026.
beforeEach(fn () => $this->travelTo('2026-06-10 09:00:00'));

function apiWorker(array $attributes = []): User
{
    return User::factory()->create(['hire_date' => '2020-01-01', ...$attributes]);
}

function apiLeave(User $user, string $start, string $end, array $attributes = []): Demande
{
    return createDemandeForTest($user, ['date_debut' => $start, 'date_fin' => $end, 'etat' => 'acceptée', ...$attributes]);
}

/** Everything a list gives, following « next » to the last page. */
function apiWalk(string $key, string $path): array
{
    [$rows, $pages] = [[], 0];
    while ($path !== null) {
        $answer = test()->api($key, $path)->assertOk();
        $rows = [...$rows, ...$answer->json('data')];
        $path = $answer->json('next');
        expect(++$pages)->toBeLessThan(50);
    }

    return $rows;
}

/** The absences in short: "2026-06-08 afternoon", with the person or why when asked. */
function apiDaysOff(array $rows, string ...$with): array
{
    return array_map(fn (array $row) => implode(' ', [$row['date'], $row['part'], ...array_map(fn (string $path) => (string) data_get($row, $path), $with)]), $rows);
}

// ---------------------------------------------------------------- employees

test('an employee is given with their department, site, manager and dates', function () {
    $department = Department::create(['name' => 'Production']);
    $site = Site::create(['name' => 'Usine', 'city' => 'Tanger']);
    $manager = apiWorker();
    $person = apiWorker([
        'name' => 'Salma Bennis', 'matricule' => 'M-012', 'email' => 'salma@atlas.test', 'job_title' => 'Opératrice', 'hire_date' => '2024-03-01',
        'department_id' => $department->id, 'site_id' => $site->id, 'manager_id' => $manager->id,
    ]);
    $key = $this->apiKey();
    $record = [
        'id' => $person->id, 'matricule' => 'M-012', 'name' => 'Salma Bennis', 'email' => 'salma@atlas.test', 'job_title' => 'Opératrice',
        'department' => ['id' => $department->id, 'name' => 'Production'], 'site' => ['id' => $site->id, 'name' => 'Usine'],
        'manager_id' => $manager->id, 'hired_on' => '2024-03-01', 'last_day' => null, 'active' => true, 'updated_at' => '2026-06-10T09:00:00Z',
    ];

    $this->api($key, "/employees/{$person->id}")->assertOk()->assertExactJson(['data' => $record]);
    $this->api($key, '/employees?matricule=M-012')->assertOk()->assertExactJson(['data' => [$record], 'next' => null]);
    $this->api($key, '/employees?matricule=M-01')->assertOk()->assertExactJson(['data' => [], 'next' => null]);

    // Someone with nothing filled in.
    $bare = apiWorker(['hire_date' => null]);
    expect($this->api($key, "/employees/{$bare->id}")->json('data'))->toMatchArray([
        'matricule' => null, 'job_title' => null, 'department' => null, 'site' => null, 'manager_id' => null, 'hired_on' => null,
    ]);
});

test('the list gives active accounts unless asked for those who left, and never someone made anonymous', function () {
    $here = apiWorker();
    $gone = apiWorker(['deactivated_at' => '2026-05-31 23:59:59']);
    $erased = apiWorker(['deactivated_at' => '2020-01-31', 'anonymized_at' => '2026-02-01']);
    $key = $this->apiKey();

    expect(array_column(apiWalk($key, '/employees'), 'id'))->toBe([$here->id])
        ->and(array_column(apiWalk($key, '/employees?status=active'), 'id'))->toBe([$here->id])
        ->and(array_column(apiWalk($key, '/employees?status=left'), 'id'))->toBe([$gone->id])
        ->and(array_column(apiWalk($key, '/employees?status=all'), 'id'))->toBe([$here->id, $gone->id])
        ->and($this->api($key, "/employees/{$gone->id}")->json('data.active'))->toBeFalse();

    $this->api($key, "/employees/{$erased->id}")->assertNotFound();
    $this->api($key, '/employees?status=gone')->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['status']]]);
});

test('updated_since also finds a renamed department or site, a departure and a cancelled one', function () {
    $department = Department::create(['name' => 'Ventes']);
    $site = Site::create(['name' => 'Siège', 'city' => 'Rabat']);
    $unchanged = apiWorker(['department_id' => Department::create(['name' => 'Achats'])->id]);
    $promoted = apiWorker();
    $inDepartment = apiWorker(['department_id' => $department->id]);
    $atSite = apiWorker(['site_id' => $site->id]);
    $leaving = apiWorker();
    $staying = apiWorker();
    $departure = fn (User $user, string $lastDay) => Departure::create(['user_id' => $user->id, 'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => $lastDay]);
    $cancelled = $departure($staying, '2026-07-31');
    $key = $this->apiKey();
    expect($this->api($key, "/employees/{$staying->id}")->json('data.last_day'))->toBe('2026-07-31');

    $this->travelTo('2026-06-11 08:30:00');
    $promoted->update(['job_title' => 'Cheffe d’équipe']);
    $department->update(['name' => 'Commerce']);
    $site->update(['name' => 'Siège social']);
    $departure($leaving, '2026-09-30');
    $cancelled->delete();
    $this->travelTo('2026-06-12 10:00:00');

    $changed = collect(apiWalk($key, '/employees?updated_since=2026-06-11T08:30:00Z'))->keyBy('id');
    expect($changed->keys()->all())->toBe([$promoted->id, $inDepartment->id, $atSite->id, $leaving->id, $staying->id])
        ->and($changed->pluck('updated_at')->unique()->all())->toBe(['2026-06-11T08:30:00Z'])
        ->and($changed[$leaving->id]['last_day'])->toBe('2026-09-30')
        ->and($changed[$staying->id]['last_day'])->toBeNull()
        // The same moment, written in another time zone, then a second later.
        ->and(apiWalk($key, '/employees?updated_since='.urlencode('2026-06-11T09:30:00+01:00')))->toHaveCount(5)
        ->and(apiWalk($key, '/employees?updated_since=2026-06-11T08:30:01Z'))->toBe([])
        ->and(apiWalk($key, '/employees?updated_since=2026-06-10'))->toHaveCount(6);

    expect($this->api($key, "/employees/{$unchanged->id}")->json('data.updated_at'))->toBe('2026-06-10T09:00:00Z');
});

// ------------------------------------------------------------------- leaves

test('a leave request is given without what was written about it', function () {
    $person = apiWorker(['name' => 'Karim Alami', 'matricule' => 'M-7']);
    // From Thursday afternoon to Monday noon: a weekend inside.
    $leave = apiLeave($person, '2026-06-11', '2026-06-15', [
        'date_demande' => '2026-06-01', 'start_half' => true, 'end_half' => true, 'comment' => 'Opération au genou', 'manager_comment' => 'Avis réservé',
    ]);
    $record = [
        'id' => $leave->id, 'employee' => ['id' => $person->id, 'matricule' => 'M-7', 'name' => 'Karim Alami'], 'status' => 'accepted', 'type' => 'annual',
        'starts_on' => '2026-06-11', 'ends_on' => '2026-06-15', 'starts_at_noon' => true, 'ends_at_noon' => true, 'days' => 2.0,
        'requested_on' => '2026-06-01', 'updated_at' => '2026-06-10T09:00:00Z',
    ];

    $this->api($this->apiKey(), "/leaves/{$leave->id}")->assertOk()->assertExactJson(['data' => $record]);
    $this->api($this->apiKey(), '/leaves')->assertOk()->assertExactJson(['data' => [$record], 'next' => null]);

    // Without « Motif des absences », why they are away is not said.
    $key = $this->apiKey(permissions: [ApiPermission::Leaves]);
    $this->api($key, "/leaves/{$leave->id}")->assertOk()->assertExactJson(['data' => [...$record, 'type' => null]]);
    $this->api($key, '/leaves')->assertOk()->assertExactJson(['data' => [[...$record, 'type' => null]], 'next' => null]);
});

test('the days of a leave are counted again at each call', function () {
    $leave = apiLeave(apiWorker(), '2026-06-15', '2026-06-19');
    $key = $this->apiKey();
    expect($this->api($key, "/leaves/{$leave->id}")->json('data.days'))->toBe(5.0);

    Holiday::create(['name' => 'Aïd', 'date' => '2026-06-17', 'recurring' => false]);

    expect($this->api($key, "/leaves/{$leave->id}")->json('data.days'))->toBe(4.0)
        ->and($this->api($key, '/leaves')->json('data.0.days'))->toBe(4.0);
});

test('leave requests are filtered by person, status, dates and change', function () {
    [$one, $two] = [apiWorker(), apiWorker()];
    $may = apiLeave($one, '2026-05-25', '2026-05-29');
    $june = apiLeave($one, '2026-06-22', '2026-06-26', ['etat' => 'en attente']);
    $july = apiLeave($two, '2026-07-01', '2026-07-10', ['etat' => 'annulation demandée']);
    // Kept for the company's figures, of somebody nobody may name any more.
    $erased = apiLeave(apiWorker(['deactivated_at' => '2020-01-31', 'anonymized_at' => '2026-02-01']), '2026-06-22', '2026-06-26');
    $key = $this->apiKey();
    $ids = fn (string $filters = '') => array_column(apiWalk($key, '/leaves'.$filters), 'id');

    expect($ids())->toBe([$may->id, $june->id, $july->id])
        ->and($ids("?employee={$one->id}"))->toBe([$may->id, $june->id])
        ->and($ids('?status=pending'))->toBe([$june->id])
        ->and($ids('?status=cancellation_requested'))->toBe([$july->id])
        ->and($ids('?status=refused'))->toBe([])
        // From the last day of one to the first day of another, both included.
        ->and($ids('?from=2026-05-29&to=2026-06-22'))->toBe([$may->id, $june->id])
        ->and($ids('?from=2026-05-30&to=2026-06-21'))->toBe([])
        ->and($ids('?from=2026-06-27'))->toBe([$july->id]);

    $this->travelTo('2026-06-10 12:00:00');
    $june->update(['etat' => 'acceptée']);
    expect($ids('?updated_since=2026-06-10T12:00:00Z'))->toBe([$june->id])
        ->and($ids('?updated_since=2026-06-10T12:00:01Z'))->toBe([])
        ->and($ids('?updated_since=2026-06-10T09:00:00Z'))->toBe([$may->id, $june->id, $july->id]);

    $this->api($key, "/leaves/{$erased->id}")->assertNotFound();
    foreach (["employee={$erased->user_id}", 'employee=999999', 'employee=x', 'status=acceptée', 'from=2026-06-31', 'from=2026-06-10&to=2026-06-09'] as $wrong) {
        $this->api($key, "/leaves?{$wrong}")->assertStatus(422);
    }
});

test('a deleted request is announced by its number', function () {
    $person = apiWorker();
    $kept = apiLeave($person, '2026-06-15', '2026-06-16');
    $first = apiLeave($person, '2026-06-22', '2026-06-23');
    $second = apiLeave($person, '2026-06-29', '2026-06-30');
    $key = $this->apiKey();
    $this->api($key, '/leaves/deleted')->assertOk()->assertExactJson(['data' => [], 'next' => null]);

    // The older one last: the order is that of the deletions.
    $this->travelTo('2026-06-11 08:00:00');
    $second->delete();
    $this->travelTo('2026-06-12 08:00:00');
    $first->delete();

    $gone = [['id' => $second->id, 'deleted_at' => '2026-06-11T08:00:00Z'], ['id' => $first->id, 'deleted_at' => '2026-06-12T08:00:00Z']];
    expect(apiWalk($key, '/leaves/deleted'))->toBe($gone)
        ->and(apiWalk($key, '/leaves/deleted?limit=1'))->toBe($gone)
        ->and(apiWalk($key, '/leaves/deleted?deleted_since=2026-06-12T08:00:00Z'))->toBe([$gone[1]])
        ->and(array_column(apiWalk($key, '/leaves'), 'id'))->toBe([$kept->id]);
    $this->api($key, "/leaves/{$first->id}")->assertNotFound();
});

// ----------------------------------------------------------------- absences

test('someone on leave is away on the days they were due to work', function () {
    Holiday::create(['name' => 'Aïd', 'date' => '2026-06-16', 'recurring' => false]);
    $site = Site::create(['name' => 'Usine', 'city' => 'Tanger']);
    Holiday::create(['name' => 'Moussem', 'date' => '2026-06-17', 'recurring' => false, 'site_id' => $site->id]);
    $person = apiWorker(['name' => 'Karim Alami', 'matricule' => 'M-7']);
    // Thursday afternoon to the next Thursday at noon.
    $leave = apiLeave($person, '2026-06-11', '2026-06-18', ['start_half' => true, 'end_half' => true]);
    $atSite = apiWorker(['site_id' => $site->id]);
    apiLeave($atSite, '2026-06-15', '2026-06-18');
    // A team that works on Saturdays and on public holidays: those are never days of leave, even there.
    $inTeam = apiWorker();
    $this->plan($inTeam, $this->weekOf($this->shift('Jour', '08:00', '16:00'), 6, worksHolidays: true));
    apiLeave($inTeam, '2026-06-12', '2026-06-16');
    $key = $this->apiKey();

    $rows = apiWalk($key, '/absences?from=2026-06-01&to=2026-06-30');
    $of = fn (User $user) => apiDaysOff(array_values(array_filter($rows, fn (array $row) => $row['employee']['id'] === $user->id)));
    expect($of($person))->toBe(['2026-06-11 afternoon', '2026-06-12 full', '2026-06-15 full', '2026-06-17 full', '2026-06-18 morning'])
        ->and($of($atSite))->toBe(['2026-06-15 full', '2026-06-18 full'])
        ->and($of($inTeam))->toBe(['2026-06-12 full', '2026-06-13 full', '2026-06-15 full'])
        ->and($rows[0])->toBe([
            'date' => '2026-06-11', 'employee' => ['id' => $person->id, 'matricule' => 'M-7', 'name' => 'Karim Alami'],
            'part' => 'afternoon', 'kind' => 'leave', 'type' => 'annual', 'leave_id' => $leave->id,
        ]);
});

test('only leave that keeps someone away counts, and a sick leave from the day it is declared', function () {
    $monday = ['2026-06-15', '2026-06-15'];
    foreach (['en attente', 'validée manager', 'refusée', 'annulée'] as $status) {
        apiLeave(apiWorker(), ...[...$monday, ['etat' => $status]]);
    }
    $asked = apiLeave(apiWorker(), ...[...$monday, ['etat' => 'annulation demandée']]);
    $sick = apiLeave(apiWorker(), ...[...$monday, ['etat' => 'en attente', 'type_conge' => 'maladie']]);
    apiLeave(apiWorker(), ...[...$monday, ['etat' => 'refusée', 'type_conge' => 'maladie']]);

    $rows = apiWalk($this->apiKey(), '/absences?from=2026-06-15');
    expect(array_column($rows, 'leave_id'))->toBe([$asked->id, $sick->id])
        ->and(array_column($rows, 'type'))->toBe(['annual', 'sick']);
});

test('when the company clocks in, a day missed without a leave is an absence too', function () {
    CompanySetting::create(['name' => 'Atlas', 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-04']);
    $clock = fn (User $user, string ...$days) => array_map(fn (string $day) => AttendanceRecord::create(['user_id' => $user->id, 'date' => $day, 'clock_in' => '08:30', 'clock_out' => '18:00']), $days);

    // Missed Thursday 4 and Tuesday 9: Wednesday 3 is before the clock, Wednesday 10 is not over.
    $missing = apiWorker();
    $clock($missing, '2026-06-05', '2026-06-08');
    // A morning of leave, and nobody saw them in the afternoon; the next day they came.
    $half = apiWorker();
    $morning = apiLeave($half, '2026-06-04', '2026-06-04', ['end_half' => true]);
    apiLeave($half, '2026-06-05', '2026-06-05', ['start_half' => true]);
    $clock($half, '2026-06-05', '2026-06-08', '2026-06-09');
    // Two leaves share a day: covered, nothing missing.
    $twice = apiWorker();
    $clock($twice, '2026-06-05', '2026-06-08', '2026-06-09');
    $first = apiLeave($twice, '2026-06-04', '2026-06-04', ['end_half' => true]);
    $second = apiLeave($twice, '2026-06-04', '2026-06-04', ['start_half' => true, 'type_conge' => 'sans_solde']);
    $all = '/absences?from=2026-06-01&to=2026-06-12';

    $rows = apiWalk($this->apiKey(), $all);
    expect(apiDaysOff($rows, 'employee.id', 'kind', 'type', 'leave_id'))->toBe([
        "2026-06-04 full {$missing->id} unjustified  ",
        "2026-06-09 full {$missing->id} unjustified  ",
        "2026-06-04 morning {$half->id} leave annual {$morning->id}",
        "2026-06-04 afternoon {$half->id} unjustified  ",
        "2026-06-05 afternoon {$half->id} leave annual ".($morning->id + 1),
        "2026-06-04 morning {$twice->id} leave annual {$first->id}",
        "2026-06-04 afternoon {$twice->id} leave unpaid {$second->id}",
    ]);

    // Without « Motif des absences »: who and when, and nothing that tells one cause from two.
    $rows = apiWalk($this->apiKey(permissions: [ApiPermission::Absences]), $all);
    expect(apiDaysOff($rows, 'employee.id'))->toBe([
        "2026-06-04 full {$missing->id}", "2026-06-09 full {$missing->id}",
        "2026-06-04 full {$half->id}", "2026-06-05 afternoon {$half->id}",
        "2026-06-04 full {$twice->id}",
    ])->and(array_filter([...array_column($rows, 'kind'), ...array_column($rows, 'type'), ...array_column($rows, 'leave_id')]))->toBe([]);

    // The day before, once over: Wednesday 10 is missed too.
    $this->travelTo('2026-06-11 00:30:00');
    expect(apiDaysOff(apiWalk($this->apiKey(), '/absences?from=2026-06-10&to=2026-06-12'), 'kind'))->toBe(array_fill(0, 3, '2026-06-10 full unjustified'));
});

test('nobody is away before they are hired nor after they left', function () {
    CompanySetting::create(['name' => 'Atlas', 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-01']);
    $hired = apiWorker(['hire_date' => '2026-06-09']);
    $gone = apiWorker(['deactivated_at' => '2026-06-02 23:59:59']);
    apiLeave($gone, '2026-06-01', '2026-06-05');
    // The account is closed the night after the last day.
    $leaving = apiWorker();
    apiLeave($leaving, '2026-06-08', '2026-06-12');
    Departure::create(['user_id' => $leaving->id, 'reason' => 'demission', 'notified_on' => '2026-05-01', 'last_day' => '2026-06-09']);
    foreach (['2026-06-01', '2026-06-02', '2026-06-03', '2026-06-04', '2026-06-05'] as $day) {
        AttendanceRecord::create(['user_id' => $leaving->id, 'date' => $day, 'clock_in' => '08:30', 'clock_out' => '18:00']);
    }
    $erased = apiWorker(['deactivated_at' => '2026-06-05', 'anonymized_at' => '2026-06-09']);
    apiLeave($erased, '2026-06-01', '2026-06-05');
    $before = apiWorker(['deactivated_at' => '2026-05-15 12:00:00']);
    apiLeave($before, '2026-05-11', '2026-06-12');

    expect(apiDaysOff(apiWalk($this->apiKey(), '/absences?from=2026-06-01&to=2026-06-12'), 'employee.id'))->toBe([
        "2026-06-09 full {$hired->id}",
        "2026-06-01 full {$gone->id}", "2026-06-02 full {$gone->id}",
        "2026-06-08 full {$leaving->id}", "2026-06-09 full {$leaving->id}",
    ]);
});

test('absences are asked for 31 days at most, of a person or a department; today by default', function () {
    $department = Department::create(['name' => 'Ventes']);
    [$sales, $other] = [apiWorker(['department_id' => $department->id]), apiWorker()];
    apiLeave($sales, '2026-06-10', '2026-06-11');
    apiLeave($other, '2026-06-09', '2026-06-10');
    $key = $this->apiKey();
    $away = fn (string $filters) => apiDaysOff(apiWalk($key, '/absences'.$filters), 'employee.id');

    expect($away(''))->toBe(["2026-06-10 full {$sales->id}", "2026-06-10 full {$other->id}"])
        ->and($away('?from=2026-06-09'))->toBe(["2026-06-09 full {$other->id}"])
        ->and($away('?to=2026-06-11'))->toBe(["2026-06-10 full {$sales->id}", "2026-06-11 full {$sales->id}", "2026-06-10 full {$other->id}"])
        ->and($away("?employee={$other->id}"))->toBe(["2026-06-10 full {$other->id}"])
        ->and($away("?department={$department->id}&to=2026-06-30"))->toBe(["2026-06-10 full {$sales->id}", "2026-06-11 full {$sales->id}"])
        ->and($away('?from=2026-05-12&to=2026-06-11'))->toHaveCount(4);

    foreach (['from=2026-05-11&to=2026-06-11' => 'to', 'to=2026-06-09' => 'to', 'from=2026-06-11&to=2026-06-10' => 'to', 'from=10/06/2026' => 'from',
        'employee=999999' => 'employee', 'department=999999' => 'department', 'to=' => 'to', 'date=2026-06-10' => 'date'] as $wrong => $field) {
        $this->api($key, "/absences?{$wrong}")->assertStatus(422)->assertJsonStructure(['error' => ['fields' => [$field]]]);
    }
});

// ----------------------------------------------------------------- balances

test('a balance is the one the app shows, for active accounts', function () {
    $person = apiWorker(['name' => 'Karim Alami', 'matricule' => 'M-7', 'hire_date' => '2020-01-01']);
    $person->forceFill(['created_at' => '2025-01-01'])->save();
    apiLeave($person, '2025-06-02', '2025-06-13'); // 10 of last year's 19.5 days
    apiLeave($person, '2026-03-30', '2026-04-01'); // 2 of them carried in, before they expire
    apiLeave($person, '2026-07-06', '2026-07-06', ['end_half' => true]);
    $gone = apiWorker(['deactivated_at' => '2026-05-31']);
    $key = $this->apiKey();

    // Earned at the end of May: 5 months of 19.5 days a year (6 years of service).
    $this->api($key, '/balances')->assertOk()->assertExactJson(['data' => [[
        'employee' => ['id' => $person->id, 'matricule' => 'M-7', 'name' => 'Karim Alami'], 'year' => 2026, 'entitlement' => 19.5, 'earned' => 8.0,
        'used' => 3.5, 'carried_over' => 9.5, 'carried_over_until' => '2026-03-31', 'remaining' => 6.5, 'as_of' => '2026-06-10',
    ]], 'next' => null]);
    expect($this->api($key, "/balances?employee={$person->id}")->json('data'))->toHaveCount(1)
        ->and($this->api($key, "/balances?employee={$gone->id}")->json('data'))->toBe([]);
    $this->api($key, '/balances?employee=999999')->assertStatus(422);

    $app = app(LeaveCalculator::class)->balance($person->fresh());
    expect($app)->toMatchArray(['annualDays' => 19.5, 'earnedDays' => 8.0, 'usedDays' => 3.5, 'carriedDays' => 9.5, 'remainingDays' => 6.5]);
});

test('the balances of many people are those counted one by one', function (string $today) {
    $this->travelTo('2024-06-01 09:00:00');
    $since2024 = fn (array $attributes = []) => apiWorker($attributes);
    $site = Site::create(['name' => 'Usine', 'city' => 'Tanger']);
    Holiday::create(['name' => 'Moussem', 'date' => '2026-03-18', 'recurring' => false, 'site_id' => $site->id]);

    $plain = $since2024();
    // Three years of leave, one that runs over the new year, and one over the day carried days expire.
    $busy = $since2024(['hire_date' => '2010-03-15']);
    foreach ([['2024-08-05', '2024-08-16'], ['2025-02-03', '2025-02-07'], ['2025-12-29', '2026-01-02'], ['2026-03-30', '2026-04-03'], ['2026-12-28', '2027-01-08']] as $dates) {
        apiLeave($busy, ...$dates);
    }
    $halves = $since2024();
    apiLeave($halves, '2025-05-12', '2025-05-13', ['start_half' => true]);
    apiLeave($halves, '2026-02-09', '2026-02-11', ['start_half' => true, 'end_half' => true]);
    // Two days for a wedding or a death; nothing for other kinds of leave; a cancellation nobody has decided on.
    $other = $since2024();
    foreach (['mariage' => '2026-01-19', 'deces' => '2025-10-06', 'maladie' => '2026-02-16', 'sans_solde' => '2026-03-02', 'recuperation' => '2026-03-09'] as $type => $day) {
        apiLeave($other, $day, now()->parse($day)->addDays(3)->toDateString(), ['type_conge' => $type]);
    }
    apiLeave($other, '2026-02-02', '2026-02-06', ['etat' => 'annulation demandée']);
    apiLeave($other, '2026-04-06', '2026-04-10', ['etat' => 'refusée']);
    apiLeave($other, '2026-04-13', '2026-04-17', ['etat' => 'en attente']);
    // More taken than earned.
    $over = $since2024();
    apiLeave($over, '2025-01-06', '2025-02-14');
    apiLeave($over, '2026-01-12', '2026-02-20');
    $atSite = $since2024(['site_id' => $site->id]);
    apiLeave($atSite, '2026-03-16', '2026-03-20');
    // Works on Saturdays since 2 February 2026.
    $inTeam = $since2024();
    $this->plan($inTeam, $this->weekOf($this->shift('Jour', '08:00', '16:00'), 6), '2026-02-02');
    apiLeave($inTeam, '2026-01-26', '2026-02-14');

    $this->travelTo('2026-01-20 09:00:00');
    $new = apiWorker(['hire_date' => '2026-01-20']);
    $undated = apiWorker(['hire_date' => null]);
    // The company gave what was left and taken when it started to use the app.
    $opening = apiWorker(['opening_year' => 2026, 'opening_carried_days' => 4.5, 'opening_taken_days' => 6]);
    apiLeave($opening, '2026-03-23', '2026-03-27');
    $openingBefore = $since2024(['opening_year' => 2025, 'opening_carried_days' => 3, 'opening_taken_days' => 2]);
    $openingBefore->forceFill(['created_at' => '2025-02-01'])->save();
    apiLeave($openingBefore, '2025-03-10', '2025-03-14');

    $this->travelTo($today);
    $people = User::query()->orderBy('id')->get();
    $one = fn (User $user) => app(LeaveCalculator::class)->balance($user);
    $expected = $people->mapWithKeys(fn (User $user) => [$user->id => $one($user)])->all();
    expect($people)->toHaveCount(11);

    // Read once for everybody: as many queries for three people as for all of them.
    $queries = function (int $count) use ($people) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $balances = app(LeaveCalculator::class)->balancesOf($people->take($count));
        DB::disableQueryLog();

        return [$balances, count(DB::getQueryLog())];
    };
    [$some, $forSome] = $queries(3);
    [$all, $forAll] = $queries(11);
    expect($all)->toBe($expected)
        ->and($some)->toBe(array_slice($expected, 0, 3, true))
        ->and($forAll)->toBe($forSome)->toBeLessThan(5);

    // They differ from each other: the test compares something.
    expect(collect($expected)->map(fn (array $balance) => $balance['remainingDays'].'/'.$balance['usedDays'].'/'.$balance['carriedDays'])->unique()->count())->toBeGreaterThan(7)
        ->and($expected[$opening->id])->toMatchArray(['carriedDays' => 4.5, 'openingTakenDays' => 6.0, 'usedDays' => 11.0])
        ->and($expected[$atSite->id]['usedDays'])->toBe(4.0)
        ->and($expected[$other->id]['usedDays'])->toBe(7.0);
})->with(['in January' => '2026-01-25 09:00:00', 'before the carried days expire' => '2026-03-31 23:00:00', 'after' => '2026-04-01 00:00:00', 'in December' => '2026-12-31 18:00:00']);

// ------------------------------------------------------------- every list

/** Seven people with something in every list: each one has a department, a site, a departure and leave. */
function apiSevenPeople(): void
{
    CompanySetting::create(['name' => 'Atlas', 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-08']);
    foreach (range(1, 7) as $i) {
        $person = apiWorker([
            'matricule' => "M-{$i}", 'department_id' => Department::create(['name' => "Service {$i}"])->id, 'site_id' => Site::create(['name' => "Site {$i}", 'city' => 'Rabat'])->id,
        ]);
        $person->forceFill(['created_at' => '2025-01-01'])->save();
        Departure::create(['user_id' => $person->id, 'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => '2026-08-31']);
        AttendanceRecord::create(['user_id' => $person->id, 'date' => '2026-06-08', 'clock_in' => '08:30', 'clock_out' => '18:00']);
        apiLeave($person, '2025-06-02', '2025-06-06');
        apiLeave($person, '2026-06-10', '2026-06-12');
        apiLeave($person, '2026-06-22', '2026-06-23')->delete();
    }
}

test('page after page, a list gives everything once, with the filters it was asked with', function (string $path, int $count) {
    apiSevenPeople();
    $key = $this->apiKey();
    $sign = str_contains($path, '?') ? '&' : '?';

    $all = $this->api($key, $path)->assertOk()->assertJsonPath('next', null)->json('data');
    expect($all)->toHaveCount($count);
    foreach ([1, 2, 7] as $limit) {
        expect(apiWalk($key, "{$path}{$sign}limit={$limit}"))->toBe($all);
    }

    $next = $this->api($key, "{$path}{$sign}limit=2")->json('next');
    parse_str((string) parse_url($path, PHP_URL_QUERY), $filters);
    parse_str((string) parse_url($next, PHP_URL_QUERY), $given);
    expect($given)->toMatchArray([...$filters, 'limit' => '2'])->toHaveKey('after')
        ->and(parse_url($next, PHP_URL_PATH))->toBe('/api/v1'.parse_url($path, PHP_URL_PATH));
})->with([
    'employees' => ['/employees?status=all&updated_since=2026-06-10', 7],
    'leaves' => ['/leaves?status=accepted&from=2026-06-01', 7],
    'deleted leaves' => ['/leaves/deleted?deleted_since=2026-06-10', 7],
    'absences' => ['/absences?from=2026-06-09&to=2026-06-12', 28], // Tuesday missed, then three days of leave
    'balances' => ['/balances', 7],
]);

test('a page of absences may be empty before the last one', function () {
    [$one, $two, $three] = [apiWorker(), apiWorker(), apiWorker()];
    apiLeave($three, '2026-06-10', '2026-06-10');
    $key = $this->apiKey();

    $first = $this->api($key, '/absences?limit=2')->assertOk();
    expect($first->json('data'))->toBe([])->and($first->json('next'))->toEndWith("after={$two->id}")
        ->and(array_column(array_column(apiWalk($key, '/absences?limit=1'), 'employee'), 'id'))->toBe([$three->id]);
});

test('a longer page does not cost more queries', function (string $path) {
    apiSevenPeople();
    $key = $this->apiKey();
    $queries = function (int $limit) use ($key, $path) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = $this->api($key, "{$path}limit={$limit}")->assertOk()->json('data');
        DB::disableQueryLog();
        expect(count($rows))->toBeGreaterThanOrEqual($limit);

        return count(DB::getQueryLog());
    };
    // What is read once and kept (holidays, planning) is read by the first call.
    $queries(1);

    expect($queries(7))->toBe($queries(2));
})->with(['employees' => '/employees?', 'leaves' => '/leaves?', 'deleted leaves' => '/leaves/deleted?', 'absences' => '/absences?from=2026-06-09&to=2026-06-12&', 'balances' => '/balances?']);
