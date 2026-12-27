// Run with node tests/js/blog-ui.test.js. No Magento, browser or network required.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function load(area, name, dependencies = {}) {
    const file = path.resolve(__dirname, '../../app/code/ThirdParty/BlogArticle/view', area, 'web/js', name + '.js');
    let init;
    vm.runInNewContext(fs.readFileSync(file, 'utf8'), {
        define: (_, factory) => { init = factory(); },
        document: {createElement: () => new Field()},
        ...dependencies
    });
    return init;
}

class Field {
    constructor(value = '') {
        this.value = value;
        this.attrs = {};
        this.handlers = {};
        this.children = [];
    }
    setAttribute(key, value) { this.attrs[key] = value; }
    removeAttribute(key) { delete this.attrs[key]; }
    addEventListener(key, handler) { this.handlers[key] = handler; }
    after(...nodes) { this.siblings = nodes; }
    set textContent(text) { this.text = text; this.children = []; }
    appendChild(node) { this.children.push(node); }
    click() { this.handlers.click(); }
    scrollIntoView() {}
    key(key) {
        let prevented = false;
        this.handlers.keydown({key, preventDefault() { prevented = true; }});
        return prevented;
    }
}

async function searchTest() {
    const input = new Field('글');
    input.id = 'search';
    input.dataset = {suggestUrl: 'https://store.invalid/blog/search/suggest', suggestEmpty: 'No matches'};
    let timer, destination;
    const pending = [];
    const fetch = (url, options) => new Promise(resolve => {
        pending.push({url, signal: options.signal, respond: items => resolve({ok: true, json: () => ({items})})});
    });
    const init = load('frontend', 'search-suggest', {
        URL, fetch, AbortController,
        window: {fetch, AbortController, location: {assign(url) { destination = url; }}},
        setTimeout(cb, delay) { assert.equal(delay, 250); timer = cb; return 1; },
        clearTimeout() { timer = null; }
    });
    init({}, input);
    const [list, status] = input.siblings;
    input.handlers.input({});
    assert.equal(timer, null);
    input.value = '검색';
    input.handlers.input({isComposing: true});
    assert.equal(timer, null);
    input.handlers.compositionend({});
    timer();
    assert.equal(pending[0].url.searchParams.get('q'), '검색');
    input.value = '검색어';
    input.handlers.input({});
    assert.equal(pending[0].signal.aborted, true);
    timer();
    pending[1].respond([{title: '<b>First</b>', url: '/one'}, {title: 'Second', url: '/two'}]);
    pending[0].respond([{title: 'Stale', url: '/old'}]);
    await new Promise(setImmediate);
    assert.equal(list.children.length, 2);
    assert.equal(list.children[0].text, '<b>First</b>');
    assert.equal(input.key('Enter'), false);
    assert.equal(input.key('ArrowDown'), true);
    assert.equal(input.attrs['aria-activedescendant'], 'search-suggestions-0');
    input.key('ArrowUp');
    assert.equal(list.children[1].attrs['aria-selected'], 'true');
    assert.equal(input.key('Enter'), true);
    assert.equal(destination, '/two');
    assert.equal(input.key('Escape'), true);
    assert.equal(input.attrs['aria-expanded'], 'false');
    assert.equal(input.key('Enter'), false);
    input.handlers.input({});
    timer();
    pending[2].respond([]);
    await new Promise(setImmediate);
    assert.equal(status.text, 'No matches');
    input.handlers.blur();
    assert.equal(status.text, '');
}

function editorTest() {
    const status = new Field();
    status.dataset = {draft: 'Disabled', scheduled: 'Scheduled %1 UTC', live: 'Live'};
    const elements = {is_active: new Field('0'), published_at: new Field('2099-07-10T10:30')};
    elements.published_at.validity = {badInput: false};
    for (const name of ['title', 'excerpt', 'meta_title', 'meta_description']) {
        elements[name] = new Field('제목');
        elements[name].maxLength = 255;
    }
    load('adminhtml', 'post-editor')({}, {elements, querySelector: () => status});
    assert.equal(status.text, 'Disabled');
    elements.is_active.value = '1';
    elements.is_active.handlers.change();
    assert.equal(status.text, 'Scheduled 2099-07-10 10:30 UTC');
    elements.published_at.value = '';
    elements.published_at.handlers.input();
    assert.equal(status.text, 'Live');
    elements.title.value = '새 글';
    elements.title.handlers.input();
    assert.equal(elements.title.siblings[0].text, '3 / 255');
}

function progressTest() {
    const handlers = {};
    const bar = {style: {}};
    let top = 50;
    const article = {
        getBoundingClientRect: () => ({height: 1200, top, bottom: top + 1200}),
        addEventListener: (event, fn) => { handlers[event] = fn; }
    };
    const window = {
        innerHeight: 800,
        requestAnimationFrame: fn => fn(),
        addEventListener: (event, fn) => { handlers[event] = fn; }
    };
    load('frontend', 'reading-progress', {window})({}, {
        firstElementChild: bar,
        closest: () => ({querySelector: () => article})
    });
    assert.equal(bar.style.width, '0%');
    top = -200;
    handlers.scroll();
    assert.equal(bar.style.width, '50%');
    top = -600;
    handlers.resize();
    assert.equal(bar.style.width, '100%');
}

editorTest();
progressTest();
searchTest().then(() => console.log('Blog editor, reading progress and search interaction checks passed.'));
