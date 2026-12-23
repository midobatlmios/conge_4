import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, Download, Lock, LockOpen, Pencil, RefreshCw, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Departure, formatMoney, ReasonOption } from './lifecycle';

const selectClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

export type DepartureHints = { notice_days: number; seniority: string; category: string | null };

interface Props {
    employeeId: number;
    departure: Departure | null;
    reasons: ReasonOption[];
    hints: DepartureHints;
    /** RH / Admin on an account they manage (not their own); Paie only reads. */
    canEdit: boolean;
}

/** The employee's departure: the form, then the final settlement HR adjusts and locks, and the two PDFs. */
export default function DeparturePanel({ employeeId, departure, reasons, hints, canEdit }: Props) {
    const [editing, setEditing] = useState(false);

    if (!departure || editing) {
        if (!canEdit) return <p className="text-muted-foreground text-sm">{t('Aucun départ enregistré.')}</p>;
        if (!departure && !editing) {
            return (
                <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                    {t('Enregistrer un départ')}
                </Button>
            );
        }
        return <DepartureForm employeeId={employeeId} departure={departure} reasons={reasons} hints={hints} onDone={() => setEditing(false)} />;
    }

    const reason = reasons.find((r) => r.value === departure.reason);
    const editable = canEdit && !departure.locked;

    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer ce départ ?'),
            description: t(
                'Pour une erreur de saisie ou un employé qui reste : le solde de tout compte et la liste de départ en cours sont supprimés.',
            ),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/departures/${departure.id}`, { preserveScroll: true, onError: toastErrors });
    };
    const action = (path: string) => router.put(`/admin/departures/${departure.id}/${path}`, {}, { preserveScroll: true, onError: toastErrors });

    return (
        <div className="space-y-4">
            <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground inline">{t('Motif')} : </dt>
                    <dd className="inline font-medium">{t(departure.reason_label)}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground inline">{t('Notifié le')} : </dt>
                    <dd className="inline">{formatDate(departure.notified_on)}</dd>
                </div>
                {reason?.notice && (
                    <div>
                        <dt className="text-muted-foreground inline">{t('Préavis')} : </dt>
                        <dd className="inline">
                            {t(':days jours', { days: departure.notice_days })}
                            {departure.notice_worked ? '' : ` (${t('non effectué, payé')})`}
                        </dd>
                    </div>
                )}
                <div>
                    <dt className="text-muted-foreground inline">{t('Dernier jour')} : </dt>
                    <dd className="inline font-medium">{formatDate(departure.last_day)}</dd>
                </div>
            </dl>
            {departure.notes && <p className="text-muted-foreground text-sm whitespace-pre-line">{departure.notes}</p>}

            {departure.owed > 0 && (
                <div
                    role="status"
                    className="flex items-start gap-2 rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                >
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>
                        {t(
                            'Prêts et avances : il reste :amount à rembourser. Ce montant n’est pas retiré du solde (la loi limite la retenue pour un prêt à un dixième du salaire) : convenez du remboursement par écrit, puis enregistrez-le dans « Prêts et avances ».',
                            { amount: formatMoney(departure.owed) },
                        )}
                    </p>
                </div>
            )}

            {departure.settlement && (
                // Re-mounted when the stored lines change (saved, recalculated), so the inputs start from them.
                <Settlement key={JSON.stringify(departure.settlement.lines)} departure={departure} editable={editable} />
            )}

            <div className="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" asChild>
                    <a href={`/admin/departures/${departure.id}/certificat`} target="_blank" rel="noreferrer">
                        <Download className="me-2 h-4 w-4" /> {t('Certificat de travail')}
                    </a>
                </Button>
                {departure.locked && (
                    <Button variant="outline" size="sm" asChild>
                        <a href={`/admin/departures/${departure.id}/recu`} target="_blank" rel="noreferrer">
                            <Download className="me-2 h-4 w-4" /> {t('Reçu pour solde de tout compte')}
                        </a>
                    </Button>
                )}
                {editable && (
                    <>
                        <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                            <Pencil className="me-2 h-4 w-4" /> {t('Modifier le départ')}
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => action('recalculate')}>
                            <RefreshCw className="me-2 h-4 w-4" /> {t('Recalculer')}
                        </Button>
                        <Button size="sm" onClick={() => action('lock')}>
                            <Lock className="me-2 h-4 w-4" /> {t('Arrêter le solde')}
                        </Button>
                        <Button variant="ghost" size="sm" onClick={remove}>
                            <Trash2 className="me-2 h-4 w-4" /> {t('Supprimer')}
                        </Button>
                    </>
                )}
                {canEdit && departure.locked && (
                    <Button variant="ghost" size="sm" onClick={() => action('unlock')}>
                        <LockOpen className="me-2 h-4 w-4" /> {t('Rouvrir le solde')}
                    </Button>
                )}
            </div>
            {departure.locked && (
                <p className="text-muted-foreground text-xs">
                    {t('Solde arrêté le :date par :name.', { date: formatDate(departure.locked_at), name: departure.locked_by ?? '' })}
                </p>
            )}
            <p className="text-muted-foreground text-xs">
                {t('Le compte est désactivé automatiquement la nuit qui suit le dernier jour, et le contrat en cours prend fin ce jour-là.')}
            </p>
        </div>
    );
}

/** The settlement lines: computed amounts HR may change until it is locked. */
function Settlement({ departure, editable }: { departure: Departure; editable: boolean }) {
    const lines = departure.settlement!.lines;
    const form = useForm({
        amounts: Object.fromEntries(lines.map((line) => [line.key, String(line.amount)])) as Record<string, string>,
        other_label: lines.find((line) => line.key === 'other')?.label ?? '',
    });
    const total = lines.reduce((sum, line) => sum + (Number(form.data.amounts[line.key]) || 0), 0);
    const dirty = lines.some((line) => Number(form.data.amounts[line.key]) !== line.amount) || form.isDirty;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/departures/${departure.id}/settlement`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <h3 className="text-sm font-semibold">{t('Solde de tout compte (montants bruts)')}</h3>
            {departure.settlement!.warnings.map((warning) => (
                <div
                    key={warning}
                    role="status"
                    className="flex items-start gap-2 rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                >
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>{t(warning)}</p>
                </div>
            ))}
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-muted-foreground border-b text-start text-xs">
                            <th className="py-2 text-start font-medium">{t('Élément')}</th>
                            <th className="py-2 text-start font-medium">{t('Calcul')}</th>
                            <th className="py-2 text-end font-medium">{t('Montant (DH)')}</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {lines.map((line) => (
                            <tr key={line.key}>
                                <td className="py-2 pe-3 align-top">
                                    {line.key === 'other' && editable ? (
                                        <Input
                                            aria-label={t('Libellé')}
                                            value={form.data.other_label}
                                            onChange={(e) => form.setData('other_label', e.target.value)}
                                            className="h-8"
                                        />
                                    ) : (
                                        t(line.label)
                                    )}
                                </td>
                                <td className="text-muted-foreground py-2 pe-3 align-top text-xs">
                                    {line.basis}
                                    {line.amount !== line.computed && ` · ${t('calculé : :amount', { amount: formatMoney(line.computed) })}`}
                                </td>
                                <td className="py-2 text-end align-top whitespace-nowrap">
                                    {editable ? (
                                        <Input
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            aria-label={t(line.label)}
                                            value={form.data.amounts[line.key]}
                                            onChange={(e) => form.setData('amounts', { ...form.data.amounts, [line.key]: e.target.value })}
                                            className="ms-auto h-8 w-32 text-end"
                                        />
                                    ) : (
                                        formatMoney(line.amount)
                                    )}
                                </td>
                            </tr>
                        ))}
                        <tr className="font-semibold">
                            <td className="py-2" colSpan={2}>
                                {t('Total')}
                            </td>
                            <td className="py-2 text-end whitespace-nowrap">{formatMoney(total)}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            {editable && dirty && (
                <div className="flex justify-end">
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {t('Enregistrer les montants')}
                    </Button>
                </div>
            )}
        </form>
    );
}

