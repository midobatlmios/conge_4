import MonthlyBars from '@/components/indicators/MonthlyBars';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link } from '@inertiajs/react';

type Cycle = { companies: number; employees: number; amount: number; price: number };

interface DashboardProps {
    stats: {
        companies: { total: number; active: number; suspended: number };
        employees: { total: number; billable: number };
        revenue: { total: number; monthly: Cycle; yearly: Cycle };
        signups: { month: string; count: number }[];
        at_risk: {
            count: number;
            companies: { id: number; name: string; slug: string; active_employees: number; last_active_at: string | null }[];
        };
    };
    inactiveAfterDays: number;
}

const number = (value: number) => value.toLocaleString('fr-FR');
const dh = (value: number) => `${number(value)} DH`;
const date = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', year: 'numeric' }) : 'Jamais';
const monthLabel = (ym: string, year: '2-digit' | 'numeric' = '2-digit') =>
    new Date(`${ym}-01T00:00:00`).toLocaleDateString('fr-FR', { month: 'short', year });
const shortMonth = (ym: string) => new Date(`${ym}-01T00:00:00`).toLocaleDateString('fr-FR', { month: 'short' });
const plural = (count: number, word: string) => `${number(count)} ${word}${count > 1 ? 's' : ''}`;

/** The platform dashboard (8.31): the same counts as the companies list, plus revenue and sign-ups. In French only. */
export default function PlatformDashboard({ stats, inactiveAfterDays }: DashboardProps) {
    const list = (query: Record<string, string> = {}) => route('platform.companies.index', query);
    const atRiskList = list({ status: 'active', activity: 'inactive' });

    const tiles = [
        {
            label: 'Entreprises',
            value: number(stats.companies.total),
            hint: (
                <>
                    <Link href={list({ status: 'active' })} className="hover:underline">
                        {plural(stats.companies.active, 'active')}
                    </Link>
                    {' · '}
                    <Link href={list({ status: 'suspended' })} className="hover:underline">
                        {plural(stats.companies.suspended, 'suspendue')}
                    </Link>
                </>
            ),
        },
        {
            label: 'Employés actifs',
            value: number(stats.employees.total),
            hint: `dont ${number(stats.employees.billable)} dans les entreprises actives`,
        },
        {
            label: 'Revenu mensuel estimé',
            value: dh(stats.revenue.total),
            hint: 'Employés actifs × prix de leur cycle',
        },
        {
            label: 'À risque',
            value: number(stats.at_risk.count),
            hint: (
                <Link href={atRiskList} className="hover:underline">
                    Actives sans activité depuis {inactiveAfterDays} jours
                </Link>
            ),
        },
    ];

    const cycles = [
        { label: 'Mensuel', ...stats.revenue.monthly },
        { label: 'Annuel', ...stats.revenue.yearly },
    ];

    return (
        <PlatformLayout>
            <Head title="Tableau de bord de la plateforme" />
            <div className="space-y-6">
                <h1 className="text-2xl font-semibold">Tableau de bord</h1>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {tiles.map((tile) => (
                        <Card key={tile.label}>
                            <CardHeader>
                                <CardTitle className="text-muted-foreground text-sm font-medium">{tile.label}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-semibold tabular-nums">{tile.value}</p>
                                <p className="text-muted-foreground mt-1 text-xs">{tile.hint}</p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Inscriptions par mois</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <MonthlyBars
                            title="Nouvelles entreprises par mois, sur 12 mois"
                            format={number}
                            bars={stats.signups.map((signup) => ({
                                label: shortMonth(signup.month),
                                value: signup.count,
                                details: [plural(signup.count, 'inscription'), monthLabel(signup.month, 'numeric')],
                            }))}
                        />
                        <details className="mt-4 text-sm">
                            <summary className="text-muted-foreground cursor-pointer">Voir le tableau</summary>
                            <Table className="mt-2">
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Mois</TableHead>
                                        <TableHead className="text-end">Inscriptions</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {stats.signups.map((signup) => (
                                        <TableRow key={signup.month}>
                                            <TableCell>{monthLabel(signup.month, 'numeric')}</TableCell>
                                            <TableCell className="text-end tabular-nums">{signup.count}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </details>
                    </CardContent>
                </Card>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Mensuel ou annuel</CardTitle>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Cycle</TableHead>
                                        <TableHead className="text-end">Entreprises</TableHead>
                                        <TableHead className="text-end">Employés</TableHead>
                                        <TableHead className="text-end">Prix</TableHead>
                                        <TableHead className="text-end">Par mois</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {cycles.map((cycle) => (
                                        <TableRow key={cycle.label}>
                                            <TableCell className="font-medium">{cycle.label}</TableCell>
                                            <TableCell className="text-end tabular-nums">{number(cycle.companies)}</TableCell>
                                            <TableCell className="text-end tabular-nums">{number(cycle.employees)}</TableCell>
                                            <TableCell className="text-end tabular-nums">{dh(cycle.price)}</TableCell>
                                            <TableCell className="text-end tabular-nums">{dh(cycle.amount)}</TableCell>
                                        </TableRow>
                                    ))}
                                    <TableRow>
                                        <TableCell className="font-medium">Total</TableCell>
                                        <TableCell className="text-end font-medium tabular-nums">{number(stats.companies.active)}</TableCell>
                                        <TableCell className="text-end font-medium tabular-nums">{number(stats.employees.billable)}</TableCell>
                                        <TableCell />
                                        <TableCell className="text-end font-medium tabular-nums">{dh(stats.revenue.total)}</TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                            <p className="text-muted-foreground mt-3 text-xs">
                                Entreprises actives seulement. Prix par employé et par mois ; les annuelles paient l’année d’avance, leur montant est
                                ramené au mois.
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex-row items-center justify-between">
                            <CardTitle>Entreprises à risque</CardTitle>
                            {stats.at_risk.count > 0 && (
                                <Link href={atRiskList} className="text-muted-foreground text-sm hover:underline">
                                    Voir les {number(stats.at_risk.count)} dans la liste
                                </Link>
                            )}
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            {stats.at_risk.count === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    Toutes les entreprises actives ont servi ces {inactiveAfterDays} derniers jours.
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Entreprise</TableHead>
                                            <TableHead className="text-end">Employés actifs</TableHead>
                                            <TableHead>Dernière activité</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {stats.at_risk.companies.map((company) => (
                                            <TableRow key={company.id}>
                                                <TableCell className="font-medium">
                                                    <Link href={route('platform.companies.show', company.id)} className="hover:underline">
                                                        {company.name}
                                                    </Link>
                                                    <span className="text-muted-foreground ms-2 text-xs">{company.slug}</span>
                                                </TableCell>
                                                <TableCell className="text-end tabular-nums">{number(company.active_employees)}</TableCell>
                                                <TableCell className="whitespace-nowrap tabular-nums">{date(company.last_active_at)}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </PlatformLayout>
    );
}
