<?php

namespace App\Models;

use App\Enums\BenefitBase;
use App\Enums\BenefitKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A retirement or health insurance plan of the company (roadmap 7.8). Its
 * shares are percentages of the base, or DH a month when the base is fixed.
 * A change applies to payslips calculated afterwards: each payslip keeps the
 * shares it was calculated with (line()).
 *
 * @property BenefitKind $kind
 * @property string $name
 * @property string|null $contract_number
 * @property BenefitBase $base
 * @property float $employee_share
 * @property float $employer_share
 * @property bool $deductible
 * @property \Illuminate\Support\Carbon|null $ended_on
 */
class BenefitPlan extends Model
{
    use BelongsToCompany;

    protected $fillable = ['kind', 'name', 'contract_number', 'base', 'employee_share', 'employer_share', 'deductible', 'ended_on'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => BenefitKind::class,
        'base' => BenefitBase::class,
        'employee_share' => 'float',
        'employer_share' => 'float',
        'deductible' => 'boolean',
        'ended_on' => 'date:Y-m-d',
    ];

    /** @return HasMany<BenefitMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(BenefitMembership::class);
    }

    /**
     * What a payslip is calculated from (PayslipCalculator).
     *
     * @return array<string, mixed>
     */
    public function line(?string $memberNumber): array
    {
        return [
            'plan_id' => $this->id,
            'kind' => $this->kind->value,
            'label' => $this->name,
            'number' => $memberNumber,
            'base' => $this->base->value,
            'employee_share' => $this->employee_share,
            'employer_share' => $this->employer_share,
            'deductible' => $this->deductible,
        ];
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'name' => $this->name,
            'contract_number' => $this->contract_number,
            'base' => $this->base->value,
            'base_label' => $this->base->label(),
            'employee_share' => $this->employee_share,
            'employer_share' => $this->employer_share,
            'deductible' => $this->deductible,
            'ended_on' => $this->ended_on?->toDateString(),
        ];
    }
}
