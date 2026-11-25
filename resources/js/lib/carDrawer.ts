/**
 * The car drawer is part of the URL (?car=<id>), so a link to a car opens
 * it on any page and Back closes it. Pure helpers, tested in
 * tests/js/carDrawerRegression.mjs.
 */

/** The same address with the car set (or removed when `id` is null). */
export function urlWithCar(href: string, id: number | null): string {
    const url = new URL(href, 'http://local');

    if (id === null) {
        url.searchParams.delete('car');
    } else {
        url.searchParams.set('car', String(id));
    }

    return url.pathname + url.search + url.hash;
}

export type StepStatus = 'done' | 'current' | 'locked' | 'skipped';

/** The stepper label key for a step's status. */
export function stepLabelKey(status: StepStatus): string {
    return {
        done: 'drawer.stepDone',
        current: 'drawer.stepCurrent',
        locked: 'drawer.stepLocked',
        skipped: 'drawer.stepSkipped',
    }[status];
}

/** Money as written on the car: yen without decimals, others with two. */
export function formatMoney(
    amount: string | number | null,
    currency: string | null,
    locale = 'en',
): string | null {
    if (amount === null || currency === null) {
        return null;
    }

    const value = Number(amount);
    const decimals = currency === 'JPY' ? 0 : 2;

    return `${value.toLocaleString(locale === 'ja' ? 'ja-JP' : 'en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    })} ${currency}`;
}
