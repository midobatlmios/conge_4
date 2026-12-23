import { HrFile } from '@/components/hr-files/HrFiles';

/** Occupational health (roadmap 7.7): Admin and RH only. */
export type DueVisit = {
    user_id: number;
    name: string;
    kind: string;
    kind_label: string;
    due_on: string;
    overdue: boolean;
    /** Appointment already booked. */
    planned_on: string | null;
};

export type MedicalVisit = {
    id: number;
    user_id: number;
    name: string | null;
    kind: string;
    kind_label: string;
    planned_on: string | null;
    done_on: string | null;
    doctor: string | null;
    result: string | null;
    result_label: string | null;
    restrictions: string | null;
    next_due_on: string | null;
    files: HrFile[];
};

export type AccidentStep = { key: string; label: string; due_on: string | null; done_on: string | null; overdue: boolean; late: boolean };

export type WorkAccident = {
    id: number;
    user_id: number;
    name: string | null;
    kind: string;
    kind_label: string;
    occurred_at: string;
    place: string;
    circumstances: string;
    injuries: string | null;
    witnesses: string | null;
    reported_on: string;
    reported_late: boolean;
    insurer: string | null;
    claim_number: string | null;
    insurer_declared_on: string | null;
    labour_declared_on: string | null;
    certificate_received_on: string | null;
    certificate_sent_on: string | null;
    stop_from: string | null;
    stop_to: string | null;
    healed_on: string | null;
    steps: AccidentStep[];
    files: HrFile[];
};

/** On an employee's file: no restrictions, no circumstances. */
export type EmployeeHealth = {
    next: DueVisit | null;
    visits: Omit<MedicalVisit, 'restrictions'>[];
    accidents: { id: number; kind_label: string; occurred_on: string; pending: number }[];
};
