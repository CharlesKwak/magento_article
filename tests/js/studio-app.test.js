// Run with: node --unhandled-rejections=strict tests/js/studio-app.test.js
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const Core = require('../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/studio/studio-core.js');
const appSource = fs.readFileSync(
    path.resolve(__dirname, '../../app/code/ThirdParty/BlogArticle/view/adminhtml/web/js/studio/studio-app.js'),
    'utf8'
);

class ClassList {
    constructor(initial = '') {
        this.set = new Set(initial.split(/\s+/).filter(Boolean));
    }
    add(...names) { names.forEach(n => this.set.add(n)); }
    remove(...names) { names.forEach(n => this.set.delete(n)); }
    contains(name) { return this.set.has(name); }
    toString() { return Array.from(this.set).join(' '); }
}

class MockElement {
    constructor(tagName, attrs = {}) {
        this.tagName = tagName.toUpperCase();
        this.attributes = {};
        this.children = [];
        this.parentNode = null;
        this.listeners = {};
        this.style = {};
        this.value = '';
        this.checked = false;
        this.disabled = false;
        this.hidden = false;
        this.placeholder = '';
        this._text = '';
        this.classList = new ClassList('');
        Object.entries(attrs).forEach(([k, v]) => this.setAttribute(k, v));
    }

    get className() { return this.classList.toString(); }
    set className(v) { this.classList = new ClassList(String(v || '')); }
    get id() { return this.attributes.id || ''; }
    set id(v) { this.attributes.id = String(v); }
    get name() { return this.attributes.name || ''; }
    set name(v) { this.attributes.name = String(v); }

    get textContent() {
        if (this.children.length === 0) {
            return this._text;
        }
        return this._text + this.children.map(c => c.textContent).join('');
    }
    set textContent(val) {
        this._text = String(val ?? '');
        this.children = [];
    }

    setAttribute(name, value) {
        if (name === 'class') {
            this.className = value;
            return;
        }
        if (name === 'value') {
            this.value = String(value);
        }
        this.attributes[name] = String(value);
    }

    getAttribute(name) {
        if (name === 'class') {
            return this.className;
        }
        return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
    }

    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        return child;
    }

    addEventListener(type, fn) {
        if (!this.listeners[type]) {
            this.listeners[type] = [];
        }
        this.listeners[type].push(fn);
    }

    dispatchEvent(event) {
        const ev = typeof event === 'string' ? { type: event, target: this } : event;
        if (ev && !('target' in ev)) {
            ev.target = this;
        }
        (this.listeners[ev.type] || []).forEach(fn => fn(ev));
    }

    click() {
        this.dispatchEvent({ type: 'click', preventDefault() {} });
    }

    matches(selector) {
        return selector.split(',').some(raw => {
            const sel = raw.trim();
            if (!sel) return false;
            if (sel.startsWith('#')) {
                return this.id === sel.slice(1);
            }
            if (sel.startsWith('.')) {
                return this.classList.contains(sel.slice(1));
            }
            const attrMatch = sel.match(/^([a-z0-9_-]*)\[([a-zA-Z0-9_-]+)(?:="([^"]*)")?\]$/);
            if (attrMatch) {
                const [, tag, attr, expected] = attrMatch;
                if (tag && this.tagName !== tag.toUpperCase()) return false;
                if (!Object.prototype.hasOwnProperty.call(this.attributes, attr)) return false;
                return expected === undefined ? true : this.attributes[attr] === expected;
            }
            return this.tagName === sel.toUpperCase();
        });
    }

    querySelectorAll(selector) {
        const found = [];
        const walk = (node) => {
            for (const child of node.children) {
                if (child.matches(selector)) {
                    found.push(child);
                }
                walk(child);
            }
        };
        walk(this);
        return found;
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }
}

