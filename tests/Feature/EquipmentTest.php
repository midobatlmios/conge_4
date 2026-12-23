<?php

use App\Enums\ChecklistKind;
use App\Enums\Role;
use App\Http\Controllers\ChecklistController;
use App\Models\ChecklistTask;
use App\Models\ChecklistTemplateItem;
use App\Models\CompanySetting;
use App\Models\Departure;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentHandover;
use App\Models\EquipmentItem;
use App\Models\User;
use App\Services\HrTodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.6: equipment handed out and returned, its papers, and the departure checklist. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Karim Alaoui']);
    $this->laptop = EquipmentItem::create(['kind' => 'ordinateur', 'name' => 'Dell 5440', 'reference' => 'SN-1']);
    $this->badge = EquipmentItem::create(['kind' => 'badge', 'name' => 'Badge siège', 'reference' => '042']);
});

function handOver(User $by, User $employee, EquipmentItem ...$items)
{
    return test()->actingAs($by)->post('/admin/materiel/remises', [
        'user_id' => $employee->id, 'handed_on' => '2026-06-15',
        'items' => array_map(fn (EquipmentItem $item) => ['id' => $item->id, 'condition' => 'bon'], $items),
    ]);
}

function takeBack(EquipmentItem $item, array $data = [])
{
    return test()->put("/admin/materiel/affectations/{$item->current()->value('id')}/retour", ['returned_on' => '2026-06-15', 'condition_in' => 'bon', ...$data]);
}

test('several items are handed out on one paper, returned one by one', function () {
    handOver($this->hr, $this->employee, $this->laptop, $this->badge)->assertSessionHasNoErrors();
    $handover = EquipmentHandover::sole();
    expect($handover->assignments)->toHaveCount(2)
        ->and(EquipmentItem::available()->count())->toBe(0);

    // Already out: to nobody else.
    handOver($this->hr, $this->hr, $this->laptop)->assertSessionHasErrors('items');
    expect(EquipmentHandover::count())->toBe(1);

    takeBack($this->laptop)->assertSessionHasNoErrors();
    expect(EquipmentItem::available()->pluck('id')->all())->toBe([$this->laptop->id]);
    $this->get('/admin/materiel')->assertInertia(fn (Assert $page) => $page
        ->where('items.0.holder', 'Karim Alaoui')->where('items.1.holder', null));

    // Part of it came back: the handover stays in the history.
    $this->delete("/admin/materiel/remises/{$handover->id}")->assertSessionHasErrors('handover');
});

test('a lost item leaves the stock; an item out cannot be retired, one with a history cannot be deleted', function () {
    handOver($this->hr, $this->employee, $this->laptop);
    $this->put("/admin/materiel/{$this->laptop->id}/sortir")->assertSessionHasErrors('item');
    $this->delete("/admin/materiel/{$this->laptop->id}")->assertSessionHasErrors('item');

    takeBack($this->laptop, ['condition_in' => 'perdu'])->assertSessionHasNoErrors();
    expect($this->laptop->fresh()->retired_on)->not->toBeNull();
    handOver($this->hr, $this->employee, $this->laptop)->assertSessionHasErrors('items');

    $this->put("/admin/materiel/{$this->laptop->id}/remettre");
    handOver($this->hr, $this->employee, $this->laptop)->assertSessionHasNoErrors();
    $this->delete("/admin/materiel/{$this->badge->id}")->assertSessionHasNoErrors();
});

test('a serial number is used once per kind of equipment', function () {
    $this->actingAs($this->hr)->post('/admin/materiel', ['kind' => 'ordinateur', 'name' => 'Autre', 'reference' => 'SN-1'])->assertSessionHasErrors('reference');
    $this->post('/admin/materiel', ['kind' => 'telephone', 'name' => 'Autre', 'reference' => 'SN-1'])->assertSessionHasNoErrors();
    $this->put("/admin/materiel/{$this->laptop->id}", ['kind' => 'ordinateur', 'name' => 'Dell', 'reference' => 'SN-1'])->assertSessionHasNoErrors();
});

