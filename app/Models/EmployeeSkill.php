<?php

namespace App\Models;

use App\Enums\SkillLevel;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee's level in a skill (7.2): set by HR, by their manager, or by the
 * attendance sheet of a training that develops that skill.
 *
 * @property int $user_id
 * @property int $skill_id
 * @property SkillLevel $level
 * @property \Illuminate\Support\Carbon $assessed_on
 */
class EmployeeSkill extends Model
{
    use BelongsToCompany;

    protected $fillable = ['user_id', 'skill_id', 'level', 'assessed_on', 'assessed_by'];

    /** @var array<string, string> */
    protected $casts = ['level' => SkillLevel::class, 'assessed_on' => 'date:Y-m-d'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /** Sets the level reached today, or removes it (null). */
    public static function assess(User $employee, Skill $skill, ?SkillLevel $level, User $by): void
    {
        if ($level === null) {
            static::where('user_id', $employee->id)->where('skill_id', $skill->id)->delete();

            return;
        }

        static::updateOrCreate(
            ['user_id' => $employee->id, 'skill_id' => $skill->id],
            ['level' => $level, 'assessed_on' => today()->toDateString(), 'assessed_by' => $by->id],
        );
    }
}
