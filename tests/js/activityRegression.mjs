import assert from 'node:assert/strict';
import { activityText, filterActivity, valueText } from '../../resources/js/lib/activity.ts';

/*
 * Activity lines: added, stage completed (and where to), field set /
 * changed / cleared, with choice values translated; the filter.
 */

const t = (key, params) => (params ? `${key}${JSON.stringify(params)}` : key);
const known = new Set(['opt.yes', 'opt.invoice_paid']);
const te = (key) => known.has(key);

const entry = (type, extra = {}) => ({
    id: 1, type, stage: null, field: null, old: null, new: null, user: 'Aiko Sato', at: '2026-11-24T06:00:00Z', ...extra,
});

assert.equal(activityText(entry('created'), t, te), 'activity.created{"user":"Aiko Sato"}');
assert.equal(
    activityText(entry('stage', { stage: 'car_sale', new: 'data_entry' }), t, te),
    'activity.movedTo{"user":"Aiko Sato","stage":"stages.car_sale","next":"stages.data_entry"}',
);
assert.equal(
    activityText(entry('stage', { stage: 'completed' }), t, te),
    'activity.completed{"user":"Aiko Sato","stage":"stages.completed"}',
);
assert.equal(
    activityText(entry('field', { field: 'car_sale.vehicle_check', new: 'yes' }), t, te),
    'activity.set{"user":"Aiko Sato","field":"req.car_sale.vehicle_check","value":"opt.yes"}',
);
assert.equal(
    activityText(entry('field', { field: 'car_sale.auction_payment', old: 'pending', new: 'invoice_paid' }), t, te),
    'activity.changed{"user":"Aiko Sato","field":"req.car_sale.auction_payment","old":"pending","value":"opt.invoice_paid"}',
);
assert.equal(
    activityText(entry('field', { field: 'car.lot_no', old: '40211' }), t, te),
    'activity.cleared{"user":"Aiko Sato","field":"req.car.lot_no"}',
);
assert.equal(
    activityText(entry('created', { user: null }), t, te),
    'activity.created{"user":"activity.someone"}',
);

assert.equal(valueText('850000.00 JPY', t, te), '850000.00 JPY');

const feed = [entry('created', { id: 1 }), entry('field', { id: 2 }), entry('stage', { id: 3 })];
assert.deepEqual(filterActivity(feed, 'all').map((e) => e.id), [1, 2, 3]);
assert.deepEqual(filterActivity(feed, 'stages').map((e) => e.id), [1, 3]);
assert.deepEqual(filterActivity(feed, 'fields').map((e) => e.id), [2]);

console.log('activityRegression: ok');
