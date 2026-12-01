<?php

use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyNote;

/*
 * The model for every module's isolation test, run on a throwaway
 * company-owned model behind test-only routes: a list, an Excel export and a
 * page per row.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    CompanyNote::createTable();

    Route::middleware(['web', 'auth'])->group(function () {
        Route::get('/_test/notes', fn () => ['notes' => CompanyNote::pluck('body'), 'count' => CompanyNote::count()]);
        Route::get('/_test/notes/export', function () {
            $workbook = new Spreadsheet;
            $workbook->getActiveSheet()->fromArray(CompanyNote::pluck('body')->map(fn ($body) => [$body])->all());
            $path = tempnam(sys_get_temp_dir(), 'notes');
            (new Xlsx($workbook))->save($path);

            return response()->download($path, 'notes.xlsx')->deleteFileAfterSend();
        });
        Route::get('/_test/notes/{note}', fn (CompanyNote $note) => $note->body);
    });

    $this->note = app(CurrentCompany::class)->run($this->a->company, fn () => CompanyNote::create(['body' => 'Note confidentielle de la société A']));
});

test('company B\'s users get 404 on company A\'s rows', function () {
    $this->actingAs($this->a->employee)->get("/_test/notes/{$this->note->id}")->assertOk();

    foreach ([$this->b->admin, $this->b->hr, $this->b->employee] as $user) {
        $this->assertNotFoundFor($user, "/_test/notes/{$this->note->id}");
    }
});

test('company B\'s lists, counts and Excel files show none of company A\'s rows', function () {
    $this->actingAs($this->a->hr)->get('/_test/notes')->assertJsonPath('count', 1);

    $this->actingAs($this->b->hr);
    $this->get('/_test/notes')->assertJsonPath('count', 0);
    $this->assertCannotSee($this->get('/_test/notes'), 'Note confidentielle de la société A');
    $this->assertCannotSee($this->get('/_test/notes/export'), 'Note confidentielle de la société A');
});

test('the helpers catch a leak', function () {
    // Same company: the row is visible, so both helpers must fail.
    expect(fn () => $this->assertNotFoundFor($this->a->employee, "/_test/notes/{$this->note->id}"))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class)
        ->and(fn () => $this->assertCannotSee($this->actingAs($this->a->hr)->get('/_test/notes'), 'société A'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class)
        ->and(fn () => $this->assertCannotSee($this->actingAs($this->a->hr)->get('/_test/notes/export'), 'société A'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class);
});
