<?php

use App\Models\Company;
use App\Models\Department;
use App\Models\EmployeeImportRun;
use App\Models\EmployeeProfile;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\CompanyData;
use App\Services\EmployeeImport;
use App\Support\CurrentCompany;
use Database\Factories\EmployeeProfileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\TwoCompanies;

/*
 * T10, the import as a data migration: a dry run whose numbers the import
 * keeps, a rejects file to correct and send back, a history, and the same
 * file again without duplicates.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Storage::fake('uploads');
    // For the functions below: $a is protected.
    $this->people = $this->a;
    $this->boss = app(CurrentCompany::class)->run($this->a->company, fn () => User::factory()->create());
});

const TEAM_HEADINGS = ['Nom complet', 'E-mail professionnel', "Date d'embauche", 'Matricule', 'Département', 'Responsable', 'CIN', 'RIB', 'Enfants à charge',
    'Date de naissance', 'Situation familiale', 'Type de contrat', 'Catégorie', 'Salaire brut mensuel', 'Report année précédente (jours)', 'Congés déjà pris cette année (jours)'];

/** @param list<list<string>> $rows */
function teamFile(array $rows, array $headings = TEAM_HEADINGS): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    foreach ([$headings, ...$rows] as $r => $row) {
        foreach ($row as $c => $value) {
            $spreadsheet->getActiveSheet()->setCellValueExplicit([$c + 1, $r + 1], $value, DataType::TYPE_STRING);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'team').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'reprise.xlsx', null, null, true);
}

/** @return list<list<string>> A manager and their employee, every kind of data filled in. */
function fullTeam(): array
{
    return [
        ['Mehdi Lahlou', 'mehdi@atlas.ma', '01/02/2015', 'EMP-001', 'Commercial', '', 'AB111111', EmployeeProfileFactory::rib(), '2', '14/05/1980', 'Marié(e)', 'CDI', 'Cadre', '31000', '4', '7,5'],
        ['Sara Bennani', 'sara@atlas.ma', '01/09/2021', 'EMP-002', 'commercial', 'EMP-001', 'ab 222222', EmployeeProfileFactory::rib(), '0', '02/03/1992', 'célibataire', 'CDI', 'Employé', '12 500,50', '', '2'],
    ];
}

/** Uploads a file as company A's HR and returns its token. */
function sendTeam(UploadedFile $file): string
{
    parse_str(parse_url(test()->actingAs(test()->people->hr)->post('/admin/import', ['file' => $file])->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query['fichier'];
}

function dryRun(string $token): array
{
    return test()->actingAs(test()->people->hr)->get("/admin/import?fichier={$token}")->assertOk()->inertiaPage()['props'];
}

function confirmTeam(string $token, int $rejected = 0): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->people->hr)->post("/admin/import/{$token}/confirm", ['rejected' => $rejected]);
}

function inA(callable $callback): mixed
{
    return app(CurrentCompany::class)->run(test()->people->company, $callback);
}

/** The five numbers of a dry run or of a past import. */
function counts(array $from): array
{
    return array_map(fn (string $key) => $from[$key], ['read', 'creates', 'updates', 'unchanged', 'errors']);
}

/** Every table's rows, except the visitor's own session and cache. */
function databaseContents(): string
{
    return json_encode(collect(app(CompanyData::class)->tables())->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()]));
}

test('the dry run saves nothing and announces what the import does', function () {
    $token = sendTeam(teamFile([...fullTeam(), ['Sans date', 'sans@atlas.ma']]));
    $before = databaseContents();

    $check = dryRun($token)['check'];

    expect(databaseContents())->toBe($before)
        ->and(counts($check))->toBe([3, 2, 0, 0, 1])
        ->and(array_column($check['rows'], 'outcome'))->toBe(['create', 'create', 'rejected'])
        // Personal data stays on the server.
        ->and(json_encode($check))->not->toContain('AB111111');

    confirmTeam($token, 1)->assertSessionHasNoErrors();
    inA(function () use ($check) {
        $run = EmployeeImportRun::sole();
        expect(counts($run->present()))->toBe(counts($check))
            ->and($run->file_name)->toBe('reprise.xlsx')
            ->and($run->user_id)->toBe(test()->people->hr->id)
            ->and(User::whereIn('email', ['mehdi@atlas.ma', 'sara@atlas.ma', 'sans@atlas.ma'])->count())->toBe(2)
            ->and(User::firstWhere('email', 'sara@atlas.ma')->manager->email)->toBe('mehdi@atlas.ma');
    });
});

