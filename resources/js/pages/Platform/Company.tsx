import { confirmAction } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import PlatformLayout from '@/layouts/platform-layout';
import { useSingleAddress } from '@/lib/single-address';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, ExternalLink } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface CompanyProps {
    company: {
        id: number;
        name: string;
        slug: string;
        url: string;
        status: string;
        billing_cycle: string;
        next_billing_cycle: string | null;
        next_billing_cycle_on: string | null;
        signed_up_at: string | null;
        last_active_at: string | null;
        suspended_at: string | null;
        deletion_on: string | null;
        closed_at: string | null;
        support_access_until: string | null;
    };
    users: { accounts: number; active_employees: number; signed_in_recently: number; last_login_at: string | null };
    usage: { months: string[]; modules: { label: string; counts: number[]; total: number }[] };
    invoices: {
        id: number;
        number: string;
        kind: string;
        from: string;
        to: string;
        employees: number;
        unit_price: number;
        months: number;
        amount: number;
        issued_on: string;
        due_on: string;
        status: 'paid' | 'due' | 'late';
        paid_on: string | null;
        payment_method: string | null;
        payment_reference: string | null;
        paid_recorded_by: string | null;
    }[];
    overdue: string | null;
    paymentMethods: Record<string, string>;
    activeUserDays: number;
    statuses: Record<string, string>;
    cycles: Record<string, string>;
}

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', year: 'numeric' }) : '—');

const dateTime = (iso: string) => new Date(iso).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });

const day = (ymd: string) => date(`${ymd}T00:00:00`);

const dirhams = (amount: number) => `${amount.toLocaleString('fr-FR')} DH`;

const monthLabel = (ym: string) => new Date(`${ym}-01T00:00:00`).toLocaleDateString('fr-FR', { month: 'short', year: '2-digit' });

type InvoiceRow = CompanyProps['invoices'][number];

const selectClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

