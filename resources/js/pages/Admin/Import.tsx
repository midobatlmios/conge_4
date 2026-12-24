import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { formatDays } from '@/lib/leave';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileSpreadsheet, Info, Mail, Upload } from 'lucide-react';
import { FormEvent, useRef, useState } from 'react';

type Outcome = 'create' | 'update' | 'unchanged' | 'rejected';

/** read = creates + updates + unchanged + errors (the rejected rows). */
type Counts = { read: number; creates: number; updates: number; unchanged: number; errors: number };

type Run = Counts & { id: number; date: string; user: string | null; file_name: string; has_rejects: boolean };

type CheckedRow = {
    line: number;
    name: string;
    email: string;
    outcome: Outcome;
    changes: string[];
    department_name: string | null;
    manager_name: string | null;
    opening: { year: number; carried: number; taken: number } | null;
    errors: string[];
    warnings: string[];
};

type Check = Counts & {
    rows: CheckedRow[];
    new_departments: string[];
    file_error: string | null;
};

interface ImportProps {
    token: string | null;
    check: Check | null;
    columns: { heading: string; required: boolean; hint: string }[];
    already_imported_at: string | null;
    imported: { created: { id: number; name: string; email: string }[]; departments: number; run: Run } | null;
    history: Run[];
    keep_days: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Gestion des employés', href: '/admin/users' },
    { title: 'Import Excel', href: '/admin/import' },
];

const OUTCOMES: { value: Outcome; count: keyof Counts; label: string; badge: string; className: string }[] = [
    { value: 'create', count: 'creates', label: 'Créés', badge: 'Création', className: 'text-green-700 dark:text-green-400' },
    { value: 'update', count: 'updates', label: 'Mis à jour', badge: 'Mise à jour', className: 'text-blue-700 dark:text-blue-400' },
    { value: 'unchanged', count: 'unchanged', label: 'Déjà à jour', badge: 'Déjà à jour', className: 'text-muted-foreground' },
    { value: 'rejected', count: 'errors', label: 'Rejetés', badge: 'Rejeté', className: 'text-red-700 dark:text-red-400' },
];

/** What became of the rows read; with onFilter, each outcome filters the table. */
function Reconciliation({ counts, filter, onFilter }: { counts: Counts; filter?: Outcome | null; onFilter?: (outcome: Outcome | null) => void }) {
    const tile = (key: string, label: string, count: number, className: string, value: Outcome | null) => {
        const content = (
            <>
                <span className={cn('block text-xl font-semibold tabular-nums', className)}>{count}</span>
                <span className="text-muted-foreground block text-xs">{label}</span>
            </>
        );

        return onFilter ? (
            <button
                key={key}
                type="button"
                aria-pressed={filter === value}
                onClick={() => onFilter(value)}
                className={cn('hover:bg-muted rounded-md border px-3 py-2 text-start', filter === value && 'ring-ring ring-2')}
            >
                {content}
            </button>
        ) : (
            <div key={key} className="rounded-md border px-3 py-2">
                {content}
            </div>
        );
    };

    return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
            {tile('read', t('Lignes lues'), counts.read, '', null)}
            {OUTCOMES.map((outcome) => tile(outcome.value, t(outcome.label), counts[outcome.count], outcome.className, outcome.value))}
        </div>
    );
}

