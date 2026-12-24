<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A repayment of a loan or advance (roadmap 7.9): deducted from a payslip when
 * its month is validated (final), or paid back directly (payslip_id null).
 *
 * @property int $loan_id
 * @property int|null $payslip_id
 * @property string $amount
 * @property \Illuminate\Support\Carbon $paid_on
 * @property string|null $note
 */
class LoanPayment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['loan_id', 'payslip_id', 'amount', 'paid_on', 'note', 'recorded_by'];

    /** @var array<string, string> */
    protected $casts = ['amount' => 'encrypted', 'paid_on' => 'date:Y-m-d'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<Payslip, $this> */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
