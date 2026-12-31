'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const file = '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/guide-shopping.js';
const script = fs.readFileSync(path.resolve(__dirname, file), 'utf8');
const listeners = () => ({addEventListener(name, fn) { this[name] = fn; }});
const media = {...listeners(), matches: true};
const filter = {...listeners(), checked: true};
const pickers = [0, 1].map(selectedIndex => ({...listeners(), selectedIndex, options: [0, 1, 2]}));
const pair = {querySelectorAll: () => pickers};
const tools = {querySelector: s => s === '.blog-compare-pair' ? pair : filter};
const equal = {};
const rows = [['Name', 'A', 'B', 'C'], ['Width', '30 cm', '30 cm', '40 cm'], ['Color', 'Blue', 'Blue', 'Blue']]
    .map((row, i) => ({cells: row.map(textContent => ({textContent, style: {}})), hasAttribute: () => i > 0}));
const table = {
    querySelector: s => s === '.blog-compare-tools' ? tools : equal,
    querySelectorAll: () => rows,
    classList: {toggle() {}}
};
const boxes = [1, 2, 3, 4].map(id => {
    const result = {};
    return {checked: false, value: String(id), dataset: {role: id === 1 ? 'primary' : 'extras', source: '1'},
        parentElement: {querySelector: () => result}, result};
});
const button = {}, status = {}, fieldset = {};
const form = {...listeners(), action: '/blog/shopping/add',
    querySelector: s => ({button, fieldset, '[role="status"]': status})[s],
    querySelectorAll: () => boxes};
const root = {dataset: {blogPostId: '39'}, querySelector: s => ({
    '.blog-product-compare': table, '.blog-guide-selection': form
})[s]};
const requests = [];
let active = 0, refreshed = 0;
const window = {
    URLSearchParams, matchMedia: () => media,
    async fetch(url, args) {
        assert.equal(url, form.action);
        assert.equal(args.mode, 'same-origin');
        assert.equal(args.body.get('form_key'), 'test-key');
        assert.equal(args.body.get('post_id'), '39');
        assert.equal(args.body.get('credit'), '0', 'No analytics listener must mean no credit');
        assert.equal(active++, 0);
        await new Promise(setImmediate);
        active--;
        const id = args.body.get('product_id');
        requests.push(id);
        if (id === '4') { throw new Error('Interrupted request'); }
        return {ok: true, json: async () => ({added: id === '1'})};
    }
};
async function run() {
    const define = (deps, factory) => factory({mage: {__: x => x, cookies: {get: () => 'test-key'}}},
        {invalidate() {}, reload() { refreshed++; }})({}, root);
    vm.runInNewContext(script, {window, define, URLSearchParams});
    assert.equal(rows[0].cells[3].hidden, true);
    assert.equal(rows[1].hidden, true);
    assert.equal(equal.hidden, false);
    pickers[1].selectedIndex = 2;
    pickers[1].change();
    assert.equal(rows[1].hidden, false);
    assert.equal(rows[2].hidden, true);
    assert.equal(rows[0].cells[2].hidden, true);
    assert.equal(equal.hidden, true);
    pickers[0].selectedIndex = 2;
    pickers[0].change();
    assert.equal(pickers[1].selectedIndex, 0);
    media.matches = false;
    media.change();
    assert.equal(pair.hidden, true);
    assert.equal(rows[0].cells[2].hidden, false);
    filter.checked = false;
    filter.change();
    assert.equal(rows[2].hidden, false);

    assert.equal(button.disabled, true);
    [0, 1, 3].forEach(i => { boxes[i].checked = true; });
    form.change();
    assert.equal(button.disabled, false);
    const event = {preventDefault() {}};
    await Promise.all([form.submit(event), form.submit(event)]);
    assert.deepEqual(requests, ['1', '2', '4']);
    assert.equal(boxes[0].disabled, true);
    assert.equal(boxes[1].checked, true);
    assert.equal(boxes[3].disabled, true);
    assert.match(status.textContent, /1 of 3/);
    assert.equal(refreshed, 1);
    await form.submit(event);
    assert.deepEqual(requests, ['1', '2', '4', '2']);
    console.log('Differences, mobile pair, explicit cart choices and partial failures passed.');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
