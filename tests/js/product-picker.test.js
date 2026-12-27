// Run with node tests/js/product-picker.test.js. No Magento session or network needed.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Element {
    constructor() {
        this.value = '';
        this.children = [];
        this.listeners = {};
        this.attributes = {};
    }

    set textContent(value) { this.content = value; this.children = []; }
    get textContent() { return this.content; }
    appendChild(child) { this.children.push(child); }
    addEventListener(type, handler) { this.listeners[type] = handler; }
    dispatchEvent(event) { if (this.listeners[event.type]) this.listeners[event.type](event); }
    setAttribute(name, value) { this.attributes[name] = value; }
    querySelectorAll() { return this.children.map(item => item.children[0]); }
}

const file = '../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/product-picker.js';
const script = fs.readFileSync(path.resolve(__dirname, file), 'utf8');
const field = new Element(), query = new Element(), search = new Element(), store = new Element();
const status = new Element(), results = new Element(), requests = [];
const root = {
    hidden: true,
    dataset: {searchUrl: 'https://shop.invalid/admin/blogarticle/post/productsearch/key/test/'},
    querySelector(selector) {
        return {
            input: query,
            '[data-role="product-search"]': search,
            '[data-role="product-status"]': status,
            '[data-role="product-results"]': results
        }[selector];
    }
};
const window = {
    location: {href: 'https://shop.invalid/admin/', origin: 'https://shop.invalid'},
    fetch(url, init) {
        return new Promise(resolve => requests.push({url, init, resolve}));
    }
};
const document = {
    getElementById(id) { return id === 'store_id' ? store : field; },
    createElement() { return new Element(); }
};

async function testPicker() {
    const define = (dependencies, factory) => factory(text => text)({}, root);
    vm.runInNewContext(script, {define, window, document, URL, Event});
    assert.equal(root.hidden, false);
    search.dispatchEvent({type: 'click'});
    assert.equal(requests.length, 0);
    query.value = '도자기 & home';
    store.value = '2';
    let prevented = false;
    query.dispatchEvent({type: 'keydown', key: 'Enter', preventDefault() { prevented = true; }});
    assert(prevented);
    assert.equal(new URL(requests[0].url).searchParams.get('q'), query.value);
    assert.equal(new URL(requests[0].url).searchParams.get('store_id'), '2');
    assert.equal(requests[0].init.mode, 'same-origin');
    assert.equal(requests[0].init.cache, 'no-store');
    const response = {ok: true, json: async () => ({
        items: [{name: '<script>Example</script>', sku: '00123', token: 'sku:00123', enabled: true}]
    })};
    query.dispatchEvent({type: 'input'});
    requests[0].resolve(response);
    await new Promise(setImmediate);
    assert.equal(results.children.length, 0, 'Ignore stale results');
    search.dispatchEvent({type: 'click'});
    requests[1].resolve(response);
    await new Promise(setImmediate);
    const button = results.children[0].children[0];
    assert.equal(button.type, 'button');
    assert.equal(button.textContent, 'Add · <script>Example</script> (00123)');
    assert.equal(button.children.length, 0, 'Product names are plain text');
    field.value = 'id:5';
    button.dispatchEvent({type: 'click'});
    assert.equal(field.value, 'id:5, sku:00123');
    assert.equal(button.attributes['aria-pressed'], 'true');
    button.dispatchEvent({type: 'click'});
    assert.equal(field.value, 'id:5');
    store.dispatchEvent({type: 'change'});
    assert.equal(results.children.length, 0);
    root.dataset.searchUrl = 'https://external.invalid/lookup/';
    search.dispatchEvent({type: 'click'});
    assert.equal(requests.length, 2);
    console.log('Product picker selection, stale results, escaped labels and store scope passed.');
}

testPicker().catch(error => { console.error(error); process.exitCode = 1; });
