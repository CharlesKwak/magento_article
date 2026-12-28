// Run with node --unhandled-rejections=strict tests/js/patterns.test.js
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const Core = require('../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/studio/studio-core');
const location = path.resolve(__dirname, '../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/studio/library.js');
const source = fs.readFileSync(location, 'utf8');

function load(injections = {}) {
    let library;
    vm.runInNewContext(source, Object.assign({
        define: (deps, factory) => {library = factory(Core, text => text);},
        URLSearchParams
    }, injections));
    return library;
}

const block = (id, body, type = 'rich_section') => Core.createBlock({id, body, type}, []);
const pattern = (version, type) => ({
    pattern_id: 3, version, label: 'Shipping',
    blocks: [block('source-id', 'Shipping terms ' + version, type)]
});
const unique = blocks => assert.equal(new Set(blocks.map(b => b.id)).size, blocks.length);
const lib = load();
const v1 = pattern(1);
const v2 = pattern(2);
const linked = lib.append([], v1.blocks, v1);
assert.match(linked[0].id, /^lib-3-v1-/);
assert.equal(v1.blocks[0].id, 'source-id');
const copied = lib.append(linked, v1.blocks);
assert.doesNotMatch(copied[1].id, /^lib-/);
assert.equal(linked.length, 1);
copied[1].body = 'Local copy';
copied[0].body = 'Linked local edit';
const unchanged = lib.sync(copied, {3: v1});
assert.equal(unchanged.changed, 0);
assert.equal(unchanged.blocks[0].body, 'Linked local edit');
const refresh = lib.sync(copied, {3: v2});
assert.equal(refresh.changed, 1);
assert.equal(refresh.blocks[0].body, 'Shipping terms 2');
assert.match(refresh.blocks[0].id, /^lib-3-v2-/);
assert.equal(refresh.blocks[1].body, 'Local copy');
assert.equal(copied[0].body, 'Linked local edit', 'A preview must not mutate the editor');
assert.equal(lib.sync(refresh.blocks, {3: v1}).changed, 0, 'No downgrades');
assert.equal(lib.sync(refresh.blocks, {}).changed, 0, 'No change when a pattern is missing');
assert.equal(lib.sync(copied, {3: {...v2, blocks: v2.blocks.concat(v1.blocks)}}).changed, 0);

const slot = block('slot', '', 'product_cards_slot');
const withSlot = lib.append([slot], [slot, ...v1.blocks]);
assert.equal(withSlot.filter(b => b.type === 'product_cards_slot').length, 1);
assert.equal(withSlot.length, 2);
assert.throws(() => lib.append([slot], [slot]), /slot/);
assert.throws(() => lib.sync([slot, ...linked], {3: pattern(2, 'product_cards_slot')}), /slot/);
assert.throws(() => lib.append(Array.from({length: 50}, (_, i) => block('sec-' + i, 'Text')), v1.blocks), /50/);

function element() {
    const handlers = {};
    return {
        value: '', textContent: '', options: [],
        addEventListener(type, fn) {handlers[type] = fn;},
        dispatch(type) {return handlers[type]();},
        replaceChildren(...items) {this.options = items; this.textContent = '';},
        add(item) {this.options.push(item);}
    };
}

