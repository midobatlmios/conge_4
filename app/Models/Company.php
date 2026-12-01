<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A company using the platform, reached on its own subdomain (slug). Company
 * #1 is the one the app served before it became multi-company.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $status
 */
class Company extends Model
{
    /** The company that owned all the data before multi-company. */
    public const FIRST = 1;

    public const ACTIVE = 'active';

    protected $fillable = ['name', 'slug', 'status'];

    /** @return HasOne<CompanySetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }
}
