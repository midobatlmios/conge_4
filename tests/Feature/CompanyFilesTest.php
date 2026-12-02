<?php

use App\Models\Candidate;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\DemandeDocument;
use App\Models\EmployeeDocument;
use App\Models\JobOffer;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 8.21: uploads are stored under companies/{id}/; older files move there with a command. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(fn () => Storage::fake('uploads'));

test('every kind of upload lands in its company\'s folder', function () {
    $b = $this->b->company->id;
    $this->actingAs($this->b->hr);

    $this->post('/admin/company/logo', ['logo' => UploadedFile::fake()->image('logo.png', 120, 60)]);
    $this->post("/admin/users/{$this->b->employee->id}/documents", ['category' => 'contrat', 'file' => UploadedFile::fake()->create('contrat.pdf', 50, 'application/pdf')]);
    $this->actingAs($this->b->employee);
    $demande = Demande::create(['user_id' => $this->b->employee->id, 'date_demande' => '2026-02-01', 'date_debut' => '2026-03-02', 'date_fin' => '2026-03-04', 'type_conge' => 'naissance', 'etat' => 'en attente']);
    $this->post("/demandes/{$demande->id}/documents", ['document' => UploadedFile::fake()->create('acte.pdf', 50, 'application/pdf')]);
    $offer = JobOffer::create(['title' => 'Couturière', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now()]);

    $paths = [
        CompanySetting::sole()->logo_path,
        EmployeeDocument::sole()->path,
        DemandeDocument::sole()->path,
    ];
    foreach ($paths as $path) {
        expect($path)->toStartWith("companies/{$b}/");
        Storage::disk('uploads')->assertExists($path);
    }
    expect(app(CurrentCompany::class)->run($this->b->company, fn () => app(CurrentCompany::class)->storagePath("candidates/{$offer->id}")))
        ->toBe("companies/{$b}/candidates/{$offer->id}");
});

test('files from before multi-company keep working, then move to their company\'s folder', function () {
    $a = $this->a->company->id;
    // As 8.20 left them: plain paths, in company A.
    app(CurrentCompany::class)->run($this->a->company, function () {
        Storage::disk('uploads')->put('employee-documents/7/old.pdf', 'contrat');
        Storage::disk('uploads')->put('company/logo-old.png', 'logo');
        $this->document = EmployeeDocument::create(['user_id' => $this->a->employee->id, 'category' => 'contrat', 'original_name' => 'contrat.pdf', 'path' => 'employee-documents/7/old.pdf', 'mime_type' => 'application/pdf', 'size' => 7]);
        CompanySetting::create(['name' => 'Atlas'])->forceFill(['logo_path' => 'company/logo-old.png'])->save();
        // A record whose file is gone stays as it is.
        Candidate::create([
            'job_offer_id' => JobOffer::create(['title' => 'X', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published'])->id,
            'name' => 'Ancien', 'email' => 'ancien@example.test', 'stage' => 'new', 'cv_path' => 'candidates/1/lost.pdf',
        ]);
    });

    // Before the move: the old path still serves the file.
    $this->actingAs($this->a->hr)->get("/employee-documents/{$this->document->id}")->assertOk();

    $this->artisan('files:move-to-companies', ['--dry-run' => true])->assertSuccessful();
    Storage::disk('uploads')->assertExists('employee-documents/7/old.pdf');

    $this->artisan('files:move-to-companies')->assertSuccessful();
    $this->artisan('files:move-to-companies')->assertSuccessful(); // twice: nothing more to do

    expect($this->document->fresh()->path)->toBe("companies/{$a}/employee-documents/7/old.pdf")
        ->and(CompanySetting::sole()->logo_path)->toBe("companies/{$a}/company/logo-old.png")
        ->and(Candidate::sole()->cv_path)->toBe('candidates/1/lost.pdf');
    Storage::disk('uploads')->assertMissing('employee-documents/7/old.pdf');
    expect(Storage::disk('uploads')->get("companies/{$a}/employee-documents/7/old.pdf"))->toBe('contrat');
    $this->get("/employee-documents/{$this->document->id}")->assertOk();
    $this->get('/brand/logo')->assertOk();
});
