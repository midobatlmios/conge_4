/** Training plan, sessions and the skills matrix (roadmap 7.2). */
export type Session = {
    id: number;
    starts_on: string;
    ends_on: string;
    hours: number;
    location: string | null;
    trainer: string | null;
    cost: number;
    status: 'planned' | 'done' | 'cancelled';
    status_label: string;
    participants_count: number;
    present_count: number;
    refund_status: 'none' | 'to_file' | 'filed' | 'refunded' | 'rejected';
    refund_label: string;
    refund_reference: string | null;
    refund_expected: number | null;
    refund_filed_on: string | null;
    refund_received: number | null;
    refund_received_on: string | null;
    refund_deadline: string;
    refund_late: boolean;
};

export type Training = {
    id: number;
    year: number;
    title: string;
    objective: string | null;
    provider: string | null;
    skill_id: number | null;
    skill: string | null;
    budget: number;
    sessions: Session[];
    needs: string[];
};

export type Need = {
    id: number;
    user_id: number;
    name: string;
    job_title: string | null;
    review_year: number;
    needs: string;
    training_id: number | null;
    training: string | null;
};

export type Level = { value: number; label: string };

export type Matrix = {
    skills: { id: number; name: string }[];
    levels: Level[];
    people: { id: number; name: string; department: string | null; levels: Record<string, number> }[];
};

export type OwnTraining = {
    id: number;
    title: string;
    provider: string | null;
    starts_on: string;
    ends_on: string;
    location: string | null;
    session_hours: number;
    status: 'registered' | 'present' | 'absent';
    status_label: string;
    hours: number | null;
};

export type OwnSkill = { name: string; level: number; level_label: string; assessed_on: string };

export const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';
