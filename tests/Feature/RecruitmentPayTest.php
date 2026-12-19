<?php

use App\Enums\Role;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\EmploymentContract;
use App\Models\JobOffer;
use App\Models\User;
use App\Services\Analytics\PayAnalytics;
use App\Services\Analytics\RecruitmentFunnel;
use App\Services\Analytics\Stats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
});

function funnelOffer(string $title = 'Comptable', array $attributes = []): JobOffer
{
    return JobOffer::create(['title' => $title, 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now(), ...$attributes]);
}

function applicant(JobOffer $offer, string $name, string $stage = 'new'): Candidate
{
    return $offer->candidates()->create(['name' => $name, 'email' => str($name)->slug().'@example.test', 'stage' => $stage, 'stage_changed_at' => now()]);
}

function payee(string $title, float $salary, ?Department $department = null, array $attributes = [], string $category = 'employe'): User
{
    $user = User::factory()->create(['role' => Role::User, 'job_title' => $title, 'hire_date' => '2020-01-01', 'department_id' => $department?->id, ...$attributes]);
    EmploymentContract::create(['user_id' => $user->id, 'type' => 'cdi', 'category' => $category, 'gross_salary' => (string) $salary, 'start_date' => $user->hire_date]);

    return $user;
}

test('quantiles interpolate between ranks, as spreadsheets do', function () {
    expect(Stats::quantile([1, 2, 3, 4], 0.5))->toBe(2.5)
        ->and(Stats::quantile([10, 20, 30, 40, 50], 0.25))->toBe(20.0)
        ->and(Stats::quantile([7], 0.75))->toBe(7.0);
});

test('every stage change is recorded, wherever it is made', function () {
    $candidate = applicant(funnelOffer(), 'Nadia Alami');
    $this->travel(3)->days();
    $this->actingAs($this->hr)->put("/recrutement/candidats/{$candidate->id}/etape", ['stage' => 'screening'])->assertRedirect();
    $this->travel(4)->days();
    $this->actingAs($this->hr)->put("/recrutement/candidats/{$candidate->id}/etape", ['stage' => 'rejected'])->assertRedirect();

    expect($candidate->stageChanges()->get(['from_stage', 'to_stage'])->toArray())->toBe([
        ['from_stage' => null, 'to_stage' => 'new'],
        ['from_stage' => 'new', 'to_stage' => 'screening'],
        ['from_stage' => 'screening', 'to_stage' => 'rejected'],
    ]);
});

test('reached, conversion and median days between stages', function () {
    $offer = funnelOffer();
    // Four applications on 15 June.
    [$a, $b, $c, $d] = collect(['A', 'B', 'C', 'D'])->map(fn ($name) => applicant($offer, "Candidat {$name}"))->all();

    $this->travelTo('2026-06-17 10:00');                 // A, B, C screened after 2 days
    collect([$a, $b, $c])->each->update(['stage' => 'screening', 'stage_changed_at' => now()]);
    $this->travelTo('2026-06-19 10:00');
    $d->update(['stage' => 'rejected', 'stage_changed_at' => now()]);    // D rejected from « new »
    $this->travelTo('2026-06-21 10:00');                 // A interviewed 4 days after screening
    $a->update(['stage' => 'interview', 'stage_changed_at' => now()]);
    $this->travelTo('2026-06-27 10:00');                 // B: interview 10 days after screening, then rejected
    $b->update(['stage' => 'interview', 'stage_changed_at' => now()]);
    $b->update(['stage' => 'rejected', 'stage_changed_at' => now()]);
    $this->travelTo('2026-06-30 10:00');                 // C goes straight to an offer: interview skipped
    $c->update(['stage' => 'offer', 'stage_changed_at' => now()]);

    $funnel = app(RecruitmentFunnel::class)->compute()['offers'][0];

    expect($funnel['current'])->toBe(['new' => 0, 'screening' => 0, 'interview' => 1, 'offer' => 1, 'hired' => 0, 'rejected' => 2])
        ->and($funnel['reached'])->toBe(['new' => 4, 'screening' => 3, 'interview' => 3, 'offer' => 1, 'hired' => 0])
        ->and($funnel['steps'][0])->toMatchArray(['conversion' => 75, 'median_days' => 2.0, 'timed' => 3])
        // C's interview has no date: only A (4 days) and B (10 days) are timed.
        ->and($funnel['steps'][1])->toMatchArray(['conversion' => 100, 'median_days' => 7.0, 'timed' => 2])
        ->and($funnel['steps'][2])->toMatchArray(['conversion' => 33, 'median_days' => null])
        ->and($funnel['steps'][3])->toMatchArray(['conversion' => 0]);
});

