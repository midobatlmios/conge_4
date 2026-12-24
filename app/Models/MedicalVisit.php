<?php

namespace App\Models;

use App\Enums\FitnessResult;
use App\Enums\VisitKind;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHrFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An occupational health visit (roadmap 7.7): an appointment, then its
 * result. HR keeps the fitness form's conclusion, never a diagnosis.
 *
 * @property int $user_id
 * @property VisitKind $kind
 * @property \Illuminate\Support\Carbon|null $planned_on
 * @property \Illuminate\Support\Carbon|null $done_on
 * @property FitnessResult|null $result
 * @property string|null $restrictions
 * @property \Illuminate\Support\Carbon|null $next_due_on
 */
class MedicalVisit extends Model
{
    use BelongsToCompany, HasHrFiles;

    protected $fillable = ['user_id', 'kind', 'planned_on', 'done_on', 'doctor', 'result', 'restrictions', 'next_due_on', 'created_by'];

    protected $hidden = ['restrictions'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => VisitKind::class,
        'planned_on' => 'date:Y-m-d',
        'done_on' => 'date:Y-m-d',
        'result' => FitnessResult::class,
        'restrictions' => 'encrypted',
        'next_due_on' => 'date:Y-m-d',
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
        return $this->kind->label();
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
            'planned_on' => $this->planned_on?->toDateString(),
            'done_on' => $this->done_on?->toDateString(),
            'doctor' => $this->doctor,
            'result' => $this->result?->value,
            'result_label' => $this->result?->label(),
            'restrictions' => $this->restrictions,
            'next_due_on' => $this->next_due_on?->toDateString(),
            'files' => $this->files->map->present()->all(),
        ];
    }
}
