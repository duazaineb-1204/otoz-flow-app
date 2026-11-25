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

export type AlertFilter =
    'all' | 'unread' | 'action' | 'mention' | 'deadline' | 'stage';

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
