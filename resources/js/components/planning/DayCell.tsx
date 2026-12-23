import { t } from '@/lib/i18n';
import { PlanningCell } from './planning';
import ShiftChip from './ShiftChip';

/** What is planned for someone on a day: their hours, a day off, or that they are away. */
export default function DayCell({ cell }: { cell: PlanningCell }) {
    if (!cell.employed) return <span className="text-muted-foreground text-xs">–</span>;
    if (cell.away === 'full') {
        return <span className="text-muted-foreground inline-block rounded-md border border-dashed px-2 py-1 text-xs">{t('Absent')}</span>;
    }
    if (!cell.shift) return <span className="text-muted-foreground text-xs">{cell.holiday ? t('Férié') : t('Repos')}</span>;

    const notes = [
        cell.extra && t('Heures sup.'),
        cell.holiday && !cell.extra && t('Férié travaillé'),
        cell.away === 'morning_off' && t('L’après-midi seulement'),
        cell.away === 'afternoon_off' && t('Le matin seulement'),
    ].filter(Boolean);

    return (
        <span className="flex flex-col items-center gap-0.5">
            <ShiftChip shift={cell.shift} hoursOnly={cell.usual} className="w-full items-center text-center" />
            {notes.map((note) => (
                <span key={String(note)} className="text-muted-foreground text-[0.6875rem] leading-tight">
                    {note}
                </span>
            ))}
        </span>
    );
}
