import { toastErrors } from '@/components/app-toaster';
import CyclesCard from '@/components/planning/CyclesCard';
import { ShiftColor, WEEKDAYS } from '@/components/planning/planning';
import { Cycle, Person, Shift, Stretch, Team, Usual } from '@/components/planning/schedules';
import ShiftsCard from '@/components/planning/ShiftsCard';
import TeamCard, { Timeline } from '@/components/planning/TeamCard';
import { AssignForm, TeamForm } from '@/components/planning/TeamForms';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t, translated } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, CalendarSync, Plus } from 'lucide-react';
import { useState } from 'react';

type ModelKey = '2x8' | '3x8' | 'continu';

interface WorkSchedulesProps {
    shifts: Shift[];
    cycles: Cycle[];
    teams: Team[];
    /** People in no team: how many, and the cycle they follow, if any. */
    everyone: { timeline: Stretch[]; people: number };
    usual: Usual;
    people: Person[];
    colors: ShiftColor[];
    models: { key: ModelKey; name: string; exists: boolean }[];
}

const MODEL_TEXTS: Record<ModelKey, string> = translated({
    '2x8': 'Deux équipes : une semaine le matin, une semaine l’après-midi.',
    '3x8': 'Trois équipes : une semaine le matin, une l’après-midi, une la nuit.',
    continu: 'Quatre équipes, jour et nuit, 7 jours sur 7 : 2 matins, 2 après-midi, 2 nuits, 2 repos.',
});

/** « Horaires et équipes »: the shifts, the cycles that repeat them and the teams that follow a cycle. Paie only reads. */
export default function WorkSchedules({ shifts, cycles, teams, everyone, usual, people, colors, models }: WorkSchedulesProps) {
    const can = usePermissions();
    const [addingTeam, setAddingTeam] = useState(false);
    const [assigning, setAssigning] = useState(false);
    const [busy, setBusy] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Horaires et équipes'), href: '/admin/horaires' },
    ];
    const available = models.filter((model) => !model.exists);
    const empty = shifts.length === 0 && cycles.length === 0 && teams.length === 0;
    const weekdays = WEEKDAYS();

    const start = (model: ModelKey) =>
        router.post(
            '/admin/cycles/modeles',
            { model },
            { preserveScroll: true, onError: toastErrors, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Horaires et équipes')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="text-2xl font-bold">{t('Horaires et équipes')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Pour les équipes qui n’ont pas les heures de bureau : un horaire donne les heures d’une journée, un cycle les répète, une équipe suit un cycle. Pointage, heures supplémentaires, congés et paie suivent alors les heures de chacun.',
                            )}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href="/planning">
                            <CalendarDays className="me-2 h-4 w-4" /> {t('Voir le planning')}
                        </Link>
                    </Button>
                </div>

                {can.manage_hr && available.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{empty ? t('Commencer avec un modèle') : t('Ajouter une rotation toute prête')}</CardTitle>
                            <CardDescription>
                                {t(
                                    'Un modèle crée les horaires, le cycle et ses équipes, encore vides. Rien ne change pour les employés tant que vous ne les ajoutez pas à une équipe.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 sm:grid-cols-3">
                            {available.map((model) => (
                                <div key={model.key} className="flex flex-col justify-between gap-3 rounded-md border p-4">
                                    <div>
                                        <p className="font-medium">{model.name}</p>
                                        <p className="text-muted-foreground mt-1 text-sm">{MODEL_TEXTS[model.key]}</p>
                                    </div>
                                    <Button size="sm" variant={empty ? 'default' : 'outline'} disabled={busy} onClick={() => start(model.key)}>
                                        {t('Utiliser :name', { name: model.name })}
                                    </Button>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <ShiftsCard shifts={shifts} colors={colors} canEdit={can.manage_hr} />
                <CyclesCard cycles={cycles} shifts={shifts} canEdit={can.manage_hr} />

                <section aria-labelledby="teams-title" className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <h2 id="teams-title" className="text-xl font-semibold">
                            {t('Équipes')}
                        </h2>
                        {can.manage_hr && (
                            <Button size="sm" onClick={() => setAddingTeam(!addingTeam)} aria-expanded={addingTeam}>
                                <Plus className="me-2 h-4 w-4" /> {t('Ajouter une équipe')}
                            </Button>
                        )}
                    </div>
                    {addingTeam && <TeamForm team={null} onDone={() => setAddingTeam(false)} />}
                    {teams.length === 0 && !addingTeam && (
                        <p className="text-muted-foreground text-sm">
                            {t('Aucune équipe. Une équipe peut être une seule personne : un gardien de nuit, un temps partiel.')}
                        </p>
                    )}
                    {teams.map((team) => (
                        <TeamCard key={team.id} team={team} teams={teams} people={people} cycles={cycles} shifts={shifts} canEdit={can.manage_hr} />
                    ))}

                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                            <div className="space-y-1.5">
                                <CardTitle>{t('Employés sans équipe (:count)', { count: everyone.people })}</CardTitle>
                                <CardDescription>
                                    {t('Horaire de l’entreprise : :hours, :days.', {
                                        hours: usual.hours,
                                        days: usual.days.map((day) => weekdays[day - 1]).join(', '),
                                    })}{' '}
                                    <Link href="/admin/attendance" className="underline">
                                        {t('Le changer dans Pointage')}
                                    </Link>
                                </CardDescription>
                            </div>
                            {can.manage_hr && cycles.length > 0 && (
                                <Button size="sm" variant="outline" onClick={() => setAssigning(!assigning)} aria-expanded={assigning}>
                                    <CalendarSync className="me-2 h-4 w-4" /> {t('Donner un cycle')}
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {assigning && <AssignForm teamId={null} cycles={cycles} shifts={shifts} onDone={() => setAssigning(false)} />}
                            <Timeline
                                stretches={everyone.timeline}
                                empty={t(
                                    'Pour des heures différentes pendant une période, le Ramadan par exemple, donnez-leur un cycle avec un dernier jour.',
                                )}
                                canEdit={can.manage_hr}
                            />
                        </CardContent>
                    </Card>
                </section>
            </div>
        </AppLayout>
    );
}
