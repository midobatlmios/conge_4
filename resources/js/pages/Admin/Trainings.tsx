import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import EmptyState from '@/components/empty-state';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import SessionForm, { Field } from '@/components/training/SessionForm';
import { Need, selectClass, Training } from '@/components/training/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, GraduationCap, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Totals = {
    budget: number;
    cost: number;
    cost_done: number;
    refund_expected: number;
    refund_received: number;
    refunds_to_file: number;
    people_trained: number;
    active_people: number;
    hours: number;
};
type SkillOption = { id: number; name: string };

interface TrainingsProps {
    year: number;
    years: number[];
    trainings: Training[];
    totals: Totals;
    needs: Need[];
    skills: SkillOption[];
}

/** The yearly training plan: budget, sessions, OFPPT / CSF refunds and the needs from annual reviews. */
export default function Trainings({ year, years, trainings, totals, needs, skills }: TrainingsProps) {
    const can = usePermissions();
    const [editing, setEditing] = useState<Training | 'new' | null>(null);
    const [fromNeed, setFromNeed] = useState<Need | null>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Plan de formation'), href: '/admin/formations' },
    ];

    const planFor = (need: Need) => {
        setFromNeed(need);
        setEditing('new');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    const close = () => {
        setEditing(null);
        setFromNeed(null);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Plan de formation')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Plan de formation :year', { year })}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t('Formations prévues, sessions, coûts et remboursements OFPPT (contrats spéciaux de formation).')}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <select
                            aria-label={t('Année')}
                            className={selectClass}
                            value={year}
                            onChange={(event) => router.get('/admin/formations', { year: event.target.value })}
                        >
                            {years.map((option) => (
                                <option key={option} value={option}>
                                    {option}
                                </option>
                            ))}
                        </select>
                        {can.manage_hr && editing === null && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus className="me-2 h-4 w-4" /> {t('Ajouter une formation')}
                            </Button>
                        )}
                    </div>
                </div>

                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Tile
                        label={t('Budget prévu')}
                        value={formatMoney(totals.budget)}
                        note={t('Sessions : :amount', { amount: formatMoney(totals.cost) })}
                    />
                    <Tile label={t('Dépensé (sessions réalisées)')} value={formatMoney(totals.cost_done)} />
                    <Tile
                        label={t('Remboursements reçus')}
                        value={formatMoney(totals.refund_received)}
                        note={
                            t('Attendus : :amount', { amount: formatMoney(totals.refund_expected) }) +
                            (totals.refunds_to_file > 0 ? ` · ${t(':count à déposer', { count: totals.refunds_to_file })}` : '')
                        }
                    />
                    <Tile
                        label={t('Employés formés')}
                        value={`${totals.people_trained} / ${totals.active_people}`}
                        note={t(':count h suivies', { count: totals.hours })}
                    />
                </dl>

                {editing !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{editing === 'new' ? t('Nouvelle formation') : t('Modifier la formation')}</CardTitle>
                            {fromNeed && (
                                <CardDescription>
                                    {t('Besoin de :name : :needs', {
                                        name: fromNeed.name,
                                        needs: fromNeed.needs,
                                    })}
                                </CardDescription>
                            )}
                        </CardHeader>
                        <CardContent>
                            <TrainingForm
                                key={editing === 'new' ? `new-${fromNeed?.id ?? ''}` : editing.id}
                                training={editing === 'new' ? null : editing}
                                need={fromNeed}
                                year={year}
                                skills={skills}
                                onDone={close}
                            />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Formations')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {trainings.length === 0 ? (
                            <EmptyState
                                icon={GraduationCap}
                                title={t('Aucune formation prévue en :year', { year })}
                                description={t('Ajoutez une formation, ou partez d’un besoin exprimé en entretien annuel ci-dessous.')}
                            />
                        ) : (
                            <ul className="divide-y">
                                {trainings.map((training) => (
                                    <TrainingRow
                                        key={training.id}
                                        training={training}
                                        canEdit={can.manage_hr}
                                        onEdit={() => {
                                            setFromNeed(null);
                                            setEditing(training);
                                            window.scrollTo({ top: 0, behavior: 'smooth' });
                                        }}
                                    />
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Besoins exprimés en entretien annuel')}</CardTitle>
                        <CardDescription>
                            {t('Entretiens :from et :to, une fois la partie du responsable remplie.', { from: year - 1, to: year })}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {needs.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Aucun besoin de formation dans ces entretiens.')}</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {needs.map((need) => (
                                    <li key={need.id} className="flex flex-col gap-2 py-3 md:flex-row md:items-start md:justify-between">
                                        <div className="min-w-0">
                                            <Link href={`/admin/users/${need.user_id}`} className="font-medium hover:underline">
                                                {need.name}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {need.job_title && ` · ${need.job_title}`} · {t('entretien :year', { year: need.review_year })}
                                            </span>
                                            <p className="whitespace-pre-line">{need.needs}</p>
                                        </div>
                                        {can.manage_hr ? (
                                            <div className="flex shrink-0 flex-wrap gap-2">
                                                <select
                                                    aria-label={t('Formation répondant au besoin de :name', { name: need.name })}
                                                    className={`${selectClass} max-w-64`}
                                                    value={need.training_id ?? ''}
                                                    onChange={(event) =>
                                                        router.put(
                                                            `/admin/reviews/${need.id}/formation`,
                                                            { training_id: event.target.value || null },
                                                            { preserveScroll: true, onError: toastErrors },
                                                        )
                                                    }
                                                >
                                                    <option value="">{t('Pas encore prévue')}</option>
                                                    {need.training_id && !trainings.some((training) => training.id === need.training_id) && (
                                                        <option value={need.training_id}>{need.training}</option>
                                                    )}
                                                    {trainings.map((training) => (
                                                        <option key={training.id} value={training.id}>
                                                            {training.title}
                                                        </option>
                                                    ))}
                                                </select>
                                                {!need.training_id && (
                                                    <Button variant="outline" size="sm" className="h-9" onClick={() => planFor(need)}>
                                                        <Plus className="me-1 h-4 w-4" /> {t('Créer la formation')}
                                                    </Button>
                                                )}
                                            </div>
                                        ) : (
                                            <Badge variant={need.training ? 'outline' : 'secondary'}>{need.training ?? t('Pas encore prévue')}</Badge>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Tile({ label, value, note }: { label: string; value: string; note?: string }) {
    return (
        <div className="rounded-lg border p-4">
            <dt className="text-muted-foreground text-sm">{label}</dt>
            <dd className="mt-1 text-xl font-semibold tabular-nums">{value}</dd>
            {note && <dd className="text-muted-foreground text-xs">{note}</dd>}
        </div>
    );
}

function TrainingRow({ training, canEdit, onEdit }: { training: Training; canEdit: boolean; onEdit: () => void }) {
    const [adding, setAdding] = useState(false);
    const remove = async () => {
        const ok = await confirmAction({
            title: t('Retirer « :title » du plan ?', { title: training.title }),
            description: t('Ses sessions prévues seront supprimées. Les besoins liés redeviennent « pas encore prévue ».'),
            confirmLabel: t('Retirer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/formations/${training.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <li className="space-y-3 py-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p className="font-semibold">{training.title}</p>
                    <p className="text-muted-foreground text-sm">
                        {training.provider ?? t('Formation interne')} · {t('budget :amount', { amount: formatMoney(training.budget) })}
                        {training.skill && ` · ${t('compétence : :name', { name: training.skill })}`}
                    </p>
                    {training.objective && <p className="mt-1 text-sm whitespace-pre-line">{training.objective}</p>}
                    {training.needs.length > 0 && (
                        <p className="text-muted-foreground mt-1 text-xs">{t('Demandée pour : :names', { names: training.needs.join(', ') })}</p>
                    )}
                </div>
                {canEdit && (
                    <div className="flex gap-1">
                        <Button variant="outline" size="sm" onClick={() => setAdding(!adding)} aria-expanded={adding}>
                            <CalendarPlus className="me-1 h-4 w-4" /> {t('Session')}
                        </Button>
                        <Button variant="ghost" size="icon" aria-label={t('Modifier')} onClick={onEdit}>
                            <Pencil className="h-4 w-4" />
                        </Button>
                        <Button variant="ghost" size="icon" aria-label={t('Retirer')} onClick={remove}>
                            <Trash2 className="h-4 w-4" />
                        </Button>
                    </div>
                )}
            </div>
            {adding && <SessionForm trainingId={training.id} session={null} onDone={() => setAdding(false)} />}
            {training.sessions.length > 0 && (
                <ul className="space-y-1 text-sm">
                    {training.sessions.map((session) => (
                        <li key={session.id}>
                            <Link
                                href={`/admin/formations/sessions/${session.id}`}
                                className="hover:bg-muted flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2"
                            >
                                <span>
                                    <span className="font-medium">
                                        {formatDate(session.starts_on)}
                                        {session.ends_on !== session.starts_on && ` → ${formatDate(session.ends_on)}`}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · {t(':count h', { count: session.hours })} ·{' '}
                                        {session.status === 'done'
                                            ? t(':present présents sur :total', { present: session.present_count, total: session.participants_count })
                                            : t(':count inscrits', { count: session.participants_count })}{' '}
                                        · {formatMoney(session.cost)}
                                    </span>
                                </span>
                                <span className="flex gap-2">
                                    {session.refund_status !== 'none' && (
                                        <Badge variant={session.refund_late ? 'destructive' : 'outline'}>
                                            {t('OFPPT : :status', { status: t(session.refund_label) })}
                                        </Badge>
                                    )}
                                    <Badge variant="secondary">{t(session.status_label)}</Badge>
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </li>
    );
}

function TrainingForm({
    training,
    need,
    year,
    skills,
    onDone,
}: {
    training: Training | null;
    need: Need | null;
    year: number;
    skills: SkillOption[];
    onDone: () => void;
}) {
    const form = useForm({
        year: String(training?.year ?? year),
        title: training?.title ?? '',
        objective: training?.objective ?? '',
        provider: training?.provider ?? '',
        skill_id: training?.skill_id ? String(training.skill_id) : '',
        budget: String(training?.budget ?? 0),
        review_id: need?.id ?? null,
    });
    const { data, setData, errors, processing } = form;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (training) form.put(`/admin/formations/${training.id}`, options);
        else form.post('/admin/formations', options);
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
            <Field id="title" label={t('Intitulé')} error={errors.title} className="sm:col-span-2">
                <Input id="title" value={data.title} onChange={(e) => setData('title', e.target.value)} maxLength={150} required />
            </Field>
            <Field id="provider" label={t('Organisme (vide : formation interne)')} error={errors.provider}>
                <Input id="provider" value={data.provider} onChange={(e) => setData('provider', e.target.value)} maxLength={150} />
            </Field>
            <Field id="skill" label={t('Compétence développée')} error={errors.skill_id}>
                <select id="skill" className={`${selectClass} w-full`} value={data.skill_id} onChange={(e) => setData('skill_id', e.target.value)}>
                    <option value="">{t('Aucune')}</option>
                    {skills.map((skill) => (
                        <option key={skill.id} value={skill.id}>
                            {skill.name}
                        </option>
                    ))}
                </select>
            </Field>
            <Field id="budget" label={t('Budget (DH)')} error={errors.budget}>
                <Input
                    id="budget"
                    type="number"
                    min={0}
                    step="0.01"
                    value={data.budget}
                    onChange={(e) => setData('budget', e.target.value)}
                    required
                />
            </Field>
            <Field id="year" label={t('Année du plan')} error={errors.year}>
                <Input id="year" type="number" value={data.year} onChange={(e) => setData('year', e.target.value)} required />
            </Field>
            <Field id="objective" label={t('Objectif')} error={errors.objective} className="sm:col-span-2">
                <Textarea id="objective" rows={2} value={data.objective} onChange={(e) => setData('objective', e.target.value)} />
            </Field>
            <div className="flex justify-end gap-2 sm:col-span-2">
                <Button type="button" variant="outline" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
                <Button type="submit" disabled={processing}>
                    {t('Enregistrer')}
                </Button>
            </div>
        </form>
    );
}
