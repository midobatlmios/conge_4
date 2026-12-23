<?php

use App\Models\ShiftChange;
use App\Models\WorkCycle;
use App\Models\WorkPeriod;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Services\WorkPlanning;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\PlansShifts;
use Tests\Concerns\TwoCompanies;

/* 7.10: shifts, cycles, teams and changed days stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class, PlansShifts::class);

// Wednesday 3 June 2026: company A works in two shifts, company B plans nothing.
beforeEach(function () {
    $this->travelTo('2026-06-03 09:00:00');
    foreach ([$this->a, $this->b] as $people) {
        $people->employee->update(['hire_date' => '2020-01-01']);
    }
    app(CurrentCompany::class)->run($this->a->company, function () {
        $this->team = $this->plan($this->a->employee, $this->twoShifts(['name' => 'Cycle Atlas']));
        $this->team->update(['name' => 'Équipe Atlas']);
        $this->change = ShiftChange::create(['user_id' => $this->a->employee->id, 'date' => '2026-06-05', 'shift' => null, 'reason' => 'Motif Atlas']);
        [$this->shift, $this->cycle, $this->period, $this->member] = [WorkShift::first(), WorkCycle::sole(), WorkPeriod::sole(), WorkTeamMember::sole()];
    });
});

test('company B sees none of company A\'s planning', function () {
    foreach (['/planning', '/admin/horaires'] as $url) {
        $seen = json_encode($this->actingAs($this->a->hr)->get($url)->assertOk()->inertiaPage()['props'], JSON_UNESCAPED_UNICODE);
        expect($seen)->toContain('Équipe Atlas')->toContain($this->a->employee->name);

        $this->assertCannotSee($this->actingAs($this->b->hr)->get($url)->assertOk(), 'Équipe Atlas', 'Cycle Atlas', 'Motif Atlas', $this->a->employee->name);
    }

    // Asking for A's team shows nobody.
    expect($this->get("/planning?equipe={$this->team->id}")->assertOk()->inertiaPage()['props']['groups'])->toBe([]);
    $this->get("/planning/pdf?equipe={$this->team->id}")->assertOk();
});

test('company B gets 404 on each of company A\'s records', function () {
    $this->actingAs($this->a->hr)->getJson("/demandes/calendrier/{$this->a->employee->id}")->assertOk();
    $this->assertNotFoundFor($this->b->hr, "/demandes/calendrier/{$this->a->employee->id}");

    $this->actingAs($this->b->admin);
    foreach (["/admin/horaires/{$this->shift->id}", "/admin/cycles/{$this->cycle->id}", "/admin/equipes/{$this->team->id}"] as $url) {
        $this->put($url, ['name' => 'À moi'])->assertNotFound();
        $this->delete($url)->assertNotFound();
    }
    $this->post("/admin/equipes/{$this->team->id}/membres", ['user_ids' => [$this->b->employee->id], 'starts_on' => '2026-06-10'])->assertNotFound();
    $this->delete("/admin/equipes/membres/{$this->member->id}", ['last_day' => '2026-06-10'])->assertNotFound();
    $this->delete("/admin/periodes/{$this->period->id}", ['last_day' => '2026-06-10'])->assertNotFound();
    $this->delete("/planning/changements/{$this->change->id}")->assertNotFound();
});

test('company B cannot use company A\'s records in its own planning', function () {
    $this->actingAs($this->b->admin);
    $team = app(CurrentCompany::class)->run($this->b->company, fn () => WorkTeam::create(['name' => 'Équipe B']));

    $this->post('/admin/periodes', ['work_cycle_id' => $this->cycle->id, 'work_team_id' => $this->team->id, 'starts_on' => '2026-06-10'])->assertSessionHasErrors(['work_cycle_id', 'work_team_id']);
    $this->post("/admin/equipes/{$team->id}/membres", ['user_ids' => [$this->a->employee->id], 'starts_on' => '2026-06-10'])->assertSessionHasErrors('user_ids.0');
    $this->post('/admin/cycles', ['name' => 'Volé', 'weekly' => true, 'works_holidays' => false, 'days' => [$this->shift->id, null, null, null, null, null, null]])->assertSessionHasErrors('days');
    $this->post('/planning/changements', ['user_id' => $this->a->employee->id, 'date' => '2026-06-10', 'work_shift_id' => $this->shift->id])->assertSessionHasErrors(['user_id', 'work_shift_id']);
});

test('each company has its own names and its own hours, also one after the other', function () {
    // « Matin » exists in A: B may have its own.
    $this->actingAs($this->b->hr)->post('/admin/horaires', ['name' => 'Matin', 'color' => 'rose', 'starts_at' => '05:00', 'ends_at' => '13:00'])->assertSessionHasNoErrors();
    expect(WorkShift::withoutGlobalScopes()->where('name', 'Matin')->count())->toBe(2);

    // The planning kept in memory is the company's (commands go from one to the next).
    [$current, $planning, $saturday] = [app(CurrentCompany::class), app(WorkPlanning::class), Carbon::parse('2026-06-06')];
    $hours = fn ($people) => $current->run($people->company, fn () => [$planning->used(), $planning->dayOf($people->employee, $saturday)->shift?->name]);
    expect($hours($this->a))->toBe([true, 'Matin'])
        ->and($hours($this->b))->toBe([false, null])
        ->and($hours($this->a))->toBe([true, 'Matin']);
});
