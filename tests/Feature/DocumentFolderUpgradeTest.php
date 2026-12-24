<?php

use App\Models\Department;
use App\Models\EmployeeDocument;
use App\Models\EmployeeDocumentVersion;
use App\Models\PersonalDataAccess;
use App\Models\PrivacyNotice;
use App\Models\ProcessingActivity;
use App\Models\User;
use App\Services\DataRetention;
use App\Services\PersonalDataExport;
use App\Support\CurrentCompany;
use App\Support\RetentionRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/** The document folder (T5): details and tags, versions, search, retention by type. */
uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Storage::fake(EmployeeDocument::DISK);
    $this->people = ['a' => $this->a, 'b' => $this->b];
});

function within(CompanyPeople $side, Closure $do): mixed
{
    return app(CurrentCompany::class)->run($side->company->fresh(), $do);
}

function fileOf(CompanyPeople $side, array $changes = [], ?User $of = null): EmployeeDocument
{
    $path = 'companies/'.$side->company->id.'/employee-documents/'.Str::uuid().'.pdf';
    Storage::disk(EmployeeDocument::DISK)->put($path, 'version 1');

    return within($side, fn () => EmployeeDocument::create([
        'user_id' => ($of ?? $side->employee)->id, 'category' => 'cin', 'original_name' => 'cin.pdf', 'path' => $path, 'mime_type' => 'application/pdf', 'size' => 9, ...$changes,
    ]));
}

function newFile(string $name = 'nouvelle-cin.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 20, 'application/pdf');
}

const NO_DETAILS = ['category' => 'cin', 'title' => '', 'document_date' => '', 'expires_on' => '', 'tags' => []];

// ---------------------------------------------------------------- details

test('HR adds and edits the details without sending the file again; tags are cleaned', function () {
    $a = $this->people['a'];
    fileOf($a, ['tags' => ['Visa']]);

    $this->actingAs($a->hr)->post("/admin/users/{$a->employee->id}/documents", [
        'category' => 'contrat', 'document_date' => '2024-03-01', 'tags' => [' visa ', 'Original  reçu', 'original recu'], 'file' => newFile(),
    ])->assertSessionHasNoErrors();
    $document = within($a, fn () => EmployeeDocument::latest('id')->first());
    // The company's own spelling, no repeats.
    expect($document->tags)->toBe(['Visa', 'Original reçu'])
        ->and($document->document_date->toDateString())->toBe('2024-03-01')
        ->and($document->version)->toBe(1)
        // Stored as typed: MariaDB finds no tag written with \u00e7 (SQLite, used here, would).
        ->and($document->getRawOriginal('tags'))->toBe('["Visa","Original reçu"]');

    $path = $document->path;
    $this->actingAs($a->hr)->put("/admin/employee-documents/{$document->id}", [...NO_DETAILS, 'category' => 'avenant', 'title' => 'Avenant 2025'])->assertSessionHasNoErrors();
    $document->refresh();
    expect($document->title)->toBe('Avenant 2025')->and($document->tags)->toBeNull()->and($document->document_date)->toBeNull()->and($document->path)->toBe($path)
        ->and(within($a, fn () => PersonalDataAccess::where('action', 'edit_document')->sole()->detail))->toBe('Avenant 2025');

    $this->actingAs($a->hr)->put("/admin/employee-documents/{$document->id}", [...NO_DETAILS, 'document_date' => now()->addDay()->toDateString(), 'tags' => range(1, 11)])
        ->assertSessionHasErrors(['document_date', 'tags']);
    $this->actingAs($a->hr)->put("/admin/employee-documents/{$document->id}", [...NO_DETAILS, 'tags' => [str_repeat('x', 31)]])->assertSessionHasErrors('tags.0');
});

// ---------------------------------------------------------------- versions

