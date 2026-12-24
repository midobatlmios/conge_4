<?php

namespace App\Models;

use App\Enums\HearingOutcome;
use App\Enums\Role;
use App\Enums\Sanction;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHrFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One disciplinary case (roadmap 7.5): the facts, then the legal steps with
 * their dates — convocation, hearing within 8 days (art. 62), written
 * decision, given to the employee within 48 hours (art. 63). The state comes
 * from the dates. Read by Admin and RH only (canBeHandledBy), never by the
 * manager or Paie; the employee gets the papers, not a page.
 *
 * @property int $user_id
 * @property string $number
 * @property Sanction $sanction
 * @property int $reprimand_rank
 * @property Carbon $facts_on
 * @property Carbon $noticed_on
 * @property string $facts
 * @property Carbon|null $convoked_on
 * @property Carbon|null $hearing_at
 * @property HearingOutcome|null $hearing_outcome
 * @property Carbon|null $hearing_held_on
 * @property Carbon|null $inspector_on
 * @property Carbon|null $decided_on
 * @property Carbon|null $suspension_from
 * @property Carbon|null $suspension_to
 * @property Carbon|null $notified_on
 * @property Carbon|null $closed_on
 */
class DisciplinaryCase extends Model
{
    use BelongsToCompany, HasHrFiles {
        HasHrFiles::canBeHandledBy as private isOtherHr;
    }

    protected $fillable = [
        'user_id', 'sanction', 'facts_on', 'noticed_on', 'facts',
        'convoked_on', 'hearing_at', 'hearing_place',
        'hearing_outcome', 'hearing_held_on', 'staff_representative', 'minutes', 'inspector_on',
        'decided_on', 'grounds', 'suspension_from', 'suspension_to',
        'notified_on', 'notified_by', 'notification_reference',
        'closed_on', 'closed_reason', 'created_by',
    ];

    // What is written about the person: only through present().
    protected $hidden = ['facts', 'minutes', 'grounds'];

    /** @var array<string, string> */
    protected $casts = [
        'sanction' => Sanction::class,
        'reprimand_rank' => 'integer',
        'facts_on' => 'date:Y-m-d',
        'noticed_on' => 'date:Y-m-d',
        'facts' => 'encrypted',
        'convoked_on' => 'date:Y-m-d',
        'hearing_at' => 'datetime',
        'hearing_outcome' => HearingOutcome::class,
        'hearing_held_on' => 'date:Y-m-d',
        'minutes' => 'encrypted',
        'inspector_on' => 'date:Y-m-d',
        'decided_on' => 'date:Y-m-d',
        'grounds' => 'encrypted',
        'suspension_from' => 'date:Y-m-d',
        'suspension_to' => 'date:Y-m-d',
        'notified_on' => 'date:Y-m-d',
        'closed_on' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        static::creating(fn (DisciplinaryCase $case) => $case->number ??= self::nextNumber());
    }

