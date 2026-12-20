const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../../public/catering/courier-receipt.js'), 'utf8');

function quantity(reference, carried, received = carried) {
    return { dataset: { reference: String(reference) }, max: String(carried), valueAsNumber: received };
}

function receipt(...quantities) {
    const note = {};
    const fields = {};
    let update;
    const form = {
        elements: { namedItem: () => note },
        querySelector: () => fields,
        querySelectorAll: () => quantities,
        addEventListener: (_type, handler) => { update = handler; },
    };
    runInNewContext(script, { document: { querySelectorAll: () => [form] }, window: { addEventListener() {} } });
    return { note, fields, update };
}

test('package receipt only asks for a note if any package differs', () => {
    const chicken = quantity(4, 4);
    const { note, fields, update } = receipt(quantity(6, 6), chicken);
    assert.equal(fields.hidden, true);
    assert.equal(note.disabled, true);
    chicken.valueAsNumber = 3;
    update();
    assert.equal(fields.hidden, false);
    assert.equal(note.required, true);
    chicken.valueAsNumber = 4;
    update();
    assert.equal(fields.hidden, true);
    assert.equal(note.required, false);
});

test('a departure shortfall requires a note even if all carried packages arrive', () => {
    const { note, fields } = receipt(quantity(6, 6), quantity(4, 3));
    assert.equal(fields.hidden, false);
    assert.equal(note.required, true);
});
