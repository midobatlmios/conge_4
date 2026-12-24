<?php

namespace App\Models;

use App\Enums\AccidentKind;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHrFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A workplace or commuting accident (roadmap 7.7) and the dates of each
 * declaration, with the deadlines of config/occupational-health.php.
 *
 * @property int $user_id
 * @property AccidentKind $kind
 * @property Carbon $occurred_at
 * @property string $circumstances
 * @property string|null $injuries
 * @property Carbon $reported_on
 * @property Carbon|null $insurer_declared_on
 * @property Carbon|null $labour_declared_on
 * @property Carbon|null $certificate_received_on
 * @property Carbon|null $certificate_sent_on
 * @property Carbon|null $stop_from
 * @property Carbon|null $stop_to
 * @property Carbon|null $healed_on
 */
class WorkAccident extends Model
{
    use BelongsToCompany, HasHrFiles;

    protected $fillable = [
        'user_id', 'kind', 'occurred_at', 'place', 'circumstances', 'injuries', 'witnesses', 'reported_on',
        'insurer', 'insurer_declared_on', 'claim_number', 'labour_declared_on',
        'certificate_received_on', 'certificate_sent_on', 'stop_from', 'stop_to', 'healed_on', 'created_by',
    ];

    protected $hidden = ['circumstances', 'injuries'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => AccidentKind::class,
        'occurred_at' => 'datetime',
        'circumstances' => 'encrypted',
        'injuries' => 'encrypted',
        'reported_on' => 'date:Y-m-d',
        'insurer_declared_on' => 'date:Y-m-d',
        'labour_declared_on' => 'date:Y-m-d',
        'certificate_received_on' => 'date:Y-m-d',
        'certificate_sent_on' => 'date:Y-m-d',
        'stop_from' => 'date:Y-m-d',
        'stop_to' => 'date:Y-m-d',
        'healed_on' => 'date:Y-m-d',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accessAction(): string
    {
        return 'health';
    }

    public function accessLabel(): string
    {
        return "{$this->kind->label()} du {$this->occurred_at->format('d/m/Y')}";
    }

    /** Told to the employer after the 48 hours the employee has. */
    public function reportedLate(): bool
    {
        return $this->reported_on->gt($this->occurred_at->copy()->addHours(config('occupational-health.accidents.employee_report_hours'))->startOfDay());
    }

    /**
     * What the employer must send, and by when. due_on is null while the step
     * before it is not done.
     *
     * @return list<array{key: string, label: string, due_on: string|null, done_on: string|null, overdue: bool, late: bool}>
     */
    public function steps(): array
    {
        $days = config('occupational-health.accidents');
        $step = function (string $key, string $label, ?Carbon $from, int $delay, ?Carbon $done): array {
            $due = $from?->copy()->addDays($delay);

            return [
                'key' => $key,
                'label' => $label,
                'due_on' => $due?->toDateString(),
                'done_on' => $done?->toDateString(),
                'overdue' => $done === null && $due !== null && $due->lt(today()),
                'late' => $done !== null && $due !== null && $done->gt($due),
            ];
        };

        return [
            $step('insurer', "Déclaration à l'assureur", $this->reported_on, $days['insurer_days'], $this->insurer_declared_on),
            $step('certificate', "Certificat médical transmis à l'assureur", $this->certificate_received_on, $days['certificate_days'], $this->certificate_sent_on),
            $step('labour', "Information de la direction régionale de l'emploi", $this->insurer_declared_on, $days['labour_days'], $this->labour_declared_on),
        ];
    }

    /** @return list<array<string, mixed>> The steps whose deadline runs. */
    public function pendingSteps(): array
    {
        return array_values(array_filter($this->steps(), fn (array $step) => $step['due_on'] !== null && $step['done_on'] === null));
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'occurred_at' => $this->occurred_at->format('Y-m-d\TH:i'),
            'place' => $this->place,
            'circumstances' => $this->circumstances,
            'injuries' => $this->injuries,
            'witnesses' => $this->witnesses,
            'reported_on' => $this->reported_on->toDateString(),
            'reported_late' => $this->reportedLate(),
            'insurer' => $this->insurer,
            'claim_number' => $this->claim_number,
            'insurer_declared_on' => $this->insurer_declared_on?->toDateString(),
            'labour_declared_on' => $this->labour_declared_on?->toDateString(),
            'certificate_received_on' => $this->certificate_received_on?->toDateString(),
            'certificate_sent_on' => $this->certificate_sent_on?->toDateString(),
            'stop_from' => $this->stop_from?->toDateString(),
            'stop_to' => $this->stop_to?->toDateString(),
            'healed_on' => $this->healed_on?->toDateString(),
            'steps' => $this->steps(),
            'files' => $this->files->map->present()->all(),
        ];
    }
}
