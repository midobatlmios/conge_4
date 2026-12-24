<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One expense of a report (7.3), with its receipt on the private disk. The
 * approved amount is the amount up to the category's ceiling, unless HR
 * changes it when approving.
 *
 * @property int $expense_report_id
 * @property string $category
 * @property float|null $ceiling
 * @property \Illuminate\Support\Carbon $spent_on
 * @property float $amount
 * @property float $approved_amount
 */
class ExpenseItem extends Model
{
    use BelongsToCompany;

    public const DISK = 'uploads';

    protected $fillable = [
        'expense_report_id', 'expense_category_id', 'category', 'ceiling', 'spent_on', 'description',
        'amount', 'approved_amount', 'receipt_path', 'receipt_name', 'mime_type', 'size',
    ];

    // The storage path is internal.
    protected $hidden = ['receipt_path'];

    /** @var array<string, string> */
    protected $casts = ['spent_on' => 'date:Y-m-d', 'ceiling' => 'float', 'amount' => 'float', 'approved_amount' => 'float'];

    protected static function booted(): void
    {
        // The receipt goes with its expense.
        static::deleted(fn (ExpenseItem $item) => Storage::disk(self::DISK)->delete($item->receipt_path));
    }

    /** @return BelongsTo<ExpenseReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(ExpenseReport::class, 'expense_report_id');
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'ceiling' => $this->ceiling,
            'spent_on' => $this->spent_on->toDateString(),
            'description' => $this->description,
            'amount' => $this->amount,
            'approved_amount' => $this->approved_amount,
            'receipt_name' => $this->receipt_name,
        ];
    }
}
