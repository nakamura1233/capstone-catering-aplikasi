const { readFileSync } = require('node:fs');
const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const path = require('node:path');

test('blocks checkout with an unapplied date and preserves the selected date when switching sessions', () => {
    const mount = (value, defaultValue) => {
        const target = (props = {}) => ({ events: {}, addEventListener(type, fn) { this.events[type] = fn; }, ...props });
        const date = target({ value, defaultValue, validity: { valid: true }, focus() { this.focused = true; } });
        const warning = { hidden: true };
        const orderButton = { disabled: false };
        const adminButton = { disabled: false };
        const order = target({ querySelector: () => orderButton });
        const admin = target({ querySelector: () => adminButton });
        const link = { href: 'http://local.test/panel?service_date=2030-05-21&meal_session=sore' };
        const context = {
            URL,
            window: target(),
            document: {
                querySelector: (selector) => selector === '[data-slot-date]' ? date : warning,
                querySelectorAll: (selector) => selector === '[data-slot-mutation]' ? [order, admin] : [link],
            },
        };
        vm.runInNewContext(readFileSync(path.join(__dirname, '../../public/catering/package-slot.js'), 'utf8'), context);
        return { date, warning, orderButton, adminButton, order, link, window: context.window };
    };

    const { date, warning, orderButton, adminButton, order, link, window } = mount('2030-05-21', '2030-05-21');
    assert.equal(orderButton.disabled, false);
    date.value = '2030-05-22';
    date.events.input();
    assert.equal(orderButton.disabled, true);
    assert.equal(adminButton.disabled, true);
    assert.equal(warning.hidden, false);
    assert.equal(new URL(link.href).searchParams.get('service_date'), '2030-05-22');
    assert.equal(new URL(link.href).searchParams.get('meal_session'), 'sore');
    let blocked = false;
    order.events.submit({ preventDefault() { blocked = true; } });
    assert.equal(blocked, true);
    assert.equal(date.focused, true);
    date.value = '2030-05-21';
    window.events.pageshow();
    assert.equal(orderButton.disabled, false);
    assert.equal(adminButton.disabled, false);
    assert.equal(warning.hidden, true);
    date.value = '';
    date.validity.valid = false;
    date.events.change();
    assert.equal(adminButton.disabled, true);
    assert.equal(new URL(link.href).searchParams.get('service_date'), '2030-05-21');
});