test('the handover and return papers', function () {
    handOver($this->hr, $this->employee, $this->laptop);
    $handover = EquipmentHandover::sole();
    // An internal receipt: it prints before the company's details are complete.
    expect(CompanySetting::current()->missingRequired())->not->toBeEmpty();
    $this->get("/admin/materiel/remises/{$handover->id}/bon")->assertOk();
    CompanySetting::current()->fill(['name' => 'Atlas', 'address' => '1 rue A', 'city' => 'Casablanca', 'ice' => '001234567000012', 'cnss_number' => '1234567', 'signatory_name' => 'N. B.', 'signatory_title' => 'DRH'])->save();

    $this->get("/admin/materiel/remises/{$handover->id}/bon")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get("/admin/materiel/remises/{$handover->id}/restitution")->assertNotFound();
    takeBack($this->laptop);
    $this->get("/admin/materiel/remises/{$handover->id}/restitution")->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('the departure task waits for the equipment, then ticks itself with the last return', function () {
    handOver($this->hr, $this->employee, $this->laptop, $this->badge);
    ChecklistController::startFor($this->employee, ChecklistKind::Departure, '2026-06-30', $this->hr);
    $task = ChecklistTask::where('tied_to', 'equipment')->sole();
    expect($task->title)->toBe('Récupérer le badge, les clés et le matériel')
        ->and($task->present($this->hr)['equipment_out'])->toBe(['Ordinateur Dell 5440 (SN-1)', 'Badge Badge siège (042)']);

    $this->put("/checklist-tasks/{$task->id}/toggle")->assertSessionHasErrors('task');
    takeBack($this->laptop);
    expect($task->fresh()->done_at)->toBeNull();
    takeBack($this->badge);
    expect($task->fresh()->done_at)->not->toBeNull()
        ->and($task->fresh()->done_by)->toBe($this->hr->id);
});

test('a company that removed the task from its template still gets it when something is out', function () {
    ChecklistTemplateItem::forKind(ChecklistKind::Departure);
    ChecklistTemplateItem::where('tied_to', 'equipment')->delete();

    ChecklistController::startFor($this->employee, ChecklistKind::Departure, '2026-06-30', $this->hr);
    expect(ChecklistTask::where('tied_to', 'equipment')->count())->toBe(0);

    $other = User::factory()->create();
    handOver($this->hr, $other, $this->laptop);
    ChecklistController::startFor($other, ChecklistKind::Departure, '2026-06-30', $this->hr);
    expect(ChecklistTask::where('tied_to', 'equipment')->sole()->title)->toBe('Récupérer le matériel');
});

test('HR is reminded of equipment kept after the last day', function () {
    handOver($this->hr, $this->employee, $this->laptop);
    $reminders = fn () => collect(app(HrTodo::class)->administration($this->hr))->where('group', 'Matériel non rendu');
    expect($reminders())->toHaveCount(0);

    Departure::create(['user_id' => $this->employee->id, 'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => '2026-06-15']);
    expect($reminders())->toHaveCount(1);
});

test('HR manages equipment; Paie and the employee only see what a person has', function () {
    handOver($this->hr, $this->employee, $this->laptop);
    $payroll = User::factory()->create(['role' => Role::Payroll]);

    $this->actingAs($payroll)->get('/admin/materiel')->assertForbidden();
    $this->get("/admin/users/{$this->employee->id}")->assertInertia(fn (Assert $page) => $page->has('equipment', 1));
    $this->actingAs($this->employee)->get('/admin/materiel')->assertForbidden();
    $this->get('/settings/personal-data')->assertInertia(fn (Assert $page) => $page->where('equipment.0.label', 'Ordinateur Dell 5440 (SN-1)'));
    expect(EquipmentAssignment::count())->toBe(1);
});
