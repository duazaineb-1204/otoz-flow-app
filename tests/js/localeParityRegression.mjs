import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

/*
 * Every English string has a Japanese one and the other way round, none is
 * empty, and both use the same {placeholders}. A missing key would show the
 * raw key (e.g. "nav.board") to a Japanese user.
 */

const read = (locale) =>
    JSON.parse(
        readFileSync(new URL(`../../resources/js/locales/${locale}.json`, import.meta.url), 'utf8'),
    );

function flatten(object, prefix = '') {
    return Object.entries(object).flatMap(([key, value]) =>
        typeof value === 'object' && value !== null
            ? flatten(value, `${prefix}${key}.`)
            : [[`${prefix}${key}`, value]],
    );
}

const en = new Map(flatten(read('en')));
const ja = new Map(flatten(read('ja')));

assert.deepEqual([...ja.keys()].sort(), [...en.keys()].sort(), 'en and ja have different keys');

const placeholders = (text) => [...text.matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort();

for (const [key, english] of en) {
    const japanese = ja.get(key);

    assert.equal(typeof english, 'string', `${key} (en) is not text`);
    assert.equal(typeof japanese, 'string', `${key} (ja) is not text`);
    assert.ok(english.trim() !== '', `${key} (en) is empty`);
    assert.ok(japanese.trim() !== '', `${key} (ja) is empty`);
    assert.deepEqual(placeholders(japanese), placeholders(english), `${key}: placeholders differ`);

    // vue-i18n reads a bare @ as a link to another message and fails to
    // render the whole component; write it as {'@'}.
    for (const [lang, text] of [['en', english], ['ja', japanese]]) {
        assert.ok(!/@/.test(text.replaceAll("{'@'}", '')), `${key} (${lang}): write @ as {'@'}`);
    }
}

console.log(`localeParityRegression: ok (${en.size} strings)`);
