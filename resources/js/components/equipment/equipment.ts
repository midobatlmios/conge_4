import { HrFile } from '@/components/hr-files/HrFiles';

/** Equipment handed to employees (roadmap 7.6). */
export type EquipmentItem = {
    id: number;
    kind: string;
    kind_label: string;
    name: string;
    reference: string | null;
    purchased_on: string | null;
    value: number | null;
    notes: string | null;
    retired_on: string | null;
    retired_reason: string | null;
    /** Set while someone has it. */
    assignment_id: number | null;
    holder_id: number | null;
    holder: string | null;
    holder_left: boolean;
    handed_on: string | null;
};

export type HandoverLine = {
    id: number;
    label: string;
    condition_out: string;
    returned_on: string | null;
    condition_in: string | null;
    lost: boolean;
    return_notes: string | null;
};

export type Handover = { id: number; handed_on: string; notes: string | null; items: HandoverLine[]; files: HrFile[] };