function buildStudioFixture(options = {}) {
    const root = new MockElement('section', { id: 'forma-ai-studio', class: 'forma-studio' });
    const hiddenState = root.appendChild(new MockElement('input', {
        id: 'forma-studio-state-json', name: 'studio_state_json', type: 'hidden'
    }));

    // Top bar
    root.appendChild(new MockElement('span', { 'data-role': 'topbar-title' }));
    ['brief', 'sitemap', 'wireframe', 'design'].forEach(stage => {
        root.appendChild(new MockElement('button', { 'data-stage-tab': stage }));
        root.appendChild(new MockElement('section', { 'data-stage-panel': stage }));
    });
    const byokPill = root.appendChild(new MockElement('button', { 'data-role': 'byok-pill', 'data-action': 'open-byok-modal' }));
    byokPill.appendChild(new MockElement('span', { 'data-role': 'byok-pill-label' }));
    const mcpPill = root.appendChild(new MockElement('button', { 'data-role': 'mcp-pill', 'data-action': 'open-mcp-modal' }));
    mcpPill.appendChild(new MockElement('span', { 'data-role': 'mcp-pill-label' }));
    root.appendChild(new MockElement('button', { 'data-workspace-mode': 'studio' }));
    root.appendChild(new MockElement('button', { 'data-workspace-mode': 'classic' }));
    root.appendChild(new MockElement('button', { 'data-action': 'save-draft' }));
    root.appendChild(new MockElement('button', { 'data-action': 'save-post' }));

    const body = root.appendChild(new MockElement('div', { 'data-role': 'studio-body' }));

    // Brief & SEO fields
    ['title', 'author', 'url_key', 'product_skus', 'excerpt', 'meta_title', 'meta_description'].forEach(k => {
        body.appendChild(new MockElement('input', { 'data-seo': k }));
    });
    ['overview', 'goals', 'target_audience', 'brand_voice', 'constraints'].forEach(k => {
        body.appendChild(new MockElement('textarea', { 'data-brief': k }));
    });
    body.appendChild(new MockElement('select', { 'data-field': 'store_id' }));
    body.appendChild(new MockElement('select', { 'data-field': 'language' }));
    body.appendChild(new MockElement('div', { 'data-role': 'sku-chips' }));
    body.appendChild(new MockElement('div', { 'data-role': 'completeness-fill' }));
    body.appendChild(new MockElement('span', { 'data-role': 'completeness-label' }));
    body.appendChild(new MockElement('ul', { 'data-role': 'follow-up-questions' }));
    body.appendChild(new MockElement('input', { 'data-role': 'sku-search-input' }));
    body.appendChild(new MockElement('button', { 'data-action': 'sku-search' }));
    body.appendChild(new MockElement('p', { 'data-role': 'sku-status' }));
    body.appendChild(new MockElement('ul', { 'data-role': 'sku-results' }));

    // Sitemap & Wireframe
    body.appendChild(new MockElement('select', { 'data-role': 'new-block-type', value: 'buying_criteria' }));
    body.appendChild(new MockElement('button', { 'data-action': 'add-block' }));
    body.appendChild(new MockElement('div', { 'data-role': 'sitemap-list' }));
    body.appendChild(new MockElement('div', { 'data-role': 'wireframe-stats' }));
    body.appendChild(new MockElement('button', { 'data-action': 'sync-content' }));
    body.appendChild(new MockElement('div', { 'data-role': 'wireframe-list' }));

    // Design preview
    const previewShell = body.appendChild(new MockElement('div', { 'data-role': 'preview-shell', 'data-breakpoint': 'desktop' }));
    previewShell.appendChild(new MockElement('iframe', { 'data-role': 'preview-frame', sandbox: 'allow-same-origin' }));
    ['desktop', 'tablet', 'mobile'].forEach(bp => {
        body.appendChild(new MockElement('button', { 'data-breakpoint-btn': bp }));
    });
    body.appendChild(new MockElement('div', { 'data-role': 'preset-strip' }));
    body.appendChild(new MockElement('input', { type: 'checkbox', 'data-design': 'show_toc' }));
    body.appendChild(new MockElement('input', { type: 'checkbox', 'data-design': 'reading_mode' }));
    body.appendChild(new MockElement('button', { 'data-action': 'refresh-preview' }));

    // Inspector
    ['strategist', 'md', 'copywriter', 'designer'].forEach(a => {
        body.appendChild(new MockElement('button', { 'data-agent-tab': a }));
    });
    body.appendChild(new MockElement('div', { 'data-role': 'agent-role-name' }));
    body.appendChild(new MockElement('p', { 'data-role': 'agent-role-desc' }));
    body.appendChild(new MockElement('div', { 'data-role': 'byok-onboarding' }));
    body.appendChild(new MockElement('div', { 'data-role': 'quick-actions' }));
    body.appendChild(new MockElement('div', { 'data-role': 'mcp-tools-box' }));
    body.appendChild(new MockElement('div', { 'data-role': 'mcp-tools-list' }));
    body.appendChild(new MockElement('textarea', { 'data-role': 'agent-instruction' }));
    body.appendChild(new MockElement('button', { 'data-action': 'run-agent' }));
    body.appendChild(new MockElement('button', { 'data-action': 'undo-patch' }));
    body.appendChild(new MockElement('p', { 'data-role': 'agent-status' }));

    const reviewCard = body.appendChild(new MockElement('div', { 'data-role': 'review-card' }));
    reviewCard.hidden = true;
    reviewCard.appendChild(new MockElement('div', { 'data-role': 'review-summary' }));
    reviewCard.appendChild(new MockElement('ul', { 'data-role': 'review-warnings' }));
    reviewCard.appendChild(new MockElement('div', { 'data-role': 'review-diff' }));
    reviewCard.appendChild(new MockElement('button', { 'data-action': 'apply-patch' }));
    reviewCard.appendChild(new MockElement('button', { 'data-action': 'dismiss-patch' }));
    reviewCard.appendChild(new MockElement('div', { 'data-role': 'review-usage' }));

    // BYOK Modal
    const byokModal = root.appendChild(new MockElement('div', { 'data-modal': 'byok' }));
    byokModal.hidden = true;
    byokModal.appendChild(new MockElement('div', { 'data-role': 'byok-readonly-notice' }));
    byokModal.appendChild(new MockElement('input', { type: 'checkbox', 'data-byok': 'enabled' }));
    byokModal.appendChild(new MockElement('select', { 'data-byok': 'provider', value: 'openai' }));
    byokModal.appendChild(new MockElement('input', { 'data-byok': 'model' }));
    byokModal.appendChild(new MockElement('div', { 'data-role': 'byok-model-chips' }));
    byokModal.appendChild(new MockElement('div', { 'data-role': 'byok-endpoint-wrap' }));
    byokModal.appendChild(new MockElement('input', { 'data-byok': 'custom_endpoint' }));
    byokModal.appendChild(new MockElement('input', { type: 'password', 'data-byok': 'api_key' }));
    byokModal.appendChild(new MockElement('input', { 'data-byok': 'daily_request_limit', value: '100' }));
    byokModal.appendChild(new MockElement('input', { 'data-byok': 'max_output_tokens', value: '3000' }));
    byokModal.appendChild(new MockElement('div', { 'data-role': 'byok-status' }));
    byokModal.appendChild(new MockElement('button', { 'data-action': 'byok-test' }));
    byokModal.appendChild(new MockElement('button', { 'data-action': 'byok-save' }));

    // MCP Modal
    const mcpModal = root.appendChild(new MockElement('div', { 'data-modal': 'mcp' }));
    mcpModal.hidden = true;
    mcpModal.appendChild(new MockElement('div', { 'data-role': 'mcp-readonly-notice' }));
    mcpModal.appendChild(new MockElement('button', { 'data-mcp-tab': 'inbound' }));
    mcpModal.appendChild(new MockElement('button', { 'data-mcp-tab': 'outbound' }));
    mcpModal.appendChild(new MockElement('div', { 'data-mcp-panel': 'inbound' }));
    mcpModal.appendChild(new MockElement('div', { 'data-mcp-panel': 'outbound' }));
    mcpModal.appendChild(new MockElement('input', { type: 'checkbox', 'data-mcp-inbound': 'server_enabled' }));
    mcpModal.appendChild(new MockElement('input', { type: 'checkbox', 'data-mcp-inbound': 'allow_draft_writes' }));
    mcpModal.appendChild(new MockElement('input', { type: 'checkbox', 'data-mcp-inbound': 'allow_agent_tools' }));
    mcpModal.appendChild(new MockElement('input', { type: 'checkbox', 'data-mcp-inbound': 'client_enabled' }));
    mcpModal.appendChild(new MockElement('button', { 'data-action': 'mcp-save-inbound' }));
    mcpModal.appendChild(new MockElement('button', { 'data-action': 'mcp-generate-token' }));
    mcpModal.appendChild(new MockElement('span', { 'data-role': 'mcp-token-status' }));
    const revealBox = mcpModal.appendChild(new MockElement('div', { 'data-role': 'mcp-token-reveal' }));
    revealBox.hidden = true;
    revealBox.appendChild(new MockElement('code', { 'data-role': 'mcp-token-value' }));
    mcpModal.appendChild(new MockElement('textarea', { 'data-role': 'mcp-http-snippet' }));
    mcpModal.appendChild(new MockElement('textarea', { 'data-role': 'mcp-stdio-snippet' }));
    mcpModal.appendChild(new MockElement('div', { 'data-role': 'mcp-server-list' }));
    mcpModal.appendChild(new MockElement('input', { 'data-mcp-server': 'id' }));
    mcpModal.appendChild(new MockElement('input', { 'data-mcp-server': 'name' }));
    mcpModal.appendChild(new MockElement('input', { 'data-mcp-server': 'url' }));
    mcpModal.appendChild(new MockElement('input', { 'data-mcp-server': 'bearer_token' }));
    mcpModal.appendChild(new MockElement('input', { 'data-mcp-server': 'allowed_tools' }));
    mcpModal.appendChild(new MockElement('input', { 'data-mcp-server': 'timeout', value: '12' }));
    mcpModal.appendChild(new MockElement('input', { type: 'checkbox', 'data-mcp-server': 'enabled' }));
    mcpModal.appendChild(new MockElement('div', { 'data-role': 'mcp-discovered-tools' }));
    mcpModal.appendChild(new MockElement('button', { 'data-action': 'mcp-test-server' }));
    mcpModal.appendChild(new MockElement('button', { 'data-action': 'mcp-save-server' }));
    mcpModal.appendChild(new MockElement('div', { 'data-role': 'mcp-status' }));

    // Classic Magento Form
    const classicWrap = new MockElement('div', { class: 'blogarticle-post-edit' });
    const form = classicWrap.appendChild(new MockElement('form', { id: 'blogarticle-post-form' }));
    const classicFields = {
        form_key: new MockElement('input', { name: 'form_key', value: 'fk-secret-123' }),
        title: new MockElement('input', { name: 'title', value: options.classicTitle || 'Initial Classic Title' }),
        author: new MockElement('input', { name: 'author', value: 'Jane Editor' }),
        url_key: new MockElement('input', { name: 'url_key', value: 'initial-classic-title' }),
        store_id: new MockElement('select', { name: 'store_id', value: '0' }),
        product_skus: new MockElement('input', { name: 'product_skus', value: 'SKU-1' }),
        excerpt: new MockElement('textarea', { name: 'excerpt', value: 'Classic summary' }),
        meta_title: new MockElement('input', { name: 'meta_title', value: 'Meta Classic' }),
        meta_description: new MockElement('textarea', { name: 'meta_description', value: 'Meta desc' }),
        featured_image: new MockElement('input', { name: 'featured_image', value: '' }),
        content: new MockElement('textarea', { name: 'content', value: '' }),
        is_active: new MockElement('select', { name: 'is_active', value: '1' })
    };
    Object.values(classicFields).forEach(f => form.appendChild(f));
    form.elements = {
        namedItem: (name) => classicFields[name] || (name === 'studio_state_json' ? hiddenState : null)
    };

    const requests = [];
    let fetchHandler = async () => ({ ok: true, status: 200, json: async () => ({ ok: true }) });

    const windowObj = {
        location: {
            href: 'https://store.example/admin/blogarticle/post/edit/post_id/42/' + (options.hash || ''),
            origin: 'https://store.example',
            hash: options.hash || ''
        },
        history: {
            replaceState(_s, _t, nextHash) {
                windowObj.location.hash = nextHash;
            }
        },
        localStorage: {
            setItem() { throw new Error('SECURITY VIOLATION: studio-app.js must NEVER write to localStorage!'); },
            getItem() { return null; }
        },
        addEventListener() {},
        fetch: async (url, init) => {
            requests.push({ url, init });
            return fetchHandler(url, init);
        }
    };

    const documentObj = {
        getElementById(id) {
            if (id === 'blogarticle-post-form') return form;
            if (id === 'forma-studio-state-json') return hiddenState;
            return null;
        },
        querySelector(sel) {
            if (sel === '.blogarticle-post-edit') return classicWrap;
            if (sel === '.blogarticle-post-edit form') return form;
            if (sel === 'button[name="revision_from_editor"]') return options.revisionButton || null;
            return null;
        },
        createElement(tag) {
            return new MockElement(tag);
        }
    };

    let initApp;
    vm.runInNewContext(appSource, {
        define: (_deps, factory) => {
            initApp = factory(Core, s => s);
        },
        window: windowObj,
        document: documentObj,
        URL,
        URLSearchParams,
        Event
    });

    const config = Object.assign({
        postId: 42,
        endpoints: {
            runAgent: 'https://store.example/admin/blogarticle/studio/runagent/',
            preview: 'https://store.example/admin/blogarticle/studio/preview/',
            configure: 'https://store.example/admin/blogarticle/studio/configure/',
            mcp: 'https://store.example/admin/blogarticle/studio/mcp/',
            productSearch: 'https://store.example/admin/blogarticle/post/productsearch/',
            mcpPublicEndpoint: 'https://store.example/blog/mcp/endpoint'
        },
        permissions: {
            canRunAgents: true,
            canConfigure: true,
            canManageMcp: true
        },
        stores: {
            2: { id: 2, code: 'en', name: 'English', label: 'English (en)' }
        },
        providers: {
            openai: { label: 'OpenAI', defaultModels: ['gpt-4.1-mini'], needsEndpoint: false },
            openai_compatible: { label: 'Custom', defaultModels: ['openai/gpt-4.1-mini'], needsEndpoint: true }
        },
        aiStatus: {
            enabled: false,
            configured: false,
            provider: 'openai',
            model: '',
            key_hint: ''
        },
        mcpStatus: {
            server_enabled: false,
            server_token_configured: false,
            server_token_hint: '',
            allow_draft_writes: false,
            allow_agent_tools: true,
            client_enabled: true,
            external_servers: []
        },
        formaCssUrls: ['https://store.example/static/blogarticle-base.css']
    }, options.config || {});

    const app = initApp(config, root);
    return {
        app,
        root,
        classicWrap,
        classicFields,
        hiddenState,
        windowObj,
        requests,
        setFetchHandler(fn) { fetchHandler = fn; }
    };
}