test('the funnel matches the recruitment board\'s counts', function () {
    $offer = funnelOffer();
    foreach (['new', 'new', 'screening', 'interview', 'interview', 'interview', 'offer', 'rejected'] as $i => $stage) {
        applicant($offer, "Candidat {$i}", $stage);
    }
    $other = funnelOffer('Magasinier');
    applicant($other, 'Autre candidat', 'screening');
    funnelOffer('Brouillon', ['status' => 'draft', 'published_at' => null]);

    $board = collect($this->actingAs($this->hr)->get("/recrutement/offres/{$offer->id}")->assertOk()->inertiaPage()['props']['candidates'])
        ->countBy('stage');

    $this->actingAs($this->hr)->get('/admin/recrutement-remuneration')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/RecruitmentPay')
            ->has('funnel.offers', 2)                         // the draft and offers without candidates are left out
            ->where('funnel.offers', function ($offers) use ($offer, $board) {
                $current = collect($offers)->firstWhere('id', $offer->id)['current'];
                foreach (array_keys(Candidate::STAGES) as $stage) {
                    if ($current[$stage] !== ($board[$stage] ?? 0)) {
                        return false;
                    }
                }

                return true;
            })
            ->where('funnel.total.candidates', 9)
            ->where('funnel.total.current.screening', 2));
});

test('payroll cost per department: this year against the same months of last year', function () {
    $logistics = Department::create(['name' => 'Logistique']);
    payee('Magasinier', 5000, $logistics);
    payee('Magasinier', 6000, $logistics, ['hire_date' => '2026-03-01']);     // new this year: 4 months (March–June)
    payee('Magasinier', 4000, $logistics, ['deactivated_at' => '2026-02-10']); // left: January only this year

    $payroll = app(PayAnalytics::class)->payroll(2026);
    $row = collect($payroll['departments'])->firstWhere('name', 'Logistique');

    // January–June. 2025: (5 000 + 4 000) × 6. 2026: 5 000 × 6 + 6 000 × 4 + 4 000 × 1.
    expect($payroll['months'])->toBe(6)
        ->and($row)->toMatchArray(['previous' => 54000.0, 'current' => 58000.0, 'change' => 7.4])
        ->and(app(PayAnalytics::class)->payroll(2025)['months'])->toBe(12);
});

test('pay spread per job title: median and quartiles, titles under 5 people hidden', function () {
    foreach ([6000, 7000, 8000, 9000, 10000] as $salary) {
        payee('Comptable', $salary);
    }
    payee('comptable ', 12000);                                    // same title, other spelling
    foreach ([20000, 25000] as $salary) {
        payee('Directeur', $salary);
    }
    payee('Comptable', 50000, attributes: ['deactivated_at' => '2026-01-01']);  // gone: not counted

    $spread = app(PayAnalytics::class)->spread();

    expect($spread['titles'])->toHaveCount(1)
        ->and($spread['titles'][0])->toMatchArray(['title' => 'Comptable', 'people' => 6, 'q1' => 7250.0, 'median' => 8500.0, 'q3' => 9750.0])
        ->and($spread['categories'])->toBe([])                // the 2 directors alone in their category: hidden
        ->and($spread['hidden_titles'])->toBe(1)
        ->and($spread['hidden_people'])->toBe(2);

    $this->actingAs($this->hr)->get('/admin/recrutement-remuneration')->assertOk()
        ->assertDontSee('Directeur')->assertDontSee('25000');
});

test('only Admin and RH open the page', function () {
    $this->actingAs(User::factory()->create(['role' => Role::User]))->get('/admin/recrutement-remuneration')->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => Role::Payroll]))->get('/admin/recrutement-remuneration')->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/admin/recrutement-remuneration')->assertOk();
});

test('job titles too small to show fall back to staff category, each person counted once', function () {
    foreach ([6000, 7000, 8000, 9000, 10000] as $salary) {
        payee('Commercial', $salary);                                   // a title shown on its own
    }
    foreach (['Directeur financier' => 30000, 'Responsable logistique' => 20000, 'Chef de projet' => 18000, 'Contrôleur de gestion' => 16000] as $title => $salary) {
        payee($title, $salary, category: 'cadre');
    }
    payee('', 14000, category: 'cadre');                                // no job title: by category too
    payee('Commercial senior', 12000, category: 'cadre');
    payee('Cariste', 4000, category: 'ouvrier');
    payee('Agent de quai', 3800, category: 'ouvrier');                 // 2 ouvriers: hidden

    $spread = app(PayAnalytics::class)->spread();

    // Cadres: 12 000, 14 000, 16 000, 18 000, 20 000, 30 000.
    expect(collect($spread['titles'])->pluck('title')->all())->toBe(['Commercial'])
        ->and($spread['categories'])->toHaveCount(1)
        ->and($spread['categories'][0])->toMatchArray(['category' => 'Cadre', 'people' => 6, 'q1' => 14500.0, 'median' => 17000.0, 'q3' => 19500.0])
        ->and($spread['hidden_titles'])->toBe(7)
        ->and($spread['hidden_people'])->toBe(2);
});
