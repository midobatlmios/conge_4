<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's payslip for a month. 'inputs' holds what Paie may adjust
 * (overtime hours) and what the figures come from; 'figures' every computed
 * line (PayslipCalculator) plus the employee details printed on it.
 *
 * @property int $payroll_run_id
 * @property int $user_id
 * @property array<string, mixed> $inputs
 * @property array<string, mixed> $figures
 */
class Payslip extends Model
{
    use BelongsToCompany;

    protected $fillable = ['payroll_run_id', 'user_id', 'inputs', 'figures'];

    /** @var array<string, string> */
    protected $casts = ['inputs' => 'encrypted:array', 'figures' => 'encrypted:array'];

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fileName(): string
    {
        return 'bulletin-'.$this->run->month->format('Y-m').'-'.str($this->figures['employee']['name'] ?? 'employe')->slug().'.pdf';
    }
}
