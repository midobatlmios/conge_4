import { formatDate } from '@/components/employees/personal-data';
import { ExpenseReport } from '@/components/expenses/expenses';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { Badge } from '@/components/ui/badge';
import { intlLocale, t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ReactNode } from 'react';

const statusClass: Record<ExpenseReport['status'], string> = {
    draft: '',
    submitted: 'border-orange-500 text-orange-700 dark:text-orange-400',
    manager_approved: 'border-orange-500 text-orange-700 dark:text-orange-400',
    approved: 'border-green-600 text-green-700 dark:text-green-400',
    refused: 'border-red-600 text-red-700 dark:text-red-400',
};

export function StatusBadge({ report }: { report: ExpenseReport }) {
    return (
        <Badge variant="outline" className={statusClass[report.status]}>
            {t(report.status_label)}
        </Badge>
    );
}

/** "Avec la paie de juin 2026", "Hors paie le 12/06/2026", or nothing yet. */
export function paymentText(report: ExpenseReport): string {
    if (report.paid_outside_on) return t('Hors paie le :date', { date: formatDate(report.paid_outside_on) });
    if (!report.payslip_month) return '';
    const month = new Date(`${report.payslip_month}-01T00:00:00`).toLocaleDateString(intlLocale(), { month: 'long', year: 'numeric' });
    return t('Avec la paie : :month', { month });
}

/** Reports as links to their page; `action` adds a button beside each. */
export default function ReportList({
    reports,
    empty,
    withName = false,
    action,
}: {
    reports: ExpenseReport[];
    empty: ReactNode;
    withName?: boolean;
    action?: (report: ExpenseReport) => ReactNode;
}) {
    if (reports.length === 0) return typeof empty === 'string' ? <p className="text-muted-foreground text-sm">{empty}</p> : <>{empty}</>;

    return (
        <ul className="divide-y text-sm">
            {reports.map((report) => (
                <li key={report.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div className="min-w-0">
                        <Link href={`/notes-de-frais/${report.id}`} className="font-medium hover:underline">
                            {withName && report.name ? `${report.name} · ${report.title}` : report.title}
                        </Link>
                        <p className="text-muted-foreground">
                            {formatMoney(report.status === 'approved' ? report.approved : report.claimed)}
                            {report.submitted_on && ` · ${t('envoyée le :date', { date: formatDate(report.submitted_on) })}`}
                            {paymentText(report) && ` · ${paymentText(report)}`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <StatusBadge report={report} />
                        {action?.(report)}
                    </div>
                </li>
            ))}
        </ul>
    );
}
