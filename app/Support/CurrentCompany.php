<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\Auth;

/**
 * The company whose data the current request, command or job works on.
 *
 * In a web request it is the company of the subdomain, or the signed-in
 * user's when every company shares one address (ResolveCompanyFromHost).
 * Commands, jobs and tests have no logged-in user:
 * they set it explicitly with set() or run().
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

    /** @var list<int|null> Companies set before each running queued job. */
    private array $beforeJobs = [];

    /**
     * A queued job starts: work for the company it was dispatched from
     * (AppServiceProvider stores it in the job's payload).
     */
    public function beginJob(?int $companyId): void
    {
        $this->beforeJobs[] = $this->id;
        $this->id = $companyId;
    }

    /** The job is over (done or failed): back to the company before it. */
    public function endJob(): void
    {
        if ($this->beforeJobs !== []) {
            $this->id = array_pop($this->beforeJobs);
        }
    }

    public function fallBackTo(?int $companyId): void
    {
        $this->fallback = $companyId;
    }

    /**
     * Whether the company was set explicitly (the subdomain, a command, a job)
     * rather than taken from the logged-in user.
     */
    public function isSet(): bool
    {
        return $this->id !== null;
    }

    public function has(): bool
    {
        return $this->id() !== null;
    }

    /** The platform's own pages are being served: nobody is signed in to a company there. */
    private bool $outside = false;

    public function isOutside(): bool
    {
        return $this->outside;
    }

    /**
     * Run $callback for a page of the platform itself (public site,
     * administration). When it shares its address, so its session, with the
     * companies, a user signed in to one of them stays out of these pages.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function outside(callable $callback): mixed
    {
        $previous = $this->outside;
        $this->outside = true;

        try {
            return $callback();
        } finally {
            $this->outside = $previous;
        }
    }

    /** @throws NoCurrentCompany */
    public function idOrFail(): int
    {
        return $this->id() ?? throw new NoCurrentCompany;
    }

    /**
     * Where the current company's files go on the uploads disk:
     * "companies/{id}/{$path}" (documents, certificates, CVs, logos, imports).
     */
    public function storagePath(string $path): string
    {
        return 'companies/'.$this->idOrFail().'/'.ltrim($path, '/');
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
