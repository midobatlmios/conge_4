<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A candidate's move between stages (roadmap 10.6), written by Candidate's
 * model events: read by the recruitment funnel.
 *
 * @property string|null $from_stage null: the application, or not recorded
 * @property string $to_stage
 * @property \Illuminate\Support\Carbon $changed_at
 */
class CandidateStageChange extends Model
{
    use BelongsToCompany;

    protected $fillable = ['candidate_id', 'from_stage', 'to_stage', 'changed_at'];

    /** @var array<string, string> */
    protected $casts = ['changed_at' => 'datetime'];

    /** @return BelongsTo<Candidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }
}
