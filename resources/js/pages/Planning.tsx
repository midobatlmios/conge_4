import { hours } from '@/components/attendance/attendance';
import EmptyState from '@/components/empty-state';
import { selectClass } from '@/components/form-field';
import ChangeDayDialog from '@/components/planning/ChangeDayDialog';
import DayCell from '@/components/planning/DayCell';
import {
    addDays,
    cellText,
    dayAndMonth,
    longDay,
    PlanningCell,
    shiftClass,
    ShiftInfo,
    shiftName,
    today,
    weekday,
    WorkShift,
} from '@/components/planning/planning';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, FileDown, Settings2, TriangleAlert, Users } from 'lucide-react';
import { useState } from 'react';

type Row = {
    id: number;
    name: string;
    job_title: string | null;
    mine: boolean;
    can_change: boolean;
    days: PlanningCell[];
    /** Planned in the week, leave taken off. */
    minutes: number;
    /** At least one day off in the week. */
    rest: boolean;
};
type Count = ShiftInfo & { days: number[] };
type Group = { id: number | null; name: string | null; people: Row[]; counts: Count[] };
type Option = { id: number; name: string };

interface PlanningProps {
    /** Monday of the week, YYYY-MM-DD. */
    week: string;
    days: { date: string; holiday: string | null }[];
    groups: Group[];
    /** The reader's own next two weeks. */
    mine: PlanningCell[];
    filters: { team: string | null; department: number | null };
    /** Filters, for those who see everyone. */
    teams: Option[];
    departments: Option[];
    /** Hours to choose from when changing a day. */
    shifts: WorkShift[];
    can_change: boolean;
    /** Managers change no day before this one; null: no limit (HR). */
    changes_from: string | null;
}

/** Legal week, in minutes (loi 65-99, art. 184). */
const NORMAL_WEEK = 44 * 60;

