<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A line of the yearly training plan (7.2): what is taught, by whom, with what
 * budget. It is given in one or more sessions, may develop a skill, and may
 * answer training needs written in annual reviews.
 *
 * @property int $year
 * @property string $title
 * @property string|null $objective
 * @property string|null $provider
 * @property int|null $skill_id
 * @property float $budget
 */
class Training extends Model
{
    use BelongsToCompany;

    protected $fillable = ['year', 'title', 'objective', 'provider', 'skill_id', 'budget', 'created_by'];

    /** @var array<string, string> */
    protected $casts = ['year' => 'integer', 'budget' => 'float'];

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /** @return HasMany<TrainingSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class)->orderBy('starts_on');
    }

    /**
     * Reviews whose training needs this training answers.
     *
     * @return HasMany<Review, $this>
     */
    public function needs(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'year' => $this->year,
            'title' => $this->title,
            'objective' => $this->objective,
            'provider' => $this->provider,
            'skill_id' => $this->skill_id,
            'skill' => $this->skill?->name,
            'budget' => $this->budget,
            'sessions' => $this->sessions->map->summary()->all(),
            'needs' => $this->needs->map(fn (Review $review) => $review->user?->name)->filter()->values()->all(),
        ];
    }
}