test('a new file replaces the current one, which is kept; the expiry alert follows the current file', function () {
    $a = $this->people['a'];
    $document = fileOf($a, ['expires_on' => now()->subDay()->toDateString(), 'uploaded_by' => $a->admin->id, 'title' => 'Carte']);
    $old = $document->path;
    $expiring = fn () => within($a, fn () => EmployeeDocument::needsRenewal()->count());
    expect($expiring())->toBe(1);

    $this->actingAs($a->hr)->post("/admin/employee-documents/{$document->id}/versions", ['expires_on' => ''])->assertSessionHasErrors('file');
    $this->actingAs($a->hr)->post("/admin/employee-documents/{$document->id}/versions", ['file' => newFile(), 'expires_on' => now()->addYears(9)->toDateString()])->assertSessionHasNoErrors();

    $document->refresh();
    $version = within($a, fn () => EmployeeDocumentVersion::sole());
    expect($expiring())->toBe(0)
        ->and($document->version)->toBe(2)->and($document->title)->toBe('Carte')->and($document->original_name)->toBe('nouvelle-cin.pdf')->and($document->uploaded_by)->toBe($a->hr->id)
        ->and($version->version)->toBe(1)->and($version->path)->toBe($old)->and($version->uploaded_by)->toBe($a->admin->id)
        ->and($version->expires_on->toDateString())->toBe(now()->subDay()->toDateString())
        ->and(within($a, fn () => PersonalDataAccess::where('action', 'replace_document')->sole()->detail))->toBe('Carte (version 2)');
    Storage::disk(EmployeeDocument::DISK)->assertExists([$old, $document->path]);

    // HR sees it in the folder and opens it; the employee sees the current one only.
    $this->actingAs($a->hr)->get("/admin/users/{$a->employee->id}")->assertInertia(fn (Assert $page) => $page->has('documents.0.versions', 1)->where('documents.0.versions.0.version', 1));
    expect($this->actingAs($a->hr)->get("/admin/employee-document-versions/{$version->id}")->assertOk()->streamedContent())->toBe('version 1');
    $this->actingAs($a->employee)->get('/settings/documents')->assertInertia(fn (Assert $page) => $page->has('documents', 1)->where('documents.0.versions', []));
    $this->actingAs($a->employee)->get("/admin/employee-document-versions/{$version->id}")->assertForbidden();

    // Their data export has both.
    within($a, function () use ($a) {
        $export = app(PersonalDataExport::class);
        expect($export->data($a->employee)['documents'][0]['anciennes_versions'])->toHaveCount(1);
        $zip = new ZipArchive;
        $zip->open($path = $export->zip($a->employee));
        $names = collect(range(0, $zip->numFiles - 1))->map(fn (int $i) => (string) $zip->getNameIndex($i));
        $zip->close();
        unlink($path);
        expect($names->filter(fn (string $name) => str_starts_with($name, 'documents/dossier/')))->toHaveCount(2);
    });
});

test('an old version is deleted alone, and all of them with their document', function () {
    $a = $this->people['a'];
    $document = fileOf($a);
    $paths = [$document->path];
    foreach ([2, 3] as $n) {
        $this->actingAs($a->hr)->post("/admin/employee-documents/{$document->id}/versions", ['file' => newFile()])->assertSessionHasNoErrors();
        $paths[] = $document->refresh()->path;
    }
    $first = within($a, fn () => EmployeeDocumentVersion::where('version', 1)->sole());

    $this->actingAs($a->hr)->delete("/admin/employee-document-versions/{$first->id}")->assertSessionHasNoErrors();
    Storage::disk(EmployeeDocument::DISK)->assertMissing($paths[0]);
    Storage::disk(EmployeeDocument::DISK)->assertExists([$paths[1], $paths[2]]);

    $this->actingAs($a->hr)->delete("/admin/employee-documents/{$document->id}")->assertSessionHasNoErrors();
    Storage::disk(EmployeeDocument::DISK)->assertMissing($paths);
    expect(EmployeeDocumentVersion::withoutGlobalScopes()->count())->toBe(0);
});

