import EmptyState from '@/components/empty-state';
import HeadingSmall from '@/components/heading-small';
import { Benefit, BenefitList, Loan, LoanList } from '@/components/pay/pay';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { intlLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Download, Wallet } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Mes bulletins', href: '/settings/payslips' }];
const dh = (v: number) => v.toLocaleString(intlLocale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 });

interface MyPayslipsProps {
    payslips: { id: number; month: string; gross: number; net: number }[];
    years: number[];
    benefits: Benefit[];
    loans: Loan[];
}

/** The employee's own payslips, once the month is validated, and what they deduct: plans, loans and advances. */
export default function MyPayslips({ payslips, years, benefits, loans }: MyPayslipsProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Mes bulletins')} />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t('Mes bulletins de paie')}
                        description={t('Vos bulletins apparaissent ici une fois la paie du mois validée par le service RH.')}
                    />
                    {payslips.length === 0 ? (
                        <EmptyState
                            icon={Wallet}
                            title={t("Aucun bulletin pour l'instant")}
                            description={t('Le premier apparaîtra après la validation de la paie.')}
                        />
                    ) : (
                        <ul className="divide-y rounded-md border">
                            {payslips.map((p) => (
                                <li key={p.id} className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <div>
                                        <p className="font-medium first-letter:uppercase">
                                            {new Date(`${p.month}-01T00:00:00`).toLocaleDateString(intlLocale(), { month: 'long', year: 'numeric' })}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {t('Net à payer')} {dh(p.net)} {t('DH · brut')} {dh(p.gross)} {t('DH')}
                                        </p>
                                    </div>
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={`/bulletins/${p.id}/pdf`}>
                                            <Download className="me-2 h-4 w-4" /> {t('PDF')}
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {loans.length > 0 && (
                        <>
                            <HeadingSmall
                                title={t('Mes prêts et avances')}
                                description={t('Retenus sur vos bulletins jusqu’au remboursement complet.')}
                            />
                            <LoanList loans={loans} />
                        </>
                    )}
                    {benefits.length > 0 && (
                        <>
                            <HeadingSmall
                                title={t('Ma retraite et ma mutuelle')}
                                description={t('Vos régimes et leurs cotisations, retenues sur vos bulletins.')}
                            />
                            <BenefitList benefits={benefits} />
                        </>
                    )}
                    {years.length > 0 && (
                        <>
                            <HeadingSmall
                                title={t('Récapitulatifs annuels')}
                                description={t('Vos revenus et l’impôt retenu sur une année complète, mois par mois.')}
                            />
                            <ul className="divide-y rounded-md border">
                                {years.map((year) => (
                                    <li key={year} className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                        <span className="font-medium">{t('Année :year', { year })}</span>
                                        <Button variant="outline" size="sm" asChild>
                                            <a href={`/recapitulatif-annuel/${year}/pdf`}>
                                                <Download className="me-2 h-4 w-4" /> {t('PDF')}
                                            </a>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
