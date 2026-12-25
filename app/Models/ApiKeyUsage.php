<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * How often a key read one kind of data on one day (T7). Written by
 * App\Services\ApiUsage only.
 *
 * @property int $api_key_id
 * @property \Illuminate\Support\Carbon $day
 * @property string $resource
 * @property int $calls
 * @property int $failed among them, those answered with an error
 */
class ApiKeyUsage extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['day' => 'date:Y-m-d', 'calls' => 'integer', 'failed' => 'integer', 'logged' => 'boolean'];
}
