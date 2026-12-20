import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import EmptyState from '@/components/empty-state';
import ChecklistTasks from '@/components/lifecycle/ChecklistView';
import { Checklist, DepartureSummary, Option, TemplateItem } from '@/components/lifecycle/lifecycle';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ClipboardList, LogOut, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';

interface LifecycleProps {
    checklists: Checklist[];
    departures: DepartureSummary[];
    template: Record<'arrivee' | 'depart', TemplateItem[]>;
    kinds: Option[];
    owners: Option[];
    people: { id: number; name: string }[];
}

/** « Arrivées et départs »: open checklists, recent and upcoming departures, the company's template. */
export default function Lifecycle({ checklists, departures, template, kinds, owners, people }: LifecycleProps) {
    const can = usePermissions();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Arrivées et départs'), href: '/admin/arrivees-departs' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Arrivées et départs')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Arrivées et départs')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t(
                            "Listes d'accueil et de départ en cours, et départs des 60 derniers jours et à venir. Une liste se crée depuis la fiche de l'employé.",
                        )}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <LogOut className="h-4 w-4" /> {t('Départs')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {departures.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Aucun départ récent ou à venir.')}</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {departures.map((departure) => (
                                    <li key={departure.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                        <div>
                                            <Link href={`/admin/users/${departure.user_id}`} className="font-medium hover:underline">
                                                {departure.name}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {t(departure.reason_label)} · {t('dernier jour')} {formatDate(departure.last_day)}
                                            </span>
                                        </div>
                                        <div className="flex gap-2">
                                            {departure.left && <Badge variant="secondary">{t('Parti')}</Badge>}
                                            <Badge variant={departure.locked ? 'outline' : 'secondary'}>
                                                {departure.locked ? t('Solde arrêté') : t('Solde à arrêter')}
                                            </Badge>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <ClipboardList className="h-4 w-4" /> {t('Listes en cours')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        {checklists.length === 0 ? (
                            <EmptyState
                                icon={ClipboardList}
                                title={t('Aucune liste en cours')}
                                description={t("Ouvrez la fiche d'un employé pour créer sa liste d'arrivée ou de départ.")}
                            />
                        ) : (
                            checklists.map((checklist) => (
                                <div key={checklist.id} className="space-y-1">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <h3 className="font-semibold">
                                            <Link href={`/admin/users/${checklist.user_id}`} className="hover:underline">
                                                {checklist.name}
                                            </Link>{' '}
                                            <span className="text-muted-foreground text-sm font-normal">
                                                · {t(checklist.kind_label)} · {t(checklist.reference_label)} {formatDate(checklist.reference_date)}
                                            </span>
                                        </h3>
                                        <span className="text-muted-foreground text-sm">
                                            {t(':done / :total faites', { done: checklist.done, total: checklist.total })}
                                            {checklist.late > 0 && ` · ${t(':count en retard', { count: checklist.late })}`}
                                        </span>
                                    </div>
                                    <ChecklistTasks tasks={checklist.tasks} />
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>

                {kinds.map((kind) => (
                    <TemplateCard
                        key={kind.value}
                        kind={kind}
                        items={template[kind.value as 'arrivee' | 'depart']}
                        owners={owners}
                        people={people}
                        canEdit={can.manage_hr}
                    />
                ))}
            </div>
        </AppLayout>
    );
}

function TemplateCard({
    kind,
    items,
    owners,
    people,
    canEdit,
}: {
    kind: Option;
    items: TemplateItem[];
    owners: Option[];
    people: { id: number; name: string }[];
    canEdit: boolean;
}) {
    const [editing, setEditing] = useState<TemplateItem | 'new' | null>(null);
    const reference = kind.value === 'arrivee' ? t("date d'embauche") : t('dernier jour');

    const remove = async (item: TemplateItem) => {
        const ok = await confirmAction({
            title: t('Retirer cette tâche du modèle ?'),
            description: t('Les listes déjà créées gardent leurs tâches.'),
            confirmLabel: t('Retirer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/checklist-template/${item.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('Modèle : :kind', { kind: t(kind.label) })}</CardTitle>
                    <CardDescription>
                        {t('Tâches copiées dans chaque nouvelle liste ; le délai compte à partir de la :reference.', { reference })}
                    </CardDescription>
                </div>
                {canEdit && editing === null && (
                    <Button variant="outline" size="sm" onClick={() => setEditing('new')}>
                        <Plus className="me-2 h-4 w-4" /> {t('Ajouter une tâche')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-3">
                {editing === 'new' && <TemplateForm kind={kind.value} item={null} owners={owners} people={people} onDone={() => setEditing(null)} />}
                <ul className="divide-y text-sm">
                    {items.map((item) =>
                        editing !== 'new' && editing?.id === item.id ? (
                            <li key={item.id} className="py-2">
                                <TemplateForm kind={kind.value} item={item} owners={owners} people={people} onDone={() => setEditing(null)} />
                            </li>
                        ) : (
                            <li key={item.id} className="flex items-center gap-3 py-2">
                                <span className="text-muted-foreground w-16 shrink-0 text-xs tabular-nums">{dueText(item.due_days)}</span>
                                <span className="flex-1">{item.title}</span>
                                <span className="text-muted-foreground text-xs">{t(item.owner_label)}</span>
                                {canEdit && (
                                    <span className="flex shrink-0 gap-1">
                                        <Button variant="ghost" size="icon" aria-label={t('Modifier')} onClick={() => setEditing(item)}>
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button variant="ghost" size="icon" aria-label={t('Retirer')} onClick={() => remove(item)}>
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </span>
                                )}
                            </li>
                        ),
                    )}
                </ul>
            </CardContent>
        </Card>
    );
}

/** "J-7", "J", "J+30": days from the reference date. */
function dueText(days: number): string {
    return days === 0 ? t('J') : days > 0 ? t('J+:days', { days }) : t('J-:days', { days: -days });
}

function TemplateForm({
    kind,
    item,
    owners,
    people,
    onDone,
}: {
    kind: string;
    item: TemplateItem | null;
    owners: Option[];
    people: { id: number; name: string }[];
    onDone: () => void;
}) {
    const form = useForm({
        kind,
        title: item?.title ?? '',
        owner: item?.owner ?? 'rh',
        owner_user_id: item?.owner_user_id ? String(item.owner_user_id) : '',
        due_days: String(item?.due_days ?? 0),
    });
    const { data, setData, errors, processing } = form;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (item) form.put(`/admin/checklist-template/${item.id}`, options);
        else form.post('/admin/checklist-template', options);
    };
    const firstError = errors.title ?? errors.owner ?? errors.owner_user_id ?? errors.due_days;

    return (
        <form onSubmit={submit} className="space-y-2 rounded-md border border-dashed p-3">
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    aria-label={t('Tâche')}
                    placeholder={t('Tâche')}
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                    className="min-w-56 flex-1"
                    required
                />
                <select
                    aria-label={t('Qui la fait')}
                    className={selectClass}
                    value={data.owner}
                    onChange={(e) => setData('owner', e.target.value as TemplateItem['owner'])}
                >
                    {owners.map((owner) => (
                        <option key={owner.value} value={owner.value}>
                            {t(owner.label)}
                        </option>
                    ))}
                </select>
                {data.owner === 'person' && (
                    <select
                        aria-label={t('Personne désignée')}
                        className={selectClass}
                        value={data.owner_user_id}
                        onChange={(e) => setData('owner_user_id', e.target.value)}
                        required
                    >
                        <option value="">{t('Choisir…')}</option>
                        {people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </select>
                )}
                <label className="flex items-center gap-1 text-sm">
                    {t('Délai (jours)')}
                    <Input
                        type="number"
                        min={-365}
                        max={365}
                        value={data.due_days}
                        onChange={(e) => setData('due_days', e.target.value)}
                        className="h-9 w-20"
                    />
                </label>
            </div>
            <p className="text-muted-foreground text-xs">{t('Délai négatif : avant la date de référence (ex. -7 = une semaine avant).')}</p>
            {firstError && <p className="text-sm text-red-700 dark:text-red-400">{firstError}</p>}
            <div className="flex justify-end gap-2">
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
