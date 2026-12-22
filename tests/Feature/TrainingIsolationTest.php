<?php

use App\Models\EmployeeSkill;
use App\Models\Review;
use App\Models\ReviewCampaign;
use App\Models\Skill;
use App\Models\Training;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 7.2: the plan, sessions, needs and skills stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    app(CurrentCompany::class)->run($this->a->company, function () {
        $this->skill = Skill::create(['name' => 'Compétence de A']);
        $this->training = Training::create(['year' => 2026, 'title' => 'Formation de A', 'budget' => 777, 'skill_id' => $this->skill->id]);
        $this->session = $this->training->sessions()->create(['starts_on' => '2026-06-10', 'ends_on' => '2026-06-11', 'hours' => 12, 'cost' => 555]);
        $this->session->participants()->create(['user_id' => $this->a->employee->id]);
        EmployeeSkill::create(['user_id' => $this->a->employee->id, 'skill_id' => $this->skill->id, 'level' => 2, 'assessed_on' => '2026-06-01']);
        $campaign = ReviewCampaign::create(['year' => 2026, 'status' => 'open']);
        $this->review = Review::create(['review_campaign_id' => $campaign->id, 'user_id' => $this->a->employee->id, 'status' => 'closed', 'training_needs' => 'Besoin de A']);
    });
});

test('company B gets 404 on company A\'s sessions, trainings and skills', function () {
    $this->actingAs($this->a->hr)->get("/admin/formations/sessions/{$this->session->id}")->assertOk();

    $this->assertNotFoundFor($this->b->admin, "/admin/formations/sessions/{$this->session->id}");
    $this->actingAs($this->b->admin);
    $this->put("/admin/formations/{$this->training->id}", ['year' => 2026, 'title' => 'x', 'budget' => 1])->assertNotFound();
    $this->put("/competences/{$this->skill->id}/employes/{$this->b->employee->id}", ['level' => 1])->assertNotFound();
    $this->put("/admin/reviews/{$this->review->id}/formation", ['training_id' => null])->assertNotFound();
});

test('company B\'s plan and matrix show none of company A\'s', function () {
    $texts = ['Formation de A', 'Compétence de A', 'Besoin de A', $this->a->employee->name];
    $seen = json_encode($this->actingAs($this->a->hr)->get('/admin/formations?year=2026')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE);
    foreach ($texts as $text) {
        $this->assertStringContainsString($text, $seen);
    }

    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/formations?year=2026'), ...$texts);
    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/competences'), 'Compétence de A', $this->a->employee->name);
    $this->assertCannotSee($this->actingAs($this->b->employee)->get('/formations'), 'Formation de A', 'Compétence de A');
});

test('company B cannot use company A\'s people, skills or reviews in its own plan; same skill name allowed', function () {
    $this->actingAs($this->b->hr)->post('/admin/competences', ['name' => 'Compétence de A'])->assertSessionHasNoErrors();
    $this->post('/admin/formations', ['year' => 2026, 'title' => 'De B', 'budget' => 0, 'skill_id' => $this->skill->id])->assertSessionHasErrors('skill_id');
    $this->post('/admin/formations', ['year' => 2026, 'title' => 'De B', 'budget' => 0, 'review_id' => $this->review->id])->assertSessionHasErrors('review_id');

    $session = app(CurrentCompany::class)->run($this->b->company, fn () => Training::create(['year' => 2026, 'title' => 'B', 'budget' => 0])
        ->sessions()->create(['starts_on' => '2026-06-10', 'ends_on' => '2026-06-10', 'hours' => 6]));
    $this->put("/admin/formations/sessions/{$session->id}/participants", ['user_ids' => [$this->a->employee->id]])->assertSessionHasErrors('user_ids.0');
});
