import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { DueText } from '@/components/discipline/discipline';
import { formatDate } from '@/components/employees/personal-data';
import AccidentForm from '@/components/health/AccidentForm';
import { DueVisit, MedicalVisit, WorkAccident } from '@/components/health/health';
import VisitForm from '@/components/health/VisitForm';
import HrFiles from '@/components/hr-files/HrFiles';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Option = { value: string; label: string };

interface HealthProps {
    /** Visits due within 30 days or late. */
    due: DueVisit[];
    /** Hired long ago, no visit on record. */
    unknown: { user_id: number; name: string }[];
    visits: MedicalVisit[];
    accidents: WorkAccident[];
    people: { id: number; name: string }[];
    visitKinds: Option[];
    results: Option[];
    accidentKinds: Option[];
    /** From an employee's file: only their visits and accidents. */
    employee: number | null;
}

/** « Santé au travail »: medical visits due, booked and done; accidents and their declarations. */
export default function OccupationalHealth(props: HealthProps) {
    const { due, unknown, people, visitKinds, results, accidentKinds, employee } = props;
    const [visitForm, setVisitForm] = useState<{ user_id: number | null; kind?: string } | null>(null);
    const [accidentForm, setAccidentForm] = useState(false);
    const mine = <T extends { user_id: number }>(rows: T[]) => (employee ? rows.filter((row) => row.user_id === employee) : rows);
    const visits = mine(props.visits);
    const accidents = mine(props.accidents);
    const name = people.find((person) => person.id === employee)?.name;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Santé au travail'), href: '/admin/sante-travail' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Santé au travail')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Santé au travail')}</h1>
                    <p className="text-muted-foreground mt-1 max-w-3xl text-sm">
                        {t(
                            'Visites médicales (article 327 du Code du travail) et accidents du travail. Visible par RH et l’Administrateur seulement ; notez l’aptitude, jamais un diagnostic.',
                        )}
                    </p>
                    {employee && (
                        <p className="mt-2 text-sm">
                            {t('Affichage limité à :name.', { name: name ?? '' })}{' '}
                            <Link href="/admin/sante-travail" className="underline">
                                {t('Tout afficher')}
                            </Link>
                        </p>
                    )}
                </div>

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle className="flex items-center gap-2">
                                {t('Accidents du travail et de trajet')} <Badge variant="secondary">{accidents.length}</Badge>
                            </CardTitle>
                            <CardDescription className="max-w-2xl">
                                {t(
                                    'Loi 18-12 : l’employé vous informe sous 48 heures ; vous déclarez à l’assureur dans les 5 jours, puis informez la direction régionale de l’emploi dans les 5 jours suivants. Délais à confirmer avec votre assureur.',
                                )}
                            </CardDescription>
                        </div>
                        {!accidentForm && (
                            <Button variant="outline" size="sm" onClick={() => setAccidentForm(true)}>
                                <Plus className="me-2 h-4 w-4" /> {t('Enregistrer un accident')}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {accidentForm && (
                            <div className="rounded-md border p-4">
                                <AccidentForm
                                    accident={null}
                                    employee={employee}
                                    people={people}
                                    kinds={accidentKinds}
                                    onDone={() => setAccidentForm(false)}
                                />
                            </div>
                        )}
                        {accidents.length === 0 && <p className="text-muted-foreground text-sm">{t('Aucun accident enregistré.')}</p>}
                        {accidents.map((accident) => (
                            <Accident key={accident.id} accident={accident} people={people} kinds={accidentKinds} />
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle className="flex items-center gap-2">
                                {t('Visites à prévoir')} <Badge variant="secondary">{mine(due).length}</Badge>
                            </CardTitle>
                            <CardDescription className="max-w-2xl">
                                {t(
                                    'En retard ou dans les 30 jours : avant la fin de la période d’essai, tous les 12 mois (6 mois avant 18 ans), et après un accident ou plus de 3 semaines de maladie.',
                                )}
                            </CardDescription>
                        </div>
                        {!visitForm && (
                            <Button variant="outline" size="sm" onClick={() => setVisitForm({ user_id: employee })}>
                                <Plus className="me-2 h-4 w-4" /> {t('Ajouter une visite')}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {visitForm && (
                            <div className="rounded-md border p-4">
                                <VisitForm
                                    key={`${visitForm.user_id}-${visitForm.kind}`}
                                    visit={null}
                                    initial={visitForm}
                                    people={people}
                                    kinds={visitKinds}
                                    results={results}
                                    onDone={() => setVisitForm(null)}
                                />
                            </div>
                        )}
                        {mine(due).length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Aucune visite à prévoir.')}</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {mine(due).map((visit) => (
                                    <li key={visit.user_id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                        <span className="min-w-0 flex-1 basis-56">
                                            <Link href={`/admin/users/${visit.user_id}`} className="font-medium hover:underline">
                                                {visit.name}
                                            </Link>{' '}
                                            <span className="text-muted-foreground">· {t(visit.kind_label)}</span>
                                        </span>
                                        <span className="text-xs">
                                            <DueText {...visit} />
                                        </span>
                                        {visit.planned_on ? (
                                            <Badge variant="outline">{t('Rendez-vous le :date', { date: formatDate(visit.planned_on) })}</Badge>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setVisitForm({ user_id: visit.user_id, kind: visit.kind })}
                                            >
                                                {t('Planifier')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {mine(unknown).length > 0 && (
                            <details className="text-sm">
                                <summary className="cursor-pointer font-medium">
                                    {t('Sans visite enregistrée (:count)', { count: mine(unknown).length })}
                                </summary>
                                <p className="text-muted-foreground mt-2">
                                    {t('Embauchés depuis plus d’un an : saisissez leur dernière visite pour que la suivante soit calculée.')}
                                </p>
                                <ul className="mt-2 flex flex-wrap gap-2">
                                    {mine(unknown).map((person) => (
                                        <li key={person.user_id}>
                                            <Button variant="outline" size="sm" onClick={() => setVisitForm({ user_id: person.user_id })}>
                                                {person.name}
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Rendez-vous et visites faites')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {visits.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Aucune visite enregistrée.')}</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {visits.map((visit) => (
                                    <Visit key={visit.id} visit={visit} people={people} kinds={visitKinds} results={results} />
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Visit({ visit, people, kinds, results }: { visit: MedicalVisit; people: HealthProps['people']; kinds: Option[]; results: Option[] }) {
    const [editing, setEditing] = useState(false);
    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer cette visite ?'),
            description: `${visit.name} · ${t(visit.kind_label)}`,
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/visites-medicales/${visit.id}`, { preserveScroll: true, onError: toastErrors });
    };

    if (editing) {
        return (
            <li className="py-3">
                <p className="mb-3 font-medium">{visit.name}</p>
                <VisitForm visit={visit} people={people} kinds={kinds} results={results} onDone={() => setEditing(false)} />
            </li>
        );
    }

    return (
        <li className="space-y-2 py-3">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                <div className="min-w-0 flex-1 basis-56">
                    <p className="font-medium">
                        {visit.name} <span className="text-muted-foreground font-normal">· {t(visit.kind_label)}</span>
                    </p>
                    <p className="text-muted-foreground text-xs">
                        {[
                            visit.done_on
                                ? t('Faite le :date', { date: formatDate(visit.done_on) })
                                : t('Rendez-vous le :date', { date: formatDate(visit.planned_on) }),
                            visit.doctor,
                            visit.next_due_on && t('prochaine le :date', { date: formatDate(visit.next_due_on) }),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    {visit.restrictions && <p className="mt-1 text-xs">{visit.restrictions}</p>}
                </div>
                {visit.result_label ? (
                    <Badge
                        variant="outline"
                        className={
                            visit.result === 'apte'
                                ? 'border-green-600 text-green-700 dark:text-green-400'
                                : 'border-orange-600 text-orange-700 dark:text-orange-400'
                        }
                    >
                        {t(visit.result_label)}
                    </Badge>
                ) : (
                    <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                        {t('Saisir le résultat')}
                    </Button>
                )}
                <span className="flex gap-1">
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={t('Modifier la visite de :name', { name: visit.name })}
                        onClick={() => setEditing(true)}
                    >
                        <Pencil className="h-4 w-4" />
                    </Button>
                    <Button variant="ghost" size="icon" aria-label={t('Supprimer la visite de :name', { name: visit.name })} onClick={remove}>
                        <Trash2 className="h-4 w-4" />
                    </Button>
                </span>
            </div>
            {visit.done_on && (
                <HrFiles files={visit.files} uploadUrl={`/admin/visites-medicales/${visit.id}/fichiers`} hint={t('Joindre la fiche d’aptitude')} />
            )}
        </li>
    );
}

function Accident({ accident, people, kinds }: { accident: WorkAccident; people: HealthProps['people']; kinds: Option[] }) {
    const [editing, setEditing] = useState(false);
    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer cet accident ?'),
            description: t('À utiliser pour une erreur de saisie : l’accident et ses fichiers sont effacés.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/accidents-travail/${accident.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <section className="space-y-3 rounded-md border p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="font-semibold">
                        <Link href={`/admin/users/${accident.user_id}`} className="hover:underline">
                            {accident.name}
                        </Link>{' '}
                        · {t(accident.kind_label)}
                    </h3>
                    <p className="text-muted-foreground text-xs">
                        {formatDate(accident.occurred_at.slice(0, 10))} {accident.occurred_at.slice(11)} · {accident.place}
                        {accident.stop_from &&
                            ` · ${
                                accident.stop_to
                                    ? t('arrêt du :from au :to', { from: formatDate(accident.stop_from), to: formatDate(accident.stop_to) })
                                    : t('en arrêt depuis le :from', { from: formatDate(accident.stop_from) })
                            }`}
                        {accident.healed_on && ` · ${t('guéri ou consolidé le :date', { date: formatDate(accident.healed_on) })}`}
                    </p>
                </div>
                {!editing && (
                    <span className="flex gap-1">
                        <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                            <Pencil className="me-2 h-4 w-4" /> {t('Mettre à jour')}
                        </Button>
                        <Button variant="ghost" size="icon" aria-label={t('Supprimer l’accident de :name', { name: accident.name })} onClick={remove}>
                            <Trash2 className="h-4 w-4" />
                        </Button>
                    </span>
                )}
            </div>
            {editing ? (
                <AccidentForm accident={accident} people={people} kinds={kinds} onDone={() => setEditing(false)} />
            ) : (
                <>
                    <p className="whitespace-pre-line">{accident.circumstances}</p>
                    {accident.reported_late && (
                        <p className="text-orange-700 dark:text-orange-400">
                            {t('L’employeur a été informé le :date, plus de 48 heures après l’accident.', { date: formatDate(accident.reported_on) })}
                        </p>
                    )}
                    <ul className="space-y-1">
                        {accident.steps.map((step) => (
                            <li key={step.key} className="flex flex-wrap items-center gap-2">
                                {step.done_on ? (
                                    <Check className="h-4 w-4 text-green-700 dark:text-green-400" aria-hidden="true" />
                                ) : (
                                    <span className="border-input inline-block h-4 w-4 rounded-full border" aria-hidden="true" />
                                )}
                                {t(step.label)}
                                <span className="text-xs">
                                    {step.done_on ? (
                                        <span className={step.late ? 'text-orange-700 dark:text-orange-400' : 'text-muted-foreground'}>
                                            {step.late
                                                ? t('faite le :date, hors délai', { date: formatDate(step.done_on) })
                                                : t('faite le :date', { date: formatDate(step.done_on) })}
                                        </span>
                                    ) : step.due_on ? (
                                        <DueText due_on={step.due_on} overdue={step.overdue} />
                                    ) : (
                                        <span className="text-muted-foreground">
                                            {step.key === 'certificate' ? t('dès sa réception') : t('après la déclaration à l’assureur')}
                                        </span>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <HrFiles
                        files={accident.files}
                        uploadUrl={`/admin/accidents-travail/${accident.id}/fichiers`}
                        hint={t('Joindre un certificat ou un accusé de réception')}
                    />
                </>
            )}
        </section>
    );
}
