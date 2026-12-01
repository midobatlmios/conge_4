<?php

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\NoCurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CompanyNote;

uses(RefreshDatabase::class);

beforeEach(function () {
    CompanyNote::createTable();

    $this->a = Company::findOrFail(Company::FIRST);
    $this->b = Company::create(['name' => 'Société B', 'slug' => 'societe-b']);
    $this->current = app(CurrentCompany::class);
    $this->current->fallBackTo(null); // as in the app: nothing set means no company
});

test('without a current company, reading or creating throws instead of mixing companies', function () {
    expect(fn () => CompanyNote::query()->count())->toThrow(NoCurrentCompany::class)
        ->and(fn () => CompanyNote::create(['body' => 'x']))->toThrow(NoCurrentCompany::class);
});

test('a new row gets the current company, and queries only see that company\'s rows', function () {
    $this->current->set($this->a);
    $mine = CompanyNote::create(['body' => 'A']);
    $this->current->set($this->b);
    $theirs = CompanyNote::create(['body' => 'B']);

    $this->current->set($this->a);
    expect($mine->company_id)->toBe($this->a->id)
        ->and($theirs->company_id)->toBe($this->b->id)
        ->and(CompanyNote::pluck('body')->all())->toBe(['A'])
        ->and(CompanyNote::count())->toBe(1)
        ->and(CompanyNote::find($theirs->id))->toBeNull()
        ->and($mine->company->is($this->a))->toBeTrue()
        ->and(CompanyNote::withoutGlobalScope(CompanyScope::class)->count())->toBe(2);
});

test('in a request, the current company is the logged-in user\'s', function () {
    $userB = User::factory()->create();
    $userB->forceFill(['company_id' => $this->b->id])->save();
    $this->current->run($this->a, fn () => CompanyNote::create(['body' => 'A']));

    $this->actingAs($userB);

    expect($this->current->id())->toBe($this->b->id)
        ->and(CompanyNote::count())->toBe(0);
    CompanyNote::create(['body' => 'B']);
    expect(CompanyNote::pluck('company_id')->all())->toBe([$this->b->id]);
});

test('a company id given explicitly is kept', function () {
    $this->current->set($this->a);
    $note = new CompanyNote(['body' => 'seeded for B']);
    $note->company_id = $this->b->id;
    $note->save();

    expect(CompanyNote::find($note->id))->toBeNull() // not visible from A
        ->and(CompanyNote::withoutGlobalScope(CompanyScope::class)->find($note->id)->company_id)->toBe($this->b->id);
});

test('run() switches company for a callback and puts the previous one back, even after an error', function () {
    $this->current->set($this->a);

    expect($this->current->run($this->b, fn () => $this->current->id()))->toBe($this->b->id)
        ->and($this->current->id())->toBe($this->a->id);

    expect(fn () => $this->current->run($this->b, fn () => throw new RuntimeException('boom')))->toThrow(RuntimeException::class)
        ->and($this->current->id())->toBe($this->a->id);
});
