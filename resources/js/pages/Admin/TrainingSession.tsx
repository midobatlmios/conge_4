import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import SessionForm, { Field } from '@/components/training/SessionForm';
import { Level, selectClass, Session } from '@/components/training/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Participant = {
    id: number;
    user_id: number;
    name: string | null;
    job_title: string | null;
    department: string | null;
    status: 'registered' | 'present' | 'absent';
    status_label: string;
    hours: number | null;
    level_after: number | null;
};
type Person = { id: number; name: string };

interface TrainingSessionProps {
    training: { id: number; title: string; year: number; skill: string | null };
    session: Session;
    started: boolean;
    participants: Participant[];
    people: Person[];
    suggested: number[];
    levels: Level[];
    refundLabels: Record<Session['refund_status'], string>;
}

/** One training session: who takes part, who was there, and the OFPPT / CSF refund. */
export default function TrainingSession({ training, session, started, participants, people, suggested, levels, refundLabels }: TrainingSessionProps) {
    const can = usePermissions();
    const [editing, setEditing] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Plan de formation'), href: `/admin/formations?year=${training.year}` },
        { title: training.title, href: `/admin/formations/sessions/${session.id}` },
    ];
    const canEdit = can.manage_hr && session.status !== 'cancelled';

    const remove = async () => {
        const ok = await confirmAction({ title: t('Supprimer cette session ?'), confirmLabel: t('Supprimer'), destructive: true });
        if (ok) router.delete(`/admin/formations/sessions/${session.id}`, { onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={training.title} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>
                                <h1 className="text-2xl font-bold">{training.title}</h1>
                            </CardTitle>
                            <CardDescription>
                                {formatDate(session.starts_on)}
                                {session.ends_on !== session.starts_on && ` → ${formatDate(session.ends_on)}`} ·{' '}
                                {t(':count h', { count: session.hours })}
                                {session.location && ` · ${session.location}`}
                                {session.trainer && ` · ${session.trainer}`} · {formatMoney(session.cost)}
                            </CardDescription>
                        </div>
                        <div className="flex items-center gap-1">
                            <Badge variant="secondary">{t(session.status_label)}</Badge>
                            {can.manage_hr && (
                                <Button variant="ghost" size="icon" aria-label={t('Modifier la session')} onClick={() => setEditing(!editing)}>
                                    <Pencil className="h-4 w-4" />
                                </Button>
                            )}
                            {can.manage_hr && session.status !== 'done' && (
                                <Button variant="ghost" size="icon" aria-label={t('Supprimer la session')} onClick={remove}>
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            )}
                        </div>
                    </CardHeader>
                    {editing && (
                        <CardContent>
                            <SessionForm trainingId={training.id} session={session} onDone={() => setEditing(false)} />
                        </CardContent>
                    )}
                </Card>

                {canEdit && session.status === 'planned' && (
                    <ParticipantsCard sessionId={session.id} participants={participants} people={people} suggested={suggested} />
                )}

                <AttendanceCard
                    // A new list of participants starts a new sheet.
                    key={participants.map((participant) => `${participant.id}${participant.status}`).join('-')}
                    session={session}
                    skill={training.skill}
                    participants={participants}
                    levels={levels}
                    editable={canEdit && started && participants.length > 0}
                    started={started}
                />

                <RefundCard session={session} labels={refundLabels} editable={canEdit} />
            </div>
        </AppLayout>
    );
}

function ParticipantsCard({
    sessionId,
    participants,
    people,
    suggested,
}: {
    sessionId: number;
    participants: Participant[];
    people: Person[];
    suggested: number[];
}) {
    const [search, setSearch] = useState('');
    const form = useForm<{ user_ids: number[] }>({ user_ids: participants.map((participant) => participant.user_id) });
    const { data, setData, processing } = form;
    const matches = (person: Person) => person.name.toLowerCase().includes(search.trim().toLowerCase());
    const toggle = (id: number, checked: boolean) =>
        setData('user_ids', checked ? [...data.user_ids, id] : data.user_ids.filter((other) => other !== id));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/formations/sessions/${sessionId}/participants`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Participants')}</CardTitle>
                <CardDescription>{t('Les nouveaux inscrits reçoivent une notification.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="space-y-3">
                    <Input
                        type="search"
                        aria-label={t('Rechercher un employé')}
                        placeholder={t('Rechercher un employé')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        className="max-w-xs"
                    />
                    <ul className="grid max-h-64 gap-1 overflow-y-auto rounded-md border p-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        {people.filter(matches).map((person) => (
                            <li key={person.id}>
                                <label className="hover:bg-muted flex items-center gap-2 rounded px-2 py-1">
                                    <input
                                        type="checkbox"
                                        checked={data.user_ids.includes(person.id)}
                                        onChange={(event) => toggle(person.id, event.target.checked)}
                                    />
                                    {person.name}
                                    {suggested.includes(person.id) && <Badge variant="outline">{t('besoin exprimé')}</Badge>}
                                </label>
                            </li>
                        ))}
                    </ul>
                    <div className="flex items-center justify-between">
                        <span className="text-muted-foreground text-sm">{t(':count inscrits', { count: data.user_ids.length })}</span>
                        <Button type="submit" disabled={processing}>
                            {t('Enregistrer les participants')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function AttendanceCard({
    session,
    skill,
    participants,
    levels,
    editable,
    started,
}: {
    session: Session;
    skill: string | null;
    participants: Participant[];
    levels: Level[];
    editable: boolean;
    started: boolean;
}) {
    const form = useForm({
        attendance: participants.map((participant) => ({
            id: participant.id,
            status: participant.status === 'registered' ? 'present' : participant.status,
            hours: String(participant.status === 'registered' ? session.hours : (participant.hours ?? 0)),
            level_after: participant.level_after ? String(participant.level_after) : '',
        })),
    });
    const { data, setData, processing } = form;
    const update = (index: number, change: Partial<(typeof data.attendance)[number]>) =>
        setData(
            'attendance',
            data.attendance.map((row, i) => (i === index ? { ...row, ...change } : row)),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/formations/sessions/${session.id}/presence`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Présence')}</CardTitle>
                <CardDescription>
                    {!started
                        ? t('La présence se note à partir du premier jour de la session.')
                        : skill
                          ? t('Le niveau atteint en « :skill » est reporté dans la matrice des compétences.', { skill })
                          : t('Heures réellement suivies par chaque participant.')}
                </CardDescription>
            </CardHeader>
            <CardContent>
                {participants.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('Aucun participant inscrit.')}</p>
                ) : (
                    <form onSubmit={submit} className="space-y-3">
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Employé')}</TableHead>
                                        <TableHead>{t('Présence')}</TableHead>
                                        <TableHead>{t('Heures suivies')}</TableHead>
                                        {skill && <TableHead>{t('Niveau atteint')}</TableHead>}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {participants.map((participant, index) => {
                                        const row = data.attendance[index];
                                        const level = levels.find((option) => option.value === participant.level_after);
                                        return (
                                            <TableRow key={participant.id}>
                                                <TableCell>
                                                    <Link href={`/admin/users/${participant.user_id}`} className="font-medium hover:underline">
                                                        {participant.name}
                                                    </Link>
                                                    <span className="text-muted-foreground block text-xs">
                                                        {[participant.job_title, participant.department].filter(Boolean).join(' · ')}
                                                    </span>
                                                </TableCell>
                                                <TableCell>
                                                    {editable ? (
                                                        <select
                                                            aria-label={t('Présence de :name', { name: participant.name })}
                                                            className={selectClass}
                                                            value={row.status}
                                                            onChange={(event) =>
                                                                update(index, { status: event.target.value as 'present' | 'absent' })
                                                            }
                                                        >
                                                            <option value="present">{t('Présent')}</option>
                                                            <option value="absent">{t('Absent')}</option>
                                                        </select>
                                                    ) : (
                                                        t(participant.status_label)
                                                    )}
                                                </TableCell>
                                                <TableCell className="tabular-nums">
                                                    {editable ? (
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            max={session.hours}
                                                            step="0.5"
                                                            aria-label={t('Heures suivies par :name', { name: participant.name })}
                                                            className="w-24"
                                                            disabled={row.status === 'absent'}
                                                            value={row.status === 'absent' ? '0' : row.hours}
                                                            onChange={(event) => update(index, { hours: event.target.value })}
                                                        />
                                                    ) : (
                                                        (participant.hours ?? '—')
                                                    )}
                                                </TableCell>
                                                {skill && (
                                                    <TableCell>
                                                        {editable ? (
                                                            <select
                                                                aria-label={t('Niveau atteint par :name', { name: participant.name })}
                                                                className={selectClass}
                                                                disabled={row.status === 'absent'}
                                                                value={row.level_after}
                                                                onChange={(event) => update(index, { level_after: event.target.value })}
                                                            >
                                                                <option value="">{t('Non évalué')}</option>
                                                                {levels.map((option) => (
                                                                    <option key={option.value} value={option.value}>
                                                                        {option.value} · {t(option.label)}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        ) : level ? (
                                                            `${level.value} · ${t(level.label)}`
                                                        ) : (
                                                            '—'
                                                        )}
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                        {editable && (
                            <div className="flex justify-end">
                                <Button type="submit" disabled={processing}>
                                    {session.status === 'done' ? t('Corriger la présence') : t('Valider la présence')}
                                </Button>
                            </div>
                        )}
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

function RefundCard({ session, labels, editable }: { session: Session; labels: Record<Session['refund_status'], string>; editable: boolean }) {
    const form = useForm({
        refund_status: session.refund_status,
        refund_reference: session.refund_reference ?? '',
        refund_expected: session.refund_expected === null ? '' : String(session.refund_expected),
        refund_filed_on: session.refund_filed_on ?? '',
        refund_received: session.refund_received === null ? '' : String(session.refund_received),
        refund_received_on: session.refund_received_on ?? '',
    });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/formations/sessions/${session.id}/remboursement`, { preserveScroll: true });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Remboursement OFPPT (contrats spéciaux de formation)')}</CardTitle>
                <CardDescription>
                    {t(
                        'Dossier à déposer avant le :date (délai indicatif). Taux, plafonds et délais sont fixés par l’OFPPT : vérifiez-les auprès de sa cellule CSF.',
                        { date: formatDate(session.refund_deadline) },
                    )}
                    {session.refund_late && <strong className="text-red-700 dark:text-red-400"> {t('Délai dépassé.')}</strong>}
                </CardDescription>
            </CardHeader>
            <CardContent>
                {!editable ? (
                    <p className="text-sm">
                        {t(session.refund_label)}
                        {session.refund_reference && ` · ${session.refund_reference}`}
                        {session.refund_expected !== null && ` · ${t('attendu :amount', { amount: formatMoney(session.refund_expected) })}`}
                        {session.refund_received !== null && ` · ${t('reçu :amount', { amount: formatMoney(session.refund_received) })}`}
                    </p>
                ) : (
                    <form onSubmit={submit} className="grid gap-3 sm:grid-cols-3">
                        <Field id="refund-status" label={t('Statut')} error={errors.refund_status}>
                            <select
                                id="refund-status"
                                className={`${selectClass} w-full`}
                                value={data.refund_status}
                                onChange={(event) => setData('refund_status', event.target.value as Session['refund_status'])}
                            >
                                {Object.entries(labels).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {t(label)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {data.refund_status !== 'none' && (
                            <Field id="refund-expected" label={t('Montant attendu (DH)')} error={errors.refund_expected}>
                                <Input
                                    id="refund-expected"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    value={data.refund_expected}
                                    onChange={(event) => setData('refund_expected', event.target.value)}
                                />
                            </Field>
                        )}
                        {['filed', 'refunded', 'rejected'].includes(data.refund_status) && (
                            <>
                                <Field id="refund-filed" label={t('Déposé le')} error={errors.refund_filed_on}>
                                    <Input
                                        id="refund-filed"
                                        type="date"
                                        value={data.refund_filed_on}
                                        onChange={(event) => setData('refund_filed_on', event.target.value)}
                                    />
                                </Field>
                                <Field id="refund-reference" label={t('Référence du dossier')} error={errors.refund_reference}>
                                    <Input
                                        id="refund-reference"
                                        maxLength={60}
                                        value={data.refund_reference}
                                        onChange={(event) => setData('refund_reference', event.target.value)}
                                    />
                                </Field>
                            </>
                        )}
                        {data.refund_status === 'refunded' && (
                            <>
                                <Field id="refund-received" label={t('Montant reçu (DH)')} error={errors.refund_received}>
                                    <Input
                                        id="refund-received"
                                        type="number"
                                        min={0}
                                        step="0.01"
                                        value={data.refund_received}
                                        onChange={(event) => setData('refund_received', event.target.value)}
                                    />
                                </Field>
                                <Field id="refund-received-on" label={t('Reçu le')} error={errors.refund_received_on}>
                                    <Input
                                        id="refund-received-on"
                                        type="date"
                                        value={data.refund_received_on}
                                        onChange={(event) => setData('refund_received_on', event.target.value)}
                                    />
                                </Field>
                            </>
                        )}
                        <div className="flex items-end justify-end sm:col-span-3">
                            <Button type="submit" disabled={processing}>
                                {t('Enregistrer')}
                            </Button>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}
