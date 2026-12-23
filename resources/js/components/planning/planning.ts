import { intlLocale, t, translated } from '@/lib/i18n';

/** Mirrors App\Models\WorkShift::COLORS. */
export type ShiftColor = 'amber' | 'sky' | 'indigo' | 'emerald' | 'rose' | 'violet' | 'orange' | 'slate';

/** Hours of a day, as App\Support\ShiftTimes::present() sends them. */
export type ShiftInfo = { name: string; color: ShiftColor | null; hours: string; minutes: number };

/** A shift of the company, as App\Models\WorkShift::present() sends it. */
export type WorkShift = ShiftInfo & {
    id: number;
    color: ShiftColor;
    starts_at: string;
    ends_at: string;
    break_start: string | null;
    break_end: string | null;
};

/** One person's day, as App\Services\PlanningBoard::cell() sends it. */
export type PlanningCell = {
    date: string;
    /** Before their first day or after their last. */
    employed: boolean;
    shift: ShiftInfo | null;
    /** The company's usual hours: no team, no change. */
    usual: boolean;
    holiday: boolean;
    /** On top of their week: paid as overtime. */
    extra: boolean;
    away: 'full' | 'morning_off' | 'afternoon_off' | null;
    minutes: number;
    /** Changed for that person; the reason only for them and those in charge. */
    change: { id: number; reason: string | null; instead_of: ShiftInfo | null } | null;
};

export const SHIFT_CLASSES: Record<ShiftColor, string> = {
    amber: 'bg-amber-100 text-amber-950 dark:bg-amber-900/60 dark:text-amber-50',
    sky: 'bg-sky-100 text-sky-950 dark:bg-sky-900/60 dark:text-sky-50',
    indigo: 'bg-indigo-100 text-indigo-950 dark:bg-indigo-900/70 dark:text-indigo-50',
    emerald: 'bg-emerald-100 text-emerald-950 dark:bg-emerald-900/60 dark:text-emerald-50',
    rose: 'bg-rose-100 text-rose-950 dark:bg-rose-900/60 dark:text-rose-50',
    violet: 'bg-violet-100 text-violet-950 dark:bg-violet-900/60 dark:text-violet-50',
    orange: 'bg-orange-100 text-orange-950 dark:bg-orange-900/60 dark:text-orange-50',
    slate: 'bg-slate-200 text-slate-950 dark:bg-slate-700 dark:text-slate-50',
};

export const COLOR_LABELS: Record<ShiftColor, string> = translated({
    amber: 'Jaune',
    sky: 'Bleu ciel',
    indigo: 'Indigo',
    emerald: 'Vert',
    rose: 'Rose',
    violet: 'Violet',
    orange: 'Orange',
    slate: 'Gris',
});

/** Only the company's usual hours have no color: they are not a shift anyone named. */
export const shiftName = (shift: ShiftInfo) => (shift.color ? shift.name : t('Horaire de l’entreprise'));

export const shiftClass = (color: ShiftColor | null) => (color ? SHIFT_CLASSES[color] : 'bg-muted text-foreground');

const at = (iso: string) => new Date(`${iso}T00:00:00`);

/** "2026-06-01" + 7 → "2026-06-08" */
export function addDays(iso: string, days: number): string {
    const date = at(iso);
    date.setDate(date.getDate() + days);
    return date.toLocaleDateString('sv-SE');
}

export const today = () => new Date().toLocaleDateString('sv-SE');

/** The first Monday after a day. */
export const nextMonday = (iso: string) => addDays(iso, 8 - (at(iso).getDay() || 7));

export const longDay = (iso: string) => at(iso).toLocaleDateString(intlLocale(), { weekday: 'long', day: 'numeric', month: 'long' });

export const weekday = (iso: string, format: 'short' | 'long' = 'short') => at(iso).toLocaleDateString(intlLocale(), { weekday: format });

export const dayAndMonth = (iso: string) => at(iso).toLocaleDateString(intlLocale(), { day: 'numeric', month: 'short' });

/** Monday to Sunday, in the reader's language. */
export const WEEKDAYS = () => Array.from({ length: 7 }, (_, i) => weekday(addDays('2026-06-01', i), 'long'));

/** What a cell says, for its label: "Matin 06:00–14:00", "Repos"… */
export function cellText(cell: PlanningCell): string {
    if (!cell.employed) return t('Hors contrat');
    if (cell.away === 'full') return t('Absent');
    if (!cell.shift) return cell.holiday ? t('Férié') : t('Repos');
    return cell.usual ? cell.shift.hours : `${cell.shift.name} ${cell.shift.hours}`;
}
