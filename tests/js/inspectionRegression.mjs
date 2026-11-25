import assert from 'node:assert/strict';
import {
    canMarkRepaired,
    cycleTone,
    failurePhase,
    profitTone,
} from '../../resources/js/lib/inspection.ts';

/*
 * Inspection failure panel: the phase at each point, when the repair can
 * be marked done, and the pill colours.
 */

const base = {
    failed: true,
    failReason: 'Rust',
    decision: null,
    cycle: null,
    cycles: [],
    totalRepairCost: null,
    reauction: null,
    dealers: [],
    auctionSites: [],
};
const cycle = (extra = {}) => ({
    number: 1,
    status: 'open',
    quotedCost: null,
    actualCost: null,
    repairDate: null,
    notes: null,
    customerApproval: null,
    awaitsReinspection: false,
    ...extra,
});

assert.equal(failurePhase(base), 'choose');
assert.equal(failurePhase({ ...base, decision: 'repair', cycle: cycle() }), 'repairing');
assert.equal(
    failurePhase({ ...base, decision: 'repair', cycle: cycle({ status: 'repair_completed', customerApproval: 'yes' }) }),
    'awaiting_reinspection',
);
assert.equal(
    failurePhase({ ...base, decision: 'repair', cycle: cycle({ status: 'repair_completed', customerApproval: 'no' }) }),
    'declined',
);
assert.equal(
    failurePhase({ ...base, decision: 'repair', cycle: cycle({ status: 're_inspection_passed' }) }),
    'passed',
);
// After a failed re-inspection the decision is cleared: choose again.
assert.equal(failurePhase({ ...base, decision: null, cycle: null }), 'choose');
assert.equal(failurePhase({ ...base, decision: 're_auction', reauction: { status: 'requested' } }), 'reauction');
assert.equal(failurePhase({ ...base, decision: 're_auction', reauction: { status: 'completed' } }), 'sold');

assert.equal(canMarkRepaired(null), false);
assert.equal(canMarkRepaired(cycle()), false);
const ready = cycle({ repairDate: '2026-11-20', actualCost: { amount: '50000', currency: 'JPY' }, customerApproval: 'no' });
assert.equal(canMarkRepaired(ready), true);
assert.equal(canMarkRepaired({ ...ready, status: 'repair_completed' }), false);
assert.equal(canMarkRepaired({ ...ready, customerApproval: null }), false);

assert.equal(cycleTone({ status: 're_inspection_passed' }), 'ok');
assert.equal(cycleTone({ status: 're_inspection_failed' }), 'bad');
assert.equal(cycleTone({ status: 'repair_completed' }), 'warn');

assert.equal(profitTone({ amount: '-120000.00', currency: 'JPY' }), 'bad');
assert.equal(profitTone({ amount: '5000.00', currency: 'JPY' }), 'ok');
assert.equal(profitTone({ amount: '0.00', currency: 'JPY' }), 'neutral');
assert.equal(profitTone(null), 'neutral');

console.log('inspectionRegression: ok');
