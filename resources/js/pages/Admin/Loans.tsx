import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import EmptyState from '@/components/empty-state';
import { SelectField, TextField } from '@/components/form-field';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { Loan, LoanDetails, Repayment } from '@/components/pay/pay';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Banknote, HandCoins, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Option = { value: string; label: string };
type Person = { id: number; name: string };
type Row = Loan & {
    name: string;
    /** The employee no longer works here. */
    left: boolean;
    own: boolean;
};

interface LoansProps {
    loans: Row[];
    /** Active employees, without the person signed in (nobody records their own). */
    people: Person[];
    kinds: Option[];
    /** From an employee's file: the form opens on them. */
    employee: number | null;
}

const today = () => new Date().toLocaleDateString('sv-SE');

/** « Prêts et avances »: what employees owe, deducted by the payroll until paid off. Paie only reads. */
export default function Loans({ loans, people, kinds, employee }: LoansProps) {
    const can = usePermissions();
    const [adding, setAdding] = useState(can.manage_hr && employee !== null);
    const [open, setOpen] = useState<{ id: number; panel: 'edit' | 'pay' } | null>(null);
    const [status, setStatus] = useState<'running' | 'settled'>('running');
    const [search, setSearch] = useState('');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Prêts et avances'), href: '/admin/prets' },
    ];

    const running = loans.filter((loan) => loan.balance > 0);
    const lists = { running, settled: loans.filter((loan) => loan.balance <= 0) };
    const needle = search.trim().toLowerCase();
    const shown = lists[status].filter((loan) => [loan.name, loan.reason].some((text) => text?.toLowerCase().includes(needle)));
    const toggle = (id: number, panel: 'edit' | 'pay') => setOpen(open?.id === id && open.panel === panel ? null : { id, panel });

    const remove = async (loan: Row) => {
        const ok = await confirmAction({
            title: t('Supprimer ce prêt ou cette avance de :name ?', { name: loan.name }),
            description: t('À utiliser pour une erreur de saisie. Possible tant que rien n’a été remboursé.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/prets/${loan.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const removePayment = async (payment: Repayment) => {
        const ok = await confirmAction({
            title: t('Supprimer ce remboursement ?'),
            description: t('Le montant de :amount sera de nouveau dû.', { amount: formatMoney(payment.amount) }),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/prets/remboursements/${payment.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Prêts et avances')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="text-2xl font-bold">{t('Prêts et avances')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Retenus automatiquement sur les bulletins jusqu’au remboursement complet, sans intérêts. Le solde baisse quand la paie du mois est validée.',
                            )}
                        </p>
                    </div>
                    {can.manage_hr && (
                        <Button onClick={() => setAdding(!adding)}>
                            <Plus className="me-2 h-4 w-4" /> {t('Nouveau prêt ou avance')}
                        </Button>
                    )}
                </div>

                {adding && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Nouveau prêt ou avance')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <LoanForm loan={null} people={people} kinds={kinds} employee={employee} onDone={() => setAdding(false)} />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader className="space-y-4">
                        <CardTitle>
                            {t('Reste à rembourser : :amount', { amount: formatMoney(running.reduce((sum, loan) => sum + loan.balance, 0)) })}
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
                            {(
                                [
                                    ['running', t('En cours')],
                                    ['settled', t('Soldés')],
                                ] as const
                            ).map(([value, label]) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={status === value ? 'default' : 'outline'}
                                    aria-pressed={status === value}
                                    onClick={() => setStatus(value)}
                                >
                                    {label} ({lists[value].length})
                                </Button>
                            ))}
                            <Input
                                type="search"
                                aria-label={t('Rechercher un prêt ou une avance')}
                                placeholder={t('Employé, motif…')}
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                className="min-w-48 flex-1"
                            />
                        </div>
                    </CardHeader>
                    <CardContent>
                        {shown.length === 0 ? (
                            <EmptyState
                                icon={HandCoins}
                                title={status === 'running' ? t('Aucun prêt ni avance en cours') : t('Rien de soldé pour l’instant')}
                                description={t('Une avance est retenue en une fois ; un prêt, par mensualités.')}
                            />
                        ) : (
                            <ul className="divide-y">
                                {shown.map((loan) => {
                                    const editable = can.manage_hr && !loan.own;
                                    return (
                                        <li key={loan.id} className="space-y-3 py-4">
                                            <LoanDetails
                                                loan={loan}
                                                title={
                                                    <>
                                                        <Link href={`/admin/users/${loan.user_id}`} className="hover:underline">
                                                            {loan.name}
                                                        </Link>
                                                        {loan.left && (
                                                            <span className="ms-2 text-sm font-normal text-orange-700 dark:text-orange-400">
                                                                {t('a quitté l’entreprise')}
                                                            </span>
                                                        )}
                                                    </>
                                                }
                                                paymentAction={(payment) =>
                                                    editable && !payment.payroll_month ? (
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={t('Supprimer ce remboursement')}
                                                            onClick={() => removePayment(payment)}
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    ) : null
                                                }
                                                actions={
                                                    editable && loan.balance > 0 ? (
                                                        <div className="flex flex-wrap gap-2">
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                aria-expanded={open?.id === loan.id && open.panel === 'pay'}
                                                                onClick={() => toggle(loan.id, 'pay')}
                                                            >
                                                                <Banknote className="me-2 h-4 w-4" /> {t('Remboursement direct')}
                                                            </Button>
                                                            <Button
                                                                size="icon"
                                                                variant="ghost"
                                                                aria-label={t('Modifier')}
                                                                aria-expanded={open?.id === loan.id && open.panel === 'edit'}
                                                                onClick={() => toggle(loan.id, 'edit')}
                                                            >
                                                                <Pencil className="h-4 w-4" />
                                                            </Button>
                                                            {loan.payments.length === 0 && (
                                                                <Button
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    aria-label={t('Supprimer')}
                                                                    onClick={() => remove(loan)}
                                                                >
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            )}
                                                        </div>
                                                    ) : undefined
                                                }
                                            />
                                            {open?.id === loan.id &&
                                                (open.panel === 'edit' ? (
                                                    <LoanForm
                                                        loan={loan}
                                                        people={people}
                                                        kinds={kinds}
                                                        employee={null}
                                                        onDone={() => setOpen(null)}
                                                    />
                                                ) : (
                                                    <PaymentForm loan={loan} onDone={() => setOpen(null)} />
                                                ))}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function LoanForm({
    loan,
    people,
    kinds,
    employee,
    onDone,
}: { loan: Row | null; onDone: () => void } & Pick<LoansProps, 'people' | 'kinds' | 'employee'>) {
    const form = useForm({
        user_id: String(loan?.user_id ?? employee ?? ''),
        kind: loan?.kind ?? kinds[0].value,
        reason: loan?.reason ?? '',
        amount: loan ? String(loan.amount) : '',
        instalment: loan ? String(loan.instalment) : '',
        granted_on: loan?.granted_on ?? today(),
        first_month: loan?.first_month ?? today().slice(0, 7),
    });
    const { data, setData, errors } = form;
    const id = loan ? `loan-${loan.id}` : 'loan-new';
    const isLoan = data.kind === 'pret';
    // Once something is paid back, only the pace and the reason still change.
    const started = (loan?.payments.length ?? 0) > 0;
    const months = isLoan && Number(data.amount) > 0 && Number(data.instalment) > 0 ? Math.ceil(Number(data.amount) / Number(data.instalment)) : null;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (loan) form.put(`/admin/prets/${loan.id}`, options);
        else form.post('/admin/prets', options);
    };

    return (
        <form onSubmit={submit} className={`space-y-4 ${loan ? 'rounded-md border p-4' : ''}`}>
            <div className="grid gap-4 sm:grid-cols-2">
                {!loan && (
                    <SelectField
                        id={`${id}-user`}
                        label={t('Employé')}
                        value={data.user_id}
                        onValue={(value) => setData('user_id', value)}
                        options={people.map((person) => ({ value: person.id, label: person.name }))}
                        placeholder={t('Choisir…')}
                        error={errors.user_id}
                        required
                    />
                )}
                {!started && (
                    <SelectField
                        id={`${id}-kind`}
                        label={t('Type')}
                        value={data.kind}
                        onValue={(value) => setData('kind', value)}
                        options={kinds.map((kind) => ({ value: kind.value, label: t(kind.label) }))}
                        hint={
                            isLoan
                                ? t('Remboursé par mensualités : un dixième du salaire net au plus (Code du travail, art. 386).')
                                : t('Un salaire déjà gagné, payé plus tôt : retenu en une fois.')
                        }
                        error={errors.kind}
                    />
                )}
                <TextField
                    id={`${id}-reason`}
                    label={t('Motif (facultatif, imprimé sur le bulletin)')}
                    value={data.reason}
                    onValue={(value) => setData('reason', value)}
                    maxLength={100}
                    error={errors.reason}
                />
                {!started && (
                    <>
                        <TextField
                            id={`${id}-amount`}
                            label={t('Montant (DH)')}
                            type="number"
                            min={1}
                            step="0.01"
                            value={data.amount}
                            onValue={(value) => setData('amount', value)}
                            error={errors.amount}
                            required
                        />
                        <TextField
                            id={`${id}-granted`}
                            label={t('Versé le')}
                            type="date"
                            value={data.granted_on}
                            onValue={(value) => setData('granted_on', value)}
                            error={errors.granted_on}
                            required
                        />
                        <TextField
                            id={`${id}-first`}
                            label={isLoan ? t('Premier mois de retenue') : t('Mois de la retenue')}
                            type="month"
                            value={data.first_month}
                            onValue={(value) => setData('first_month', value)}
                            error={errors.first_month}
                            required
                        />
                    </>
                )}
                {isLoan && (
                    <TextField
                        id={`${id}-instalment`}
                        label={t('Retenue mensuelle (DH)')}
                        type="number"
                        min={1}
                        step="0.01"
                        value={data.instalment}
                        onValue={(value) => setData('instalment', value)}
                        hint={months && !started ? t('Soit :count mois.', { count: months }) : undefined}
                        error={errors.instalment}
                        required
                    />
                )}
            </div>
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {t('Annuler')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {t('Enregistrer')}
                </Button>
            </div>
        </form>
    );
}

function PaymentForm({ loan, onDone }: { loan: Row; onDone: () => void }) {
    const form = useForm({ amount: String(loan.balance), paid_on: today(), note: '' });
    const { data, setData, errors } = form;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/admin/prets/${loan.id}/remboursements`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="space-y-3 rounded-md border p-4">
            <p className="text-muted-foreground text-sm">{t('Somme rendue par l’employé en dehors de la paie (espèces, virement…).')}</p>
            <div className="grid gap-3 sm:grid-cols-3">
                <TextField
                    id={`pay-${loan.id}-amount`}
                    label={t('Montant (DH)')}
                    type="number"
                    min={0.01}
                    step="0.01"
                    value={data.amount}
                    onValue={(value) => setData('amount', value)}
                    error={errors.amount}
                    required
                />
                <TextField
                    id={`pay-${loan.id}-date`}
                    label={t('Date')}
                    type="date"
                    value={data.paid_on}
                    onValue={(value) => setData('paid_on', value)}
                    error={errors.paid_on}
                    required
                />
                <TextField
                    id={`pay-${loan.id}-note`}
                    label={t('Remarque (facultatif)')}
                    value={data.note}
                    onValue={(value) => setData('note', value)}
                    error={errors.note}
                />
            </div>
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {t('Annuler')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {t('Enregistrer')}
                </Button>
            </div>
        </form>
    );
}
