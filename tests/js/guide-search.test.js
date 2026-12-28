'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname,
    '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/guide-search.js'), 'utf8');
const origin = 'https://shop.example';
const endpoint = '/en/blog/analytics/search/';
const accepted = '{"2":1}';

function run({cookies = {}, dataset = {}, navigator = {}, visibility = 'visible', offline = false} = {}) {
    const jar = Object.assign({form_key: 'csrf', user_allowed_save_cookie: accepted}, cookies);
    const requests = [];
    let listener;
    vm.runInNewContext(source, {
        URL, URLSearchParams, location: {origin}, navigator,
        document: {
            visibilityState: visibility,
            addEventListener(type, handler) {
                if (type === 'click') {
                    listener = handler;
                }
            }
        },
        window: {
            fetch(url, options) {
                requests.push({url, options});
                return offline ? Promise.reject(new Error('Offline')) : Promise.resolve();
            }
        },
        define(deps, factory) {
            const init = factory({mage: {cookies: {get: name => jar[name]}}});
            init({}, {dataset: Object.assign({endpoint, website: '2', restricted: '1', query: '34'}, dataset)});
        }
    });
    function click(selector) {
        listener({target: {closest: rule => rule.split(', ').includes(selector)}});
    }
    return {requests, click, jar};
}

const guide = '[data-guide-results] a';
const page = run();
page.click('.unrelated a');
page.click(guide);
page.click('.products.list .product-item a.product-item-link');
page.click('.products.list .product-item a.product.photo');
assert.deepEqual(page.requests.map(r => r.options.body.get('event')), ['view', 'guide', 'product', 'product']);
for (const {url, options} of page.requests) {
    assert.equal(url, origin + endpoint);
    assert.equal(options.method, 'POST');
    assert.equal(options.credentials, 'same-origin');
    assert.equal(options.mode, 'same-origin');
    assert.equal(options.keepalive, true);
    assert.equal(options.referrerPolicy, 'no-referrer');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.redirect, 'error');
    assert.deepEqual([...options.body.keys()].sort(), ['event', 'form_key', 'query_id']);
    assert.equal(options.body.get('query_id'), '34');
    assert.equal(options.body.get('form_key'), 'csrf');
}

for (const config of [
    {cookies: {form_key: ''}},
    {cookies: {blog_analytics_consent: '{"2":0}'}},
    {cookies: {blog_analytics_consent: 'invalid'}},
    {cookies: {user_allowed_save_cookie: '{"1":1}', blog_analytics_consent: accepted}},
    {cookies: {user_allowed_save_cookie: null}, dataset: {restricted: '0'}},
    {navigator: {globalPrivacyControl: true}},
    {navigator: {doNotTrack: '1'}},
    {dataset: {endpoint: '//other.example' + endpoint}},
    {dataset: {endpoint: '/blog/analytics/search/other'}}
]) {
    const blocked = run(config);
    blocked.click(guide);
    assert.equal(blocked.requests.length, 0, JSON.stringify(config));
}

assert.equal(run({visibility: 'hidden'}).requests.length, 0);
const explicit = run({cookies: {user_allowed_save_cookie: null, blog_analytics_consent: accepted},
    dataset: {restricted: '0'}, offline: true});
assert.equal(explicit.requests.length, 1);
explicit.jar.blog_analytics_consent = '{"2":0}';
explicit.click(guide);
assert.equal(explicit.requests.length, 1, 'Recheck consent on clicks after revocation');
console.log('Guide search privacy, consent, click routing and transport checks passed.');
