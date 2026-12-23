import { confirmAction } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { useBrand } from '@/lib/brand';
import { intlLocale, useLocale, useT } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CalendarClock, Check, Download, Info } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Cycle = 'monthly' | 'yearly';

interface Invoice {
    /** The day it is issued. */
    date: string;
    kind: 'month' | 'year';
    from: string;
    to: string;
    employees: number;
    price: number;
    months: number;
    amount: number;
}

/** An invoice already issued (8.34). */
interface IssuedInvoice {
    id: number;
    number: string;
    kind: 'month' | 'year' | 'adjustment';
    from: string;
    to: string;
    employees: number;
    amount: number;
    issued_on: string;
    due_on: string;
    status: 'paid' | 'due' | 'late';
    paid_on: string | null;
}

interface Props {
    company: {
        name: string;
        address: string;
        signed_up_on: string | null;
        cycle: Cycle;
        /** Yearly: the paid year in progress. */
        year: { from: string; to: string } | null;
        /** A change of cycle waiting for the next renewal. */
        pending: { cycle: Cycle; on: string } | null;
        renewal: string;
    };
    prices: Record<Cycle, number>;
    employees: number;
    invoices: Invoice[];
    issued: IssuedInvoice[];
    /** The account is being closed (8.36). */
    closure: { requested_at: string | null; requested_by: string | null; deletion_on: string } | null;
    closureDays: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Abonnement', href: '/admin/abonnement' },
];

