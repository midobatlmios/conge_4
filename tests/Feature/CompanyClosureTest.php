<?php

use App\Models\Company;
use App\Models\Demande;
use App\Models\Departure;
use App\Models\DisciplinaryCase;
use App\Models\Invoice;
use App\Models\PersonalDataAccess;
use App\Models\PlatformAdmin;
use App\Services\CompanyData;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/*
 * 8.36: the company's Administrateur downloads all its data (ZIP) and closes
 * its account; companies:delete-closed deletes the data 30 days later. The
 * other companies' data is untouched.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Storage::fake('uploads');
    config(['billing.closure_days' => 30]);
    $this->travelTo('2027-02-01 10:00');

    foreach ([$this->a, $this->b] as $people) {
        app(CurrentCompany::class)->run($people->company, fn () => Demande::create([
            'user_id' => $people->employee->id, 'date_demande' => '2027-01-10', 'date_debut' => '2027-03-02', 'date_fin' => '2027-03-04', 'type_conge' => 'annuel', 'etat' => 'en attente',
        ]));
        Storage::disk('uploads')->put("companies/{$people->company->id}/documents/contrat.pdf", "PDF de {$people->company->name}");
    }
});

/** @return array<string, int> Rows per company table. */
function rowsOf(Company $company): array
{
    return collect(app(CompanyData::class)->tables())->mapWithKeys(fn (string $table) => [$table => DB::table($table)->where('company_id', $company->id)->count()])->all();
}

/** @return array<string, string> The ZIP's files and contents. */
function zipContents(string $path): array
{
    $zip = new ZipArchive;
    $zip->open($path);
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }
    $zip->close();

    return $files;
}

test('only the Administrateur exports the data or closes the account', function () {
    foreach ([$this->b->hr, $this->b->employee] as $user) {
        $this->actingAs($user)->get('/admin/abonnement/export')->assertForbidden();
        $this->actingAs($user)->post('/admin/abonnement/fermeture', ['password' => 'password'])->assertForbidden();
    }

    expect($this->b->company->fresh()->isClosing())->toBeFalse();
});

test('the export holds all the company\'s tables and files, none of another company\'s, and no secrets', function () {
    $response = $this->actingAs($this->b->admin)->get('/admin/abonnement/export')->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('donnees-societe-b-2027-02-01.zip');

    $files = zipContents($response->getFile()->getPathname());
    $users = $files['donnees/users.csv'];

    expect(array_keys($files))->toContain('LISEZMOI.txt', 'donnees/demandes.csv', 'donnees/company_settings.csv', 'fichiers/documents/contrat.pdf')
        ->and($files['fichiers/documents/contrat.pdf'])->toBe('PDF de Société B')
        ->and($users)->toContain($this->b->admin->email, $this->b->employee->email)
        ->not->toContain($this->a->admin->email)
        ->not->toContain('password')
        ->not->toContain('remember_token')
        ->and(substr_count($files['donnees/demandes.csv'], "\n"))->toBe(2); // header + B's request

    // Bulk export of personal data: in the company's access log.
    expect(PersonalDataAccess::withoutGlobalScopes()->where('company_id', $this->b->company->id)->where('action', 'company_export')->count())->toBe(1);
});

/** One table of an export, as rows keyed by column. */
function csvRows(string $csv): array
{
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, substr($csv, 3)); // without the BOM
    rewind($stream);
    $columns = fgetcsv($stream, null, ',', '"', '');
    $rows = [];
    while ($row = fgetcsv($stream, null, ',', '"', '')) {
        $rows[] = array_combine($columns, $row);
    }

    return $rows;
}

test('encrypted fields are exported in clear; one that cannot be read is marked and reported', function () {
    Exceptions::fake();
    $facts = "Retard de 2 h, sans prévenir.\nDéjà signalé « à l'oral ».";
    app(CurrentCompany::class)->run($this->b->company, function () use ($facts) {
        $this->b->employee->profile()->updateOrCreate([], ['cin' => 'AB123456', 'rib' => '011780000012345678901234', 'address' => null]);
        $this->b->hr->profile()->updateOrCreate([], ['cin' => 'CD654321']);
        DisciplinaryCase::create(['user_id' => $this->b->employee->id, 'sanction' => 'avertissement', 'facts_on' => '2027-01-20', 'noticed_on' => '2027-01-20', 'facts' => $facts]);
        Departure::forceCreate(['user_id' => $this->b->employee->id, 'reason' => 'demission', 'notified_on' => '2027-01-20', 'last_day' => '2027-02-20', 'settlement' => ['lines' => [['label' => 'Congés non pris', 'amount' => 1500]]]]);
    });
    DB::table('employee_profiles')->where('user_id', $this->b->hr->id)->update(['cin' => 'eyJpdiI6broken']);
    expect(DB::table('employee_profiles')->where('user_id', $this->b->employee->id)->value('cin'))->not->toContain('AB123456');

    $files = zipContents($this->actingAs($this->b->admin)->get('/admin/abonnement/export')->assertOk()->getFile()->getPathname());
    $profiles = collect(csvRows($files['donnees/employee_profiles.csv']))->keyBy('user_id');

    expect($profiles[$this->b->employee->id])->toMatchArray(['cin' => 'AB123456', 'rib' => '011780000012345678901234', 'address' => ''])
        ->and($profiles[$this->b->hr->id]['cin'])->toBe('[illisible]')
        ->and(csvRows($files['donnees/disciplinary_cases.csv'])[0]['facts'])->toBe($facts)
        ->and(csvRows($files['donnees/departures.csv'])[0]['settlement'])->toBe('{"lines":[{"label":"Congés non pris","amount":1500}]}');
    Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), '1 value(s) of employee_profiles'));
});

