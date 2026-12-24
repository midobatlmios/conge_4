<?php

namespace App\Services\Analytics;

use Illuminate\Support\Collection;

/** Small statistics helpers for the HR analytics (roadmap §10). */
class Stats
{
    /**
     * Quantile with linear interpolation between the closest ranks (the
     * spreadsheet QUARTILE.INC / PERCENTILE.INC method): 0.5 is the median.
     *
     * @param  Collection<int, covariant int|float>|list<int|float>  $values  at least one
     */
    public static function quantile(Collection|array $values, float $q): float
    {
        $sorted = collect($values)->map(fn ($value) => (float) $value)->sort()->values();
        $position = ($sorted->count() - 1) * $q;
        $low = (int) floor($position);
        $high = (int) ceil($position);

        return $sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($position - $low);
    }
}
