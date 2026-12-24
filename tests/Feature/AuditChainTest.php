<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\AuditChain;
use App\Services\AuditLogWorkbook;
use App\Services\CompanyData;
use App\Support\AuditCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/* T3: the access log shows any change made outside the app. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Amina Admin']);
    $this->hr = User::factory()->create(['role' => Role::Hr, 'name' => 'Hicham RH']);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Sara Bennani']);
});

function logEntries(int $count): void
{
    foreach (range(1, $count) as $i) {
        PersonalDataAccess::record(test()->hr, test()->employee, 'open_document', "Pièce {$i} « é »");
    }
}

function checkLog(): AuditCheck
{
    return app(AuditChain::class)->check(Company::FIRST);
}

function rawEntry(int $number)
{
    return DB::table('personal_data_accesses')->where('company_id', Company::FIRST)->where('number', $number);
}

test('entries are numbered, each linked to the one before, and the log holds', function () {
    logEntries(5);
    PersonalDataAccess::record(null, null, 'retention');

    $entries = PersonalDataAccess::orderBy('number')->get();
    expect($entries->pluck('number')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($entries[0]->previous_hash)->toBeNull()
        ->and($entries->skip(1)->pluck('previous_hash')->all())->toBe($entries->take(5)->pluck('hash')->all())
        ->and(checkLog())->intact()->toBeTrue()->count->toBe(6)->lastHash->toBe($entries->last()->hash)->sealedCount->toBe(0);
});

test('an empty log holds', function () {
    expect(checkLog())->intact()->toBeTrue()->count->toBe(0);
});

test('changing any part of an entry breaks the log there', function (string $column, mixed $value) {
    logEntries(4);
    rawEntry(2)->update([$column => $value]);

    expect(checkLog())->intact()->toBeFalse()->reason->toBe(AuditCheck::CHANGED)->brokenNumber->toBe(2)->count->toBe(1);
})->with([
    ['detail', 'Autre chose'],
    ['detail', null],
    ['action', 'view_file'],
    ['actor_id', null],
    ['subject_id', 999],
    ['ip', '10.0.0.1'],
    ['created_at', '2020-01-01 00:00:00'],
    ['hash', str_repeat('0', 64)],
    ['previous_hash', null],
]);

test('a rewritten entry with a plain hash recomputed without the key is caught', function () {
    logEntries(2);
    $entry = rawEntry(2)->first();
    rawEntry(2)->update(['detail' => 'Faux', 'hash' => hash('sha256', json_encode([$entry->previous_hash, 'Faux']))]);

    expect(checkLog())->reason->toBe(AuditCheck::CHANGED)->brokenNumber->toBe(2);
});

test('removing an entry is caught, at the start, in the middle or at the end', function () {
    logEntries(5);

    $broken = function (array $numbers): AuditCheck {
        DB::beginTransaction();
        DB::table('personal_data_accesses')->whereIn('number', $numbers)->delete();
        $check = checkLog();
        DB::rollBack();

        return $check;
    };

    expect($broken([1]))->reason->toBe(AuditCheck::MISSING)->brokenNumber->toBe(1)
        ->and($broken([3]))->reason->toBe(AuditCheck::MISSING)->brokenNumber->toBe(3)
        ->and($broken([4, 5]))->reason->toBe(AuditCheck::CUT)->brokenNumber->toBe(4)
        ->and($broken([1, 2, 3, 4, 5]))->reason->toBe(AuditCheck::CUT)->brokenNumber->toBe(1)
        ->and(checkLog())->intact()->toBeTrue();
});

test('renumbering after a removal does not hide it', function () {
    logEntries(3);
    rawEntry(2)->delete();
    rawEntry(3)->update(['number' => 2]);

    expect(checkLog())->reason->toBe(AuditCheck::CHANGED)->brokenNumber->toBe(2);
});

test('removing the last entries and moving the recorded end back is caught', function () {
    logEntries(3);
    rawEntry(3)->delete();
    DB::table('audit_chains')->update(['last_number' => 2, 'last_hash' => rawEntry(2)->value('hash')]);

    expect(checkLog())->reason->toBe(AuditCheck::END_CHANGED)->brokenNumber->toBe(2);
});

test('an entry added outside the app is caught, and so is a log whose recorded end is gone', function () {
    logEntries(2);
    $row = (array) rawEntry(2)->first();
    unset($row['id']);
    DB::table('personal_data_accesses')->insert([...$row, 'number' => 3, 'previous_hash' => $row['hash']]);
    expect(checkLog())->reason->toBe(AuditCheck::ADDED)->brokenNumber->toBe(3);

    rawEntry(3)->delete();
    expect(checkLog())->intact()->toBeTrue();

    DB::table('audit_chains')->delete();
    expect(checkLog())->reason->toBe(AuditCheck::ADDED)->brokenNumber->toBe(1);
});

test('the app itself refuses to change or delete an entry', function () {
    logEntries(1);
    $entry = PersonalDataAccess::sole();

    expect(fn () => $entry->update(['detail' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(checkLog())->intact()->toBeTrue();
});

test('an entry rolled back with its change leaves no gap', function () {
    logEntries(1);
    try {
        DB::transaction(function () {
            logEntries(1);
            throw new RuntimeException('undone');
        });
    } catch (RuntimeException) {
    }
    logEntries(1);

    expect(checkLog())->intact()->toBeTrue()->count->toBe(2);
});

test('deleting or renaming an account leaves the log intact, and the page says who it was', function () {
    logEntries(1);
    $id = $this->hr->id;
    $this->employee->update(['name' => 'Ancien employé']);
    $this->actingAs($this->hr)->delete('/settings/profile', ['password' => 'password'])->assertRedirect('/');

    expect(User::find($id))->toBeNull()
        ->and(PersonalDataAccess::first()->actor_id)->toBe($id)
        ->and(checkLog())->intact()->toBeTrue();
    $this->actingAs($this->admin)->get('/admin/privacy/log')
        ->assertInertia(fn (Assert $page) => $page->where('entries.data.0.actor', "Compte supprimé (n° {$id})"));
});

test('after a change of APP_KEY the log holds while the old key is listed', function () {
    logEntries(2);
    $old = config('app.key');
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);
    logEntries(1);
    expect(checkLog())->intact()->toBeTrue()->count->toBe(3);

    config(['app.previous_keys' => []]);
    expect(checkLog())->reason->toBe(AuditCheck::CHANGED)->brokenNumber->toBe(1);
});

test('entries written before the log was sealed are chained in order by the migration', function () {
    $migration = require database_path('migrations/2026_12_28_000001_chain_personal_data_accesses.php');
    logEntries(3);
    $migration->down();
    expect(Schema::hasColumn('personal_data_accesses', 'hash'))->toBeFalse();

    $migration->up();
    logEntries(1);

    expect(checkLog())->intact()->toBeTrue()->count->toBe(4)->sealedCount->toBe(3)
        ->and(rawEntry(1)->value('detail'))->toBe('Pièce 1 « é »')
        ->and(fn () => app(AuditChain::class)->sealExisting(Company::FIRST))->toThrow(LogicException::class);
});

test('closing a company removes its log and leaves the others intact', function () {
    logEntries(2);
    $other = Company::create(['name' => 'Autre', 'slug' => 'autre']);
    PersonalDataAccess::record(User::factory()->forCompany($other)->create(), null, 'company_export');

    app(CompanyData::class)->delete($other);

    expect(DB::table('audit_chains')->pluck('company_id')->all())->toBe([Company::FIRST])
        ->and(app(AuditChain::class)->check($other->id))->intact()->toBeTrue()->count->toBe(0)
        ->and(checkLog())->intact()->toBeTrue()->count->toBe(2);
});

// ---------------------------------------------------------------- command

test('audit:verify checks each company and reports a broken log', function () {
    Exceptions::fake();
    logEntries(3);
    $other = Company::create(['name' => 'Autre', 'slug' => 'autre']);
    PersonalDataAccess::record(User::factory()->forCompany($other)->create(), null, 'company_export');
    $this->artisan('audit:verify')->expectsOutputToContain('Journal intact : 3 entrée(s)')->assertSuccessful();
    Exceptions::assertNothingReported();

    rawEntry(2)->update(['detail' => 'Faux']);

    $this->artisan('audit:verify')
        ->expectsOutputToContain('Journal rompu à l\'entrée n° 2')
        ->expectsOutputToContain('Autre (#'.$other->id.') — Journal intact')
        ->assertFailed();
    Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'broken at entry 2'));

    $this->artisan('audit:verify', ['--company' => 'autre'])->assertSuccessful();
    $this->artisan('audit:verify', ['--company' => (string) Company::FIRST])->assertFailed();
    $this->artisan('audit:verify', ['--company' => 'inconnue'])->assertFailed();
});

// ---------------------------------------------------------------- page

test('the page shows whether the log holds, and its first broken entry', function () {
    logEntries(3);
    $this->actingAs($this->admin)->get('/admin/privacy/log')->assertInertia(fn (Assert $page) => $page->missing('check'));
    expect($this->deferredProp('/admin/privacy/log', 'Admin/PrivacyLog', 'check'))->toMatchArray(['intact' => true, 'count' => 3]);

    rawEntry(2)->update(['detail' => 'Faux']);
    expect($this->deferredProp('/admin/privacy/log', 'Admin/PrivacyLog', 'check'))
        ->toMatchArray(['intact' => false, 'brokenNumber' => 2, 'reason' => 'changed']);
});

test('the log is filtered by Moroccan days', function () {
    // 23:30 UTC is already the next day in Casablanca.
    $this->travelTo('2026-06-10 23:30:00', fn () => logEntries(1));
    $this->travelTo('2026-06-12 12:00:00', fn () => logEntries(1));

    $total = fn (string $query) => $this->actingAs($this->admin)->get("/admin/privacy/log?{$query}")->assertOk()->inertiaPage()['props']['entries']['total'];
    expect($total('from=2026-06-11&to=2026-06-11'))->toBe(1)
        ->and($total('to=2026-06-10'))->toBe(0)
        ->and($total('from=2026-06-11'))->toBe(2)
        ->and($total('from=n-importe-quoi'))->toBe(2);
});

// ---------------------------------------------------------------- Excel

/** Downloads the export as the Administrateur. */
function exportedLog(string $query = ''): Spreadsheet
{
    $response = test()->actingAs(test()->admin)->get('/admin/privacy/log/export'.$query)->assertOk();

    return IOFactory::load($response->baseResponse->getFile()->getPathname());
}

