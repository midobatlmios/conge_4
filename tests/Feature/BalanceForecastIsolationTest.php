<?php

use App\Notifications\BalanceForecastReminder;
use App\Services\Reminders;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TwoCompanies;

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-10-01 09:00');
    // In each company, the employee was hired in June (10.5 days left) and reports to HR.
    foreach ([[$this->a, 'Karim Atlas'], [$this->b, 'Salma Bennani']] as [$people, $name]) {
        app(CurrentCompany::class)->run($people->company, fn () => $people->employee
            ->forceFill(['name' => $name, 'hire_date' => '2026-06-01', 'manager_id' => $people->hr->id])->save());
    }
});

test('company B\'s forecast lists none of company A\'s people', function () {
    $a = collect($this->actingAs($this->a->hr)->get('/admin/indicators?year=2026')->assertOk()->inertiaPage()['props']['forecast']);
    expect($a->pluck('name'))->toContain('Karim Atlas')->not->toContain('Salma Bennani');

    $this->actingAs($this->b->hr);
    $b = collect($this->get('/admin/indicators?year=2026')->assertOk()->inertiaPage()['props']['forecast']);
    expect($b->pluck('name'))->toContain('Salma Bennani')->not->toContain('Karim Atlas');
    $this->assertCannotSee($this->get('/admin/indicators?year=2026'), 'Karim Atlas');
});

test('each company\'s October reminder only lists its own people', function () {
    Notification::fake();

    app(CurrentCompany::class)->run($this->b->company, fn () => app(Reminders::class)->run());

    Notification::assertSentTo($this->b->hr, BalanceForecastReminder::class,
        fn (BalanceForecastReminder $n) => $n->toArray($this->b->hr)['comment'] === 'Salma Bennani');
    Notification::assertNotSentTo($this->a->hr, BalanceForecastReminder::class);
});