    /** DISC-2026-001, per company and year; the number of a deleted case may come back. */
    private static function nextNumber(): string
    {
        $prefix = 'DISC-'.now()->year.'-';
        $last = static::where('number', 'like', $prefix.'%')->max('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 3, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** RH handles plain employees only; a case about RH, Paie or an Admin is for the Administrateur. */
    public function canBeHandledBy(User $viewer): bool
    {
        return $this->isOtherHr($viewer) && $this->user !== null && $viewer->canManageAccount($this->user);
    }

    /** The cases canBeHandledBy() allows, for lists and counts. */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->when(! $viewer->isHr(), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->where('user_id', '!=', $viewer->id)
            ->when(! $viewer->isAdmin(), fn (Builder $q) => $q->whereHas('user', fn (Builder $user) => $user->where('role', Role::User)));
    }

    /** Neither dropped, cancelled nor finished. */
    public function scopeUnderWay(Builder $query): void
    {
        $query->whereNull('closed_on')->whereNull('notified_on');
    }

    public function accessAction(): string
    {
        return 'disciplinary';
    }

    public function accessLabel(): string
    {
        return "Dossier {$this->number}";
    }

    /**
     * Counts the reprimands given in the year before this one (art. 37): the
     * second and third need a hearing.
     */
    public function refreshRank(): void
    {
        $this->reprimand_rank = $this->sanction === Sanction::Reprimand
            ? min(3, 1 + $this->previousSanctions()->where('sanction', Sanction::Reprimand)->count())
            : 1;
    }

    /**
     * Sanctions already given to this employee in the 12 months before this one (art. 38).
     *
     * @return Builder<self>
     */
    public function previousSanctions(): Builder
    {
        $until = $this->decided_on ?? today();

        return self::query()
            ->where('user_id', $this->user_id)
            ->when($this->exists, fn (Builder $q) => $q->whereKeyNot($this->id))
            ->whereNull('closed_on')
            ->whereNotNull('notified_on')
            ->whereDate('notified_on', '<=', $until)
            ->whereDate('notified_on', '>=', $until->copy()->subMonths(config('discipline.history_months')));
    }

    public function needsHearing(): bool
    {
        return $this->sanction->needsHearing($this->reprimand_rank);
    }

    public function sanctionLabel(): string
    {
        return $this->reprimand_rank > 1 ? "{$this->sanction->label()} ({$this->reprimand_rank}e)" : $this->sanction->label();
    }

    /** Last day to hear the employee (art. 62). */
    public function hearingDeadline(): Carbon
    {
        return $this->noticed_on->copy()->addDays(config('discipline.hearing_days'));
    }

    /** Last day to give the decision to the employee (art. 63). */
    public function notificationDeadline(): ?Carbon
    {
        return $this->decided_on?->copy()->addDays(config('discipline.notification_days'));
    }

    public function suspensionDays(): int
    {
        return $this->suspension_from && $this->suspension_to
            ? (int) $this->suspension_from->diffInDays($this->suspension_to) + 1
            : 0;
    }

    /** @return array{0: string, 1: string} The state and its label. */
    public function state(): array
    {
        return match (true) {
            $this->closed_on !== null && $this->notified_on !== null => ['cancelled', 'Sanction annulée'],
            $this->closed_on !== null => ['dropped', 'Classé sans suite'],
            $this->notified_on !== null => ['notified', 'Sanction notifiée'],
            $this->decided_on !== null => ['decided', 'Décision à remettre'],
            $this->hearing_outcome !== null => ['heard', 'Décision à prendre'],
            $this->hearing_at !== null => ['convoked', 'Employé convoqué'],
            default => ['open', 'Ouvert'],
        };
    }

    /**
     * The step with a legal deadline still to do, if any.
     *
     * @return array{label: string, due_on: string, overdue: bool}|null
     */
    public function nextDeadline(): ?array
    {
        [$label, $due] = match (true) {
            $this->closed_on !== null, $this->notified_on !== null => [null, null],
            $this->decided_on !== null => ['Remettre la décision', $this->notificationDeadline()],
            $this->needsHearing() && $this->hearing_outcome === null => ["Entendre l'employé", $this->hearingDeadline()],
            default => [null, null],
        };

        return $due === null ? null : ['label' => $label, 'due_on' => $due->toDateString(), 'overdue' => $due->lt(today())];
    }

    /** @return list<string> What could make the sanction contestable. */
    public function warnings(): array
    {
        $date = fn (Carbon $day) => $day->format('d/m/Y');
        $warnings = [];

        if ($this->hearing_held_on?->gt($this->hearingDeadline())) {
            $warnings[] = __("L'entretien a eu lieu après le :date, dernier jour prévu par l'article 62.", ['date' => $date($this->hearingDeadline())]);
        } elseif (! $this->hearing_outcome && $this->hearing_at?->copy()->startOfDay()->gt($this->hearingDeadline())) {
            $warnings[] = __("L'entretien est prévu après le :date, dernier jour prévu par l'article 62.", ['date' => $date($this->hearingDeadline())]);
        }
        if (in_array($this->hearing_outcome, [HearingOutcome::Absent, HearingOutcome::Refused], true) && $this->needsHearing() && ! $this->inspector_on) {
            $warnings[] = __("La procédure n'a pas pu être menée avec l'employé : l'article 62 prévoit de saisir l'inspecteur du travail.");
        }
        if ($this->notified_on && $this->notified_on->gt($this->notificationDeadline())) {
            $warnings[] = __('La décision a été remise après le :date, soit plus de 48 heures après avoir été prise (article 63).', ['date' => $date($this->notificationDeadline())]);
        }

        return $warnings;
    }

    /**
     * Days an employee is suspended without pay between two dates (decided, not
     * cancelled): what payroll takes off. No reason goes with them.
     *
     * @return list<string>
     */
    public static function suspendedDates(User $user, Carbon $from, Carbon $to): array
    {
        return static::query()
            ->where('user_id', $user->id)
            ->where('sanction', Sanction::Suspension)
            ->whereNotNull('decided_on')
            ->whereNull('closed_on')
            ->whereDate('suspension_from', '<=', $to)
            ->whereDate('suspension_to', '>=', $from)
            ->get()
            ->flatMap(fn (DisciplinaryCase $case) => collect($case->suspension_from->max($from)->toPeriod($case->suspension_to->min($to)))
                ->map(fn ($day) => $day->toDateString()))
            ->unique()->values()->all();
    }

    /** @return array<string, mixed> For lists: no facts. */
    public function summary(): array
    {
        [$state, $label] = $this->state();

        return [
            'id' => $this->id,
            'number' => $this->number,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'sanction' => $this->sanction->value,
            'sanction_label' => $this->sanctionLabel(),
            'state' => $state,
            'state_label' => $label,
            'facts_on' => $this->facts_on->toDateString(),
            'notified_on' => $this->notified_on?->toDateString(),
            'next' => $this->nextDeadline(),
        ];
    }

    /** @return array<string, mixed> The whole case, for its page. */
    public function present(): array
    {
        return $this->summary() + [
            'job_title' => $this->user?->job_title,
            'needs_hearing' => $this->needsHearing(),
            'noticed_on' => $this->noticed_on->toDateString(),
            'facts' => $this->facts,
            'hearing_deadline' => $this->hearingDeadline()->toDateString(),
            'convoked_on' => $this->convoked_on?->toDateString(),
            'hearing_at' => $this->hearing_at?->format('Y-m-d\TH:i'),
            'hearing_place' => $this->hearing_place,
            'hearing_outcome' => $this->hearing_outcome?->value,
            'hearing_outcome_label' => $this->hearing_outcome?->label(),
            'hearing_held_on' => $this->hearing_held_on?->toDateString(),
            'staff_representative' => $this->staff_representative,
            'minutes' => $this->minutes,
            'inspector_on' => $this->inspector_on?->toDateString(),
            'decided_on' => $this->decided_on?->toDateString(),
            'grounds' => $this->grounds,
            'suspension_from' => $this->suspension_from?->toDateString(),
            'suspension_to' => $this->suspension_to?->toDateString(),
            'suspension_days' => $this->suspensionDays(),
            'notification_deadline' => $this->notificationDeadline()?->toDateString(),
            'notified_by' => $this->notified_by,
            'notification_reference' => $this->notification_reference,
            'closed_on' => $this->closed_on?->toDateString(),
            'closed_reason' => $this->closed_reason,
            'warnings' => $this->warnings(),
            'files' => $this->files->map->present()->all(),
        ];
    }
}
