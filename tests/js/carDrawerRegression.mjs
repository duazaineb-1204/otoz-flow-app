import assert from 'node:assert/strict';
import { formatMoney, stepLabelKey, urlWithCar } from '../../resources/js/lib/carDrawer.ts';

/*
 * The drawer lives in the URL (?car=<id>), keeping the page's own query;
 * money keeps its currency (yen whole, others with cents); step labels.
 */

assert.equal(urlWithCar('http://127.0.0.1:8000/board', 12), '/board?car=12');
assert.equal(urlWithCar('http://127.0.0.1:8000/board?view=list', 12), '/board?view=list&car=12');
assert.equal(urlWithCar('http://127.0.0.1:8000/board?car=3&view=list', 12), '/board?car=12&view=list');
assert.equal(urlWithCar('http://127.0.0.1:8000/board?car=3&view=list', null), '/board?view=list');
assert.equal(urlWithCar('http://127.0.0.1:8000/dashboard?car=3', null), '/dashboard');
assert.equal(urlWithCar('/settings/profile#top', 7), '/settings/profile?car=7#top');

assert.equal(formatMoney('850000.00', 'JPY'), '850,000 JPY');
assert.equal(formatMoney('1200.5', 'USD'), '1,200.50 USD');
assert.equal(formatMoney(null, 'USD'), null);
assert.equal(formatMoney('10', null), null);

assert.equal(stepLabelKey('done'), 'drawer.stepDone');
assert.equal(stepLabelKey('skipped'), 'drawer.stepSkipped');

console.log('carDrawerRegression: ok');
