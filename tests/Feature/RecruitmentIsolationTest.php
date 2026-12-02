<?php

use App\Models\Candidate;
use App\Models\JobOffer;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 8.17: job offers, candidates and interviews stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** A published offer in the current company. */
function offerFor(string $title, array $attributes = []): JobOffer
{
    return JobOffer::create(['title' => $title, 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now(), ...$attributes]);
}

beforeEach(function () {
    Storage::fake('uploads');
    $current = app(CurrentCompany::class);
    $this->offerA = $current->run($this->a->company, fn () => offerFor('Responsable logistique Atlas'));
    $this->offerB = $current->run($this->b->company, fn () => offerFor('Couturière Bennani'));

    // A visitor applies on company A's careers page (its subdomain).
    $this->post($this->a->url("/carrieres/{$this->offerA->slug}"), [
        'name' => 'Yasmine Alami', 'email' => 'yasmine@example.test', 'consent' => '1',
        'cv' => UploadedFile::fake()->create('cv-yasmine.pdf', 200, 'application/pdf'),
    ])->assertSessionHas('success');
    $this->candidateA = Candidate::withoutGlobalScopes()->sole();
});

test('an application on the careers page joins the offer\'s company', function () {
    expect($this->candidateA->company_id)->toBe($this->a->company->id)
        ->and($this->offerA->company_id)->toBe($this->a->company->id)
        ->and($this->offerB->company_id)->toBe($this->b->company->id);
});

test('each subdomain\'s careers page shows only that company\'s offers', function () {
    $this->assertCannotSee($this->get($this->a->url('/carrieres')), 'Couturière Bennani');
    $this->assertStringContainsString('Responsable logistique Atlas', json_encode($this->get($this->a->url('/carrieres'))->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));
    $this->get($this->a->url("/carrieres/{$this->offerB->slug}"))->assertNotFound();

    $this->assertCannotSee($this->get($this->b->url('/carrieres')), 'Responsable logistique Atlas');
    $this->get($this->b->url("/carrieres/{$this->offerB->slug}"))->assertOk();
    $this->get($this->b->url("/carrieres/{$this->offerA->slug}"))->assertNotFound();
});

test('an application on company B\'s careers page joins company B, never A\'s offer', function () {
    $apply = fn (JobOffer $offer) => $this->post($this->b->url("/carrieres/{$offer->slug}"), [
        'name' => 'Omar Idrissi', 'email' => 'omar@example.test', 'consent' => '1',
        'cv' => UploadedFile::fake()->create('cv-omar.pdf', 200, 'application/pdf'),
    ]);

    $apply($this->offerA)->assertNotFound();
    $apply($this->offerB)->assertSessionHas('success');

    expect(Candidate::withoutGlobalScopes()->where('email', 'omar@example.test')->sole()->company_id)->toBe($this->b->company->id);
});

test('company B gets 404 on company A\'s offers, candidates and CVs', function () {
    $this->actingAs($this->a->hr)->get("/recrutement/candidats/{$this->candidateA->id}/cv")->assertOk();

    foreach ([$this->b->admin, $this->b->hr, $this->b->employee] as $user) {
        $this->assertNotFoundFor($user,
            "/recrutement/offres/{$this->offerA->id}",
            "/recrutement/offres/{$this->offerA->id}/modifier",
            "/recrutement/candidats/{$this->candidateA->id}",
            "/recrutement/candidats/{$this->candidateA->id}/cv",
        );
    }
});

test('company B cannot change company A\'s offers or move, interview or hire its candidates', function () {
    $this->actingAs($this->b->hr);

    $this->put("/recrutement/offres/{$this->offerA->id}/statut", ['status' => 'closed'])->assertNotFound();
    $this->put("/recrutement/offres/{$this->offerA->id}", ['title' => 'Piraté', 'contract_type' => 'cdi', 'description' => 'x'])->assertNotFound();
    $this->post("/recrutement/offres/{$this->offerA->id}/candidats", ['name' => 'X', 'email' => 'x@example.test'])->assertNotFound();
    $this->put("/recrutement/candidats/{$this->candidateA->id}/etape", ['stage' => 'rejected'])->assertNotFound();
    $this->post("/recrutement/candidats/{$this->candidateA->id}/entretiens", ['scheduled_at' => '2026-12-15 10:00'])->assertNotFound();
    $this->post("/recrutement/candidats/{$this->candidateA->id}/embaucher", [])->assertNotFound();

    expect(JobOffer::withoutGlobalScopes()->find($this->offerA->id)->status)->toBe('published')
        ->and(Candidate::withoutGlobalScopes()->find($this->candidateA->id)->stage)->toBe('new');
});

test('company B\'s recruitment page shows none of company A\'s offers or candidates', function () {
    $this->actingAs($this->a->hr);
    $this->assertStringContainsString('Responsable logistique Atlas', json_encode($this->get('/recrutement')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->actingAs($this->b->hr);
    $this->assertCannotSee($this->get('/recrutement'), 'Responsable logistique Atlas', 'Yasmine Alami');
});

test('two companies may use the same offer address', function () {
    $sameSlug = app(CurrentCompany::class)->run($this->b->company, fn () => offerFor('Copie', ['slug' => $this->offerA->slug]));

    expect($sameSlug->slug)->toBe($this->offerA->slug);
});
