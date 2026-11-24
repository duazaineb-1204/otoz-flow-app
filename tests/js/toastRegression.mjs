import assert from 'node:assert/strict';
import { useToast } from '../../resources/js/composables/useToast.ts';

/*
 * One toast at a time; a new one replaces the old; it goes after 4.2 s;
 * Undo runs its action once and closes the toast.
 */

const { toast, show, undo, dismiss } = useToast();

const realSetTimeout = globalThis.setTimeout;
const realClearTimeout = globalThis.clearTimeout;
const timers = new Map();
let nextTimer = 1;
globalThis.setTimeout = (fn, ms) => {
    const id = nextTimer++;
    timers.set(id, { fn, ms });

    return id;
};
globalThis.clearTimeout = (id) => timers.delete(id);
const runTimers = () => {
    for (const [id, { fn }] of [...timers]) {
        timers.delete(id);
        fn();
    }
};

try {
    show('Saved.');
    assert.equal(toast.value.message, 'Saved.');
    assert.equal([...timers.values()][0].ms, 4200);

    show('Moved to Inland');
    assert.equal(toast.value.message, 'Moved to Inland');
    assert.equal(timers.size, 1, 'the first toast timer was not cleared');

    runTimers();
    assert.equal(toast.value, null);

    let undone = 0;
    show('Car cancelled', { undoLabel: 'Undo', onUndo: () => undone++ });
    undo();
    undo();
    assert.equal(undone, 1);
    assert.equal(toast.value, null);

    show('Gone');
    dismiss();
    assert.equal(toast.value, null);
    assert.equal(timers.size, 0);
} finally {
    globalThis.setTimeout = realSetTimeout;
    globalThis.clearTimeout = realClearTimeout;
}

console.log('toastRegression: ok');