async function interactions() {
    const fields = Object.fromEntries(['select', 'status', 'uses', 'preview', 'label'].map(k => [k, element()]));
    const buttons = ['refresh', 'sync', 'undo', 'detach', 'link', 'copy'].map(lib => ({...element(), dataset: {lib}}));
    const click = name => buttons.find(b => b.dataset.lib === name).dispatch('click');
    const panel = Object.assign(element(), {
        querySelector(selector) {return fields[selector.match(/"([^"]+)"/)[1]];},
        querySelectorAll() {return buttons;}
    });
    let approved = false;
    const state = {blocks: [block('lib-3-v1-sec-1', 'Local override')], store_id: 1, ui: {}};
    const library = load({
        window: {confirm() {return approved;}},
        Option: function (label, value) {this.value = value;},
        fetch: async (url, request) => {
            assert.equal(url, '/admin/library');
            assert.equal(request.body.get('scope'), '1');
            assert.equal(request.body.get('form_key'), 'fixture');
            assert.equal(request.method, 'POST');
            return {json: async () => ({id: 3, patterns: [v2], uses: []})};
        }
    });
    library.mount(panel, {
        state: () => state, formKey: () => 'fixture', url: '/admin/library',
        edit(blocks) {state.blocks = blocks; state.ui.selectedBlockId = blocks[0].id;}
    });
    click('refresh');
    await new Promise(resolve => setImmediate(resolve));
    assert.match(fields.status.textContent, /updates available/);
    click('sync');
    assert.equal(state.blocks[0].body, 'Local override', 'A declined sync must leave edits intact');
    approved = true;
    click('sync');
    assert.equal(state.blocks[0].body, 'Shipping terms 2');
    click('undo');
    assert.equal(state.blocks[0].body, 'Local override');
    click('detach');
    assert.doesNotMatch(state.blocks[0].id, /^lib-/);
    assert.equal(state.blocks[0].body, 'Local override');
    state.blocks[0].body = 'Detached edit';
    click('undo');
    assert.equal(state.blocks[0].body, 'Detached edit');
    click('sync');
    assert.equal(state.blocks[0].body, 'Detached edit');
    state.store_id = 2;
    click('link');
    assert.equal(state.blocks.length, 1, 'No linking across store scopes');
    assert.match(fields.status.textContent, /scope/);

    // Removing a block and linking again can reuse a generated suffix.
    const relink = lib.append([block('lib-3-v1-sec-2', 'Kept')], v1.blocks, v1);
    unique(relink);
    assert.match(relink[1].id, /^lib-3-v1-/);
    const collision = lib.sync([block('lib-3-v1-sec-1', 'Old'), block('lib-3-v2-sec-1', 'Preserve')], {3: v2});
    assert.equal(collision.changed, 1);
    unique(collision.blocks);
    assert.equal(collision.blocks[1].id, 'lib-3-v2-sec-1');
    assert.equal(collision.blocks[1].body, 'Preserve');
    assert.match(collision.blocks[0].id, /^lib-3-v2-/);
    console.log('Studio patterns, linked updates, draft overrides, undo, scope and slot limits passed.');
}
async function proposals() {
    const fields = Object.fromEntries(['select', 'status', 'uses', 'preview', 'label', 'propose'].map(k => [k, element()]));
    const buttons = ['refresh', 'propose'].map(lib => Object.assign(fields[lib] || element(), {dataset: {lib}}));
    const panel = Object.assign(element(), {
        querySelector(selector) {return fields[selector.match(/"([^"]+)"/)[1]];},
        querySelectorAll() {return buttons;}
    });
    const results = [element(), element()];
    const inputs = results.map((span, i) => ({value: 12 + i, checked: true, parentElement: {querySelector: () => span}}));
    fields.uses.querySelectorAll = () => inputs;
    const calls = [];
    const library = load({
        window: {confirm() {return true;}},
        document: {createElement: () => ({})},
        Option: function (label, value) {this.value = value;},
        fetch: async (url, request) => {
            const data = Object.fromEntries(request.body);
            calls.push(data.operation);
            if (data.operation === 'list') {
                return {json: async () => ({id: 3, patterns: [v2], uses: []})};
            }
            assert.equal(data.version, '2');
            assert.equal(data.pattern_id, '3');
            if (data.post_id === '13') {return {json: async () => ({error: 'Changed post'})};}
            if (data.operation === 'prepare') {
                return {json: async () => ({before: v1.blocks, after: v2.blocks, hash: 'base'})};
            }
            assert.equal(data.hash, 'base');
            assert.equal(data.before, '<p>Shipping terms 1</p>');
            assert.equal(data.after, '<p>Shipping terms 2</p>');
            return {json: async () => ({review: '/admin/review'})};
        }
    });
    library.mount(panel, {
        state: () => ({store_id: 1, blocks: []}), formKey: () => 'fixture', url: '/admin/library'
    });
    await buttons[0].dispatch('click');
    await buttons[1].dispatch('click');
    assert.deepEqual(calls, ['list', 'prepare', 'propose', 'prepare']);
    assert.equal(results[0].options[0].href, '/admin/review');
    assert.equal(results[1].textContent, 'Changed post');
    assert.match(fields.status.textContent, /1\/2/);
    assert.equal(inputs[0].disabled, true);
    assert.equal(inputs[1].disabled, false);
    console.log('Pattern batch review drafts and partial conflicts passed.');
}
Promise.all([interactions(), proposals()]).catch(error => {console.error(error); process.exitCode = 1;});
