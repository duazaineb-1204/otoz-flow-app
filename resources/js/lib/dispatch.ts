import type { PillTone } from '@/components/flow/Pill.vue';

/**
 * Docs Dispatch records (design `dispatchPanel()` and the dispatch
 * dialog). Pure, tested in tests/js/dispatchRegression.mjs.
 */
export type DispatchMethod = 'courier' | 'email_whatsapp';

export type Receipt = 'pending' | 'received' | 'not_received';

export type DispatchRecord = {
    id: number;
    documents: string[];
    method: DispatchMethod;
    trackingNo: string | null;
    sentTo: string | null;
    dispatchedOn: string;
    expectedBy: string | null;
    receipt: Receipt;
};

export type DispatchData = {
    records: DispatchRecord[];
    /** Papers the rules ask for, and whether they have gone. */
    required: Record<string, boolean>;
    choices: string[];
    sentTo: string | null;
    lastDate: string | null;
    delivered: boolean;
    defaultSentTo: string | null;
};

export function receiptTone(receipt: Receipt): PillTone {
    return ({ pending: 'warn', received: 'ok', not_received: 'bad' } as const)[
        receipt
    ];
}

/**
 * What the dialog ticks to start with: the required papers not sent yet
 * (design: everything but the English EC), or all required ones if every
 * one has gone (a re-send).
 */
export function preselected(data: DispatchData): string[] {
    const unsent = Object.entries(data.required)
        .filter(([, sent]) => !sent)
        .map(([doc]) => doc);

    return unsent.length ? unsent : Object.keys(data.required);
}

/** The dispatch can be saved: papers chosen, a date, and a tracking number for a courier. */
export function canRecordDispatch(form: {
    documents: string[];
    method: DispatchMethod;
    trackingNo: string;
    dispatchedOn: string;
}): boolean {
    return (
        form.documents.length > 0 &&
        form.dispatchedOn !== '' &&
        (form.method !== 'courier' || form.trackingNo.trim() !== '')
    );
}
