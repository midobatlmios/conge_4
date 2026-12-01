<?php

namespace App\Auth;

use App\Models\Scopes\CompanyScope;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds the user for sign-in, the session, "remember me" and password resets.
 *
 * At that point nobody is logged in yet, so there is no current company and
 * the company filter on User would throw. An e-mail address belongs to one
 * company only (unique app-wide), so the search can safely span companies;
 * the user found then sets the current company. Once each company has its
 * subdomain (8.23), the search will be limited to that company.
 */
class CompanyUserProvider extends EloquentUserProvider
{
    /**
     * @param  Model|null  $model
     * @return Builder<Model>
     */
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScope(CompanyScope::class);
    }
}
