// Run with: node --unhandled-rejections=strict tests/js/studio-core.test.js
'use strict';

const assert = require('node:assert/strict');
const Core = require('../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/studio/studio-core.js');

function testHashParsingAndSerialization() {
    const parsed = Core.parseHash('#mode=wireframe&breakpoint=mobile&agent=md');
    assert.deepEqual(parsed, { mode: 'wireframe', breakpoint: 'mobile', agent: 'md' });

    const aliased = Core.parseHash('mode=design&agent=merchandiser&breakpoint=tablet&ignored=123');
    assert.deepEqual(aliased, { mode: 'design', breakpoint: 'tablet', agent: 'md' });

    const invalid = Core.parseHash('#mode=<script>&breakpoint=9999px&agent=evil', {
        mode: 'brief',
        breakpoint: 'desktop',
        agent: 'strategist'
    });
    assert.deepEqual(invalid, { mode: 'brief', breakpoint: 'desktop', agent: 'strategist' });

    assert.equal(
        Core.serializeHash({ mode: 'wireframe', breakpoint: 'tablet', agent: 'copywriter' }),
        '#mode=wireframe&breakpoint=tablet&agent=copywriter'
    );
    assert.equal(
        Core.serializeHash({ mode: 'invalid', breakpoint: 'bad', agent: 'bad' }),
        '#mode=brief&breakpoint=desktop&agent=strategist'
    );
}

function testBackendAgentAndStageMapping() {
    assert.equal(Core.toBackendAgentId('md'), 'merchandiser');
    assert.equal(Core.toBackendAgentId('merchandiser'), 'merchandiser');
    assert.equal(Core.toBackendAgentId('strategist'), 'strategist');
    assert.equal(Core.toBackendAgentId('copywriter'), 'copywriter');
    assert.equal(Core.toBackendAgentId('designer'), 'designer');

    // MD does not support 'sitemap' or 'design' on backend -> resolves to valid 'brief'/'wireframe'
    assert.equal(Core.resolveBackendStage('md', 'sitemap', 'sitemap'), 'brief');
    assert.equal(Core.resolveBackendStage('md', 'wireframe'), 'wireframe');
    assert.equal(Core.resolveBackendStage('designer', 'brief'), 'wireframe');
    assert.equal(Core.resolveBackendStage('designer', 'design'), 'design');
    assert.equal(Core.resolveBackendStage('strategist', 'design'), 'brief');
}

function testBriefScoring() {
    const empty = Core.scoreBrief({}, {});
    assert.equal(empty.score, 0);
    assert.ok(empty.suggestedQuestions.length > 0);

    const rich = Core.scoreBrief(
        {
            overview: 'A comprehensive comparison of pour-over kettles for daily home coffee brewers.',
            goals: 'Help first-time buyers pick the right spout and temperature control.',
            target_audience: 'Specialty coffee beginners and intermediate home brewers',
            brand_voice: 'Clear, grounded, editorial',
            constraints: 'Use only catalog specs; never invent wattage or warranty.'
        },
        {
            title: 'How to Choose a Pour-Over Kettle',
            product_skus: 'KETTLE-01, KETTLE-02'
        }
    );
    assert.equal(rich.score, 100);
    assert.equal(rich.filledCount, 5);
}

