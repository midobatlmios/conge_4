import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import EmptyState from '@/components/empty-state';
import PayslipEditor, { PayslipInputs } from '@/components/payroll/PayslipEditor';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileSpreadsheet, Lock, Pencil, RefreshCw, Send, Undo2, Wallet } from 'lucide-react';
import { useState } from 'react';

type Row = {
    id: number;
    user_id: number;
    name: string;
    inputs: PayslipInputs;
    /** What Paie changed by hand: 'overtime', 'holiday', 'unpaid', 'absent'. */
    adjusted: string[];
    /** A loan, an advance or a contribution could not be deducted in full. */
    reduced: boolean;
    base: number;
    absence_deduction: number;
    seniority: number;
    overtime: number;
    holiday_work: number;
    taxable_bonuses: number;
    exempt_allowances: number;
    reimbursements: number;
    advances: number;
    gross: number;
    cnss: number;
    amo: number;
    benefits: number;
    ir: number;
    net: number;
    employer_total: number;
    cost: number;
    employed_days: number;
    month_days: number;
};
type Run = {
    id: number;
    status: 'draft' | 'ready' | 'locked';
    status_label: string;
    prepared_by: string | null;
    prepared_by_id: number | null;
    prepared_at: string | null;
    locked_by: string | null;
    locked_at: string | null;
};

