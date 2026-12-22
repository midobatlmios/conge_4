import { selectClass, Session } from '@/components/training/training';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent, ReactNode } from 'react';

/** A labelled form field with its error. */
export function Field({
    id,
    label,
    error,
    className = '',
    children,
}: {
    id: string;
    label: string;
    error?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={`space-y-1.5 ${className}`}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}
        </div>
    );
}

/** Dates, duration, place and cost of a session: on the plan and on the session page. */
export default function SessionForm({ trainingId, session, onDone }: { trainingId: number; session: Session | null; onDone: () => void }) {
    const form = useForm({
        starts_on: session?.starts_on ?? '',
        ends_on: session?.ends_on ?? '',
        hours: String(session?.hours ?? 6),
        location: session?.location ?? '',
        trainer: session?.trainer ?? '',
        cost: String(session?.cost ?? 0),
        status: session?.status ?? 'planned',
    });
    const { data, setData, errors, processing } = form;
    const id = (name: string) => `session-${trainingId}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (session) form.put(`/admin/formations/sessions/${session.id}`, options);
        else form.post(`/admin/formations/${trainingId}/sessions`, options);
    };

    return (
        <form onSubmit={submit} className="grid gap-3 rounded-md border border-dashed p-3 sm:grid-cols-3">
            <Field id={id('start')} label={t('Début')} error={errors.starts_on}>
                <Input
                    id={id('start')}
                    type="date"
                    value={data.starts_on}
                    onChange={(e) => setData({ ...data, starts_on: e.target.value, ends_on: data.ends_on || e.target.value })}
                    required
                />
            </Field>
            <Field id={id('end')} label={t('Fin')} error={errors.ends_on}>
                <Input
                    id={id('end')}
                    type="date"
                    min={data.starts_on}
                    value={data.ends_on}
                    onChange={(e) => setData('ends_on', e.target.value)}
                    required
                />
            </Field>
            <Field id={id('hours')} label={t('Durée (heures)')} error={errors.hours}>
                <Input
                    id={id('hours')}
                    type="number"
                    min={0.5}
                    step="0.5"
                    value={data.hours}
                    onChange={(e) => setData('hours', e.target.value)}
                    required
                />
            </Field>
            <Field id={id('location')} label={t('Lieu')} error={errors.location}>
                <Input id={id('location')} value={data.location} onChange={(e) => setData('location', e.target.value)} maxLength={150} />
            </Field>
            <Field id={id('trainer')} label={t('Formateur')} error={errors.trainer}>
                <Input id={id('trainer')} value={data.trainer} onChange={(e) => setData('trainer', e.target.value)} maxLength={150} />
            </Field>
            <Field id={id('cost')} label={t('Coût réel (DH)')} error={errors.cost}>
                <Input
                    id={id('cost')}
                    type="number"
                    min={0}
                    step="0.01"
                    value={data.cost}
                    onChange={(e) => setData('cost', e.target.value)}
                    required
                />
            </Field>
            {session && session.status !== 'done' && (
                <Field id={id('status')} label={t('Statut')} error={errors.status}>
                    <select
                        id={id('status')}
                        className={`${selectClass} w-full`}
                        value={data.status}
                        onChange={(e) => setData('status', e.target.value as Session['status'])}
                    >
                        <option value="planned">{t('Prévue')}</option>
                        <option value="cancelled">{t('Annulée')}</option>
                    </select>
                </Field>
            )}
            <div className="flex items-end justify-end gap-2 sm:col-span-3">
                <Button type="button" variant="outline" size="sm" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
                <Button type="submit" size="sm" disabled={processing}>
                    {t('Enregistrer')}
                </Button>
            </div>
        </form>
    );
}
