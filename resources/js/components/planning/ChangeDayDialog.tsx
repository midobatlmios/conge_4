import { TextField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { longDay, PlanningCell, shiftName, WorkShift } from './planning';
import ShiftChip from './ShiftChip';

type Props = { person: { id: number; name: string }; cell: PlanningCell; shifts: WorkShift[]; onClose: () => void };

/** Other hours, a day off, or a shift on a day off, for one person and one day. */
export default function ChangeDayDialog({ person, cell, shifts, onClose }: Props) {
    const usual = cell.change ? cell.change.instead_of : cell.shift;
    const planned = shifts.find((shift) => cell.shift && !cell.usual && shift.name === cell.shift.name && shift.hours === cell.shift.hours);
    // Nothing chosen when the day follows the company's usual hours: they are not a shift.
    const [choice, setChoice] = useState<number | 'off' | null>(cell.shift ? (planned?.id ?? null) : 'off');
    const form = useForm({ reason: cell.change?.reason ?? '', extra: cell.change ? cell.extra : !cell.holiday });
    const errors = form.errors as Record<string, string>;
    const can = usePermissions();
    const works = typeof choice === 'number';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            user_id: person.id,
            date: cell.date,
            work_shift_id: works ? choice : null,
            extra: works && !usual && data.extra,
            reason: data.reason,
        }));
        form.post('/planning/changements', { preserveScroll: true, onSuccess: onClose });
    };

    const undo = () => cell.change && router.delete(`/planning/changements/${cell.change.id}`, { preserveScroll: true, onSuccess: onClose });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {person.name} · {longDay(cell.date)}
                    </DialogTitle>
                    <DialogDescription>
                        {usual
                            ? t('Prévu : :hours.', { hours: [shiftName(usual), usual.hours].join(' ') })
                            : cell.holiday
                              ? t('Prévu : jour férié.')
                              : t('Prévu : repos.')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <fieldset className="space-y-2">
                        <legend className="mb-2 text-sm font-medium">{t('Ce jour-là')}</legend>
                        {shifts.map((shift) => (
                            <label key={shift.id} className="flex items-center gap-3 rounded-md border px-3 py-2 text-sm">
                                <input type="radio" name="choice" checked={choice === shift.id} onChange={() => setChoice(shift.id)} />
                                <ShiftChip shift={shift} />
                            </label>
                        ))}
                        <label className="flex items-center gap-3 rounded-md border px-3 py-2 text-sm">
                            <input type="radio" name="choice" checked={choice === 'off'} onChange={() => setChoice('off')} />
                            {t('Repos')}
                        </label>
                        {shifts.length === 0 && (
                            <p className="text-muted-foreground text-sm">
                                {can.manage_hr ? (
                                    <>
                                        {t('Pour donner d’autres heures, créez d’abord un horaire dans')}{' '}
                                        <Link href="/admin/horaires" className="underline">
                                            {t('Horaires et équipes')}
                                        </Link>
                                        .
                                    </>
                                ) : (
                                    t('Le service RH n’a pas encore créé d’horaires.')
                                )}
                            </p>
                        )}
                    </fieldset>
                    {works && !usual && (
                        <div className="space-y-1">
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={form.data.extra} onChange={(event) => form.setData('extra', event.target.checked)} />
                                {t('En plus de sa semaine : heures supplémentaires')}
                            </label>
                            <p className="text-muted-foreground text-xs">
                                {t('Décochez si ce jour remplace un autre jour de travail : il compte alors comme une journée normale.')}
                            </p>
                        </div>
                    )}
                    <TextField
                        id="change-reason"
                        label={t('Motif (facultatif)')}
                        hint={t('L’employé le voit sur son planning.')}
                        value={form.data.reason}
                        onValue={(value) => form.setData('reason', value)}
                        maxLength={200}
                    />
                    {Object.values(errors).map((error) => (
                        <p key={error} className="text-sm text-red-700 dark:text-red-400" role="alert">
                            {error}
                        </p>
                    ))}
                    <DialogFooter className="gap-2">
                        {cell.change && (
                            <Button type="button" variant="ghost" className="sm:me-auto" onClick={undo}>
                                {t('Revenir à l’horaire prévu')}
                            </Button>
                        )}
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Annuler')}
                        </Button>
                        <Button type="submit" disabled={form.processing || choice === null}>
                            {t('Enregistrer')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
