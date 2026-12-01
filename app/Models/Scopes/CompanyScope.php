<?php

namespace App\Models\Scopes;

use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Keeps every query on the current company's rows. With no current company it
 * throws rather than return everyone's. Code that really must see all
 * companies (the super-admin's counts) opts out with
 * withoutGlobalScope(CompanyScope::class).
 */
class CompanyScope implements Scope
{
    /** @param  Builder<Model>  $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('company_id'), app(CurrentCompany::class)->idOrFail());
    }
}
