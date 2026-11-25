import assert from 'node:assert/strict';
import { mentionParts } from '../../resources/js/lib/chat.ts';

/*
 * Chat: @mentions of known people are picked out for highlighting.
 */

const people = ['Aiko Sato', 'Umar Khan'];

assert.deepEqual(mentionParts('Has the EC arrived?', people), [{ text: 'Has the EC arrived?', mention: false }]);
assert.deepEqual(mentionParts('@Aiko can you check?', people), [
    { text: '@Aiko', mention: true },
    { text: ' can you check?', mention: false },
]);
assert.deepEqual(mentionParts('cc @umar khan and @Aiko Sato', people), [
    { text: 'cc ', mention: false },
    { text: '@umar khan', mention: true },
    { text: ' and ', mention: false },
    { text: '@Aiko Sato', mention: true },
]);
// Not a known person, or part of a longer word: plain text.
assert.deepEqual(mentionParts('email @Bob or @Aikos', people), [{ text: 'email @Bob or @Aikos', mention: false }]);

console.log('chatRegression: ok');