test('only Admin and RH change documents, never in their own folder; Paie reads old versions and searches', function () {
    $a = $this->people['a'];
    $paie = User::factory()->create(['role' => 'paie']);
    $document = fileOf($a);
    within($a, fn () => $document->replaceFile(['path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'size' => 1, 'uploaded_by' => $a->hr->id, 'document_date' => null, 'expires_on' => null]));
    $version = within($a, fn () => EmployeeDocumentVersion::sole());

    foreach ([$paie, $a->employee] as $user) {
        $this->actingAs($user)->put("/admin/employee-documents/{$document->id}", NO_DETAILS)->assertForbidden();
        $this->actingAs($user)->post("/admin/employee-documents/{$document->id}/versions", ['file' => newFile()])->assertForbidden();
        $this->actingAs($user)->delete("/admin/employee-document-versions/{$version->id}")->assertForbidden();
    }
    $this->actingAs($paie)->get("/admin/employee-document-versions/{$version->id}")->assertOk();
    $this->actingAs($paie)->get('/admin/documents')->assertOk();
    $this->actingAs($a->employee)->get('/admin/documents')->assertForbidden();

    $document->forceFill(['user_id' => $a->hr->id])->save();
    $this->actingAs($a->hr)->put("/admin/employee-documents/{$document->id}", NO_DETAILS)->assertForbidden();
    $this->actingAs($a->hr)->post("/admin/employee-documents/{$document->id}/versions", ['file' => newFile()])->assertForbidden();
    $this->actingAs($a->hr)->delete("/admin/employee-document-versions/{$version->id}")->assertForbidden();
});

// ---------------------------------------------------------------- search

test('the search finds by title, type, tag, file name and employee, without accents; filters combine', function () {
    $a = $this->people['a'];
    $sales = within($a, fn () => Department::create(['name' => 'Ventes']));
    $zoe = User::factory()->create(['name' => 'Zoé Élan', 'department_id' => $sales->id]);
    $left = User::factory()->create(['name' => 'Omar Parti', 'deactivated_at' => now()->subYear()]);

    $diploma = fileOf($a, ['category' => 'diplome', 'title' => 'Maîtrise 100% réussie', 'tags' => ['Équivalence'], 'document_date' => '2015-07-01', 'original_name' => 'scan_01.pdf'], $zoe);
    $card = fileOf($a, ['expires_on' => now()->addDays(10)->toDateString()], $zoe);
    $old = fileOf($a, ['expires_on' => now()->subDays(10)->toDateString()], $left);

    $found = function (array $query) use ($a): array {
        $ids = [];
        $this->actingAs($a->hr)->get('/admin/documents?'.http_build_query($query))->assertOk()
            ->assertInertia(function (Assert $page) use (&$ids) {
                $ids = collect($page->toArray()['props']['documents']['data'])->pluck('id')->sort()->values()->all();
            });

        return $ids;
    };

    expect($found([]))->toBe([$diploma->id, $card->id, $old->id])
        ->and($found(['q' => 'maitrise']))->toBe([$diploma->id])
        ->and($found(['q' => 'DIPLÔME']))->toBe([$diploma->id])
        ->and($found(['q' => 'equivalence']))->toBe([$diploma->id])
        ->and($found(['q' => 'scan_01']))->toBe([$diploma->id])
        ->and($found(['q' => 'zoe']))->toBe([$diploma->id, $card->id])
        // Every word, wherever it is.
        ->and($found(['q' => 'zoe cin']))->toBe([$card->id])
        // Ordinary characters, not wildcards.
        ->and($found(['q' => '100%']))->toBe([$diploma->id])
        ->and($found(['q' => 'c%n']))->toBe([])
        ->and($found(['type' => 'cin']))->toBe([$card->id, $old->id])
        ->and($found(['tag' => 'Équivalence']))->toBe([$diploma->id])
        ->and($found(['department' => $sales->id]))->toBe([$diploma->id, $card->id])
        ->and($found(['people' => 'former']))->toBe([$old->id])
        ->and($found(['people' => 'active', 'type' => 'cin']))->toBe([$card->id])
        ->and($found(['expiry' => 'expired']))->toBe([$old->id])
        ->and($found(['expiry' => 'soon']))->toBe([$card->id])
        ->and($found(['from' => '2015-07-01', 'to' => '2015-07-01']))->toBe([$diploma->id])
        // Without a date of its own: the day it was added.
        ->and($found(['from' => today()->toDateString()]))->toBe([$card->id, $old->id]);

    // An edited title is found at once.
    within($a, fn () => $diploma->update(['title' => 'Licence']));
    expect($found(['q' => 'maitrise']))->toBe([])->and($found(['q' => 'licence']))->toBe([$diploma->id]);
});

test('company B finds, opens and changes none of company A\'s documents, tags included', function () {
    ['a' => $a, 'b' => $b] = $this->people;
    $document = fileOf($a, ['title' => 'Secret de A', 'tags' => ['Etiquette-A']]);
    within($a, fn () => $document->replaceFile(['path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'size' => 1, 'uploaded_by' => $a->hr->id, 'document_date' => null, 'expires_on' => null]));
    $version = within($a, fn () => EmployeeDocumentVersion::sole());

    $this->assertCannotSee($this->actingAs($b->admin)->get('/admin/documents'), 'Secret de A', 'Etiquette-A');
    $this->assertNotFoundFor($b->admin, "/admin/employee-document-versions/{$version->id}", "/employee-documents/{$document->id}");
    $this->actingAs($b->admin)->put("/admin/employee-documents/{$document->id}", NO_DETAILS)->assertNotFound();
    $this->actingAs($b->admin)->post("/admin/employee-documents/{$document->id}/versions", ['file' => newFile()])->assertNotFound();
    $this->actingAs($b->admin)->delete("/admin/employee-document-versions/{$version->id}")->assertNotFound();
    // A does see it.
    $this->actingAs($a->admin)->get('/admin/documents')->assertInertia(fn (Assert $page) => $page->where('documents.data.0.title', 'Secret de A')->where('tags', ['Etiquette-A']));
});

// ---------------------------------------------------------------- retention

test('a type kept less long than the folder is deleted sooner after the departure, once confirmed', function () {
    ['a' => $a, 'b' => $b] = $this->people;
    $periods = config('conge.retention');
    $this->actingAs($a->admin)->get('/admin/privacy')->assertInertia(fn (Assert $page) => $page->has('versions', 1));

    // Not longer than the folder; an unknown type is refused.
    $this->actingAs($a->admin)->put('/admin/privacy/durees', [...$periods, 'documents' => ['cv' => 6]])->assertSessionHasErrors('documents.cv');
    $this->actingAs($a->admin)->put('/admin/privacy/durees', [...$periods, 'documents' => ['inconnu' => 1]])->assertSessionHasErrors('documents');
    // Same as the folder, or empty: no rule of its own, nothing changes.
    $this->actingAs($a->admin)->put('/admin/privacy/durees', [...$periods, 'documents' => ['cv' => 5, 'cin' => '']])->assertSessionHasNoErrors();
    expect($a->company->fresh()->privacy_notice_required)->toBe(1);

    $a->employee->forceFill(['deactivated_at' => now()->subYears(2)])->save();
    $b->employee->forceFill(['deactivated_at' => now()->subYears(2)])->save();
    $cv = fileOf($a, ['category' => 'cv']);
    within($a, fn () => $cv->replaceFile(['path' => 'cv2.pdf', 'original_name' => 'cv2.pdf', 'mime_type' => 'application/pdf', 'size' => 1, 'uploaded_by' => $a->hr->id, 'document_date' => null, 'expires_on' => null]));
    $contract = fileOf($a, ['category' => 'contrat']);
    $still = fileOf($a, ['category' => 'cv'], $a->hr);
    $other = fileOf($b, ['category' => 'cv']);

    $this->actingAs($a->admin)->put('/admin/privacy/durees', [...$periods, 'documents' => ['cv' => 1]])->assertSessionHasNoErrors();
    expect(RetentionRules::documents($a->company->fresh()))->toBe(['cv' => 1])
        ->and($a->company->fresh()->privacy_notice_required)->toBe(2)
        ->and(within($a, fn () => json_encode(PrivacyNotice::latest('number')->first()->content, JSON_UNESCAPED_UNICODE)))->toContain('CV : 1 an')
        ->and(within($a, fn () => ProcessingActivity::register()->first()->retentionText()))->toContain('CV : 1 an')
        // Listed, not deleted.
        ->and(within($a, fn () => app(DataRetention::class)->due()['documents']->pluck('id')->all()))->toBe([$cv->id])
        ->and($cv->fresh())->not->toBeNull();

    $admin = $a->admin->fresh();
    $admin->forceFill(['privacy_notice_number' => 2])->save();
    $this->actingAs($admin)->get('/admin/privacy')->assertInertia(fn (Assert $page) => $page->has('due.documents', 1)->where('documentPeriods.cv', 1));
    $this->actingAs($admin)->post('/admin/privacy/retention')->assertSessionHasNoErrors();

    $left = EmployeeDocument::withoutGlobalScopes()->orderBy('id')->pluck('id')->all();
    expect($left)->toBe([$contract->id, $still->id, $other->id])
        ->and(EmployeeDocumentVersion::withoutGlobalScopes()->count())->toBe(0);
    Storage::disk(EmployeeDocument::DISK)->assertMissing('cv2.pdf');

    // Saving the other periods alone keeps the types.
    $this->actingAs($admin)->put('/admin/privacy/durees', [...$periods, 'candidates_years' => 1])->assertSessionHasNoErrors();
    expect(RetentionRules::documents($a->company->fresh()))->toBe(['cv' => 1]);
});
