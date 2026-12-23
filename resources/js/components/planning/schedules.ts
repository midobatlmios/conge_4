import { ShiftInfo, WorkShift } from './planning';

/** As WorkScheduleController::index() sends them. */
export type Shift = WorkShift & {
    /** Names of the cycles that use it. */
    cycles: string[];
    /** Someone's days depend on it: a change needs a date. */
    dated: boolean;
};

export type Cycle = {
    id: number;
    name: string;
    weekly: boolean;
    /** A shift id or null (day off), per day. */
    days: (number | null)[];
    works_holidays: boolean;
    /** Average minutes a week. */
    week_minutes: number;
    /** Reminders of the Labour Code: French sentences to translate. */
    notes: { key: string; params: Record<string, string | number> }[];
    followed: boolean;
};

/** What a team follows, stretch by stretch, from today. */
export type Stretch = { period: number; cycle: string; from: string; to: string | null };

export type Member = { id: number; user_id: number; name: string; job_title: string | null; starts_on: string; ends_on: string | null };

export type Team = { id: number; name: string; members: Member[]; timeline: Stretch[] };

export type Person = { id: number; name: string; job_title: string | null; team_id: number | null };

export type Usual = ShiftInfo & {
    /** ISO weekdays, 1 = Monday. */
    days: number[];
};

/** The names of the shifts of a part of a cycle, in order: "Matin, Nuit". */
export function shiftNames(days: (number | null)[], shifts: Shift[]): string {
    const names = days.map((id) => shifts.find((shift) => shift.id === id)?.name).filter((name): name is string => !!name);
    return [...new Set(names)].join(', ');
}

/** A cycle cut in rows of seven days. */
export function rowsOf<T>(days: T[]): T[][] {
    return Array.from({ length: Math.ceil(days.length / 7) }, (_, i) => days.slice(i * 7, i * 7 + 7));
}
