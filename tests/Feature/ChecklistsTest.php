<?php

use App\Enums\ChecklistKind;
use App\Enums\Role;
use App\Models\Checklist;
use App\Models\ChecklistTask;
use App\Models\ChecklistTemplateItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.1a: arrival and departure checklists. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->manager = User::factory()->create(['role' => Role::User]);
    $this->employee = User::factory()->create(['role' => Role::User, 'manager_id' => $this->manager->id, 'hire_date' => '2026-07-01']);
});

function startChecklist(User $by, User $employee, string $kind = 'arrivee', string $date = '2026-07-01')
{
    return test()->actingAs($by)->post("/admin/users/{$employee->id}/checklists", ['kind' => $kind, 'reference_date' => $date]);
}

function taskOwnedBy(Checklist $checklist, string $owner): ChecklistTask
{
    return $checklist->tasks()->where('owner', $owner)->firstOrFail();
}

test('starting an arrival checklist copies the default template, due dates counted from the hire date', function () {
    startChecklist($this->hr, $this->employee)->assertSessionHasNoErrors();

    $checklist = $this->employee->checklists()->firstOrFail();
    $defaults = ChecklistKind::Arrival->defaults();

    expect($checklist->kind)->toBe(ChecklistKind::Arrival)
        ->and($checklist->tasks)->toHaveCount(count($defaults))
        ->and($checklist->tasks->firstWhere('title', 'Préparer et faire signer le contrat de travail')->due_on->toDateString())->toBe('2026-06-24')
        ->and($checklist->tasks->firstWhere('title', 'Faire le point après un mois')->due_on->toDateString())->toBe('2026-07-31')
        // The company now has its template, both kinds.
        ->and(ChecklistTemplateItem::count())->toBe(count($defaults) + count(ChecklistKind::Departure->defaults()));
});

test('a second open checklist of the same kind is refused, and HR cannot start their own', function () {
    startChecklist($this->hr, $this->employee)->assertSessionHasNoErrors();
    startChecklist($this->hr, $this->employee)->assertSessionHasErrors('kind');
    startChecklist($this->hr, $this->employee, 'depart', '2026-12-31')->assertSessionHasNoErrors();

    startChecklist($this->hr, $this->hr)->assertForbidden();
    startChecklist($this->employee, $this->manager)->assertForbidden();
});

test('each task is ticked by its owner or HR, nobody else', function () {
    $person = User::factory()->create(['role' => Role::User, 'name' => 'Ismail Informatique']);
    $this->actingAs($this->hr)->post('/admin/checklist-template', [
        'kind' => 'arrivee', 'title' => 'Créer le compte de messagerie', 'owner' => 'person', 'owner_user_id' => $person->id, 'due_days' => -2,
    ])->assertSessionHasNoErrors();
    startChecklist($this->hr, $this->employee);
    $checklist = $this->employee->checklists()->firstOrFail();
    $other = User::factory()->create(['role' => Role::User]);

    $managerTask = taskOwnedBy($checklist, 'manager');
    $employeeTask = taskOwnedBy($checklist, 'employee');
    $personTask = taskOwnedBy($checklist, 'person');
    $hrTask = taskOwnedBy($checklist, 'rh');

    expect($personTask->owner_user_id)->toBe($person->id)->and($personTask->due_on->toDateString())->toBe('2026-06-29');

    foreach ([$managerTask, $employeeTask, $personTask, $hrTask] as $task) {
        $this->actingAs($other)->put("/checklist-tasks/{$task->id}/toggle")->assertForbidden();
    }
    $this->actingAs($this->employee)->put("/checklist-tasks/{$managerTask->id}/toggle")->assertForbidden();
    $this->actingAs($this->manager)->put("/checklist-tasks/{$hrTask->id}/toggle")->assertForbidden();

    $this->actingAs($this->manager)->put("/checklist-tasks/{$managerTask->id}/toggle")->assertRedirect();
    $this->actingAs($this->employee)->put("/checklist-tasks/{$employeeTask->id}/toggle")->assertRedirect();
    $this->actingAs($person)->put("/checklist-tasks/{$personTask->id}/toggle")->assertRedirect();
    $this->actingAs($this->hr)->put("/checklist-tasks/{$hrTask->id}/toggle")->assertRedirect();

    expect($managerTask->fresh()->done_by)->toBe($this->manager->id)
        ->and($employeeTask->fresh()->done_at)->not->toBeNull()
        ->and($personTask->fresh()->done_at)->not->toBeNull()
        ->and($hrTask->fresh()->done_by)->toBe($this->hr->id);
});

