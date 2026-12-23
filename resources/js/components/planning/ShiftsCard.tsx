import { toastErrors } from '@/components/app-toaster';
import { hours } from '@/components/attendance/attendance';
import { confirmAction } from '@/components/confirm-dialog';
import { SelectField, TextField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import AppliesFrom from './AppliesFrom';
import FormButtons from './FormButtons';
import { addDays, COLOR_LABELS, ShiftColor, today } from './planning';
import { Shift } from './schedules';
import ShiftChip from './ShiftChip';

/** The hours of a day of work: « Matin », « Nuit »… */
export default function ShiftsCard({ shifts, colors, canEdit }: { shifts: Shift[]; colors: ShiftColor[]; canEdit: boolean }) {
    const [editing, setEditing] = useState<number | 'new' | null>(null);

    const remove = async (shift: Shift) => {
        const ok = await confirmAction({
            title: t('Supprimer :name ?', { name: shift.name }),
            description: t('Les jours déjà travaillés avec cet horaire gardent leurs heures.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/horaires/${shift.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('Horaires')}</CardTitle>
                    <CardDescription>{t('Les heures d’une journée de travail : le matin, la nuit, un temps partiel…')}</CardDescription>
                </div>
                {canEdit && (
                    <Button size="sm" onClick={() => setEditing(editing === 'new' ? null : 'new')} aria-expanded={editing === 'new'}>
                        <Plus className="me-2 h-4 w-4" /> {t('Ajouter un horaire')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-4">
                {editing === 'new' && <ShiftForm shift={null} shifts={shifts} colors={colors} onDone={() => setEditing(null)} />}
                {shifts.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('Aucun horaire.')}</p>
                ) : (
                    <ul className="divide-y">
                        {shifts.map((shift) => (
                            <li key={shift.id} className="space-y-3 py-3 first:pt-0 last:pb-0">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div className="flex flex-wrap items-center gap-3 text-sm">
                                        <ShiftChip shift={shift} />
                                        <span>
                                            {t(':hours de travail', { hours: hours(shift.minutes) })}
                                            <span className="text-muted-foreground block text-xs">
                                                {shift.break_start && shift.break_end
                                                    ? t('Pause de :from à :to', { from: shift.break_start, to: shift.break_end })
                                                    : t('Sans pause')}
                                                {shift.cycles.length > 0 && ` · ${t('Cycles : :names', { names: shift.cycles.join(', ') })}`}
                                            </span>
                                        </span>
                                    </div>
                                    {canEdit && (
                                        <div className="flex gap-1">
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t('Modifier :name', { name: shift.name })}
                                                aria-expanded={editing === shift.id}
                                                onClick={() => setEditing(editing === shift.id ? null : shift.id)}
                                            >
                                                <Pencil className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t('Supprimer :name', { name: shift.name })}
                                                onClick={() => remove(shift)}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    )}
                                </div>
                                {editing === shift.id && <ShiftForm shift={shift} shifts={shifts} colors={colors} onDone={() => setEditing(null)} />}
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

function ShiftForm({ shift, shifts, colors, onDone }: { shift: Shift | null; shifts: Shift[]; colors: ShiftColor[]; onDone: () => void }) {
    const unused = colors.find((color) => !shifts.some((other) => other.color === color));
    const form = useForm({
        name: shift?.name ?? '',
        color: shift?.color ?? unused ?? colors[0],
        starts_at: shift?.starts_at ?? '',
        ends_at: shift?.ends_at ?? '',
        break_start: shift?.break_start ?? '',
        break_end: shift?.break_end ?? '',
        applies_from: addDays(today(), 1),
    });
    const { data, setData, errors } = form;
    const id = `shift-${shift?.id ?? 'new'}`;
    const nextDay = data.starts_at !== '' && data.ends_at !== '' && data.ends_at < data.starts_at;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (shift) form.put(`/admin/horaires/${shift.id}`, options);
        else form.post('/admin/horaires', options);
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-md border p-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    id={`${id}-name`}
                    label={t('Nom')}
                    placeholder={t('Matin')}
                    value={data.name}
                    onValue={(value) => setData('name', value)}
                    error={errors.name}
                    maxLength={40}
                    required
                />
                <SelectField
                    id={`${id}-color`}
                    label={t('Couleur sur le planning')}
                    value={data.color}
                    onValue={(value) => setData('color', value as ShiftColor)}
                    options={colors.map((color) => ({ value: color, label: COLOR_LABELS[color] }))}
                    error={errors.color}
                />
                <TextField
                    id={`${id}-start`}
                    label={t('Début')}
                    type="time"
                    value={data.starts_at}
                    onValue={(value) => setData('starts_at', value)}
                    error={errors.starts_at}
                    required
                />
                <TextField
                    id={`${id}-end`}
                    label={t('Fin')}
                    type="time"
                    value={data.ends_at}
                    onValue={(value) => setData('ends_at', value)}
                    hint={nextDay ? t('Le lendemain.') : undefined}
                    error={errors.ends_at}
                    required
                />
                <TextField
                    id={`${id}-break-start`}
                    label={t('Début de pause (facultatif)')}
                    type="time"
                    value={data.break_start}
                    onValue={(value) => setData('break_start', value)}
                    error={errors.break_start}
                />
                <TextField
                    id={`${id}-break-end`}
                    label={t('Fin de pause (facultatif)')}
                    type="time"
                    value={data.break_end}
                    onValue={(value) => setData('break_end', value)}
                    hint={t('La pause n’est pas comptée dans les heures travaillées. Laissez vide si elle est payée.')}
                    error={errors.break_end}
                />
            </div>
            {shift?.dated && (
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
