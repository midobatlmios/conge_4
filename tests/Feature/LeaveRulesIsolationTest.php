<?php

use App\Services\LeaveCalculator;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.9: each company may change its leave rules; the others keep the defaults. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->b->company->update(['leave_settings' => ['max_days_per_year' => 22, 'working_days' => [1, 2, 3, 4, 5, 6]]]);
});

test('a company\'s changed rules apply to it only; the others keep the defaults', function () {
    $current = app(CurrentCompany::class);

    expect($current->run($this->a->company, fn () => LeaveRules::get('max_days_per_year')))->toBe(config('conge.max_days_per_year'))
        ->and($current->run($this->b->company, fn () => LeaveRules::get('max_days_per_year')))->toBe(22)
        // A rule B did not change keeps the default.
        ->and($current->run($this->b->company, fn () => LeaveRules::get('carry_over_expiry')))->toBe(config('conge.carry_over_expiry'))
        ->and($current->run($this->b->company, fn () => app(LeaveCalculator::class)->maxDaysPerYear()))->toBe(22)
        ->and($current->run($this->a->company, fn () => app(LeaveCalculator::class)->maxDaysPerYear()))->toBe(18);
});

test('each employee\'s pages get their own company\'s rules', function () {
    $this->actingAs($this->a->employee)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('leaveRules.maxDaysPerYear', 18)->where('leaveRules.workingDays', [1, 2, 3, 4, 5]));

    $this->actingAs($this->b->employee)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('leaveRules.maxDaysPerYear', 22)->where('leaveRules.workingDays', [1, 2, 3, 4, 5, 6]));
});

test('working days follow the company: a Saturday counts for B only', function () {
    $current = app(CurrentCompany::class);
    // Friday 5 to Monday 8 June 2026.
    $days = fn () => app(LeaveCalculator::class)->workingDays('2026-06-05', '2026-06-08');

    expect($current->run($this->a->company, $days))->toBe(2)
        ->and($current->run($this->b->company, $days))->toBe(3);
});

test('only leave rules can be changed per company', function () {
    expect(fn () => LeaveRules::get('document_max_kb'))->toThrow(InvalidArgumentException::class);
});
