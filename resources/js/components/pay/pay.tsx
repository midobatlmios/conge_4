import { formatDate } from '@/components/employees/personal-data';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { Badge } from '@/components/ui/badge';
import { intlLocale, t } from '@/lib/i18n';
import { ReactNode } from 'react';

/** Retirement and health plans (7.8), loans and advances (7.9): what every page showing them shares. */

type Shares = { base: string; base_label: string; employee_share: number; employer_share: number };

export type Benefit = Shares & {
    id: number;
    plan: string;
    kind_label: string;
    member_number: string | null;
    starts_on: string;
    ends_on: string | null;
};

export type Repayment = { id: number; amount: number; paid_on: string; payroll_month: string | null; note: string | null };

export type Loan = {
    id: number;
    user_id: number;
    kind: string;
    kind_label: string;
    reason: string | null;
    amount: number;
    instalment: number;
    granted_on: string;
    first_month: string;
    balance: number;
    months_left: number;
    payments: Repayment[];
};

export const monthYear = (month: string) => new Date(`${month}-01T00:00:00`).toLocaleDateString(intlLocale(), { month: 'long', year: 'numeric' });

/** « 6 % », or « 150,00 DH » when the plan is a fixed amount. */
export const shareText = (plan: Shares, share: number) =>
    plan.base === 'forfait' ? formatMoney(share) : `${share.toLocaleString(intlLocale(), { maximumFractionDigits: 3 })} %`;

export function SharesText({ plan }: { plan: Shares }) {
    return (
        <>
            {t('Salarié :share', { share: shareText(plan, plan.employee_share) })} ·{' '}
            {t('Employeur :share', { share: shareText(plan, plan.employer_share) })}
            {plan.base !== 'forfait' && ` · ${t(plan.base_label)}`}
        </>
    );
}

/** Someone's plans, on their file and on their own page. */
export function BenefitList({ benefits }: { benefits: Benefit[] }) {
    if (benefits.length === 0) return <p className="text-muted-foreground text-sm">{t('Aucune adhésion.')}</p>;

    return (
        <ul className="divide-y text-sm">
            {benefits.map((benefit) => (
                <li key={benefit.id} className="py-2">
                    <p className="font-medium">
                        {benefit.plan}
                        {benefit.member_number && (
                            <span className="text-muted-foreground font-normal"> · {t('n° :number', { number: benefit.member_number })}</span>
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {t(benefit.kind_label)} · <SharesText plan={benefit} />
                    </p>
                    <p className="text-muted-foreground">
                        {benefit.ends_on
                            ? t('Du :from au :to', { from: formatDate(benefit.starts_on), to: formatDate(benefit.ends_on) })
                            : t('Depuis le :date', { date: formatDate(benefit.starts_on) })}
                    </p>
                </li>
            ))}
        </ul>
    );
}

/** One loan or advance: what is left to pay, the pace, the repayments. `title` and `actions` for HR's page. */
export function LoanDetails({
    loan,
    title,
    actions,
    paymentAction,
}: {
    loan: Loan;
    title?: ReactNode;
    actions?: ReactNode;
    paymentAction?: (payment: Repayment) => ReactNode;
}) {
    const paid = loan.amount - loan.balance;
    const settled = loan.balance <= 0;

    return (
        <article className="space-y-2 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="font-semibold">
                        {title ?? t(loan.kind_label)}
                        <Badge
                            variant="outline"
                            className={`ms-2 ${settled ? 'border-green-600 text-green-700 dark:text-green-400' : 'border-blue-500 text-blue-700 dark:text-blue-400'}`}
                        >
                            {settled ? t('Soldé') : t('En cours')}
                        </Badge>
                    </h3>
                    <p className="text-muted-foreground">
                        {title ? `${t(loan.kind_label)} · ` : ''}
                        {loan.reason ? `${loan.reason} · ` : ''}
                        {t(':amount versés le :date', { amount: formatMoney(loan.amount), date: formatDate(loan.granted_on) })}
                    </p>
                </div>
                {actions}
            </div>
            <progress
                className="bg-muted block h-1.5 w-full appearance-none overflow-hidden rounded-full [&::-moz-progress-bar]:bg-green-600 [&::-webkit-progress-bar]:bg-transparent [&::-webkit-progress-value]:bg-green-600"
                max={loan.amount}
                value={paid}
                aria-label={t('Remboursé : :paid sur :amount', { paid: formatMoney(paid), amount: formatMoney(loan.amount) })}
            />
            <p>
                {settled ? (
                    t('Entièrement remboursé.')
                ) : (
                    <>
                        <strong>{t('Reste à rembourser : :amount', { amount: formatMoney(loan.balance) })}</strong>
                        {loan.kind === 'pret'
                            ? ` · ${t(':amount par mois, encore :count mois environ', { amount: formatMoney(loan.instalment), count: loan.months_left })}`
                            : ''}
                        {loan.payments.length === 0 && ` · ${t('retenue à partir de :month', { month: monthYear(loan.first_month) })}`}
                    </>
                )}
            </p>
            {loan.payments.length > 0 && (
                <details>
                    <summary className="text-muted-foreground cursor-pointer">
                        {t('Remboursements (:count)', { count: loan.payments.length })}
                    </summary>
                    <ul className="mt-2 divide-y rounded-md border px-3">
                        {loan.payments.map((payment) => (
                            <li key={payment.id} className="flex items-center justify-between gap-2 py-1.5">
                                <span>
                                    {payment.payroll_month
                                        ? t('Bulletin de :month', { month: monthYear(payment.payroll_month) })
                                        : `${t('Remboursement direct du :date', { date: formatDate(payment.paid_on) })}${payment.note ? ` · ${payment.note}` : ''}`}
                                </span>
                                <span className="flex items-center gap-1 tabular-nums">
                                    {formatMoney(payment.amount)}
                                    {paymentAction?.(payment)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </article>
    );
}

/** Someone's loans and advances, read-only: on their file and on their own page. */
export function LoanList({ loans }: { loans: Loan[] }) {
    if (loans.length === 0) return <p className="text-muted-foreground text-sm">{t('Aucun prêt ni avance.')}</p>;

    return (
        <ul className="divide-y">
            {loans.map((loan) => (
                <li key={loan.id} className="py-3">
                    <LoanDetails loan={loan} />
                </li>
            ))}
        </ul>
    );
}
