<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For a model whose table has a company_id: its queries only see the current
 * company's rows, and a new row gets the current company. Both throw
 * NoCurrentCompany when there is none.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        // An id given explicitly (a seeder filling company B) is kept.
        static::creating(function (Model $model) {
            $model->company_id ??= app(CurrentCompany::class)->idOrFail();
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