test('the same file again changes nothing, even after a change of APP_KEY', function (bool $newKey) {
    $rows = fullTeam();
    confirmTeam(sendTeam($file = teamFile($rows)))->assertSessionHasNoErrors();
    $entries = fn () => inA(fn () => PersonalDataAccess::count());
    $before = [$entries(), inA(fn () => EmployeeProfile::orderBy('id')->pluck('updated_at', 'id')->toJson())];
    expect($before[0])->toBeGreaterThan(0);

    if ($newKey) {
        // Encrypted values then never look equal to Eloquent.
        app('encrypter')->previousKeys([random_bytes(32)]);
    }
    $this->travel(1)->hours();
    $token = sendTeam(new UploadedFile($file->getPathname(), 'reprise.xlsx', null, null, true));
    $props = dryRun($token);
    expect(counts($props['check']))->toBe([2, 0, 0, 2, 0])
        ->and($props['check']['rows'][0]['warnings'])->toBe([])
        ->and($props['already_imported_at'])->not->toBeNull();
    confirmTeam($token)->assertSessionHasNoErrors();

    expect([$entries(), inA(fn () => EmployeeProfile::orderBy('id')->pluck('updated_at', 'id')->toJson())])->toBe($before)
        ->and(inA(fn () => User::where('email', 'like', '%@atlas.ma')->count()))->toBe(2)
        ->and(inA(fn () => EmployeeImportRun::latest('id')->first()->unchanged_count))->toBe(2);
})->with(['same key' => false, 'previous key' => true]);

test('the same file is still accepted the year after', function () {
    $this->travelTo('2026-06-15 10:00');
    $rows = fullTeam();
    confirmTeam(sendTeam(teamFile($rows)))->assertSessionHasNoErrors();

    $this->travelTo('2027-01-11 10:00');
    expect(counts(dryRun(sendTeam(teamFile($rows)))['check']))->toBe([2, 0, 0, 2, 0]);
});

test('an update lists and saves only what differs', function () {
    $rows = fullTeam();
    confirmTeam(sendTeam(teamFile($rows)))->assertSessionHasNoErrors();
    $rows[1][8] = '1';
    $rows[1][4] = 'Achats';
    $rows[1][13] = '14000';

    $token = sendTeam(teamFile($rows));
    $check = dryRun($token)['check'];
    expect(counts($check))->toBe([2, 0, 1, 1, 0])
        ->and($check['rows'][1]['changes'])->toBe(['Département', 'Enfants à charge'])
        // The salary differs: contracts are changed on the employee's page.
        ->and($check['rows'][1]['warnings'][0])->toContain('A déjà un contrat')
        ->and($check['new_departments'])->toBe(['Achats']);
    confirmTeam($token)->assertSessionHasNoErrors();

    inA(function () {
        $sara = User::firstWhere('email', 'sara@atlas.ma');
        expect($sara->department->name)->toBe('Achats')
            ->and($sara->profile->children_count)->toBe(1)
            ->and($sara->contracts()->count())->toBe(1)
            ->and(PersonalDataAccess::where('action', 'update_profile')->latest('id')->first()->detail)->toBe('Import Excel : Enfants à charge');
    });
});

test('valid rows are imported, the rejects file is corrected and completes the team', function () {
    $rows = fullTeam();
    $rows[0][6] = 'AB111111';
    $bad = ['Omar Tazi', 'omar@atlas.ma', '31/02/2020', 'EMP-003', 'Logistique', 'EMP-001', 'AB333333', $rib = EmployeeProfileFactory::rib(), '', '', '', '', '', '', '', ''];
    $token = sendTeam(teamFile([...$rows, $bad]));
    // Without agreeing to leave rows out, nothing is saved.
    confirmTeam($token)->assertSessionHasErrors('file');
    expect(inA(fn () => User::firstWhere('email', 'mehdi@atlas.ma')))->toBeNull();

    confirmTeam($token, 1)->assertSessionHasNoErrors();
    $run = inA(fn () => EmployeeImportRun::sole());
    // A department only a rejected row names is not created.
    expect(inA(fn () => Department::where('name', 'Logistique')->exists()))->toBeFalse()
        ->and(counts($run->present()))->toBe([3, 2, 0, 0, 1]);

    $content = $this->get("/admin/import/historique/{$run->id}/rejets")->assertOk()->streamedContent();
    expect(inA(fn () => PersonalDataAccess::where('action', 'import_rejects')->count()))->toBe(1);
    file_put_contents($path = tempnam(sys_get_temp_dir(), 'rejets').'.xlsx', $content);
    $workbook = IOFactory::load($path);
    expect($workbook->getSheetByName('Rejets')->toArray())->toBe([
        ['Ligne', 'Nom', 'Colonne', 'Valeur', 'Motif'],
        ['4', 'Omar Tazi', "Date d'embauche", '31/02/2020', "Date d'embauche invalide (JJ/MM/AAAA)."],
    ]);

    // Corrected in place and sent back as it is.
    $workbook->getSheet(0)->setCellValueExplicit('C2', '29/02/2020', DataType::TYPE_STRING);
    (new Xlsx($workbook))->save($path);
    $token = sendTeam(new UploadedFile($path, 'rejets.xlsx', null, null, true));
    expect(counts(dryRun($token)['check']))->toBe([1, 1, 0, 0, 0]);
    confirmTeam($token)->assertSessionHasNoErrors();

    inA(function () use ($rib) {
        $omar = User::firstWhere('email', 'omar@atlas.ma');
        expect($omar->manager->email)->toBe('mehdi@atlas.ma')
            ->and($omar->hire_date->toDateString())->toBe('2020-02-29')
            ->and($omar->profile->rib)->toBe($rib)
            ->and($omar->department->name)->toBe('Logistique');
    });
});

