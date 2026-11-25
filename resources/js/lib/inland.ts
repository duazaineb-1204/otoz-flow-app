import type { PillTone } from '@/components/flow/Pill.vue';

/**
 * The Inland request (design `inlandPanel()` and the Board card): where it
 * stands and what can be done next.
 */
export type InlandStatus = 'not_sent' | 'requested' | 'approved' | 'received';

export type InlandMode = 'same_company' | 'separate_parties';

export type InlandOption = { id: number; name: string };

export type InlandPanelData = {
    status: InlandStatus;
    mode: InlandMode;
    companyId: number | null;
    company: string | null;
    senderName: string | null;
    receiverName: string | null;
    notes: string | null;
    requestedAt: string | null;
    replyDueAt: string | null;
    hoursSinceRequest: number | null;
    overdue: boolean;
    receivedAt: string | null;
    yardId: number | null;
    companies: InlandOption[];
    yards: InlandOption[];
};

/** The Board card's inland row. */
export type BoardInland = {
    source: string | null;
    company: string | null;
    status: InlandStatus;
    overdue: boolean;
};

/** Pill colour: grey not sent, amber waiting (red once overdue), blue approved, green received. */
export function inlandTone(status: InlandStatus, overdue: boolean): PillTone {
    if (status === 'requested') {
        return overdue ? 'bad' : 'warn';
    }

    return ({ not_sent: 'neutral', approved: 'info', received: 'ok' } as const)[
        status
    ];
}

/** The buttons the panel offers in each status (design: one step at a time). */
export function inlandActions(
    status: InlandStatus,
): ('send' | 'reply' | 'another' | 'arrival')[] {
    return {
        not_sent: ['send'] as const,
        requested: ['reply', 'another'] as const,
        approved: ['arrival'] as const,
        received: [] as const,
    }[status].slice();
}

/** Can the request go out: a company, and both parties when they are separate. */
export function canSendInland(form: {
    companyId: number | null;
    mode: InlandMode;
    senderName: string;
    receiverName: string;
}): boolean {
    if (form.companyId === null) {
        return false;
    }

    return (
        form.mode === 'same_company' ||
        (form.senderName.trim() !== '' && form.receiverName.trim() !== '')
    );
}

/** Today in Japan as YYYY-MM-DD (arrival dates are Japan days). */
export function japanToday(now: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Tokyo',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(now);
}