function testBlockOperations() {
    let state = Core.createDefaultState();
    assert.equal(state.blocks.length, 4);

    // Adding a duplicate product_cards_slot demotes it to product_spotlight so only 1 slot exists
    state = Core.addBlock(state, {
        type: 'product_cards_slot',
        heading: 'Extra Spotlight',
        body: '[blog-products]'
    });
    assert.equal(state.blocks.length, 5);
    const added = state.blocks[4];
    assert.equal(added.type, 'product_spotlight');
    assert.equal(state.ui.selectedBlockId, added.id);

    // Move up & down
    state = Core.moveBlock(state, added.id, 'up');
    assert.equal(state.blocks[3].id, added.id);
    state = Core.moveBlock(state, added.id, 'down');
    assert.equal(state.blocks[4].id, added.id);

    // Boundary move no-op
    const firstId = state.blocks[0].id;
    const unchanged = Core.moveBlock(state, firstId, 'up');
    assert.equal(unchanged.blocks[0].id, firstId);

    // Update block
    state = Core.updateBlock(state, added.id, {
        heading: 'Updated Spotlight',
        level: 3,
        body: 'Great heat retention.',
        skus: 'SKU-A, SKU-B'
    });
    assert.equal(state.blocks[4].heading, 'Updated Spotlight');
    assert.equal(state.blocks[4].level, 3);
    assert.deepEqual(state.blocks[4].skus, ['SKU-A', 'SKU-B']);

    // Delete block
    state = Core.removeBlock(state, added.id);
    assert.equal(state.blocks.length, 4);
    assert.notEqual(state.ui.selectedBlockId, added.id);
}

function testSafeWireframeCompilationAndSingleProductSlot() {
    const blocks = [
        {
            id: 'b1',
            type: 'hero_lead',
            level: 2,
            heading: 'Guide <script>alert(1)</script> & Care',
            body: 'Intro with <img src=x onerror=alert(1)> text.\n\n[blog-products]\n\n[blog-products]'
        },
        {
            id: 'b2',
            type: 'product_cards_slot',
            level: 2,
            heading: 'Featured Picks',
            body: '[blog-products]'
        },
        {
            id: 'b3',
            type: 'buying_criteria',
            level: 3,
            heading: 'Specs',
            body: '- Stainless "304" steel\n- Precision gooseneck <b>spout</b>\n\n> Quoted editorial note'
        }
    ];

    const html = Core.compileWireframeHtml(blocks);
    assert.ok(!html.includes('<script>'), 'Must escape script tags');
    assert.ok(!html.includes('<img '), 'Must escape img tags');
    assert.ok(!html.includes('<b>'), 'Must escape inline HTML tags');
    assert.ok(html.includes('&lt;script&gt;alert(1)&lt;/script&gt;'));
    assert.ok(html.includes('<h3>Specs</h3>'));
    assert.ok(html.includes('<ul><li>Stainless &quot;304&quot; steel</li><li>Precision gooseneck &lt;b&gt;spout&lt;/b&gt;</li></ul>'));
    assert.ok(html.includes('<blockquote><p>Quoted editorial note</p></blockquote>'));

    // Strictly at most ONE <p>[blog-products]</p> across the whole HTML
    const slotMatches = html.match(/\[blog-products\]/g) || [];
    assert.equal(slotMatches.length, 1, 'Expected exactly one [blog-products] placeholder');
    assert.ok(html.includes('<p>[blog-products]</p>'));

    const stats = Core.computeContentStats(html, blocks);
    assert.equal(stats.headings, 3);
    assert.equal(stats.hasProductSlot, true);
    assert.ok(stats.bytes > 0);
}

function testPreviewSrcdocSafetyAndPresets() {
    const state = Core.createDefaultState({
        seo: {
            title: 'Kettle <script>x</script>',
            author: 'Alice',
            featured_image: 'javascript:alert(1)',
            product_skus: 'KETTLE-01'
        },
        design_preset: 'warm-linen'
    });
    const srcdoc = Core.buildPreviewSrcdoc(state, {
        formaCssUrls: ['/static/blogarticle-base.css', 'javascript:evil()']
    });
    assert.ok(srcdoc.includes("default-src 'none'"), 'Must include strict CSP');
    assert.ok(srcdoc.includes('data-blog-theme="warm-linen"'));
    assert.ok(srcdoc.includes('href="/static/blogarticle-base.css"'));
    assert.ok(!srcdoc.includes('javascript:'), 'Must block javascript: URLs');
    assert.ok(!srcdoc.includes('<script>x</script>'));

    // Default 'forma' preset must NOT emit data-blog-theme attribute
    const defaultState = Core.createDefaultState({ design_preset: 'forma' });
    const defaultSrcdoc = Core.buildPreviewSrcdoc(defaultState, {});
    assert.ok(!defaultSrcdoc.includes('data-blog-theme='));
}

