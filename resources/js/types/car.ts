import type { ActivityEntry } from '@/lib/activity';
import type { StepStatus } from '@/lib/carDrawer';
import type { CertificateExpirySummary } from '@/lib/certificateExpiry';
import type { ChatData } from '@/lib/chat';
import type { ClosingData } from '@/lib/closing';
import type { DispatchData } from '@/lib/dispatch';
import type { DocumentsData } from '@/lib/documents';
import type { InlandPanelData } from '@/lib/inland';
import type { InspectionFailureData } from '@/lib/inspection';
import type { StageField } from '@/lib/stageWork';

/** One stage in the rules' report (App\Services\Flow\StageRules::report). */
export type StageReport = {
    key: string;
    status: StepStatus;
    missing: string[];
    documents: string[];
    blockers: string[];
    met: number;
    total: number;
    progress: number;
    canComplete: boolean;
};

/** The open car (shared prop `drawer`, App\Services\Flow\Query\CarDetailsQuery). */
export type CarDetails = {
    id: number;
    folderNo: string;
    referenceNo: string;
    chassisNo: string;
    lifecycle: string;
    stage: string;
    days: number;
    target: number;
    late: boolean;
    report: StageReport[];
    japanSideComplete: boolean;
    completion: StageCompletionPreview | null;
    history: StageStretch[];
    activity: ActivityEntry[];
    /** Stage key => its fields (App\Services\Flow\StageFields::forCar). */
    fields: Record<string, StageField[]>;
    vehicle: {
        year: number | null;
        month: number | null;
        make: string | null;
        model: string | null;
        modelCode: string | null;
        mileageKm: number | null;
        engineCc: number | null;
        fuel: string | null;
        transmission: string | null;
        steering: string | null;
        drive: string | null;
        exteriorColour: string | null;
        interiorColour: string | null;
        doors: number | null;
        seats: number | null;
        hasShaken: boolean | null;
    };
    purchase: {
        date: string | null;
        source: string | null;
        auctionSite: string | null;
        lotNo: string | null;
        posNo: string | null;
        price: string;
        currency: string;
        salePrice: string | null;
        saleCurrency: string | null;
    };
    destination: {
        countryId: number | null;
        country: string | null;
        port: string | null;
    };
    logistics: {
        loadPort: string | null;
        yard: string | null;
        shippingAgent: string | null;
    };
    dealer: string | null;
    owner: { id: number; name: string } | null;
    inspection: { required: boolean; reason: 'override' | 'country' };
    accessories: string[];
    /** Cancel / release, and the claims checklist at Completed. */
    closing: ClosingData;
    /** Chat tab: threads and who can be @mentioned. */
    comments: ChatData;
    /** Documents tab: files, missing important papers, cover photo. */
    documents: DocumentsData;
    /** Docs Dispatch records (null when it does not apply and nothing was sent). */
    dispatch: DispatchData | null;
    /** Payment history and the reversal hold on BL Release (DECISIONS.md D1). */
    payments: PaymentsData;
    /** Inspection failed · next action (null if the inspection never failed). */
    inspectionFailure: InspectionFailureData | null;
    /** Export Certificate expiry (null until the expiry date is set). */
    ecExpiry: CertificateExpirySummary | null;
    /** The Inland request panel (null before Inland with no request). */
    inland: InlandPanelData | null;
};

/** Where completing the current stage takes the car. */
export type StageCompletionPreview = { next: string | null; skipped: string[] };

/** A stretch of time in one step (stage_history). */
export type StageStretch = {
    stage: string;
    enteredAt: string;
    exitedAt: string | null;
    workingDays: number;
    target: number;
};

export type PaymentEventData = {
    id: number;
    kind: 'payment' | 'reversal' | 'resolved';
    before: string | null;
    after: string | null;
    percentage: number | null;
    reason: string;
    user: string | null;
    at: string;
};

export type PaymentsData = {
    reversalOpen: boolean;
    reversalSince: string | null;
    status: string | null;
    percentage: number | null;
    events: PaymentEventData[];
};