/** Import employees from Excel: template, dry run with the outcome of every row, import, invitations, history. */
export default function Import({ token, check, columns, already_imported_at, imported, history, keep_days }: ImportProps) {
    const [filter, setFilter] = useState<Outcome | null>(null);
    const upload = useForm<{ file: File | null }>({ file: null });
    const fileInput = useRef<HTMLInputElement>(null);
    const [importing, setImporting] = useState(false);
    const [inviting, setInviting] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        upload.post('/admin/import', { forceFormData: true, onFinish: () => fileInput.current && (fileInput.current.value = '') });
    };

    const confirm = () => {
        setImporting(true);
        router.post(`/admin/import/${token}/confirm`, { rejected: check?.errors ?? 0 }, { onFinish: () => setImporting(false) });
    };

    const invite = (ids: number[]) => {
        setInviting(true);
        router.post('/admin/users/invite', { ids }, { preserveScroll: true, onFinish: () => setInviting(false) });
    };

    const dateTime = (value: string) => new Date(value).toLocaleString(intlLocale(), { dateStyle: 'short', timeStyle: 'short' });
    const valid = check ? check.read - check.errors : 0;
    const rows = check?.rows.filter((row) => !filter || row.outcome === filter) ?? [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Import Excel')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Importer des employés depuis Excel')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t(
                            'Une ligne par employé. Un employé déjà présent (même e-mail ou même matricule) est mis à jour ; les cellules vides ne changent rien. Le même fichier peut être importé plusieurs fois sans créer de doublon.',
                        )}
                    </p>
                </div>
                {(errors.file || errors.invite) && (
                    <div
                        role="alert"
                        className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300"
                    >
                        {errors.file || errors.invite}
                    </div>
                )}

                {imported && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CheckCircle2 className="h-5 w-5 text-green-700 dark:text-green-400" /> {t('Import terminé')}
                            </CardTitle>
                            <CardDescription>
                                {imported.run.file_name}
                                {imported.departments > 0 ? t(', :p0 département(s) créé(s)', { p0: imported.departments }) : ''}.
                                {imported.created.length > 0 &&
                                    t(
                                        " Les nouveaux employés n'ont pas encore de mot de passe : envoyez-leur une invitation (lien valable 7 jours).",
                                    )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <Reconciliation counts={imported.run} />
                            {imported.run.has_rejects && (
                                <div className="flex flex-col gap-2 rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-900 sm:flex-row sm:items-center sm:justify-between dark:border-orange-900 dark:bg-orange-950 dark:text-orange-200">
                                    <p>
                                        {t(
                                            ":count ligne(s) rejetée(s) n'ont pas été importées : corrigez-les dans le fichier des rejets, puis envoyez ce fichier.",
                                            { count: imported.run.errors },
                                        )}
                                    </p>
                                    <Button variant="outline" asChild>
                                        <a href={`/admin/import/historique/${imported.run.id}/rejets`}>
                                            <Download className="me-2 h-4 w-4" /> {t('Fichier des rejets')}
                                        </a>
                                    </Button>
                                </div>
                            )}
                            {imported.created.length > 0 && (
                                <>
                                    <ul className="text-muted-foreground max-h-48 overflow-y-auto text-sm">
                                        {imported.created.map((user) => (
                                            <li key={user.id}>
                                                {user.name} · {user.email}
                                            </li>
                                        ))}
                                    </ul>
                                    <Button onClick={() => invite(imported.created.map((user) => user.id))} disabled={inviting}>
                                        <Mail className="me-2 h-4 w-4" /> {t('Envoyer les invitations')}
                                    </Button>
                                </>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('1. Télécharger le modèle')}</CardTitle>
                            <CardDescription>
                                {t("Remplissez la feuille « Employés » ; un exemple et le mode d'emploi sont dans les autres feuilles.")}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button variant="outline" asChild>
                                <a href="/admin/import/modele">
                                    <FileSpreadsheet className="me-2 h-4 w-4" /> {t('Modèle Excel')}
                                </a>
                            </Button>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('2. Envoyer le fichier')}</CardTitle>
                            <CardDescription>
                                {t("Une simulation montre d'abord ce que l'import fera de chaque ligne : rien n'est enregistré.")}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="flex flex-col gap-2 sm:flex-row">
                                <Input
                                    ref={fileInput}
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    aria-label={t('Fichier Excel')}
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                    required
                                />
                                <Button type="submit" disabled={upload.processing}>
                                    <Upload className="me-2 h-4 w-4" /> {t('Simuler')}
                                </Button>
                            </form>
                            <InputError message={upload.errors.file} className="mt-2" />
                        </CardContent>
                    </Card>
                </div>

                {check?.file_error && (
                    <div
                        role="alert"
                        className="flex items-start gap-3 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300"
                    >
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <p>{check.file_error}</p>
                    </div>
                )}

                {check && !check.file_error && (
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div className="space-y-1.5">
                                <CardTitle>{t('3. Simulation')}</CardTitle>
                                <CardDescription>
                                    {t("Rien n'est encore enregistré.")}
                                    {check.new_departments.length > 0 &&
                                        ' ' + t('Départements à créer : :names.', { names: check.new_departments.join(', ') })}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {check.errors > 0 && (
                                    <Button variant="outline" asChild>
                                        <a href={`/admin/import/${token}/rejets`}>
                                            <Download className="me-2 h-4 w-4" /> {t('Fichier des rejets')}
                                        </a>
                                    </Button>
                                )}
                                <Button onClick={confirm} disabled={valid === 0 || importing}>
                                    {importing
                                        ? t('Import en cours…')
                                        : check.errors > 0
                                          ? t('Importer les :count ligne(s) valides', { count: valid })
                                          : t('Importer :count employé(s)', { count: valid })}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <Reconciliation counts={check} filter={filter} onFilter={setFilter} />
                            {already_imported_at && (
                                <p className="text-muted-foreground flex items-center gap-2 text-sm">
                                    <Info className="h-4 w-4 shrink-0" />
                                    {t('Ce fichier a déjà été importé le :date.', { date: dateTime(already_imported_at) })}
                                </p>
                            )}
                            {check.errors > 0 ? (
                                <p className="text-sm text-red-700 dark:text-red-400">
                                    {t(
                                        'Corrigez le fichier et envoyez-le à nouveau, ou importez les lignes valides : les lignes rejetées ne seront pas enregistrées et resteront dans le fichier des rejets.',
                                    )}
                                </p>
                            ) : (
                                <p className="text-sm text-green-700 dark:text-green-400">{t('Aucune erreur : vous pouvez importer.')}</p>
                            )}
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Ligne')}</TableHead>
                                            <TableHead>{t('Employé')}</TableHead>
                                            <TableHead>{t('Résultat')}</TableHead>
                                            <TableHead>{t('Département')}</TableHead>
                                            <TableHead>{t('Responsable')}</TableHead>
                                            <TableHead>{t('Solde d’ouverture')}</TableHead>
                                            <TableHead>{t('Erreurs / remarques')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow key={row.line} className={row.errors.length > 0 ? 'bg-red-50/60 dark:bg-red-950/30' : ''}>
                                                <TableCell className="tabular-nums">{row.line}</TableCell>
                                                <TableCell>
                                                    <div className="font-medium">{row.name || '—'}</div>
                                                    <div className="text-muted-foreground text-xs">{row.email}</div>
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">{t(OUTCOMES.find((o) => o.value === row.outcome)!.badge)}</Badge>
                                                    {row.changes.length > 0 && (
                                                        <div className="text-muted-foreground mt-1 max-w-48 text-xs">{row.changes.join(', ')}</div>
                                                    )}
                                                </TableCell>
                                                <TableCell>{row.department_name ?? '—'}</TableCell>
                                                <TableCell>{row.manager_name ?? '—'}</TableCell>
                                                <TableCell className="text-xs">
                                                    {row.opening ? (
                                                        <>
                                                            <div>{t('Report : :days j', { days: formatDays(row.opening.carried) })}</div>
                                                            <div>{t('Déjà pris : :days j', { days: formatDays(row.opening.taken) })}</div>
                                                        </>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {row.errors.map((error) => (
                                                        <p key={error} className="text-red-700 dark:text-red-400">
                                                            {error}
                                                        </p>
                                                    ))}
                                                    {row.warnings.map((warning) => (
                                                        <p key={warning} className="text-orange-700 dark:text-orange-400">
                                                            {warning}
                                                        </p>
                                                    ))}
                                                    {row.errors.length === 0 && row.warnings.length === 0 && (
                                                        <span className="text-green-700 dark:text-green-400">{t('OK')}</span>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {history.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Derniers imports')}</CardTitle>
                            <CardDescription>
                                {t('Les fichiers de rejets contiennent des données personnelles : ils sont supprimés après :days jours.', {
                                    days: keep_days,
                                })}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Date')}</TableHead>
                                        <TableHead>{t('Fichier')}</TableHead>
                                        <TableHead>{t('Par')}</TableHead>
                                        <TableHead className="text-end">{t('Lignes lues')}</TableHead>
                                        {OUTCOMES.map((outcome) => (
                                            <TableHead key={outcome.value} className="text-end">
                                                {t(outcome.label)}
                                            </TableHead>
                                        ))}
                                        <TableHead>{t('Rejets')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {history.map((run) => (
                                        <TableRow key={run.id}>
                                            <TableCell className="whitespace-nowrap">{dateTime(run.date)}</TableCell>
                                            <TableCell className="max-w-56 truncate" title={run.file_name}>
                                                {run.file_name}
                                            </TableCell>
                                            <TableCell>{run.user ?? '—'}</TableCell>
                                            <TableCell className="text-end tabular-nums">{run.read}</TableCell>
                                            {OUTCOMES.map((outcome) => (
                                                <TableCell key={outcome.value} className="text-end tabular-nums">
                                                    {run[outcome.count]}
                                                </TableCell>
                                            ))}
                                            <TableCell>
                                                {run.has_rejects ? (
                                                    <a href={`/admin/import/historique/${run.id}/rejets`} className="underline">
                                                        {t('Télécharger')}
                                                    </a>
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Colonnes du modèle')}</CardTitle>
                        <CardDescription>
                            {t(
                                "Les colonnes peuvent être dans n'importe quel ordre ; seules les trois premières sont obligatoires. Les données sont ensuite visibles sur la fiche de chaque employé (",
                            )}
                            <Link href="/admin/users" className="underline">
                                {t('Gestion des employés')}
                            </Link>
                            ).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            {columns.map((column) => (
                                <div key={column.heading} className="flex gap-2">
                                    <dt className="font-medium">
                                        {column.heading}
                                        {column.required ? ' *' : ''}
                                    </dt>
                                    {column.hint && <dd className="text-muted-foreground">— {column.hint}</dd>}
                                </div>
                            ))}
                        </dl>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
