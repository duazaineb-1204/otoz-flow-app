import assert from 'node:assert/strict';
import { canSendInland, inlandActions, inlandTone, japanToday } from '../../resources/js/lib/inland.ts';

/*
 * Inland panel: pill colour per status, the buttons per status, when the
 * request can go out, and today's date in Japan.
 */

assert.equal(inlandTone('not_sent', false), 'neutral');
assert.equal(inlandTone('requested', false), 'warn');
assert.equal(inlandTone('requested', true), 'bad');
assert.equal(inlandTone('approved', false), 'info');
assert.equal(inlandTone('received', false), 'ok');

assert.deepEqual(inlandActions('not_sent'), ['send']);
assert.deepEqual(inlandActions('requested'), ['reply', 'another']);
assert.deepEqual(inlandActions('approved'), ['arrival']);
assert.deepEqual(inlandActions('received'), []);

const form = { companyId: 3, mode: 'same_company', senderName: '', receiverName: '' };
assert.equal(canSendInland(form), true);
assert.equal(canSendInland({ ...form, companyId: null }), false);
assert.equal(canSendInland({ ...form, mode: 'separate_parties' }), false);
assert.equal(canSendInland({ ...form, mode: 'separate_parties', senderName: 'Kenji', receiverName: '  ' }), false);
assert.equal(canSendInland({ ...form, mode: 'separate_parties', senderName: 'Kenji', receiverName: 'Yard desk' }), true);

// 2026-11-24 20:00 UTC is already the 25th in Japan.
assert.equal(japanToday(new Date('2026-11-24T20:00:00Z')), '2026-11-25');
assert.equal(japanToday(new Date('2026-11-24T10:00:00Z')), '2026-11-24');

console.log('inlandRegression: ok');