test('a rejected manager rejects their team, and nobody else', function () {
    $headings = ['Nom complet', 'E-mail professionnel', "Date d'embauche", 'Responsable'];
    $check = dryRun(sendTeam(teamFile([
        ['Chef', 'chef@atlas.ma', 'bientôt', ''],
        ['Adjoint', 'adjoint@atlas.ma', '01/01/2020', 'chef@atlas.ma'],
        ['Agent', 'agent@atlas.ma', '01/01/2020', 'adjoint@atlas.ma'],
        ['Autre', 'autre@atlas.ma', '01/01/2020', ''],
        // Already in the app: their own row being rejected changes nothing for their team.
        ['', $this->boss->email, '01/01/2020', ''],
        ['Membre', 'membre@atlas.ma', '01/01/2020', $this->boss->email],
    ], $headings)))['check'];

    expect(array_column($check['rows'], 'outcome'))->toBe(['rejected', 'rejected', 'rejected', 'create', 'rejected', 'create'])
        ->and($check['rows'][1]['errors'])->toBe(["Responsable rejeté (ligne 2) : corrigez d'abord cette ligne."])
        ->and($check['rows'][2]['errors'])->toBe(["Responsable rejeté (ligne 3) : corrigez d'abord cette ligne."]);
});

test('managers in a loop are rejected by the dry run, with those already in the app', function () {
    $headings = ['Nom complet', 'E-mail professionnel', "Date d'embauche", 'Responsable'];
    inA(fn () => $this->a->employee->forceFill(['manager_id' => $this->boss->id, 'hire_date' => '2020-01-01'])->save());

    $check = dryRun(sendTeam(teamFile([
        ['Un', 'un@atlas.ma', '01/01/2020', 'deux@atlas.ma'],
        ['Deux', 'deux@atlas.ma', '01/01/2020', 'un@atlas.ma'],
        ['Trois', 'trois@atlas.ma', '01/01/2020', 'un@atlas.ma'],
        [$this->boss->name, $this->boss->email, '01/01/2020', $this->a->employee->email],
        ['Libre', 'libre@atlas.ma', '01/01/2020', $this->a->employee->email],
    ], $headings)))['check'];

    expect(array_column($check['rows'], 'outcome'))->toBe(['rejected', 'rejected', 'rejected', 'rejected', 'create'])
        ->and($check['rows'][0]['errors'][0])->toContain('forment une boucle')
        ->and($check['rows'][2]['errors'][0])->toContain('Responsable rejeté')
        ->and($check['rows'][3]['errors'][0])->toContain('forment une boucle');
});

test('two rows for the same person, one by e-mail and one by matricule, are not both imported', function () {
    inA(fn () => $this->a->employee->forceFill(['matricule' => 'EMP-050', 'hire_date' => '2020-01-01'])->save());

    $check = dryRun(sendTeam(teamFile([
        ['Karim', $this->a->employee->email, '01/01/2020', ''],
        ['Karim bis', 'karim.bis@atlas.ma', '01/01/2020', 'EMP-050'],
    ], ['Nom complet', 'E-mail professionnel', "Date d'embauche", 'Matricule'])))['check'];

    expect($check['rows'][0]['errors'])->toBe([])
        ->and($check['rows'][1]['errors'][0])->toContain('Même employé que la ligne 2');
});

