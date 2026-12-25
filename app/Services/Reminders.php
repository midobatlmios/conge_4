<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\Demande;
use App\Models\User;
use App\Notifications\BalanceForecastReminder;
use App\Notifications\HrDailySummary;
use App\Notifications\ManagerPendingReminder;
use App\Notifications\PrivacyNoticeReminder;
use App\Services\Analytics\BalanceForecast;
use App\Support\CurrentCompany;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * The morning reminders (config conge.reminders): managers about team requests
 * waiting for them, HR a summary of what to do, employees about the data
 * protection notice. Each person gets each kind at most once a day; repeats
 * are spaced out. Nothing is sent on weekends and public holidays.
 */
class Reminders
{
    public function __construct(
        private readonly HrTodo $todo,
        private readonly LeaveCalculator $calculator,
        private readonly DataRetention $retention,
        private readonly BalanceForecast $forecast,
    ) {}

    /**
     * @param  bool  $send  false: only report what would be sent
     * @return array{managers: int, hr: int, notice: int, forecast: int, skipped: ?string}
     */
    public function run(bool $send = true): array
    {
        $done = ['managers' => 0, 'hr' => 0, 'notice' => 0, 'forecast' => 0, 'skipped' => null];

        if (! $this->calculator->isWorkingDay(today())) {
            return [...$done, 'skipped' => 'Jour non ouvré : aucun rappel.'];
        }

        $config = config('conge.reminders');

        // Managers: requests waiting for them, then again every few working days.
        foreach ($this->todo->waitingForManagers($config['request_waiting_days']) as $requests) {
            $manager = $requests->first()->user->manager;
            $delegate = $manager->currentDelegate();
            // During a delegation the delegate is reminded; their own requests stay with the manager.
            $groups = $delegate
                ? [[$delegate, $requests->reject(fn ($d) => $d->user_id === $delegate->id)], [$manager, $requests->filter(fn ($d) => $d->user_id === $delegate->id)]]
                : [[$manager, $requests]];

            foreach ($groups as [$recipient, $items]) {
                if ($items->isNotEmpty() && $this->due($recipient, 'manager_pending', $config['manager_repeat_days'])) {
                    $done['managers'] += $this->deliver($send, $recipient, 'manager_pending', new ManagerPendingReminder($items->values()));
                }
            }
        }

        // HR: one summary each working day there is something to do.
        $sections = $this->hrSections($config['request_waiting_days']);
        foreach (User::active()->whereIn('role', [Role::Admin, Role::Hr])->get() as $hr) {
            $mine = [...$sections, ...$this->administrationSections($hr), ...($hr->isAdmin() ? $this->adminSections() : [])];
            if ($mine !== [] && $this->due($hr, 'hr_summary', 1)) {
                $done['hr'] += $this->deliver($send, $hr, 'hr_summary', new HrDailySummary($mine));
            }
        }

        // October (10.4): once a year, each manager hears which team members will have days left at year end.
        if (today()->month === 10) {
            $done['forecast'] = $this->balanceForecasts($send);
        }

        // Employees who have not accepted the notice after a few days, once a week.
        $late = User::active()
            ->noticeNotAccepted()
            ->where('created_at', '<=', now()->subDays($config['notice_days']))
            ->get();
        foreach ($late as $employee) {
            if ($this->due($employee, 'privacy_notice', 5)) {
                $done['notice'] += $this->deliver($send, $employee, 'privacy_notice', new PrivacyNoticeReminder);
            }
        }

        return $done;
    }

    /**
     * What HR has to act on, as titled lists of readable lines (empty sections left out).
     *
     * @return list<array{title: string, items: list<string>}>
     */
    public function hrSections(int $waitingDays): array
    {
        $employees = User::active()->with('contracts')->get();
        $date = fn ($value) => Carbon::parse($value)->format('d/m/Y');
        $leave = fn (Demande $d) => "{$d->user?->name} : {$d->type_conge->label()} du {$date($d->date_debut)} au {$date($d->date_fin)}";

        $sections = [
            ['title' => 'Demandes en attente de décision', 'items' => $this->todo->waitingForHr($waitingDays)
                ->map(fn (Demande $d) => $leave($d).' (depuis '.$this->todo->waitingDays($d).' j ouvrés)')->all()],
            ['title' => 'Annulations demandées', 'items' => $this->todo->cancellations()->map($leave)->all()],
            ['title' => 'Attestations demandées', 'items' => $this->todo->attestations()
                ->map(fn ($a) => "{$a->user?->name} : {$a->type->label()} (le {$a->created_at->format('d/m/Y')})")->all()],
            ['title' => 'Dossiers CNSS à déposer', 'items' => array_map(
                fn (array $c) => "{$c['name']} : arrêt du {$date($c['start'])} au {$date($c['end'])}, ".($c['overdue'] ? 'délai dépassé depuis le ' : 'avant le ').$date($c['deadline']),
                $this->todo->cnss($employees),
            )],
            ['title' => 'Contrats à suivre', 'items' => array_map(fn (array $a) => match ($a['kind']) {
                'ended' => "{$a['name']} : {$a['contract']} terminé le {$date($a['date'])}, sans nouveau contrat",
                'contract_end' => "{$a['name']} : {$a['contract']} se termine le {$date($a['date'])}",
                default => "{$a['name']} : fin de période d'essai le {$date($a['date'])}",
            }, $this->todo->contracts($employees))],
            ['title' => 'Documents à renouveler', 'items' => $this->todo->documents($employees)
                ->map(fn ($doc) => "{$doc->user->name} : ".($doc->title ?: $doc->category->label()).($doc->expires_on->isPast() ? ' expiré le ' : ' expire le ').$doc->expires_on->format('d/m/Y'))->all()],
        ];

        return array_values(array_filter($sections, fn (array $section) => $section['items'] !== []));
    }

