// Run with node tests/js/post-share.test.js. Browser APIs are local test doubles.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const file = path.resolve(__dirname, '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/post-share.js');
const source = fs.readFileSync(file, 'utf8');
const url = 'https://store.invalid/blog/articles';
const title = '블로그 & 기사';

function button() {
    return {
        hidden: true,
        addEventListener(type, handler) { this[type] = handler; }
    };
}

function mount(navigator, canonical = url) {
    const share = button();
    const copy = button();
    const status = {textContent: ''};
    const link = {
        hidden: true,
        value: canonical,
        focus() { this.focused = true; },
        select() { this.selected = true; }
    };
    const controls = {
        '.blog-share-native': share,
        '#blog-copy-link': copy,
        '.blog-share-status': status,
        '.blog-share-url': link
    };
    const element = {
        querySelector: selector => controls[selector],
        dataset: {title, copied: 'Copied!', manual: 'Copy manually', unavailable: 'Sharing unavailable'}
    };
    vm.runInNewContext(source, {
        navigator,
        define: (_, factory) => factory()({}, element),
        location: {href: url + '?reading=1&utm_source=example#section'}
    });
    return {share, copy, status, link};
}

function assertFallback(view, message) {
    assert.equal(view.link.hidden, false);
    assert.equal(view.link.value, url);
    assert.equal(view.link.focused, true);
    assert.equal(view.link.selected, true);
    assert.equal(view.status.textContent, message);
}

async function test() {
    const shared = [];
    const copied = [];
    const supported = {
        share(data) { shared.push({...data}); return Promise.resolve(); },
        clipboard: {writeText(text) { copied.push(text); return Promise.resolve(); }}
    };
    const view = mount(supported);
    assert.equal(view.share.hidden, false);
    assert.equal(view.copy.hidden, false);
    assert.deepEqual(shared, []);
    view.share.click();
    assert.deepEqual(shared, [{title, url}]);
    assert.deepEqual(copied, []);
    view.copy.click();
    await Promise.resolve();
    assert.deepEqual(copied, [url]);
    assert.equal(view.status.textContent, 'Copied!');
    assert.equal(view.link.hidden, true);
    assert.equal(mount(supported, '').copy.hidden, true);
    assert.equal(mount(supported, '').share.hidden, true);
    assert.equal(mount({...supported, canShare: () => false}).share.hidden, true);
    assert.equal(mount({...supported, canShare: () => { throw new Error(); }}).share.hidden, true);

    const unsupported = mount({});
    assert.equal(unsupported.share.hidden, true);
    unsupported.copy.click();
    assertFallback(unsupported, 'Copy manually');
    const denied = mount({clipboard: {writeText: () => Promise.reject(new Error())}});
    denied.copy.click();
    await Promise.resolve();
    assertFallback(denied, 'Copy manually');

    const cancelled = mount({share: () => Promise.reject({name: 'AbortError'}), clipboard: supported.clipboard});
    cancelled.share.click();
    await Promise.resolve();
    assert.equal(cancelled.status.textContent, '');
    assert.equal(cancelled.link.hidden, true);
    assert.deepEqual(copied, [url]);

    for (const share of [() => Promise.reject({name: 'NotAllowedError'}), () => { throw new Error(); }]) {
        const failed = mount({share, canShare: () => true});
        failed.share.click();
        await Promise.resolve();
        assertFallback(failed, 'Sharing unavailable');
    }
}

test().then(() => console.log('Native sharing, cancellation and copy fallback checks passed.'));
