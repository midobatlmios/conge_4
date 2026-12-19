import { toastErrors } from '@/components/app-toaster';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Cell = { total: number; accepted: number; pending: number; share: number | null };
type Group = { name: string; other: boolean; size: number; cells: Cell[]; peak: number | null; days_over: number };

type ForecastValue = {
    years: number;
    expected: number | null;
    low: number | null;
    high: number | null;
    actual: number | null;
    booked: number | null;
};
type ForecastMonth = { people: number; sick: ForecastValue; planned: ForecastValue };
type Forecast = {
    months: { month: string; past: boolean; current: boolean }[];
    min_years: number;
    groups: { name: string; total: boolean; months: ForecastMonth[] }[];
};
interface CoverageProps {
    coverage: { from: string; to: string; threshold: number; days: string[]; groups: Group[] };
    forecast: Forecast;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Couverture des équipes', href: '/admin/couverture' },
];

const parse = (iso: string) => new Date(`${iso}T00:00:00`);
const number = (value: number) => value.toLocaleString(intlLocale(), { maximumFractionDigits: 1 });
const groupName = (group: Group) => t(group.name);

/**
 * Colour step of a cell: one blue hue, light → dark as more people are away,
 * scaled to the threshold; dark mode uses its own steps (more away = lighter).
 * Days above the threshold also carry a "!", so colour is never the only cue.
 */
function step(share: number | null, threshold: number): string {
    if (share === null) return 'bg-transparent';
    if (share === 0) return 'bg-muted';
    if (share > threshold) return 'bg-[#1757ac] text-white dark:bg-[#cce3fd] dark:text-[#0e3d7e]';
    if (share > (threshold * 2) / 3) return 'bg-[#338ced] dark:bg-[#6aabf1]';
    if (share > threshold / 3) return 'bg-[#84b9f3] dark:bg-[#2370cd]';
    return 'bg-[#cce3fd] dark:bg-[#0f4a96]';
}

function cellLabel(group: Group, day: string, cell: Cell): string {
    const date = parse(day).toLocaleDateString(intlLocale(), { weekday: 'long', day: 'numeric', month: 'long' });
    if (cell.share === null) return `${groupName(group)}, ${date} : ${t('personne en poste')}`;
    return t(':group, :date : :away absent(s) sur :total (:share %), dont :pending en attente', {
        group: groupName(group),
        date,
        away: number(cell.accepted + cell.pending),
        total: cell.total,
        share: number(cell.share),
        pending: number(cell.pending),
    });
}

function ThresholdForm({ threshold }: { threshold: number }) {
    const { data, setData, put, processing, errors } = useForm({ coverage_threshold: threshold });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        put('/admin/couverture/seuil', { preserveScroll: true, onError: toastErrors });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
            <div className="space-y-1">
                <label htmlFor="coverage_threshold" className="text-sm font-medium">
                    {t('Seuil d’alerte (%)')}
                </label>
                <Input
                    id="coverage_threshold"
                    type="number"
                    min={5}
                    max={100}
                    className="w-28"
                    value={data.coverage_threshold}
                    onChange={(e) => setData('coverage_threshold', Number(e.target.value))}
                    aria-invalid={errors.coverage_threshold ? true : undefined}
                />
            </div>
            <Button type="submit" variant="outline" disabled={processing || data.coverage_threshold === threshold}>
                {t('Enregistrer')}
            </Button>
            {errors.coverage_threshold && <p className="w-full text-xs text-red-700 dark:text-red-400">{errors.coverage_threshold}</p>}
        </form>
    );
}

/** Where what happened falls against the forecast range: said in words, not only by colour. */
function verdict(value: ForecastValue): { label: string; className: string } | null {
    if (value.actual === null || value.low === null || value.high === null) return null;
    if (value.actual > value.high) return { label: t('▲ au-dessus'), className: 'text-orange-700 dark:text-orange-400' };
    if (value.actual < value.low) return { label: t('▼ en dessous'), className: 'text-muted-foreground' };
    return { label: t('✓ dans la fourchette'), className: 'text-muted-foreground' };
}

