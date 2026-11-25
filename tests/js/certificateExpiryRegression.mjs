import assert from 'node:assert/strict';
import {
    expiryHeadline,
    reminderNote,
} from '../../resources/js/lib/certificateExpiry.ts';

/*
 * EC expiry banner: expires in N days, today, expired N days ago, and the
 * reminder list.
 */

const t = (key, params) =>
    key === 'expiry.separator'
        ? '、'
        : params
          ? `${key}${JSON.stringify(params)}`
          : key;
const summary = (daysLeft) => ({
    date: '2026-12-01',
    daysLeft,
    status: 'normal',
    reminders: [7, 5, 3, 2, 1],
});

assert.equal(
    expiryHeadline(summary(5), 'EC', t),
    'expiry.in{"certificate":"EC","days":5}',
);
assert.equal(
    expiryHeadline(summary(0), 'EC', t),
    'expiry.today{"certificate":"EC"}',
);
assert.equal(
    expiryHeadline(summary(-3), 'EC', t),
    'expiry.expired{"certificate":"EC","days":3}',
);

assert.equal(
    reminderNote([7, 5, 3, 2, 1], t),
    'expiry.reminders{"days":"expiry.list{\\"items\\":\\"7、5、3、2\\",\\"last\\":1}"}',
);
assert.equal(reminderNote([7], t), 'expiry.reminders{"days":"7"}');
assert.equal(reminderNote([], t), '');

console.log('certificateExpiryRegression: ok');
