<?php

namespace App\Models;

use App\Enums\SkillLevel;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee registered on a training session (7.2), then marked present
 * (with the hours attended and the skill level reached) or absent.
 *
 * @property int $training_session_id
 * @property int $user_id
 * @property string $status 'registered', 'present' or 'absent'
 * @property float|null $hours
 * @property SkillLevel|null $level_after
 */
class TrainingParticipant extends Model
{
    use BelongsToCompany;

    public const STATUS_LABELS = ['registered' => 'Inscrit', 'present' => 'Présent', 'absent' => 'Absent'];

    protected $fillable = ['training_session_id', 'user_id', 'status', 'hours', 'level_after'];

    /** @var array<string, string> */
    protected $casts = ['hours' => 'float', 'level_after' => SkillLevel::class];

    /** @return BelongsTo<TrainingSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