/** The company's plan, active employees and next invoices (Administrateur only). */
export default function Subscription({ company, prices, employees, invoices, issued, closure, closureDays }: Props) {
    // A support visit (8.32) never downloads the company's data.
    const { support } = usePage<{ support: object | null }>().props;
    const t = useT();
    const locale = useLocale();
    const brand = useBrand();

    const date = (iso: string, month = false) =>
        new Date(`${iso}T00:00:00`).toLocaleDateString(
            intlLocale(locale),
            month ? { month: 'long', year: 'numeric' } : { day: 'numeric', month: 'long', year: 'numeric' },
        );
    const dh = (n: number) => `${new Intl.NumberFormat(intlLocale(locale)).format(n)} ${t('DH')}`;
    const cycleLabel = (c: Cycle) => (c === 'monthly' ? t('Paiement mensuel') : t('Paiement annuel'));
    // The cycle the company will be on after the next renewal.
    const chosen = company.pending?.cycle ?? company.cycle;

    const [closing, setClosing] = useState(false);
    const closeForm = useForm({ password: '' });
    const close = (event: FormEvent) => {
        event.preventDefault();
        closeForm.post(route('admin.subscription.closure.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setClosing(false);
                closeForm.reset();
            },
        });
    };

    const choose = async (cycle: Cycle) => {
        if (cycle === chosen) return;
        const cancelling = cycle === company.cycle;
        const ok = await confirmAction({
            title: cancelling
                ? t('Garder le :cycle ?', { cycle: cycleLabel(cycle).toLowerCase() })
                : t('Passer au :cycle ?', { cycle: cycleLabel(cycle).toLowerCase() }),
            description: cancelling
                ? t('Le changement prévu est annulé.')
                : t('Le changement prend effet le :date, au prochain renouvellement.', { date: date(company.renewal) }),
            confirmLabel: t('Confirmer'),
        });
        if (ok) router.put(route('admin.subscription.cycle'), { cycle }, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Abonnement')} />
            <div className="grid gap-4 p-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>{t('Votre formule')}</CardTitle>
                        <CardDescription>{t('Tous les modules, facturés par employé actif.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <dt className="text-muted-foreground text-sm">{t('Paiement')}</dt>
                                <dd className="font-medium">
                                    {cycleLabel(company.cycle)} · {dh(prices[company.cycle])} {t('par employé actif et par mois')}
                                </dd>
                            </div>
                            {company.year && (
                                <div>
                                    <dt className="text-muted-foreground text-sm">{t('Année payée en cours')}</dt>
                                    <dd className="font-medium">
                                        {t('Du :from au :to', { from: date(company.year.from), to: date(company.year.to) })}
                                    </dd>
                                </div>
                            )}
                            <div>
                                <dt className="text-muted-foreground text-sm">{t('Adresse de votre espace')}</dt>
                                <dd className="font-medium" dir="ltr">
                                    {company.address.replace(/^https?:\/\//, '').replace(/\/$/, '')}
                                </dd>
                            </div>
                            {company.signed_up_on && (
                                <div>
                                    <dt className="text-muted-foreground text-sm">{t('Client depuis le')}</dt>
                                    <dd className="font-medium">{date(company.signed_up_on)}</dd>
                                </div>
                            )}
                        </dl>
                        {company.pending && (
                            <div className="bg-muted/50 flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm" role="status">
                                <CalendarClock className="size-4 shrink-0" aria-hidden />
                                <span className="flex-1">
                                    {t('Passage au :cycle le :date.', {
                                        cycle: cycleLabel(company.pending.cycle).toLowerCase(),
                                        date: date(company.pending.on),
                                    })}
                                </span>
                                <Button variant="outline" size="sm" onClick={() => choose(company.cycle)}>
                                    {t('Annuler ce changement')}
                                </Button>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Employés actifs')}</CardTitle>
                        <CardDescription>{t('Comptes ouverts aujourd’hui. Les comptes désactivés ne sont pas facturés.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <p className="text-4xl font-semibold tracking-tight">{new Intl.NumberFormat(intlLocale(locale)).format(employees)}</p>
                    </CardContent>
                </Card>

                <Card className="lg:col-span-3">
                    <CardHeader>
                        <CardTitle>{t('Prochaines factures')}</CardTitle>
                        <CardDescription>{t('Estimation calculée avec vos employés actifs d’aujourd’hui.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Émise le')}</TableHead>
                                    <TableHead>{t('Période')}</TableHead>
                                    <TableHead>{t('Calcul')}</TableHead>
                                    <TableHead className="text-end">{t('Montant estimé')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {invoices.map((invoice) => (
                                    <TableRow key={`${invoice.kind}-${invoice.from}`}>
                                        <TableCell>{date(invoice.date)}</TableCell>
                                        <TableCell>
                                            {invoice.kind === 'month'
                                                ? t('Mois de :month', { month: date(invoice.from, true) })
                                                : t('Du :from au :to', { from: date(invoice.from), to: date(invoice.to) })}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {invoice.months > 1
                                                ? t(':employees employés × :price × :months mois', {
                                                      employees: invoice.employees,
                                                      price: dh(invoice.price),
                                                      months: invoice.months,
                                                  })
                                                : t(':employees employés × :price', { employees: invoice.employees, price: dh(invoice.price) })}
                                        </TableCell>
                                        <TableCell className="text-end font-semibold">{dh(invoice.amount)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        {company.cycle === 'yearly' && !company.pending && (
                            <p className="text-muted-foreground mt-3 flex items-start gap-2 text-sm">
                                <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
                                {t('Les employés ajoutés en cours d’année sont facturés en plus, pour les mois restants.')}
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card className="lg:col-span-3">
                    <CardHeader>
                        <CardTitle>{t('Vos factures')}</CardTitle>
                        <CardDescription>{t('Chaque facture se télécharge en PDF.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {issued.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {t('Aucune facture pour l’instant. La première sera émise à la fin de votre première période.')}
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Numéro')}</TableHead>
                                        <TableHead>{t('Émise le')}</TableHead>
                                        <TableHead>{t('Période')}</TableHead>
                                        <TableHead className="text-end">{t('Employés')}</TableHead>
                                        <TableHead className="text-end">{t('Montant')}</TableHead>
                                        <TableHead>{t('Échéance')}</TableHead>
                                        <TableHead>{t('Statut')}</TableHead>
                                        <TableHead>
                                            <span className="sr-only">{t('PDF')}</span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {issued.map((invoice) => (
                                        <TableRow key={invoice.id}>
                                            <TableCell className="font-medium tabular-nums" dir="ltr">
                                                {invoice.number}
                                            </TableCell>
                                            <TableCell>{date(invoice.issued_on)}</TableCell>
                                            <TableCell>
                                                {invoice.kind === 'month'
                                                    ? t('Mois de :month', { month: date(invoice.from, true) })
                                                    : invoice.kind === 'year'
                                                      ? t('Du :from au :to', { from: date(invoice.from), to: date(invoice.to) })
                                                      : t('Complément : employés ajoutés, du :from au :to', {
                                                            from: date(invoice.from),
                                                            to: date(invoice.to),
                                                        })}
                                            </TableCell>
                                            <TableCell className="text-end tabular-nums">{invoice.employees}</TableCell>
                                            <TableCell className="text-end font-semibold">{dh(invoice.amount)}</TableCell>
                                            <TableCell>{date(invoice.due_on)}</TableCell>
                                            <TableCell>
                                                {invoice.status === 'paid' ? (
                                                    <Badge variant="secondary">{t('Payée le :date', { date: date(invoice.paid_on!) })}</Badge>
                                                ) : invoice.status === 'late' ? (
                                                    <Badge variant="destructive">{t('En retard')}</Badge>
                                                ) : (
                                                    <Badge variant="outline">{t('À régler')}</Badge>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-end">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <a href={route('admin.subscription.invoice', invoice.id)} download>
                                                        <Download className="size-4" aria-hidden />
                                                        {t('Télécharger')}
                                                        <span className="sr-only">{invoice.number}</span>
                                                    </a>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                <Card className="lg:col-span-3">
                    <CardHeader>
                        <CardTitle>{t('Changer de formule')}</CardTitle>
                        <CardDescription>
                            {t('Le changement prend effet au prochain renouvellement, le :date.', { date: date(company.renewal) })}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2">
                        {(['monthly', 'yearly'] as Cycle[]).map((cycle) => {
                            const selected = chosen === cycle;
                            return (
                                <button
                                    key={cycle}
                                    type="button"
                                    onClick={() => choose(cycle)}
                                    aria-pressed={selected}
                                    className={`flex flex-col items-start gap-1 rounded-lg border p-4 text-start transition hover:-translate-y-0.5 hover:shadow-sm motion-reduce:transition-none ${
                                        selected ? 'ring-1' : ''
                                    }`}
                                    style={selected ? { borderColor: brand.color, ['--tw-ring-color' as string]: brand.color } : undefined}
                                >
                                    <span className="flex w-full items-center gap-2 text-sm font-medium">
                                        {cycleLabel(cycle)}
                                        {selected && <Check className="ms-auto size-4" style={{ color: brand.color }} aria-hidden />}
                                    </span>
                                    <span className="text-2xl font-semibold">{dh(prices[cycle])}</span>
                                    <span className="text-muted-foreground text-xs">{t('par employé actif et par mois')}</span>
                                    <span className="text-muted-foreground mt-1 text-sm">
                                        {t('Pour vos :count employés : :amount par an', {
                                            count: employees,
                                            amount: dh(employees * prices[cycle] * 12),
                                        })}
                                    </span>
                                </button>
                            );
                        })}
                    </CardContent>
                </Card>
                <Card className="lg:col-span-3">
                    <CardHeader>
                        <CardTitle>{t('Vos données et la fermeture du compte')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Téléchargez à tout moment toutes les données de votre entreprise : un fichier CSV par table et les documents déposés.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <div>
                            {support ? (
                                <p className="text-muted-foreground text-sm">
                                    {t('Le support ne peut pas télécharger les données de l’entreprise.')}
                                </p>
                            ) : (
                                <Button variant="outline" asChild>
                                    <a href={route('admin.subscription.export')} download>
                                        <Download className="size-4" aria-hidden />
                                        {t('Télécharger toutes les données (ZIP)')}
                                    </a>
                                </Button>
                            )}
                        </div>
                        {closure ? (
                            <div
                                className="flex flex-wrap items-center gap-3 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-950 dark:border-red-900 dark:bg-red-950 dark:text-red-100"
                                role="status"
                            >
                                <span className="flex-1">
                                    {t('Fermeture demandée par :name : toutes les données seront supprimées le :date.', {
                                        name: closure.requested_by ?? '—',
                                        date: date(closure.deletion_on),
                                    })}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => router.delete(route('admin.subscription.closure.destroy'), { preserveScroll: true })}
                                >
                                    {t('Annuler la fermeture')}
                                </Button>
                            </div>
                        ) : (
                            <div className="flex flex-wrap items-center gap-3 border-t pt-4 text-sm">
                                <span className="text-muted-foreground flex-1">
                                    {t(
                                        'Fermer le compte supprime toutes les données :days jours plus tard. D’ici là, vous pouvez annuler et tout télécharger.',
                                        {
                                            days: closureDays,
                                        },
                                    )}
                                </span>
                                <Button variant="destructive" onClick={() => setClosing(true)}>
                                    {t('Fermer le compte')}
                                </Button>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
            {closing && (
                <Dialog open onOpenChange={(open) => !open && setClosing(false)}>
                    <DialogContent>
                        <form onSubmit={close} className="grid gap-4">
                            <DialogHeader>
                                <DialogTitle>{t('Fermer le compte de :name ?', { name: company.name })}</DialogTitle>
                                <DialogDescription>
                                    {t(
                                        'Toutes les données (employés, congés, paie, documents…) seront supprimées définitivement dans :days jours. Téléchargez-les avant. Les factures déjà émises restent dues.',
                                        {
                                            days: closureDays,
                                        },
                                    )}
                                </DialogDescription>
                            </DialogHeader>
                            <div className="grid gap-2">
                                <Label htmlFor="close-password">{t('Votre mot de passe')}</Label>
                                <Input
                                    id="close-password"
                                    type="password"
                                    autoComplete="current-password"
                                    value={closeForm.data.password}
                                    onChange={(e) => closeForm.setData('password', e.target.value)}
                                    required
                                />
                                <InputError message={closeForm.errors.password} />
                            </div>
                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setClosing(false)}>
                                    {t('Annuler')}
                                </Button>
                                <Button type="submit" variant="destructive" disabled={closeForm.processing}>
                                    {t('Fermer le compte')}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </AppLayout>
    );
}
