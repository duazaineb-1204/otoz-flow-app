import assert from 'node:assert/strict';
import {
    ADD_CAR_REQUIRED,
    ADD_CAR_SECTIONS,
    sectionOf,
    sectionsWithErrors,
} from '../../resources/js/lib/addCarSections.ts';

/*
 * Add Car's 7 sections: the design's order, every field in exactly one
 * section, required fields in required sections, and errors opening the
 * right section.
 */

assert.deepEqual(
    ADD_CAR_SECTIONS.map((s) => s.key),
    ['essentials', 'purchase', 'vehicle', 'specs', 'logistics', 'accessories', 'special'],
);

const fields = ADD_CAR_SECTIONS.flatMap((s) => s.fields);
assert.equal(new Set(fields).size, fields.length, 'a field is in two sections');

for (const field of ADD_CAR_REQUIRED) {
    const section = ADD_CAR_SECTIONS.find((s) => s.fields.includes(field));
    assert.ok(section, `${field} is in no section`);
    assert.ok(section.required, `${field} is required but its section is optional`);
}

assert.equal(sectionOf('chassis_no'), 'essentials');
assert.equal(sectionOf('accessories.3'), 'accessories');
assert.equal(sectionOf('unknown'), null);

assert.deepEqual(
    sectionsWithErrors({ load_port_id: 'x', chassis_no: 'y', 'accessories.0': 'z' }),
    ['essentials', 'logistics', 'accessories'],
);
assert.deepEqual(sectionsWithErrors({}), []);

console.log('addCarSectionsRegression: ok');
