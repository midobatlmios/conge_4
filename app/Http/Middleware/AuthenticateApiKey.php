<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Company;
use App\Services\ApiUsage;
use App\Support\ApiProblem;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API's door (T7): the key sent with the call names the company, whose
 * data only is then read. Nobody is signed in and there is no session.
 *
 * The same rules as the space itself: nothing for a closed account, refused
 * for a suspended one; an unpaid one can still read, which is all the API does.
 */
class AuthenticateApiKey
{
    /** Request attribute holding the ApiKey. */
    public const KEY = 'api_key';

    public function __construct(private readonly CurrentCompany $current, private readonly ApiUsage $usage) {}

    public function handle(Request $request, Closure $next): Response
    {
        $text = (string) $request->bearerToken();
        if ($text === '') {
            throw new ApiProblem('missing_key');
        }

        $key = ApiKey::findByText($text);
        $company = $key === null ? null : Company::query()->find($key->company_id);
        if ($key === null || $company === null || $company->status === Company::CLOSED || ! $this->isAt($request, $company)) {
            throw $this->wrongKey($request);
        }

        $request->attributes->set(self::KEY, $key);

        return $this->current->run($company, function () use ($request, $next, $key, $company) {
            $refusal = match (true) {
                $key->state() === ApiKey::REVOKED => 'revoked_key',
                $key->state() === ApiKey::EXPIRED => 'expired_key',
                $company->isSuspended() => 'company_suspended',
                default => null,
            };
            $response = $refusal === null ? $next($request) : ApiProblem::answer(new ApiProblem($refusal));

            // Refused calls too: they tell the Administrateur a program still uses an old key.
            $this->usage->record($key, explode('.', (string) $request->route()?->getName())[1] ?? '', $response->getStatusCode() >= 400, $request->ip());

            // Personal data: no proxy or program on the way may keep a copy.
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        });
    }

    /** On a company's own subdomain, only its keys work; any other address of ours takes them all. */
    private function isAt(Request $request, Company $company): bool
    {
        return in_array(CompanyHost::slugFrom($request->getHost()), [null, $company->slug], true);
    }

    /** The same answer whether the key never existed or belongs to another company. */
    private function wrongKey(Request $request): ApiProblem
    {
        $attempts = 'api-wrong-key:'.$request->ip();
        if (RateLimiter::hit($attempts) > config('api.wrong_keys_per_minute')) {
            return new ApiProblem('too_many_calls', ['Retry-After' => RateLimiter::availableIn($attempts)]);
        }

        return new ApiProblem('invalid_key');
    }
}