test('a manager whose e-mail changes in the same file is still found', function () {
    inA(fn () => $this->boss->forceFill(['matricule' => 'EMP-060', 'hire_date' => '2020-01-01'])->save());
    $token = sendTeam(teamFile([
        ['Chef', 'nouveau.chef@atlas.ma', '01/01/2020', 'EMP-060', ''],
        ['Membre', 'membre@atlas.ma', '01/01/2020', '', $this->boss->email],
    ], ['Nom complet', 'E-mail professionnel', "Date d'embauche", 'Matricule', 'Responsable']));

    confirmTeam($token)->assertSessionHasNoErrors();
    expect(inA(fn () => User::firstWhere('email', 'membre@atlas.ma')->manager_id))->toBe($this->boss->id);
});

test('new rejects since the dry run, or an import already running, stop the import', function () {
    $token = sendTeam(teamFile([...fullTeam(), ['Sans date', 'sans@atlas.ma']]));
    expect(dryRun($token)['check']['errors'])->toBe(1);

    $lock = Cache::lock("employee-import:{$this->a->company->id}", 60);
    $lock->get();
    confirmTeam($token, 1)->assertRedirect()->assertSessionHasErrors(['file' => 'Un import est déjà en cours : réessayez dans un instant.']);
    $lock->release();

    // Someone else takes one of the CINs meanwhile.
    inA(fn () => EmployeeProfile::factory()->for($this->a->employee)->create(['cin' => 'AB222222']));
    $response = confirmTeam($token, 1)->assertSessionHasErrors('file');
    expect($response->headers->get('Location'))->toContain("fichier={$token}")
        ->and(inA(fn () => User::firstWhere('email', 'mehdi@atlas.ma')))->toBeNull()
        ->and(inA(fn () => EmployeeImportRun::count()))->toBe(0);

    // Imported once: confirming again finds no file.
    confirmTeam($token, 2)->assertSessionHasNoErrors();
    confirmTeam($token, 2)->assertNotFound();
});

test('a file with only rejected rows is not imported', function () {
    confirmTeam(sendTeam(teamFile([['Sans date', 'sans@atlas.ma']])), 1)->assertSessionHasErrors(['file' => 'Aucune ligne valide à importer.']);
    expect(inA(fn () => EmployeeImportRun::count()))->toBe(0);
});

test('company B sees none of A\'s imports', function () {
    confirmTeam(sendTeam(teamFile([...fullTeam(), ['Sans date', 'sans@atlas.ma']])), 1);
    $run = inA(fn () => EmployeeImportRun::sole());

    expect(json_encode($this->get('/admin/import')->inertiaPage()['props']['history']))->toContain('reprise.xlsx');
    $this->get("/admin/import/historique/{$run->id}/rejets")->assertOk();

    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/import'), 'reprise.xlsx');
    $this->assertNotFoundFor($this->b->hr, "/admin/import/historique/{$run->id}/rejets");
    $this->actingAs($this->a->employee)->get("/admin/import/historique/{$run->id}/rejets")->assertForbidden();
});

test('old files are deleted, the counts stay', function () {
    confirmTeam(sendTeam(teamFile([...fullTeam(), ['Sans date', 'sans@atlas.ma']])), 1);
    $run = inA(fn () => EmployeeImportRun::sole());
    $token = sendTeam(teamFile(fullTeam()));
    $waiting = "companies/{$this->a->company->id}/imports/{$token}";
    $this->a->company->update(['status' => Company::SUSPENDED]);

    $this->artisan('imports:prune')->assertSuccessful();
    Storage::disk('uploads')->assertExists([$waiting, $run->rejects_path]);

    $this->travel(2)->days();
    $this->artisan('imports:prune')->assertSuccessful();
    Storage::disk('uploads')->assertMissing($waiting)->assertExists($run->rejects_path);

    $this->travel(29)->days();
    $this->artisan('imports:prune')->assertSuccessful();
    Storage::disk('uploads')->assertMissing($run->rejects_path);
    $run = inA(fn () => EmployeeImportRun::sole());
    expect($run->hasRejects())->toBeFalse()->and($run->rejected_count)->toBe(1);
});

test('a rounded number stays rejected until it is retyped', function () {
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([['Nom complet', 'E-mail professionnel', "Date d'embauche", 'RIB'], ['Ali', 'ali@atlas.ma', '01/01/2020', 230780123456789012345623]]);
    (new Xlsx($spreadsheet))->save($path = tempnam(sys_get_temp_dir(), 'rib').'.xlsx');

    inA(function () use ($path) {
        $import = app(EmployeeImport::class);
        $again = $import->check($import->rejects($import->check($path, $this->a->hr)), $this->a->hr);
        expect($again['errors'])->toBe(1)
            ->and($again['rows'][0]['errors'][0]['message'])->toContain('Excel a arrondi le nombre');
    });
});
