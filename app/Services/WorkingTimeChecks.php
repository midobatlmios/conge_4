<?php

namespace App\Services;

use App\Models\WorkCycle;
use App\Support\ShiftTimes;

/**
 * What the Labour Code (loi 65-99) says about a cycle, for HR to look at
 * (roadmap 7.10). Reminders only: they never block, because the law has
 * exceptions the app cannot judge (intermittent work, guards, art. 190).
 */
class WorkingTimeChecks
{
    /** Normal week and longest day, art. 184; day of successive teams and its break, art. 188; rest between nights, art. 174. */
    private const WEEK = 44 * 60;

    private const DAY = 10 * 60;

    private const RELAY_DAY = 8 * 60;

    private const RELAY_BREAK = 60;

    private const NIGHT_REST = 11 * 60;

    /** Days of work in a row before a weekly rest, art. 205. */
    private const DAYS_IN_A_ROW = 6;

    /** @return list<array{key: string, params: array<string, string|int>}> French sentences, translated by the page */
    public static function of(WorkCycle $cycle): array
    {
        $days = $cycle->shifts();
        $shifts = collect($days)->filter()->unique(fn (ShiftTimes $shift) => $shift->name);
        // One week that never changes is not a rotation, even with a shorter Friday.
        $relay = $shifts->count() > 1 && (! $cycle->weekly || count($days) > 7);
        $notes = [];

        $week = self::weekly($days);
        if ($week > self::WEEK) {
            $notes[] = self::note('En moyenne :hours par semaine : la durée normale est de 44 h, le reste est payé en heures supplémentaires (art. 184 et 196).', ['hours' => self::hours($week)]);
        }

        foreach ($shifts as $shift) {
            if ($shift->length() > self::DAY) {
                $notes[] = self::note('« :shift » dure :hours : la journée normale ne dépasse pas 10 h (art. 184), 12 h pour un travail surtout intermittent (art. 190).', ['shift' => $shift->name, 'hours' => self::hours($shift->length())]);
            } elseif ($relay && $shift->length() > self::RELAY_DAY) {
                $notes[] = self::note('« :shift » dure :hours : en équipes successives, la journée ne dépasse pas 8 h (art. 188).', ['shift' => $shift->name, 'hours' => self::hours($shift->length())]);
            }
            if ($relay && $shift->breakEnd - $shift->breakStart > self::RELAY_BREAK) {
                $notes[] = self::note('La pause de « :shift » dépasse une heure, le maximum en équipes successives (art. 188).', ['shift' => $shift->name]);
            }
        }

        $row = self::longestRow($days);
        if ($row === null) {
            $notes[] = self::note('Aucun jour de repos : un repos de 24 h, de minuit à minuit, est obligatoire chaque semaine (art. 205).');
        } elseif ($row > self::DAYS_IN_A_ROW) {
            $notes[] = self::note('Jusqu\'à :days jours de suite avec du travail : un repos de 24 h, de minuit à minuit, est obligatoire chaque semaine (art. 205). Une nuit qui finit le matin compte pour ce jour-là aussi.', ['days' => $row]);
        }

        [$rest, $before, $after] = self::shortestRest($days);
        if ($rest !== null && $rest < self::NIGHT_REST) {
            $notes[] = self::note('Seulement :hours de repos entre « :before » et « :after » : il en faut 11 h aux femmes et aux mineurs entre deux journées de travail de nuit (art. 174).', ['hours' => self::hours($rest), 'before' => $before, 'after' => $after]);
        }

        return $notes;
    }

    /**
     * Minutes a week, on average.
     *
     * @param  list<ShiftTimes|null>  $days
     */
    public static function weekly(array $days): int
    {
        return (int) round(array_sum(array_map(fn (?ShiftTimes $shift) => $shift?->length() ?? 0, $days)) / count($days) * 7);
    }

    /**
     * Two days that cannot follow each other: the second starts before the
     * first ends. The last day is followed by the first.
     *
     * @param  list<ShiftTimes|null>  $days
     * @return array{0: ShiftTimes, 1: ShiftTimes}|null
     */
    public static function overlap(array $days): ?array
    {
        foreach ($days as $i => $shift) {
            $next = $days[($i + 1) % count($days)];
            if ($shift !== null && $next !== null && $next->start + ShiftTimes::DAY < $shift->end) {
                return [$shift, $next];
            }
        }

        return null;
    }

    /**
     * The most calendar days in a row with some work, the hours after
     * midnight included; null: it never stops.
     *
     * @param  list<ShiftTimes|null>  $days
     */
    private static function longestRow(array $days): ?int
    {
        $count = count($days);
        $longest = $row = 0;
        // Twice round, for a row that goes over the end of the cycle.
        for ($i = 0; $i < 2 * $count; $i++) {
            $busy = $days[$i % $count] !== null || ($days[($i + $count - 1) % $count]?->crossesMidnight() ?? false);
            $row = $busy ? $row + 1 : 0;
            $longest = max($longest, $row);
        }

        return $longest === 2 * $count ? null : $longest;
    }

    /**
     * @param  list<ShiftTimes|null>  $days
     * @return array{0: int|null, 1: string|null, 2: string|null} Minutes, and the shifts before and after
     */
    private static function shortestRest(array $days): array
    {
        $shortest = [null, null, null];
        foreach ($days as $i => $shift) {
            $next = $days[($i + 1) % count($days)];
            if ($shift === null || $next === null) {
                continue;
            }
            $rest = $next->start + ShiftTimes::DAY - $shift->end;
            if ($shortest[0] === null || $rest < $shortest[0]) {
                $shortest = [$rest, $shift->name, $next->name];
            }
        }

        return $shortest;
    }

    private static function hours(int $minutes): string
    {
        return intdiv($minutes, 60).' h'.($minutes % 60 ? sprintf(' %02d', $minutes % 60) : '');
    }

    /**
     * @param  array<string, string|int>  $params
     * @return array{key: string, params: array<string, string|int>}
     */
    private static function note(string $key, array $params = []): array
    {
        return ['key' => $key, 'params' => $params];
    }
}
