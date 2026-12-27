'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const fs = require('node:fs');

async function run() {
    const source = fs.readFileSync(path.join(__dirname,
        '../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/editorial.js'), 'utf8');
    const parts = {}, fields = {}, calls = [];
    const current = {ok: true, status: 200, json: async () => ({text: 'A suggested excerpt'})};
    for (const name of ['load', 'send', 'mode', 'store', 'source', 'language', 'review', 'result', 'apply', 'undo', 'status']) {
        parts[name] = {value: '', addEventListener(type, action) { this[type] = action; }};
    }
    for (const [key, value] of Object.entries({
        form_key: 'stub', product_skus: 'sku:123', content: 'unsent draft', post_id: '7', store_id: '2',
        excerpt: 'Original excerpt'
    })) {
        fields[key] = {value, dispatchEvent() {}};
    }
    let init;
    vm.runInNewContext(source, {
        define: (_, factory) => { init = factory(s => s); },
        URLSearchParams, Event,
        document: {querySelector: () => ({elements: {namedItem: name => fields[name]}})},
        window: {fetch: async (url, request) => {
            calls.push({url, request});
            return current;
        }}
    });
    init({}, {dataset: {endpoint: '/test'}, querySelector: name => parts[name.split('"')[1]]});
    assert.equal(parts.store.value, '2');
    assert.equal(calls.length, 0);
    await parts.send.click();
    assert.equal(calls.length, 0);
    parts.mode.value = 'summary';
    parts.language.value = 'Korean';
    parts.source.value = 'Hand selected';
    await parts.send.click();
    assert.equal(calls.length, 1);
    assert.equal(calls[0].request.mode, 'same-origin');
    assert.equal(calls[0].request.body.get('references'), '');
    assert.equal(calls[0].request.body.get('source'), 'Hand selected');
    assert.equal(calls[0].request.body.has('content'), false);
    assert.equal(fields.excerpt.value, 'Original excerpt');
    parts.apply.click();
    assert.equal(fields.excerpt.value, 'A suggested excerpt');
    parts.undo.click();
    assert.equal(fields.excerpt.value, 'Original excerpt');
    parts.mode.value = 'guide';
    await parts.send.click();
    assert.equal(calls[1].request.body.get('references'), 'sku:123');
    assert.equal(parts.apply.hidden, true);
    current.status = 422;
    await parts.send.click();
    assert.equal(parts.review.hidden, true);
    assert.equal(parts.send.disabled, false);
    assert.equal(fields.content.value, 'unsent draft');
    console.log('Editorial preview, opt-in request, apply and undo passed.');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
