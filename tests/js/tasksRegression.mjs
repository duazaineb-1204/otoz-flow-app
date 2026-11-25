import assert from 'node:assert/strict';
import { dailyBrief, daysUntil, myPart, tasksFor } from '../../resources/js/lib/tasks.ts';

/*
 * Intercom: the four tabs, days to the deadline, my part, Daily brief.
 */

const task = (id, extra = {}) => ({
    id, number: `MCT-000${id}`, title: `Task ${id}`, type: 'call', description: null, requiredDocument: null,
    rule: 'any', dueOn: '2026-11-25', status: 'open', createdAt: '', createdBy: { id: 1, name: 'Me' }, car: null,
    assignees: [{ userId: 2, name: 'Aiko', status: 'pending', note: null }], ...extra,
});
const me = 2;
const tasks = [
    task(1),
    task(2, { createdBy: { id: 2, name: 'Aiko' }, assignees: [{ userId: 3, name: 'Umar', status: 'pending', note: null }] }),
    task(3, { status: 'completed' }),
    task(4, { dueOn: '2026-11-20' }),
    task(5, { dueOn: '2026-11-30', assignees: [{ userId: 2, name: 'Aiko', status: 'received', note: null }] }),
    task(6, { dueOn: '2026-12-02' }),
];

assert.deepEqual(tasksFor(tasks, 'todo', me).map((t) => t.id), [1, 4, 5, 6]);
assert.deepEqual(tasksFor(tasks, 'mine', me).map((t) => t.id), [2]);
assert.deepEqual(tasksFor(tasks, 'all', me).map((t) => t.id), [1, 2, 4, 5, 6]);
assert.deepEqual(tasksFor(tasks, 'done', me).map((t) => t.id), [3]);

assert.equal(daysUntil('2026-11-25', '2026-11-25'), 0);
assert.equal(daysUntil('2026-11-20', '2026-11-25'), -5);
assert.equal(daysUntil('2026-12-02', '2026-11-25'), 7);

assert.equal(myPart(tasks[0], me).status, 'pending');
assert.equal(myPart(tasks[1], me), null);

const brief = dailyBrief(tasks, me, '2026-11-25');
assert.deepEqual(brief.overdue.map((t) => t.id), [4]);
assert.deepEqual(brief.today.map((t) => t.id), [1]);
assert.deepEqual(brief.fresh.map((t) => t.id), [6]);
assert.deepEqual(brief.upcoming.map((t) => t.id), [5]);
assert.equal(brief.total, 5);
assert.equal(brief.done, 1);
assert.equal(brief.percent, 20);

console.log('tasksRegression: ok');
