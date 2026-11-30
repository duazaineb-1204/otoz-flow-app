import assert from 'node:assert/strict';
import { filterCounts, markAllReadIn, markReadIn, openAlert } from '../../resources/js/lib/alerts.ts';
import { needsFullReload } from '../../resources/js/lib/hmr.ts';

/*
 * Alert counts and opening alerts (branch fix-alert-counts).
 */

const row = (id, extra = {}) => ({ id, read: false, at: '', type: 'mention', level: 'info', kind: 'mention', carId: 7, folderNo: '26-1', params: {}, ...extra });

/*
 * Open marks the alert read. A tiny model of Inertia's router: a new
 * visit cancels a request still in flight; a request that finishes saves
 * the read on the "server" and then runs its callback.
 */
function fakeRouter() {
    const server = new Set();
    const opened = [];
    let pending = null;

    return {
        server,
        opened,
        markRead: (id, then) => (pending = { id, then }),
        openCar: (carId) => {
            pending = null; // navigation cancels the read in flight
            opened.push(carId);
        },
        finish: () => {
            if (pending) {
                server.add(pending.id);
                const { then } = pending;
                pending = null;
                then();
            }
        },
    };
}

{
    // The old Open: read and open at the same time -> the read is lost.
    const r = fakeRouter();
    r.markRead('a', () => {});
    r.openCar(7);
    r.finish();
    assert.equal(r.server.has('a'), false, 'model check: opening at once cancels the read');
}
{
    // Open marks the alert read: the car opens only after the read is saved.
    const r = fakeRouter();
    openAlert(row('a'), r.markRead, r.openCar);
    assert.deepEqual(r.opened, [], 'the car waits for the read');
    r.finish();
    assert.equal(r.server.has('a'), true, 'Open marks the alert read');
    assert.deepEqual(r.opened, [7]);
}
{
    // An alert already read just opens its car; one without a car only reads.
    const r = fakeRouter();
    openAlert(row('b', { read: true }), r.markRead, r.openCar);
    assert.deepEqual(r.opened, [7]);
    assert.equal(r.server.size, 0);
    const s = fakeRouter();
    openAlert(row('c', { carId: null }), s.markRead, s.openCar);
    s.finish();
    assert.equal(s.server.has('c'), true);
    assert.deepEqual(s.opened, []);
}

/*
 * Counts update together: the bell badge, the rail badge, the Alerts
 * page's Unread tab and Today's critical banner all come from one state.
 */
{
    const state = {
        unread: 3,
        latest: [row('a'), row('b', { level: 'critical' }), row('c')],
        critical: [row('b', { level: 'critical' })],
    };
    const page = [row('a'), row('b', { level: 'critical' }), row('c')];
    const shown = () => ({
        bell: state.unread,
        rail: state.unread,
        unreadTab: filterCounts(page, state.unread).unread,
        todayCritical: state.critical.length,
    });

    assert.deepEqual(shown(), { bell: 3, rail: 3, unreadTab: 3, todayCritical: 1 });
    markReadIn(state, 'b');
    assert.deepEqual(shown(), { bell: 2, rail: 2, unreadTab: 2, todayCritical: 0 }, 'counts update together after a read');
    markAllReadIn(state);
    assert.deepEqual(shown(), { bell: 0, rail: 0, unreadTab: 0, todayCritical: 0 }, 'counts update together after mark all read');
    assert.equal(filterCounts(page, 0).all, 3, 'other tabs still count the list');
}

/*
 * The console error: hot-swapping the always-mounted shell broke every
 * later page change, so those changes reload the tab; pages and styles
 * still hot-swap.
 */
const js = (path) => ({ type: 'js-update', path });
assert.equal(needsFullReload([js('/resources/js/layouts/AppLayout.vue')]), true);
assert.equal(needsFullReload([js('/resources/js/components/shell/AlertsBell.vue')]), true);
assert.equal(needsFullReload([js('/resources/js/pages/alerts/Index.vue')]), false);
assert.equal(needsFullReload([{ type: 'css-update', path: '/resources/css/app.css' }]), false);
assert.equal(needsFullReload([js('/resources/js/pages/Dashboard.vue'), js('/resources/js/layouts/AppLayout.vue')]), true);

console.log('alertCountsRegression: ok');