function testApplyAgentPatchAndUndoStack() {
    const initial = Core.createDefaultState({
        seo: { title: 'Original Title', product_skus: 'OLD-1' }
    });

    // 1. Strategist patch with backend key names
    const stratPatch = {
        brief: {
            topic: 'Pour-Over Kettles',
            angle: 'Precision vs Durability',
            search_intent: 'Compare electric and stovetop kettles',
            audience: 'Home coffee enthusiasts',
            tone: 'Editorial & factual',
            key_questions: ['What capacity fits 2 cups?']
        },
        title: 'Best Pour-Over Kettles for Daily Brewing',
        url_key_suggestion: 'best-pour-over-kettles',
        sitemap: {
            nodes: [
                { id: 'n1', title: 'Quick Verdict', level: 2, goal: 'Answer first', block_type: 'hero_lead' },
                { id: 'n2', title: 'Shop Picks', level: 2, goal: 'Cards', block_type: 'product_cards_slot' }
            ]
        }
    };

    const diffs = Core.summarizePatchDiff(initial, stratPatch);
    assert.ok(diffs.length >= 4);

    const applied1 = Core.applyAgentPatch(initial, stratPatch);
    assert.equal(initial.seo.title, 'Original Title', 'Initial state must remain immutable');
    assert.equal(applied1.nextState.seo.title, 'Best Pour-Over Kettles for Daily Brewing');
    assert.equal(applied1.nextState.seo.url_key, 'best-pour-over-kettles');
    assert.equal(applied1.nextState.brief.overview, 'Pour-Over Kettles — Precision vs Durability');
    assert.equal(applied1.nextState.brief.target_audience, 'Home coffee enthusiasts');
    assert.deepEqual(applied1.nextState.brief.follow_up_questions, ['What capacity fits 2 cups?']);
    assert.equal(applied1.nextState.blocks.length, 2);

    // Push undo snapshot
    let stack = Core.pushUndo([], applied1.previousState);

    // 2. Merchandiser (MD) + Designer patches
    const mdDesignerPatch = {
        product_skus: ['SKU-100', 'SKU-200'],
        design_preset: 'crisp-commerce',
        layout_notes: ['Keep paragraphs under 3 sentences for mobile readers.']
    };
    const applied2 = Core.applyAgentPatch(applied1.nextState, mdDesignerPatch);
    stack = Core.pushUndo(stack, applied2.previousState);
    assert.equal(applied2.nextState.seo.product_skus, 'SKU-100, SKU-200');
    assert.equal(applied2.nextState.design.preset, 'crisp-commerce');
    assert.ok(applied2.nextState.design.notes.includes('3 sentences'));

    // 3. Serialize for StateRepository::save() and round-trip
    const persisted = Core.serializeStateForSave(applied2.nextState);
    assert.equal(persisted.design_preset, 'crisp-commerce');
    assert.equal(persisted.wireframe.blocks.length, 2);
    assert.equal(persisted.sitemap.nodes.length, 2);
    const reloaded = Core.normalizeState(persisted);
    assert.equal(reloaded.design.preset, 'crisp-commerce');
    assert.equal(reloaded.blocks[0].heading, 'Quick Verdict');

    // 4. Undo twice returns to original state
    const pop1 = Core.popUndo(stack);
    assert.equal(pop1.snapshot.seo.product_skus, 'OLD-1');
    assert.equal(pop1.snapshot.design.preset, 'forma');
    const pop2 = Core.popUndo(pop1.stack);
    assert.equal(pop2.snapshot.seo.title, 'Original Title');
    assert.equal(pop2.stack.length, 0);
}

testHashParsingAndSerialization();
testBackendAgentAndStageMapping();
testBriefScoring();
testBlockOperations();
testSafeWireframeCompilationAndSingleProductSlot();
testPreviewSrcdocSafetyAndPresets();
testApplyAgentPatchAndUndoStack();
console.log('Studio core tests passed: hash routing, blocks, XSS-safe compiler, single product slot, patches, undo, and persistence round-trip.');
