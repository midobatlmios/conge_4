<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An employee's expense report (7.3). Steps ('status'):
 *  draft             the employee adds expenses and receipts
 *  submitted         their manager (or today's delegate) decides
 *  manager_approved  HR decides (straight here without an active manager)
 *  approved          paid back on the next payslip, or outside payroll
 *  refused           the employee may correct it and send it again
 *
 * @property int $user_id
 * @property string $title
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property int|null $payslip_id
 * @property \Illuminate\Support\Carbon|null $paid_outside_on
 */
class ExpenseReport extends Model
{
    use BelongsToCompany;

    public const STATUS_LABELS = [
        'draft' => 'Brouillon',
        'submitted' => 'Chez le responsable',
        'manager_approved' => 'Chez RH',
        'approved' => 'Acceptée',
        'refused' => 'Refusée',
    ];

    protected $fillable = [
        'user_id', 'title', 'status', 'submitted_at', 'manager_decided_by', 'manager_decided_at',
        'decided_by', 'decided_at', 'refusal_reason', 'payslip_id', 'paid_outside_on',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'submitted_at' => 'datetime',
        'manager_decided_at' => 'datetime',
        'decided_at' => 'datetime',
        'paid_outside_on' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        // One by one, so each receipt is deleted with its expense.
        static::deleting(fn (ExpenseReport $report) => $report->items()->get()->each->delete());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ExpenseItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class)->orderBy('spent_on')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function managerDecider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_decided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<Payslip, $this> */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    /** Approved and not paid back yet by any means: goes on the next payslip prepared. */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->where('status', 'approved')->whereNull('payslip_id')->whereNull('paid_outside_on');
    }

    /** The employee may still change it. */
    public function canBeEditedBy(User $user): bool
    {
        return $this->user_id === $user->id && in_array($this->status, ['draft', 'refused'], true);
    }

    /** A draft is the employee's own; once sent, HR, Paie and the manager's side read it. */
    public function canBeViewedBy(User $user): bool
    {
        return $this->user_id === $user->id
            || ($this->submitted_at !== null && ($user->canViewHr() || $this->isManagerSide($user)));
    }

    /** Whose turn it is; never the employee's own report. */
    public function canBeDecidedBy(User $user): bool
    {
        if ($this->user_id === $user->id) {
            return false;
        }

        return match ($this->status) {
            // The manager left since: HR takes over.
            'submitted' => $this->isManagerSide($user) || ($user->isHr() && ! $this->user?->approvingManager()),
            'manager_approved' => $user->isHr(),
            default => false,
        };
    }

    /** HR may go back on an approval as long as nothing was paid. */
    public function canBeRefusedBy(User $user): bool
    {
        return $this->canBeDecidedBy($user)
            || ($this->user_id !== $user->id && $user->isHr() && $this->status === 'approved' && $this->payslip_id === null && $this->paid_outside_on === null);
    }

    public function isPaid(): bool
    {
        return $this->paid_outside_on !== null || (bool) $this->payslip?->run?->isLocked();
    }

    public function claimed(): float
    {
        return round((float) $this->items->sum('amount'), 2);
    }

    public function approvedTotal(): float
    {
        return round((float) $this->items->sum('approved_amount'), 2);
    }

    /** @return array<string, mixed> For lists. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'title' => $this->title,
            'status' => $this->status,
            'status_label' => $this->isPaid() ? 'Remboursée' : self::STATUS_LABELS[$this->status],
            'submitted_on' => $this->submitted_at?->toDateString(),
            'claimed' => $this->claimed(),
            'approved' => $this->approvedTotal(),
            'paid' => $this->isPaid(),
            'paid_outside_on' => $this->paid_outside_on?->toDateString(),
            'payslip_month' => $this->payslip?->run?->month->format('Y-m'),
        ];
    }

    private function isManagerSide(User $user): bool
    {
        $managerId = $this->user?->manager_id;

        return $this->user_id !== $user->id && $managerId !== null
            && ($managerId === $user->id || in_array($managerId, $user->delegatingManagerIds(), true));
    }
}
