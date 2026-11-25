import assert from 'node:assert/strict';
import { fieldLabelKey, isFilled, layoutFields, optionLabel } from '../../resources/js/lib/stageWork.ts';

/*
 * Stage work layout: Basic keeps only empty fields open and folds the
 * filled ones; Advanced shows all; groups keep their order; hidden fields
 * are counted, not shown. Labels for fields and options.
 */

const field = (key, value, extra = {}) => ({
    key, type: 'text', group: null, value, options: [], visible: true, lock: null, ...extra,
});

const fields = [
    field('export_cert.ad_received_date', '2026-11-05', { group: 'jp' }),
    field('export_cert.issue_ec_date', null, { group: 'jp' }),
    field('export_cert.share_ec', null, { group: 'pk', type: 'select' }),
    field('export_cert.english_ec', 'done', { group: 'pk', type: 'select' }),
    field('export_cert.insurer', null, { group: 'insurance', visible: false }),
];

const keys = (list) => list.map((f) => f.key);

const basic = layoutFields(fields, 'basic');
assert.deepEqual(basic.open.map((b) => [b.group, keys(b.fields)]), [
    ['jp', ['export_cert.issue_ec_date']],
    ['pk', ['export_cert.share_ec']],
]);
assert.deepEqual(keys(basic.filled), ['export_cert.ad_received_date', 'export_cert.english_ec']);
assert.equal(basic.hidden, 1);

const advanced = layoutFields(fields, 'advanced');
assert.deepEqual(advanced.open.map((b) => [b.group, b.fields.length]), [['jp', 2], ['pk', 2]]);
assert.deepEqual(advanced.filled, []);

// A tick counts as filled only when ticked; false is still "to do".
assert.equal(isFilled(field('car_sale.customer_approval', false, { type: 'check' })), false);
assert.equal(isFilled(field('car_sale.customer_approval', true, { type: 'check' })), true);
// Payment counts as filled only once Fully Paid.
const payment = (status) => field('finance.payment_status', { status, percentage: null, source: 'manual', reason: 'x', setAt: null }, { type: 'payment' });
assert.equal(isFilled(payment(null)), false);
assert.equal(isFilled(payment('partially_paid')), false);
assert.equal(isFilled(payment('fully_paid')), true);
assert.equal(isFilled(field('car.has_shaken', false, { type: 'bool' })), true);
assert.equal(isFilled(field('car.lot_no', '')), false);

const t = (key, params) => (params === undefined ? key : `${key}:${JSON.stringify(params)}`);
assert.equal(fieldLabelKey('car_sale.vehicle_check'), 'req.car_sale.vehicle_check');
assert.equal(fieldLabelKey('finance.payment_status'), 'payment.status');
assert.equal(optionLabel(field('x.y', null, { type: 'select' }), { value: 'fully_paid', label: 'fully_paid' }, t), 'opt.fully_paid');
assert.equal(optionLabel(field('insp_ship.ic_validity_months', null, { type: 'select' }), { value: 3, label: '3' }, t), 'stageWork.months:3');
assert.equal(optionLabel(field('car.make_id', null, { type: 'lookup' }), { value: 1, label: 'Toyota' }, t), 'Toyota');

console.log('stageWorkRegression: ok');
