/** What « Connexions API » shows of a connected program and its key (ApiKeyController::present()). */
export interface ApiKey {
    id: number;
    name: string;
    purpose: string;
    /** Who runs the program; null: the company itself. */
    provider: string | null;
    /** How the key starts: enough to tell which one a program uses. */
    start: string;
    permissions: string[];
    state: 'active' | 'expired' | 'revoked';
    /** The last day it works. */
    expires_on: string;
    /** Only when the end is near. */
    days_left: number | null;
    cndp_authorised_on: string | null;
    created_at: string;
    created_by: string | null;
    revoked_at: string | null;
    revoked_by: string | null;
    last_used_at: string | null;
    last_ip: string | null;
    calls: number;
    failed: number;
}

export interface Permission {
    value: string;
    label: string;
    description: string;
}

export interface Limits {
    callsPerMinute: number;
    /** Calls are counted over this many days. */
    days: number;
    /** The end dates that can be chosen, and the one proposed. */
    firstDay: string;
    lastDay: string;
    proposedDay: string;
}

/** Whether a new key has everyone accept the notice again. */
export interface NoticeChange {
    again: boolean;
    againWithReasons: boolean;
    /** Accounts concerned. */
    people: number;
}
