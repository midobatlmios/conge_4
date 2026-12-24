<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * An application to a job offer, from the careers page or added by HR.
 * Moves through the stages; on hiring it is linked to the employee account.
 * The CV is on the private disk; only HR and the offer's hiring manager open it.
 *
 * @property int $job_offer_id
 * @property string $name
 * @property string $email
 * @property string $stage
 * @property string|null $cv_path
 */
class Candidate extends Model
{
    use BelongsToCompany;

    public const DISK = 'uploads';

    public const STAGES = [
        'new' => 'Nouvelle',
        'screening' => 'Présélection',
        'interview' => 'Entretien',
        'offer' => 'Offre',
        'hired' => 'Embauché',
        'rejected' => 'Refusé',
    ];

    protected $fillable = ['job_offer_id', 'name', 'email', 'phone', 'message', 'cv_path', 'cv_original_name', 'cv_mime_type', 'source', 'stage', 'stage_changed_at', 'rejection_reason', 'hired_user_id', 'hired_at', 'consent_at', 'created_by'];

    /** @var array<string, string> */
    protected $casts = ['stage_changed_at' => 'datetime', 'hired_at' => 'datetime', 'consent_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (Candidate $candidate) => $candidate->cv_path && Storage::disk(self::DISK)->delete($candidate->cv_path));

        // Every stage reached, for the recruitment funnel (10.6), wherever it is changed.
        static::created(fn (Candidate $candidate) => $candidate->stageChanges()->create([
            'from_stage' => null, 'to_stage' => $candidate->stage ?? 'new', 'changed_at' => $candidate->stage_changed_at ?? $candidate->created_at ?? now(),
        ]));
        static::updated(function (Candidate $candidate) {
            if ($candidate->wasChanged('stage')) {
                $candidate->stageChanges()->create([
                    'from_stage' => $candidate->getOriginal('stage'), 'to_stage' => $candidate->stage, 'changed_at' => $candidate->stage_changed_at ?? now(),
                ]);
            }
        });
    }

    /** @return HasMany<CandidateStageChange, $this> */
    public function stageChanges(): HasMany
    {
        return $this->hasMany(CandidateStageChange::class)->orderBy('changed_at')->orderBy('id');
    }

    /** @return BelongsTo<JobOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id');
    }

    /** @return HasMany<CandidateInterview, $this> */
    public function interviews(): HasMany
    {
        return $this->hasMany(CandidateInterview::class)->orderBy('scheduled_at');
    }

    /** @return BelongsTo<User, $this> */
    public function hiredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hired_user_id');
    }

    /** Still in the running (not hired, not rejected). */
    public function isActive(): bool
    {
        return ! in_array($this->stage, ['hired', 'rejected'], true);
    }
}
