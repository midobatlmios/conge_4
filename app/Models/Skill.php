<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A skill the company follows (Excel, conduite de chariot…): a column of the
 * skills matrix (7.2).
 *
 * @property string $name
 */
class Skill extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name'];

    /** @return HasMany<EmployeeSkill, $this> */
    public function levels(): HasMany
    {
        return $this->hasMany(EmployeeSkill::class);
    }
}