    /**
     * Accidents, disciplinary steps, medical visits and equipment (7.5 to 7.7),
     * which depend on who reads them.
     *
     * @return list<array{title: string, items: list<string>}>
     */
    private function administrationSections(User $hr): array
    {
        return collect($this->todo->administration($hr))
            ->groupBy('group')
            ->map(fn ($items, string $group) => ['title' => $group, 'items' => $items->map(function (array $item) {
                $text = strtr($item['key'], collect($item['params'])->mapWithKeys(fn ($value, $name) => [":{$name}" => $value])->all());
                $due = $item['due_on'] ? Carbon::parse($item['due_on'])->format('d/m/Y') : null;

                return match (true) {
                    $due === null => $text,
                    $item['overdue'] => "{$text}, délai dépassé depuis le {$due}",
                    default => "{$text}, avant le {$due}",
                };
            })->all()])
            ->values()->all();
    }

    /** @return list<array{title: string, items: list<string>}> Only for the Administrateur. */
    private function adminSections(): array
    {
        $due = $this->retention->due();
        $count = $due['certificates']->count() + $due['documents']->count() + $due['personal']->count() + $due['anonymize']->count() + $due['candidates']->count();

        $keys = $this->endingKeys();

        return [
            ...($count === 0 ? [] : [[
                'title' => 'Données à supprimer (durées de conservation)',
                'items' => ["{$count} élément(s) à traiter dans « Protection des données »"],
            ]]),
            ...($keys === [] ? [] : [['title' => 'Clés à renouveler dans « Connexions API »', 'items' => $keys]]),
        ];
    }

    /**
     * Connected programs (T7) that will soon stop reading, and those that just
     * did although they were in use: a last reading in the month before.
     *
     * @return list<string>
     */
    private function endingKeys(): array
    {
        $days = (int) config('api.expiry_reminder_days');

        return ApiKey::query()
            ->whereNull('revoked_at')
            ->whereDate('expires_on', '>=', today()->subDays(7))
            ->whereDate('expires_on', '<=', today()->addDays($days))
            ->orderBy('expires_on')->orderBy('id')->get()
            ->filter(fn (ApiKey $key) => $key->state() === ApiKey::ACTIVE || $key->last_used_at?->gte($key->expires_on->subDays($days)))
            ->map(fn (ApiKey $key) => $key->state() === ApiKey::ACTIVE
                ? "{$key->name} : expire le {$key->expires_on->format('d/m/Y')}"
                : "{$key->name} : a expiré le {$key->expires_on->format('d/m/Y')}, ce logiciel ne peut plus rien lire")
            ->values()->all();
    }

    /** @return int managers reminded (or who would be) */
    private function balanceForecasts(bool $send): int
    {
        $sent = 0;
        $rows = collect($this->forecast->concerned())->groupBy('manager_id');
        $managers = User::active()->whereKey($rows->keys()->filter()->all())->get();

        foreach ($managers as $manager) {
            $alreadySent = DB::table('reminder_logs')->where('user_id', $manager->id)->where('type', 'balance_forecast')
                ->whereYear('sent_on', today()->year)->exists();
            if (! $alreadySent) {
                $sent += $this->deliver($send, $manager, 'balance_forecast', new BalanceForecastReminder($rows[$manager->id]->values()->all(), today()->year));
            }
        }

        return $sent;
    }

    /** Not sent today, and the last one is at least $everyWorkingDays working days old. */
    private function due(User $user, string $type, int $everyWorkingDays): bool
    {
        // A user belongs to one company: their own log is already that company's.
        $last = DB::table('reminder_logs')->where('user_id', $user->id)->where('type', $type)->max('sent_on');

        if ($last === null) {
            return true;
        }
        if (Carbon::parse($last)->isToday()) {
            return false;
        }

        return $this->calculator->workingDays(Carbon::parse($last)->addDay(), today()) >= $everyWorkingDays;
    }

    /** @return int 1 when sent (or would be, in a dry run) */
    private function deliver(bool $send, User $user, string $type, Notification $notification): int
    {
        if (! $send) {
            return 1;
        }

        try {
            $user->notify($notification);
        } catch (TransportExceptionInterface $e) {
            // The in-app part is saved; a mail outage must not stop the other reminders.
            report($e);
        }

        // Reminders run company by company (SendReminders): the person's company is the current one.
        DB::table('reminder_logs')->insertOrIgnore(['company_id' => app(CurrentCompany::class)->idOrFail(), 'user_id' => $user->id, 'type' => $type, 'sent_on' => today()->toDateString()]);

        return 1;
    }
}