async function runTests() {
    // A live post must never be unpublished by Save Draft. Send the explicitly synced wireframe to review.
    {
        const review = new MockElement('button', { name: 'revision_from_editor' });
        const ctx = buildStudioFixture({ revisionButton: review });
        const form = ctx.classicWrap.querySelector('form');
        const active = form.appendChild(new MockElement('select', { name: 'is_active', value: '1' }));
        form.requestSubmit = () => assert.fail('Save Draft fell through to direct publication');
        let drafts = 0;
        review.addEventListener('click', () => drafts++);
        ctx.root.querySelector('[data-action="sync-content"]').click();
        const synced = ctx.classicFields.content.value;
        ctx.root.querySelector('[data-action="save-draft"]').click();
        assert.equal(drafts, 1);
        assert.equal(active.value, '1');
        assert.ok(synced.includes('<p>[blog-products]</p>'));
        assert.equal(ctx.classicFields.content.value, synced);
        assert.ok(JSON.parse(ctx.hiddenState.value).wireframe.blocks.length > 0);
        const denied = buildStudioFixture();
        const deniedForm = denied.classicWrap.querySelector('form');
        deniedForm.requestSubmit = form.requestSubmit;
        denied.root.querySelector('[data-action="save-draft"]').click();
        assert.match(denied.root.querySelector('[data-role="agent-status"]').textContent, /revision access/);
        const classic = deniedForm.appendChild(new MockElement('button', { name: 'save_as_draft' }));
        classic.addEventListener('click', () => drafts++);
        denied.root.querySelector('[data-action="save-draft"]').click();
        assert.equal(drafts, 2);
    }
    // 1. Deep-link hash routing (#mode=wireframe&agent=md) & Classic Form bidirectional sync
    {
        const ctx = buildStudioFixture({ hash: '#mode=wireframe&agent=md' });
        assert.equal(ctx.app.getState().ui.mode, 'wireframe');
        assert.equal(ctx.app.getState().ui.agent, 'md');
        assert.equal(ctx.app.getState().seo.title, 'Initial Classic Title', 'Hydrates from Classic Form');
        assert.equal(ctx.classicWrap.classList.contains('forma-classic-collapsed'), true);

        // Toggle to Classic Form mode and edit Classic input -> syncs back into Studio
        ctx.root.querySelector('[data-workspace-mode="classic"]').click();
        assert.equal(ctx.classicWrap.classList.contains('forma-classic-collapsed'), false);
        assert.equal(ctx.root.querySelector('[data-role="studio-body"]').hidden, true);

        ctx.classicFields.title.value = 'Edited in Classic';
        ctx.classicFields.title.dispatchEvent('input');
        assert.equal(ctx.app.getState().seo.title, 'Edited in Classic');

        // Toggle back to Studio mode and edit Studio field -> syncs into Classic Form + hidden JSON
        ctx.root.querySelector('[data-workspace-mode="studio"]').click();
        const studioTitle = ctx.root.querySelector('[data-seo="title"]');
        studioTitle.value = 'Edited in Studio';
        studioTitle.dispatchEvent('input');
        assert.equal(ctx.classicFields.title.value, 'Edited in Studio');
        assert.ok(ctx.hiddenState.value.includes('"design_preset":"forma"'));

        // Sync to Post Content writes compiled safe HTML to #content
        ctx.root.querySelector('[data-action="sync-content"]').click();
        assert.ok(ctx.classicFields.content.value.includes('<h2>Quick Answer &amp; Overview</h2>'));
        assert.ok(ctx.classicFields.content.value.includes('<p>[blog-products]</p>'));
    }

    // 2. BYOK Modal: unconfigured onboarding -> Test Connection -> Save & Encrypt (zero localStorage!)
    {
        const ctx = buildStudioFixture();

        // Unconfigured runAgent makes ZERO network requests and guides Admin to configure token
        await ctx.app.runAgent();
        assert.equal(ctx.requests.length, 0);
        assert.ok(ctx.root.querySelector('[data-role="agent-status"]').textContent.includes('API Token'));

        // Open BYOK modal and Test Connection
        ctx.app.openModal('byok');
        ctx.root.querySelector('[data-byok="enabled"]').checked = true;
        ctx.root.querySelector('[data-byok="provider"]').value = 'openai';
        ctx.root.querySelector('[data-byok="model"]').value = 'gpt-4.1-mini';
        ctx.root.querySelector('[data-byok="api_key"]').value = 'sk-test-secret-9876';

        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                ok: true,
                test: { ok: true, message: 'OpenAI connection verified', latency_ms: 145 },
                status: { enabled: true, configured: true, provider: 'openai', model: 'gpt-4.1-mini', key_hint: '••••9876' }
            })
        }));

        await ctx.app.testByok();
        assert.equal(ctx.requests.length, 1);
        assert.equal(ctx.requests[0].init.mode, 'same-origin');
        assert.equal(ctx.requests[0].init.credentials, 'same-origin');
        assert.equal(ctx.requests[0].init.cache, 'no-store');
        assert.equal(ctx.requests[0].init.body.get('mode'), 'test');
        assert.equal(ctx.requests[0].init.body.get('form_key'), 'fk-secret-123');
        assert.ok(ctx.root.querySelector('[data-role="byok-status"]').textContent.includes('145 ms'));

        // Save & Encrypt clears password input and updates pill + onboarding callout
        await ctx.app.saveByok();
        assert.equal(ctx.requests[1].init.body.get('mode'), 'save');
        assert.equal(ctx.root.querySelector('[data-byok="api_key"]').value, '', 'Password input must be cleared after save');
        assert.equal(ctx.app.getAiStatus().key_hint, '••••9876');
        assert.equal(ctx.root.querySelector('[data-role="byok-onboarding"]').hidden, true);
    }

    // 3. MCP Modal: Inbound Bearer Token Generation + Outbound Test/Discover & Save Server -> Inspector tools
    {
        const ctx = buildStudioFixture();
        ctx.app.openModal('mcp');

        // Generate bearer token
        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                ok: true,
                generated_token: 'mcp-live-token-abcdef1234567890',
                status: {
                    server_enabled: true,
                    server_token_configured: true,
                    server_token_hint: '••••7890',
                    allow_draft_writes: false,
                    allow_agent_tools: true,
                    client_enabled: true
                }
            })
        }));

        await ctx.app.generateMcpToken();
        assert.equal(ctx.requests[0].init.body.get('action'), 'generate_token');
        assert.equal(ctx.root.querySelector('[data-role="mcp-token-reveal"]').hidden, false);
        assert.equal(
            ctx.root.querySelector('[data-role="mcp-token-value"]').textContent,
            'mcp-live-token-abcdef1234567890'
        );
        assert.ok(ctx.root.querySelector('[data-role="mcp-http-snippet"]').value.includes('/blog/mcp/endpoint'));
        assert.ok(ctx.root.querySelector('[data-role="mcp-stdio-snippet"]').value.includes('blogarticle:mcp:serve'));

        // Outbound Test & Discover Tools populates checkboxes & updates allowed_tools
        ctx.root.querySelector('[data-mcp-server="name"]').value = 'Brand Wiki';
        ctx.root.querySelector('[data-mcp-server="url"]').value = 'https://mcp.brand.example/rpc';
        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                ok: true,
                result: {
                    ok: true,
                    latency_ms: 88,
                    tools: [
                        { name: 'search_brand_docs', description: 'Search brand voice rules' },
                        { name: 'get_material_specs', description: 'Lookup verified specs' }
                    ]
                }
            })
        }));

        await ctx.app.testMcpServer();
        assert.equal(ctx.requests[1].init.body.get('action'), 'test_server');
        const discovered = ctx.root.querySelectorAll('[data-discovered-tool]');
        assert.equal(discovered.length, 2);
        discovered[0].checked = true;
        discovered[0].dispatchEvent('change');
        assert.equal(ctx.root.querySelector('[data-mcp-server="allowed_tools"]').value, 'search_brand_docs');

        // Save External Server -> Inspector MCP tool checkbox appears
        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                ok: true,
                server: {
                    id: 'brand-wiki',
                    name: 'Brand Wiki',
                    url: 'https://mcp.brand.example/rpc',
                    enabled: true,
                    has_token: false,
                    token_hint: '',
                    allowed_tools: ['search_brand_docs'],
                    timeout: 12
                },
                servers: [{
                    id: 'brand-wiki',
                    name: 'Brand Wiki',
                    url: 'https://mcp.brand.example/rpc',
                    enabled: true,
                    has_token: false,
                    token_hint: '',
                    allowed_tools: ['search_brand_docs'],
                    timeout: 12
                }]
            })
        }));

        await ctx.app.saveMcpServer();
        assert.equal(ctx.requests[2].init.body.get('action'), 'save_server');
        const inspectorTools = ctx.root.querySelectorAll('[data-mcp-tool-server]');
        assert.equal(inspectorTools.length, 1);
        assert.equal(inspectorTools[0].getAttribute('data-mcp-tool-name'), 'search_brand_docs');
    }

    // 4. 4-Agent Run (MD -> merchandiser) + Review Diff + Apply + Undo + Design Preview Preset
    {
        const ctx = buildStudioFixture({
            hash: '#mode=wireframe&agent=md',
            config: {
                aiStatus: {
                    enabled: true,
                    configured: true,
                    provider: 'anthropic',
                    model: 'claude-sonnet-4-5',
                    key_hint: '••••4321'
                },
                mcpStatus: {
                    server_enabled: false,
                    server_token_configured: false,
                    server_token_hint: '',
                    allow_draft_writes: false,
                    allow_agent_tools: true,
                    client_enabled: true,
                    external_servers: [{
                        id: 'pim',
                        name: 'PIM',
                        url: 'https://pim.example/mcp',
                        enabled: true,
                        has_token: true,
                        token_hint: '••••1111',
                        allowed_tools: ['lookup_specs'],
                        timeout: 12
                    }]
                }
            }
        });

        // Select MCP tool checkbox in Inspector
        const mcpChk = ctx.root.querySelector('[data-mcp-tool-server="pim"]');
        assert.ok(mcpChk);
        mcpChk.checked = true;

        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                ok: true,
                agent: 'merchandiser',
                stage: 'wireframe',
                action: 'audit_catalog_claims',
                summary: 'Updated linked SKUs to active catalog products.',
                warnings: ['Verify guest pricing before publishing.'],
                patch: {
                    product_skus: ['SKU-NEW-1', 'SKU-NEW-2'],
                    design_preset: 'warm-linen'
                },
                usage: { input_tokens: 420, output_tokens: 180, model: 'claude-sonnet-4-5', latency_ms: 910 }
            })
        }));

        await ctx.app.runAgent({ action: 'audit_catalog_claims' });
        assert.equal(ctx.requests.length, 1);
        const sent = ctx.requests[0].init.body;
        assert.equal(sent.get('agent'), 'merchandiser', 'Maps UI md -> backend merchandiser');
        assert.equal(sent.get('confirm'), '1');
        assert.equal(sent.get('store_id'), '2', 'Falls back from store 0 to active store 2');
        assert.ok(sent.get('mcp_requests').includes('lookup_specs'));

        // Review card shown; state NOT mutated yet
        assert.equal(ctx.root.querySelector('[data-role="review-card"]').hidden, false);
        assert.ok(ctx.root.querySelector('[data-role="review-usage"]').textContent.includes('420 / 180 tokens'));
        assert.equal(ctx.classicFields.product_skus.value, 'SKU-1', 'Must not mutate before Apply');

        // Apply Changes -> mutates state & Classic form, enables Undo
        ctx.app.applyPendingPatch();
        assert.equal(ctx.classicFields.product_skus.value, 'SKU-NEW-1, SKU-NEW-2');
        assert.equal(ctx.app.getState().design.preset, 'warm-linen');
        assert.equal(ctx.root.querySelector('[data-action="undo-patch"]').hidden, false);

        // Switch to Design stage -> iframe srcdoc contains warm-linen theme & Forma CSS
        ctx.app.setStage('design');
        ctx.app.setBreakpoint('mobile');
        const iframe = ctx.root.querySelector('[data-role="preview-frame"]');
        const srcdoc = iframe.getAttribute('srcdoc');
        assert.ok(srcdoc.includes('data-blog-theme="warm-linen"'));
        assert.ok(srcdoc.includes('blogarticle-base.css'));
        assert.equal(ctx.root.querySelector('[data-role="preview-shell"]').getAttribute('data-breakpoint'), 'mobile');
        assert.equal(ctx.windowObj.location.hash, '#mode=design&breakpoint=mobile&agent=md');

        // Undo restores exact pre-patch SKUs and preset
        ctx.app.undoLastApply();
        assert.equal(ctx.classicFields.product_skus.value, 'SKU-1');
        assert.equal(ctx.app.getState().design.preset, 'forma');
    }

    // 5. Read-only permissions hide BYOK mutations & Live SKU Picker + Server Preview
    {
        const ctx = buildStudioFixture({
            config: {
                permissions: { canRunAgents: true, canConfigure: false, canManageMcp: false }
            }
        });
        ctx.app.openModal('byok');
        assert.equal(ctx.root.querySelector('[data-role="byok-readonly-notice"]').hidden, false);
        assert.equal(ctx.root.querySelector('[data-action="byok-save"]').hidden, true);
        assert.equal(ctx.root.querySelector('[data-byok="api_key"]').disabled, true);
        await ctx.app.saveByok();
        assert.equal(ctx.requests.length, 0, 'Read-only user must not POST configure');

        // Live SKU picker search & toggle
        ctx.root.querySelector('[data-role="sku-search-input"]').value = 'kettle';
        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                items: [{ name: '<script>Kettle</script>', sku: '00999', token: 'sku:00999', enabled: true }]
            })
        }));
        ctx.root.querySelector('[data-action="sku-search"]').click();
        await new Promise(setImmediate);
        const skuBtn = ctx.root.querySelector('[data-role="sku-results"]').children[0].children[0];
        assert.equal(skuBtn.textContent, 'Add · <script>Kettle</script> (00999)');
        skuBtn.click();
        assert.equal(ctx.classicFields.product_skus.value, 'SKU-1, sku:00999');

        // Server Preview fetches live Magento catalog prices into sandboxed srcdoc
        ctx.setFetchHandler(async () => ({
            ok: true,
            status: 200,
            json: async () => ({
                ok: true,
                products: [{ name: 'Gooseneck Kettle', sku: '00999', price: 89.5, currency: 'USD' }]
            })
        }));
        await ctx.app.refreshPreview(true);
        const srcdoc = ctx.root.querySelector('[data-role="preview-frame"]').getAttribute('srcdoc');
        assert.ok(srcdoc.includes('Gooseneck Kettle'));
        assert.ok(srcdoc.includes('USD 89.50'));
    }

    console.log('Studio app tests passed: deep-link hash, Classic sync, BYOK (no localStorage), MCP token/discover, 4-agent apply/undo, SKU picker, and Forma preview.');
}

runTests().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
