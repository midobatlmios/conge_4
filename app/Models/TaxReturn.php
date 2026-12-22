<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * What HR enters for a year's return of salaries (7.4): the tax office's codes,
 * the monthly IR payments and the filing. The figures: AnnualTaxReturn.
 *
 * @property int $year
 * @property string|null $commune_code
 * @property string|null $business_tax_id
 * @property array<string, string>|null $rate_codes
 * @property string $payment_method
 * @property array<string, array{paid_on: ?string, reference: ?string, receipt: ?string}>|null $payments
 * @property \Illuminate\Support\Carbon|null $filed_on
 * @property string|null $filed_reference
 */
class TaxReturn extends Model
{
    use BelongsToCompany;

    /** Codes of the payment methods in the file. */
    public const METHODS = ['SIR' => 'Simpl (télépaiement)', 'CH' => 'Chèque', 'ES' => 'Espèces'];

    protected $fillable = ['year', 'commune_code', 'business_tax_id', 'rate_codes', 'payment_method', 'payments', 'filed_on', 'filed_reference'];

    /** @var array<string, mixed> */
    protected $attributes = ['payment_method' => 'SIR'];

    /** @var array<string, string> */
    protected $casts = ['year' => 'integer', 'rate_codes' => 'array', 'payments' => 'array', 'filed_on' => 'date:Y-m-d'];

    /** The year's row; a new one starts with last year's codes. */
    public static function forYear(int $year): self
    {
        $previous = static::where('year', '<', $year)->latest('year')->first();

        return static::firstWhere('year', $year)
            ?? new static(['year' => $year, ...($previous?->only(['commune_code', 'business_tax_id', 'rate_codes', 'payment_method']) ?? [])]);
    }
}
