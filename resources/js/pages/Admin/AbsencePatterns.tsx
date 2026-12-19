import EmptyState from '@/components/empty-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { CalendarCheck, Info } from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';

type Row = {
    id: number;
    name: string;
    department: string | null;
    stops: number;
    days: number;
    score: number;
    short: number;
    short_next_to_rest: number;
    last: string | null;
};

type Stop = { start: string; end: string; days: number; kinds: ('sick' | 'unjustified')[]; short: boolean; next_to_rest: boolean };

interface AbsencePatternsProps {
    patterns: {
        from: string;
        to: string;
        attendance_since: string | null;
        summary: {
            employees: number;
            with_stops: number;
            stops: number;
            days: number;
            short: number;
            short_next_to_rest: number;
            short_next_to_rest_rate: number | null;
            by_chance_rate: number | null;
        };
        rows: Row[];
    };
    detail: { id: number; name: string; stops: Stop[] } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Absences répétées', href: '/admin/absences-repetees' },
];

const number = (value: number, digits = 1) => value.toLocaleString(intlLocale(), { maximumFractionDigits: digits });
const date = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString(intlLocale());
const days = (value: number) => t(':p0 j', { p0: number(value) });
const KIND_LABELS = { sick: 'Maladie', unjustified: 'Absence injustifiée' } as const;

function Stat({ label, value, hint }: { label: string; value: ReactNode; hint?: ReactNode }) {
    return (
        <Card className="gap-1 py-4">
            <CardContent className="px-4">
                <p className="text-muted-foreground text-sm">{label}</p>
                <p className="mt-1 text-2xl font-bold tabular-nums">{value}</p>
                {hint && <p className="text-muted-foreground mt-1 text-xs">{hint}</p>}
            </CardContent>
        </Card>
    );
}

/** Bradford factor per employee over 52 weeks, and the stops behind a score (loaded on demand, logged). */
export default function AbsencePatterns({ patterns, detail }: AbsencePatternsProps) {
    const { summary, rows } = patterns;
    const [open, setOpen] = useState(detail !== null);
    const [loading, setLoading] = useState<number | null>(null);

    useEffect(() => setOpen(detail !== null), [detail]);

    const showStops = (id: number) =>
        router.get(
            '/admin/absences-repetees',
            { employee: id },
            {
                only: ['detail'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(id),
                onFinish: () => setLoading(null),
            },
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Absences répétées')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Absences répétées')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t('Sur les 52 dernières semaines, du :p0 au :p1.', { p0: date(patterns.from), p1: date(patterns.to) })}
                    </p>
                </div>

                <Alert>
                    <Info className="h-4 w-4" />
                    <AlertDescription>
                        {t(
                            'Un score élevé invite à en parler avec la personne, jamais à la sanctionner : les causes peuvent être médicales ou personnelles. Chaque consultation de cette page est enregistrée dans le journal des accès aux données personnelles.',
                        )}
                    </AlertDescription>
                </Alert>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Stat
                        label={t('Employés avec au moins un arrêt')}
                        value={summary.with_stops}
                        hint={t('sur :p0 employés actifs', { p0: summary.employees })}
                    />
                    <Stat label={t('Arrêts')} value={summary.stops} hint={t(':p0 au total', { p0: days(summary.days) })} />
                    <Stat
                        label={t('Absences courtes collées à un repos')}
                        value={summary.short_next_to_rest_rate === null ? '—' : `${number(summary.short_next_to_rest_rate)} %`}
                        hint={
                            summary.short > 0
                                ? t(':p0 sur :p1 absences de 2 jours ou moins · par hasard : :p2 %', {
                                      p0: summary.short_next_to_rest,
                                      p1: summary.short,
                                      p2: number(summary.by_chance_rate ?? 0),
                                  })
                                : t('Aucune absence de 2 jours ou moins.')
                        }
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Score de Bradford par employé')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Score = nombre d’arrêts² × jours d’absence. Plusieurs arrêts courts pèsent plus qu’un long arrêt : 4 arrêts d’un jour donnent 64, un arrêt de 4 jours donne 4.',
                            )}{' '}
                            {patterns.attendance_since
                                ? t('Arrêts maladie et absences injustifiées du pointage (depuis le :p0).', { p0: date(patterns.attendance_since) })
                                : t('Le pointage n’est pas activé : seuls les arrêts maladie sont comptés.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {rows.length === 0 ? (
                            <EmptyState icon={CalendarCheck} title={t('Aucun arrêt sur la période.')} />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Employé')}</TableHead>
                                        <TableHead>{t('Département')}</TableHead>
                                        <TableHead className="text-end">{t('Arrêts')}</TableHead>
                                        <TableHead className="text-end">{t('Jours')}</TableHead>
                                        <TableHead className="text-end">{t('Score')}</TableHead>
                                        <TableHead className="text-end">{t('Absences courtes')}</TableHead>
                                        <TableHead>{t('Dernier arrêt')}</TableHead>
                                        <TableHead>
                                            <span className="sr-only">{t('Détail')}</span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">{row.name}</TableCell>
                                            <TableCell className="text-muted-foreground">{row.department ?? '—'}</TableCell>
                                            <TableCell className="text-end tabular-nums">{row.stops}</TableCell>
                                            <TableCell className="text-end tabular-nums">{number(row.days)}</TableCell>
                                            <TableCell className="text-end font-semibold tabular-nums">{number(row.score)}</TableCell>
                                            <TableCell className="text-end tabular-nums">
                                                {row.short}
                                                {row.short_next_to_rest > 0 && (
                                                    <span className="text-muted-foreground block text-xs">
                                                        {t('dont :p0 collée:p1 à un repos', {
                                                            p0: row.short_next_to_rest,
                                                            p1: row.short_next_to_rest > 1 ? 's' : '',
                                                        })}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{row.last ? date(row.last) : '—'}</TableCell>
                                            <TableCell className="text-end">
                                                <Button variant="outline" size="sm" disabled={loading === row.id} onClick={() => showStops(row.id)}>
                                                    {t('Voir les arrêts')}
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog open={open && detail !== null} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-2xl">
                    {detail && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{t('Arrêts de :p0', { p0: detail.name })}</DialogTitle>
                                <DialogDescription>
                                    {t('Sur les 52 dernières semaines. Les week-ends et jours fériés ne coupent pas un arrêt.')}
                                </DialogDescription>
                            </DialogHeader>
                            <div className="max-h-[60vh] overflow-y-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Du')}</TableHead>
                                            <TableHead>{t('Au')}</TableHead>
                                            <TableHead className="text-end">{t('Jours')}</TableHead>
                                            <TableHead>{t('Type')}</TableHead>
                                            <TableHead>
                                                <span className="sr-only">{t('Remarque')}</span>
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {detail.stops.map((stop) => (
                                            <TableRow key={stop.start}>
                                                <TableCell>{date(stop.start)}</TableCell>
                                                <TableCell>{date(stop.end)}</TableCell>
                                                <TableCell className="text-end tabular-nums">{number(stop.days)}</TableCell>
                                                <TableCell>{stop.kinds.map((kind) => t(KIND_LABELS[kind])).join(', ')}</TableCell>
                                                <TableCell>
                                                    {stop.next_to_rest ? (
                                                        <Badge variant="outline">{t('Collée à un repos')}</Badge>
                                                    ) : stop.short ? (
                                                        <span className="text-muted-foreground text-xs">{t('Courte')}</span>
                                                    ) : null}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
