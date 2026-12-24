<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One dated session of a training (7.2): participants, attendance, real cost
 * and the OFPPT / CSF refund.
 *
 * @property int $training_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property float $hours
 * @property float $cost
 * @property string $status 'planned', 'done' or 'cancelled'
 * @property string $refund_status 'none', 'to_file', 'filed', 'refunded' or 'rejected'
 * @property float|null $refund_expected
 * @property float|null $refund_received
 */
class TrainingSession extends Model
{
    use BelongsToCompany;

    public const STATUS_LABELS = ['planned' => 'Prévue', 'done' => 'Réalisée', 'cancelled' => 'Annulée'];

    public const REFUND_LABELS = [
        'none' => 'Pas de remboursement',
        'to_file' => 'À déposer',
        'filed' => 'Dossier déposé',
        'refunded' => 'Remboursé',
        'rejected' => 'Refusé',
    ];

    protected $fillable = [
        'training_id', 'starts_on', 'ends_on', 'hours', 'location', 'trainer', 'cost', 'status',
        'refund_status', 'refund_reference', 'refund_expected', 'refund_filed_on', 'refund_received', 'refund_received_on',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'hours' => 'float',
        'cost' => 'float',
        'refund_expected' => 'float',
        'refund_received' => 'float',
        'refund_filed_on' => 'date:Y-m-d',
        'refund_received_on' => 'date:Y-m-d',
    ];

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    /** @return HasMany<TrainingParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class);
    }

    /** Last day to file the refund request (config/training.php), the year after the session. */
    public function refundDeadline(): Carbon
    {
        return Carbon::parse(($this->ends_on->year + 1).'-'.config('training.refund_deadline'));
    }

    /** @return array<string, mixed> For the plan. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'hours' => $this->hours,
            'location' => $this->location,
            'trainer' => $this->trainer,
            'cost' => $this->cost,
            'status' => $this->status,
            'status_label' => self::STATUS_LABELS[$this->status],
            'participants_count' => $this->participants->count(),
            'present_count' => $this->participants->where('status', 'present')->count(),
            'refund_status' => $this->refund_status,
            'refund_label' => self::REFUND_LABELS[$this->refund_status],
            'refund_reference' => $this->refund_reference,
            'refund_expected' => $this->refund_expected,
            'refund_filed_on' => $this->refund_filed_on?->toDateString(),
            'refund_received' => $this->refund_received,
            'refund_received_on' => $this->refund_received_on?->toDateString(),
            'refund_deadline' => $this->refundDeadline()->toDateString(),
            'refund_late' => $this->refund_status === 'to_file' && $this->refundDeadline()->lt(today()),
        ];
    }
}