test('on their own checklist, HR only ticks what is theirs as the employee', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $this->hr->update(['manager_id' => $admin->id]);
    startChecklist($admin, $this->hr);
    $checklist = $this->hr->checklists()->firstOrFail();

    $this->actingAs($this->hr)->put('/checklist-tasks/'.taskOwnedBy($checklist, 'rh')->id.'/toggle')->assertForbidden();
    $this->actingAs($this->hr)->put('/checklist-tasks/'.taskOwnedBy($checklist, 'manager')->id.'/toggle')->assertForbidden();
    $this->actingAs($this->hr)->put('/checklist-tasks/'.taskOwnedBy($checklist, 'employee')->id.'/toggle')->assertRedirect();
});

test('the checklist is complete once every task is done, and open again when one is unticked', function () {
    startChecklist($this->hr, $this->employee);
    $checklist = $this->employee->checklists()->firstOrFail();

    foreach ($checklist->tasks as $task) {
        $this->actingAs($this->hr)->put("/checklist-tasks/{$task->id}/toggle");
    }
    expect($checklist->fresh()->completed_at)->not->toBeNull();

    $this->actingAs($this->hr)->put("/checklist-tasks/{$checklist->tasks->first()->id}/toggle");
    expect($checklist->fresh()->completed_at)->toBeNull();
});

test('the dashboard lists the open tasks assigned to someone, not the HR team\'s', function () {
    startChecklist($this->hr, $this->employee);

    $this->actingAs($this->manager)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->has('checklistTasks', count(array_filter(ChecklistKind::Arrival->defaults(), fn ($row) => $row[1]->value === 'manager')))
        ->where('checklistTasks.0.employee', $this->employee->name)
        ->where('checklistTasks.0.can_tick', true));

    $this->actingAs($this->employee)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->has('checklistTasks', 1)
        ->where('checklistTasks.0.title', 'Lire le règlement intérieur et la notice de protection des données'));

    $this->actingAs($this->hr)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('checklistTasks', 0));
});

test('HR edits the template; a person task needs the person; Paie only reads the page', function () {
    $this->actingAs($this->hr)->post('/admin/checklist-template', ['kind' => 'depart', 'title' => 'Badge', 'owner' => 'person', 'due_days' => 0])
        ->assertSessionHasErrors('owner_user_id');

    $item = ChecklistTemplateItem::forKind(ChecklistKind::Departure)->first();
    $this->actingAs($this->hr)->put("/admin/checklist-template/{$item->id}", ['title' => 'Entretien de sortie', 'owner' => 'rh', 'due_days' => -10])
        ->assertSessionHasNoErrors();
    expect($item->fresh()->title)->toBe('Entretien de sortie');

    $paie = User::factory()->create(['role' => Role::Payroll]);
    $this->actingAs($paie)->get('/admin/arrivees-departs')->assertOk();
    $this->actingAs($paie)->delete("/admin/checklist-template/{$item->id}")->assertForbidden();
    $this->actingAs($this->employee)->get('/admin/arrivees-departs')->assertForbidden();

    $this->actingAs($this->hr)->delete("/admin/checklist-template/{$item->id}")->assertRedirect();
    expect(ChecklistTemplateItem::find($item->id))->toBeNull();
});
