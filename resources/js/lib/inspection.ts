import type { PillTone } from '@/components/flow/Pill.vue';
import type { Money } from '@/lib/stageWork';

/**
 * "Inspection failed · next action" (design `inspectionPanel()`): what the
 * panel shows at each point. Pure, tested in
 * tests/js/inspectionRegression.mjs.
 */
export type CycleStatus =
    | 'open'
    | 'repair_completed'
    | 're_inspection_passed'
    | 're_inspection_failed'
    | 'abandoned_for_reauction';

export type RepairCycleNow = {
    number: number;
    status: CycleStatus;
    quotedCost: Money | null;
    actualCost: Money | null;
    repairDate: string | null;
    notes: string | null;
    customerApproval: 'yes' | 'no' | null;
    awaitsReinspection: boolean;
};

export type RepairCycleRow = {
    number: number;
    status: CycleStatus;
    actualCost: Money | null;
    repairDate: string | null;
    reInspectionResult: 'pass' | 'failed' | null;
    reInspectionDate: string | null;
};

export type ReauctionInfo = {
    status: 'requested' | 'completed';
    reason: string | null;
    saleMethod: 'local_sale' | 'auction_site_sale' | null;
    buyer: string | null;
    auctionSite: string | null;
    lotNo: string | null;
    purchasePrice: Money | null;
    salePrice: Money | null;
    profitLoss: Money | null;
    saleDate: string | null;
};

export type InspectionFailureData = {
    failed: boolean;
    failReason: string | null;
    decision: 'repair' | 're_auction' | null;
    cycle: RepairCycleNow | null;
    cycles: RepairCycleRow[];
    totalRepairCost: Money | null;
    reauction: ReauctionInfo | null;
    dealers: { id: number; name: string }[];
    auctionSites: { id: number; name: string }[];
};

/** Where the failure stands; each phase shows one set of controls. */
export type FailurePhase =
    | 'choose'
    | 'repairing'
    | 'awaiting_reinspection'
    | 'passed'
    | 'declined'
    | 'reauction'
    | 'sold';

export function failurePhase(data: InspectionFailureData): FailurePhase {
    if (data.decision === 're_auction' || data.reauction) {
        return data.reauction?.status === 'completed' ? 'sold' : 'reauction';
    }

    const cycle = data.cycle;

    if (data.decision !== 'repair' || cycle === null) {
        return 'choose';
    }

    if (cycle.status === 're_inspection_passed') {
        return 'passed';
    }

    if (cycle.status === 'repair_completed') {
        return cycle.customerApproval === 'yes'
            ? 'awaiting_reinspection'
            : 'declined';
    }

    return 'repairing';
}

/** The repair can be marked done once its date, actual cost and the customer's answer are in. */
export function canMarkRepaired(cycle: RepairCycleNow | null): boolean {
    return (
        cycle !== null &&
        cycle.status === 'open' &&
        cycle.repairDate !== null &&
        cycle.actualCost !== null &&
        cycle.customerApproval !== null
    );
}

/** Pill colour for a cycle in the history table. */
export function cycleTone(row: RepairCycleRow): PillTone {
    return (
        {
            open: 'warn',
            repair_completed: 'warn',
            re_inspection_passed: 'ok',
            re_inspection_failed: 'bad',
            abandoned_for_reauction: 'neutral',
        } as const
    )[row.status];
}

/** Profit (ok), loss (bad) or break-even (neutral). */
export function profitTone(profit: Money | null): PillTone {
    if (profit === null) {
        return 'neutral';
    }

    const value = Number(profit.amount);

    return value > 0 ? 'ok' : value < 0 ? 'bad' : 'neutral';
}
