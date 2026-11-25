/**
 * Certificate expiry (App\Support\CertificateExpiry): the design's banner
 * on Export Cert, "Export Certificate expires in N days. Reminders at 7,
 * 5, 3, 2 and 1 days before." Amber within the first reminder, red once
 * expired. Pure, tested in tests/js/certificateExpiryRegression.mjs.
 */
export type ExpiryStatus = 'normal' | 'warning' | 'expired';

export type CertificateExpirySummary = {
    date: string;
    daysLeft: number;
    status: ExpiryStatus;
    reminders: number[];
};

type Translate = (
    key: string,
    params?: Record<string, unknown>,
    plural?: number,
) => string;

/** The banner's bold line: expires in N days, today, or expired N days ago. */
export function expiryHeadline(
    summary: CertificateExpirySummary,
    certificate: string,
    t: Translate,
): string {
    if (summary.daysLeft < 0) {
        return t(
            'expiry.expired',
            { certificate, days: -summary.daysLeft },
            -summary.daysLeft,
        );
    }

    if (summary.daysLeft === 0) {
        return t('expiry.today', { certificate });
    }

    return t(
        'expiry.in',
        { certificate, days: summary.daysLeft },
        summary.daysLeft,
    );
}

/** "Reminders at 7, 5, 3, 2 and 1 days before." */
export function reminderNote(reminders: number[], t: Translate): string {
    if (reminders.length === 0) {
        return '';
    }

    const list =
        reminders.length === 1
            ? String(reminders[0])
            : t('expiry.list', {
                  items: reminders.slice(0, -1).join(t('expiry.separator')),
                  last: reminders[reminders.length - 1],
              });

    return t('expiry.reminders', { days: list });
}
