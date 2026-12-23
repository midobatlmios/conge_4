import { intlLocale } from '@/lib/i18n';

/** Arrival and departure checklists, departures and the final settlement (roadmap 7.1). */
export type Option = { value: string; label: string };

export type ChecklistTask = {
    id: number;
    checklist_id: number;
    title: string;
    owner: 'rh' | 'manager' | 'employee' | 'person';
    owner_label: string;
    due_on: string;
    done_at: string | null;
    done_by: string | null;
    late: boolean;
    can_tick: boolean;
    employee: string | null;
    kind_label: string;
    /** Equipment to get back before the task can be ticked (7.6). */
    equipment_out: string[];
};

export type Checklist = {
    id: number;
    user_id: number;
    name: string | null;
    kind: 'arrivee' | 'depart';
    kind_label: string;
    reference_label: string;
    reference_date: string;
    completed_at: string | null;
    done: number;
    total: number;
    late: number;
    tasks: ChecklistTask[];
};

export type TemplateItem = {
    id: number;
    kind: 'arrivee' | 'depart';
    title: string;
    owner: ChecklistTask['owner'];
    owner_user_id: number | null;
    owner_label: string;
    due_days: number;
};

export type SettlementLine = { key: string; label: string; basis: string; computed: number; amount: number };

export type DepartureSummary = {
    id: number;
    user_id: number;
    name: string | null;
    job_title: string | null;
    reason_label: string;
    last_day: string;
    locked: boolean;
    left: boolean;
};

export type Departure = DepartureSummary & {
    reason: string;
    notified_on: string;
    notice_days: number;
    notice_worked: boolean;
    notes: string | null;
    settlement: { lines: SettlementLine[]; warnings: string[]; computed_on: string } | null;
    total: number;
    /** Loans and advances not paid back (7.9). */
    owed: number;
    locked_at: string | null;
    locked_by: string | null;
};

export type ReasonOption = Option & { notice: boolean };

export function formatMoney(amount: number): string {
    return `${amount.toLocaleString(intlLocale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 })} DH`;
}
