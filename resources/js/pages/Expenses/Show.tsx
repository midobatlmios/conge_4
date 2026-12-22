import { toastErrors } from '@/components/app-toaster';
import { confirmAction, promptValue } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import { ExpenseCategory, ExpenseReportDetail } from '@/components/expenses/expenses';
import { paymentText, StatusBadge } from '@/components/expenses/ReportList';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, Paperclip, Pencil, Plus, Send, Trash2, X } from 'lucide-react';
import { FormEvent, useRef, useState } from 'react';

interface ShowProps {
    report: ExpenseReportDetail;
    can: { edit: boolean; decide: boolean; refuse: boolean; adjust: boolean };
    categories: ExpenseCategory[];
    maxKb: number;
}

/** One expense report: the employee fills and sends it; the manager, then HR, decide. */
export default function ExpensesShow({ report, can, categories, maxKb }: ShowProps) {
    const url = `/notes-de-frais/${report.id}`;
    const [amounts, setAmounts] = useState<Record<number, string>>(
        Object.fromEntries(report.items.map((item) => [item.id, String(item.approved_amount)])),
    );
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Notes de frais'), href: '/notes-de-frais' },
        { title: report.title, href: url },
    ];
    const total = can.adjust ? report.items.reduce((sum, item) => sum + (Number(amounts[item.id]) || 0), 0) : report.approved;
    const capped = report.items.some((item) => item.approved_amount < item.amount);

    const rename = async () => {
        const title = await promptValue({
            title: t('Renommer la note'),
            label: t('Intitulé'),
            defaultValue: report.title,
            confirmLabel: t('Enregistrer'),
        });
        if (title) router.put(url, { title }, { preserveScroll: true, onError: toastErrors });
    };
    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer cette note de frais ?'),
            description: t('Ses dépenses et justificatifs seront supprimés.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(url, { onError: toastErrors });
    };
    const send = async () => {
        const ok = await confirmAction({
            title: t('Envoyer cette note de frais ?'),
            description: t('Vous ne pourrez plus la modifier, sauf si elle est refusée.'),
            confirmLabel: t('Envoyer'),
        });
        if (ok) router.put(`${url}/envoyer`, {}, { preserveScroll: true, onError: toastErrors });
    };
    const approve = () => router.put(`${url}/accepter`, can.adjust ? { amounts } : {}, { preserveScroll: true, onError: toastErrors });
    const refuse = async () => {
        const reason = await promptValue({
            title: t('Refuser cette note de frais ?'),
            description: t('L’employé pourra la corriger et la renvoyer.'),
            label: t('Motif (visible par l’employé)'),
            required: true,
            multiline: true,
            confirmLabel: t('Refuser'),
            destructive: true,
        });
        if (reason) router.put(`${url}/refuser`, { refusal_reason: reason }, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={report.title} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-1 text-2xl font-bold">
                            {report.title}
                            {can.edit && (
                                <Button variant="ghost" size="icon" aria-label={t('Renommer la note')} onClick={rename}>
                                    <Pencil className="h-4 w-4" />
                                </Button>
                            )}
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {report.name}
                            {report.submitted_on && ` · ${t('envoyée le :date', { date: formatDate(report.submitted_on) })}`}
                            {paymentText(report) && ` · ${paymentText(report)}`}
                        </p>
                    </div>
                    <StatusBadge report={report} />
                </div>

                {report.status === 'refused' && (
                    <div
                        role="status"
                        className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                    >
                        <p className="font-medium">{t('Refusée par :name : :reason', { name: report.decided_by, reason: report.refusal_reason })}</p>
                        {can.edit && <p>{t('Corrigez la note puis renvoyez-la.')}</p>}
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Dépenses')}</CardTitle>
                        {capped && (
                            <CardDescription>
                                {t('Certaines dépenses dépassent le plafond de leur catégorie : le remboursement est limité.')}
                            </CardDescription>
                        )}
                    </CardHeader>
                    <CardContent>
                        {report.items.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('Aucune dépense. Ajoutez-en une ci-dessous.')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Date')}</TableHead>
                                            <TableHead>{t('Dépense')}</TableHead>
                                            <TableHead>{t('Justificatif')}</TableHead>
                                            <TableHead className="text-end">{t('Montant')}</TableHead>
                                            <TableHead className="text-end">{report.paid ? t('Remboursé') : t('À rembourser')}</TableHead>
                                            {can.edit && <TableHead className="sr-only">{t('Retirer')}</TableHead>}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.items.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="tabular-nums">{formatDate(item.spent_on)}</TableCell>
                                                <TableCell>
                                                    {t(item.category)}
                                                    {item.description && (
                                                        <span className="text-muted-foreground block text-xs">{item.description}</span>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <a
                                                        href={`/depenses/${item.id}/justificatif`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex max-w-48 items-center gap-1 underline underline-offset-2"
                                                    >
                                                        <Paperclip className="h-3.5 w-3.5 shrink-0" />
                                                        <span className="truncate">{item.receipt_name}</span>
                                                    </a>
                                                </TableCell>
                                                <TableCell className="text-end tabular-nums">{formatMoney(item.amount)}</TableCell>
                                                <TableCell className="text-end tabular-nums">
                                                    {can.adjust ? (
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            max={item.amount}
                                                            step="0.01"
                                                            aria-label={t('Montant accepté : :category du :date', {
                                                                category: item.category,
                                                                date: formatDate(item.spent_on),
                                                            })}
                                                            className="ms-auto w-28 text-end"
                                                            value={amounts[item.id]}
                                                            onChange={(event) => setAmounts({ ...amounts, [item.id]: event.target.value })}
                                                        />
                                                    ) : (
                                                        formatMoney(item.approved_amount)
                                                    )}
                                                    {item.ceiling !== null && item.amount > item.ceiling && (
                                                        <span className="text-muted-foreground block text-xs">
                                                            {t('plafond :amount', { amount: formatMoney(item.ceiling) })}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                {can.edit && (
                                                    <TableCell className="text-end">
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={t('Retirer cette dépense')}
                                                            onClick={() =>
                                                                router.delete(`/depenses/${item.id}`, { preserveScroll: true, onError: toastErrors })
                                                            }
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                        <TableRow className="font-semibold">
                                            <TableCell colSpan={3}>{t('Total')}</TableCell>
                                            <TableCell className="text-end tabular-nums">{formatMoney(report.claimed)}</TableCell>
                                            <TableCell className="text-end tabular-nums">{formatMoney(total)}</TableCell>
                                            {can.edit && <TableCell />}
                                        </TableRow>
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {can.edit && <AddExpense url={`${url}/depenses`} categories={categories} maxKb={maxKb} />}

                {(report.manager_decided_by || (report.status === 'approved' && report.decided_by)) && (
                    <p className="text-muted-foreground text-sm">
                        {report.manager_decided_by &&
                            t('Acceptée par :name le :date.', { name: report.manager_decided_by, date: formatDate(report.manager_decided_on) })}{' '}
                        {report.status === 'approved' &&
                            report.decided_by &&
                            t('Validée par RH (:name) le :date.', { name: report.decided_by, date: formatDate(report.decided_on) })}
                    </p>
                )}

                <div className="flex flex-wrap justify-end gap-2">
                    {can.edit && (
                        <>
                            <Button variant="outline" onClick={remove}>
                                <Trash2 className="me-2 h-4 w-4" /> {t('Supprimer la note')}
                            </Button>
                            <Button onClick={send} disabled={report.items.length === 0}>
                                <Send className="me-2 h-4 w-4" /> {t('Envoyer pour validation')}
                            </Button>
                        </>
                    )}
                    {can.refuse && (
                        <Button variant="outline" onClick={refuse}>
                            <X className="me-2 h-4 w-4" /> {can.decide ? t('Refuser') : t('Revenir sur l’accord et refuser')}
                        </Button>
                    )}
                    {can.decide && (
                        <Button onClick={approve}>
                            <Check className="me-2 h-4 w-4" /> {t('Accepter')}
                        </Button>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

function AddExpense({ url, categories, maxKb }: { url: string; categories: ExpenseCategory[]; maxKb: number }) {
    const fileInput = useRef<HTMLInputElement>(null);
    const form = useForm<{ expense_category_id: string; spent_on: string; description: string; amount: string; receipt: File | null }>({
        expense_category_id: '',
        spent_on: '',
        description: '',
        amount: '',
        receipt: null,
    });
    const { data, setData, errors, processing } = form;
    const category = categories.find((option) => String(option.id) === data.expense_category_id);
    const over = category?.ceiling !== null && category?.ceiling !== undefined && Number(data.amount) > category.ceiling;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                if (fileInput.current) fileInput.current.value = '';
            },
        });
    };
    const error = (message?: string) => message && <p className="text-sm text-red-700 dark:text-red-400">{message}</p>;

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Ajouter une dépense')}</CardTitle>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3">
                    <div className="space-y-1.5">
                        <Label htmlFor="category">{t('Catégorie')}</Label>
                        <select
                            id="category"
                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-sm"
                            value={data.expense_category_id}
                            onChange={(event) => setData('expense_category_id', event.target.value)}
                            required
                        >
                            <option value="">{t('Choisir…')}</option>
                            {categories.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {t(option.name)}
                                    {option.ceiling !== null && ` (${t('plafond :amount', { amount: formatMoney(option.ceiling) })})`}
                                </option>
                            ))}
                        </select>
                        {error(errors.expense_category_id)}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="spent_on">{t('Date')}</Label>
                        <Input
                            id="spent_on"
                            type="date"
                            value={data.spent_on}
                            onChange={(event) => setData('spent_on', event.target.value)}
                            required
                        />
                        {error(errors.spent_on)}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="amount">{t('Montant (DH)')}</Label>
                        <Input
                            id="amount"
                            type="number"
                            min={0.01}
                            step="0.01"
                            value={data.amount}
                            onChange={(event) => setData('amount', event.target.value)}
                            required
                        />
                        {over && (
                            <p className="text-sm text-orange-700 dark:text-orange-400">
                                {t('Remboursé jusqu’au plafond de :amount.', { amount: formatMoney(category!.ceiling!) })}
                            </p>
                        )}
                        {error(errors.amount)}
                    </div>
                    <div className="space-y-1.5 sm:col-span-2">
                        <Label htmlFor="description">{t('Description (facultatif)')}</Label>
                        <Input
                            id="description"
                            value={data.description}
                            onChange={(event) => setData('description', event.target.value)}
                            maxLength={200}
                        />
                        {error(errors.description)}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="receipt">{t('Justificatif (photo ou PDF, :max Mo max.)', { max: maxKb / 1024 })}</Label>
                        <Input
                            ref={fileInput}
                            id="receipt"
                            type="file"
                            accept="image/jpeg,image/png,application/pdf"
                            onChange={(event) => setData('receipt', event.target.files?.[0] ?? null)}
                            required
                        />
                        {error(errors.receipt)}
                    </div>
                    <div className="flex justify-end sm:col-span-3">
                        <Button type="submit" disabled={processing}>
                            <Plus className="me-2 h-4 w-4" /> {t('Ajouter la dépense')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
