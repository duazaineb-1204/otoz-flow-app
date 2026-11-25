/**
 * Lifecycle in the car drawer: cancel / release, and the claims checklist
 * on Completed (design `completedPanel()`). Pure, tested in
 * tests/js/closingRegression.mjs.
 */
export type ClaimKey = 'delay' | 'rebate' | 'shaken';

export type ClaimState = {
    status: string | null;
    done: boolean;
    applies: boolean;
    options: string[];
};

export type ClaimsSummary = {
    claims: Record<ClaimKey, ClaimState>;
    recycleDone: boolean;
    /** Still open, in order: recycle, delay, rebate, shaken. */
    pending: string[];
    editable: boolean;
};

export type ReopenInfo = {
    stage: string | null;
    pending: {
        id: number;
        stage: string;
        reason: string;
        by: string | null;
        at: string;
    } | null;
    canDecide: boolean;
};

export type ClosingData = {
    cancellable: boolean;
    releasable: boolean;
    cancel: {
        reason: string | null;
        note: string | null;
        at: string | null;
        stage: string | null;
    } | null;
    cancelReasons: string[];
    claims: ClaimsSummary | null;
    reopen: ReopenInfo;
};

type Translate = (key: string, params?: Record<string, unknown>) => string;

/** "Still open before Fully Completed: Recycle claim, Delay claim." */
export function openClaimsText(pending: string[], t: Translate): string {
    return pending.map((claim) => t(`closing.claim.${claim}`)).join(', ');
}

/** The claims shown as selects (shaken only when the car had shaken). */
export function visibleClaims(summary: ClaimsSummary): ClaimKey[] {
    return (['delay', 'rebate', 'shaken'] as const).filter(
        (claim) => summary.claims[claim].applies,
    );
}
