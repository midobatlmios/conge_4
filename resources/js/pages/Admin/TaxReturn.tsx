import { formatDate } from '@/components/employees/personal-data';
import EmptyState from '@/components/empty-state';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { selectClass } from '@/components/training/training';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Download, FileCode, FileSpreadsheet, Landmark } from 'lucide-react';
import { FormEvent } from 'react';

type Line = {
    user_id: number;
    trainee: boolean;
    last_name: string;
    first_name: string;
    months: number;
    paid: number;
    exempt: number;
    gross: number;
    professional_expenses: number;
    contributions: number;
    taxable: number;
    ir: number;
};
type Payment = { paid_on?: string | null; reference?: string | null; receipt?: string | null };
type Details = {
    commune_code: string | null;
    business_tax_id: string | null;
    payment_method: string;
    rate_codes: Record<string, string | null>;
    payments: Record<string, Payment>;
    filed_on: string | null;
    filed_reference: string | null;
};

interface TaxReturnProps {
    year: number;
    years: number[];
    deadline: string;
    lines: Line[];
    /** Rates of professional expenses used in the year ("35", "25"): each needs its code. */
    rates: string[];
    /** IR withheld by month, "01" to "12". */
    withheld: Record<string, number>;
    gaps: { months: string[]; people: { user_id: number; name: string; missing: string[] }[]; departures: string[] };
    missingForXml: string[];
    details: Details;
    methods: Record<string, string>;
}

