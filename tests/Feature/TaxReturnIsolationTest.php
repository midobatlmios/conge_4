<?php

use App\Models\CompanySetting;
use App\Models\EmploymentContract;
use App\Models\PayrollRun;
use App\Models\TaxReturn;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\TwoCompanies;

/* 7.4: the yearly return, its files and codes stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-07-10');
    foreach ([[$this->a, 'Atlas Distribution', '40111222'], [$this->b, 'Bennani Textile', '40333444']] as [$side, $name, $if]) {
        app(CurrentCompany::class)->run($side->company, function () use ($side, $name, $if) {
            CompanySetting::updateOrCreate([], ['name' => $name, 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'if_number' => $if]);
            $side->employee->forceFill(['hire_date' => '2020-01-01'])->save();
            EmploymentContract::create(['user_id' => $side->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2020-01-01']);
            TaxReturn::create(['year' => 2026, 'commune_code' => "C{$if}", 'rate_codes' => ['25' => "T{$if}"]]);
        });
        $this->actingAs($side->hr)->post('/admin/payslips/prepare', ['month' => '2026-06'])->assertSessionHas('success');
    }
    PayrollRun::withoutGlobalScopes()->update(['status' => 'locked']);
});

test('each company sees and exports its own people and codes only', function () {
    foreach ([[$this->a, $this->b, '40111222', '40333444'], [$this->b, $this->a, '40333444', '40111222']] as [$own, $other, $if, $otherIf]) {
        $lastName = fn ($side) => explode(' ', $side->employee->name, 2)[1];
        $this->actingAs($own->hr);

        $page = json_encode($this->get('/admin/declaration-ir?year=2026')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE);
        $xml = $this->get('/admin/declaration-ir/2026/xml')->assertOk()->getContent();
        $sheet = json_encode(IOFactory::load($this->get('/admin/declaration-ir/2026/excel')->getFile()->getPathname())->getSheet(0)->toArray(), JSON_UNESCAPED_UNICODE);

        expect($page)->toContain($lastName($own), "C{$if}")->not->toContain($lastName($other))->not->toContain($otherIf)
            ->and($xml)->toContain($lastName($own), $if)->not->toContain($lastName($other))->not->toContain($otherIf)
            ->and($sheet)->toContain($lastName($own))->not->toContain($lastName($other));
    }
});

test('company B gets 404 on the summary of company A\'s employee', function () {
    $url = "/admin/declaration-ir/2026/employes/{$this->a->employee->id}/pdf";
    $this->actingAs($this->a->hr)->get($url)->assertOk();

    $this->assertNotFoundFor($this->b->admin, $url);
});

test('saving company B\'s codes leaves company A\'s alone', function () {
    $this->actingAs($this->b->hr)->put('/admin/declaration-ir/2026', ['commune_code' => 'NEW', 'payment_method' => 'CH'])->assertSessionHasNoErrors();

    $codes = TaxReturn::withoutGlobalScopes()->pluck('commune_code', 'company_id');
    expect($codes[$this->a->company->id])->toBe('C40111222')->and($codes[$this->b->company->id])->toBe('NEW');
});