test('closing asks for the password, and can be cancelled', function () {
    $this->actingAs($this->b->admin)->post('/admin/abonnement/fermeture', ['password' => 'wrong'])->assertSessionHasErrors('password');
    expect($this->b->company->fresh()->isClosing())->toBeFalse();

    $this->actingAs($this->b->admin)->post('/admin/abonnement/fermeture', ['password' => 'password'])->assertSessionHas('success');
    $company = $this->b->company->fresh();
    expect($company->deletion_on->toDateString())->toBe('2027-03-03')
        ->and($company->closure_requested_by)->toBe($this->b->admin->name);

    // Everyone sees it; the Administrateur sees it on the Abonnement page.
    $this->actingAs($this->b->employee)->get('/dashboard')->assertInertia(fn ($page) => $page->where('closing', ['deletion_on' => '2027-03-03']));
    $this->actingAs($this->a->employee)->get('/dashboard')->assertInertia(fn ($page) => $page->where('closing', null));
    $this->actingAs($this->b->admin)->get('/admin/abonnement')->assertInertia(fn ($page) => $page->where('closure.deletion_on', '2027-03-03'));

    $this->actingAs($this->b->admin)->delete('/admin/abonnement/fermeture')->assertSessionHas('success');
    expect($this->b->company->fresh()->isClosing())->toBeFalse();
});

test('an account read-only for an unpaid invoice can still be closed', function () {
    Invoice::create([
        'company_id' => $this->b->company->id, 'kind' => 'month', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'employees' => 3,
        'unit_price' => 50, 'months' => 1, 'amount' => 150, 'company_name' => 'Société B', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-16',
    ]);

    $this->actingAs($this->b->admin)->post('/admin/abonnement/fermeture', ['password' => 'password'])->assertSessionHas('success');
    expect($this->b->company->fresh()->isClosing())->toBeTrue();
});

test('30 days later the company\'s data is deleted, and nothing of another company', function () {
    $invoice = Invoice::create([
        'company_id' => $this->b->company->id, 'kind' => 'month', 'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'employees' => 3,
        'unit_price' => 50, 'months' => 1, 'amount' => 150, 'company_name' => 'Société B', 'issued_on' => '2027-02-01', 'due_on' => '2027-02-16',
    ]);
    $this->b->company->requestClosure($this->b->admin);
    $before = rowsOf($this->a->company);
    expect(rowsOf($this->b->company)['users'])->toBe(3);

    // Not yet the day before.
    $this->travelTo('2027-03-02 23:00');
    $this->artisan('companies:delete-closed')->assertSuccessful();
    expect(rowsOf($this->b->company)['users'])->toBe(3);

    $this->travelTo('2027-03-03 03:00');
    $this->artisan('companies:delete-closed')->assertSuccessful();

    $company = $this->b->company->fresh();
    $left = array_filter(rowsOf($company));
    expect($left)->toBe(['invoices' => 1]) // the platform's invoice stays
        ->and($invoice->fresh())->not->toBeNull()
        ->and($company->status)->toBe(Company::CLOSED)
        ->and($company->closed_at)->not->toBeNull()
        ->and($company->slug)->toBe('ferme-'.$company->id)
        ->and(Storage::disk('uploads')->exists("companies/{$company->id}/documents/contrat.pdf"))->toBeFalse();

    // Company A: every row and file as it was.
    expect(rowsOf($this->a->company))->toBe($before)
        ->and(Storage::disk('uploads')->get("companies/{$this->a->company->id}/documents/contrat.pdf"))->toBe('PDF de '.$this->a->company->name);

    // Its old address and the new one lead nowhere; running again does nothing.
    if (! CompanyHost::single()) {
        $this->get('http://societe-b.'.CompanyHost::domain().'/login')->assertNotFound();
        $this->get('http://ferme-'.$company->id.'.'.CompanyHost::domain().'/login')->assertNotFound();
    }
    $this->get($this->b->url('/carrieres'))->assertNotFound();
    $this->get(app(CompanyHost::class)->url($company->fresh(), '/carrieres'))->assertNotFound();
    $this->artisan('companies:delete-closed')->expectsOutput('Aucun compte à supprimer.')->assertSuccessful();
});

test('the platform shows closing and closed accounts, the latter only when asked', function () {
    $this->b->company->requestClosure($this->b->admin);
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));
    $admin = CompanyHost::adminUrl();

    expect($this->get($admin.'/entreprises/'.$this->b->company->id)->inertiaPage()['props']['company']['deletion_on'])->toBe('2027-03-03');

    $this->travelTo('2027-03-03 03:00');
    $this->artisan('companies:delete-closed')->assertSuccessful();

    $listed = fn (string $query = '') => collect($this->get($admin.'/entreprises'.$query)->inertiaPage()['props']['companies']['data'])->pluck('id')->all();
    expect($listed())->not->toContain($this->b->company->id)
        ->and($listed('?status=closed'))->toBe([$this->b->company->id])
        ->and($this->get($admin.'/')->inertiaPage()['props']['stats']['companies']['total'])->toBe(1);
});
