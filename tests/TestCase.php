<?php

namespace Tests;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Holiday;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Holiday keys are cached in a static property; a test's database is
        // rolled back without model events, so start every test with a clean cache.
        Holiday::flushKeys();
        \App\Services\LeaveCalculator::flushUserSites();

        // Single-company tests read data outside requests (no one logged in):
        // it is company #1's. Isolation tests (TwoCompanies) get no fallback, so
        // code that forgets the company throws. (Traits are set up before this
        // line runs, so the check must be here rather than in TwoCompanies.)
        if (! in_array(Concerns\TwoCompanies::class, class_uses_recursive(static::class), true)) {
            app(\App\Support\CurrentCompany::class)->fallBackTo(\App\Models\Company::FIRST);
        }
    }

    /** What the page fetches once shown (Inertia::defer): the signed-in user's $prop of $component. */
    protected function deferredProp(string $url, string $component, string $prop): mixed
    {
        return $this->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => $component,
            'X-Inertia-Partial-Data' => $prop,
        ])->assertOk()->json("props.{$prop}");
    }
}
