define(['ThirdParty_BlogArticle/js/studio/studio-core', 'mage/translate', 'ThirdParty_BlogArticle/js/studio/library'], function (Core, $t, Library) {
    'use strict';

    var AGENT_DESCRIPTIONS = {
        strategist: {
            name: 'Strategist (전략사)',
            desc: 'Structures editorial briefs, GEO/AEO answerability, H2/H3 sitemaps, SEO metadata, and verified internal links.'
        },
        md: {
            name: 'MD · Merchandiser',
            desc: 'Audits product claims against live Magento catalog snapshots, curates SKUs, places [blog-products], and plans Day-2 refreshes.'
        },
        copywriter: {
            name: 'Copywriter (카피라이터)',
            desc: 'Drafts structured wireframe blocks, rewrites targeted sections, writes ≤200-char excerpts, and translates copy cleanly.'
        },
        designer: {
            name: 'Designer (디자이너)',
            desc: 'Audits Forma typography rhythm and mobile readability, and recommends accessible Forma theme presets.'
        }
    };

    var CLASSIC_SEO_FIELDS = [
        'title',
        'author',
        'url_key',
        'product_skus',
        'excerpt',
        'meta_title',
        'meta_description',
        'featured_image'
    ];

    function sameOriginUrl(rawUrl) {
        if (!rawUrl || typeof rawUrl !== 'string') {
            return null;
        }
        try {
            var parsed = new URL(rawUrl, window.location.href);
            if (window.location && window.location.origin && parsed.origin !== window.location.origin) {
                return null;
            }
            return parsed;
        } catch (e) {
            return null;
        }
    }

    function createEl(tag, attrs, text) {
        var el = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (key) {
                var val = attrs[key];
                if (val === null || val === undefined || val === false) {
                    return;
                }
                if (key === 'className') {
                    el.className = val;
                } else if (key === 'value') {
                    el.value = String(val);
                } else if (key === 'checked') {
                    el.checked = Boolean(val);
                } else if (key === 'disabled') {
                    el.disabled = Boolean(val);
                } else if (key === 'hidden') {
                    el.hidden = Boolean(val);
                } else {
                    el.setAttribute(key, String(val));
                }
            });
        }
        if (text !== undefined && text !== null) {
            el.textContent = String(text);
        }
        return el;
    }

    function clearNode(node) {
        if (!node) {
            return;
        }
        node.textContent = '';
    }

    function copyText(text) {
        if (typeof navigator !== 'undefined' && navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text).catch(function () { return false; });
        }
        return Promise.resolve(false);
    }

    return function (config, root) {
        if (!root) {
            return null;
        }

        var cfg = config && typeof config === 'object' ? config : {};
        var endpoints = cfg.endpoints || {};
        var permissions = cfg.permissions || {};
        var providersMeta = cfg.providers || {};
        var storesMap = cfg.stores || {};
        var formaCssUrls = Array.isArray(cfg.formaCssUrls) ? cfg.formaCssUrls : [];
        var presetsList = Array.isArray(cfg.presets) && cfg.presets.length
            ? cfg.presets
            : Core.DEFAULT_PRESETS;

        var aiStatus = Object.assign({
            enabled: false,
            configured: false,
            provider: 'openai',
            model: '',
            custom_endpoint: '',
            key_hint: '',
            daily_request_limit: 100,
            max_output_tokens: 3000
        }, cfg.aiStatus || {});

        var mcpStatus = Object.assign({
            server_enabled: false,
            server_token_configured: false,
            server_token_hint: '',
            allow_draft_writes: false,
            allow_agent_tools: true,
            client_enabled: false,
            external_servers: []
        }, cfg.mcpStatus || {});
        if (!Array.isArray(mcpStatus.external_servers)) {
            mcpStatus.external_servers = [];
        }

        var form = document.getElementById('blogarticle-post-form')
            || document.querySelector('.blogarticle-post-edit form');
        var classicWrap = document.querySelector('.blogarticle-post-edit');
        var stateHiddenInput = root.querySelector('#forma-studio-state-json')
            || document.getElementById('forma-studio-state-json');

        var state = Core.normalizeState(cfg.initialState || {});
        var undoStack = [];
        var pendingAgentResponse = null;
        var lastActionId = '';
        var workspaceMode = 'studio';
        var isSyncing = false;
        var skuSearchSeq = 0;
        var previewCatalogItems = [];
        var revealedMcpToken = '';

        function q(selector) {
            return root.querySelector(selector);
        }

        function qAll(selector) {
            return Array.prototype.slice.call(root.querySelectorAll(selector));
        }

        function getFormField(name) {
            if (!form) {
                return null;
            }
            if (form.elements && typeof form.elements.namedItem === 'function') {
                return form.elements.namedItem(name);
            }
            if (form.elements && form.elements[name]) {
                return form.elements[name];
            }
            return form.querySelector('[name="' + name + '"]');
        }

        function getFormKey() {
            var fk = getFormField('form_key');
            if (fk && fk.value) {
                return fk.value;
            }
            if (typeof window.FORM_KEY === 'string') {
                return window.FORM_KEY;
            }
            return '';
        }

        function readEditorContent() {
            var editor = (window.tinymce && window.tinymce.get && window.tinymce.get('content'))
                || (window.tinyMCE && window.tinyMCE.get && window.tinyMCE.get('content'));
            if (editor && typeof editor.getContent === 'function' && (!editor.isHidden || !editor.isHidden())) {
                return editor.getContent();
            }
            var contentField = getFormField('content');
            return contentField ? String(contentField.value || '') : '';
        }

        function writeEditorContent(html) {
            var contentField = getFormField('content');
            if (contentField) {
                contentField.value = html;
                contentField.dispatchEvent(new Event('input', { bubbles: true }));
                contentField.dispatchEvent(new Event('change', { bubbles: true }));
            }
            var editor = (window.tinymce && window.tinymce.get && window.tinymce.get('content'))
                || (window.tinyMCE && window.tinyMCE.get && window.tinyMCE.get('content'));
            if (editor && typeof editor.setContent === 'function') {
                editor.setContent(html);
            }
        }

        function resolveActiveStoreId() {
            if (state.store_id && Number(state.store_id) > 0) {
                return Number(state.store_id);
            }
            var storeKeys = Object.keys(storesMap);
            for (var i = 0; i < storeKeys.length; i++) {
                var numeric = parseInt(storeKeys[i], 10);
                if (!isNaN(numeric) && numeric > 0) {
                    return numeric;
                }
            }
            return 1;
        }

        function persistHiddenStudioState() {
            var payload = JSON.stringify(Core.serializeStateForSave(state));
            if (stateHiddenInput) {
                stateHiddenInput.value = payload;
            }
            // Mirror if classic form holds its own studio_state_json element
            var formStudioField = getFormField('studio_state_json');
            if (formStudioField && formStudioField !== stateHiddenInput) {
                formStudioField.value = payload;
            }
        }

        function syncFromForm() {
            if (!form || isSyncing) {
                return;
            }
            isSyncing = true;
            try {
                CLASSIC_SEO_FIELDS.forEach(function (fieldName) {
                    var el = getFormField(fieldName);
                    if (el && typeof el.value === 'string') {
                        state.seo[fieldName] = el.value;
                    }
                });
                var storeEl = getFormField('store_id');
                if (storeEl && storeEl.value !== undefined) {
                    var parsedStore = parseInt(storeEl.value, 10);
                    if (!isNaN(parsedStore) && parsedStore >= 0) {
                        state.store_id = parsedStore;
                    }
                }
            } finally {
                isSyncing = false;
            }
            persistHiddenStudioState();
        }

        function syncToForm(options) {
            var opts = options || {};
            persistHiddenStudioState();
            if (!form || isSyncing) {
                return;
            }
            isSyncing = true;
            try {
                CLASSIC_SEO_FIELDS.forEach(function (fieldName) {
                    var el = getFormField(fieldName);
                    if (el && el.value !== state.seo[fieldName]) {
                        el.value = state.seo[fieldName];
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                        el.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
                var storeEl = getFormField('store_id');
                if (storeEl && String(storeEl.value) !== String(state.store_id)) {
                    storeEl.value = String(state.store_id);
                    storeEl.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (opts.syncContent) {
                    writeEditorContent(Core.compileWireframeHtml(state.blocks));
                }
            } finally {
                isSyncing = false;
            }
        }

        function updateHash() {
            var nextHash = Core.serializeHash({
                mode: state.ui.mode,
                breakpoint: state.ui.breakpoint,
                agent: state.ui.agent
            });
            if (window.location && window.location.hash !== nextHash) {
                if (window.history && typeof window.history.replaceState === 'function') {
                    try {
                        window.history.replaceState(null, '', nextHash);
                        return;
                    } catch (e) {
                        // Fall back to direct hash assignment.
                    }
                }
                window.location.hash = nextHash;
            }
        }

        function applyHash(hashString) {
            var parsed = Core.parseHash(hashString);
            var changed = false;
            if (parsed.mode && parsed.mode !== state.ui.mode) {
                state.ui.mode = parsed.mode;
                changed = true;
            }
            if (parsed.breakpoint && parsed.breakpoint !== state.ui.breakpoint) {
                state.ui.breakpoint = parsed.breakpoint;
                changed = true;
            }
            if (parsed.agent && parsed.agent !== state.ui.agent) {
                state.ui.agent = parsed.agent;
                changed = true;
            }
            return changed;
        }

        function setWorkspaceMode(mode) {
            workspaceMode = mode === 'classic' ? 'classic' : 'studio';
            var studioBody = q('[data-role="studio-body"]');
            if (studioBody) {
                studioBody.hidden = workspaceMode !== 'studio';
            }
            if (classicWrap && classicWrap.classList) {
                if (workspaceMode === 'studio') {
                    classicWrap.classList.add('forma-classic-collapsed');
                } else {
                    classicWrap.classList.remove('forma-classic-collapsed');
                }
            }
            qAll('[data-workspace-mode]').forEach(function (btn) {
                var active = btn.getAttribute('data-workspace-mode') === workspaceMode;
                btn.setAttribute('aria-pressed', String(active));
            });
            if (workspaceMode === 'studio') {
                syncFromForm();
                renderAll();
            } else {
                syncToForm();
            }
        }

        function setStage(stage, skipHash) {
            if (Core.STAGES.indexOf(stage) < 0) {
                return;
            }
            state.ui.mode = stage;
            qAll('[data-stage-tab]').forEach(function (tab) {
                var isSelected = tab.getAttribute('data-stage-tab') === stage;
                tab.setAttribute('aria-selected', String(isSelected));
            });
            qAll('[data-stage-panel]').forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-stage-panel') !== stage;
            });
            qAll('[data-rail]').forEach(function (btn) {
                var r = btn.getAttribute('data-rail');
                var pressed = (r === 'blocks' && (stage === 'sitemap' || stage === 'wireframe'))
                    || (r === 'catalog' && stage === 'brief')
                    || (r === 'agents' && stage === 'design');
                btn.setAttribute('aria-pressed', String(pressed));
            });
            if (!skipHash) {
                updateHash();
            }
            if (stage === 'design') {
                renderDesignPreview(false);
            }
            persistHiddenStudioState();
        }

        function setAgent(agentId, skipHash) {
            var normalized = agentId === 'merchandiser' ? 'md' : agentId;
            if (Core.AGENTS.indexOf(normalized) < 0) {
                return;
            }
            state.ui.agent = normalized;
            qAll('[data-agent-tab]').forEach(function (tab) {
                var isSelected = tab.getAttribute('data-agent-tab') === normalized;
                tab.setAttribute('aria-selected', String(isSelected));
            });
            renderInspectorHeader();
            if (!skipHash) {
                updateHash();
            }
        }

        function setBreakpoint(bp, skipHash) {
            if (Core.BREAKPOINTS.indexOf(bp) < 0) {
                return;
            }
            state.ui.breakpoint = bp;
            var shell = q('[data-role="preview-shell"]');
            if (shell) {
                shell.setAttribute('data-breakpoint', bp);
            }
            qAll('[data-breakpoint-btn]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', String(btn.getAttribute('data-breakpoint-btn') === bp));
            });
            if (!skipHash) {
                updateHash();
            }
        }

        function renderTopBarStatus() {
            var topTitle = q('[data-role="topbar-title"]');
            if (topTitle) {
                topTitle.textContent = (state.seo.title && state.seo.title.trim()) || $t('Untitled Post');
            }

            var byokPill = q('[data-role="byok-pill"]');
            var byokLabel = q('[data-role="byok-pill-label"]');
            var byokOnboarding = q('[data-role="byok-onboarding"]');
            var isAiReady = Boolean(aiStatus.enabled && aiStatus.configured);
            if (byokPill && byokLabel) {
                byokPill.className = 'forma-pill-btn ' + (isAiReady ? 'forma-pill-btn--ok' : 'forma-pill-btn--warn');
                if (isAiReady) {
                    byokLabel.textContent = '⚙ ' + aiStatus.provider + ' · ' + (aiStatus.model || 'ready');
                } else if (aiStatus.configured) {
                    byokLabel.textContent = '⚙ ' + $t('API Token Paused');
                } else {
                    byokLabel.textContent = '⚙ ' + $t('Setup API Key');
                }
            }
            if (byokOnboarding) {
                byokOnboarding.hidden = isAiReady;
            }

            var mcpPill = q('[data-role="mcp-pill"]');
            var mcpLabel = q('[data-role="mcp-pill-label"]');
            var enabledServers = mcpStatus.external_servers.filter(function (s) { return s && s.enabled; }).length;
            var inboundReady = Boolean(mcpStatus.server_enabled && mcpStatus.server_token_configured);
            if (mcpPill && mcpLabel) {
                mcpPill.className = 'forma-pill-btn ' + ((inboundReady || enabledServers > 0) ? 'forma-pill-btn--ok' : '');
                mcpLabel.textContent = '⚡ MCP · '
                    + (inboundReady ? $t('Inbound On') : $t('Inbound Off'))
                    + ' · ' + enabledServers + ' ' + $t('ext');
            }
        }

        function renderBriefStage() {
            qAll('[data-seo]').forEach(function (input) {
                var key = input.getAttribute('data-seo');
                if (key && state.seo[key] !== undefined && input.value !== state.seo[key]) {
                    input.value = state.seo[key];
                }
            });
            qAll('[data-brief]').forEach(function (input) {
                var key = input.getAttribute('data-brief');
                if (key && state.brief[key] !== undefined && input.value !== state.brief[key]) {
                    input.value = state.brief[key];
                }
            });
            var storeSelect = q('[data-field="store_id"]');
            if (storeSelect && String(storeSelect.value) !== String(state.store_id)) {
                storeSelect.value = String(state.store_id);
            }
            var langSelect = q('[data-field="language"]');
            if (langSelect && langSelect.value !== state.language) {
                langSelect.value = state.language;
            }

            // Render SKU chips
            var chipsWrap = q('[data-role="sku-chips"]');
            if (chipsWrap) {
                clearNode(chipsWrap);
                Core.parseSkuTokens(state.seo.product_skus).forEach(function (token) {
                    var chip = createEl('span', { className: 'forma-chip' });
                    chip.appendChild(createEl('span', null, token));
                    var removeBtn = createEl('button', {
                        type: 'button',
                        'aria-label': $t('Remove') + ' ' + token
                    }, '×');
                    removeBtn.addEventListener('click', function () {
                        state.seo.product_skus = Core.toggleSkuToken(state.seo.product_skus, token);
                        syncToForm();
                        renderBriefStage();
                        if (state.ui.mode === 'design') {
                            renderDesignPreview(false);
                        }
                    });
                    chip.appendChild(removeBtn);
                    chipsWrap.appendChild(chip);
                });
            }

            // Completeness meter + follow-up questions
            var scored = Core.scoreBrief(state.brief, state.seo);
            var effectiveScore = state.brief.completeness_score > 0 ? state.brief.completeness_score : scored.score;
            var fill = q('[data-role="completeness-fill"]');
            var label = q('[data-role="completeness-label"]');
            if (fill) {
                fill.style.width = effectiveScore + '%';
            }
            if (label) {
                label.textContent = effectiveScore + ' / 100';
            }
            var qList = q('[data-role="follow-up-questions"]');
            if (qList) {
                clearNode(qList);
                var questions = state.brief.follow_up_questions.length
                    ? state.brief.follow_up_questions
                    : scored.suggestedQuestions;
                questions.forEach(function (question) {
                    qList.appendChild(createEl('li', null, question));
                });
            }
        }

        function renderSitemapStage() {
            var list = q('[data-role="sitemap-list"]');
            if (!list) {
                return;
            }
            clearNode(list);
            state.blocks.forEach(function (block, idx) {
                var classes = ['forma-node'];
                if (block.level === 3) {
                    classes.push('forma-node--h3');
                }
                if (block.type === 'product_cards_slot') {
                    classes.push('forma-node--slot');
                }
                if (block.id === state.ui.selectedBlockId) {
                    classes.push('forma-node--selected');
                }
                var node = createEl('div', {
                    className: classes.join(' '),
                    'data-block-id': block.id
                });

                var head = createEl('div', { className: 'forma-node__head' });
                var meta = createEl('div', { className: 'forma-node__meta' });
                meta.appendChild(createEl('span', { className: 'forma-tag' }, 'H' + block.level));
                meta.appendChild(createEl('span', {
                    className: 'forma-tag' + (block.type === 'product_cards_slot' ? ' forma-tag--slot' : '')
                }, Core.BLOCK_TYPE_LABELS[block.type] || block.type));
                head.appendChild(meta);

                var controls = createEl('div', { className: 'forma-node__controls' });
                var levelBtn = createEl('button', { type: 'button', className: 'forma-btn forma-btn--sm' },
                    block.level === 3 ? 'H2' : 'H3');
                levelBtn.addEventListener('click', function () {
                    state = Core.updateBlock(state, block.id, { level: block.level === 3 ? 2 : 3 });
                    onBlocksMutated();
                });

                var upBtn = createEl('button', {
                    type: 'button',
                    className: 'forma-btn forma-btn--sm',
                    disabled: idx === 0,
                    'data-action': 'move-up'
                }, '↑');
                upBtn.addEventListener('click', function () {
                    state = Core.moveBlock(state, block.id, 'up');
                    onBlocksMutated();
                });

                var downBtn = createEl('button', {
                    type: 'button',
                    className: 'forma-btn forma-btn--sm',
                    disabled: idx === state.blocks.length - 1,
                    'data-action': 'move-down'
                }, '↓');
                downBtn.addEventListener('click', function () {
                    state = Core.moveBlock(state, block.id, 'down');
                    onBlocksMutated();
                });

                var delBtn = createEl('button', {
                    type: 'button',
                    className: 'forma-btn forma-btn--sm forma-btn--danger',
                    'data-action': 'delete-block'
                }, $t('Delete'));
                delBtn.addEventListener('click', function () {
                    state = Core.removeBlock(state, block.id);
                    onBlocksMutated();
                });

                controls.appendChild(levelBtn);
                controls.appendChild(upBtn);
                controls.appendChild(downBtn);
                controls.appendChild(delBtn);
                head.appendChild(controls);
                node.appendChild(head);

                var grid = createEl('div', { className: 'forma-grid-2' });
                var headingField = createEl('div', { className: 'forma-field' });
                headingField.appendChild(createEl('label', null, $t('Section Heading')));
                var headingInput = createEl('input', {
                    type: 'text',
                    maxlength: '255',
                    value: block.heading
                });
                headingInput.addEventListener('input', function () {
                    state = Core.updateBlock(state, block.id, { heading: headingInput.value });
                    persistHiddenStudioState();
                    renderWireframeStats();
                });
                headingField.appendChild(headingInput);

                var typeField = createEl('div', { className: 'forma-field' });
                typeField.appendChild(createEl('label', null, $t('Block Type')));
                var typeSelect = createEl('select');
                Core.BLOCK_TYPES.forEach(function (tKey) {
                    var opt = createEl('option', { value: tKey }, Core.BLOCK_TYPE_LABELS[tKey] || tKey);
                    if (tKey === block.type) {
                        opt.selected = true;
                    }
                    typeSelect.appendChild(opt);
                });
                typeSelect.addEventListener('change', function () {
                    state = Core.updateBlock(state, block.id, { type: typeSelect.value });
                    onBlocksMutated();
                });
                typeField.appendChild(typeSelect);

                grid.appendChild(headingField);
                grid.appendChild(typeField);
                node.appendChild(grid);

                var sumField = createEl('div', { className: 'forma-field', style: 'margin-top:8px;' });
                sumField.appendChild(createEl('label', null, $t('Section Goal / Summary')));
                var sumInput = createEl('input', {
                    type: 'text',
                    maxlength: '600',
                    value: block.summary
                });
                sumInput.addEventListener('input', function () {
                    state = Core.updateBlock(state, block.id, { summary: sumInput.value });
                    persistHiddenStudioState();
                });
                sumField.appendChild(sumInput);
                node.appendChild(sumField);

                var skuField = createEl('div', { className: 'forma-field', style: 'margin-top:8px;' });
                skuField.appendChild(createEl('label', null, $t('Bound SKUs (optional)')));
                var skuInput = createEl('input', {
                    type: 'text',
                    value: block.skus.join(', '),
                    placeholder: 'SKU-001, SKU-002'
                });
                skuInput.addEventListener('input', function () {
                    state = Core.updateBlock(state, block.id, { skus: skuInput.value });
                    persistHiddenStudioState();
                });
                skuField.appendChild(skuInput);
                node.appendChild(skuField);

                node.addEventListener('click', function () {
                    state.ui.selectedBlockId = block.id;
                });

                list.appendChild(node);
            });
        }

        function renderWireframeStats() {
            var statsBar = q('[data-role="wireframe-stats"]');
            if (!statsBar) {
                return;
            }
            var compiled = Core.compileWireframeHtml(state.blocks);
            var stats = Core.computeContentStats(compiled, state.blocks);
            clearNode(statsBar);

            var items = [
                stats.bytes + ' ' + $t('bytes'),
                stats.headings + ' ' + $t('headings'),
                stats.blockCount + ' ' + $t('blocks'),
                stats.hasProductSlot ? '[blog-products] ✓' : '[blog-products] (below article)'
            ];
            items.forEach(function (labelText) {
                statsBar.appendChild(createEl('span', null, labelText));
            });
        }

        function renderWireframeStage() {
            renderWireframeStats();
            var list = q('[data-role="wireframe-list"]');
            if (!list) {
                return;
            }
            clearNode(list);

            state.blocks.forEach(function (block, idx) {
                var card = createEl('article', {
                    className: 'forma-block-card'
                        + (block.id === state.ui.selectedBlockId ? ' forma-block-card--selected' : ''),
                    'data-wireframe-block': block.id
                });

                var top = createEl('div', { className: 'forma-block-card__top' });
                var left = createEl('div', { className: 'forma-node__meta' });
                left.appendChild(createEl('span', { className: 'forma-tag' }, '#' + (idx + 1) + ' · H' + block.level));
                left.appendChild(createEl('span', {
                    className: 'forma-tag' + (block.type === 'product_cards_slot' ? ' forma-tag--slot' : '')
                }, Core.BLOCK_TYPE_LABELS[block.type] || block.type));
                top.appendChild(left);

                var right = createEl('div', { className: 'forma-node__controls' });
                var upBtn = createEl('button', {
                    type: 'button',
                    className: 'forma-btn forma-btn--sm',
                    disabled: idx === 0
                }, '↑');
                upBtn.addEventListener('click', function () {
                    state = Core.moveBlock(state, block.id, 'up');
                    onBlocksMutated();
                });
                var downBtn = createEl('button', {
                    type: 'button',
                    className: 'forma-btn forma-btn--sm',
                    disabled: idx === state.blocks.length - 1
                }, '↓');
                downBtn.addEventListener('click', function () {
                    state = Core.moveBlock(state, block.id, 'down');
                    onBlocksMutated();
                });
                var delBtn = createEl('button', {
                    type: 'button',
                    className: 'forma-btn forma-btn--sm forma-btn--danger'
                }, $t('Remove'));
                delBtn.addEventListener('click', function () {
                    state = Core.removeBlock(state, block.id);
                    onBlocksMutated();
                });
                right.appendChild(upBtn);
                right.appendChild(downBtn);
                right.appendChild(delBtn);
                top.appendChild(right);
                card.appendChild(top);

                var headField = createEl('div', { className: 'forma-field' });
                headField.appendChild(createEl('label', null, $t('Heading')));
                var headInput = createEl('input', {
                    type: 'text',
                    maxlength: '255',
                    value: block.heading
                });
                headInput.addEventListener('focus', function () {
                    selectBlock(block.id);
                });
                headInput.addEventListener('input', function () {
                    state = Core.updateBlock(state, block.id, { heading: headInput.value });
                    persistHiddenStudioState();
                    renderWireframeStats();
                });
                headField.appendChild(headInput);
                card.appendChild(headField);

                if (block.type === 'product_cards_slot') {
                    card.appendChild(createEl('div', { className: 'forma-slot-banner' },
                        $t('Inline [blog-products] slot — live Magento product cards render at this exact position.')));
                } else {
                    var bodyField = createEl('div', { className: 'forma-field' });
                    bodyField.appendChild(createEl('label', null, $t('Section Copy (plain text; bullets with "- ", quotes with "> ")')));
                    var bodyTextarea = createEl('textarea', { rows: '5' });
                    bodyTextarea.value = block.body;
                    bodyTextarea.addEventListener('focus', function () {
                        selectBlock(block.id);
                    });
                    bodyTextarea.addEventListener('input', function () {
                        state = Core.updateBlock(state, block.id, { body: bodyTextarea.value });
                        persistHiddenStudioState();
                        renderWireframeStats();
                    });
                    bodyField.appendChild(bodyTextarea);
                    card.appendChild(bodyField);
                }

                // Per-block quick agent ask buttons
                var agentBar = createEl('div', { className: 'forma-block-card__agents' });
                [
                    { agent: 'copywriter', action: 'rewrite_section', label: $t('Ask Copywriter') },
                    { agent: 'md', action: 'audit_catalog_claims', label: $t('Ask MD') },
                    { agent: 'designer', action: 'optimize_layout', label: $t('Ask Designer') }
                ].forEach(function (item) {
                    var btn = createEl('button', {
                        type: 'button',
                        className: 'forma-btn forma-btn--sm'
                    }, item.label);
                    btn.addEventListener('click', function () {
                        selectBlock(block.id);
                        setAgent(item.agent);
                        var inst = q('[data-role="agent-instruction"]');
                        var promptText = 'Focus on block "' + (block.heading || block.id) + '" (' + block.id + ').';
                        if (inst) {
                            inst.value = promptText;
                        }
                        if (aiStatus.enabled && aiStatus.configured && permissions.canRunAgents) {
                            runAgent({ action: item.action, instruction: promptText });
                        } else {
                            setAgentStatus($t('Configure your BYOK API Token (⚙ API Token) to run this agent.'));
                        }
                    });
                    agentBar.appendChild(btn);
                });
                card.appendChild(agentBar);

                list.appendChild(card);
            });
        }

        function selectBlock(blockId) {
            state.ui.selectedBlockId = blockId;
            qAll('[data-wireframe-block]').forEach(function (el) {
                if (el.getAttribute('data-wireframe-block') === blockId) {
                    el.classList.add('forma-block-card--selected');
                } else {
                    el.classList.remove('forma-block-card--selected');
                }
            });
        }

        function onBlocksMutated() {
            persistHiddenStudioState();
            renderSitemapStage();
            renderWireframeStage();
            if (state.ui.mode === 'design') {
                renderDesignPreview(false);
            }
        }

        function renderPresetStrip() {
            var strip = q('[data-role="preset-strip"]');
            if (!strip) {
                return;
            }
            clearNode(strip);
            presetsList.forEach(function (preset) {
                var id = Core.normalizePresetId(preset.id || preset.theme || '');
                var label = preset.label || id;
                var btn = createEl('button', {
                    type: 'button',
                    className: 'forma-preset-btn',
                    'data-preset-id': id,
                    'aria-pressed': String(state.design.preset === id),
                    title: preset.description || label
                }, label);
                btn.addEventListener('click', function () {
                    state.design.preset = id;
                    persistHiddenStudioState();
                    renderPresetStrip();
                    renderDesignPreview(false);
                });
                strip.appendChild(btn);
            });

            var tocChk = q('[data-design="show_toc"]');
            if (tocChk) {
                tocChk.checked = Boolean(state.design.show_toc);
            }
            var readChk = q('[data-design="reading_mode"]');
            if (readChk) {
                readChk.checked = Boolean(state.design.reading_mode);
            }
        }

        function updateIframeSrcdoc(catalogItems) {
            var frame = q('[data-role="preview-frame"]');
            if (!frame) {
                return;
            }
            var srcdoc = Core.buildPreviewSrcdoc(state, {
                formaCssUrls: formaCssUrls,
                catalogItems: catalogItems || previewCatalogItems
            });
            frame.setAttribute('srcdoc', srcdoc);
        }

        function renderDesignPreview(fetchServer) {
            renderPresetStrip();
            setBreakpoint(state.ui.breakpoint, true);
            updateIframeSrcdoc(previewCatalogItems);

            if (!fetchServer || !endpoints.preview || !window.fetch) {
                return Promise.resolve();
            }
            var url = sameOriginUrl(endpoints.preview);
            if (!url) {
                return Promise.resolve();
            }
            var savedShape = Core.serializeStateForSave(state);
            var body = new URLSearchParams({
                form_key: getFormKey(),
                store_id: String(resolveActiveStoreId()),
                title: state.seo.title,
                author: state.seo.author,
                excerpt: state.seo.excerpt,
                product_skus: state.seo.product_skus,
                design_preset: state.design.preset,
                design_tokens: JSON.stringify(state.design.tokens || {}),
                wireframe: JSON.stringify(savedShape.wireframe),
                html: Core.compileWireframeHtml(state.blocks)
            });

            return window.fetch(url.href, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: body
            }).then(function (resp) {
                if (!resp.ok) {
                    return null;
                }
                return resp.json();
            }).then(function (data) {
                if (!data || !data.ok) {
                    return;
                }
                if (Array.isArray(data.products)) {
                    previewCatalogItems = data.products.map(function (item) {
                        var priceLabel = '';
                        if (item.price !== undefined && item.currency) {
                            priceLabel = item.currency + ' ' + Number(item.price).toFixed(2);
                        }
                        return {
                            name: item.name || item.sku,
                            sku: item.sku || '',
                            price: priceLabel || item.sku || ''
                        };
                    });
                }
                updateIframeSrcdoc(previewCatalogItems);
            }).catch(function () {
                // Keep instant client fallback preview intact.
            });
        }

        function renderInspectorHeader() {
            var meta = AGENT_DESCRIPTIONS[state.ui.agent] || AGENT_DESCRIPTIONS.strategist;
            var nameEl = q('[data-role="agent-role-name"]');
            var descEl = q('[data-role="agent-role-desc"]');
            if (nameEl) {
                nameEl.textContent = meta.name;
            }
            if (descEl) {
                descEl.textContent = meta.desc;
            }

            var quickWrap = q('[data-role="quick-actions"]');
            if (quickWrap) {
                clearNode(quickWrap);
                var actions = Core.AGENT_QUICK_ACTIONS[state.ui.agent] || [];
                actions.forEach(function (act) {
                    var btn = createEl('button', {
                        type: 'button',
                        className: 'forma-quick-btn',
                        'data-quick-action': act.id
                    });
                    btn.appendChild(createEl('span', null, act.label));
                    btn.appendChild(createEl('span', { 'aria-hidden': 'true' }, '→'));
                    btn.addEventListener('click', function () {
                        lastActionId = act.id;
                        var inst = q('[data-role="agent-instruction"]');
                        if (inst) {
                            inst.value = act.instruction;
                        }
                        if (!aiStatus.enabled || !aiStatus.configured) {
                            setAgentStatus($t('Configure your BYOK API Token (⚙ API Token) before running agents.'));
                            return;
                        }
                        runAgent({
                            action: act.id,
                            stage: act.stage,
                            instruction: act.instruction
                        });
                    });
                    quickWrap.appendChild(btn);
                });
            }

            renderInspectorMcpTools();
        }

        function renderInspectorMcpTools() {
            var box = q('[data-role="mcp-tools-box"]');
            var list = q('[data-role="mcp-tools-list"]');
            if (!box || !list) {
                return;
            }
            clearNode(list);
            var available = [];
            if (mcpStatus.client_enabled) {
                mcpStatus.external_servers.forEach(function (srv) {
                    if (!srv || !srv.enabled || !Array.isArray(srv.allowed_tools)) {
                        return;
                    }
                    srv.allowed_tools.forEach(function (toolName) {
                        available.push({
                            server_id: srv.id,
                            server_name: srv.name,
                            tool: toolName
                        });
                    });
                });
            }
            if (available.length === 0) {
                box.hidden = true;
                return;
            }
            box.hidden = false;
            available.forEach(function (entry) {
                var row = createEl('label', { className: 'forma-checkbox-row' });
                var chk = createEl('input', {
                    type: 'checkbox',
                    'data-mcp-tool-server': entry.server_id,
                    'data-mcp-tool-name': entry.tool
                });
                row.appendChild(chk);
                row.appendChild(createEl('span', null, entry.server_name + ' · ' + entry.tool));
                list.appendChild(row);
            });
        }

        function collectSelectedMcpRequests() {
            var selected = [];
            qAll('[data-mcp-tool-server]').forEach(function (chk) {
                if (chk.checked && selected.length < 3) {
                    selected.push({
                        server_id: chk.getAttribute('data-mcp-tool-server'),
                        tool: chk.getAttribute('data-mcp-tool-name'),
                        arguments: {
                            query: (state.seo.title || state.brief.overview || '').slice(0, 200)
                        }
                    });
                }
            });
            return selected;
        }

        function setAgentStatus(message) {
            var statusEl = q('[data-role="agent-status"]');
            if (statusEl) {
                statusEl.textContent = message || '';
            }
        }

        function renderReviewCard() {
            var card = q('[data-role="review-card"]');
            var undoBtn = q('[data-action="undo-patch"]');
            if (undoBtn) {
                undoBtn.hidden = undoStack.length === 0;
            }
            if (!card) {
                return;
            }
            if (!pendingAgentResponse) {
                card.hidden = true;
                return;
            }
            card.hidden = false;

            var sumEl = q('[data-role="review-summary"]');
            if (sumEl) {
                sumEl.textContent = pendingAgentResponse.summary || $t('Agent returned proposed updates.');
            }

            var warnList = q('[data-role="review-warnings"]');
            if (warnList) {
                clearNode(warnList);
                var warnings = Array.isArray(pendingAgentResponse.warnings) ? pendingAgentResponse.warnings : [];
                warnList.hidden = warnings.length === 0;
                warnings.forEach(function (w) {
                    warnList.appendChild(createEl('li', null, w));
                });
            }

            var diffList = q('[data-role="review-diff"]');
            if (diffList) {
                clearNode(diffList);
                var diffs = Core.summarizePatchDiff(state, pendingAgentResponse.patch);
                if (diffs.length === 0) {
                    diffList.appendChild(createEl('div', { className: 'forma-diff-item' },
                        $t('Advisory feedback only (no direct field changes proposed).')));
                } else {
                    diffs.forEach(function (item) {
                        var box = createEl('div', { className: 'forma-diff-item' });
                        box.appendChild(createEl('div', { className: 'forma-diff-item__label' }, item.label));
                        if (item.before) {
                            box.appendChild(createEl('div', { className: 'forma-diff-item__before' }, item.before));
                        }
                        box.appendChild(createEl('div', { className: 'forma-diff-item__after' }, item.after));
                        diffList.appendChild(box);
                    });
                }
            }

            var usageEl = q('[data-role="review-usage"]');
            if (usageEl) {
                var u = pendingAgentResponse.usage || {};
                var parts = [];
                if (u.input_tokens !== undefined || u.output_tokens !== undefined) {
                    parts.push((u.input_tokens || 0) + ' / ' + (u.output_tokens || 0) + ' tokens');
                }
                if (u.model) {
                    parts.push(u.model);
                }
                if (u.latency_ms !== undefined) {
                    parts.push(u.latency_ms + ' ms');
                }
                usageEl.hidden = parts.length === 0;
                usageEl.textContent = parts.join(' · ');
            }
        }

        function runAgent(overrides) {
            var opts = overrides || {};
            if (!permissions.canRunAgents) {
                setAgentStatus($t('You do not have permission to run AI Studio agents.'));
                return Promise.resolve(null);
            }
            if (!aiStatus.enabled || !aiStatus.configured) {
                setAgentStatus($t('API key is not configured yet. Click "⚙ API Token" in the top bar to set up your provider.'));
                return Promise.resolve(null);
            }
            var url = sameOriginUrl(endpoints.runAgent);
            if (!url || !window.fetch) {
                setAgentStatus($t('AI Studio endpoint is unavailable.'));
                return Promise.resolve(null);
            }

            var uiAgent = opts.agent || state.ui.agent;
            var backendAgent = Core.toBackendAgentId(uiAgent);
            var backendStage = Core.resolveBackendStage(uiAgent, state.ui.mode, opts.stage);
            var actions = Core.AGENT_QUICK_ACTIONS[uiAgent] || [];
            var actionId = opts.action || lastActionId || (actions[0] ? actions[0].id : '');
            var instEl = q('[data-role="agent-instruction"]');
            var instruction = opts.instruction !== undefined
                ? String(opts.instruction)
                : (instEl ? instEl.value.trim() : '');

            var runBtn = q('[data-action="run-agent"]');
            if (runBtn) {
                runBtn.disabled = true;
            }
            pendingAgentResponse = null;
            renderReviewCard();
            setAgentStatus($t('Running agent…'));

            var savedShape = Core.serializeStateForSave(state);
            var mcpReqs = collectSelectedMcpRequests();
            var body = new URLSearchParams({
                form_key: getFormKey(),
                confirm: '1',
                store_id: String(resolveActiveStoreId()),
                post_id: String(cfg.postId || 0),
                agent: backendAgent,
                stage: backendStage,
                action: actionId,
                language: state.language,
                instruction: instruction.slice(0, 2000),
                title: state.seo.title,
                author: state.seo.author,
                excerpt: state.seo.excerpt,
                product_skus: state.seo.product_skus,
                content: Core.compileWireframeHtml(state.blocks),
                brief: JSON.stringify(savedShape.brief),
                sitemap: JSON.stringify(savedShape.sitemap),
                wireframe: JSON.stringify(savedShape.wireframe),
                design_preset: state.design.preset,
                design_tokens: JSON.stringify(state.design.tokens || {}),
                selected_block_id: state.ui.selectedBlockId || '',
                mcp_requests: mcpReqs.length ? JSON.stringify(mcpReqs) : ''
            });

            return window.fetch(url.href, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: body
            }).then(function (resp) {
                return resp.json().catch(function () { return null; }).then(function (data) {
                    return { ok: resp.ok, status: resp.status, data: data };
                });
            }).then(function (res) {
                if (!res.ok || !res.data || res.data.ok === false) {
                    var errMsg = (res.data && res.data.error) || $t('Agent request failed. Check provider credentials and settings.');
                    setAgentStatus(errMsg);
                    return null;
                }
                pendingAgentResponse = res.data;
                state.agent_runs = (state.agent_runs || []).concat([{
                    agent: res.data.agent || backendAgent,
                    stage: res.data.stage || backendStage,
                    action: res.data.action || actionId,
                    summary: res.data.summary || '',
                    timestamp: new Date().toISOString(),
                    usage: res.data.usage || {}
                }]).slice(-20);
                persistHiddenStudioState();
                renderReviewCard();
                setAgentStatus($t('Proposal ready. Review changes before applying.'));
                return res.data;
            }).catch(function () {
                setAgentStatus($t('Could not reach the AI Studio endpoint.'));
                return null;
            }).finally(function () {
                if (runBtn) {
                    runBtn.disabled = false;
                }
            });
        }

        function applyPendingPatch() {
            if (!pendingAgentResponse || !pendingAgentResponse.patch) {
                return false;
            }
            var applied = Core.applyAgentPatch(state, pendingAgentResponse.patch);
            undoStack = Core.pushUndo(undoStack, applied.previousState);
            state = applied.nextState;
            var changedBlocks = applied.changes.some(function (c) {
                return /wireframe|block|internal links|\[blog-products\]/i.test(c);
            });
            pendingAgentResponse = null;
            syncToForm({ syncContent: changedBlocks });
            renderAll();
            setAgentStatus(applied.changes.length
                ? $t('Applied') + ': ' + applied.changes.join(', ')
                : $t('Review completed.'));
            return true;
        }

        function undoLastApply() {
            var popped = Core.popUndo(undoStack);
            if (!popped.snapshot) {
                return false;
            }
            undoStack = popped.stack;
            state = Core.normalizeState(popped.snapshot);
            syncToForm({ syncContent: true });
            renderAll();
            setAgentStatus($t('Restored state prior to last AI apply.'));
            return true;
        }

        // ---------------- Live SKU Search ----------------
        function searchSkus() {
            var input = q('[data-role="sku-search-input"]');
            var statusEl = q('[data-role="sku-status"]');
            var resultsEl = q('[data-role="sku-results"]');
            if (!input || !resultsEl) {
                return Promise.resolve();
            }
            var term = input.value.trim();
            skuSearchSeq++;
            var seq = skuSearchSeq;
            clearNode(resultsEl);
            if (!term || term.length > 100) {
                if (statusEl) {
                    statusEl.textContent = $t('Enter a product name or SKU.');
                }
                return Promise.resolve();
            }
            var url = sameOriginUrl(endpoints.productSearch);
            if (!url || !window.fetch) {
                if (statusEl) {
                    statusEl.textContent = $t('Catalog search is unavailable.');
                }
                return Promise.resolve();
            }
            url.searchParams.set('q', term);
            url.searchParams.set('store_id', String(state.store_id || 0));
            if (statusEl) {
                statusEl.textContent = $t('Searching catalog…');
            }

            return window.fetch(url.href, {
                method: 'GET',
                mode: 'same-origin',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
            }).then(function (resp) {
                if (!resp.ok) {
                    throw new Error();
                }
                return resp.json();
            }).then(function (data) {
                if (seq !== skuSearchSeq) {
                    return;
                }
                var items = data && Array.isArray(data.items) ? data.items.slice(0, 10) : [];
                clearNode(resultsEl);
                items.forEach(function (item) {
                    var li = createEl('li');
                    var token = item.token || Core.formatSkuToken(item.sku);
                    var selected = Core.parseSkuTokens(state.seo.product_skus).indexOf(token) >= 0;
                    var label = (selected ? $t('Remove') : $t('Add')) + ' · ' + item.name + ' (' + item.sku + ')';
                    var btn = createEl('button', {
                        type: 'button',
                        className: 'forma-btn forma-btn--sm',
                        'aria-pressed': String(selected)
                    }, label);
                    btn.addEventListener('click', function () {
                        state.seo.product_skus = Core.toggleSkuToken(state.seo.product_skus, token);
                        syncToForm();
                        renderBriefStage();
                        var nowSelected = Core.parseSkuTokens(state.seo.product_skus).indexOf(token) >= 0;
                        btn.setAttribute('aria-pressed', String(nowSelected));
                        btn.textContent = (nowSelected ? $t('Remove') : $t('Add')) + ' · ' + item.name + ' (' + item.sku + ')';
                    });
                    li.appendChild(btn);
                    resultsEl.appendChild(li);
                });
                if (statusEl) {
                    statusEl.textContent = items.length ? $t('Click a product to link or unlink.') : $t('No matching products.');
                }
            }).catch(function () {
                if (seq === skuSearchSeq && statusEl) {
                    statusEl.textContent = $t('Catalog search failed. Enter SKUs manually below.');
                }
            });
        }

        // ---------------- Modal Helpers ----------------
        function openModal(name) {
            closeModals();
            var modal = q('[data-modal="' + name + '"]');
            if (!modal) {
                return;
            }
            if (name === 'byok') {
                populateByokModal();
            } else if (name === 'mcp') {
                populateMcpModal();
            }
            modal.hidden = false;
        }

        function closeModals() {
            qAll('[data-modal]').forEach(function (modal) {
                modal.hidden = true;
            });
        }

        // ---------------- BYOK Modal ----------------
        function setByokStatus(message, variant) {
            var el = q('[data-role="byok-status"]');
            if (!el) {
                return;
            }
            el.hidden = !message;
            el.textContent = message || '';
            el.className = 'forma-callout forma-callout--' + (variant || 'info');
        }

        function updateByokProviderUi(providerId) {
            var meta = providersMeta[providerId] || {};
            var epWrap = q('[data-role="byok-endpoint-wrap"]');
            if (epWrap) {
                epWrap.hidden = !meta.needsEndpoint;
            }
            var chips = q('[data-role="byok-model-chips"]');
            if (chips) {
                clearNode(chips);
                var models = Array.isArray(meta.defaultModels) ? meta.defaultModels : [];
                models.forEach(function (modelId) {
                    var btn = createEl('button', {
                        type: 'button',
                        className: 'forma-btn forma-btn--sm'
                    }, modelId);
                    btn.addEventListener('click', function () {
                        var modelInput = q('[data-byok="model"]');
                        if (modelInput && !modelInput.disabled) {
                            modelInput.value = modelId;
                        }
                    });
                    chips.appendChild(btn);
                });
            }
        }

        function populateByokModal() {
            var readOnly = !permissions.canConfigure;
            var notice = q('[data-role="byok-readonly-notice"]');
            if (notice) {
                notice.hidden = !readOnly;
            }
            var enabledEl = q('[data-byok="enabled"]');
            var providerEl = q('[data-byok="provider"]');
            var modelEl = q('[data-byok="model"]');
            var endpointEl = q('[data-byok="custom_endpoint"]');
            var keyEl = q('[data-byok="api_key"]');
            var dailyEl = q('[data-byok="daily_request_limit"]');
            var maxTokEl = q('[data-byok="max_output_tokens"]');

            if (enabledEl) { enabledEl.checked = Boolean(aiStatus.enabled); }
            if (providerEl) { providerEl.value = aiStatus.provider || 'openai'; }
            if (modelEl) { modelEl.value = aiStatus.model || ''; }
            if (endpointEl) { endpointEl.value = aiStatus.custom_endpoint || ''; }
            if (keyEl) {
                keyEl.value = '';
                keyEl.placeholder = aiStatus.key_hint
                    ? $t('Saved key') + ' (' + aiStatus.key_hint + ') — ' + $t('leave blank to keep')
                    : $t('Paste your API key (encrypted at rest on server)');
            }
            if (dailyEl) { dailyEl.value = String(aiStatus.daily_request_limit || 100); }
            if (maxTokEl) { maxTokEl.value = String(aiStatus.max_output_tokens || 3000); }

            qAll('[data-byok]').forEach(function (field) {
                field.disabled = readOnly;
            });
            var testBtn = q('[data-action="byok-test"]');
            var saveBtn = q('[data-action="byok-save"]');
            if (testBtn) { testBtn.hidden = readOnly; }
            if (saveBtn) { saveBtn.hidden = readOnly; }

            updateByokProviderUi(providerEl ? providerEl.value : aiStatus.provider);
            setByokStatus('', 'info');
        }

        function submitByok(mode) {
            if (!permissions.canConfigure) {
                setByokStatus($t('Configuration permission required.'), 'err');
                return Promise.resolve(null);
            }
            var url = sameOriginUrl(endpoints.configure);
            if (!url || !window.fetch) {
                setByokStatus($t('Configuration endpoint unavailable.'), 'err');
                return Promise.resolve(null);
            }
            var enabledEl = q('[data-byok="enabled"]');
            var providerEl = q('[data-byok="provider"]');
            var modelEl = q('[data-byok="model"]');
            var endpointEl = q('[data-byok="custom_endpoint"]');
            var keyEl = q('[data-byok="api_key"]');
            var dailyEl = q('[data-byok="daily_request_limit"]');
            var maxTokEl = q('[data-byok="max_output_tokens"]');

            var body = new URLSearchParams({
                form_key: getFormKey(),
                mode: mode,
                enabled: enabledEl && enabledEl.checked ? '1' : '0',
                provider: providerEl ? providerEl.value : 'openai',
                model: modelEl ? modelEl.value.trim() : '',
                custom_endpoint: endpointEl ? endpointEl.value.trim() : '',
                api_key: keyEl ? keyEl.value.trim() : '',
                daily_request_limit: dailyEl ? dailyEl.value.trim() : '100',
                max_output_tokens: maxTokEl ? maxTokEl.value.trim() : '3000'
            });

            setByokStatus(mode === 'test' ? $t('Testing provider connection…') : $t('Encrypting and saving configuration…'), 'info');

            return window.fetch(url.href, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: body
            }).then(function (resp) {
                return resp.json().catch(function () { return null; }).then(function (data) {
                    return { ok: resp.ok, data: data };
                });
            }).then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    var msg = (res.data && (res.data.error || (res.data.test && res.data.test.message)))
                        || $t('Provider check failed.');
                    setByokStatus(msg, 'err');
                    return res.data;
                }
                if (res.data.status) {
                    aiStatus = Object.assign(aiStatus, res.data.status);
                }
                if (mode === 'save') {
                    if (keyEl) {
                        keyEl.value = '';
                        if (aiStatus.key_hint) {
                            keyEl.placeholder = $t('Saved key') + ' (' + aiStatus.key_hint + ') — ' + $t('leave blank to keep');
                        }
                    }
                    renderTopBarStatus();
                    setByokStatus($t('Provider settings saved and encrypted.'), 'ok');
                } else {
                    var testInfo = res.data.test || {};
                    var okMsg = (testInfo.message || $t('Connection verified'))
                        + (testInfo.latency_ms ? ' (' + testInfo.latency_ms + ' ms)' : '');
                    setByokStatus(okMsg, 'ok');
                }
                return res.data;
            }).catch(function () {
                setByokStatus($t('Could not reach provider configuration endpoint.'), 'err');
                return null;
            });
        }

        // ---------------- MCP Modal ----------------
        function setMcpStatus(message, variant) {
            var el = q('[data-role="mcp-status"]');
            if (!el) {
                return;
            }
            el.hidden = !message;
            el.textContent = message || '';
            el.className = 'forma-callout forma-callout--' + (variant || 'info');
        }

        function setMcpTab(tabName) {
            var active = tabName === 'outbound' ? 'outbound' : 'inbound';
            qAll('[data-mcp-tab]').forEach(function (tab) {
                tab.setAttribute('aria-selected', String(tab.getAttribute('data-mcp-tab') === active));
            });
            qAll('[data-mcp-panel]').forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-mcp-panel') !== active;
            });
        }

        function updateMcpSnippets() {
            var httpEl = q('[data-role="mcp-http-snippet"]');
            var stdioEl = q('[data-role="mcp-stdio-snippet"]');
            var endpointUrl = endpoints.mcpPublicEndpoint || '/blog/mcp/endpoint';
            var tokenPlaceholder = revealedMcpToken || '<YOUR_MCP_BEARER_TOKEN>';

            if (httpEl) {
                httpEl.value = JSON.stringify({
                    mcpServers: {
                        'magento-blog-article': {
                            url: endpointUrl,
                            headers: {
                                Authorization: 'Bearer ' + tokenPlaceholder
                            }
                        }
                    }
                }, null, 2);
            }
            if (stdioEl) {
                stdioEl.value = JSON.stringify({
                    mcpServers: {
                        'magento-blog-article': {
                            command: 'php',
                            args: ['bin/magento', 'blogarticle:mcp:serve']
                        }
                    }
                }, null, 2);
            }
        }

        function renderMcpServerList() {
            var wrap = q('[data-role="mcp-server-list"]');
            if (!wrap) {
                return;
            }
            clearNode(wrap);
            if (!mcpStatus.external_servers.length) {
                wrap.appendChild(createEl('p', { className: 'forma-note' },
                    $t('No external MCP servers configured yet. Add an HTTPS MCP endpoint below.')));
                return;
            }
            var readOnly = !permissions.canManageMcp;
            mcpStatus.external_servers.forEach(function (srv) {
                var row = createEl('div', { className: 'forma-server-row' });
                var info = createEl('div');
                info.appendChild(createEl('strong', null, srv.name + (srv.enabled ? '' : ' (' + $t('Disabled') + ')')));
                var metaText = srv.url
                    + ' · ' + (Array.isArray(srv.allowed_tools) ? srv.allowed_tools.length : 0) + ' ' + $t('tools')
                    + (srv.has_token ? ' · ' + $t('Token') + ' ' + (srv.token_hint || '••••') : '');
                info.appendChild(createEl('div', { className: 'forma-note' }, metaText));
                row.appendChild(info);

                if (!readOnly) {
                    var btns = createEl('div', { style: 'display:flex; gap:6px;' });
                    var editBtn = createEl('button', { type: 'button', className: 'forma-btn forma-btn--sm' }, $t('Edit'));
                    editBtn.addEventListener('click', function () {
                        fillMcpServerForm(srv);
                    });
                    var testBtn = createEl('button', { type: 'button', className: 'forma-btn forma-btn--sm' }, $t('Test'));
                    testBtn.addEventListener('click', function () {
                        fillMcpServerForm(srv);
                        testMcpServer();
                    });
                    var delBtn = createEl('button', {
                        type: 'button',
                        className: 'forma-btn forma-btn--sm forma-btn--danger'
                    }, $t('Delete'));
                    delBtn.addEventListener('click', function () {
                        deleteMcpServer(srv.id);
                    });
                    btns.appendChild(editBtn);
                    btns.appendChild(testBtn);
                    btns.appendChild(delBtn);
                    row.appendChild(btns);
                }
                wrap.appendChild(row);
            });
        }

        function fillMcpServerForm(srv) {
            var idEl = q('[data-mcp-server="id"]');
            var nameEl = q('[data-mcp-server="name"]');
            var urlEl = q('[data-mcp-server="url"]');
            var tokenEl = q('[data-mcp-server="bearer_token"]');
            var toolsEl = q('[data-mcp-server="allowed_tools"]');
            var timeoutEl = q('[data-mcp-server="timeout"]');
            var enabledEl = q('[data-mcp-server="enabled"]');

            if (idEl) { idEl.value = srv ? (srv.id || '') : ''; }
            if (nameEl) { nameEl.value = srv ? (srv.name || '') : ''; }
            if (urlEl) { urlEl.value = srv ? (srv.url || '') : ''; }
            if (tokenEl) {
                tokenEl.value = '';
                tokenEl.placeholder = (srv && srv.has_token)
                    ? $t('Saved token') + ' (' + (srv.token_hint || '••••') + ') — ' + $t('leave blank to keep')
                    : $t('Leave empty to keep existing or use unauthenticated');
            }
            if (toolsEl) { toolsEl.value = srv && Array.isArray(srv.allowed_tools) ? srv.allowed_tools.join(', ') : ''; }
            if (timeoutEl) { timeoutEl.value = String(srv && srv.timeout ? srv.timeout : 12); }
            if (enabledEl) { enabledEl.checked = srv ? Boolean(srv.enabled) : true; }
            var discovered = q('[data-role="mcp-discovered-tools"]');
            if (discovered) {
                clearNode(discovered);
                discovered.hidden = true;
            }
        }

        function populateMcpModal() {
            var readOnly = !permissions.canManageMcp;
            var notice = q('[data-role="mcp-readonly-notice"]');
            if (notice) {
                notice.hidden = !readOnly;
            }
            var se = q('[data-mcp-inbound="server_enabled"]');
            var dw = q('[data-mcp-inbound="allow_draft_writes"]');
            var at = q('[data-mcp-inbound="allow_agent_tools"]');
            var ce = q('[data-mcp-inbound="client_enabled"]');
            if (se) { se.checked = Boolean(mcpStatus.server_enabled); se.disabled = readOnly; }
            if (dw) { dw.checked = Boolean(mcpStatus.allow_draft_writes); dw.disabled = readOnly; }
            if (at) { at.checked = Boolean(mcpStatus.allow_agent_tools); at.disabled = readOnly; }
            if (ce) { ce.checked = Boolean(mcpStatus.client_enabled); ce.disabled = readOnly; }

            var tokStatus = q('[data-role="mcp-token-status"]');
            if (tokStatus) {
                tokStatus.textContent = mcpStatus.server_token_configured
                    ? $t('Token configured') + ' (' + (mcpStatus.server_token_hint || '••••') + ')'
                    : $t('No bearer token generated yet.');
            }
            qAll('[data-mcp-server]').forEach(function (el) {
                el.disabled = readOnly;
            });
            ['mcp-save-inbound', 'mcp-generate-token', 'mcp-test-server', 'mcp-save-server'].forEach(function (act) {
                var btn = q('[data-action="' + act + '"]');
                if (btn) { btn.hidden = readOnly; }
            });

            updateMcpSnippets();
            renderMcpServerList();
            setMcpStatus('', 'info');
        }

        function postMcp(params) {
            var url = sameOriginUrl(endpoints.mcp);
            if (!url || !window.fetch) {
                setMcpStatus($t('MCP endpoint unavailable.'), 'err');
                return Promise.resolve(null);
            }
            var body = new URLSearchParams(Object.assign({ form_key: getFormKey() }, params));
            return window.fetch(url.href, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: body
            }).then(function (resp) {
                return resp.json().catch(function () { return null; }).then(function (data) {
                    return { ok: resp.ok, data: data };
                });
            });
        }

        function saveMcpInbound() {
            if (!permissions.canManageMcp) {
                setMcpStatus($t('Configuration permission required.'), 'err');
                return Promise.resolve(null);
            }
            var se = q('[data-mcp-inbound="server_enabled"]');
            var dw = q('[data-mcp-inbound="allow_draft_writes"]');
            var at = q('[data-mcp-inbound="allow_agent_tools"]');
            var ce = q('[data-mcp-inbound="client_enabled"]');
            setMcpStatus($t('Saving MCP settings…'), 'info');
            return postMcp({
                action: 'save_inbound',
                server_enabled: se && se.checked ? '1' : '0',
                allow_draft_writes: dw && dw.checked ? '1' : '0',
                allow_agent_tools: at && at.checked ? '1' : '0',
                client_enabled: ce && ce.checked ? '1' : '0'
            }).then(function (res) {
                if (!res || !res.ok || !res.data || !res.data.ok) {
                    setMcpStatus((res && res.data && res.data.error) || $t('Could not save MCP settings.'), 'err');
                    return null;
                }
                if (res.data.status) {
                    mcpStatus = Object.assign(mcpStatus, res.data.status);
                }
                renderTopBarStatus();
                renderInspectorMcpTools();
                setMcpStatus($t('MCP settings saved.'), 'ok');
                return res.data;
            }).catch(function () {
                setMcpStatus($t('Could not reach MCP endpoint.'), 'err');
                return null;
            });
        }

        function generateMcpToken() {
            if (!permissions.canManageMcp) {
                setMcpStatus($t('Configuration permission required.'), 'err');
                return Promise.resolve(null);
            }
            setMcpStatus($t('Generating bearer token…'), 'info');
            return postMcp({ action: 'generate_token' }).then(function (res) {
                if (!res || !res.ok || !res.data || !res.data.ok || !res.data.generated_token) {
                    setMcpStatus((res && res.data && res.data.error) || $t('Could not generate token.'), 'err');
                    return null;
                }
                revealedMcpToken = res.data.generated_token;
                if (res.data.status) {
                    mcpStatus = Object.assign(mcpStatus, res.data.status);
                }
                var revealBox = q('[data-role="mcp-token-reveal"]');
                var revealVal = q('[data-role="mcp-token-value"]');
                if (revealBox && revealVal) {
                    revealVal.textContent = revealedMcpToken;
                    revealBox.hidden = false;
                }
                var tokStatus = q('[data-role="mcp-token-status"]');
                if (tokStatus) {
                    tokStatus.textContent = $t('Token configured') + ' (' + (mcpStatus.server_token_hint || '••••') + ')';
                }
                updateMcpSnippets();
                renderTopBarStatus();
                setMcpStatus($t('New bearer token generated and encrypted. Copy it now.'), 'ok');
                return res.data;
            }).catch(function () {
                setMcpStatus($t('Could not reach MCP endpoint.'), 'err');
                return null;
            });
        }

        function renderDiscoveredTools(tools) {
            var wrap = q('[data-role="mcp-discovered-tools"]');
            var toolsInput = q('[data-mcp-server="allowed_tools"]');
            if (!wrap) {
                return;
            }
            clearNode(wrap);
            if (!Array.isArray(tools) || tools.length === 0) {
                wrap.hidden = true;
                return;
            }
            wrap.hidden = false;
            wrap.appendChild(createEl('div', {
                style: 'font-size:11px; font-weight:700; margin:8px 0 4px; color:var(--fs-muted);'
            }, $t('Discovered Tools (select to allow):')));
            var selectedList = Core.parseSkuTokens(toolsInput ? toolsInput.value : '');
            tools.forEach(function (tool) {
                var toolName = typeof tool === 'string' ? tool : (tool && tool.name ? tool.name : '');
                if (!toolName) {
                    return;
                }
                var row = createEl('label', { className: 'forma-checkbox-row' });
                var chk = createEl('input', {
                    type: 'checkbox',
                    checked: selectedList.indexOf(toolName) >= 0,
                    'data-discovered-tool': toolName
                });
                chk.addEventListener('change', function () {
                    if (!toolsInput) {
                        return;
                    }
                    var current = Core.parseSkuTokens(toolsInput.value);
                    var idx = current.indexOf(toolName);
                    if (chk.checked && idx < 0) {
                        current.push(toolName);
                    } else if (!chk.checked && idx >= 0) {
                        current.splice(idx, 1);
                    }
                    toolsInput.value = current.join(', ');
                });
                row.appendChild(chk);
                var labelText = toolName + (tool && tool.description ? ' — ' + tool.description : '');
                row.appendChild(createEl('span', null, labelText));
                wrap.appendChild(row);
            });
        }

        function testMcpServer() {
            if (!permissions.canManageMcp) {
                setMcpStatus($t('Configuration permission required.'), 'err');
                return Promise.resolve(null);
            }
            var idEl = q('[data-mcp-server="id"]');
            var urlEl = q('[data-mcp-server="url"]');
            var tokenEl = q('[data-mcp-server="bearer_token"]');
            var timeoutEl = q('[data-mcp-server="timeout"]');
            setMcpStatus($t('Testing external MCP server and discovering tools…'), 'info');
            return postMcp({
                action: 'test_server',
                server_id: idEl ? idEl.value.trim() : '',
                url: urlEl ? urlEl.value.trim() : '',
                bearer_token: tokenEl ? tokenEl.value.trim() : '',
                timeout: timeoutEl ? timeoutEl.value.trim() : '12'
            }).then(function (res) {
                if (!res || !res.ok || !res.data || !res.data.ok) {
                    var err = (res && res.data && (res.data.error || (res.data.result && res.data.result.error)))
                        || $t('External MCP server test failed.');
                    setMcpStatus(err, 'err');
                    return res ? res.data : null;
                }
                var report = res.data.result || {};
                var tools = Array.isArray(report.tools) ? report.tools : [];
                renderDiscoveredTools(tools);
                setMcpStatus(
                    $t('Connected') + ' (' + tools.length + ' ' + $t('tools discovered')
                    + (report.latency_ms ? ', ' + report.latency_ms + ' ms' : '') + ')',
                    'ok'
                );
                return res.data;
            }).catch(function () {
                setMcpStatus($t('Could not reach MCP endpoint.'), 'err');
                return null;
            });
        }

        function saveMcpServer() {
            if (!permissions.canManageMcp) {
                setMcpStatus($t('Configuration permission required.'), 'err');
                return Promise.resolve(null);
            }
            var idEl = q('[data-mcp-server="id"]');
            var nameEl = q('[data-mcp-server="name"]');
            var urlEl = q('[data-mcp-server="url"]');
            var tokenEl = q('[data-mcp-server="bearer_token"]');
            var toolsEl = q('[data-mcp-server="allowed_tools"]');
            var timeoutEl = q('[data-mcp-server="timeout"]');
            var enabledEl = q('[data-mcp-server="enabled"]');

            setMcpStatus($t('Saving external MCP server…'), 'info');
            return postMcp({
                action: 'save_server',
                id: idEl ? idEl.value.trim() : '',
                name: nameEl ? nameEl.value.trim() : '',
                url: urlEl ? urlEl.value.trim() : '',
                bearer_token: tokenEl ? tokenEl.value.trim() : '',
                allowed_tools: toolsEl ? toolsEl.value.trim() : '',
                timeout: timeoutEl ? timeoutEl.value.trim() : '12',
                enabled: enabledEl && enabledEl.checked ? '1' : '0'
            }).then(function (res) {
                if (!res || !res.ok || !res.data || !res.data.ok) {
                    setMcpStatus((res && res.data && res.data.error) || $t('Could not save server.'), 'err');
                    return null;
                }
                if (Array.isArray(res.data.servers)) {
                    mcpStatus.external_servers = res.data.servers;
                }
                fillMcpServerForm(null);
                renderMcpServerList();
                renderTopBarStatus();
                renderInspectorMcpTools();
                setMcpStatus($t('External MCP server saved.'), 'ok');
                return res.data;
            }).catch(function () {
                setMcpStatus($t('Could not reach MCP endpoint.'), 'err');
                return null;
            });
        }

        function deleteMcpServer(serverId) {
            if (!permissions.canManageMcp || !serverId) {
                return Promise.resolve(null);
            }
            setMcpStatus($t('Deleting server…'), 'info');
            return postMcp({
                action: 'delete_server',
                server_id: serverId
            }).then(function (res) {
                if (!res || !res.ok || !res.data || !res.data.ok) {
                    setMcpStatus((res && res.data && res.data.error) || $t('Could not delete server.'), 'err');
                    return null;
                }
                if (Array.isArray(res.data.servers)) {
                    mcpStatus.external_servers = res.data.servers;
                }
                renderMcpServerList();
                renderTopBarStatus();
                renderInspectorMcpTools();
                setMcpStatus($t('External MCP server deleted.'), 'ok');
                return res.data;
            }).catch(function () {
                setMcpStatus($t('Could not reach MCP endpoint.'), 'err');
                return null;
            });
        }

        function triggerFormSubmit(asDraft) {
            // Ensure post content is populated from wireframe if Classic content is currently empty
            var currentContent = readEditorContent().trim();
            var compiled = Core.compileWireframeHtml(state.blocks);
            syncToForm({ syncContent: currentContent === '' && compiled !== '' });
            if (!form) {
                return;
            }
            if (asDraft) {
                var draftBtn = form.querySelector('button[name="save_as_draft"]');
                if (draftBtn && typeof draftBtn.click === 'function') {
                    draftBtn.click();
                    return;
                }
                // Published posts cannot be made into drafts by turning off the live record.
                var revisionBtn = document.querySelector('button[name="revision_from_editor"]');
                if (revisionBtn && !revisionBtn.disabled && typeof revisionBtn.click === 'function') {
                    revisionBtn.click();
                } else {
                    setAgentStatus($t('No revision access for this post. The live post has not changed.'));
                }
                return;
            }
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                var submitBtn = form.querySelector('button[type="submit"].primary, button[type="submit"]');
                if (submitBtn && typeof submitBtn.click === 'function') {
                    submitBtn.click();
                } else if (typeof form.submit === 'function') {
                    form.submit();
                }
            }
        }

        function renderAll() {
            renderTopBarStatus();
            renderBriefStage();
            renderSitemapStage();
            renderWireframeStage();
            renderPresetStrip();
            renderInspectorHeader();
            renderReviewCard();
            setStage(state.ui.mode, true);
            setAgent(state.ui.agent, true);
            setBreakpoint(state.ui.breakpoint, true);
            persistHiddenStudioState();
        }

        // ---------------- Bind Event Listeners ----------------
        qAll('[data-stage-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                setStage(tab.getAttribute('data-stage-tab'));
            });
        });

        qAll('[data-agent-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                setAgent(tab.getAttribute('data-agent-tab'));
            });
        });

        qAll('[data-breakpoint-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setBreakpoint(btn.getAttribute('data-breakpoint-btn'));
            });
        });

        qAll('[data-workspace-mode]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setWorkspaceMode(btn.getAttribute('data-workspace-mode'));
            });
        });

        qAll('[data-rail]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-rail');
                if (target === 'blocks') {
                    setStage('wireframe');
                } else if (target === 'catalog') {
                    setStage('brief');
                    var skuIn = q('[data-role="sku-search-input"]');
                    if (skuIn && skuIn.focus) { skuIn.focus(); }
                } else if (target === 'health') {
                    setStage('wireframe');
                    setAgent('md');
                } else if (target === 'mcp') {
                    openModal('mcp');
                } else if (target === 'agents') {
                    var inst = q('[data-role="agent-instruction"]');
                    if (inst && inst.focus) { inst.focus(); }
                }
            });
        });

        qAll('[data-seo]').forEach(function (input) {
            var field = input.getAttribute('data-seo');
            input.addEventListener('input', function () {
                state.seo[field] = input.value;
                syncToForm();
                renderTopBarStatus();
                if (field === 'product_skus' || field === 'title') {
                    renderBriefStage();
                }
            });
        });

        qAll('[data-brief]').forEach(function (input) {
            var field = input.getAttribute('data-brief');
            input.addEventListener('input', function () {
                state.brief[field] = input.value;
                persistHiddenStudioState();
                renderBriefStage();
            });
        });

        var storeSelectEl = q('[data-field="store_id"]');
        if (storeSelectEl) {
            storeSelectEl.addEventListener('change', function () {
                var parsed = parseInt(storeSelectEl.value, 10);
                state.store_id = !isNaN(parsed) && parsed >= 0 ? parsed : 0;
                syncToForm();
            });
        }

        var langSelectEl = q('[data-field="language"]');
        if (langSelectEl) {
            langSelectEl.addEventListener('change', function () {
                if (Core.LANGUAGES.indexOf(langSelectEl.value) >= 0) {
                    state.language = langSelectEl.value;
                    persistHiddenStudioState();
                }
            });
        }

        var tocToggle = q('[data-design="show_toc"]');
        if (tocToggle) {
            tocToggle.addEventListener('change', function () {
                state.design.show_toc = tocToggle.checked;
                persistHiddenStudioState();
                renderDesignPreview(false);
            });
        }

        var readToggle = q('[data-design="reading_mode"]');
        if (readToggle) {
            readToggle.addEventListener('change', function () {
                state.design.reading_mode = readToggle.checked;
                persistHiddenStudioState();
                renderDesignPreview(false);
            });
        }

        qAll('[data-action="add-block"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var typeSelect = q('[data-role="new-block-type"]');
                var blockType = typeSelect ? typeSelect.value : 'buying_criteria';
                state = Core.addBlock(state, {
                    type: blockType,
                    heading: Core.BLOCK_TYPE_LABELS[blockType] || 'New Section'
                });
                onBlocksMutated();
            });
        });

        var syncContentBtn = q('[data-action="sync-content"]');
        if (syncContentBtn) {
            syncContentBtn.addEventListener('click', function () {
                syncToForm({ syncContent: true });
                setAgentStatus($t('Wireframe HTML synced to Post Content field.'));
            });
        }

        var refreshPreviewBtn = q('[data-action="refresh-preview"]');
        if (refreshPreviewBtn) {
            refreshPreviewBtn.addEventListener('click', function () {
                renderDesignPreview(true);
            });
        }

        var skuBtn = q('[data-action="sku-search"]');
        if (skuBtn) {
            skuBtn.addEventListener('click', searchSkus);
        }
        var skuInputEl = q('[data-role="sku-search-input"]');
        if (skuInputEl) {
            skuInputEl.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter' && !ev.isComposing) {
                    ev.preventDefault();
                    searchSkus();
                }
            });
        }

        var runBtnEl = q('[data-action="run-agent"]');
        if (runBtnEl) {
            runBtnEl.addEventListener('click', function () { runAgent(); });
        }

        var applyBtnEl = q('[data-action="apply-patch"]');
        if (applyBtnEl) {
            applyBtnEl.addEventListener('click', applyPendingPatch);
        }

        var dismissBtnEl = q('[data-action="dismiss-patch"]');
        if (dismissBtnEl) {
            dismissBtnEl.addEventListener('click', function () {
                pendingAgentResponse = null;
                renderReviewCard();
            });
        }

        var undoBtnEl = q('[data-action="undo-patch"]');
        if (undoBtnEl) {
            undoBtnEl.addEventListener('click', undoLastApply);
        }

        qAll('[data-action="open-byok-modal"]').forEach(function (btn) {
            btn.addEventListener('click', function () { openModal('byok'); });
        });
        qAll('[data-action="open-mcp-modal"]').forEach(function (btn) {
            btn.addEventListener('click', function () { openModal('mcp'); });
        });
        qAll('[data-action="close-modal"]').forEach(function (btn) {
            btn.addEventListener('click', closeModals);
        });

        var byokProviderSel = q('[data-byok="provider"]');
        if (byokProviderSel) {
            byokProviderSel.addEventListener('change', function () {
                updateByokProviderUi(byokProviderSel.value);
            });
        }
        var byokTestBtn = q('[data-action="byok-test"]');
        if (byokTestBtn) {
            byokTestBtn.addEventListener('click', function () { submitByok('test'); });
        }
        var byokSaveBtn = q('[data-action="byok-save"]');
        if (byokSaveBtn) {
            byokSaveBtn.addEventListener('click', function () { submitByok('save'); });
        }

        qAll('[data-mcp-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                setMcpTab(tab.getAttribute('data-mcp-tab'));
            });
        });
        var mcpSaveInBtn = q('[data-action="mcp-save-inbound"]');
        if (mcpSaveInBtn) {
            mcpSaveInBtn.addEventListener('click', saveMcpInbound);
        }
        var mcpGenTokBtn = q('[data-action="mcp-generate-token"]');
        if (mcpGenTokBtn) {
            mcpGenTokBtn.addEventListener('click', generateMcpToken);
        }
        var mcpTestSrvBtn = q('[data-action="mcp-test-server"]');
        if (mcpTestSrvBtn) {
            mcpTestSrvBtn.addEventListener('click', testMcpServer);
        }
        var mcpSaveSrvBtn = q('[data-action="mcp-save-server"]');
        if (mcpSaveSrvBtn) {
            mcpSaveSrvBtn.addEventListener('click', saveMcpServer);
        }
        var mcpResetSrvBtn = q('[data-action="mcp-reset-server"]');
        if (mcpResetSrvBtn) {
            mcpResetSrvBtn.addEventListener('click', function () { fillMcpServerForm(null); });
        }

        var copyTokBtn = q('[data-action="copy-mcp-token"]');
        if (copyTokBtn) {
            copyTokBtn.addEventListener('click', function () {
                if (revealedMcpToken) {
                    copyText(revealedMcpToken);
                    setMcpStatus($t('Token copied to clipboard.'), 'ok');
                }
            });
        }
        var copyHttpBtn = q('[data-action="copy-http-snippet"]');
        if (copyHttpBtn) {
            copyHttpBtn.addEventListener('click', function () {
                var sn = q('[data-role="mcp-http-snippet"]');
                if (sn) {
                    copyText(sn.value);
                    setMcpStatus($t('HTTP config copied to clipboard.'), 'ok');
                }
            });
        }
        var copyStdioBtn = q('[data-action="copy-stdio-snippet"]');
        if (copyStdioBtn) {
            copyStdioBtn.addEventListener('click', function () {
                var sn = q('[data-role="mcp-stdio-snippet"]');
                if (sn) {
                    copyText(sn.value);
                    setMcpStatus($t('Stdio config copied to clipboard.'), 'ok');
                }
            });
        }

        var saveDraftBtn = q('[data-action="save-draft"]');
        if (saveDraftBtn) {
            saveDraftBtn.addEventListener('click', function () { triggerFormSubmit(true); });
        }
        var savePostBtn = q('[data-action="save-post"]');
        if (savePostBtn) {
            savePostBtn.addEventListener('click', function () { triggerFormSubmit(false); });
        }

        // Bidirectional listeners on Classic Magento Form inputs
        if (form) {
            CLASSIC_SEO_FIELDS.forEach(function (fieldName) {
                var fieldEl = getFormField(fieldName);
                if (fieldEl && typeof fieldEl.addEventListener === 'function') {
                    fieldEl.addEventListener('input', function () {
                        if (isSyncing) {
                            return;
                        }
                        state.seo[fieldName] = fieldEl.value;
                        persistHiddenStudioState();
                        renderTopBarStatus();
                        renderBriefStage();
                    });
                }
            });
            var classicStore = getFormField('store_id');
            if (classicStore && typeof classicStore.addEventListener === 'function') {
                classicStore.addEventListener('change', function () {
                    if (isSyncing) {
                        return;
                    }
                    var parsed = parseInt(classicStore.value, 10);
                    state.store_id = !isNaN(parsed) && parsed >= 0 ? parsed : 0;
                    persistHiddenStudioState();
                    renderBriefStage();
                });
            }
            if (typeof form.addEventListener === 'function') {
                form.addEventListener('submit', function () {
                    persistHiddenStudioState();
                });
            }
        }

        if (typeof window.addEventListener === 'function') {
            window.addEventListener('hashchange', function () {
                if (applyHash(window.location ? window.location.hash : '')) {
                    renderAll();
                }
            });
            window.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape') {
                    closeModals();
                }
            });
        }

        var library = q('[data-library]');
        if (library && Library && cfg.endpoints && cfg.endpoints.patterns) {
            Library.mount(library, {
                url: sameOriginUrl(cfg.endpoints.patterns), formKey: getFormKey,
                state: function () {return state;}, store: resolveActiveStoreId, field: getFormField,
                edit: function (blocks) {
                    state.blocks = blocks;
                    state.ui.selectedBlockId = blocks.length ? blocks[blocks.length - 1].id : '';
                    onBlocksMutated();
                }
            });
        }

        // Initial hydration: pull live Classic Form values, then apply URL hash deep-link (e.g. #mode=wireframe&agent=md)
        syncFromForm();
        applyHash(window.location ? window.location.hash : '');
        setWorkspaceMode('studio');
        renderAll();

        return {
            getState: function () { return Core.deepClone(state); },
            getAiStatus: function () { return Core.deepClone(aiStatus); },
            getMcpStatus: function () { return Core.deepClone(mcpStatus); },
            setStage: setStage,
            setAgent: setAgent,
            setBreakpoint: setBreakpoint,
            setWorkspaceMode: setWorkspaceMode,
            syncToForm: syncToForm,
            syncFromForm: syncFromForm,
            openModal: openModal,
            closeModals: closeModals,
            runAgent: runAgent,
            applyPendingPatch: applyPendingPatch,
            undoLastApply: undoLastApply,
            testByok: function () { return submitByok('test'); },
            saveByok: function () { return submitByok('save'); },
            saveMcpInbound: saveMcpInbound,
            generateMcpToken: generateMcpToken,
            testMcpServer: testMcpServer,
            saveMcpServer: saveMcpServer,
            deleteMcpServer: deleteMcpServer,
            refreshPreview: renderDesignPreview
        };
    };
});