function ForecastTable({ forecast, kind, title }: { forecast: Forecast; kind: 'sick' | 'planned'; title: string }) {
    const monthLabel = (month: string) => parse(`${month}-01`).toLocaleDateString(intlLocale(), { month: 'short', year: 'numeric' });

    return (
        <div className="overflow-x-auto">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{title}</TableHead>
                        {forecast.months.map((m) => (
                            <TableHead key={m.month} className={`text-end ${m.current ? 'border-s' : ''}`}>
                                <span className="capitalize">{monthLabel(m.month)}</span>
                                <span className="text-muted-foreground block text-[11px] font-normal">
                                    {m.past ? t('terminé') : m.current ? t('en cours') : t('à venir')}
                                </span>
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {forecast.groups.map((group) => (
                        <TableRow key={group.name} className={group.total ? 'bg-muted/40 font-medium' : ''}>
                            <TableCell className="font-medium">{t(group.name)}</TableCell>
                            {group.months.map((cell, i) => {
                                const value = cell[kind];
                                const result = verdict(value);
                                return (
                                    <TableCell
                                        key={forecast.months[i].month}
                                        className={`text-end align-top tabular-nums ${forecast.months[i].current ? 'border-s' : ''}`}
                                    >
                                        {value.expected === null ? (
                                            <span className="text-muted-foreground text-xs whitespace-normal">{t('pas assez d’historique')}</span>
                                        ) : (
                                            <>
                                                <span className="font-semibold">{t(':p0 j', { p0: number(value.expected) })}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {t(':p0 à :p1', { p0: number(value.low ?? 0), p1: number(value.high ?? 0) })}
                                                </span>
                                            </>
                                        )}
                                        {value.actual !== null && (
                                            <span className="block text-xs">
                                                {t('réel : :p0 j', { p0: number(value.actual) })}
                                                {result && <span className={`block ${result.className}`}>{result.label}</span>}
                                            </span>
                                        )}
                                        {value.booked !== null && value.booked > 0 && (
                                            <span className="text-muted-foreground block text-xs">
                                                {t('déjà accepté : :p0 j', { p0: number(value.booked) })}
                                            </span>
                                        )}
                                    </TableCell>
                                );
                            })}
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

/** Seasonal forecast of sick and planned leave per department, and how the last months' forecasts did (10.5). */
function ForecastSection({ forecast }: { forecast: Forecast }) {
    const checked = forecast.groups.flatMap((group) => group.months.flatMap((cell) => [cell.sick, cell.planned])).filter((v) => verdict(v) !== null);
    const inRange = checked.filter((v) => v.actual !== null && v.low !== null && v.high !== null && v.actual >= v.low && v.actual <= v.high).length;

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Prévision des absences')}</CardTitle>
                <CardDescription>
                    {t(
                        'Jours ouvrés d’arrêt maladie et de congés planifiés (annuel, récupération, événements familiaux) attendus, d’après les mêmes mois des années passées (jusqu’à 5 ans) ramenés à l’effectif du mois : moyenne, et fourchette de l’année la plus calme à la plus chargée. Moins de :p0 ans d’historique : pas de prévision. Les mois terminés montrent la prévision faite avec les années d’avant, à côté du réel.',
                        { p0: forecast.min_years },
                    )}
                </CardDescription>
                {checked.length > 0 && (
                    <p className="text-sm">
                        {t('Sur les 3 derniers mois, :p0 prévisions sur :p1 étaient dans la fourchette.', { p0: inRange, p1: checked.length })}
                    </p>
                )}
            </CardHeader>
            <CardContent className="space-y-6">
                <ForecastTable forecast={forecast} kind="sick" title={t('Arrêts maladie')} />
                <ForecastTable forecast={forecast} kind="planned" title={t('Congés planifiés')} />
            </CardContent>
        </Card>
    );
}

/** Share of each department away per working day over the next 3 months, and the company's threshold. */
export default function Coverage({ coverage, forecast }: CoverageProps) {
    const { threshold, groups, days } = coverage;

    // One table per month: indexes of its days in `days`.
    const months: { key: string; label: string; indexes: number[] }[] = [];
    days.forEach((day, index) => {
        const key = day.slice(0, 7);
        let month = months.find((m) => m.key === key);
        if (!month) {
            month = { key, label: parse(day).toLocaleDateString(intlLocale(), { month: 'long', year: 'numeric' }), indexes: [] };
            months.push(month);
        }
        month.indexes.push(index);
    });

    const legend = [
        { label: '0 %', className: step(0, threshold) },
        { label: `≤ ${number(threshold / 3)} %`, className: step(threshold / 3, threshold) },
        { label: `≤ ${number((threshold * 2) / 3)} %`, className: step((threshold * 2) / 3, threshold) },
        { label: `≤ ${threshold} %`, className: step(threshold, threshold) },
        { label: t('au-delà du seuil (:p0 %)', { p0: threshold }), className: step(threshold + 1, threshold), mark: true },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Couverture des équipes')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Couverture des équipes')}</h1>
                        <p className="text-muted-foreground mt-1 max-w-2xl text-sm">
                            {t(
                                'Part de chaque département absente par jour ouvré, du :p0 au :p1, congés acceptés et demandes en attente compris. Au-delà du seuil, les responsables et les RH sont prévenus avant de valider une demande.',
                                {
                                    p0: parse(coverage.from).toLocaleDateString(intlLocale()),
                                    p1: parse(coverage.to).toLocaleDateString(intlLocale()),
                                },
                            )}
                        </p>
                    </div>
                    <ThresholdForm threshold={threshold} />
                </div>

                <ul className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-2 text-xs" aria-label={t('Légende')}>
                    {legend.map((item) => (
                        <li key={item.label} className="flex items-center gap-1.5">
                            <span
                                className={`flex size-4 items-center justify-center rounded-sm text-[10px] font-bold ${item.className}`}
                                aria-hidden="true"
                            >
                                {item.mark ? '!' : ''}
                            </span>
                            {item.label}
                        </li>
                    ))}
                    <li>{t('Les départements de moins de 5 personnes sont regroupés dans « Autres ».')}</li>
                </ul>

                {months.map((month) => (
                    <Card key={month.key}>
                        <CardHeader>
                            <CardTitle className="capitalize">{month.label}</CardTitle>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="border-separate border-spacing-0.5 text-xs">
                                <thead>
                                    <tr>
                                        <th scope="col" className="sr-only">
                                            {t('Département')}
                                        </th>
                                        {month.indexes.map((i) => (
                                            <th
                                                key={days[i]}
                                                scope="col"
                                                className="text-muted-foreground w-7 text-center font-normal"
                                                title={parse(days[i]).toLocaleDateString(intlLocale(), {
                                                    weekday: 'long',
                                                    day: 'numeric',
                                                    month: 'long',
                                                })}
                                            >
                                                <span className="block">
                                                    {parse(days[i]).toLocaleDateString(intlLocale(), { weekday: 'narrow' })}
                                                </span>
                                                {parse(days[i]).getDate()}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {groups.map((group) => (
                                        <tr key={group.name}>
                                            <th
                                                scope="row"
                                                className="max-w-40 truncate pe-3 text-start text-sm font-medium"
                                                title={groupName(group)}
                                            >
                                                {groupName(group)}
                                            </th>
                                            {month.indexes.map((i) => {
                                                const cell = group.cells[i];
                                                const label = cellLabel(group, days[i], cell);
                                                return (
                                                    <td
                                                        key={days[i]}
                                                        title={label}
                                                        className={`size-7 rounded-sm text-center align-middle font-bold ${step(cell.share, threshold)}`}
                                                    >
                                                        <span aria-hidden="true">{cell.share !== null && cell.share > threshold ? '!' : ''}</span>
                                                        <span className="sr-only">{label}</span>
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                ))}

                {/* Table view of the heatmap. */}
                <Card>
                    <CardHeader>
                        <CardTitle>{t('Par département')}</CardTitle>
                        <CardDescription>{t('Sur les 3 prochains mois.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Département')}</TableHead>
                                    <TableHead className="text-end">{t('Effectif')}</TableHead>
                                    <TableHead className="text-end">{t('Pic d’absence')}</TableHead>
                                    <TableHead className="text-end">{t('Jours au-delà du seuil')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {groups.map((group) => (
                                    <TableRow key={group.name}>
                                        <TableCell className="font-medium">{groupName(group)}</TableCell>
                                        <TableCell className="text-end tabular-nums">{group.size}</TableCell>
                                        <TableCell className="text-end tabular-nums">
                                            {group.peak === null ? '—' : `${number(group.peak)} %`}
                                        </TableCell>
                                        <TableCell className="text-end font-semibold tabular-nums">{group.days_over}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <ForecastSection forecast={forecast} />
            </div>
        </AppLayout>
    );
}
