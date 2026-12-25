<?php

namespace App\Models;

use App\Enums\DepartureReason;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee's departure (roadmap 7.1b): reason, notice, last day and the
 * final settlement (App\Services\FinalSettlement), adjustable by HR until
 * locked. The night after the last day, `departures:close` deactivates the
 * account (7.1c).
 *
 * @property int $user_id
 * @property DepartureReason $reason
 * @property \Illuminate\Support\Carbon $notified_on
 * @property int $notice_days
 * @property bool $notice_worked
 * @property \Illuminate\Support\Carbon $last_day
 * @property array{lines: list<array{key: string, label: string, basis: string, computed: float, amount: float}>, warnings: list<string>, computed_on: string}|null $settlement
 * @property \Illuminate\Support\Carbon|null $settlement_locked_at
 */
class Departure extends Model
{
    use BelongsToCompany;

    protected $fillable = ['user_id', 'reason', 'notified_on', 'notice_days', 'notice_worked', 'last_day', 'notes', 'created_by'];

    // Salary figures: only the employee file (HR, Paie) and the receipt read them.
    protected $hidden = ['settlement'];

    /**
     * The last day is part of the employee's record: connected programs (T7) that ask what changed must hear of a
     * departure, and of one that is cancelled.
     *
     * @var list<string>
     */
    protected $touches = ['user'];

    /** @var array<string, string> */
    protected $casts = [
        'reason' => DepartureReason::class,
        'notified_on' => 'date:Y-m-d',
        'last_day' => 'date:Y-m-d',
        'notice_days' => 'integer',
        'notice_worked' => 'boolean',
        'settlement' => 'encrypted:array',
        'settlement_locked_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settlement_locked_by');
    }

    public function isLocked(): bool
    {
        return $this->settlement_locked_at !== null;
    }

    public function total(): float
    {
        return round(array_sum(array_column($this->settlement['lines'] ?? [], 'amount')), 2);
    }

    /**
     * For lists (« Arrivées et départs »): no amounts.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'job_title' => $this->user?->job_title,
            'reason_label' => $this->reason->label(),
            'last_day' => $this->last_day->toDateString(),
            'locked' => $this->isLocked(),
            'left' => $this->last_day->lt(today()),
        ];
    }

    /**
     * For the employee file (HR, Paie), settlement included.
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return $this->summary() + [
            'reason' => $this->reason->value,
            'notified_on' => $this->notified_on->toDateString(),
            'notice_days' => $this->notice_days,
            'notice_worked' => $this->notice_worked,
            'notes' => $this->notes,
            'settlement' => $this->settlement,
            'total' => $this->total(),
            // Loans and advances not paid back (7.9): HR settles them apart, the settlement does not deduct them.
            'owed' => Loan::outstanding($this->user),
            'locked_at' => $this->settlement_locked_at?->toDateString(),
            'locked_by' => $this->locker?->name,
        ];
    }
}
