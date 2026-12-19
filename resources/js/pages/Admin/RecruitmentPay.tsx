import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Step = { from: string; to: string; conversion: number | null; median_days: number | null; timed: number };
type Funnel = { candidates: number; current: Record<string, number>; reached: Record<string, number>; steps: Step[] };
type OfferFunnel = Funnel & { id: number; title: string; department: string | null; status: string };
type Money = { current: number; previous: number; change: number | null };

interface RecruitmentPayProps {
    funnel: { stages: string[]; path: string[]; offers: OfferFunnel[]; total: Funnel };
    payroll: { year: number; months: number; departments: (Money & { name: string | null })[]; total: Money };
    spread: {
        min_group: number;
        titles: { title: string; people: number; q1: number; median: number; q3: number }[];
        categories: { category: string; people: number; q1: number; median: number; q3: number }[];
        hidden_titles: number;
        hidden_people: number;
    };
    years: number[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Recrutement et rémunération', href: '/admin/recrutement-remuneration' },
];

/** Same labels as the recruitment board. */
const STAGE_LABELS: Record<string, string> = {
    new: 'Nouvelle',
    screening: 'Présélection',
    interview: 'Entretien',
    offer: 'Offre',
    hired: 'Embauché',
    rejected: 'Refusé',
};
const stage = (value: string) => t(STAGE_LABELS[value] ?? value);
const number = (value: number, digits = 1) => value.toLocaleString(intlLocale(), { maximumFractionDigits: digits });
const dh = (value: number) => `${number(value, 0)} DH`;
const days = (value: number | null) => (value === null ? '—' : t(':p0 j', { p0: number(value) }));
const selectClass = 'border-input bg-background h-9 rounded-md border px-3 text-sm';
const bar = 'bg-[#257de0] dark:bg-[#338ced]';

/** The whole funnel: one bar per stage reached, the step's conversion and median time between. */
function FunnelBars({ funnel, path }: { funnel: Funnel; path: string[] }) {
    const top = Math.max(1, funnel.reached[path[0]] ?? 0);

    return (
        <ol className="space-y-1">
            {path.map((value, i) => {
                const step = i > 0 ? funnel.steps[i - 1] : null;
                const reached = funnel.reached[value] ?? 0;
                return (
                    <li key={value}>
                        {step && (
                            <p className="text-muted-foreground py-1 ps-32 text-xs">
                                ↓ {step.conversion === null ? '—' : `${step.conversion} %`}
                                {step.median_days !== null && ` · ${t('médiane :p0', { p0: days(step.median_days) })}`}
                            </p>
                        )}
                        <div className="flex items-center gap-3">
                            <span className="w-28 shrink-0 text-sm">{stage(value)}</span>
                            <div className="bg-muted h-6 flex-1 rounded-e">
                                <div
                                    className={`h-6 rounded-e ${bar}`}
                                    style={{ width: `${(reached / top) * 100}%`, minWidth: reached > 0 ? 4 : 0 }}
                                />
                            </div>
                            <span className="w-10 text-end text-sm font-semibold tabular-nums">{reached}</span>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

function FunnelCard({ funnel }: { funnel: RecruitmentPayProps['funnel'] }) {
    const steps = funnel.path.slice(1);

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Entonnoir de recrutement')}</CardTitle>
                <CardDescription>
                    {t(
                        'Candidats arrivés au moins jusqu’à chaque étape (atteindre une étape compte celles d’avant ; un candidat refusé compte jusqu’à l’étape où il l’a été), part qui passe à l’étape suivante et nombre médian de jours entre les deux. Les étapes antérieures au suivi des changements ne sont pas datées.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-8">
                {funnel.offers.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('Aucune candidature pour le moment.')}</p>
                ) : (
                    <>
                        <div className="max-w-2xl">
                            <h3 className="mb-3 text-sm font-semibold">{t('Toutes les offres · :p0 candidats', { p0: funnel.total.candidates })}</h3>
                            <FunnelBars funnel={funnel.total} path={funnel.path} />
                        </div>

                        <div className="overflow-x-auto">
                            <h3 className="mb-2 text-sm font-semibold">{t('Progression par offre')}</h3>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Offre')}</TableHead>
                                        <TableHead className="text-end">{t('Candidats')}</TableHead>
                                        {steps.map((value) => (
                                            <TableHead key={value} className="text-end">
                                                {stage(value)}
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {funnel.offers.map((offer) => (
                                        <TableRow key={offer.id}>
                                            <TableCell>
                                                <Link href={`/recrutement/offres/${offer.id}`} className="font-medium hover:underline">
                                                    {offer.title}
                                                </Link>
                                                {offer.department && <span className="text-muted-foreground block text-xs">{offer.department}</span>}
                                            </TableCell>
                                            <TableCell className="text-end tabular-nums">{offer.candidates}</TableCell>
                                            {offer.steps.map((step) => (
                                                <TableCell key={step.to} className="text-end tabular-nums">
                                                    {offer.reached[step.to]}
                                                    <span className="text-muted-foreground block text-xs">
                                                        {step.conversion === null ? '—' : `${step.conversion} %`}
                                                        {step.median_days !== null && ` · ${days(step.median_days)}`}
                                                    </span>
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="overflow-x-auto">
                            <h3 className="text-sm font-semibold">{t('Où en sont les candidats')}</h3>
                            <p className="text-muted-foreground mb-2 text-xs">
                                {t('Candidats dans chaque étape aujourd’hui : les colonnes du tableau de recrutement de l’offre.')}
                            </p>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Offre')}</TableHead>
                                        {funnel.stages.map((value) => (
                                            <TableHead key={value} className="text-end">
                                                {stage(value)}
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {funnel.offers.map((offer) => (
                                        <TableRow key={offer.id}>
                                            <TableCell className="font-medium">{offer.title}</TableCell>
                                            {funnel.stages.map((value) => (
                                                <TableCell key={value} className="text-end tabular-nums">
                                                    {offer.current[value] || '—'}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                    <TableRow className="bg-muted/40 font-medium">
                                        <TableCell>{t('Total')}</TableCell>
                                        {funnel.stages.map((value) => (
                                            <TableCell key={value} className="text-end tabular-nums">
                                                {funnel.total.current[value]}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                    </>
                )}
            </CardContent>
        </Card>
    );
}

/** "+4,2 %" / "−1,0 %", never colour alone. */
function Change({ value }: { value: number | null }) {
    if (value === null) return <span className="text-muted-foreground">—</span>;
    const sign = value > 0 ? '+' : value < 0 ? '−' : '';
    return <span>{`${sign}${number(Math.abs(value))} %`}</span>;
}

function PayrollCard({ payroll, years }: { payroll: RecruitmentPayProps['payroll']; years: number[] }) {
    const lastMonth = new Date(payroll.year, payroll.months - 1, 1).toLocaleDateString(intlLocale(), { month: 'long' });

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('Masse salariale par département')}</CardTitle>
                    <CardDescription>
                        {t(
                            'Salaires bruts mensuels de janvier à :p0, comparés aux mêmes mois de l’année précédente (définition des Indicateurs RH ; chacun compté dans son département actuel).',
                            { p0: lastMonth },
                        )}
                    </CardDescription>
                </div>
                <select
                    aria-label={t('Année')}
                    className={selectClass}
                    value={payroll.year}
                    onChange={(e) => router.get('/admin/recrutement-remuneration', { year: e.target.value }, { preserveScroll: true })}
                >
                    {years.map((y) => (
                        <option key={y} value={y}>
                            {y}
                        </option>
                    ))}
                </select>
            </CardHeader>
            <CardContent className="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Département')}</TableHead>
                            <TableHead className="text-end">{payroll.year - 1}</TableHead>
                            <TableHead className="text-end">{payroll.year}</TableHead>
                            <TableHead className="text-end">{t('Évolution')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {payroll.departments.map((row) => (
                            <TableRow key={row.name ?? ''}>
                                <TableCell>{row.name ?? t('Sans département')}</TableCell>
                                <TableCell className="text-end tabular-nums">{dh(row.previous)}</TableCell>
                                <TableCell className="text-end tabular-nums">{dh(row.current)}</TableCell>
                                <TableCell className="text-end tabular-nums">
                                    <Change value={row.change} />
                                </TableCell>
                            </TableRow>
                        ))}
                        <TableRow className="bg-muted/40 font-medium">
                            <TableCell>{t('Total')}</TableCell>
                            <TableCell className="text-end tabular-nums">{dh(payroll.total.previous)}</TableCell>
                            <TableCell className="text-end tabular-nums">{dh(payroll.total.current)}</TableCell>
                            <TableCell className="text-end tabular-nums">
                                <Change value={payroll.total.change} />
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    );
}

type SpreadRow = { label: string; people: number; q1: number; median: number; q3: number };

/** Quartile range per job title, then per staff category for the small titles: a bar from Q1 to Q3 with the median marked, on one scale. */
function SpreadCard({ spread }: { spread: RecruitmentPayProps['spread'] }) {
    const titles: SpreadRow[] = spread.titles.map((row) => ({ ...row, label: row.title }));
    const categories: SpreadRow[] = spread.categories.map((row) => ({ ...row, label: t(row.category) }));
    const all = [...titles, ...categories];
    const low = Math.min(...all.map((row) => row.q1));
    const high = Math.max(...all.map((row) => row.q3));
    const at = (value: number) => (high > low ? ((value - low) / (high - low)) * 100 : 50);

    const rows = (list: SpreadRow[]) =>
        list.map((row) => (
            <TableRow key={row.label}>
                <TableCell className="font-medium">{row.label}</TableCell>
                <TableCell className="text-end tabular-nums">{row.people}</TableCell>
                <TableCell className="text-end tabular-nums">{dh(row.q1)}</TableCell>
                <TableCell className="text-end font-semibold tabular-nums">{dh(row.median)}</TableCell>
                <TableCell className="text-end tabular-nums">{dh(row.q3)}</TableCell>
                <TableCell className="hidden md:table-cell" aria-hidden>
                    <div className="bg-muted relative h-3 rounded-full" dir="ltr">
                        <div
                            className={`absolute inset-y-0 rounded-full opacity-60 ${bar}`}
                            style={{ left: `${at(row.q1)}%`, width: `${Math.max(1, at(row.q3) - at(row.q1))}%` }}
                        />
                        <div className="bg-foreground absolute -inset-y-0.5 w-0.5" style={{ left: `${at(row.median)}%` }} />
                    </div>
                </TableCell>
            </TableRow>
        ));

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Écart des salaires par poste')}</CardTitle>
                <CardDescription>
                    {t(
                        'Salaire brut mensuel actuel des employés actifs : médiane, et la moitié centrale des salaires (du 1er au 3e quartile). Les postes de moins de :p0 personnes ne sont pas affichés seuls, pour qu’aucun salaire individuel ne puisse être déduit : leurs titulaires sont regroupés par catégorie (cadre, employé, ouvrier), elle aussi affichée à partir de :p0 personnes.',
                        { p0: spread.min_group },
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                {all.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('Aucun groupe ne compte assez de personnes pour être affiché.')}</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Poste')}</TableHead>
                                    <TableHead className="text-end">{t('Personnes')}</TableHead>
                                    <TableHead className="text-end">{t('1er quartile')}</TableHead>
                                    <TableHead className="text-end">{t('Médiane')}</TableHead>
                                    <TableHead className="text-end">{t('3e quartile')}</TableHead>
                                    <TableHead className="hidden w-1/4 md:table-cell">
                                        <span className="sr-only">{t('Écart')}</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows(titles)}
                                {categories.length > 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={6} className="text-muted-foreground pt-4 text-xs font-semibold">
                                            {titles.length > 0 ? t('Autres postes, par catégorie') : t('Par catégorie')}
                                        </TableCell>
                                    </TableRow>
                                )}
                                {rows(categories)}
                            </TableBody>
                        </Table>
                    </div>
                )}
                {spread.hidden_people > 0 && (
                    <p className="text-muted-foreground text-xs">
                        {t(':p0 personnes non affichées : leur catégorie compte moins de :p1 personnes ou n’est pas renseignée sur le contrat.', {
                            p0: spread.hidden_people,
                            p1: spread.min_group,
                        })}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

/** Recruitment funnel per offer, payroll cost per department year on year, pay spread per job title (10.6). */
export default function RecruitmentPay({ funnel, payroll, spread, years }: RecruitmentPayProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Recrutement et rémunération')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Recrutement et rémunération')}</h1>
                    <p className="text-muted-foreground mt-1 max-w-2xl text-sm">
                        {t(
                            'Des chiffres d’ensemble pour piloter les recrutements et la politique salariale : aucun salaire individuel n’est affiché.',
                        )}
                    </p>
                </div>
                <FunnelCard funnel={funnel} />
                <PayrollCard payroll={payroll} years={years} />
                <SpreadCard spread={spread} />
            </div>
        </AppLayout>
    );
}
