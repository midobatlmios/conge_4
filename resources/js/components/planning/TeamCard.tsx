import { toastErrors } from '@/components/app-toaster';
import { confirmAction, promptValue } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { CalendarSync, Eye, Pencil, Trash2, UserMinus, UserPlus, X } from 'lucide-react';
import { useState } from 'react';
import { addDays, today } from './planning';
import { Cycle, Member, Person, Shift, Stretch, Team } from './schedules';
import { AssignForm, JoinForm, TeamForm } from './TeamForms';

type Props = { team: Team; teams: Team[]; people: Person[]; cycles: Cycle[]; shifts: Shift[]; canEdit: boolean };

/** One team: the cycle it follows and the people in it. */
export default function TeamCard({ team, teams, people, cycles, shifts, canEdit }: Props) {
    const [panel, setPanel] = useState<'join' | 'assign' | 'rename' | null>(null);
    const toggle = (wanted: typeof panel) => setPanel(panel === wanted ? null : wanted);
    const inTeam = new Set(team.members.filter((member) => member.ends_on === null).map((member) => member.user_id));

    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer :name ?', { name: team.name }),
            description: t('Possible seulement pour une équipe qui n’a pas encore travaillé.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/equipes/${team.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const leave = async (member: Member) => {
        const future = member.starts_on > today();
        const day = future
            ? (await confirmAction({
                  title: t('Retirer :name de l’équipe ?', { name: member.name }),
                  description: t('Son arrivée était prévue le :date.', { date: formatDate(member.starts_on) }),
                  confirmLabel: t('Retirer de l’équipe'),
              })) && addDays(member.starts_on, -1)
            : await promptValue({
                  title: t('Retirer :name de l’équipe ?', { name: member.name }),
                  description: t('Ensuite, ses heures sont celles des employés sans équipe.'),
                  label: t('Dernier jour dans l’équipe'),
                  type: 'date',
                  defaultValue: today(),
                  required: true,
                  confirmLabel: t('Retirer de l’équipe'),
              });
        if (day) {
            router.delete(`/admin/equipes/membres/${member.id}`, { data: { last_day: day }, preserveScroll: true, onError: toastErrors });
        }
    };

    return (
        <Card role="region" aria-labelledby={`team-${team.id}-title`}>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                <CardTitle id={`team-${team.id}-title`}>{team.name}</CardTitle>
                <div className="flex flex-wrap gap-2">
                    {team.members.length > 0 && (
                        <Button size="sm" variant="ghost" asChild>
                            <Link href={`/planning?equipe=${team.id}`}>
                                <Eye className="me-2 h-4 w-4" /> {t('Voir le planning')}
                            </Link>
                        </Button>
                    )}
                    {canEdit && (
                        <>
                            <Button size="sm" variant="outline" onClick={() => toggle('join')} aria-expanded={panel === 'join'}>
                                <UserPlus className="me-2 h-4 w-4" /> {t('Ajouter des employés')}
                            </Button>
                            <Button size="sm" variant="outline" onClick={() => toggle('assign')} aria-expanded={panel === 'assign'}>
                                <CalendarSync className="me-2 h-4 w-4" /> {t('Donner un cycle')}
                            </Button>
                            <Button
                                size="icon"
                                variant="ghost"
                                aria-label={t('Renommer :name', { name: team.name })}
                                aria-expanded={panel === 'rename'}
                                onClick={() => toggle('rename')}
                            >
                                <Pencil className="h-4 w-4" />
                            </Button>
                            <Button size="icon" variant="ghost" aria-label={t('Supprimer :name', { name: team.name })} onClick={remove}>
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        </>
                    )}
                </div>
            </CardHeader>
            <CardContent className="space-y-4">
                {panel === 'rename' && <TeamForm team={team} onDone={() => setPanel(null)} />}
                {panel === 'assign' && <AssignForm teamId={team.id} cycles={cycles} shifts={shifts} onDone={() => setPanel(null)} />}
                {panel === 'join' && (
                    <JoinForm team={team} teams={teams} people={people.filter((person) => !inTeam.has(person.id))} onDone={() => setPanel(null)} />
                )}
                <Timeline
                    stretches={team.timeline}
                    empty={t('Aucun cycle : cette équipe a les heures des employés sans équipe.')}
                    canEdit={canEdit}
                />
                {team.members.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('Personne dans cette équipe.')}</p>
                ) : (
                    <ul className="grid gap-x-6 text-sm sm:grid-cols-2">
                        {team.members.map((member) => (
                            <li key={member.id} className="flex items-center justify-between gap-2 border-b py-1.5">
                                <span>
                                    <Link href={`/admin/users/${member.user_id}`} className="font-medium hover:underline">
                                        {member.name}
                                    </Link>
                                    <span className="text-muted-foreground block text-xs">
                                        {[
                                            member.job_title,
                                            member.starts_on > today() && t('à partir du :date', { date: formatDate(member.starts_on) }),
                                            member.ends_on && t('jusqu’au :date', { date: formatDate(member.ends_on) }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                {canEdit && (
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        aria-label={t('Retirer :name de l’équipe', { name: member.name })}
                                        onClick={() => leave(member)}
                                    >
                                        <UserMinus className="h-4 w-4" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

/** The cycles followed from today: the current one, then those planned. */
export function Timeline({ stretches, empty, canEdit }: { stretches: Stretch[]; empty: string; canEdit: boolean }) {
    const stop = async (stretch: Stretch) => {
        const future = stretch.from > today();
        const day = future
            ? (await confirmAction({
                  title: t('Annuler ce cycle ?'),
                  description: t('« :name » devait commencer le :date.', { name: stretch.cycle, date: formatDate(stretch.from) }),
                  confirmLabel: t('Annuler ce cycle'),
                  cancelLabel: t('Fermer'),
              })) && addDays(stretch.from, -1)
            : await promptValue({
                  title: t('Arrêter « :name » ?', { name: stretch.cycle }),
                  description: t('Ensuite, les heures d’avant reprennent : l’ancien cycle s’il n’avait pas de fin, sinon l’horaire de l’entreprise.'),
                  label: t('Dernier jour avec ce cycle'),
                  type: 'date',
                  defaultValue: today(),
                  required: true,
                  confirmLabel: t('Arrêter'),
              });
        if (day) router.delete(`/admin/periodes/${stretch.period}`, { data: { last_day: day }, preserveScroll: true, onError: toastErrors });
    };

    if (stretches.length === 0) return <p className="text-muted-foreground text-sm">{empty}</p>;

    return (
        <ul className="space-y-1 text-sm">
            {stretches.map((stretch, i) => (
                <li key={`${stretch.period} ${stretch.from}`} className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{stretch.cycle}</span>
                    <span className="text-muted-foreground">
                        {[
                            stretch.from > today() ? t('à partir du :date', { date: formatDate(stretch.from) }) : t('en ce moment'),
                            stretch.to && t('jusqu’au :date', { date: formatDate(stretch.to) }),
                        ]
                            .filter(Boolean)
                            .join(', ')}
                    </span>
                    {/* A cycle that resumes after another one is already on the list: one button is enough. */}
                    {canEdit && !stretches.slice(0, i).some((other) => other.period === stretch.period) && (
                        <Button
                            size="icon"
                            variant="ghost"
                            className="h-7 w-7"
                            aria-label={t('Arrêter « :name »', { name: stretch.cycle })}
                            onClick={() => stop(stretch)}
                        >
                            <X className="h-4 w-4" />
                        </Button>
                    )}
                </li>
            ))}
        </ul>
    );
}
