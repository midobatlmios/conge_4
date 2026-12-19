<?php

use App\Models\CandidateStageChange;
use App\Models\EmploymentContract;
use App\Models\JobOffer;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    // Company A: an offer with two candidates, and 5 « Contrôleur de gestion » paid 9 000–13 000.
    app(CurrentCompany::class)->run($this->a->company, function () {
        $offer = JobOffer::create(['title' => 'Offre Atlas', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now()]);
        $offer->candidates()->create(['name' => 'Candidat Atlas', 'email' => 'c1@example.test', 'stage' => 'interview']);
        $offer->candidates()->create(['name' => 'Autre Atlas', 'email' => 'c2@example.test', 'stage' => 'new']);
        foreach ([9000, 10000, 11000, 12000, 13000] as $salary) {
            $user = User::factory()->create(['job_title' => 'Contrôleur de gestion', 'hire_date' => '2020-01-01']);
            EmploymentContract::create(['user_id' => $user->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => (string) $salary, 'start_date' => '2020-01-01']);
        }
    });
});

test('company B\'s funnel, payroll and pay spread include none of company A\'s data', function () {
    $props = fn (User $hr) => $this->actingAs($hr)->get('/admin/recrutement-remuneration')->assertOk()->inertiaPage()['props'];

    $a = $props($this->a->hr);
    expect(collect($a['funnel']['offers'])->pluck('title')->all())->toBe(['Offre Atlas'])
        ->and($a['funnel']['total']['candidates'])->toBe(2)
        ->and(collect($a['spread']['titles'])->pluck('title')->all())->toContain('Contrôleur de gestion')
        ->and($a['payroll']['total']['current'])->toBeGreaterThan(0);

    $b = $props($this->b->hr);
    expect($b['funnel']['offers'])->toBe([])
        ->and($b['funnel']['total']['candidates'])->toBe(0)
        ->and($b['spread']['titles'])->toBe([])
        ->and($b['payroll']['total']['current'])->toEqual(0);
    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/recrutement-remuneration'), 'Offre Atlas');
    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/recrutement-remuneration'), 'Contrôleur de gestion');
});

test('stage changes belong to the candidate\'s company', function () {
    $changes = app(CurrentCompany::class)->run($this->b->company, fn () => CandidateStageChange::count());
    $mine = app(CurrentCompany::class)->run($this->a->company, fn () => CandidateStageChange::count());

    expect($mine)->toBe(2)->and($changes)->toBe(0);
});
