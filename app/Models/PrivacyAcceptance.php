<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who accepted which version of the notice, and when. Written by User::booted().
 *
 * @property int $user_id
 * @property int $notice_number
 * @property \Illuminate\Support\Carbon $accepted_at
 */
class PrivacyAcceptance extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['user_id', 'notice_number', 'accepted_at'];

    /** @var array<string, string> */
    protected $casts = ['notice_number' => 'integer', 'accepted_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