export default function Planning({ week, days, groups, mine, filters, teams, departments, shifts, can_change, changes_from }: PlanningProps) {
    const can = usePermissions();
    const [editing, setEditing] = useState<{ person: Row; cell: PlanningCell } | null>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Planning'), href: '/planning' },
    ];
    const query = (changes: Partial<{ semaine: string; equipe: string; departement: string }>) => {
        const all = { semaine: week, equipe: filters.team ?? '', departement: filters.department ? String(filters.department) : '', ...changes };
        return Object.fromEntries(Object.entries(all).filter(([, value]) => value));
    };
    const visit = (changes: Parameters<typeof query>[0]) => router.get('/planning', query(changes), { preserveScroll: true, preserveState: true });
    const now = today();
    const title = t('Semaine du :from au :to', { from: dayAndMonth(week), to: dayAndMonth(addDays(week, 6)) });
    // Someone in HR with the company's usual hours has nothing to learn from their own days.
    const showMine = !can.view_hr || mine.some((cell) => !cell.usual);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Planning')} />
            <div className="mx-auto w-full max-w-7xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="text-2xl font-bold">{t('Planning')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {can_change
                                ? t('Qui travaille quand. Cliquez sur un jour pour le changer : l’employé est prévenu.')
                                : t('Vos jours de travail et ceux de vos collègues.')}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {can.view_hr && (
                            <Button variant="outline" asChild>
                                <Link href="/admin/horaires">
                                    <Settings2 className="me-2 h-4 w-4" /> {t('Horaires et équipes')}
                                </Link>
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <a href={`/planning/pdf?${new URLSearchParams(query({}))}`} target="_blank" rel="noreferrer">
                                <FileDown className="me-2 h-4 w-4" /> {t('PDF à afficher')}
                            </a>
                        </Button>
                    </div>
                </div>

                {showMine && <MyDays days={mine} />}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label={t('Semaine précédente')}
                            onClick={() => visit({ semaine: addDays(week, -7) })}
                        >
                            <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                        </Button>
                        <h2 className="min-w-52 text-center font-medium">{title}</h2>
                        <Button variant="outline" size="icon" aria-label={t('Semaine suivante')} onClick={() => visit({ semaine: addDays(week, 7) })}>
                            <ChevronRight className="h-4 w-4 rtl:rotate-180" />
                        </Button>
                        <Button variant="ghost" onClick={() => visit({ semaine: now })}>
                            {t('Cette semaine')}
                        </Button>
                    </div>
                    {(teams.length > 0 || departments.length > 0) && (
                        <div className="flex flex-wrap gap-2">
                            {teams.length > 0 && (
                                <select
                                    className={cn(selectClass, 'w-auto')}
                                    aria-label={t('Équipe')}
                                    value={filters.team ?? ''}
                                    onChange={(event) => visit({ equipe: event.target.value })}
                                >
                                    <option value="">{t('Toutes les équipes')}</option>
                                    {teams.map((team) => (
                                        <option key={team.id} value={team.id}>
                                            {team.name}
                                        </option>
                                    ))}
                                    <option value="aucune">{t('Sans équipe')}</option>
                                </select>
                            )}
                            {departments.length > 0 && (
                                <select
                                    className={cn(selectClass, 'w-auto')}
                                    aria-label={t('Département')}
                                    value={filters.department ?? ''}
                                    onChange={(event) => visit({ departement: event.target.value })}
                                >
                                    <option value="">{t('Tous les départements')}</option>
                                    {departments.map((department) => (
                                        <option key={department.id} value={department.id}>
                                            {department.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </div>
                    )}
                </div>

                {groups.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title={t('Personne à afficher')}
                        description={t('Choisissez une autre équipe ou un autre département.')}
                    />
                ) : (
                    <div className="overflow-x-auto rounded-md border" tabIndex={0} role="region" aria-label={title}>
                        <table className="w-full border-collapse text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th scope="col" className="bg-background sticky start-0 z-10 min-w-36 px-3 py-2 text-start font-medium">
                                        {t('Employé')}
                                    </th>
                                    {days.map((day) => (
                                        <th
                                            key={day.date}
                                            scope="col"
                                            className={`min-w-24 px-1 py-2 text-center font-normal ${day.date === now ? 'text-primary font-bold' : ''} ${day.holiday ? 'bg-muted' : ''}`}
                                        >
                                            <span className="block text-xs capitalize">{weekday(day.date)}</span>
                                            {dayAndMonth(day.date)}
                                            {day.holiday && <span className="text-muted-foreground block text-xs font-normal">{t(day.holiday)}</span>}
                                        </th>
                                    ))}
                                    <th scope="col" className="min-w-20 px-3 py-2 text-end font-medium">
                                        {t('Heures')}
                                    </th>
                                </tr>
                            </thead>
                            {groups.map((group) => (
                                <tbody key={group.id ?? 'none'} className="border-b last:border-b-0">
                                    {(groups.length > 1 || group.name) && (
                                        <tr className="bg-muted/60">
                                            <th scope="rowgroup" colSpan={9} className="px-3 py-1.5 text-start text-xs font-semibold">
                                                {group.name ?? t('Sans équipe')}
                                            </th>
                                        </tr>
                                    )}
                                    {group.people.map((person) => (
                                        <tr key={person.id} className="border-t">
                                            <th scope="row" className="bg-background sticky start-0 z-10 px-3 py-1.5 text-start font-normal">
                                                <span className="block max-w-44 truncate font-medium">
                                                    {person.name}
                                                    {person.mine && <span className="text-muted-foreground font-normal"> · {t('vous')}</span>}
                                                </span>
                                                {person.job_title && (
                                                    <span className="text-muted-foreground block max-w-44 truncate text-xs">{person.job_title}</span>
                                                )}
                                            </th>
                                            {person.days.map((cell) => {
                                                const editable =
                                                    person.can_change &&
                                                    cell.employed &&
                                                    cell.away === null &&
                                                    (changes_from === null || cell.date >= changes_from);
                                                return (
                                                    <td key={cell.date} className="p-0.5 text-center align-middle">
                                                        {editable ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => setEditing({ person, cell })}
                                                                aria-label={t('Changer :name, :day : :planned', {
                                                                    name: person.name,
                                                                    day: longDay(cell.date),
                                                                    planned: cellText(cell),
                                                                })}
                                                                className={`hover:ring-ring focus-visible:ring-ring min-h-11 w-full rounded-md p-0.5 outline-none hover:ring-1 focus-visible:ring-2 ${cell.change ? 'ring-foreground/40 ring-1' : ''}`}
                                                            >
                                                                <DayCell cell={cell} />
                                                            </button>
                                                        ) : (
                                                            <div className={`rounded-md p-0.5 ${cell.change ? 'ring-foreground/40 ring-1' : ''}`}>
                                                                <DayCell cell={cell} />
                                                            </div>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                            <td className="px-3 py-1.5 text-end text-xs tabular-nums">
                                                <span
                                                    className={person.minutes > NORMAL_WEEK ? 'font-semibold text-amber-800 dark:text-amber-300' : ''}
                                                >
                                                    {hours(person.minutes)}
                                                </span>
                                                {!person.rest && (
                                                    <span className="flex items-center justify-end gap-1 text-amber-800 dark:text-amber-300">
                                                        <TriangleAlert className="h-3 w-3 shrink-0" aria-hidden="true" />
                                                        {t('sans repos')}
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                    {group.id !== null &&
                                        group.counts.map((count) => (
                                            <tr key={`${count.name} ${count.hours}`} className="text-muted-foreground border-t text-xs">
                                                <th scope="row" className="bg-background sticky start-0 z-10 px-3 py-1 text-start font-normal">
                                                    <span className="flex items-center gap-1.5">
                                                        <span
                                                            className={`inline-block h-2.5 w-2.5 shrink-0 rounded-full border ${shiftClass(count.color)}`}
                                                            aria-hidden="true"
                                                        />
                                                        {t('Présents : :shift', { shift: shiftName(count) })}
                                                    </span>
                                                </th>
                                                {count.days.map((people, i) => (
                                                    <td key={days[i].date} className="py-1 text-center tabular-nums">
                                                        {people || '–'}
                                                    </td>
                                                ))}
                                                <td />
                                            </tr>
                                        ))}
                                </tbody>
                            ))}
                        </table>
                    </div>
                )}
                <p className="text-muted-foreground text-xs">
                    {t(
                        'Un jour encadré a été changé pour cette personne. « Heures » : prévues dans la semaine, congés déduits ; la durée normale est de 44 h.',
                    )}
                </p>
            </div>
            {editing && (
                <ChangeDayDialog
                    key={`${editing.person.id} ${editing.cell.date}`}
                    person={editing.person}
                    cell={editing.cell}
                    shifts={shifts}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

/** The reader's next two weeks: a list on a phone, two rows of days on a larger screen. */
function MyDays({ days }: { days: PlanningCell[] }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Mes prochains jours')}</CardTitle>
            </CardHeader>
            <CardContent>
                <ol className="grid gap-2 sm:grid-cols-4 lg:grid-cols-7">
                    {days.map((cell, i) => (
                        <li
                            key={cell.date}
                            className={`flex items-center justify-between gap-2 rounded-md border px-3 py-2 sm:flex-col sm:items-stretch sm:text-center ${i === 0 ? 'border-primary' : ''}`}
                        >
                            <span className="text-sm">
                                <span className="capitalize">{weekday(cell.date)}</span> {dayAndMonth(cell.date)}
                                {i === 0 && <span className="text-muted-foreground"> · {t("aujourd'hui")}</span>}
                            </span>
                            <span className="text-end sm:text-center">
                                <DayCell cell={cell} />
                                {cell.change?.reason && <span className="text-muted-foreground mt-0.5 block text-xs">{cell.change.reason}</span>}
                            </span>
                        </li>
                    ))}
                </ol>
            </CardContent>
        </Card>
    );
}
