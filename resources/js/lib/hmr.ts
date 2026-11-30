/**
 * Development only. The app shell (AppLayout and everything it renders:
 * rail, bell, drawer, dialogs) is an Inertia persistent layout that stays
 * mounted across pages. Hot-swapping its files in a running tab can leave
 * Vue holding a removed element, and every later page change then fails
 * with "Cannot read properties of null (reading 'parentNode')". So only
 * page components (and styles) are hot-swapped; any other script change
 * reloads the tab. Tested in tests/js/alertsRegression.mjs.
 */
export function needsFullReload(
    updates: { type: string; path: string }[],
): boolean {
    return updates.some(
        (update) =>
            update.type === 'js-update' &&
            !update.path.includes('/resources/js/pages/'),
    );
}
