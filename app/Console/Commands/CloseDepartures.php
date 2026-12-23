<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Departure;
use App\Models\WorkTeamMember;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;

/**
 * The night after an employee's last day (roadmap 7.1c): deactivates their
 * account (history kept, as with « Désactiver ») and ends their open
 * contract, benefit memberships and team on that day. Scheduled daily in routes/console.php.
 */
class CloseDepartures extends Command
{
    protected $signature = 'departures:close';

    protected $description = 'Deactivate the accounts of employees whose last day has passed';

    public function handle(CurrentCompany $current): int
    {
        foreach (Company::query()->where('status', Company::ACTIVE)->orderBy('id')->get() as $company) {
            $closed = $current->run($company, fn () => $this->closeDue());
            if ($closed) {
                $this->line("{$company->name} : {$closed} compte(s) désactivé(s)");
            }
        }

        return self::SUCCESS;
    }

    /** Departures of the current company whose last day has passed and whose account is still active. */
    public function closeDue(): int
    {
        $closed = 0;
        $due = Departure::with('user.contracts')
            ->whereDate('last_day', '<', today())
            ->whereHas('user', fn ($user) => $user->whereNull('deactivated_at'))
            ->get();

        foreach ($due as $departure) {
            $user = $departure->user;
            if ($user->isLastAdmin()) {
                $this->warn("{$user->name} est le dernier administrateur actif : compte laissé actif.");

                continue;
            }

            $contract = $user->contracts->first(fn ($c) => $c->start_date->lte($departure->last_day));
            if ($contract && ($contract->end_date === null || $contract->end_date->gt($departure->last_day))) {
                $contract->update(['end_date' => $departure->last_day->toDateString()]);
            }
            // Their retirement and health plans stop the same day (7.8).
            $user->benefitMemberships()->whereDate('starts_on', '<=', $departure->last_day)->overlapping($departure->last_day->copy()->addDay()->toDateString(), null)
                ->update(['ends_on' => $departure->last_day->toDateString()]);
            // They leave their team, and nothing is planned for them any more (7.10).
            $after = $departure->last_day->copy()->addDay()->toDateString();
            WorkTeamMember::endFrom($user->id, $after);
            $user->shiftChanges()->whereDate('date', '>=', $after)->get()->each->delete();
            $user->forceFill(['deactivated_at' => $departure->last_day->copy()->endOfDay()])->save();
            $closed++;
        }

        return $closed;
    }
}
