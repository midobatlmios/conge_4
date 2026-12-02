<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\CompanyScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * The platform's invoice to a company (8.33), made by App\Services\InvoiceGenerator.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property string $kind
 * @property int|null $parent_id
 * @property \Illuminate\Support\Carbon $period_start
 * @property \Illuminate\Support\Carbon $period_end
 * @property int $employees
 * @property int $unit_price
 * @property int $months
 * @property int $amount
 * @property string $company_name
 * @property array<string, string|null>|null $customer
 * @property \Illuminate\Support\Carbon $issued_on
 * @property \Illuminate\Support\Carbon $due_on
 * @property \Illuminate\Support\Carbon|null $paid_on
 * @property string|null $payment_method
 * @property string|null $payment_reference
 * @property string|null $paid_recorded_by
 */
class Invoice extends Model
{
    use BelongsToCompany;

    /** A calendar month of a monthly company, invoiced once it has ended. */
    public const MONTH = 'month';

    /** A yearly company's year, invoiced when it starts. */
    public const YEAR = 'year';

    /** Employees added during a paid year, for the months left in it. */
    public const ADJUSTMENT = 'adjustment';

    public const KINDS = [self::MONTH => 'Mensuelle', self::YEAR => 'Annuelle', self::ADJUSTMENT => 'Complément annuel'];

    /** How a payment arrived (8.35), recorded by a platform admin. */
    public const METHODS = ['virement' => 'Virement', 'cheque' => 'Chèque', 'especes' => 'Espèces', 'carte' => 'Carte bancaire', 'autre' => 'Autre'];

    /** Paid, waiting for payment, or past its due date. */
    public const PAID = 'paid';

    public const DUE = 'due';

    public const LATE = 'late';

    protected $fillable = [
        'company_id', 'kind', 'parent_id', 'period_start', 'period_end', 'employees', 'unit_price', 'months',
        'amount', 'company_name', 'customer', 'issued_on', 'due_on', 'paid_on', 'payment_method', 'payment_reference', 'paid_recorded_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'issued_on' => 'date',
        'due_on' => 'date',
        'paid_on' => 'date',
        'employees' => 'integer',
        'unit_price' => 'integer',
        'months' => 'integer',
        'amount' => 'integer',
        'customer' => 'array',
    ];

    protected static function booted(): void
    {
        // The next number of the year it is issued in, across every company.
        static::creating(function (self $invoice) {
            $invoice->number ??= self::nextNumber((int) $invoice->issued_on->format('Y'));
        });
    }

    public static function nextNumber(int $year): string
    {
        $prefix = "FA-{$year}-";
        $last = DB::table('invoices')->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');

        return $prefix.str_pad((string) ($last === null ? 1 : (int) substr($last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function status(): string
    {
        return match (true) {
            $this->paid_on !== null => self::PAID,
            $this->due_on->isBefore(today()) => self::LATE,
            default => self::DUE,
        };
    }

    /** Paid on $day, recorded by a platform admin (8.35). */
    public function markPaid(string $day, string $method, ?string $reference, string $recordedBy): void
    {
        $this->update(['paid_on' => $day, 'payment_method' => $method, 'payment_reference' => $reference, 'paid_recorded_by' => $recordedBy]);
    }

    /** A payment recorded by mistake. */
    public function markUnpaid(): void
    {
        $this->update(['paid_on' => null, 'payment_method' => null, 'payment_reference' => null, 'paid_recorded_by' => null]);
    }

    /** The invoice as a PDF (8.34), in French like every PDF of the app. */
    public function pdf(): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.invoice', ['invoice' => $this, 'issuer' => config('billing.issuer')])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true);
    }

    public function fileName(): string
    {
        return "facture-{$this->number}.pdf";
    }

    /** @return BelongsTo<Invoice, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScope(CompanyScope::class);
    }
}
