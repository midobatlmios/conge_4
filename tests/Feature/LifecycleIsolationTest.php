<?php

use App\Enums\ChecklistKind;
use App\Models\ChecklistTemplateItem;
use App\Models\CompanySetting;
use App\Models\Departure;
use App\Models\EmploymentContract;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 7.1: checklists, templates and departures stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    $current = app(CurrentCompany::class);
    $current->run($this->a->company, function () {
        CompanySetting::create(['name' => 'Atlas Distribution', 'address' => '1 rue X', 'city' => 'Rabat', 'signatory_name' => 'Karim', 'ice' => '001234567000089']);
        EmploymentContract::create(['user_id' => $this->a->employee->id, 'type' => 'cdi', 'category' => 'employe', 'gross_salary' => '7000', 'start_date' => '2022-01-01']);
    });
    $this->a->employee->update(['hire_date' => '2022-01-01', 'manager_id' => $this->a->hr->id]);

    $this->actingAs($this->a->admin)->post("/admin/users/{$this->a->employee->id}/departure", [
        'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => '2026-06-30', 'notice_days' => 30, 'notice_worked' => true,
    ])->assertSessionHasNoErrors();
    $this->departure = $current->run($this->a->company, fn () => Departure::firstOrFail());
    $this->actingAs($this->a->admin)->put("/admin/departures/{$this->departure->id}/lock");
});

test('company B gets 404 on company A\'s departure, its PDFs and its checklist tasks', function () {
    $this->actingAs($this->a->hr)->get("/admin/departures/{$this->departure->id}/recu")->assertOk();

    $task = app(CurrentCompany::class)->run($this->a->company, fn () => $this->a->employee->checklists()->firstOrFail()->tasks()->first());
    foreach ([$this->b->admin, $this->b->hr] as $user) {
        $this->assertNotFoundFor($user, "/admin/departures/{$this->departure->id}/certificat", "/admin/departures/{$this->departure->id}/recu");
    }
    $this->actingAs($this->b->admin);
    $this->put("/admin/departures/{$this->departure->id}/unlock")->assertNotFound();
    $this->delete("/admin/departures/{$this->departure->id}")->assertNotFound();
    $this->put("/checklist-tasks/{$task->id}/toggle")->assertNotFound();
    $this->post("/admin/users/{$this->a->employee->id}/departure", ['reason' => 'demission'])->assertNotFound();
});

test('company B\'s « Arrivées et départs » and dashboard show none of company A\'s', function () {
    $nameA = $this->a->employee->name;
    $this->assertStringContainsString($nameA, json_encode($this->actingAs($this->a->hr)->get('/admin/arrivees-departs')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));
    // A's manager (the RH account here) sees A's departure tasks on the dashboard.
    $this->assertStringContainsString($nameA, json_encode($this->actingAs($this->a->hr)->get('/dashboard')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/arrivees-departs'), $nameA);
    $this->assertCannotSee($this->actingAs($this->b->employee)->get('/dashboard'), $nameA);
});

test('each company has its own template', function () {
    $this->actingAs($this->b->hr)->post('/admin/checklist-template', ['kind' => 'arrivee', 'title' => 'Tâche propre à B', 'owner' => 'rh', 'due_days' => 0])
        ->assertSessionHasNoErrors();

    $titlesA = app(CurrentCompany::class)->run($this->a->company, fn () => ChecklistTemplateItem::forKind(ChecklistKind::Arrival)->pluck('title'));
    $titlesB = app(CurrentCompany::class)->run($this->b->company, fn () => ChecklistTemplateItem::forKind(ChecklistKind::Arrival)->pluck('title'));

    expect($titlesA)->not->toContain('Tâche propre à B')
        ->and($titlesB)->toContain('Tâche propre à B')
        // B got the defaults too before its own task was added.
        ->and($titlesB)->toContain("Déclarer l'employé à la CNSS");

    // A person from company A cannot be named on B's template.
    $this->actingAs($this->b->hr)->post('/admin/checklist-template', [
        'kind' => 'arrivee', 'title' => 'x', 'owner' => 'person', 'owner_user_id' => $this->a->employee->id, 'due_days' => 0,
    ])->assertSessionHasErrors('owner_user_id');
});