const monthName = (iso: string) => new Date(`${iso}-01T00:00:00`).toLocaleDateString(intlLocale(), { month: 'long' });
/** Without the currency: the table is wide, its description says DH. */
const amount = (value: number) => value.toLocaleString(intlLocale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const sum = (lines: Line[], key: 'paid' | 'exempt' | 'gross' | 'professional_expenses' | 'contributions' | 'taxable' | 'ir') =>
    lines.reduce((total, line) => total + line[key], 0);
const columns = [
    ['Brut versé', 'paid'],
    ['Exonéré', 'exempt'],
    ['Frais professionnels', 'professional_expenses'],
    ['Cotisations', 'contributions'],
    ['Net imposable', 'taxable'],
    ['IR retenu', 'ir'],
] as const;

/** Yearly tax return on salaries (état 9421): figures of the validated payslips, codes, payments, files. */
export default function TaxReturn({ year, years, deadline, lines, rates, withheld, gaps, missingForXml, details, methods }: TaxReturnProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Déclaration annuelle IR'), href: '/admin/declaration-ir' },
    ];
    const hasGaps = gaps.months.length > 0 || gaps.people.length > 0 || gaps.departures.length > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Déclaration annuelle IR')} />
            <div className="container mx-auto max-w-6xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Déclaration annuelle IR :year', { year })}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t('Traitements et salaires (état 9421), à partir des bulletins validés.')}{' '}
                            {details.filed_on
                                ? t('Déposée le :date.', { date: formatDate(details.filed_on) })
                                : t('À déposer sur Simpl-IR avant le :date.', { date: formatDate(deadline) })}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <select
                            aria-label={t('Année')}
                            className={selectClass}
                            value={year}
                            onChange={(event) => router.get('/admin/declaration-ir', { year: event.target.value })}
                        >
                            {years.map((option) => (
                                <option key={option} value={option}>
                                    {option}
                                </option>
                            ))}
                        </select>
                        {lines.length > 0 && (
                            <Button variant="outline" asChild>
                                <a href={`/admin/declaration-ir/${year}/excel`}>
                                    <FileSpreadsheet className="me-2 h-4 w-4" /> {t('Excel')}
                                </a>
                            </Button>
                        )}
                        {missingForXml.length === 0 && (
                            <Button asChild>
                                <a href={`/admin/declaration-ir/${year}/xml`}>
                                    <FileCode className="me-2 h-4 w-4" /> {t('Fichier Simpl-IR (XML)')}
                                </a>
                            </Button>
                        )}
                    </div>
                </div>

                {lines.length === 0 ? (
                    <Card>
                        <CardContent className="pt-6">
                            <EmptyState
                                icon={Landmark}
                                title={t('Aucune paie validée en :year', { year })}
                                description={t('La déclaration se remplit à partir des mois de paie validés.')}
                            />
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        {(hasGaps || missingForXml.length > 0) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2">
                                        <AlertTriangle className="h-4 w-4 text-orange-600" /> {t('À compléter ou à vérifier')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ul className="list-disc space-y-2 ps-5 text-sm">
                                        {missingForXml.length > 0 && (
                                            <li>
                                                {t('Pour créer le fichier XML, il manque : :list.', {
                                                    list: missingForXml.map((item) => t(item)).join(', '),
                                                })}
                                            </li>
                                        )}
                                        {gaps.months.length > 0 && (
                                            <li>{t('Mois sans paie validée : :list.', { list: gaps.months.map(monthName).join(', ') })}</li>
                                        )}
                                        {gaps.departures.length > 0 && (
                                            <li>
                                                {t(
                                                    'Soldes de tout compte de l’année, payés hors bulletin et donc absents de ces montants : :list. Ajoutez leur part imposable à la main.',
                                                    { list: gaps.departures.join(', ') },
                                                )}
                                            </li>
                                        )}
                                        {gaps.people.map((person) => (
                                            <li key={person.user_id}>
                                                <Link href={`/admin/users/${person.user_id}`} className="underline underline-offset-2">
                                                    {person.name}
                                                </Link>
                                                {t(' : ')}
                                                {person.missing.map((item) => t(item)).join(', ')}
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Montants par personne')}</CardTitle>
                                <CardDescription>
                                    {t(
                                        'Montants en DH. Le nom est découpé après le premier mot (prénom, puis nom) : corrigez les prénoms composés sur Simpl-IR. Les remboursements de frais ne sont pas un revenu et n’y figurent pas.',
                                    )}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>{t('Nom')}</TableHead>
                                                <TableHead>{t('Prénom')}</TableHead>
                                                <TableHead className="text-end">{t('Mois')}</TableHead>
                                                {columns.map(([label, key]) => (
                                                    <TableHead key={key} className="text-end">
                                                        {t(label)}
                                                    </TableHead>
                                                ))}
                                                <TableHead className="sr-only">{t('Récapitulatif')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {lines.map((line) => (
                                                <TableRow key={`${line.user_id}-${line.trainee}`}>
                                                    <TableCell className="font-medium">{line.last_name}</TableCell>
                                                    <TableCell>
                                                        {line.first_name} {line.trainee && <Badge variant="outline">{t('Stagiaire')}</Badge>}
                                                    </TableCell>
                                                    <TableCell className="text-end tabular-nums">{line.months}</TableCell>
                                                    {columns.map(([, key]) => (
                                                        <TableCell key={key} className="text-end whitespace-nowrap tabular-nums">
                                                            {amount(line[key])}
                                                        </TableCell>
                                                    ))}
                                                    <TableCell className="text-end">
                                                        <Button variant="ghost" size="icon" asChild>
                                                            <a
                                                                href={`/admin/declaration-ir/${year}/employes/${line.user_id}/pdf`}
                                                                aria-label={t('Récapitulatif annuel de :name (PDF)', {
                                                                    name: `${line.first_name} ${line.last_name}`.trim(),
                                                                })}
                                                            >
                                                                <Download className="h-4 w-4" />
                                                            </a>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                            <TableRow className="font-semibold">
                                                <TableCell colSpan={3}>{t('Total')}</TableCell>
                                                {columns.map(([, key]) => (
                                                    <TableCell key={key} className="text-end whitespace-nowrap tabular-nums">
                                                        {amount(sum(lines, key))}
                                                    </TableCell>
                                                ))}
                                                <TableCell />
                                            </TableRow>
                                        </TableBody>
                                    </Table>
                                </div>
                            </CardContent>
                        </Card>

                        <DetailsForm key={year} year={year} details={details} rates={rates} withheld={withheld} methods={methods} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}

function DetailsForm({ year, details, rates, withheld, methods }: Pick<TaxReturnProps, 'year' | 'details' | 'rates' | 'withheld' | 'methods'>) {
    const form = useForm({
        commune_code: details.commune_code ?? '',
        business_tax_id: details.business_tax_id ?? '',
        payment_method: details.payment_method,
        rate_codes: Object.fromEntries(rates.map((rate) => [rate, details.rate_codes[rate] ?? ''])) as Record<string, string>,
        payments: Object.fromEntries(
            Object.keys(withheld).map((month) => [
                month,
                {
                    paid_on: details.payments[month]?.paid_on ?? '',
                    reference: details.payments[month]?.reference ?? '',
                    receipt: details.payments[month]?.receipt ?? '',
                },
            ]),
        ) as Record<string, { paid_on: string; reference: string; receipt: string }>,
        filed_on: details.filed_on ?? '',
        filed_reference: details.filed_reference ?? '',
    });
    const { data, setData, processing } = form;
    // Nested fields come back as "payments.01.paid_on".
    const errors = form.errors as Record<string, string>;
    const months = Object.keys(withheld)
        .sort()
        .filter((month) => withheld[month] > 0);
    const setPayment = (month: string, change: Partial<(typeof data.payments)[string]>) =>
        setData('payments', { ...data.payments, [month]: { ...data.payments[month], ...change } });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/declaration-ir/${year}`, { preserveScroll: true });
    };
    const error = (key: string) => errors[key] && <p className="text-sm text-red-700 dark:text-red-400">{errors[key]}</p>;

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>{t('Codes du fichier Simpl-IR')}</CardTitle>
                    <CardDescription>
                        {t(
                            'Prenez ces codes dans les listes de la DGI (cahier des charges EDI, annexe 2). Le format du fichier suit une version ancienne du cahier des charges : importez-le d’abord sur Simpl-IR et vérifiez le brouillon avant de le valider.',
                        )}
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="space-y-1.5">
                        <Label htmlFor="commune_code">{t('Code commune')}</Label>
                        <Input id="commune_code" value={data.commune_code} onChange={(e) => setData('commune_code', e.target.value)} maxLength={20} />
                        {error('commune_code')}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="business_tax_id">{t('Identifiant de taxe professionnelle')}</Label>
                        <Input
                            id="business_tax_id"
                            value={data.business_tax_id}
                            onChange={(e) => setData('business_tax_id', e.target.value)}
                            maxLength={20}
                        />
                        {error('business_tax_id')}
                    </div>
                    {rates.map((rate) => (
                        <div key={rate} className="space-y-1.5">
                            <Label htmlFor={`rate-${rate}`}>{t('Code du taux de frais professionnels :rate %', { rate })}</Label>
                            <Input
                                id={`rate-${rate}`}
                                value={data.rate_codes[rate]}
                                onChange={(e) => setData('rate_codes', { ...data.rate_codes, [rate]: e.target.value })}
                                maxLength={20}
                            />
                            {error(`rate_codes.${rate}`)}
                        </div>
                    ))}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{t('Versements mensuels de l’IR')}</CardTitle>
                    <CardDescription>{t('Seuls les mois avec une date de versement sont inscrits dans le fichier.')}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex items-center gap-2">
                        <Label htmlFor="payment_method">{t('Moyen de paiement')}</Label>
                        <select
                            id="payment_method"
                            className={selectClass}
                            value={data.payment_method}
                            onChange={(e) => setData('payment_method', e.target.value)}
                        >
                            {Object.entries(methods).map(([code, label]) => (
                                <option key={code} value={code}>
                                    {t(label)}
                                </option>
                            ))}
                        </select>
                    </div>
                    {months.length === 0 ? (
                        <p className="text-muted-foreground text-sm">{t('Aucun impôt retenu cette année.')}</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Mois')}</TableHead>
                                        <TableHead className="text-end">{t('IR retenu')}</TableHead>
                                        <TableHead>{t('Versé le')}</TableHead>
                                        <TableHead>{t('Référence')}</TableHead>
                                        <TableHead>{t('N° de quittance')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {months.map((month) => {
                                        const label = monthName(`${year}-${month}`);
                                        return (
                                            <TableRow key={month}>
                                                <TableCell className="first-letter:uppercase">{label}</TableCell>
                                                <TableCell className="text-end whitespace-nowrap tabular-nums">
                                                    {formatMoney(withheld[month])}
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        type="date"
                                                        className="w-40"
                                                        aria-label={t('Date du versement de :month', { month: label })}
                                                        value={data.payments[month].paid_on}
                                                        onChange={(e) => setPayment(month, { paid_on: e.target.value })}
                                                    />
                                                    {error(`payments.${month}.paid_on`)}
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className="min-w-32"
                                                        maxLength={60}
                                                        aria-label={t('Référence du versement de :month', { month: label })}
                                                        value={data.payments[month].reference}
                                                        onChange={(e) => setPayment(month, { reference: e.target.value })}
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className="min-w-32"
                                                        maxLength={60}
                                                        aria-label={t('Quittance du versement de :month', { month: label })}
                                                        value={data.payments[month].receipt}
                                                        onChange={(e) => setPayment(month, { receipt: e.target.value })}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{t('Dépôt')}</CardTitle>
                    <CardDescription>{t('À noter une fois la déclaration validée et signée sur Simpl-IR.')}</CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1.5">
                        <Label htmlFor="filed_on">{t('Déposée le')}</Label>
                        <Input id="filed_on" type="date" value={data.filed_on} onChange={(e) => setData('filed_on', e.target.value)} />
                        {error('filed_on')}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="filed_reference">{t('Référence du dépôt')}</Label>
                        <Input
                            id="filed_reference"
                            maxLength={60}
                            value={data.filed_reference}
                            onChange={(e) => setData('filed_reference', e.target.value)}
                        />
                        {error('filed_reference')}
                    </div>
                </CardContent>
            </Card>

            <div className="flex justify-end">
                <Button type="submit" disabled={processing}>
                    {t('Enregistrer')}
                </Button>
            </div>
        </form>
    );
}
