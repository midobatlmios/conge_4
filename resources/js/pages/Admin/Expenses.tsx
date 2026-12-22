import { toastErrors } from '@/components/app-toaster';
import { confirmAction, promptValue } from '@/components/confirm-dialog';
import { ExpenseCategory, ExpenseReport } from '@/components/expenses/expenses';
import ReportList from '@/components/expenses/ReportList';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface ExpensesProps {
    waiting: ExpenseReport[];
    toPay: ExpenseReport[];
    recent: ExpenseReport[];
    categories: ExpenseCategory[];
}

/** HR and Paie: every report under way, what the next payroll pays back, and the categories. */
export default function Expenses({ waiting, toPay, recent, categories }: ExpensesProps) {
    const can = usePermissions();
    const { auth } = usePage<SharedData>().props;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Suivi des notes de frais'), href: '/admin/notes-de-frais' },
    ];
    const totalToPay = toPay.reduce((sum, report) => sum + report.approved, 0);

    const payOutside = async (report: ExpenseReport) => {
        const paidOn = await promptValue({
            title: t('Remboursée hors paie ?'),
            description: t('La note de :name (:amount) ne sera pas ajoutée à son bulletin.', {
                name: report.name,
                amount: formatMoney(report.approved),
            }),
            label: t('Date du remboursement'),
            type: 'date',
            required: true,
            confirmLabel: t('Enregistrer'),
        });
        if (paidOn) router.put(`/admin/notes-de-frais/${report.id}/rembourser`, { paid_on: paidOn }, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Suivi des notes de frais')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Suivi des notes de frais')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t(
                            'Le responsable accepte, puis RH. Les notes acceptées sont ajoutées au prochain bulletin de paie, sans cotisations ni impôt.',
                        )}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            {t('En attente de décision')} <Badge variant="secondary">{waiting.length}</Badge>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ReportList reports={waiting} empty={t('Aucune note en attente.')} withName />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('À rembourser avec la prochaine paie')}</CardTitle>
                        {toPay.length > 0 && <CardDescription>{t('Total : :amount', { amount: formatMoney(totalToPay) })}</CardDescription>}
                    </CardHeader>
                    <CardContent>
                        <ReportList
                            reports={toPay}
                            empty={t('Rien à rembourser.')}
                            withName
                            action={(report) =>
                                report.user_id !== auth.user.id && (
                                    <Button variant="outline" size="sm" onClick={() => payOutside(report)}>
                                        {t('Remboursée hors paie')}
                                    </Button>
                                )
                            }
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Dernières notes traitées')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ReportList reports={recent} empty={t('Aucune note traitée.')} withName />
                    </CardContent>
                </Card>

                <Categories categories={categories} canEdit={can.manage_hr} />
            </div>
        </AppLayout>
    );
}

function Categories({ categories, canEdit }: { categories: ExpenseCategory[]; canEdit: boolean }) {
    const [editing, setEditing] = useState<ExpenseCategory | 'new' | null>(null);
    const remove = async (category: ExpenseCategory) => {
        const ok = await confirmAction({
            title: t('Supprimer la catégorie « :name » ?', { name: t(category.name) }),
            description: t('Les dépenses déjà saisies la gardent.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/categories-de-frais/${category.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>{t('Catégories et plafonds')}</CardTitle>
                    <CardDescription>
                        {t('Au-delà du plafond, la dépense est remboursée jusqu’au plafond ; RH peut accepter plus en validant la note.')}
                    </CardDescription>
                </div>
                {canEdit && editing === null && (
                    <Button variant="outline" size="sm" onClick={() => setEditing('new')}>
                        <Plus className="me-2 h-4 w-4" /> {t('Ajouter')}
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                <ul className="divide-y text-sm">
                    {editing === 'new' && (
                        <li className="py-2">
                            <CategoryForm category={null} onDone={() => setEditing(null)} />
                        </li>
                    )}
                    {categories.map((category) =>
                        editing !== 'new' && editing?.id === category.id ? (
                            <li key={category.id} className="py-2">
                                <CategoryForm category={category} onDone={() => setEditing(null)} />
                            </li>
                        ) : (
                            <li key={category.id} className="flex items-center gap-3 py-2">
                                <span className="flex-1">{t(category.name)}</span>
                                <span className="text-muted-foreground tabular-nums">
                                    {category.ceiling === null
                                        ? t('sans plafond')
                                        : t(':amount par dépense', { amount: formatMoney(category.ceiling) })}
                                </span>
                                {canEdit && (
                                    <span className="flex gap-1">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t('Modifier :name', { name: t(category.name) })}
                                            onClick={() => setEditing(category)}
                                        >
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t('Supprimer :name', { name: t(category.name) })}
                                            onClick={() => remove(category)}
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </span>
                                )}
                            </li>
                        ),
                    )}
                </ul>
            </CardContent>
        </Card>
    );
}

function CategoryForm({ category, onDone }: { category: ExpenseCategory | null; onDone: () => void }) {
    const form = useForm({ name: category?.name ?? '', ceiling: category?.ceiling ? String(category.ceiling) : '' });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (category) form.put(`/admin/categories-de-frais/${category.id}`, options);
        else form.post('/admin/categories-de-frais', options);
    };

    return (
        <form onSubmit={submit} className="space-y-2">
            <div className="flex flex-wrap gap-2">
                <Input
                    aria-label={t('Nom')}
                    placeholder={t('Nom')}
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                    className="min-w-48 flex-1"
                    maxLength={100}
                    required
                />
                <Input
                    type="number"
                    min={0.01}
                    step="0.01"
                    aria-label={t('Plafond par dépense (DH)')}
                    placeholder={t('Plafond par dépense (DH)')}
                    value={data.ceiling}
                    onChange={(event) => setData('ceiling', event.target.value)}
                    className="w-56"
                />
                <Button type="button" variant="outline" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
                <Button type="submit" disabled={processing}>
                    {t('Enregistrer')}
                </Button>
            </div>
            {(errors.name ?? errors.ceiling) && <p className="text-sm text-red-700 dark:text-red-400">{errors.name ?? errors.ceiling}</p>}
        </form>
    );
}