/** Records a payment received outside the app (8.35). */
function PayInvoiceDialog({
    companyId,
    invoice,
    methods,
    onClose,
}: {
    companyId: number;
    invoice: InvoiceRow;
    methods: Record<string, string>;
    onClose: () => void;
}) {
    const form = useForm({ paid_on: new Date().toISOString().slice(0, 10), method: Object.keys(methods)[0] ?? '', reference: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('platform.companies.invoice.paid', [companyId, invoice.id]), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Facture {invoice.number} payée</DialogTitle>
                        <DialogDescription>
                            {dirhams(invoice.amount)} · échéance le {day(invoice.due_on)}. Si l’espace était en lecture seule pour cette facture, il
                            se rouvre tout de suite.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="paid_on">Date de paiement</Label>
                        <Input
                            id="paid_on"
                            type="date"
                            value={form.data.paid_on}
                            onChange={(e) => form.setData('paid_on', e.target.value)}
                            required
                        />
                        <InputError message={form.errors.paid_on} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="method">Moyen de paiement</Label>
                        <select id="method" className={selectClass} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
                            {Object.entries(methods).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.method} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="reference">Référence (facultatif)</Label>
                        <Input
                            id="reference"
                            value={form.data.reference}
                            maxLength={100}
                            placeholder="N° de virement, de chèque…"
                            onChange={(e) => form.setData('reference', e.target.value)}
                        />
                        <InputError message={form.errors.reference} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Marquer payée
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** One company for the platform (8.30): usage per module, sign-in figures, suspend / reactivate. Counts only; in French only. */
export default function PlatformCompany({
    company,
    users,
    usage,
    invoices,
    overdue,
    paymentMethods,
    activeUserDays,
    statuses,
    cycles,
}: CompanyProps) {
    const suspended = company.status === 'suspended';
    const single = useSingleAddress();
    const [paying, setPaying] = useState<InvoiceRow | null>(null);

    const unpay = async (invoice: InvoiceRow) => {
        const confirmed = await confirmAction({
            title: `Annuler le paiement de ${invoice.number} ?`,
            description: 'La facture redevient à régler. Si elle est échue depuis trop longtemps, l’espace repasse en lecture seule.',
            confirmLabel: 'Annuler le paiement',
            destructive: true,
        });
        if (confirmed) router.delete(route('platform.companies.invoice.unpaid', [company.id, invoice.id]), { preserveScroll: true });
    };

    const toggle = async () => {
        const confirmed = await confirmAction(
            suspended
                ? {
                      title: `Réactiver ${company.name} ?`,
                      description: 'Ses utilisateurs retrouvent leur espace tout de suite.',
                      confirmLabel: 'Réactiver',
                  }
                : {
                      title: `Suspendre ${company.name} ?`,
                      description:
                          'Son espace affichera « compte suspendu » à tous, y compris aux personnes connectées. Ses données sont gardées telles quelles et les rappels par e-mail s’arrêtent. Vous pourrez la réactiver.',
                      confirmLabel: 'Suspendre',
                      destructive: true,
                  },
        );

        if (confirmed) {
            router.post(route(suspended ? 'platform.companies.reactivate' : 'platform.companies.suspend', company.id), {}, { preserveScroll: true });
        }
    };

    const stats = [
        { label: 'Employés actifs', value: users.active_employees, hint: `${users.accounts} compte${users.accounts > 1 ? 's' : ''} au total` },
        { label: `Connectés sur ${activeUserDays} jours`, value: users.signed_in_recently, hint: 'Utilisateurs distincts' },
        { label: 'Dernière connexion', value: date(users.last_login_at), hint: `Dernière activité : ${date(company.last_active_at)}` },
    ];

    return (
        <PlatformLayout>
            <Head title={company.name} />
            <div className="space-y-6">
                <Link
                    href={route('platform.companies.index')}
                    className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Entreprises
                </Link>

                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold">{company.name}</h1>
                            <Badge variant={suspended ? 'destructive' : 'secondary'}>{statuses[company.status] ?? company.status}</Badge>
                            {overdue && <Badge variant="destructive">Lecture seule : {overdue} impayée</Badge>}
                            {company.closed_at ? (
                                <Badge variant="outline">Données supprimées le {date(company.closed_at)}</Badge>
                            ) : (
                                company.deletion_on && (
                                    <Badge variant="destructive">Fermeture : données supprimées le {day(company.deletion_on)}</Badge>
                                )
                            )}
                        </div>
                        <dl className="text-muted-foreground mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                            <div>
                                <dt className={single ? 'inline' : 'sr-only'}>{single ? 'Identifiant : ' : 'Adresse'}</dt>
                                {/* On one shared address there is no page of its own to open. */}
                                {single ? (
                                    <dd className="inline">{company.slug}</dd>
                                ) : (
                                    <dd>
                                        <a
                                            href={company.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 hover:underline"
                                        >
                                            {company.slug}
                                            <ExternalLink className="size-3.5" aria-hidden />
                                        </a>
                                    </dd>
                                )}
                            </div>
                            <div>
                                <dt className="inline">Cycle : </dt>
                                <dd className="inline">
                                    {cycles[company.billing_cycle] ?? company.billing_cycle}
                                    {company.next_billing_cycle &&
                                        ` (puis ${(cycles[company.next_billing_cycle] ?? company.next_billing_cycle).toLowerCase()} le ${date(company.next_billing_cycle_on)})`}
                                </dd>
                            </div>
                            <div>
                                <dt className="inline">Inscription : </dt>
                                <dd className="inline">{date(company.signed_up_at)}</dd>
                            </div>
                            {suspended && (
                                <div>
                                    <dt className="inline">Suspendue le </dt>
                                    <dd className="inline">{date(company.suspended_at)}</dd>
                                </div>
                            )}
                        </dl>
                    </div>
                    {!company.closed_at && (
                        <Button variant={suspended ? 'default' : 'destructive'} onClick={toggle}>
                            {suspended ? 'Réactiver' : 'Suspendre'}
                        </Button>
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Accès du support</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center justify-between gap-3">
                        {company.support_access_until ? (
                            <>
                                <p className="text-sm">
                                    Autorisé par l’entreprise jusqu’au {dateTime(company.support_access_until)}. Lecture seule, 1 heure au plus par
                                    visite, inscrit au journal des accès de l’entreprise.
                                </p>
                                <Button onClick={() => router.post(route('platform.companies.support', company.id))}>Voir en tant que support</Button>
                            </>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                Non autorisé. L’administrateur de l’entreprise peut l’autoriser depuis sa page « Protection des données ».
                            </p>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-4 sm:grid-cols-3">
                    {stats.map((stat) => (
                        <Card key={stat.label}>
                            <CardHeader>
                                <CardTitle className="text-muted-foreground text-sm font-medium">{stat.label}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <p className="text-2xl font-semibold tabular-nums">{stat.value}</p>
                                <p className="text-muted-foreground mt-1 text-xs">{stat.hint}</p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Utilisation par mois</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Module</TableHead>
                                    {usage.months.map((month) => (
                                        <TableHead key={month} className="text-end whitespace-nowrap">
                                            {monthLabel(month)}
                                        </TableHead>
                                    ))}
                                    <TableHead className="text-end">Total</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {usage.modules.map((module) => (
                                    <TableRow key={module.label}>
                                        <TableCell className="font-medium">{module.label}</TableCell>
                                        {module.counts.map((count, index) => (
                                            <TableCell
                                                key={usage.months[index]}
                                                className={`text-end tabular-nums ${count === 0 ? 'text-muted-foreground' : ''}`}
                                            >
                                                {count}
                                            </TableCell>
                                        ))}
                                        <TableCell className="text-end font-medium tabular-nums">{module.total}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Factures</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {invoices.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Aucune facture pour l’instant. Elles apparaîtront ici.</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Numéro</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead>Période</TableHead>
                                        <TableHead className="text-end">Employés</TableHead>
                                        <TableHead className="text-end">Calcul</TableHead>
                                        <TableHead className="text-end">Montant</TableHead>
                                        <TableHead>Émise le</TableHead>
                                        <TableHead>Échéance</TableHead>
                                        <TableHead>Paiement</TableHead>
                                        <TableHead>
                                            <span className="sr-only">PDF</span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {invoices.map((invoice) => (
                                        <TableRow key={invoice.id}>
                                            <TableCell className="font-medium tabular-nums">{invoice.number}</TableCell>
                                            <TableCell>{invoice.kind}</TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                {day(invoice.from)} – {day(invoice.to)}
                                            </TableCell>
                                            <TableCell className="text-end tabular-nums">{invoice.employees}</TableCell>
                                            <TableCell className="text-muted-foreground text-end whitespace-nowrap tabular-nums">
                                                {invoice.unit_price} DH × {invoice.months} mois
                                            </TableCell>
                                            <TableCell className="text-end font-medium whitespace-nowrap tabular-nums">
                                                {dirhams(invoice.amount)}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">{day(invoice.issued_on)}</TableCell>
                                            <TableCell className="whitespace-nowrap">{day(invoice.due_on)}</TableCell>
                                            <TableCell>
                                                {invoice.status === 'paid' ? (
                                                    <div className="text-sm">
                                                        <Badge variant="secondary">Payée le {day(invoice.paid_on!)}</Badge>
                                                        <div className="text-muted-foreground mt-1 text-xs">
                                                            {[
                                                                invoice.payment_method,
                                                                invoice.payment_reference,
                                                                invoice.paid_recorded_by && `par ${invoice.paid_recorded_by}`,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}{' '}
                                                            <button
                                                                type="button"
                                                                className="underline underline-offset-2"
                                                                onClick={() => unpay(invoice)}
                                                            >
                                                                Annuler
                                                            </button>
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <div className="flex items-center gap-2">
                                                        <Badge variant={invoice.status === 'late' ? 'destructive' : 'outline'}>
                                                            {invoice.status === 'late' ? 'En retard' : 'À régler'}
                                                        </Badge>
                                                        <Button variant="outline" size="sm" onClick={() => setPaying(invoice)}>
                                                            Marquer payée
                                                        </Button>
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-end">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <a href={route('platform.companies.invoice', [company.id, invoice.id])} download>
                                                        <Download className="size-4" aria-hidden />
                                                        PDF<span className="sr-only"> {invoice.number}</span>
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
            </div>
            {paying && <PayInvoiceDialog companyId={company.id} invoice={paying} methods={paymentMethods} onClose={() => setPaying(null)} />}
        </PlatformLayout>
    );
}
