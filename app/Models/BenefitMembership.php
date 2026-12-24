<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An employee's membership of a benefit plan (roadmap 7.8). Contributions are
 * monthly: due for every month it covers, even for one day.
 *
 * @property int $benefit_plan_id
 * @property int $user_id
 * @property string|null $member_number
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 */
class BenefitMembership extends Model
{
    use BelongsToCompany;

    protected $fillable = ['benefit_plan_id', 'user_id', 'member_number', 'starts_on', 'ends_on'];

    /** @var array<string, string> */
    protected $casts = ['member_number' => 'encrypted', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];

    /** @return BelongsTo<BenefitPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(BenefitPlan::class, 'benefit_plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Whether it covers at least a day between two dates. */
    public function covers(Carbon $from, Carbon $to): bool
    {
        return $this->starts_on->lte($to) && ($this->ends_on === null || $this->ends_on->gte($from));
    }

    /** Memberships sharing at least a day with a period (no end: from a day on). */
    public function scopeOverlapping(Builder $query, string $from, ?string $to): void
    {
        $query->when($to, fn (Builder $q) => $q->whereDate('starts_on', '<=', $to))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from));
    }

    /** Not over yet. */
    public function scopeOpen(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
    }

    /** @return array<string, mixed> For the employee file and the employee's own page, with its plan loaded. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'plan' => $this->plan->name,
            'kind_label' => $this->plan->kind->label(),
            'base' => $this->plan->base->value,
            'base_label' => $this->plan->base->label(),
            'employee_share' => $this->plan->employee_share,
            'employer_share' => $this->plan->employer_share,
            'member_number' => $this->member_number,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
