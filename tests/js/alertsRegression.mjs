import assert from 'node:assert/strict';
import { alertText, filterAlerts, levelTone } from '../../resources/js/lib/alerts.ts';

/*
 * Alerts page: the filters, level colours, and the sentence with stage
 * and document keys in words.
 */

const alert = (id, extra = {}) => ({ id: String(id), read: false, at: '', type: 'mention', level: 'info', kind: 'mention', carId: 1, folderNo: '26-1', params: {}, ...extra });
const alerts = [
    alert(1),
    alert(2, { read: true, level: 'critical', kind: 'deadline', type: 'important_documents' }),
    alert(3, { level: 'success', kind: 'stage', type: 'stage_completed' }),
    alert(4, { level: 'warning', kind: 'deadline' }),
    alert(5, { kind: 'task', type: 'task_assigned' }),
];
const ids = (filter) => filterAlerts(alerts, filter).map((a) => a.id);

assert.deepEqual(ids('all'), ['1', '2', '3', '4', '5']);
assert.deepEqual(ids('unread'), ['1', '3', '4', '5']);
assert.deepEqual(ids('action'), ['2', '4']);
assert.deepEqual(ids('mention'), ['1', '5']);
assert.deepEqual(ids('deadline'), ['2', '4']);
assert.deepEqual(ids('stage'), ['3']);

assert.equal(levelTone('critical'), 'bad');
assert.equal(levelTone('success'), 'ok');

const t = (key, params) => (params ? `${key}${JSON.stringify(params)}` : key);
assert.equal(
    alertText(alert(6, { type: 'stage_completed', params: { stage: 'finance', next: 'bl_release', user: 'Aiko' } }), t),
    'alerts.types.stage_completed{"stage":"stages.finance","next":"stages.bl_release","user":"Aiko"}',
);
assert.equal(
    alertText(alert(7, { type: 'missing_documents', params: { stage: 'forwarder', documents: 'copy_bl,ed_document' } }), t),
    'alerts.types.missing_documents{"stage":"stages.forwarder","documents":"docs.copy_bl, docs.ed_document"}',
);

console.log('alertsRegression: ok');
