'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const moduleFile = '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/guide-shopping.js';
let init;
vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, moduleFile), 'utf8'), {
    define(deps, factory) { init = factory({mage: {__: text => text}}); }
});

function guide() {
    const eventTarget = () => ({addEventListener(name, handler) { this[name] = handler; }});
    const options = ['0', '1', '2'].map(value => ({
        value, checked: false, focus() { this.focused = true; }
    }));
    const cards = ['0 1', '1', '0 2', ''].map(guideFits => ({dataset: {guideFits}}));
    const clear = eventTarget(), status = {}, scope = {};
    const panel = {
        ...eventTarget(), hidden: true,
        querySelector: key => ({button: clear, '[role="status"]': status, '[data-finder-scope]': scope})[key],
        querySelectorAll: key => key === 'input[type="checkbox"]' ? options : []
    };
    init({}, {
        querySelector: key => key === '.blog-guide-finder' ? panel : null,
        querySelectorAll: key => key === '[data-guide-fits]' ? cards : []
    });
    return {options, panel, clear, status, scope, visible: () => cards.map(c => !c.hidden)};
}

const a = guide(), other = guide();
assert.equal(a.panel.hidden, false);
assert.equal(a.clear.disabled, true);
assert.equal(a.scope.hidden, true);
assert.deepEqual(a.visible(), [true, true, true, true]);
assert.equal(a.status.textContent, 'Showing 4 of 4 products');
a.options[0].checked = true;
a.panel.change();
assert.deepEqual(a.visible(), [true, false, true, false]);
assert.equal(a.status.textContent, 'Showing 2 of 4 products');
assert.equal(a.scope.hidden, false);
a.options[1].checked = true;
a.panel.change();
assert.deepEqual(a.visible(), [true, false, false, false]);
a.options[2].checked = true;
a.panel.change();
assert.deepEqual(a.visible(), [false, false, false, false]);
assert.match(a.status.textContent, /No matches/);
assert.equal(a.clear.disabled, false);
assert.deepEqual(other.visible(), [true, true, true, true]);
a.clear.click();
assert.equal(a.options[0].focused, true);
assert.equal(a.clear.disabled, true);
assert.equal(a.scope.hidden, true);
assert.deepEqual(a.visible(), [true, true, true, true]);
assert.ok(a.options.every(o => !o.checked));
console.log('Guide finder combines needs, isolates guides and resets without a network or storage API.');
