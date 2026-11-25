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

// Inland request events; choosing another company names both.
const inland = (field, extra = {}) => entry('inland', { stage: 'inland', field, ...extra });
assert.equal(
    activityText(inland('inland.request', { new: 'Global Autos' }), t, te),
    'activity.inland.request{"user":"Aiko Sato","company":"Global Autos","old":null,"yard":"Global Autos"}',
);
assert.ok(activityText(inland('inland.request', { old: 'Global Autos', new: 'HBI Co.' }), t, te).startsWith('activity.inland.requestOther'));
assert.ok(activityText(inland('inland.reply', { new: 'HBI Co.' }), t, te).startsWith('activity.inland.reply'));
assert.ok(activityText(inland('inland.arrival', { new: 'Yokohama Yard' }), t, te).includes('"yard":"Yokohama Yard"'));
assert.ok(activityText(inland('inland.timeout', { user: null, new: 'HBI Co.' }), t, te).includes('"user":"activity.someone"'));
assert.deepEqual(filterActivity([inland('inland.reply')], 'stages').length, 1);
assert.deepEqual(filterActivity([inland('inland.reply')], 'fields').length, 0);

// Inspection failure events; the sale's profit / loss goes through the money formatter.
const insp = (field, value, extra = {}) => entry('inspection', { stage: 'insp_ship', field, new: value, ...extra });
const money = (amount, currency) => `${Number(amount)}|${currency}`;
assert.equal(activityText(insp('inspection.decision', 'repair'), t, te), 'activity.inspection.decision_repair{"user":"Aiko Sato","value":"repair"}');
assert.ok(activityText(insp('inspection.decision', 're_auction'), t, te).startsWith('activity.inspection.decision_re_auction'));
assert.ok(activityText(insp('inspection.repaired', 'no_reinspection'), t, te).startsWith('activity.inspection.repaired_no_reinspection'));
assert.ok(activityText(insp('inspection.reinspection', 'failed'), t, te).startsWith('activity.inspection.reinspection_failed'));
assert.equal(
    activityText(insp('inspection.sold', '-150000.00 JPY'), t, te, money),
    'activity.inspection.soldProfitLoss{"user":"Aiko Sato","value":"-150000|JPY"}',
);
assert.equal(activityText(insp('inspection.sold', null), t, te), 'activity.inspection.sold{"user":"Aiko Sato","value":null}');
assert.equal(filterActivity([insp('inspection.sold', null)], 'stages').length, 1);

// Payment set by hand: the status in words and the reason.
const paid = entry('payment', { stage: 'finance', field: 'finance.payment_status', new: 'fully_paid', message: 'Transfer confirmed' });
assert.equal(
    activityText(paid, t, (key) => key === 'opt.fully_paid'),
    'activity.payment{"user":"Aiko Sato","value":"opt.fully_paid","reason":"Transfer confirmed"}',
);
assert.equal(filterActivity([paid], 'fields').length, 1);
assert.equal(filterActivity([paid], 'stages').length, 0);

// Docs Dispatch: the documents named, the method or the receipt.
const sent = entry('dispatch', { stage: 'docs_dispatch', field: 'dispatch.sent', new: 'courier', message: 'export_certificate, original_bl' });
assert.equal(
    activityText(sent, t, te),
    'activity.dispatch.sent{"user":"Aiko Sato","documents":"dispatch.documents.export_certificatedispatch.separatordispatch.documents.original_bl","method":"dispatch.methods.courier"}',
);
assert.ok(activityText({ ...sent, field: 'dispatch.receipt', new: 'not_received' }, t, te).startsWith('activity.dispatch.not_received'));
assert.equal(filterActivity([sent], 'stages').length, 1);

// Lifecycle: cancelled with reason and note, released, the status changing.
const life = (field, extra) => entry('lifecycle', { field, ...extra });
assert.equal(
    activityText(life('lifecycle.cancelled', { new: 'customer_withdrew', message: 'Buyer backed out' }), t, te),
    'activity.lifecycle.cancelled{"user":"Aiko Sato","reason":"closing.reasons.customer_withdrew","note":" · Buyer backed out"}',
);
assert.equal(activityText(life('lifecycle.released', {}), t, te), 'activity.lifecycle.released{"user":"Aiko Sato"}');
assert.equal(
    activityText(life('lifecycle.status', { new: 'fully_completed', user: null }), t, te),
    'activity.lifecycle.status{"status":"drawer.lifecycle.fully_completed"}',
);
assert.equal(filterActivity([life('lifecycle.released', {})], 'stages').length, 1);

// Internal claims.
const claimEntry = entry('claim', { field: 'claim.delay', new: 'received' });
assert.equal(
    activityText(claimEntry, t, te),
    'activity.claim{"user":"Aiko Sato","claim":"closing.claim.delay","status":"closing.status.received"}',
);
assert.ok(activityText({ ...claimEntry, new: null }, t, te).startsWith('activity.claimCleared'));
assert.equal(filterActivity([claimEntry], 'fields').length, 1);

console.log('activityRegression: ok');
