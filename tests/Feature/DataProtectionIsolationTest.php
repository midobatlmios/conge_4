<?php

use App\Models\CompanySetting;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\AuditChain;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\TwoCompanies;

/* 8.18: access log, retention, exports and CNDP details stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** A former employee who left 11 years ago (due for anonymization), in the current company. */
function leftLongAgo(string $name): User
{
    $company = app(CurrentCompany::class)->get();
    $person = User::factory()->forCompany($company)->create(['name' => $name, 'deactivated_at' => now()->subYears(11)]);
    $person->profile()->create(['cin' => 'ZZ'.random_int(100000, 999999)]);

    return $person;
}

beforeEach(function () {
    $current = app(CurrentCompany::class);
    $current->run($this->a->company, fn () => CompanySetting::create(['name' => 'Atlas', 'cndp_number' => 'D-GC-111/2026', 'privacy_contact' => 'dpo@atlas.test']));
    $current->run($this->b->company, fn () => CompanySetting::create(['name' => 'Bennani', 'cndp_number' => 'D-GC-222/2026', 'privacy_contact' => 'dpo@bennani.test']));

    // A's HR opens an employee file: logged in A.
    $this->actingAs($this->a->hr)->get("/admin/users/{$this->a->employee->id}")->assertOk();
});

test('access log entries carry the company of the person whose data was seen', function () {
    expect(PersonalDataAccess::withoutGlobalScopes()->where('subject_id', $this->a->employee->id)->value('company_id'))->toBe($this->a->company->id);
});

test('company B\'s access log and register show none of company A\'s entries or CNDP details', function () {
    $this->actingAs($this->a->admin);
    $this->assertStringContainsString($this->a->employee->name, json_encode($this->get('/admin/privacy/log')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->actingAs($this->b->admin);
    $this->assertCannotSee($this->get('/admin/privacy/log'), $this->a->employee->name, $this->a->hr->name);
    $this->assertCannotSee($this->get('/admin/privacy'), 'D-GC-111/2026', 'dpo@atlas.test');
    $this->assertCannotSee($this->actingAs($this->b->employee)->get('/protection-des-donnees'), 'D-GC-111/2026', 'dpo@atlas.test');
});

test('company B gets 404 on the data export of company A\'s employee', function () {
    $this->assertNotFoundFor($this->b->admin, "/admin/users/{$this->a->employee->id}/data-export");
    $this->assertNotFoundFor($this->b->hr, "/admin/users/{$this->a->employee->id}/data-export");
});

test('company B\'s retention never touches company A\'s former employees', function () {
    $current = app(CurrentCompany::class);
    $oldA = $current->run($this->a->company, fn () => leftLongAgo('Ancien Atlas'));
    $oldB = $current->run($this->b->company, fn () => leftLongAgo('Ancien Bennani'));

    $this->assertCannotSee($this->actingAs($this->b->admin)->get('/admin/privacy'), 'Ancien Atlas');
    $this->post('/admin/privacy/retention')->assertSessionHasNoErrors();

    expect(User::withoutGlobalScopes()->find($oldB->id)->anonymized_at)->not->toBeNull()
        ->and(User::withoutGlobalScopes()->find($oldA->id)->anonymized_at)->toBeNull()
        ->and(User::withoutGlobalScopes()->find($oldA->id)->name)->toBe('Ancien Atlas');
});

test('the retention command treats each company in turn', function () {
    $current = app(CurrentCompany::class);
    $oldA = $current->run($this->a->company, fn () => leftLongAgo('Ancien Atlas'));
    $oldB = $current->run($this->b->company, fn () => leftLongAgo('Ancien Bennani'));
    auth()->logout();

    $this->artisan('privacy:retention', ['--apply' => true])
        ->expectsOutputToContain($this->a->company->name)
        ->expectsOutputToContain($this->b->company->name)
        ->assertSuccessful();

    expect(User::withoutGlobalScopes()->whereIn('id', [$oldA->id, $oldB->id])->whereNotNull('anonymized_at')->count())->toBe(2);
});

test('each company has its own chain: numbers, check and Excel export never mix', function () {
    $chain = app(AuditChain::class);
    $this->actingAs($this->b->hr)->get("/admin/users/{$this->b->employee->id}")->assertOk();
    $numbers = fn ($people) => PersonalDataAccess::withoutGlobalScopes()->where('company_id', $people->company->id)->orderBy('number')->pluck('number')->all();
    expect($numbers($this->a))->toBe([1])->and($numbers($this->b))->toBe([1]);

    $export = $this->actingAs($this->a->admin)->get('/admin/privacy/log/export')->assertOk();
    $this->assertStringContainsString($this->a->employee->name, $this->readableContent($export));
    $this->assertCannotSee($this->actingAs($this->b->admin)->get('/admin/privacy/log/export'), $this->a->employee->name, $this->a->hr->name);

    // A's log is broken: B's is not, and B's page does not say otherwise.
    DB::table('personal_data_accesses')->where('company_id', $this->a->company->id)->where('number', 1)->update(['detail' => 'Faux']);
    expect($chain->check($this->a->company->id)->intact())->toBeFalse()
        ->and($chain->check($this->b->company->id)->intact())->toBeTrue();
    $this->actingAs($this->b->admin);
    expect($this->deferredProp('/admin/privacy/log', 'Admin/PrivacyLog', 'check')['intact'])->toBeTrue();
    $this->actingAs($this->a->admin);
    expect($this->deferredProp('/admin/privacy/log', 'Admin/PrivacyLog', 'check')['intact'])->toBeFalse();
});
