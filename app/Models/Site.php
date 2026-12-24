<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company site (head office, warehouse…). Its employees follow the national
 * holidays plus the site's own local holidays.
 *
 * @property string $name
 * @property string|null $city
 */
class Site extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name', 'city'];

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Holiday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }
}
