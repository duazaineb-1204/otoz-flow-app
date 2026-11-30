import type { PillTone } from '@/components/flow/Pill.vue';

/**
 * Alerts (design `alertsPage()`). Pure, tested in
 * tests/js/alertsRegression.mjs.
 */
export type AlertRow = {
    id: string;
    read: boolean;
    at: string;
    type: string;
    level: 'critical' | 'warning' | 'info' | 'success';
    kind: 'mention' | 'task' | 'deadline' | 'stage';
    carId: number | null;
    folderNo: string | null;
    params: Record<string, string | number | null>;
};

/**
 * The shared `alertState` prop (app/Support/AlertFeed.php): the one value
 * the bell, the rail's Alerts badge and Today's critical banner all read.
 */
export type AlertState = {
    unread: number;
    latest: AlertRow[];
    critical: AlertRow[];
};

/** The props an alert change reloads, and the only ones the poll asks for. */
export const ALERT_PROPS = ['alertState'];

/** Refresh every 30 seconds; Inertia's poll stops while the tab is hidden. */
export const ALERT_POLL = {
    interval: 30_000,
    request: { only: ALERT_PROPS },
    options: { background: 'pause' as const },
};

/**
 * Mark one alert read in the shared state right away (the server confirms
 * a moment later), so every badge drops together. Returns false when it
 * was already read.
 */
export function markReadIn(state: AlertState, id: string): boolean {
    const row = state.latest.find((alert) => alert.id === id);

    if (row?.read) {
        return false;
    }

    if (row) {
        row.read = true;
    }

    state.critical = state.critical.filter((alert) => alert.id !== id);
    state.unread = Math.max(0, state.unread - 1);

    return true;
}

/** Mark everything read in the shared state right away. */
export function markAllReadIn(state: AlertState): void {
    state.latest.forEach((alert) => (alert.read = true));
    state.critical = [];
    state.unread = 0;
}

/**
 * Open an alert: mark it read first and open its car only once the server
 * has the read. Opening the car is a navigation, which would cancel a
 * read request still in flight, so it must wait.
 */
export function openAlert(
    alert: AlertRow,
    markRead: (id: string, then: () => void) => void,
    openCar: (carId: number) => void,
): void {
    const go = (): void => {
        if (alert.carId) {
            openCar(alert.carId);
        }
    };

    if (alert.read) {
        go();

        return;
    }

    markRead(alert.id, go);
}

export type AlertFilter =
    'all' | 'unread' | 'action' | 'mention' | 'deadline' | 'stage';

/**
 * The Alerts page's tab counts. "Unread" is the shared unread count (the
 * same number as the bell and the rail badge); the rest count the list.
 */
export function filterCounts(
    alerts: AlertRow[],
    unread: number,
): Record<AlertFilter, number> {
    const counts = {} as Record<AlertFilter, number>;

    for (const key of ALERT_FILTERS) {
        counts[key] =
            key === 'unread' ? unread : filterAlerts(alerts, key).length;
    }

    return counts;
}

export const ALERT_FILTERS: AlertFilter[] = [
    'all',
    'unread',
    'action',
    'mention',
    'deadline',
    'stage',
];

export function filterAlerts(
    alerts: AlertRow[],
    filter: AlertFilter,
): AlertRow[] {
    return alerts.filter((alert) => {
        switch (filter) {
            case 'all':
                return true;
            case 'unread':
                return !alert.read;
            case 'action':
                return alert.level === 'critical' || alert.level === 'warning';
            case 'mention':
                return alert.kind === 'mention' || alert.kind === 'task';
            default:
                return alert.kind === filter;
        }
    });
}

export function levelTone(level: AlertRow['level']): PillTone {
    return (
        {
            critical: 'bad',
            warning: 'warn',
            info: 'info',
            success: 'ok',
        } as const
    )[level];
}

type Translate = (key: string, params?: Record<string, unknown>) => string;

/** The alert's sentence, with its stage and document keys in words. */
export function alertText(alert: AlertRow, t: Translate): string {
    const params: Record<string, unknown> = { ...alert.params };

    for (const key of ['stage', 'next'] as const) {
        if (typeof params[key] === 'string') {
            params[key] = t(`stages.${params[key]}`);
        }
    }

    if (typeof params.document === 'string') {
        params.document = t(`docs.${params.document}`);
    }

    if (typeof params.documents === 'string') {
        params.documents = params.documents
            .split(',')
            .map((doc) => t(`docs.${doc}`))
            .join(', ');
    }

    if (typeof params.certificate === 'string') {
        params.certificate = t(`alerts.certificates.${params.certificate}`);
    }

    return t(`alerts.types.${alert.type}`, params);
}
