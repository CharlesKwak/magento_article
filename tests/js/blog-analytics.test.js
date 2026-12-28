'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.resolve(__dirname,
    '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/blog-analytics.js'), 'utf8');
const origin = 'https://store.invalid';
const endpoint = origin + '/ko/blog/analytics/track/';
const accepted = {user_allowed_save_cookie: '{"7":1}', form_key: 'test-only'};

function mount(cookies = accepted, changes = {}, navigator = {}) {
    let init, intersect;
    const calls = [], events = {};
    const card = {
        dataset: {blogProductId: '100', blogSku: '00123'},
        addEventListener(type, listener) { events[type] = listener; }
    };
    const document = {
        querySelectorAll() { return [card]; },
        addEventListener(type, listener) { events[type] = listener; }
    };
    function $(target) {
        assert.equal(target, document);
        return {on(type, listener) { events.consent = listener; }};
    }
    $.mage = {cookies: {get(key) { return cookies[key] ?? null; }}};
    class IntersectionObserver {
        constructor(fn) { intersect = fn; }
        observe(node) { assert.equal(card, node); }
        disconnect() {}
    }
    const window = {
        location: {origin}, IntersectionObserver, URLSearchParams, dataLayer: [],
        async fetch(url, opts) { calls.push({url, opts}); }
    };
    vm.runInNewContext(source, {
        window, document, navigator, IntersectionObserver, URL, URLSearchParams,
        define(deps, factory) { init = factory($); }
    });
    init({}, {dataset: {website: '7', restricted: '1', layer: '1', post: '42', endpoint, ...changes}});
    return {
        calls, events, document, layer: window.dataLayer,
        selection(post = '42') {
            const detail = {post, allowed: false};
            events['blog:selection-credit']?.({detail});
            return detail.allowed;
        },
        submit() {
            const field = {disabled: true, value: '42'};
            events.submit?.({target: {querySelector: () => field, matches: () => true}});
            return !field.disabled;
        },
        show(ratio = 1) { intersect?.([{isIntersecting: true, intersectionRatio: ratio, target: card}]); },
        click(link = true) { events.click?.({target: {closest: () => link}}); }
    };
}

for (const test of [
    mount({}), mount({form_key: 'x'}), mount({...accepted, blog_analytics_consent: '{"7":0}'}),
    mount(accepted, {website: '8'}), mount(accepted, {endpoint: 'https://elsewhere.invalid/blog/analytics/track/'}),
    mount(accepted, {endpoint: endpoint + '?SID=bad'}), mount(accepted, {}, {globalPrivacyControl: true}),
    mount(accepted, {}, {doNotTrack: '1'}), mount({form_key: 'test', blog_analytics_consent: '{"7":1}'})
]) {
    test.show();
    test.click();
    assert.equal(test.calls.length, 0);
    assert.equal(test.layer.length, 0);
    assert.equal(test.submit(), false);
    assert.equal(test.selection(), false);
}

const explicit = mount({form_key: 'test', blog_analytics_consent: '{"7":1}'}, {restricted: '0', layer: '0'});
explicit.show();
assert.equal(explicit.calls.length, 1);
assert.equal(explicit.layer.length, 0);

const test = mount();
assert.equal(test.submit(), true);
assert.equal(test.selection(), true);
assert.equal(test.selection('999'), false);
test.show(0.49);
test.click(false);
assert.equal(test.calls.length, 0);
test.document.hidden = true;
test.show();
assert.equal(test.calls.length, 0);
test.document.hidden = false;
test.show(0.5);
test.show();
test.click();
test.click();
assert.equal(test.calls.length, 2);
assert.deepEqual(test.calls.map(call => call.opts.body.get('event')), ['impression', 'click']);
for (const {url, opts} of test.calls) {
    assert.equal(url, endpoint);
    assert.equal(opts.keepalive, true);
    assert.equal(opts.credentials, 'same-origin');
    assert.equal(opts.referrerPolicy, 'no-referrer');
    assert.equal(opts.method, 'POST');
    assert.equal(opts.body.get('form_key'), 'test-only');
    assert.equal(opts.body.get('post_id'), '42');
    assert.equal(opts.body.get('product_id'), '100');
}
assert.equal(test.layer[1].event, 'view_item_list');
assert.equal(test.layer[3].event, 'select_item');
assert.equal(test.layer[3].ecommerce.items[0].item_id, '00123');
assert.equal(test.layer[3].ecommerce.item_list_id, 'blog_42');

const cookies = {};
const changed = mount(cookies);
Object.assign(cookies, accepted);
changed.events.consent();
changed.show();
cookies.blog_analytics_consent = '{"7":0}';
changed.click();
assert.equal(changed.calls.length, 1);
console.log('Blog analytics consent, visibility, event scope and data layer checks passed.');
