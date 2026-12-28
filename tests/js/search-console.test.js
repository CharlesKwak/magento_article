'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(path.resolve(__dirname,
    '../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/search-console.js'), 'utf8');

class Element {
    constructor() { this.children = []; this.files = []; }
    set textContent(text) { this.text = text; this.children = []; }
    appendChild(child) { this.children.push(child); }
    addEventListener(name, fn) { this[name] = fn; }
}
const prev = new Element(), next = new Element(), status = new Element(), button = new Element(), list = new Element();
const base = 'https://shop.example/en/blog/';
const selectors = {'[data-previous]': prev, '[data-current]': next, '[role="status"]': status, button, ol: list};
const root = {dataset: {base}, querySelector: key => selectors[key]};
const document = {createElement: () => new Element(), createTextNode: text => ({text})};
const define = (deps, factory) => factory(text => text)({}, root);
vm.runInNewContext(script, {define, document, URL});
function file(text) { return {text: async () => text, size: text.length}; }
async function load(previous, current) {
    prev.files = [file(previous)];
    next.files = [file(current)];
    next.change();
    await button.click();
}

async function run() {
    const bad = ['https://foreign.example/en/blog/first', 'https://shop.example/other/blog/first',
        'https://attacker@shop.example/en/blog/first', 'javascript:alert(1)', base + 'tag/secret',
        base + 'no?preview=1', base + '%3Cscript%3E', base + '%2F', base + '%252Fadmin'];
    const before = '\uFEFF"Top pages","Clicks","Impressions"\r\n' + base + 'first/?ref=2,"1,202",40\r\n' +
        base + 'first#anchor,30,60\r\n' + base + '한글,5,7\r\n' + base + 'sold,32,4\r\n' +
        base + 'missing,300,3\r\n' + bad.map(url => url + ',2500,200').join('\r\n');
    const current = '"클릭 수","인기 페이지"\n1,' + base + 'first\n2,' + base + encodeURIComponent('한글') +
        '\n45,' + base + 'sold\n' + bad.map(url => '0,' + url).join('\n');
    await load(before, current);
    assert.equal(list.children.length, 2);
    assert.equal(list.children[0].children[0].href, base + 'first');
    assert.match(list.children[0].children[1].text, /1232 → 1 clicks/);
    assert.equal(list.children[1].children[0].text, base + '한글');
    assert.match(status.text, /Compared 3/);
    await load(before, 'Page URL,Clicks\n' + base + 'first,0');
    assert.equal(list.children.length, 1);
    await load(before, 'Page,Clicks\n' + base + 'first,=1+1');
    assert.equal(list.children.length, 0);
    assert.match(status.text, /whole-number/);
    await load(before, 'Page,Clicks\n"unterminated,1');
    assert.match(status.text, /whole-number/);
    await load(before, 'Query,Clicks\nanything,2');
    assert.match(status.text, /whole-number/);
    next.files = [{size: 5000001}];
    await button.click();
    assert.match(status.text, /5 MB/);
    let done;
    next.files = [{size: 1, text: () => new Promise(resolve => { done = resolve; })}];
    const pending = button.click();
    next.files = [];
    next.change();
    done(current);
    await pending;
    assert.equal(list.children.length, 0);
    assert.equal(button.disabled, true);
    const rows = x => 'Page,Clicks\n' + Array.from({length: 25}, (_, i) => base + i + ',' + x * i).join('\n');
    await load(rows(20), rows(1));
    assert.equal(list.children.length, 20);
    assert.equal(list.children[0].children[0].href, base + '24');
    root.dataset.base = 'https://shop.example/en/';
    await load(before, current);
    assert.equal(list.children.length, 0);
    console.log('Local Search Console CSV parsing, store isolation, matching and cancellation passed.');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