function DepartureForm({
    employeeId,
    departure,
    reasons,
    hints,
    onDone,
}: {
    employeeId: number;
    departure: Departure | null;
    reasons: ReasonOption[];
    hints: DepartureHints;
    onDone: () => void;
}) {
    const form = useForm({
        reason: departure?.reason ?? 'demission',
        notified_on: departure?.notified_on ?? new Date().toLocaleDateString('sv-SE'),
        last_day: departure?.last_day ?? '',
        notice_days: String(departure?.notice_days ?? hints.notice_days),
        notice_worked: departure?.notice_worked ?? true,
        notes: departure?.notes ?? '',
    });
    const { data, setData, errors, processing } = form;
    const hasNotice = reasons.find((r) => r.value === data.reason)?.notice ?? false;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (departure) form.put(`/admin/departures/${departure.id}`, options);
        else form.post(`/admin/users/${employeeId}/departure`, options);
    };
    const error = (field: keyof typeof errors) => errors[field] && <p className="text-sm text-red-700 dark:text-red-400">{errors[field]}</p>;

    return (
        <form onSubmit={submit} className="space-y-4 rounded-md border border-dashed p-4">
            <h3 className="text-sm font-semibold">{departure ? t('Modifier le départ') : t('Enregistrer un départ')}</h3>
            {departure && (
                <p className="text-muted-foreground text-xs">
                    {t('Le solde de tout compte sera recalculé : les montants saisis à la main seront perdus.')}
                </p>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1">
                    <Label htmlFor="departure-reason">{t('Motif')}</Label>
                    <select id="departure-reason" className={selectClass} value={data.reason} onChange={(e) => setData('reason', e.target.value)}>
                        {reasons.map((reason) => (
                            <option key={reason.value} value={reason.value}>
                                {t(reason.label)}
                            </option>
                        ))}
                    </select>
                    {error('reason')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="departure-notified">{t('Date de notification')}</Label>
                    <Input
                        id="departure-notified"
                        type="date"
                        value={data.notified_on}
                        onChange={(e) => setData('notified_on', e.target.value)}
                        required
                    />
                    {error('notified_on')}
                </div>
                {hasNotice && (
                    <div className="space-y-1">
                        <Label htmlFor="departure-notice">{t('Préavis (jours calendaires)')}</Label>
                        <Input
                            id="departure-notice"
                            type="number"
                            min={0}
                            value={data.notice_days}
                            onChange={(e) => setData('notice_days', e.target.value)}
                        />
                        <p className="text-muted-foreground text-xs">
                            {t('Légal : :days jours (:category, :seniority d’ancienneté).', {
                                days: hints.notice_days,
                                category: hints.category ? t(hints.category) : t('catégorie non renseignée'),
                                seniority: hints.seniority,
                            })}
                        </p>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={!data.notice_worked} onChange={(e) => setData('notice_worked', !e.target.checked)} />
                            {t("Préavis non effectué à la demande de l'employeur (payé)")}
                        </label>
                        {error('notice_days')}
                    </div>
                )}
                <div className="space-y-1">
                    <Label htmlFor="departure-last">{t('Dernier jour travaillé')}</Label>
                    <Input id="departure-last" type="date" value={data.last_day} onChange={(e) => setData('last_day', e.target.value)} required />
                    {error('last_day')}
                </div>
                <div className="space-y-1 sm:col-span-2">
                    <Label htmlFor="departure-notes">{t('Remarques (facultatif)')}</Label>
                    <Textarea id="departure-notes" rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    {error('notes')}
                </div>
            </div>
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
                <Button type="submit" disabled={processing}>
                    {processing ? t('Enregistrement…') : t('Enregistrer')}
                </Button>
            </div>
        </form>
    );
}
