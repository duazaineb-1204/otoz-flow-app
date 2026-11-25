import assert from 'node:assert/strict';
import {
    canRecordDispatch,
    preselected,
    receiptTone,
} from '../../resources/js/lib/dispatch.ts';

/*
 * Docs Dispatch: receipt pill colours, what the dialog ticks first, and
 * when a dispatch can be saved.
 */

assert.equal(receiptTone('pending'), 'warn');
assert.equal(receiptTone('received'), 'ok');
assert.equal(receiptTone('not_received'), 'bad');

const data = (required) => ({ records: [], required, choices: [], sentTo: null, lastDate: null, delivered: false, defaultSentTo: null });
assert.deepEqual(preselected(data({ export_certificate: false, original_bl: false })), ['export_certificate', 'original_bl']);
assert.deepEqual(preselected(data({ export_certificate: true, original_bl: false, inspection_certificate: false })), ['original_bl', 'inspection_certificate']);
// Everything already sent: a re-send starts with all of them.
assert.deepEqual(preselected(data({ export_certificate: true, original_bl: true })), ['export_certificate', 'original_bl']);

const form = { documents: ['original_bl'], method: 'courier', trackingNo: 'DHL 1', dispatchedOn: '2026-11-25' };
assert.equal(canRecordDispatch(form), true);
assert.equal(canRecordDispatch({ ...form, trackingNo: '  ' }), false);
assert.equal(canRecordDispatch({ ...form, method: 'email_whatsapp', trackingNo: '' }), true);
assert.equal(canRecordDispatch({ ...form, documents: [] }), false);
assert.equal(canRecordDispatch({ ...form, dispatchedOn: '' }), false);

console.log('dispatchRegression: ok');
