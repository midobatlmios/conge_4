import { formatDate } from '@/components/employees/personal-data';
import { HrFile } from '@/components/hr-files/HrFiles';
import { Badge } from '@/components/ui/badge';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

/** Disciplinary cases (roadmap 7.5): Admin and RH only. */
export type CaseState = 'open' | 'convoked' | 'heard' | 'decided' | 'notified' | 'dropped' | 'cancelled';

export type CaseSummary = {
    id: number;
    number: string;
    user_id: number;
    name: string | null;
    sanction: 'avertissement' | 'blame' | 'mise_a_pied';
    sanction_label: string;
    state: CaseState;
    state_label: string;
    facts_on: string;
    notified_on: string | null;
    /** The next step with a legal deadline. */
    next: { label: string; due_on: string; overdue: boolean } | null;
};

export type DisciplinaryCase = CaseSummary & {
    job_title: string | null;
    needs_hearing: boolean;
    noticed_on: string;
    facts: string;
    hearing_deadline: string;
    convoked_on: string | null;
    hearing_at: string | null;
    hearing_place: string | null;
    hearing_outcome: string | null;
    hearing_outcome_label: string | null;
    hearing_held_on: string | null;
    staff_representative: string | null;
    minutes: string | null;
    inspector_on: string | null;
    decided_on: string | null;
    grounds: string | null;
    suspension_from: string | null;
    suspension_to: string | null;
    suspension_days: number;
    notification_deadline: string | null;
    notified_by: 'main' | 'lettre' | null;
    notification_reference: string | null;
    closed_on: string | null;
    closed_reason: string | null;
    warnings: string[];
    files: HrFile[];
};

/** « Blâme (2e) »: the rank is added by the server; only the name is translated. */
export function sanctionText(summary: Pick<CaseSummary, 'sanction_label'>): string {
    const [, name, rank] = summary.sanction_label.match(/^(.*?)( \(\d+e\))?$/) ?? [null, summary.sanction_label, ''];
    return `${t(name ?? '')}${rank ?? ''}`;
}

export function StateBadge({ summary }: { summary: Pick<CaseSummary, 'state' | 'state_label'> }) {
    const tone = {
        open: 'border-orange-600 text-orange-700 dark:text-orange-400',
        convoked: 'border-orange-600 text-orange-700 dark:text-orange-400',
        heard: 'border-orange-600 text-orange-700 dark:text-orange-400',
        decided: 'border-orange-600 text-orange-700 dark:text-orange-400',
        notified: 'border-green-600 text-green-700 dark:text-green-400',
        dropped: '',
        cancelled: '',
    }[summary.state];

    return (
        <Badge variant="outline" className={tone}>
            {t(summary.state_label)}
        </Badge>
    );
}

/** « avant le 12/01/2027 », in red once late. */
export function DueText({ due_on, overdue }: { due_on: string; overdue: boolean }) {
    return (
        <span className={overdue ? 'text-red-700 dark:text-red-400' : 'text-orange-700 dark:text-orange-400'}>
            {overdue ? t('délai dépassé depuis le :date', { date: formatDate(due_on) }) : t('avant le :date', { date: formatDate(due_on) })}
        </span>
    );
}

export function CaseList({ cases, withName = false, empty }: { cases: CaseSummary[]; withName?: boolean; empty: string }) {
    if (cases.length === 0) return <p className="text-muted-foreground text-sm">{empty}</p>;

    return (
        <ul className="divide-y text-sm">
            {cases.map((item) => (
                <li key={item.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                    <div className="min-w-0 flex-1">
                        <Link href={`/admin/disciplinaire/${item.id}`} className="font-medium hover:underline">
                            {withName ? `${item.name} · ${sanctionText(item)}` : sanctionText(item)}
                        </Link>
                        <p className="text-muted-foreground text-xs">
                            {item.number} · {t('faits du :date', { date: formatDate(item.facts_on) })}
                            {item.notified_on && ` · ${t('remise le :date', { date: formatDate(item.notified_on) })}`}
                        </p>
                    </div>
                    {item.next && (
                        <span className="text-xs">
                            {t(item.next.label)} <DueText {...item.next} />
                        </span>
                    )}
                    <StateBadge summary={item} />
                </li>
            ))}
        </ul>
    );
}
