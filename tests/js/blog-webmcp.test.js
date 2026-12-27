// Run with node tests/js/blog-webmcp.test.js. No browser, dependencies or network needed.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.resolve(__dirname,
    '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/blog-webmcp.js'), 'utf8');
const origin = 'https://store.invalid';
const searchUrl = origin + '/ko/blog/discovery/search/';
const articleUrl = origin + '/ko/blog/discovery/article/?id=12';
const post = {title: '첫 글', url: origin + '/ko/blog/first', author: 'Lee', date_published: '2026-01-01T00:00:00Z'};
const json = value => JSON.parse(JSON.stringify(value));

function mount(dataset = {searchUrl}, options = {}) {
    const tools = [], events = {}, calls = [];
    const context = {
        registerTool(tool, {signal}) {
            tools.push({...tool, signal});
            if (options.register) return options.register();
        }
    };
    if (options.ready) context.waitForToolsUntil = options.ready;
    const fixture = {
        ok: true,
        headers: {get: () => 'application/json; charset=UTF-8'},
        json: async () => ({items: []})
    };
    const window = {
        location: {origin},
        isSecureContext: !options.insecure,
        AbortController,
        addEventListener(name, fn) { events[name] = fn; },
        async fetch(url, init) {
            calls.push({url, init});
            return fixture;
        }
    };
    let init;
    vm.runInNewContext(source, {
        define: (_, factory) => { init = factory(); },
        URL, AbortController, AbortSignal, window,
        document: {modelContext: options.unsupported ? undefined : context}
    });
    const start = () => init({}, {dataset});
    start();
    return {tools, events, calls, fixture, start};
}

async function registration() {
    assert.equal(mount(undefined, {unsupported: true}).tools.length, 0);
    assert.equal(mount(undefined, {insecure: true}).tools.length, 0);
    for (const invalid of ['https://other.invalid/blog/discovery/search', '/admin', searchUrl + '?SID=x', 'blob:' + searchUrl]) {
        assert.equal(mount({searchUrl: invalid}).tools.length, 0);
    }
    for (const invalid of [articleUrl + '&preview=x', '/ko/blog/discovery/article?id=0', '/customer?id=1']) {
        assert.equal(mount({searchUrl, articleUrl: invalid}).tools.length, 1);
    }
    mount(undefined, {register() { throw new Error('Duplicate'); }});
    mount(undefined, {register: () => Promise.reject(new Error('Denied'))});
    let ready;
    const {tools, events, calls, start} = mount({searchUrl, articleUrl}, {ready(pending) { ready = pending; }});
    assert.equal((await ready).length, 2);
    assert.equal(mount({searchUrl}, {ready() { throw new Error('Denied'); }}).tools.length, 1);
    start();
    events.pageshow({persisted: false});
    assert.deepEqual(tools.map(tool => tool.name), ['search_blog_posts', 'read_blog_post']);
    assert.equal(calls.length, 0);
    for (const tool of tools) {
        assert.deepEqual(json(tool.annotations), {readOnlyHint: true, untrustedContentHint: true});
        assert.equal(tool.inputSchema.additionalProperties, false);
    }
    const pending = tools[0].execute({query: 'test'});
    events.pagehide();
    assert.ok(calls[0].init.signal.aborted);
    assert.ok(tools.every(tool => tool.signal.aborted));
    await assert.rejects(pending, /cancelled/);
    events.pageshow({persisted: true});
    events.pageshow({persisted: true});
    assert.equal(tools.length, 4);
    await assert.rejects(tools[1].execute({}), /cancelled/);
    assert.ok(!tools[2].signal.aborted);
}

async function requests() {
    const {tools: [search, read], fixture, calls} = mount({searchUrl, articleUrl});
    for (const input of [null, {}, {query: 1}, {query: ' 😃 '}, {query: '글'.repeat(101)}, {query: 'ab', url: '/x'}]) {
        await assert.rejects(search.execute(input), /search phrase/);
    }
    await assert.rejects(read.execute({id: 1}), /no arguments/);
    const execution = new AbortController();
    execution.abort();
    await assert.rejects(read.execute({}, {signal: execution.signal}), /cancelled/);
    assert.equal(calls.length, 0);
    const item = {...post, summary: '요약'};
    fixture.json = async () => ({items: Array(10).fill({...item, secret: true})});
    const result = await search.execute({query: '  검색어 & #  '});
    assert.deepEqual(json(result), {items: Array(8).fill(item)});
    const url = new URL(calls[0].url);
    assert.equal(url.origin + url.pathname, searchUrl);
    assert.deepEqual([...url.searchParams], [['q', '검색어 & #']]);
    await search.execute({query: '😃'.repeat(100)});
    const article = {...post, content_text: '본문', truncated: true};
    fixture.json = async () => ({...article, summary: 'ignored', session: 'ignored'});
    assert.deepEqual(json(await read.execute({})), article);
    assert.equal(calls[2].url, articleUrl);
    for (const {init} of calls) {
        assert.equal(init.method, 'GET');
        assert.equal(init.redirect, 'error');
        assert.equal(init.mode, 'same-origin');
        assert.equal(init.credentials, 'same-origin');
        assert.equal(init.referrerPolicy, 'no-referrer');
        assert.equal(init.cache, 'no-store');
    }
    fixture.json = async () => ({...article, url: post.url + '?preview=secret'});
    await assert.rejects(read.execute({}), /Invalid blog post/);
    fixture.json = async () => ({...article, truncated: 'true'});
    await assert.rejects(read.execute({}), /Invalid blog article/);
    await assert.rejects(search.execute({query: 'ab'}), /Invalid blog search/);
    fixture.json = async () => { throw new SyntaxError('Private response'); };
    await assert.rejects(read.execute({}), /unavailable/);
    fixture.headers.get = () => 'text/html';
    fixture.json = async () => article;
    await assert.rejects(read.execute({}), /unavailable/);
    fixture.ok = false;
    fixture.headers.get = () => 'application/json';
    await assert.rejects(read.execute({}), /unavailable/);
}

Promise.all([registration(), requests()]).then(() => console.log('WebMCP registration and discovery checks passed.'));
