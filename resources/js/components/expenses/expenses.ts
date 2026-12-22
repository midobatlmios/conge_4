/** Expense reports (roadmap 7.3). */
export type ReportStatus = 'draft' | 'submitted' | 'manager_approved' | 'approved' | 'refused';

export type ExpenseReport = {
    id: number;
    user_id: number;
    name: string | null;
    title: string;
    status: ReportStatus;
    status_label: string;
    submitted_on: string | null;
    claimed: number;
    approved: number;
    paid: boolean;
    paid_outside_on: string | null;
    payslip_month: string | null;
};

export type ExpenseItem = {
    id: number;
    category: string;
    ceiling: number | null;
    spent_on: string;
    description: string | null;
    amount: number;
    approved_amount: number;
    receipt_name: string;
};

export type ExpenseReportDetail = ExpenseReport & {
    refusal_reason: string | null;
    manager_decided_by: string | null;
    manager_decided_on: string | null;
    decided_by: string | null;
    decided_on: string | null;
    items: ExpenseItem[];
};

export type ExpenseCategory = { id: number; name: string; ceiling: number | null };
