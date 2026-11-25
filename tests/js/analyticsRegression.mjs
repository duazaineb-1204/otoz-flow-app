import assert from 'node:assert/strict';
import { aging, filterCars, fullyPaidSales, options, perStage, stillToCollect, tiles } from '../../resources/js/lib/analytics.ts';

/*
 * Analytics: filters, tiles, per-stage figures, aging, sales per currency
 * and what is still to collect.
 */

const car = (id, extra = {}) => ({
    id, folderNo: `26-${id}`, make: 'Toyota', model: 'Aqua', dealer: 'Karachi Motors', country: 'Pakistan', stage: 'finance',
    days: 4, target: 10, late: false, purchased: '2026-11-01', sale: null, paidPercent: 0, fullyPaid: false, ...extra,
});
const cars = [
    car(1, { sale: { amount: 1000000, currency: 'JPY' }, paidPercent: 40 }),
    car(2, { make: 'Honda', stage: 'forwarder', days: 9, late: true, purchased: '2026-10-01', sale: { amount: 5000, currency: 'USD' }, fullyPaid: true, paidPercent: 100 }),
    car(3, { dealer: 'Mombasa Autos', country: 'Kenya', days: 2, purchased: null }),
];

assert.deepEqual(filterCars(cars, { dealer: '', country: 'Kenya', stage: '', make: '' }).map((c) => c.id), [3]);
assert.deepEqual(filterCars(cars, { dealer: '', country: '', stage: 'finance', make: 'Toyota' }).map((c) => c.id), [1, 3]);
assert.deepEqual(options(cars, 'make'), ['Honda', 'Toyota']);

assert.deepEqual(tiles(cars), { cars: 3, latePercent: 33, avgDays: 5, fullyPaid: 1 });

const stages = perStage(cars, [{ key: 'finance', target: 10 }, { key: 'forwarder', target: 7 }, { key: 'completed', target: 10 }]);
assert.deepEqual(stages.map((s) => [s.key, s.count, s.avgDays]), [['finance', 2, 3], ['forwarder', 1, 9], ['completed', 0, 0]]);

assert.deepEqual(aging(cars, '2026-11-25').map((c) => [c.id, c.age]), [[2, 55], [1, 24]]);

assert.deepEqual(fullyPaidSales(cars), { USD: 5000 });
assert.deepEqual(stillToCollect(cars), { JPY: 600000 });

console.log('analyticsRegression: ok');
