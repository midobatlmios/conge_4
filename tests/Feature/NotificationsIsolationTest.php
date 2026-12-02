<?php

use App\Enums\LeaveStatus;
use App\Models\Demande;
use App\Models\Department;
use App\Models\User;
use App\Notifications\HrDailySummary;
use App\Notifications\ManagerPendingReminder;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TwoCompanies;

/* 8.19: reminders and queued work never mix companies. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** A request submitted a week ago, in the current company: waiting for the manager, or (approved by them) for HR. */
function waitingFor(User $employee, LeaveStatus $status = LeaveStatus::Pending): void
{
    Demande::create([
        'user_id' => $employee->id, 'type_conge' => 'annuel', 'date_debut' => '2026-07-06', 'date_fin' => '2026-07-07',
        'date_demande' => '2026-06-03', 'etat' => $status,
    ]);
}

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-06-03 09:00');
    $current = app(CurrentCompany::class);

    // A: one request waiting for its manager (A's HR), one for HR.
    $current->run($this->a->company, function () {
        $this->a->employee->forceFill(['manager_id' => $this->a->hr->id, 'name' => 'Karim Atlas'])->save();
        waitingFor($this->a->employee);
        waitingFor(User::factory()->forCompany($this->a->company)->create(['name' => 'Nadia Atlas']), LeaveStatus::ManagerApproved);
    });
    // B: one for its manager (B's HR), two for HR.
    $current->run($this->b->company, function () {
        $this->b->employee->forceFill(['manager_id' => $this->b->hr->id, 'name' => 'Salma Bennani'])->save();
        waitingFor($this->b->employee);
        foreach (['Omar Bennani', 'Rita Bennani'] as $name) {
            waitingFor(User::factory()->forCompany($this->b->company)->create(['name' => $name]), LeaveStatus::ManagerApproved);
        }
    });
    $this->travelTo('2026-06-10 08:00');
});

test('each company\'s HR summary and manager reminders list only its own people', function () {
    $this->artisan('reminders:send')->assertSuccessful();

    $text = fn ($notification, User $to) => json_encode([$notification->toArray($to), $notification->toMail($to)->toArray()], JSON_UNESCAPED_UNICODE);

    Notification::assertSentTo($this->a->admin, HrDailySummary::class, fn ($n) => str_contains($n->toArray($this->a->admin)['comment'], 'Demandes en attente de décision : 1')
        && ! str_contains($text($n, $this->a->admin), 'Bennani'));
    Notification::assertSentTo($this->b->admin, HrDailySummary::class, fn ($n) => str_contains($n->toArray($this->b->admin)['comment'], 'Demandes en attente de décision : 2')
        && ! str_contains($text($n, $this->b->admin), 'Atlas'));

    Notification::assertSentTo($this->a->hr, ManagerPendingReminder::class, fn ($n) => str_contains($text($n, $this->a->hr), 'Karim Atlas')
        && ! str_contains($text($n, $this->a->hr), 'Bennani'));
    Notification::assertSentTo($this->b->hr, ManagerPendingReminder::class, fn ($n) => str_contains($text($n, $this->b->hr), 'Salma Bennani')
        && ! str_contains($text($n, $this->b->hr), 'Karim Atlas'));
});

test('reminder logs carry the company of the person reminded', function () {
    $this->artisan('reminders:send')->assertSuccessful();

    $byCompany = DB::table('reminder_logs')->join('users', 'users.id', '=', 'reminder_logs.user_id')
        ->get(['reminder_logs.company_id as log_company', 'users.company_id as user_company']);

    expect($byCompany)->not->toBeEmpty()
        ->and($byCompany->every(fn ($row) => $row->log_company === $row->user_company))->toBeTrue();
});

test('a queued job runs in the company it was dispatched from, even in a worker with no one signed in', function () {
    config(['queue.default' => 'database']);
    $current = app(CurrentCompany::class);
    $current->run($this->b->company, function () {
        Department::create(['name' => 'Atelier Bennani']);
        dispatch(fn () => Cache::put('job-saw', [app(CurrentCompany::class)->id(), Department::pluck('name')->all()]));
    });

    expect($current->id())->toBeNull(); // the worker below starts with no company
    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();

    expect(Cache::get('job-saw'))->toBe([$this->b->company->id, ['Atelier Bennani']])
        ->and($current->id())->toBeNull(); // and leaves none behind
});
