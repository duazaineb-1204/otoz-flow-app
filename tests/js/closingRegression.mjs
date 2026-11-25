import assert from 'node:assert/strict';
import { openClaimsText, visibleClaims } from '../../resources/js/lib/closing.ts';

/*
 * Claims checklist: the open claims in words, and the shaken claim only
 * for cars that had shaken.
 */

const t = (key) => key;
assert.equal(openClaimsText(['recycle', 'delay'], t), 'closing.claim.recycle, closing.claim.delay');
assert.equal(openClaimsText([], t), '');

const claim = (applies) => ({ status: null, done: false, applies, options: [] });
const summary = (shaken) => ({
    claims: { delay: claim(true), rebate: claim(true), shaken: claim(shaken) },
    recycleDone: false,
    pending: [],
    editable: true,
});
assert.deepEqual(visibleClaims(summary(true)), ['delay', 'rebate', 'shaken']);
assert.deepEqual(visibleClaims(summary(false)), ['delay', 'rebate']);

console.log('closingRegression: ok');
