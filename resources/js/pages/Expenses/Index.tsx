import EmptyState from '@/components/empty-state';
import { ExpenseReport } from '@/components/expenses/expenses';
import ReportList from '@/components/expenses/ReportList';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Plus, Receipt } from 'lucide-react';
import { FormEvent } from 'react';

/** « Notes de frais »: one's own reports, and those waiting for one's decision. */
export default function ExpensesIndex({ reports, toDecide }: { reports: ExpenseReport[]; toDecide: ExpenseReport[] }) {
    const form = useForm({ title: '' });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Notes de frais'), href: '/notes-de-frais' },
    ];
    const create = (event: FormEvent) => {
        event.preventDefault();
        form.post('/notes-de-frais');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Notes de frais')} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Notes de frais')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {t(
                            'Ajoutez vos dépenses avec la photo du justificatif. Une fois la note acceptée par votre responsable puis RH, elle est remboursée avec votre prochaine paie.',
                        )}
                    </p>
                </div>

                {toDecide.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                {t('À valider')} <Badge variant="secondary">{toDecide.length}</Badge>
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ReportList reports={toDecide} empty="" withName />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Nouvelle note')}</CardTitle>
                        <CardDescription>{t('Une note regroupe les dépenses d’un déplacement ou d’un mois.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={create} className="flex flex-wrap items-start gap-2">
                            <div className="min-w-64 flex-1">
                                <Input
                                    aria-label={t('Intitulé')}
                                    placeholder={t('Ex. Déplacement à Tanger')}
                                    value={form.data.title}
                                    onChange={(event) => form.setData('title', event.target.value)}
                                    maxLength={100}
                                    required
                                />
                                {form.errors.title && <p className="mt-1 text-sm text-red-700 dark:text-red-400">{form.errors.title}</p>}
                            </div>
                            <Button type="submit" disabled={form.processing}>
                                <Plus className="me-2 h-4 w-4" /> {t('Créer la note')}
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Mes notes de frais')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ReportList
                            reports={reports}
                            empty={
                                <EmptyState
                                    icon={Receipt}
                                    title={t('Aucune note de frais')}
                                    description={t('Créez votre première note ci-dessus.')}
                                />
                            }
                        />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