interface PayslipsProps {
    month: string;
    run: Run | null;
    payslips: Row[];
    missing: { id: number; name: string }[];
    /** Expense reports approved since the payslips were calculated. */
    expensesWaiting: number;
    /** Payslips whose loans, advances or plans changed since they were calculated. */
    outdated: number;
    runs: { month: string; status_label: string }[];
    bonusPresets: { label: string; taxable: boolean }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Bulletins de paie', href: '/admin/payslips' },
];
const dh = (v: number) => v.toLocaleString(intlLocale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const monthLabel = (ym: string) => new Date(`${ym}-01T00:00:00`).toLocaleDateString(intlLocale(), { month: 'long', year: 'numeric' });
/** "de juin 2026", "d’octobre 2026". */
const ofMonth = (ym: string) => {
    const label = monthLabel(ym);
    return /^[aeiouy]/i.test(label) ? `d’${label}` : t('de :p0', { p0: label });
};
const statusClass: Record<Run['status'], string> = {
    draft: 'border-blue-500 text-blue-700 dark:text-blue-400',
    ready: 'border-orange-500 text-orange-700 dark:text-orange-400',
    locked: 'border-green-600 text-green-700 dark:text-green-400',
};

/** Monthly payroll: prepare, adjust overtime, send for validation, validate (RH / Admin), payslip PDFs. */
export default function Payslips({ month, run, payslips, missing, expensesWaiting, outdated, runs, bonusPresets }: PayslipsProps) {
    const hasExpenses = payslips.some((row) => row.reimbursements > 0);
    const hasBenefits = payslips.some((row) => row.benefits > 0);
    const reduced = payslips.filter((row) => row.reduced).map((row) => row.name);
    const [editing, setEditing] = useState<Row | null>(null);
    const can = usePermissions();
    const { auth } = usePage<SharedData>().props;
    const draft = run?.status === 'draft';
    const total = (key: keyof Row) => payslips.reduce((sum, row) => sum + (row[key] as number), 0);
    const put = (url: string) => router.put(url, {}, { preserveScroll: true, onError: toastErrors });

    const lock = async () => {
        const ok = await confirmAction({
            title: t('Valider la paie :p0 ?', { p0: ofMonth(month) }),
            description: t(':p0 bulletins, net total :p1 DH. Les bulletins deviennent définitifs et visibles par les employés.', {
                p0: payslips.length,
                p1: dh(total('net')),
            }),
            confirmLabel: t('Valider la paie'),
        });
        if (ok) put(`/admin/payroll-runs/${run!.id}/lock`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Bulletins de paie')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Bulletins de paie')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                "Paie prépare le mois, RH ou l'administrateur le valide. Taux CNSS, AMO et IR 2025 : à faire vérifier par votre comptable.",
                            )}
                        </p>
                    </div>
                    <Input
                        type="month"
                        aria-label={t('Mois')}
                        className="w-auto"
                        value={month}
                        onChange={(e) => e.target.value && router.get('/admin/payslips', { month: e.target.value })}
                    />
                </div>

                {runs.length > 0 && (
                    <div className="flex flex-wrap gap-2 text-sm">
                        {runs.map((r) => (
                            <Link
                                key={r.month}
                                href={`/admin/payslips?month=${r.month}`}
                                className={`rounded-md border px-2 py-1 ${r.month === month ? 'bg-muted font-medium' : ''}`}
                            >
                                <span className="first-letter:uppercase">{monthLabel(r.month)}</span> · {t(r.status_label)}
                            </Link>
                        ))}
                    </div>
                )}

                {run === null ? (
                    <Card>
                        <CardContent className="py-6">
                            <EmptyState
                                icon={Wallet}
                                title={t('Paie :p0 non préparée', { p0: ofMonth(month) })}
                                description={t(
                                    "Un bulletin est créé pour chaque employé ayant un salaire sur son contrat, avec la prime d'ancienneté et les heures supplémentaires du pointage.",
                                )}
                            />
                            <div className="mt-4 flex justify-center">
                                <Button onClick={() => router.post('/admin/payslips/prepare', { month }, { onError: toastErrors })}>
                                    {t('Préparer la paie')} {ofMonth(month)}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Card>
                            <CardContent className="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="space-y-1 text-sm">
                                    <Badge variant="outline" className={statusClass[run.status]}>
                                        {t(run.status_label)}
                                    </Badge>
                                    <p className="text-muted-foreground">
                                        {run.prepared_by && t('Préparée par :p0', { p0: run.prepared_by })}
                                        {run.locked_by &&
                                            t(' · validée par :p0 le :p1', {
                                                p0: run.locked_by,
                                                p1: new Date(run.locked_at!).toLocaleDateString(intlLocale()),
                                            })}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {draft && (
                                        <>
                                            <Button variant="outline" onClick={() => put(`/admin/payroll-runs/${run.id}/recalculate`)}>
                                                <RefreshCw className="me-2 h-4 w-4" /> {t('Recalculer')}
                                            </Button>
                                            <Button onClick={() => put(`/admin/payroll-runs/${run.id}/submit`)}>
                                                <Send className="me-2 h-4 w-4" /> {t('Envoyer pour validation')}
                                            </Button>
                                        </>
                                    )}
                                    {run.status === 'ready' && (
                                        <>
                                            <Button variant="outline" onClick={() => put(`/admin/payroll-runs/${run.id}/reopen`)}>
                                                <Undo2 className="me-2 h-4 w-4" /> {t('Rouvrir')}
                                            </Button>
                                            {can.manage_hr && run.prepared_by_id !== auth.user.id && (
                                                <Button onClick={lock}>
                                                    <Lock className="me-2 h-4 w-4" /> {t('Valider la paie')}
                                                </Button>
                                            )}
                                        </>
                                    )}
                                    <Button variant="outline" asChild>
                                        <a href={`/admin/payroll-runs/${run.id}/journal`}>
                                            <FileSpreadsheet className="me-2 h-4 w-4" /> {t('Journal + CNSS (Excel)')}
                                        </a>
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <a
                                            href={`/admin/payroll-runs/${run.id}/cnss`}
                                            title={t(
                                                'Format e-BDS de Damancom, établi sans la spécification officielle : à vérifier sur Damancom avant tout envoi.',
                                            )}
                                        >
                                            <FileSpreadsheet className="me-2 h-4 w-4" /> {t('Fichier CNSS (à vérifier)')}
                                        </a>
                                    </Button>
                                    {run.status === 'locked' && (
                                        <span className="flex items-center gap-1 text-sm text-green-700 dark:text-green-400">
                                            <CheckCircle2 className="h-4 w-4" /> {t('Bulletins définitifs, visibles par les employés')}
                                        </span>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        {run.status === 'ready' && can.manage_hr && run.prepared_by_id === auth.user.id && (
                            <p className="text-muted-foreground text-sm">
                                {t("Vous avez préparé cette paie : une autre personne RH ou l'administrateur doit la valider.")}
                            </p>
                        )}
                        {run.status === 'ready' && !can.manage_hr && (
                            <p className="text-muted-foreground text-sm">{t("En attente de validation par RH ou l'administrateur.")}</p>
                        )}

                        {expensesWaiting > 0 && (
                            <p role="status" className="rounded-md border px-4 py-3 text-sm">
                                {t(
                                    ':count note(s) de frais acceptée(s) depuis le calcul : cliquez sur « Recalculer » pour les ajouter aux bulletins.',
                                    {
                                        count: expensesWaiting,
                                    },
                                )}
                            </p>
                        )}

                        {outdated > 0 && (
                            <p role="status" className="rounded-md border px-4 py-3 text-sm">
                                {t(
                                    ':count bulletin(s) à mettre à jour : un prêt, une avance, une retraite ou une mutuelle a changé depuis le calcul. Cliquez sur « Recalculer ».',
                                    { count: outdated },
                                )}
                            </p>
                        )}

                        {run.status !== 'locked' && reduced.length > 0 && (
                            <p role="status" className="rounded-md border px-4 py-3 text-sm">
                                {t(
                                    'Retenue réduite, faute de salaire suffisant ce mois-ci (un dixième du net au plus pour les prêts) : :names. Pour un prêt ou une avance, le reste sera retenu les mois suivants.',
                                    { names: reduced.join(', ') },
                                )}
                            </p>
                        )}

                        {missing.length > 0 && (
                            <div
                                role="status"
                                className="flex items-start gap-3 rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                            >
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                <p>
                                    {t('Sans salaire sur leur contrat, donc sans bulletin :')}{' '}
                                    {missing.map((m, i) => (
                                        <span key={m.id}>
                                            {i > 0 && ', '}
                                            <Link href={`/admin/users/${m.id}`} className="underline">
                                                {m.name}
                                            </Link>
                                        </span>
                                    ))}
                                    {t('. Complétez le contrat puis « Recalculer ».')}
                                </p>
                            </div>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {payslips.length} {t('bulletin')}
                                    {payslips.length > 1 ? 's' : ''}
                                </CardTitle>
                                <CardDescription>
                                    {t('Net total')} {dh(total('net'))} {t('DH · brut')} {dh(total('gross'))} {t('DH · coût employeur')}{' '}
                                    {dh(total('cost'))} {t('DH.')}
                                    {draft &&
                                        t(
                                            ' Jours non payés et heures supplémentaires repris des congés et du pointage ; ajustez chaque bulletin avec le crayon (primes, avances…).',
                                        )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Employé')}</TableHead>
                                            <TableHead className="text-end">{t('Base')}</TableHead>
                                            <TableHead className="text-end">{t('Absences')}</TableHead>
                                            <TableHead className="text-end">{t('Ancienneté')}</TableHead>
                                            <TableHead className="text-end">{t('H. sup.')}</TableHead>
                                            <TableHead className="text-end">{t('Primes')}</TableHead>
                                            <TableHead className="text-end">{t('Brut')}</TableHead>
                                            <TableHead className="text-end">{t('CNSS + AMO')}</TableHead>
                                            {hasBenefits && <TableHead className="text-end">{t('Retraite, mutuelle')}</TableHead>}
                                            <TableHead className="text-end">{t('IR')}</TableHead>
                                            {hasExpenses && <TableHead className="text-end">{t('Frais')}</TableHead>}
                                            <TableHead className="text-end">{t('Avances')}</TableHead>
                                            <TableHead className="text-end">{t('Net')}</TableHead>
                                            <TableHead className="sr-only">{t('PDF')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {payslips.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell>
                                                    <Link href={`/admin/users/${row.user_id}`} className="font-medium hover:underline">
                                                        {row.name}
                                                    </Link>
                                                    {row.employed_days < row.month_days && (
                                                        <span className="text-muted-foreground block text-xs">
                                                            {row.employed_days} / {row.month_days} {t('jours')}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-end tabular-nums">{dh(row.base)}</TableCell>
                                                <TableCell className="text-end tabular-nums">
                                                    {row.absence_deduction ? (
                                                        <span className="text-red-700 dark:text-red-400">−{dh(row.absence_deduction)}</span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-end tabular-nums">{row.seniority ? dh(row.seniority) : '—'}</TableCell>
                                                <TableCell className="text-end tabular-nums">
                                                    {row.overtime ? dh(row.overtime) : '—'}
                                                    {row.adjusted.length > 0 && (
                                                        <Badge variant="outline" className="ms-1" title={t('Modifié à la main')}>
                                                            {t('modifié')}
                                                        </Badge>
                                                    )}
                                                    {row.holiday_work > 0 && (
                                                        <span className="text-muted-foreground block text-xs">
                                                            {t('jours fériés : :amount', { amount: dh(row.holiday_work) })}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-end tabular-nums">
                                                    {row.taxable_bonuses + row.exempt_allowances
                                                        ? dh(row.taxable_bonuses + row.exempt_allowances)
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-end font-medium tabular-nums">{dh(row.gross)}</TableCell>
                                                <TableCell className="text-end tabular-nums">{dh(row.cnss + row.amo)}</TableCell>
                                                {hasBenefits && (
                                                    <TableCell className="text-end tabular-nums">{row.benefits ? dh(row.benefits) : '—'}</TableCell>
                                                )}
                                                <TableCell className="text-end tabular-nums">{dh(row.ir)}</TableCell>
                                                {hasExpenses && (
                                                    <TableCell className="text-end tabular-nums">
                                                        {row.reimbursements ? dh(row.reimbursements) : '—'}
                                                    </TableCell>
                                                )}
                                                <TableCell className="text-end tabular-nums">{row.advances ? dh(row.advances) : '—'}</TableCell>
                                                <TableCell className="text-end font-semibold tabular-nums">{dh(row.net)}</TableCell>
                                                <TableCell className="text-end whitespace-nowrap">
                                                    {draft && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => setEditing(row)}
                                                            aria-label={t('Ajuster le bulletin de :p0', { p0: row.name })}
                                                        >
                                                            <Pencil className="h-4 w-4" />
                                                        </Button>
                                                    )}
                                                    <Button variant="ghost" size="sm" asChild>
                                                        <a
                                                            href={`/bulletins/${row.id}/pdf`}
                                                            aria-label={t('Bulletin de :p0 (PDF)', { p0: row.name })}
                                                        >
                                                            <Download className="h-4 w-4" />
                                                        </a>
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
            {editing && (
                <PayslipEditor
                    key={editing.id}
                    payslipId={editing.id}
                    name={editing.name}
                    inputs={editing.inputs}
                    presets={bonusPresets}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}
