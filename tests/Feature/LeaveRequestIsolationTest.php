<?php

use App\Models\ApprovalDelegation;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\DemandeEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 8.10: leave requests, their history, documents and delegations stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Storage::fake(DemandeDocument::DISK);
    $this->actingAs($this->a->employee);

    $this->demande = Demande::create([
        'user_id' => $this->a->employee->id, 'date_demande' => '2026-02-01', 'date_debut' => '2026-03-02', 'date_fin' => '2026-03-04',
        'type_conge' => 'naissance', 'etat' => 'en attente', 'comment' => 'Naissance de Yasmine',
    ]);
    $this->post("/demandes/{$this->demande->id}/documents", ['document' => UploadedFile::fake()->create('acte-yasmine.pdf', 200, 'application/pdf')])
        ->assertSessionHasNoErrors();
    $this->document = $this->demande->documents()->sole();

    $this->delegation = ApprovalDelegation::create([
        'manager_id' => $this->a->hr->id, 'delegate_id' => $this->a->admin->id, 'starts_on' => '2026-06-15', 'ends_on' => '2026-06-26', 'created_by' => $this->a->hr->id,
    ]);
});

test('requests, history, documents and delegations carry their company', function () {
    $companyA = $this->a->company->id;

    expect($this->demande->company_id)->toBe($companyA)
        ->and($this->document->company_id)->toBe($companyA)
        ->and($this->delegation->company_id)->toBe($companyA)
        ->and(DemandeEvent::withoutGlobalScopes()->where('demande_id', $this->demande->id)->pluck('company_id')->unique()->all())->toBe([$companyA]);
});

test('company B gets 404 on company A\'s request, its history and its document', function () {
    $this->actingAs($this->a->hr)->get("/documents/{$this->document->id}")->assertOk();

    foreach ([$this->b->admin, $this->b->hr, $this->b->employee] as $user) {
        $this->assertNotFoundFor($user, "/demandes/{$this->demande->id}/history", "/documents/{$this->document->id}");
    }
});

test('company B cannot change, decide, cancel or delete company A\'s request', function () {
    $this->actingAs($this->b->admin);
    $id = $this->demande->id;

    $this->put("/demandes/{$id}", ['date_debut' => '2026-03-02', 'date_fin' => '2026-03-04', 'type_conge' => 'naissance', 'etat' => 'acceptée'])->assertNotFound();
    $this->put("/demandes/{$id}/manager-approve")->assertNotFound();
    $this->put("/demandes/{$id}/manager-refuse")->assertNotFound();
    $this->put("/demandes/{$id}/cancel")->assertNotFound();
    $this->put("/demandes/{$id}/cnss", ['cnss_filed_on' => '2026-03-05'])->assertNotFound();
    $this->post("/demandes/{$id}/documents", ['document' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertNotFound();
    $this->delete("/documents/{$this->document->id}")->assertNotFound();
    $this->delete("/delegations/{$this->delegation->id}")->assertNotFound();
    $this->delete("/demandes/{$id}")->assertNotFound();

    expect(Demande::withoutGlobalScopes()->find($id)->etat->value)->toBe('en attente')
        ->and(DemandeDocument::withoutGlobalScopes()->find($this->document->id))->not->toBeNull()
        ->and(ApprovalDelegation::withoutGlobalScopes()->find($this->delegation->id))->not->toBeNull();
});

test('company B\'s request list and calendar show none of company A\'s leave', function () {
    $props = fn (string $url) => json_encode($this->get($url)->inertiaPage()['props'], JSON_UNESCAPED_UNICODE);
    $this->actingAs($this->a->admin);
    $this->assertStringContainsString('Naissance de Yasmine', $props('/demandes'));
    $this->assertStringContainsString($this->a->employee->name, $props('/calendrier?month=2026-03'));

    $this->actingAs($this->b->admin);
    $this->assertCannotSee($this->get('/demandes'), 'Naissance de Yasmine', $this->a->employee->name);
    $this->assertCannotSee($this->get('/calendrier?month=2026-03'), $this->a->employee->name);
    $this->assertCannotSee($this->get('/dashboard'), 'Naissance de Yasmine', $this->a->employee->name);
});

test('company B cannot file a request for company A\'s employee', function () {
    $this->actingAs($this->b->admin)->post('/demandes', [
        'user_id' => $this->a->employee->id, 'date_debut' => '2026-04-06', 'date_fin' => '2026-04-07', 'type_conge' => 'sans_solde',
    ])->assertSessionHasErrors('user_id');

    expect(Demande::withoutGlobalScopes()->where('user_id', $this->a->employee->id)->count())->toBe(1);
});
