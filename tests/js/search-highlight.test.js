// Run with node tests/js/search-highlight.test.js. Uses in-memory text nodes only.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.resolve(__dirname,
    '../../app/code/ThirdParty/BlogArticle/view/frontend/web/js/search-highlight.js'), 'utf8');
const registry = new Map([['another-module', 'unchanged']]);
const window = {CSS: {highlights: registry}, Highlight: Set};
const document = {
    createTreeWalker(field, mask) {
        assert.equal(mask, 4);
        let i = 0;
        return {nextNode: () => field[i++]};
    },
    createRange() {
        return {
            setStart(node, index) { this.node = node; this.start = index; },
            setEnd(node, index) {
                assert.equal(this.node, node);
                this.end = index;
            }
        };
    }
};

function render(query, fields, browser = window) {
    let visited = false;
    const grid = {
        dataset: {blogQuery: query},
        querySelectorAll(selector) {
            visited = true;
            assert.equal(selector, 'h2 a, .excerpt p, .blog-author');
            return fields.map(field => field.map(data => Object.freeze({data})));
        }
    };
    vm.runInNewContext(source, {
        window: browser,
        document,
        NodeFilter: {SHOW_TEXT: 4},
        define: (_, factory) => factory()({}, grid)
    });
    return visited;
}

function matches() {
    return Array.from(registry.get('blogarticle-match') || [], r => r.node.data.slice(r.start, r.end));
}

assert.equal(render('query', [], {}), false);
assert.equal(render('query', [], {CSS: {highlights: registry}}), false);
assert.equal(render('', []), false);
assert.equal(render('x'.repeat(513), []), false);
render('검색', [['🔎 검색 결과 검색'], ['목록', '검색']]);
assert.deepEqual(matches(), ['검색', '검색', '검색']);
render('c++', [['Learn C++'], ['c++ & C+']]);
assert.deepEqual(matches(), ['C++', 'c++']);
render('a.*(b)[c]?', [['a.*(b)[c]? aab']]);
assert.deepEqual(matches(), ['a.*(b)[c]?']);
render('a', [['a'.repeat(600)]]);
assert.equal(matches().length, 500);
render('missing', [['No results']]);
assert.deepEqual(matches(), []);
assert.equal(registry.get('another-module'), 'unchanged');
console.log('Search highlighting, literal matches, Unicode offsets and fallback checks passed.');
