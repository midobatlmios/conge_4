import { cn } from '@/lib/utils';
import { shiftClass, ShiftInfo, shiftName } from './planning';

/** A shift in its color: its name and hours. */
export default function ShiftChip({ shift, hoursOnly = false, className }: { shift: ShiftInfo; hoursOnly?: boolean; className?: string }) {
    return (
        <span className={cn('inline-flex flex-col rounded-md px-2 py-1 text-xs leading-tight', shiftClass(shift.color), className)}>
            {!hoursOnly && <span className="truncate font-medium">{shiftName(shift)}</span>}
            <span className="whitespace-nowrap tabular-nums" dir="ltr">
                {shift.hours}
            </span>
        </span>
    );
}
