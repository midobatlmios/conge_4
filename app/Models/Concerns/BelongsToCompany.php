<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * For a model whose table has a company_id: its queries only see the current
 * company's rows, and a new row gets the current company. Both throw
 * NoCurrentCompany when there is none.
 *
 * @mixin Model
 *
 * @property int $company_id
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        // An id given explicitly (a seeder filling company B) is kept.
        static::creating(function (self $model) {
            $model->company_id ??= app(CurrentCompany::class)->idOrFail();
        });
    }

    /**
     * For validation: the id of one of the current company's rows. The plain
     * exists rule reads the table directly and would accept anyone's.
     */
    public static function existsInCompany(string $column = 'id'): Exists
    {
        return Rule::exists((new static)->getTable(), $column)->where('company_id', app(CurrentCompany::class)->idOrFail());
    }

    /** For validation: unique among the current company's rows only. */
    public static function uniqueInCompany(string $column): Unique
    {
        return Rule::unique((new static)->getTable(), $column)->where('company_id', app(CurrentCompany::class)->idOrFail());
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
