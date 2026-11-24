import assert from 'node:assert/strict';
import {
    filterCars,
    hasFilters,
    nextActionText,
    NO_FILTERS,
    stageCounts,
    visibleColumns,
} from '../../resources/js/lib/board.ts';

/*
 * Board filtering and labels (design boardCars()): stage, office by the
 * stage's team, mine, late, blocked, text; columns hide empty conditional
 * stages; the "Next:" line.
 */

const stage = (key, teams, condition = null) => ({
    key, number: null, position: 0, label: key, plain: key, teams, target: 3, condition, alongside: false,
});

const stages = [
    stage('car_sale', ['JP']),
    stage('export_cert', ['JP', 'PK']),
    stage('insp_ship', ['JP'], 'inspection_required'),
    stage('finance', ['PK']),
];

const car = (id, overrides = {}) => ({
    id, folderNo: `26-${id}`, year: 2019, make: 'Toyota', model: 'Aqua', chassisNo: `NHP10-${id}`,
    destination: 'Karachi', country: 'Pakistan', dealer: 'Rehan Motors', stage: 'car_sale', days: 1,
    target: 3, late: false, blockers: [], progress: 50,
    next: { type: 'missing', key: 'car_sale.vehicle_check', more: 0 }, owner: null, mine: false,
    ...overrides,
});

const cars = [
    car(1),
    car(2, { stage: 'export_cert', late: true }),
    car(3, { stage: 'finance', blockers: ['finance_not_fully_paid'], mine: true, dealer: 'Kingston Cars', destination: 'Kingston' }),
];

const ids = (list) => list.map((c) => c.id);
const filtered = (filters) => ids(filterCars(cars, { ...NO_FILTERS, ...filters }, stages));

assert.deepEqual(filtered({}), [1, 2, 3]);
assert.deepEqual(filtered({ stage: 'finance' }), [3]);
assert.deepEqual(filtered({ office: 'japan' }), [1, 2]);
assert.deepEqual(filtered({ office: 'pakistan' }), [2, 3]);
assert.deepEqual(filtered({ lateOnly: true }), [2]);
assert.deepEqual(filtered({ blockedOnly: true }), [3]);
assert.deepEqual(filtered({ mine: true }), [3]);
assert.deepEqual(filtered({ query: 'kingston' }), [3]);
assert.deepEqual(filtered({ query: 'NHP10-2' }), [2]);
assert.deepEqual(filtered({ query: '  26-1 ' }), [1]);
assert.deepEqual(filtered({ office: 'japan', lateOnly: true }), [2]);

assert.equal(hasFilters(NO_FILTERS), false);
assert.equal(hasFilters({ ...NO_FILTERS, query: '   ' }), false);
assert.equal(hasFilters({ ...NO_FILTERS, office: 'japan' }), true);

assert.deepEqual(stageCounts(cars), {
    car_sale: { count: 1, late: 0 },
    export_cert: { count: 1, late: 1 },
    finance: { count: 1, late: 0 },
});

// The empty conditional column (Insp & Ship) hides, unless filtered on.
assert.deepEqual(visibleColumns(stages, cars, NO_FILTERS).map((s) => s.key), ['car_sale', 'export_cert', 'finance']);
assert.deepEqual(
    visibleColumns(stages, [...cars, car(4, { stage: 'insp_ship' })], NO_FILTERS).map((s) => s.key),
    ['car_sale', 'export_cert', 'insp_ship', 'finance'],
);
assert.deepEqual(visibleColumns(stages, cars, { ...NO_FILTERS, stage: 'insp_ship' }).map((s) => s.key), ['insp_ship']);

// "Next:" text, with a stand-in translator that shows the key and params.
const t = (key, params) => (params ? `${key}${JSON.stringify(params)}` : key);
assert.equal(nextActionText({ type: 'blocker', key: 'finance_not_fully_paid', more: 0 }, t), 'blockers.finance_not_fully_paid');
assert.equal(nextActionText({ type: 'complete', key: 'finance', more: 0 }, t), 'board.complete{"stage":"stages.finance"}');
assert.equal(nextActionText({ type: 'missing', key: 'car_sale.vehicle_check', more: 0 }, t), 'board.fill{"item":"req.car_sale.vehicle_check"}');
assert.equal(nextActionText({ type: 'missing', key: 'doc.export_certificate', more: 2 }, t), 'board.fillMore{"item":"docs.export_certificate","count":2}');

console.log('boardRegression: ok');
