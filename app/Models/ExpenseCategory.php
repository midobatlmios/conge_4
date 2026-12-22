<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of expense the company pays back (7.3), with the most it pays per
 * expense (null: no ceiling).
 *
 * @property string $name
 * @property float|null $ceiling
 */
class ExpenseCategory extends Model
{
    use BelongsToCompany;

    /** What a company starts with. Ceilings are its own policy: none until HR sets them. */
    private const DEFAULTS = ['Transport', 'Repas', 'Hébergement', 'Carburant et péage', 'Fournitures', 'Autre'];

    protected $fillable = ['name', 'ceiling'];

    /** @var array<string, string> */
    protected $casts = ['ceiling' => 'float'];

    /** @return Collection<int, self> The current company's categories; the defaults first, when it has none. */
    public static function forCompany(): Collection
    {
        if (! static::query()->exists()) {
            foreach (self::DEFAULTS as $name) {
                static::create(['name' => $name]);
            }
        }

        return static::orderBy('name')->get(['id', 'name', 'ceiling']);
    }
}
