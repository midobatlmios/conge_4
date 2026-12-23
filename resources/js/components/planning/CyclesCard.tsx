import { toastErrors } from '@/components/app-toaster';
import { hours } from '@/components/attendance/attendance';
import { confirmAction } from '@/components/confirm-dialog';
import { selectClass, SelectField, TextField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { Copy, Info, Minus, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import AppliesFrom from './AppliesFrom';
import FormButtons from './FormButtons';
import { addDays, shiftClass, today, WEEKDAYS } from './planning';
import { Cycle, rowsOf, Shift } from './schedules';

/** Longest cycle, in days: WorkCycle::MAX_DAYS. */
const MAX_DAYS = 56;

/** The sequences of shifts and days off that repeat, and what the Labour Code says about them. */
export default function CyclesCard({ cycles, shifts, canEdit }: { cycles: Cycle[]; shifts: Shift[]; canEdit: boolean }) {
    const [editing, setEditing] = useState<number | 'new' | null>(null);

    const remove = async (cycle: Cycle) => {
        const ok = await confirmAction({
            title: t('Supprimer :name ?', { name: cycle.name }),
            description: t('Les jours déjà travaillés avec ce cycle gardent leurs heures.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/cycles/${cycle.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('Cycles')}</CardTitle>
                    <CardDescription>
                        {t('Une suite de jours de travail et de repos qui se répète : une semaine fixe, un 2×8, un 3×8…')}
                    </CardDescription>
                </div>
                {canEdit && shifts.length > 0 && (
                    <Button size="sm" onClick={() => setEditing(editing === 'new' ? null : 'new')} aria-expanded={editing === 'new'}>
                        <Plus className="me-2 h-4 w-4" /> {t('Ajouter un cycle')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-4">
                {editing === 'new' && <CycleForm cycle={null} shifts={shifts} onDone={() => setEditing(null)} />}
                {cycles.length === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        {shifts.length > 0 ? t('Aucun cycle.') : t('Créez d’abord un horaire, puis le cycle qui le répète.')}
                    </p>
                ) : (
                    <ul className="divide-y">
                        {cycles.map((cycle) => (
                            <li key={cycle.id} className="space-y-3 py-4 first:pt-0 last:pb-0">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="font-medium">
                                            {cycle.name}
                                            {cycle.works_holidays && (
                                                <Badge variant="outline" className="ms-2">
                                                    {t('Travaille les jours fériés')}
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="text-muted-foreground text-sm">
                                            {cycle.weekly
                                                ? cycle.days.length === 7
                                                    ? t('La même semaine toute l’année')
                                                    : t('Se répète toutes les :count semaines', { count: cycle.days.length / 7 })
                                                : t('Se répète tous les :count jours', { count: cycle.days.length })}{' '}
                                            · {t(':hours par semaine en moyenne', { hours: hours(cycle.week_minutes) })}
                                        </p>
                                    </div>
                                    {canEdit && (
                                        <div className="flex gap-1">
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t('Modifier :name', { name: cycle.name })}
                                                aria-expanded={editing === cycle.id}
                                                onClick={() => setEditing(editing === cycle.id ? null : cycle.id)}
                                            >
                                                <Pencil className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t('Supprimer :name', { name: cycle.name })}
                                                onClick={() => remove(cycle)}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    )}
                                </div>
                                {editing === cycle.id ? (
                                    <CycleForm cycle={cycle} shifts={shifts} onDone={() => setEditing(null)} />
                                ) : (
                                    <CyclePreview cycle={cycle} shifts={shifts} />
                                )}
                                {cycle.notes.length > 0 && (
                                    <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                                        <p className="flex items-center gap-1.5 font-medium">
                                            <Info className="h-4 w-4 shrink-0" aria-hidden="true" /> {t('À vérifier avec le Code du travail')}
                                        </p>
                                        <ul className="mt-1 list-disc space-y-1 ps-5">
                                            {cycle.notes.map((note) => (
                                                <li key={note.key + Object.values(note.params).join()}>{t(note.key, note.params)}</li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

/** The days of a cycle at a glance. */
function CyclePreview({ cycle, shifts }: { cycle: Cycle; shifts: Shift[] }) {
    const weekdays = WEEKDAYS();

    return (
        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label={t('Jours du cycle :name', { name: cycle.name })}>
            <table className="border-separate border-spacing-1 text-xs">
                {cycle.weekly && (
                    <thead>
                        <tr>
                            <td />
                            {weekdays.map((day) => (
                                <th key={day} scope="col" className="text-muted-foreground min-w-16 text-center font-normal capitalize">
                                    {day.slice(0, 3)}
                                </th>
                            ))}
                        </tr>
                    </thead>
                )}
                <tbody>
                    {rowsOf(cycle.days).map((row, week) => (
                        <tr key={week}>
                            <th scope="row" className="text-muted-foreground pe-2 text-start font-normal whitespace-nowrap">
                                {cycle.weekly
                                    ? t('Semaine :number', { number: week + 1 })
                                    : t('Jours :from à :to', { from: week * 7 + 1, to: week * 7 + row.length })}
                            </th>
                            {row.map((id, day) => {
                                const shift = shifts.find((other) => other.id === id);
                                return (
                                    <td
                                        key={day}
                                        className={`min-w-16 rounded px-1.5 py-1 text-center ${shift ? shiftClass(shift.color) : 'text-muted-foreground'}`}
                                    >
                                        {shift?.name ?? t('Repos')}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function CycleForm({ cycle, shifts, onDone }: { cycle: Cycle | null; shifts: Shift[]; onDone: () => void }) {
    const form = useForm<{ name: string; weekly: boolean; works_holidays: boolean; days: (number | null)[]; applies_from: string }>({
        name: cycle?.name ?? '',
        weekly: cycle?.weekly ?? true,
        works_holidays: cycle?.works_holidays ?? false,
        days: cycle?.days ?? [shifts[0].id, shifts[0].id, shifts[0].id, shifts[0].id, shifts[0].id, null, null],
        applies_from: addDays(today(), 1),
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string>;
    const id = `cycle-${cycle?.id ?? 'new'}`;
    const weekdays = WEEKDAYS();
    const step = data.weekly ? 7 : 1;
    const fixedLength = cycle?.followed ?? false;
    const daysError = Object.entries(errors).find(([key]) => key.startsWith('days'))?.[1];

    const setDay = (index: number, value: string) =>
        setData(
            'days',
            data.days.map((day, i) => (i === index ? (value === '' ? null : Number(value)) : day)),
        );
    // Monday's shift on the four days after it.
    const copyMonday = (week: number) =>
        setData(
            'days',
            data.days.map((day, i) => (i > week * 7 && i <= week * 7 + 4 ? data.days[week * 7] : day)),
        );
    const setKind = (weekly: boolean) =>
        setData((previous) => ({
            ...previous,
            weekly,
            // Whole weeks again: days off fill the last one.
            days: weekly ? [...previous.days, ...Array<null>((7 - (previous.days.length % 7)) % 7).fill(null)] : previous.days,
        }));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (cycle) form.put(`/admin/cycles/${cycle.id}`, options);
        else form.post('/admin/cycles', options);
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-md border p-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    id={`${id}-name`}
                    label={t('Nom')}
                    placeholder="2×8"
                    value={data.name}
                    onValue={(value) => setData('name', value)}
                    error={errors.name}
                    maxLength={60}
                    required
                />
                <SelectField
                    id={`${id}-kind`}
                    label={t('Le cycle se répète')}
                    value={data.weekly ? 'weeks' : 'days'}
                    onValue={(value) => setKind(value === 'weeks')}
                    options={[
                        { value: 'weeks', label: t('Par semaines entières, du lundi au dimanche') },
                        { value: 'days', label: t('Par nombre de jours, en décalage avec la semaine') },
                    ]}
                    hint={fixedLength ? t('Une équipe suit ce cycle : son nombre de jours ne change plus.') : undefined}
                    disabled={fixedLength}
                />
            </div>
            <div className="space-y-4">
                {rowsOf(data.days).map((row, week) => (
                    <fieldset key={week}>
                        <legend className="mb-2 flex w-full flex-wrap items-center justify-between gap-2 text-sm font-medium">
                            {data.weekly
                                ? t('Semaine :number', { number: week + 1 })
                                : t('Jours :from à :to', { from: week * 7 + 1, to: week * 7 + row.length })}
                            {data.weekly && (
                                <Button type="button" size="sm" variant="ghost" onClick={() => copyMonday(week)}>
                                    <Copy className="me-2 h-4 w-4" /> {t('Copier lundi jusqu’à vendredi')}
                                </Button>
                            )}
                        </legend>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
                            {row.map((shiftId, day) => {
                                const index = week * 7 + day;
                                const shift = shifts.find((other) => other.id === shiftId);
                                const label = data.weekly ? weekdays[day] : t('Jour :number', { number: index + 1 });
                                return (
                                    <label key={index} className="space-y-1 text-xs">
                                        <span className="text-muted-foreground capitalize">{label}</span>
                                        <select
                                            className={cn(selectClass, 'px-2 text-xs', shift && shiftClass(shift.color))}
                                            value={shiftId ?? ''}
                                            onChange={(event) => setDay(index, event.target.value)}
                                        >
                                            <option value="" className="bg-background text-foreground">
                                                {t('Repos')}
                                            </option>
                                            {shifts.map((option) => (
                                                <option key={option.id} value={option.id} className="bg-background text-foreground">
                                                    {option.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                );
                            })}
                        </div>
                    </fieldset>
                ))}
                {!fixedLength && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={data.days.length + step > MAX_DAYS}
                            onClick={() => setData('days', [...data.days, ...data.days.slice(-step)])}
                        >
                            <Plus className="me-2 h-4 w-4" /> {data.weekly ? t('Ajouter une semaine') : t('Ajouter un jour')}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            disabled={data.days.length <= Math.max(step, 2)}
                            onClick={() => setData('days', data.days.slice(0, -step))}
                        >
                            <Minus className="me-2 h-4 w-4" /> {data.weekly ? t('Retirer la dernière semaine') : t('Retirer le dernier jour')}
                        </Button>
                    </div>
                )}
                {daysError && (
                    <p className="text-sm text-red-700 dark:text-red-400" role="alert">
                        {daysError}
                    </p>
                )}
            </div>
            <div className="space-y-1">
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={data.works_holidays} onChange={(event) => setData('works_holidays', event.target.checked)} />
                    {t('Travaille aussi les jours fériés')}
                </label>
                <p className="text-muted-foreground text-xs">
                    {t('Les heures d’un jour férié travaillé sont payées en plus du salaire du mois (art. 223 et 224), au taux de « Taux de paie ».')}
                </p>
            </div>
            {fixedLength && (
                <AppliesFrom
                    id={`${id}-from`}
                    value={data.applies_from}
                    onValue={(value) => setData('applies_from', value)}
                    error={errors.applies_from}
                />
            )}
            <FormButtons processing={form.processing} onCancel={onDone} />
        </form>
    );
}
