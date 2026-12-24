<?php

namespace App\Models;

use App\Enums\LoanKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A loan or a salary advance (roadmap 7.9), deducted from the payslips from
 * its first month until paid off (App\Services\LoanSchedule). Without interest.
 * What is left to pay is always worked out from the repayments, never stored.
 *
 * @property int $user_id
 * @property LoanKind $kind
 * @property string|null $reason
 * @property string $amount
 * @property string $instalment
 * @property \Illuminate\Support\Carbon $granted_on
 * @property \Illuminate\Support\Carbon $first_month
 */
class Loan extends Model
{
    use BelongsToCompany;

    /** All the deductions for loans of a month: a tenth of the salary at most (Code du travail, art. 386). */
    public const MAX_SHARE = 0.10;

    protected $fillable = ['user_id', 'kind', 'reason', 'amount', 'instalment', 'granted_on', 'first_month', 'created_by'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => LoanKind::class,
        'reason' => 'encrypted',
        'amount' => 'encrypted',
        'instalment' => 'encrypted',
        'granted_on' => 'date:Y-m-d',
        'first_month' => 'date:Y-m-d',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LoanPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** Left to pay: only validated payslips and direct repayments count. */
    public function balance(): float
    {
        return round((float) $this->amount - $this->payments->sum(fn (LoanPayment $payment) => (float) $payment->amount), 2);
    }

    /** What the employee still owes on all their loans and advances. */
    public static function outstanding(User $user): float
    {
        return round($user->loans()->with('payments')->get()->sum(fn (self $loan) => $loan->balance()), 2);
    }

    /** « Prêt : scolarité », on the payslip and in lists. */
    public function label(): string
    {
        return $this->kind->label().($this->reason ? " : {$this->reason}" : '');
    }

    /** @return array<string, mixed> With its payments (and their payslip's run) loaded. */
    public function present(): array
    {
        $balance = $this->balance();

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'reason' => $this->reason,
            'amount' => (float) $this->amount,
            'instalment' => (float) $this->instalment,
            'granted_on' => $this->granted_on->toDateString(),
            'first_month' => $this->first_month->format('Y-m'),
            'balance' => $balance,
            // Months left at the usual pace.
            'months_left' => (int) ceil(round($balance / max(0.01, (float) $this->instalment), 4)),
            'payments' => $this->payments->map(fn (LoanPayment $payment) => [
                'id' => $payment->id,
                'amount' => (float) $payment->amount,
                'paid_on' => $payment->paid_on->toDateString(),
                // Null: paid back directly.
                'payroll_month' => $payment->payslip?->run->month->format('Y-m'),
                'note' => $payment->note,
            ])->values()->all(),
        ];
    }
}
