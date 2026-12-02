<?php

use App\Models\Review;
use App\Models\ReviewCampaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.16: review campaigns, reviews and objectives stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-12-10');
    foreach ([$this->a, $this->b] as $people) {
        $people->employee->forceFill(['hire_date' => '2020-01-01'])->save();
    }

    $this->actingAs($this->a->hr)->post('/admin/reviews', ['year' => 2026, 'due_on' => '2027-01-31'])->assertSessionHasNoErrors();
    $this->reviewA = Review::where('user_id', $this->a->employee->id)->sole();
    $this->actingAs($this->a->employee)->put("/evaluations/{$this->reviewA->id}/self", ['self_rating' => 'atteint', 'self_assessment' => 'Quai de Tanger réorganisé'])
        ->assertSessionHasNoErrors();
});

test('each company opens its own campaign for the same year, covering only its people', function () {
    $this->actingAs($this->b->hr)->post('/admin/reviews', ['year' => 2026])->assertSessionHasNoErrors();
    $this->post('/admin/reviews', ['year' => 2026])->assertSessionHasErrors('year');

    $campaigns = ReviewCampaign::withoutGlobalScopes()->where('year', 2026)->get();
    $reviewedByB = Review::pluck('user_id')->all();

    expect($campaigns)->toHaveCount(2)
        ->and($campaigns->pluck('company_id')->sort()->values()->all())->toBe([$this->a->company->id, $this->b->company->id])
        ->and($reviewedByB)->toContain($this->b->employee->id)
        ->and($reviewedByB)->not->toContain($this->a->employee->id)
        ->and($this->reviewA->company_id)->toBe($this->a->company->id);
});

test('company B gets 404 on company A\'s review and cannot act on it or close A\'s campaign', function () {
    $this->actingAs($this->a->hr)->get("/evaluations/{$this->reviewA->id}")->assertOk();

    foreach ([$this->b->admin, $this->b->hr, $this->b->employee] as $user) {
        $this->assertNotFoundFor($user, "/evaluations/{$this->reviewA->id}");
    }

    $this->actingAs($this->b->hr);
    $this->put("/evaluations/{$this->reviewA->id}/manager", ['overall_rating' => 'atteint', 'manager_feedback' => 'x', 'interview_on' => '2026-12-09'])->assertNotFound();
    $this->put("/evaluations/{$this->reviewA->id}/close")->assertNotFound();
    $this->put("/admin/reviews/{$this->reviewA->id}/decline")->assertNotFound();
    $this->put("/admin/review-campaigns/{$this->reviewA->review_campaign_id}/close")->assertNotFound();

    expect(Review::withoutGlobalScopes()->find($this->reviewA->id)->status)->toBe('manager')
        ->and(ReviewCampaign::withoutGlobalScopes()->find($this->reviewA->review_campaign_id)->status)->toBe('open');
});

test('company B\'s review pages show none of company A\'s reviews', function () {
    $nameA = $this->a->employee->name;
    $this->actingAs($this->a->hr);
    $this->assertStringContainsString($nameA, json_encode($this->get('/admin/reviews')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->actingAs($this->b->hr);
    $this->assertCannotSee($this->get('/admin/reviews'), $nameA);
    $this->assertCannotSee($this->get('/evaluations'), $nameA, 'Quai de Tanger réorganisé');
});
