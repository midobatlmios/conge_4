<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\Auth;

/**
 * The company whose data the current request, command or job works on.
 *
 * In a web request it is the logged-in user's company. Commands, jobs and
 * tests have no logged-in user: they set it explicitly with set() or run().
 * Models using BelongsToCompany read it to filter their queries.
 */
class CurrentCompany
{
    /** Set explicitly; when null, the logged-in user's company is used. */
    private ?int $id = null;

    public function set(Company|int|null $company): void
    {
        $this->id = $company instanceof Company ? $company->getKey() : $company;
    }

    /**
     * Used when nothing else gives a company. Tests only: the base TestCase
     * sets company #1 so single-company tests need no setup; isolation tests
     * remove it so a forgotten company throws. Never set in the app.
     */
    private ?int $fallback = null;

    public function id(): ?int
    {
        // Not cached: logging in or out (actingAs in tests) changes it.
        return $this->id ?? Auth::user()?->company_id ?? $this->fallback;
    }

    public function fallBackTo(?int $companyId): void
    {
        $this->fallback = $companyId;
    }

    public function has(): bool
    {
        return $this->id() !== null;
    }

    /** @throws NoCurrentCompany */
    public function idOrFail(): int
    {
        return $this->id() ?? throw new NoCurrentCompany;
    }

    public function get(): Company
    {
        return Company::query()->findOrFail($this->idOrFail());
    }

    /**
     * Run $callback for $company (a command looping over companies…), then
     * put back the previous one, even if $callback throws.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(Company|int $company, callable $callback): mixed
    {
        $previous = $this->id;
        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
