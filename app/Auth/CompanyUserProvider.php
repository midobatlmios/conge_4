<?php

namespace App\Auth;

use App\Models\Scopes\CompanyScope;
use App\Support\CurrentCompany;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds the user for sign-in, the session, "remember me" and password resets.
 *
 * On a company's subdomain only that company's users are found (the company
 * filter applies): someone from another company cannot sign in there, and a
 * session or "remember me" cookie of theirs is ignored.
 *
 * Without a company (nobody signed in yet) the filter would throw: the search
 * spans companies, which is safe because an e-mail address belongs to one
 * company only. With subdomains nobody signs in there; when every company
 * shares one address, this is how the account chooses the company.
 *
 * On the platform's own pages (CurrentCompany::outside) a company user's
 * session is not read at all.
 */
class CompanyUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        return app(CurrentCompany::class)->isOutside() ? null : parent::retrieveById($identifier);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        return app(CurrentCompany::class)->isOutside() ? null : parent::retrieveByToken($identifier, $token);
    }

    /**
     * @param  Model|null  $model
     * @return Builder<Model>
     */
    protected function newModelQuery($model = null)
    {
        $query = parent::newModelQuery($model);

        return app(CurrentCompany::class)->isSet() ? $query : $query->withoutGlobalScope(CompanyScope::class);
    }
}