test('the Excel export holds the entries, the check and the last hash, and is itself logged', function () {
    logEntries(2);
    PersonalDataAccess::record($this->hr, $this->employee, 'open_document', '=1+1');

    $workbook = exportedLog();
    $last = PersonalDataAccess::latest('number')->first();
    $log = $workbook->getSheetByName('Journal');
    $proof = collect($workbook->getSheetByName('Vérification')->toArray())->pluck(1, 0);

    expect($last)->action->toBe('log_export')->actor_id->toBe($this->admin->id)->number->toBe(4)
        ->and($log->getCell('A5')->getValue())->toEqual(4)
        ->and($log->getCell('H5')->getValue())->toBe($last->hash)
        ->and($log->getCell('C6')->getValue())->toBe('Hicham RH')
        ->and($log->getCell('D6')->getValue())->toBe('Sara Bennani')
        // A name that looks like a formula stays a text.
        ->and($log->getCell('F6')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($log->getCell('F6')->getValue())->toBe('=1+1')
        ->and($proof['Résultat'])->toBe('Journal intact : 4 entrée(s) vérifiée(s)')
        ->and($proof['Empreinte de cette entrée'])->toBe($last->hash);
});

test('the export follows the filters, and says when the log is broken', function () {
    logEntries(3);
    PersonalDataAccess::record($this->hr, $this->employee, 'view_file');
    rawEntry(2)->update(['detail' => 'Faux']);

    $workbook = exportedLog('?action=view_file');
    $log = $workbook->getSheetByName('Journal');

    expect($log->getHighestRow())->toBe(5)
        ->and($log->getCell('E5')->getValue())->toBe('Consultation de la fiche')
        ->and($log->getCell('A2')->getValue())->toContain('action : Consultation de la fiche')
        ->and($workbook->getSheetByName('Vérification')->getCell('B4')->getValue())->toContain('Journal rompu à l\'entrée n° 2');
});

test('too many entries for one file: asked for a shorter period, nothing is logged', function () {
    logEntries(1);
    $row = (array) rawEntry(1)->first();
    unset($row['id']);
    foreach (array_chunk(range(2, AuditLogWorkbook::MAX_ROWS), 500) as $numbers) {
        DB::table('personal_data_accesses')->insert(array_map(fn (int $number) => [...$row, 'number' => $number], $numbers));
    }

    $this->actingAs($this->admin)->get('/admin/privacy/log/export?action=open_document')
        ->assertRedirect(route('admin.privacy.log', ['action' => 'open_document']))->assertSessionHas('error');
    expect(PersonalDataAccess::where('action', 'log_export')->exists())->toBeFalse();
});

test('only the Administrateur exports the log', function () {
    foreach ([Role::Hr, Role::Payroll, Role::User] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin/privacy/log/export')->assertForbidden();
    }
});
