(function (root, factory) {
    'use strict';
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else if (typeof define === 'function') {
        define([], factory);
    } else {
        root.FormaStudioCore = factory();
    }
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    var STAGES = ['brief', 'sitemap', 'wireframe', 'design'];
    var BREAKPOINTS = ['desktop', 'tablet', 'mobile'];
    var BREAKPOINT_WIDTHS = {
        desktop: 1440,
        tablet: 768,
        mobile: 390
    };
    var AGENTS = ['strategist', 'md', 'copywriter', 'designer'];
    var BLOCK_TYPES = [
        'hero_lead',
        'buying_criteria',
        'product_spotlight',
        'product_cards_slot',
        'scenario_matrix',
        'care_and_faq',
        'internal_links',
        'rich_section'
    ];
    var BLOCK_TYPE_LABELS = {
        hero_lead: 'Hero & Quick Answer',
        buying_criteria: 'Buying Criteria',
        product_spotlight: 'Product Spotlight',
        product_cards_slot: 'Product Cards Slot ([blog-products])',
        scenario_matrix: 'Scenario & Comparison Matrix',
        care_and_faq: 'Care & FAQ',
        internal_links: 'Internal Links',
        rich_section: 'Editorial Section'
    };
    var LANGUAGES = ['English', 'Korean', 'Japanese', 'French', 'German', 'Spanish'];
    var PRODUCT_TOKEN = '[blog-products]';

    var DEFAULT_PRESETS = [
        {
            id: 'forma',
            theme: '',
            label: 'Forma Editorial (Default)',
            description: 'Warm archival paper, deep olive ink, editorial serif headings.'
        },
        {
            id: 'warm-linen',
            theme: 'warm-linen',
            label: 'Warm Linen',
            description: 'Soft linen parchment, espresso ink, terracotta accents.'
        },
        {
            id: 'crisp-commerce',
            theme: 'crisp-commerce',
            label: 'Crisp Commerce',
            description: 'Clean white storefront, slate typography, cobalt commerce accents.'
        },
        {
            id: 'minimal-mono',
            theme: 'minimal-mono',
            label: 'Minimal Mono',
            description: 'Gallery monochrome high-contrast layout with crisp hairline rules.'
        }
    ];

    var AGENT_QUICK_ACTIONS = {
        strategist: [
            {
                id: 'generate_brief',
                stage: 'brief',
                label: 'Structure Brief & Score',
                instruction: 'Structure the brief fields, clarify angle and audience, and propose key follow-up questions.'
            },
            {
                id: 'build_sitemap',
                stage: 'sitemap',
                label: 'Generate Sitemap & SEO',
                instruction: 'Generate a balanced H2/H3 section sitemap with a single product_cards_slot plus SEO/GEO metadata.'
            },
            {
                id: 'audit_seo',
                stage: 'wireframe',
                label: 'Audit GEO Answerability',
                instruction: 'Audit the wireframe for direct answerability, meta_title, meta_description, and concise quotable structure.'
            },
            {
                id: 'plan_internal_links',
                stage: 'sitemap',
                label: 'Plan Internal Links',
                instruction: 'Suggest relevant internal blog links using only supplied published articles.'
            }
        ],
        md: [
            {
                id: 'audit_catalog_claims',
                stage: 'wireframe',
                label: 'Audit Catalog Claims & Prices',
                instruction: 'Check all product claims, availability, and price mentions against the live Magento catalog snapshot and flag discrepancies.'
            },
            {
                id: 'curate_skus',
                stage: 'sitemap',
                label: 'Optimize SKU Mix & Placement',
                instruction: 'Review linked SKUs, select the strongest available items, and verify spotlight placement.'
            },
            {
                id: 'place_product_slot',
                stage: 'wireframe',
                label: 'Place [blog-products] Slot',
                instruction: 'Recommend the optimal location for the single [blog-products] card slot.'
            },
            {
                id: 'refresh_from_health',
                stage: 'wireframe',
                label: 'Day-2 Health Refresh',
                instruction: 'Refresh stale catalog claims, replace unavailable SKUs, and prioritize updates from Health & Analytics signals.'
            }
        ],
        copywriter: [
            {
                id: 'draft_wireframe',
                stage: 'wireframe',
                label: 'Draft Full Wireframe',
                instruction: 'Draft clear, merchant-grounded prose for every section in the sitemap, preserving exactly one [blog-products] slot.'
            },
            {
                id: 'rewrite_section',
                stage: 'wireframe',
                label: 'Rewrite Selected Block',
                instruction: 'Rewrite only the currently selected wireframe block for clarity, rhythm, and factual precision.'
            },
            {
                id: 'write_excerpt',
                stage: 'wireframe',
                label: 'Write Excerpt (≤200 chars)',
                instruction: 'Write a concise storefront excerpt of at most 200 characters with no heading.'
            },
            {
                id: 'translate_blocks',
                stage: 'wireframe',
                label: 'Translate',
                instruction: 'Translate the article blocks and metadata into the selected output language while keeping product names, SKUs, and numbers intact.'
            }
        ],
        designer: [
            {
                id: 'review_readability',
                stage: 'design',
                label: 'Audit Visual Rhythm & Mobile',
                instruction: 'Audit heading cadence, paragraph length, scanability, and mobile layout rhythm for the Forma storefront.'
            },
            {
                id: 'recommend_preset',
                stage: 'design',
                label: 'Recommend Forma Preset',
                instruction: 'Recommend the most fitting Forma theme preset (forma, warm-linen, crisp-commerce, or minimal-mono) for this article.'
            },
            {
                id: 'optimize_layout',
                stage: 'design',
                label: 'Optimize Section Layout',
                instruction: 'Refine heading levels, section pacing, and product slot placement for Forma readability.'
            }
        ]
    };

    var AGENT_BACKEND_STAGES = {
        strategist: ['brief', 'sitemap', 'wireframe', 'publish'],
        md: ['brief', 'wireframe', 'publish'],
        copywriter: ['brief', 'wireframe', 'publish'],
        designer: ['wireframe', 'design', 'publish']
    };

    function toBackendAgentId(uiAgent) {
        var key = asString(uiAgent).trim().toLowerCase();
        if (key === 'md' || key === 'merchandiser') {
            return 'merchandiser';
        }
        return AGENTS.indexOf(key) >= 0 ? key : 'strategist';
    }

    function resolveBackendStage(uiAgent, currentStage, preferredStage) {
        var key = asString(uiAgent).trim().toLowerCase();
        if (key === 'merchandiser') {
            key = 'md';
        }
        var allowed = AGENT_BACKEND_STAGES[key] || ['brief', 'wireframe'];
        if (preferredStage && allowed.indexOf(preferredStage) >= 0) {
            return preferredStage;
        }
        if (currentStage && allowed.indexOf(currentStage) >= 0) {
            return currentStage;
        }
        return allowed[0];
    }

    function deepClone(value) {
        if (value === null || typeof value !== 'object') {
            return value;
        }
        return JSON.parse(JSON.stringify(value));
    }

    function asString(value, maxLen) {
        var str = value === null || value === undefined ? '' : String(value);
        if (typeof maxLen === 'number' && maxLen > 0 && str.length > maxLen) {
            return str.slice(0, maxLen);
        }
        return str;
    }

    function escapeHtml(value) {
        return asString(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function escapeAttr(value) {
        return escapeHtml(value);
    }

    function sanitizeUrl(url) {
        var trimmed = asString(url).trim();
        if (!trimmed) {
            return '';
        }
        if (/^https?:\/\//i.test(trimmed) || (trimmed.charAt(0) === '/' && trimmed.charAt(1) !== '/')) {
            return trimmed;
        }
        return '';
    }

    function parseSkuTokens(raw) {
        var seen = Object.create(null);
        var out = [];
        if (Array.isArray(raw)) {
            raw.forEach(function (item) {
                parseSkuTokens(item).forEach(function (tok) {
                    if (!seen[tok]) {
                        seen[tok] = true;
                        out.push(tok);
                    }
                });
            });
            return out;
        }
        asString(raw)
            .split(/[\s,;]+/)
            .map(function (t) { return t.trim(); })
            .filter(Boolean)
            .forEach(function (tok) {
                if (!seen[tok]) {
                    seen[tok] = true;
                    out.push(tok);
                }
            });
        return out;
    }

    function toggleSkuToken(rawValue, token) {
        var clean = asString(token).trim();
        if (!clean) {
            return parseSkuTokens(rawValue).join(', ');
        }
        var list = parseSkuTokens(rawValue);
        var idx = list.indexOf(clean);
        if (idx >= 0) {
            list.splice(idx, 1);
        } else {
            list.push(clean);
        }
        return list.join(', ');
    }

    function formatSkuToken(sku) {
        var clean = asString(sku).trim();
        if (!clean) {
            return '';
        }
        if (/^(sku:|id:)/i.test(clean)) {
            return clean;
        }
        if (/^\d+$/.test(clean)) {
            return 'sku:' + clean;
        }
        return clean;
    }

    function normalizePresetId(value) {
        var raw = asString(value).trim().toLowerCase();
        if (raw === '' || raw === 'default' || raw === 'forma' || raw === 'forma-editorial') {
            return 'forma';
        }
        for (var i = 0; i < DEFAULT_PRESETS.length; i++) {
            if (DEFAULT_PRESETS[i].id === raw || DEFAULT_PRESETS[i].theme === raw) {
                return DEFAULT_PRESETS[i].id;
            }
        }
        return 'forma';
    }

    function presetToThemeAttr(presetId) {
        var normalized = normalizePresetId(presetId);
        for (var i = 0; i < DEFAULT_PRESETS.length; i++) {
            if (DEFAULT_PRESETS[i].id === normalized) {
                return DEFAULT_PRESETS[i].theme;
            }
        }
        return '';
    }

    function nextBlockId(existingBlocks) {
        var used = Object.create(null);
        (existingBlocks || []).forEach(function (block) {
            if (block && block.id) {
                used[block.id] = true;
            }
        });
        var n = (existingBlocks ? existingBlocks.length : 0) + 1;
        while (used['sec-' + n]) {
            n++;
        }
        return 'sec-' + n;
    }

    function extractBlockBody(src) {
        if (typeof src.body === 'string' && src.body.trim() !== '') {
            return asString(src.body, 24000);
        }
        if (typeof src.content === 'string' && src.content.trim() !== '') {
            return asString(src.content, 24000);
        }
        var parts = [];
        if (typeof src.lead === 'string' && src.lead.trim() !== '') {
            parts.push(src.lead.trim());
        }
        if (Array.isArray(src.paragraphs)) {
            src.paragraphs.forEach(function (p) {
                if (typeof p === 'string' && p.trim() !== '') {
                    parts.push(p.trim());
                }
            });
        }
        ['criteria', 'items', 'bullets', 'pros', 'cons'].forEach(function (key) {
            if (Array.isArray(src[key]) && src[key].length > 0) {
                var listLines = [];
                src[key].forEach(function (item) {
                    if (typeof item === 'string' && item.trim() !== '') {
                        listLines.push('- ' + item.trim());
                    } else if (item && typeof item === 'object') {
                        var lbl = asString(item.label || item.title).trim();
                        var txt = asString(item.detail || item.text || item.description).trim();
                        if (lbl && txt) {
                            listLines.push('- ' + lbl + ': ' + txt);
                        } else if (lbl || txt) {
                            listLines.push('- ' + (lbl || txt));
                        }
                    }
                });
                if (listLines.length > 0) {
                    parts.push(listLines.join('\n'));
                }
            }
        });
        if (Array.isArray(src.faqs) && src.faqs.length > 0) {
            src.faqs.forEach(function (faq) {
                if (faq && typeof faq === 'object') {
                    var q = asString(faq.question || faq.q).trim();
                    var a = asString(faq.answer || faq.a).trim();
                    if (q && a) {
                        parts.push('Q: ' + q + '\nA: ' + a);
                    }
                }
            });
        }
        if (Array.isArray(src.scenarios) && src.scenarios.length > 0) {
            var scLines = [];
            src.scenarios.forEach(function (row) {
                if (typeof row === 'string' && row.trim() !== '') {
                    scLines.push('- ' + row.trim());
                } else if (row && typeof row === 'object') {
                    var segs = [row.scenario || row.who || row.label, row.recommendation || row.choice || row.text, row.note || row.reason]
                        .map(function (v) { return asString(v).trim(); })
                        .filter(Boolean);
                    if (segs.length) {
                        scLines.push('- ' + segs.join(' — '));
                    }
                }
            });
            if (scLines.length) {
                parts.push(scLines.join('\n'));
            }
        }
        if (Array.isArray(src.links) && src.links.length > 0) {
            var lnkLines = [];
            src.links.forEach(function (lnk) {
                if (typeof lnk === 'string' && lnk.trim() !== '') {
                    lnkLines.push('- ' + lnk.trim());
                } else if (lnk && typeof lnk === 'object') {
                    var lText = asString(lnk.label || lnk.anchor || lnk.text || lnk.title).trim();
                    var lReason = asString(lnk.reason || lnk.note).trim();
                    if (lText) {
                        lnkLines.push('- ' + lText + (lReason ? ' — ' + lReason : ''));
                    }
                }
            });
            if (lnkLines.length) {
                parts.push(lnkLines.join('\n'));
            }
        }
        if (typeof src.quote === 'string' && src.quote.trim() !== '') {
            parts.push('> ' + src.quote.trim());
        }
        return asString(parts.join('\n\n'), 24000);
    }

    function createBlock(overrides, existingBlocks) {
        var src = overrides && typeof overrides === 'object' ? overrides : {};
        var rawType = src.type !== undefined ? src.type : src.block_type;
        var type = BLOCK_TYPES.indexOf(rawType) >= 0 ? rawType : 'buying_criteria';
        var rawLevel = src.level !== undefined ? src.level : src.heading_level;
        var level = Number(rawLevel) === 3 ? 3 : 2;
        var id = asString(src.id, 64).trim();
        if (!id || !/^[a-zA-Z0-9_-]+$/.test(id)) {
            id = nextBlockId(existingBlocks);
        }
        var body = extractBlockBody(src);
        if (type === 'product_cards_slot' && !body.trim()) {
            body = PRODUCT_TOKEN;
        }
        var skusSource = src.skus || src.product_skus || (src.sku ? [src.sku] : []);
        return {
            id: id,
            type: type,
            level: level,
            heading: asString(src.heading !== undefined ? src.heading : src.title, 255).trim(),
            summary: asString(src.summary !== undefined ? src.summary : src.goal, 600).trim(),
            body: body,
            skus: parseSkuTokens(skusSource)
        };
    }

    function createDefaultBlocks() {
        return [
            {
                id: 'sec-1',
                type: 'hero_lead',
                level: 2,
                heading: 'Quick Answer & Overview',
                summary: 'Lead with a clear 2-3 sentence answer and explain who this guide serves.',
                body: '',
                skus: []
            },
            {
                id: 'sec-2',
                type: 'buying_criteria',
                level: 2,
                heading: 'Key Buying Criteria',
                summary: 'Outline the trade-offs, materials, sizing, or specifications buyers should compare.',
                body: '',
                skus: []
            },
            {
                id: 'sec-3',
                type: 'product_cards_slot',
                level: 2,
                heading: 'Featured Products',
                summary: 'Inline Magento storefront product cards rendered via [blog-products].',
                body: PRODUCT_TOKEN,
                skus: []
            },
            {
                id: 'sec-4',
                type: 'care_and_faq',
                level: 2,
                heading: 'Care & Common Questions',
                summary: 'Concise Q&A pairs that help both shoppers and AI answer engines.',
                body: '',
                skus: []
            }
        ];
    }

    function createDefaultState(overrides) {
        var base = {
            version: 1,
            language: 'English',
            store_id: 0,
            brief: {
                overview: '',
                goals: '',
                target_audience: '',
                brand_voice: '',
                constraints: '',
                completeness_score: 0,
                follow_up_questions: []
            },
            seo: {
                title: '',
                author: '',
                url_key: '',
                excerpt: '',
                meta_title: '',
                meta_description: '',
                featured_image: '',
                product_skus: ''
            },
            blocks: createDefaultBlocks(),
            design: {
                preset: 'forma',
                tokens: {},
                reading_mode: false,
                show_toc: true,
                notes: ''
            },
            agent_runs: [],
            ui: {
                mode: 'brief',
                breakpoint: 'desktop',
                agent: 'strategist',
                selectedBlockId: 'sec-1'
            }
        };
        if (!overrides || typeof overrides !== 'object') {
            return base;
        }
        return normalizeState(overrides, base);
    }

    function normalizeQuestions(list) {
        if (!Array.isArray(list)) {
            return [];
        }
        return list
            .map(function (q) { return asString(q, 300).trim(); })
            .filter(Boolean)
            .slice(0, 10);
    }

    function normalizeBlocks(rawBlocks) {
        if (!Array.isArray(rawBlocks) || rawBlocks.length === 0) {
            return createDefaultBlocks();
        }
        var acc = [];
        for (var i = 0; i < rawBlocks.length; i++) {
            if (rawBlocks[i] && typeof rawBlocks[i] === 'object') {
                acc.push(createBlock(rawBlocks[i], acc));
            }
        }
        return acc.length ? acc : createDefaultBlocks();
    }

    function normalizeState(input, fallback) {
        var base = fallback ? deepClone(fallback) : createDefaultState();
        if (!input || typeof input !== 'object') {
            return base;
        }
        var src = input;
        if (typeof src.language === 'string' && LANGUAGES.indexOf(src.language) >= 0) {
            base.language = src.language;
        }
        if (src.store_id !== undefined && src.store_id !== null && src.store_id !== '') {
            var sid = parseInt(src.store_id, 10);
            if (!isNaN(sid) && sid >= 0) {
                base.store_id = sid;
            }
        }
        if (src.brief && typeof src.brief === 'object') {
            ['overview', 'goals', 'target_audience', 'brand_voice', 'constraints'].forEach(function (k) {
                if (src.brief[k] !== undefined) {
                    base.brief[k] = asString(src.brief[k], 4000);
                }
            });
            if (typeof src.brief.completeness_score === 'number' && !isNaN(src.brief.completeness_score)) {
                base.brief.completeness_score = Math.max(0, Math.min(100, Math.round(src.brief.completeness_score)));
            }
            if (Array.isArray(src.brief.follow_up_questions)) {
                base.brief.follow_up_questions = normalizeQuestions(src.brief.follow_up_questions);
            }
        }
        if (src.seo && typeof src.seo === 'object') {
            ['title', 'author', 'url_key', 'excerpt', 'meta_title', 'meta_description', 'featured_image', 'product_skus'].forEach(function (k) {
                if (src.seo[k] !== undefined) {
                    base.seo[k] = asString(src.seo[k], 2000);
                }
            });
        }
        // Support flat metadata aliases from server payloads
        ['title', 'author', 'url_key', 'excerpt', 'meta_title', 'meta_description', 'featured_image', 'product_skus'].forEach(function (k) {
            if (src[k] !== undefined && (!src.seo || src.seo[k] === undefined)) {
                base.seo[k] = asString(src[k], 2000);
            }
        });

        var rawBlocks = src.blocks || src.sections || (src.wireframe && src.wireframe.blocks) || (src.sitemap && (src.sitemap.sections || src.sitemap.nodes));
        if (Array.isArray(rawBlocks) && rawBlocks.length > 0) {
            var goalByBlockId = Object.create(null);
            if (src.sitemap && Array.isArray(src.sitemap.nodes)) {
                src.sitemap.nodes.forEach(function (node) {
                    if (node && node.block_id && typeof node.goal === 'string' && node.goal.trim()) {
                        goalByBlockId[node.block_id] = node.goal.trim();
                    }
                });
            }
            base.blocks = normalizeBlocks(rawBlocks).map(function (blk) {
                if (!blk.summary && goalByBlockId[blk.id]) {
                    blk.summary = goalByBlockId[blk.id];
                }
                return blk;
            });
        }

        if (typeof src.design_preset === 'string') {
            base.design.preset = normalizePresetId(src.design_preset);
        }
        if (src.design_tokens && typeof src.design_tokens === 'object' && !Array.isArray(src.design_tokens)) {
            base.design.tokens = deepClone(src.design_tokens);
        }
        if (src.design && typeof src.design === 'object') {
            var presetCandidate = src.design.preset !== undefined ? src.design.preset : src.design.theme;
            if (presetCandidate !== undefined) {
                base.design.preset = normalizePresetId(presetCandidate);
            }
            if (src.design.reading_mode !== undefined) {
                base.design.reading_mode = Boolean(src.design.reading_mode);
            }
            if (src.design.show_toc !== undefined) {
                base.design.show_toc = Boolean(src.design.show_toc);
            }
            if (typeof src.design.notes === 'string') {
                base.design.notes = asString(src.design.notes, 2000);
            }
        }
        if (Array.isArray(src.agent_runs)) {
            base.agent_runs = src.agent_runs.slice(-20);
        }

        if (src.ui && typeof src.ui === 'object') {
            if (STAGES.indexOf(src.ui.mode) >= 0) {
                base.ui.mode = src.ui.mode;
            }
            if (BREAKPOINTS.indexOf(src.ui.breakpoint) >= 0) {
                base.ui.breakpoint = src.ui.breakpoint;
            }
            if (AGENTS.indexOf(src.ui.agent) >= 0) {
                base.ui.agent = src.ui.agent;
            }
            if (typeof src.ui.selectedBlockId === 'string') {
                base.ui.selectedBlockId = src.ui.selectedBlockId;
            }
        }

        // Ensure selectedBlockId points to an existing block when blocks exist
        if (base.blocks.length > 0) {
            var hasSelected = base.blocks.some(function (b) { return b.id === base.ui.selectedBlockId; });
            if (!hasSelected) {
                base.ui.selectedBlockId = base.blocks[0].id;
            }
        } else {
            base.ui.selectedBlockId = '';
        }

        return base;
    }

    function parseHash(hashString, defaults) {
        var result = {};
        if (defaults && typeof defaults === 'object') {
            if (STAGES.indexOf(defaults.mode) >= 0) {
                result.mode = defaults.mode;
            }
            if (BREAKPOINTS.indexOf(defaults.breakpoint) >= 0) {
                result.breakpoint = defaults.breakpoint;
            }
            if (AGENTS.indexOf(defaults.agent) >= 0) {
                result.agent = defaults.agent;
            }
        }
        var raw = asString(hashString).trim();
        if (raw.charAt(0) === '#') {
            raw = raw.slice(1);
        }
        if (!raw) {
            return result;
        }
        raw.split('&').forEach(function (pair) {
            if (!pair) {
                return;
            }
            var eq = pair.indexOf('=');
            if (eq < 0) {
                return;
            }
            var key;
            var val;
            try {
                key = decodeURIComponent(pair.slice(0, eq)).trim();
                val = decodeURIComponent(pair.slice(eq + 1)).trim().toLowerCase();
            } catch (e) {
                return;
            }
            if (key === 'mode' && STAGES.indexOf(val) >= 0) {
                result.mode = val;
            } else if (key === 'breakpoint' && BREAKPOINTS.indexOf(val) >= 0) {
                result.breakpoint = val;
            } else if (key === 'agent') {
                if (val === 'merchandiser') {
                    result.agent = 'md';
                } else if (AGENTS.indexOf(val) >= 0) {
                    result.agent = val;
                }
            }
        });
        return result;
    }

    function serializeHash(params) {
        var src = params && typeof params === 'object' ? params : {};
        var parts = [];
        var mode = STAGES.indexOf(src.mode) >= 0 ? src.mode : 'brief';
        var breakpoint = BREAKPOINTS.indexOf(src.breakpoint) >= 0 ? src.breakpoint : 'desktop';
        var agent = AGENTS.indexOf(src.agent) >= 0 ? src.agent : 'strategist';
        parts.push('mode=' + encodeURIComponent(mode));
        parts.push('breakpoint=' + encodeURIComponent(breakpoint));
        parts.push('agent=' + encodeURIComponent(agent));
        return '#' + parts.join('&');
    }

    function scoreBrief(brief, seo) {
        var b = brief && typeof brief === 'object' ? brief : {};
        var s = seo && typeof seo === 'object' ? seo : {};
        var fieldChecks = [
            {
                key: 'overview',
                minGood: 30,
                question: 'What core problem or buying decision should this article answer first?'
            },
            {
                key: 'goals',
                minGood: 20,
                question: 'What reader or merchandising outcome should this post achieve?'
            },
            {
                key: 'target_audience',
                minGood: 15,
                question: 'Who is the primary shopper segment (experience level, budget, or use case)?'
            },
            {
                key: 'brand_voice',
                minGood: 10,
                question: 'What tone or editorial style should copy follow (e.g., concise, technical, warm)?'
            },
            {
                key: 'constraints',
                minGood: 10,
                question: 'Are there claims, regional rules, or excluded topics the team must avoid?'
            }
        ];

        var score = 0;
        var filledCount = 0;
        var suggestedQuestions = [];

        fieldChecks.forEach(function (item) {
            var val = asString(b[item.key]).trim();
            if (val.length >= item.minGood) {
                score += 18;
                filledCount++;
            } else if (val.length > 0) {
                score += 10;
                filledCount++;
                suggestedQuestions.push(item.question);
            } else {
                suggestedQuestions.push(item.question);
            }
        });

        if (asString(s.title).trim().length >= 5) {
            score += 5;
        }
        if (parseSkuTokens(s.product_skus).length > 0) {
            score += 5;
        } else {
            suggestedQuestions.push('Which catalog SKUs should be linked and highlighted in this article?');
        }

        score = Math.max(0, Math.min(100, score));
        return {
            score: score,
            filledCount: filledCount,
            totalFields: fieldChecks.length,
            suggestedQuestions: suggestedQuestions.slice(0, 5)
        };
    }

    function addBlock(state, blockInput, index) {
        var next = deepClone(state);
        var block = createBlock(blockInput, next.blocks);
        // Keep product_cards_slot unique if caller adds another: demote duplicate to product_spotlight
        if (block.type === 'product_cards_slot') {
            var hasSlot = next.blocks.some(function (b) { return b.type === 'product_cards_slot'; });
            if (hasSlot) {
                block.type = 'product_spotlight';
                if (block.body.trim() === PRODUCT_TOKEN) {
                    block.body = '';
                }
            }
        }
        if (typeof index === 'number' && index >= 0 && index <= next.blocks.length) {
            next.blocks.splice(index, 0, block);
        } else {
            next.blocks.push(block);
        }
        next.ui.selectedBlockId = block.id;
        return next;
    }

    function removeBlock(state, blockId) {
        var next = deepClone(state);
        var idx = -1;
        for (var i = 0; i < next.blocks.length; i++) {
            if (next.blocks[i].id === blockId) {
                idx = i;
                break;
            }
        }
        if (idx < 0) {
            return next;
        }
        next.blocks.splice(idx, 1);
        if (next.ui.selectedBlockId === blockId) {
            if (next.blocks.length === 0) {
                next.ui.selectedBlockId = '';
            } else {
                var nextIdx = Math.min(idx, next.blocks.length - 1);
                next.ui.selectedBlockId = next.blocks[nextIdx].id;
            }
        }
        return next;
    }

    function moveBlock(state, blockId, direction) {
        var delta = direction === 'up' || direction === -1 ? -1 : (direction === 'down' || direction === 1 ? 1 : 0);
        var next = deepClone(state);
        if (delta === 0) {
            return next;
        }
        var idx = -1;
        for (var i = 0; i < next.blocks.length; i++) {
            if (next.blocks[i].id === blockId) {
                idx = i;
                break;
            }
        }
        if (idx < 0) {
            return next;
        }
        var target = idx + delta;
        if (target < 0 || target >= next.blocks.length) {
            return next;
        }
        var tmp = next.blocks[idx];
        next.blocks[idx] = next.blocks[target];
        next.blocks[target] = tmp;
        return next;
    }

    function updateBlock(state, blockId, updates) {
        var next = deepClone(state);
        if (!updates || typeof updates !== 'object') {
            return next;
        }
        for (var i = 0; i < next.blocks.length; i++) {
            if (next.blocks[i].id === blockId) {
                var current = next.blocks[i];
                if (updates.type !== undefined && BLOCK_TYPES.indexOf(updates.type) >= 0) {
                    if (updates.type === 'product_cards_slot') {
                        // Ensure no other block holds product_cards_slot
                        for (var j = 0; j < next.blocks.length; j++) {
                            if (j !== i && next.blocks[j].type === 'product_cards_slot') {
                                next.blocks[j].type = 'product_spotlight';
                                if (next.blocks[j].body.trim() === PRODUCT_TOKEN) {
                                    next.blocks[j].body = '';
                                }
                            }
                        }
                    }
                    current.type = updates.type;
                }
                if (updates.level !== undefined) {
                    current.level = Number(updates.level) === 3 ? 3 : 2;
                }
                if (updates.heading !== undefined) {
                    current.heading = asString(updates.heading, 255);
                }
                if (updates.summary !== undefined) {
                    current.summary = asString(updates.summary, 600);
                }
                if (updates.body !== undefined) {
                    current.body = asString(updates.body, 24000);
                }
                if (updates.skus !== undefined) {
                    current.skus = parseSkuTokens(updates.skus);
                }
                break;
            }
        }
        return next;
    }

    function slugifyHeading(text, fallbackIndex) {
        var slug = asString(text)
            .toLowerCase()
            .replace(/[^a-z0-9\u00c0-\u024f\u1100-\u11ff\u3130-\u318f\uac00-\ud7af\u3040-\u30ff\u4e00-\u9fff]+/g, '-')
            .replace(/^-+|-+$/g, '');
        return slug || ('section-' + (fallbackIndex + 1));
    }

    function stripDuplicateProductTokens(text) {
        return asString(text).split(PRODUCT_TOKEN).join('').trim();
    }

    function compileBodySegments(bodyText, slotState) {
        var chunks = asString(bodyText)
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .split(/\n{2,}/);
        var htmlParts = [];

        for (var i = 0; i < chunks.length; i++) {
            var chunk = chunks[i].trim();
            if (!chunk) {
                continue;
            }
            if (chunk === PRODUCT_TOKEN) {
                if (!slotState.emitted) {
                    htmlParts.push('<p>' + PRODUCT_TOKEN + '</p>');
                    slotState.emitted = true;
                }
                continue;
            }
            var lines = chunk.split('\n').map(function (line) { return line.trim(); }).filter(Boolean);
            var isBulletList = lines.length > 0 && lines.every(function (line) {
                return /^[-*•]\s+/.test(line);
            });
            var isOrderedList = !isBulletList && lines.length > 0 && lines.every(function (line) {
                return /^\d+[.)]\s+/.test(line);
            });

            if (isBulletList) {
                var ulItems = [];
                for (var u = 0; u < lines.length; u++) {
                    var liText = stripDuplicateProductTokens(lines[u].replace(/^[-*•]\s+/, ''));
                    if (liText) {
                        ulItems.push('<li>' + escapeHtml(liText) + '</li>');
                    }
                }
                if (ulItems.length) {
                    htmlParts.push('<ul>' + ulItems.join('') + '</ul>');
                }
                continue;
            }

            if (isOrderedList) {
                var olItems = [];
                for (var o = 0; o < lines.length; o++) {
                    var oliText = stripDuplicateProductTokens(lines[o].replace(/^\d+[.)]\s+/, ''));
                    if (oliText) {
                        olItems.push('<li>' + escapeHtml(oliText) + '</li>');
                    }
                }
                if (olItems.length) {
                    htmlParts.push('<ol>' + olItems.join('') + '</ol>');
                }
                continue;
            }

            if (chunk.indexOf(PRODUCT_TOKEN) >= 0) {
                var subParts = chunk.split(PRODUCT_TOKEN);
                for (var p = 0; p < subParts.length; p++) {
                    var textSeg = subParts[p].trim();
                    if (textSeg) {
                        htmlParts.push('<p>' + escapeHtml(textSeg).replace(/\n/g, '<br/>') + '</p>');
                    }
                    if (p < subParts.length - 1 && !slotState.emitted) {
                        htmlParts.push('<p>' + PRODUCT_TOKEN + '</p>');
                        slotState.emitted = true;
                    }
                }
                continue;
            }

            if (chunk.charAt(0) === '>') {
                var quoteText = lines.map(function (l) { return l.replace(/^>\s?/, ''); }).join('\n').trim();
                if (quoteText) {
                    htmlParts.push('<blockquote><p>' + escapeHtml(quoteText).replace(/\n/g, '<br/>') + '</p></blockquote>');
                }
                continue;
            }

            htmlParts.push('<p>' + escapeHtml(chunk).replace(/\n/g, '<br/>') + '</p>');
        }

        return htmlParts;
    }

    /**
     * Compile structured wireframe blocks into strictly escaped safe HTML.
     * Guarantees at most ONE <p>[blog-products]</p> placeholder across the entire output.
     */
    function compileWireframeHtml(blocks) {
        var list = Array.isArray(blocks) ? blocks : [];
        var parts = [];
        var slotState = { emitted: false };

        for (var i = 0; i < list.length; i++) {
            var block = list[i];
            if (!block || typeof block !== 'object') {
                continue;
            }
            var tag = Number(block.level) === 3 ? 'h3' : 'h2';
            var heading = asString(block.heading).trim();
            if (heading) {
                parts.push('<' + tag + '>' + escapeHtml(heading) + '</' + tag + '>');
            }
            if (block.type === 'product_cards_slot') {
                if (!slotState.emitted) {
                    parts.push('<p>' + PRODUCT_TOKEN + '</p>');
                    slotState.emitted = true;
                }
                var extraText = stripDuplicateProductTokens(block.body);
                if (extraText) {
                    parts = parts.concat(compileBodySegments(extraText, slotState));
                }
                continue;
            }
            var body = asString(block.body).trim();
            if (body) {
                parts = parts.concat(compileBodySegments(body, slotState));
            }
        }

        return parts.join('\n\n');
    }

    function byteLengthUtf8(str) {
        if (typeof TextEncoder !== 'undefined') {
            return new TextEncoder().encode(str).length;
        }
        return unescape(encodeURIComponent(str)).length;
    }

    function computeContentStats(html, blocks) {
        var markup = asString(html);
        var plain = markup.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
        var words = plain ? plain.split(' ').length : 0;
        var headingMatches = markup.match(/<h[2-4]\b[^>]*>/gi);
        var blockList = Array.isArray(blocks) ? blocks : [];
        return {
            bytes: byteLengthUtf8(markup),
            chars: markup.length,
            words: words,
            headings: headingMatches ? headingMatches.length : 0,
            blockCount: blockList.length,
            hasProductSlot: markup.indexOf('<p>' + PRODUCT_TOKEN + '</p>') >= 0
        };
    }

    /**
     * Build a sandboxed srcdoc HTML document matching real Forma storefront markup & CSS.
     */
    function buildPreviewSrcdoc(state, options) {
        var s = normalizeState(state);
        var opts = options && typeof options === 'object' ? options : {};
        var cssUrls = Array.isArray(opts.formaCssUrls) ? opts.formaCssUrls : [];
        var catalogItems = Array.isArray(opts.catalogItems) ? opts.catalogItems : [];
        var themeAttr = presetToThemeAttr(s.design.preset);
        var readingClass = s.design.reading_mode ? ' blog-post-view--reading' : '';
        var compiledHtml = compileWireframeHtml(s.blocks);
        var stats = computeContentStats(compiledHtml, s.blocks);
        var readMinutes = Math.max(1, Math.ceil(stats.words / 220));
        var skus = parseSkuTokens(s.seo.product_skus);

        var cssLinks = cssUrls
            .map(sanitizeUrl)
            .filter(Boolean)
            .map(function (href) {
                return '<link rel="stylesheet" href="' + escapeAttr(href) + '"/>';
            })
            .join('\n');

        var tocHtml = '';
        if (s.design.show_toc) {
            var tocItems = [];
            for (var i = 0; i < s.blocks.length; i++) {
                var blk = s.blocks[i];
                if (blk && asString(blk.heading).trim()) {
                    var hid = slugifyHeading(blk.heading, i);
                    var lvl = Number(blk.level) === 3 ? 3 : 2;
                    tocItems.push(
                        '<li class="blog-toc__item blog-toc__item--h' + lvl + '">' +
                        '<a href="#' + escapeAttr(hid) + '">' + escapeHtml(blk.heading) + '</a></li>'
                    );
                }
            }
            if (tocItems.length >= 2) {
                tocHtml = '<nav class="blog-toc" aria-label="Table of contents">' +
                    '<p class="blog-toc__title">On this page</p>' +
                    '<ol class="blog-toc__list">' + tocItems.join('') + '</ol>' +
                    '</nav>';
            }
        }

        // Render product cards preview for [blog-products]
        var cards = catalogItems.length
            ? catalogItems.slice(0, 6)
            : skus.slice(0, 6).map(function (token) {
                return { name: token.replace(/^(sku:|id:)/i, ''), sku: token, price: 'Catalog price' };
            });

        var productSlotHtml = '';
        if (cards.length > 0) {
            var cardItemsHtml = cards.map(function (item) {
                return '<li class="blog-product-card">' +
                    '<div class="blog-product-heading"><span>' + escapeHtml(item.name || item.sku) + '</span></div>' +
                    '<div class="blog-product-price"><span class="price">' + escapeHtml(item.price || item.sku) + '</span></div>' +
                    '<button type="button" class="action primary" disabled>Add to Cart</button>' +
                    '</li>';
            }).join('');
            productSlotHtml = '<section class="blog-related-products">' +
                '<h2>Related products</h2>' +
                '<ul class="blog-related-products-list">' + cardItemsHtml + '</ul>' +
                '</section>';
        } else {
            productSlotHtml = '<section class="blog-related-products">' +
                '<h2>Related products</h2>' +
                '<p class="blog-product-unavailable">Link SKUs in Brief or Sitemap to render Magento product cards here.</p>' +
                '</section>';
        }

        var renderedBody = compiledHtml;
        if (renderedBody.indexOf('<p>' + PRODUCT_TOKEN + '</p>') >= 0) {
            renderedBody = renderedBody.replace('<p>' + PRODUCT_TOKEN + '</p>', productSlotHtml);
        } else if (cards.length > 0) {
            renderedBody += '\n' + productSlotHtml;
        }
        if (!renderedBody.trim()) {
            renderedBody = '<p>Start drafting sections in Sitemap or Wireframe to preview your Forma layout.</p>';
        }

        var safeImage = sanitizeUrl(s.seo.featured_image);
        var featuredHtml = safeImage
            ? '<p class="blog-featured-image"><img src="' + escapeAttr(safeImage) + '" alt="' + escapeAttr(s.seo.title || '') + '"/></p>'
            : '';

        var titleText = asString(s.seo.title).trim() || 'Untitled Blog Article';
        var authorText = asString(s.seo.author).trim();
        var metaParts = [];
        if (authorText) {
            metaParts.push('<span class="blog-author">By ' + escapeHtml(authorText) + '</span>');
        }
        metaParts.push('<span class="blog-reading-time">' + readMinutes + ' min read</span>');

        var tokenCss = '';
        if (s.design.tokens && typeof s.design.tokens === 'object') {
            var tokenDecls = [];
            Object.keys(s.design.tokens).forEach(function (prop) {
                var val = asString(s.design.tokens[prop]).trim();
                if (/^--blog-[a-z0-9-]+$/.test(prop) && /^#[0-9a-fA-F]{3,6}$/.test(val)) {
                    tokenDecls.push(prop + ':' + val + ';');
                }
            });
            if (tokenDecls.length) {
                tokenCss = '.blogarticle-ui{' + tokenDecls.join('') + '}';
            }
        }

        return '<!DOCTYPE html>' +
            '<html lang="en"><head><meta charset="utf-8"/>' +
            '<meta name="viewport" content="width=device-width, initial-scale=1"/>' +
            '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'self\' \'unsafe-inline\' https: http:; img-src \'self\' data: https: http:; font-src \'self\' https: http: data:;"/>' +
            cssLinks +
            '<style>body{margin:0;padding:24px 20px 48px;background:var(--blog-paper,#faf9f9);}' + tokenCss + '</style>' +
            '</head><body class="blogarticle-page">' +
            '<div class="blogarticle-ui blog-post-view' + readingClass + '"' +
            (themeAttr ? ' data-blog-theme="' + escapeAttr(themeAttr) + '"' : '') + '>' +
            '<p class="blog-back"><span>&larr; Back to blog</span><span>Forma Preview</span></p>' +
            '<article class="blog-post">' +
            '<h1>' + escapeHtml(titleText) + '</h1>' +
            '<p class="blog-meta">' + metaParts.join(' ') + '</p>' +
            featuredHtml +
            tocHtml +
            '<div class="content">' + renderedBody + '</div>' +
            '</article>' +
            '</div></body></html>';
    }

    function truncatePreview(value, maxLen) {
        var str = asString(value).replace(/\s+/g, ' ').trim();
        if (str.length <= maxLen) {
            return str;
        }
        return str.slice(0, maxLen - 1) + '…';
    }

    function normalizeBriefPatch(rawBrief) {
        if (!rawBrief || typeof rawBrief !== 'object') {
            return {};
        }
        var mapped = {};
        if (typeof rawBrief.overview === 'string') {
            mapped.overview = rawBrief.overview;
        } else {
            var overviewParts = [];
            if (typeof rawBrief.topic === 'string' && rawBrief.topic.trim()) {
                overviewParts.push(rawBrief.topic.trim());
            }
            if (typeof rawBrief.angle === 'string' && rawBrief.angle.trim()) {
                overviewParts.push(rawBrief.angle.trim());
            }
            if (overviewParts.length) {
                mapped.overview = overviewParts.join(' — ');
            }
        }
        if (typeof rawBrief.goals === 'string') {
            mapped.goals = rawBrief.goals;
        } else if (typeof rawBrief.search_intent === 'string' && rawBrief.search_intent.trim()) {
            mapped.goals = rawBrief.search_intent.trim();
        }
        if (typeof rawBrief.target_audience === 'string') {
            mapped.target_audience = rawBrief.target_audience;
        } else if (typeof rawBrief.audience === 'string' && rawBrief.audience.trim()) {
            mapped.target_audience = rawBrief.audience.trim();
        }
        if (typeof rawBrief.brand_voice === 'string') {
            mapped.brand_voice = rawBrief.brand_voice;
        } else if (typeof rawBrief.tone === 'string' && rawBrief.tone.trim()) {
            mapped.brand_voice = rawBrief.tone.trim();
        }
        if (typeof rawBrief.constraints === 'string') {
            mapped.constraints = rawBrief.constraints;
        }
        if (typeof rawBrief.completeness_score === 'number' && !isNaN(rawBrief.completeness_score)) {
            mapped.completeness_score = rawBrief.completeness_score;
        }
        if (Array.isArray(rawBrief.follow_up_questions)) {
            mapped.follow_up_questions = rawBrief.follow_up_questions;
        } else if (Array.isArray(rawBrief.key_questions)) {
            mapped.follow_up_questions = rawBrief.key_questions;
        }
        if (Array.isArray(rawBrief.target_skus) && rawBrief.target_skus.length) {
            mapped._target_skus = parseSkuTokens(rawBrief.target_skus).join(', ');
        }
        if (typeof rawBrief.language === 'string' && LANGUAGES.indexOf(rawBrief.language) >= 0) {
            mapped._language = rawBrief.language;
        }
        return mapped;
    }

    /**
     * Produce a human-readable diff preview of what applyAgentPatch will change.
     */
    function summarizePatchDiff(state, patch) {
        var diffs = [];
        if (!patch || typeof patch !== 'object') {
            return diffs;
        }
        var current = normalizeState(state);

        if (patch.brief && typeof patch.brief === 'object') {
            var nb = normalizeBriefPatch(patch.brief);
            ['overview', 'goals', 'target_audience', 'brand_voice', 'constraints'].forEach(function (field) {
                if (typeof nb[field] === 'string' && nb[field] !== current.brief[field]) {
                    diffs.push({
                        field: 'brief.' + field,
                        label: 'Brief · ' + field.replace(/_/g, ' '),
                        before: truncatePreview(current.brief[field], 90),
                        after: truncatePreview(nb[field], 90)
                    });
                }
            });
            if (typeof nb.completeness_score === 'number') {
                diffs.push({
                    field: 'brief.completeness_score',
                    label: 'Brief completeness score',
                    before: String(current.brief.completeness_score) + '/100',
                    after: String(Math.max(0, Math.min(100, Math.round(nb.completeness_score)))) + '/100'
                });
            }
            if (Array.isArray(nb.follow_up_questions) && nb.follow_up_questions.length) {
                diffs.push({
                    field: 'brief.follow_up_questions',
                    label: 'Follow-up questions',
                    before: current.brief.follow_up_questions.length + ' items',
                    after: nb.follow_up_questions.length + ' items'
                });
            }
        }

        var seoSource = Object.assign({}, patch.seo && typeof patch.seo === 'object' ? patch.seo : {});
        ['title', 'author', 'url_key', 'excerpt', 'meta_title', 'meta_description'].forEach(function (field) {
            if (typeof patch[field] === 'string' && seoSource[field] === undefined) {
                seoSource[field] = patch[field];
            }
        });
        if (typeof patch.url_key_suggestion === 'string' && seoSource.url_key === undefined) {
            seoSource.url_key = patch.url_key_suggestion;
        }
        if (Array.isArray(patch.product_skus)) {
            seoSource.product_skus = parseSkuTokens(patch.product_skus).join(', ');
        } else if (typeof patch.product_skus === 'string' && seoSource.product_skus === undefined) {
            seoSource.product_skus = patch.product_skus;
        }
        Object.keys(seoSource).forEach(function (field) {
            if (typeof seoSource[field] === 'string' && current.seo[field] !== undefined && seoSource[field] !== current.seo[field]) {
                diffs.push({
                    field: 'seo.' + field,
                    label: 'SEO / Post · ' + field.replace(/_/g, ' '),
                    before: truncatePreview(current.seo[field], 90),
                    after: truncatePreview(seoSource[field], 90)
                });
            }
        });

        var incomingBlocks = patch.blocks || patch.sections || (patch.wireframe && patch.wireframe.blocks) || (patch.sitemap && (patch.sitemap.sections || patch.sitemap.nodes));
        if (Array.isArray(incomingBlocks) && incomingBlocks.length > 0) {
            diffs.push({
                field: 'blocks',
                label: 'Sitemap & Wireframe sections',
                before: current.blocks.length + ' sections',
                after: incomingBlocks.length + ' sections'
            });
        }

        if (Array.isArray(patch.block_updates) && patch.block_updates.length > 0) {
            diffs.push({
                field: 'block_updates',
                label: 'Updated wireframe blocks',
                before: current.blocks.length + ' blocks',
                after: patch.block_updates.length + ' block updates'
            });
        }

        var singleBlock = patch.block_update || patch.update_block;
        if (singleBlock && typeof singleBlock === 'object' && singleBlock.id) {
            var existing = null;
            for (var i = 0; i < current.blocks.length; i++) {
                if (current.blocks[i].id === singleBlock.id) {
                    existing = current.blocks[i];
                    break;
                }
            }
            diffs.push({
                field: 'block.' + singleBlock.id,
                label: 'Block · ' + (singleBlock.heading || (existing && existing.heading) || singleBlock.id),
                before: truncatePreview(existing ? existing.body : '', 90),
                after: truncatePreview(singleBlock.body !== undefined ? singleBlock.body : (singleBlock.heading || ''), 90)
            });
        }

        if (Array.isArray(patch.internal_links) && patch.internal_links.length > 0) {
            diffs.push({
                field: 'internal_links',
                label: 'Internal Links section',
                before: 'Current links',
                after: patch.internal_links.length + ' verified internal links'
            });
        }

        if (Array.isArray(patch.claim_findings) && patch.claim_findings.length > 0) {
            patch.claim_findings.slice(0, 6).forEach(function (f, idx) {
                diffs.push({
                    field: 'claim_finding.' + idx,
                    label: 'MD Claim Audit' + (f.sku ? ' (' + f.sku + ')' : ''),
                    before: truncatePreview(f.quote || f.issue, 90),
                    after: truncatePreview(f.suggested_fix || f.issue, 90)
                });
            });
        }

        if (Array.isArray(patch.refresh_actions) && patch.refresh_actions.length > 0) {
            patch.refresh_actions.slice(0, 6).forEach(function (item, idx) {
                diffs.push({
                    field: 'refresh_action.' + idx,
                    label: 'Day-2 Refresh [' + asString(item.priority || 'medium').toUpperCase() + ']',
                    before: truncatePreview(item.finding || '', 90),
                    after: truncatePreview(item.action || '', 90)
                });
            });
        }

        if (patch.product_slot_position !== undefined) {
            diffs.push({
                field: 'product_slot_position',
                label: '[blog-products] Slot Placement',
                before: 'Current order',
                after: String(patch.product_slot_position)
            });
        }

        if (typeof patch.design_preset === 'string') {
            var normTopPreset = normalizePresetId(patch.design_preset);
            if (normTopPreset !== current.design.preset) {
                diffs.push({
                    field: 'design.preset',
                    label: 'Forma Design Preset',
                    before: current.design.preset,
                    after: normTopPreset
                });
            }
        }
        if (Array.isArray(patch.layout_notes) && patch.layout_notes.length > 0) {
            diffs.push({
                field: 'design.notes',
                label: 'Forma Design Notes',
                before: truncatePreview(current.design.notes, 90),
                after: truncatePreview(patch.layout_notes.join(' · '), 90)
            });
        }
        if (patch.design && typeof patch.design === 'object') {
            var nextPreset = patch.design.preset !== undefined ? patch.design.preset : patch.design.theme;
            if (nextPreset !== undefined) {
                var norm = normalizePresetId(nextPreset);
                if (norm !== current.design.preset) {
                    diffs.push({
                        field: 'design.preset',
                        label: 'Forma Design Preset',
                        before: current.design.preset,
                        after: norm
                    });
                }
            }
            if (typeof patch.design.notes === 'string' && patch.design.notes !== current.design.notes) {
                diffs.push({
                    field: 'design.notes',
                    label: 'Design audit notes',
                    before: truncatePreview(current.design.notes, 90),
                    after: truncatePreview(patch.design.notes, 90)
                });
            }
        }

        if (typeof patch.language === 'string' && LANGUAGES.indexOf(patch.language) >= 0 && patch.language !== current.language) {
            diffs.push({
                field: 'language',
                label: 'Output language',
                before: current.language,
                after: patch.language
            });
        }

        return diffs;
    }

    /**
     * Apply a structured agent patch immutably, returning { nextState, previousState, changes }.
     */
    function applyAgentPatch(state, patch) {
        var previousState = normalizeState(state);
        var nextState = deepClone(previousState);
        var changes = [];

        if (!patch || typeof patch !== 'object') {
            return { nextState: nextState, previousState: previousState, changes: changes };
        }

        if (patch.brief && typeof patch.brief === 'object') {
            var nb = normalizeBriefPatch(patch.brief);
            ['overview', 'goals', 'target_audience', 'brand_voice', 'constraints'].forEach(function (field) {
                if (typeof nb[field] === 'string') {
                    var cleaned = asString(nb[field], 4000);
                    if (cleaned !== nextState.brief[field]) {
                        nextState.brief[field] = cleaned;
                        changes.push('Updated brief ' + field.replace(/_/g, ' '));
                    }
                }
            });
            if (typeof nb.completeness_score === 'number' && !isNaN(nb.completeness_score)) {
                var score = Math.max(0, Math.min(100, Math.round(nb.completeness_score)));
                if (score !== nextState.brief.completeness_score) {
                    nextState.brief.completeness_score = score;
                    changes.push('Updated completeness score to ' + score + '/100');
                }
            }
            if (Array.isArray(nb.follow_up_questions)) {
                nextState.brief.follow_up_questions = normalizeQuestions(nb.follow_up_questions);
                changes.push('Updated follow-up questions (' + nextState.brief.follow_up_questions.length + ')');
            }
            if (nb._target_skus && nb._target_skus !== nextState.seo.product_skus) {
                nextState.seo.product_skus = nb._target_skus;
                changes.push('Updated product skus');
            }
            if (nb._language && nb._language !== nextState.language) {
                nextState.language = nb._language;
                changes.push('Set output language to ' + nb._language);
            }
        }

        var seoPatch = Object.assign({}, patch.seo && typeof patch.seo === 'object' ? patch.seo : {});
        ['title', 'author', 'url_key', 'excerpt', 'meta_title', 'meta_description'].forEach(function (field) {
            if (typeof patch[field] === 'string' && seoPatch[field] === undefined) {
                seoPatch[field] = patch[field];
            }
        });
        if (typeof patch.url_key_suggestion === 'string' && seoPatch.url_key === undefined) {
            seoPatch.url_key = patch.url_key_suggestion;
        }
        if (Array.isArray(patch.product_skus)) {
            seoPatch.product_skus = parseSkuTokens(patch.product_skus).join(', ');
        } else if (typeof patch.product_skus === 'string' && seoPatch.product_skus === undefined) {
            seoPatch.product_skus = patch.product_skus;
        }
        ['title', 'author', 'url_key', 'excerpt', 'meta_title', 'meta_description', 'product_skus'].forEach(function (field) {
            if (typeof seoPatch[field] === 'string') {
                var maxLen = field === 'excerpt' ? 1024 : (field === 'meta_description' ? 512 : 255);
                var cleanedSeo = asString(seoPatch[field], maxLen);
                if (cleanedSeo !== nextState.seo[field]) {
                    nextState.seo[field] = cleanedSeo;
                    changes.push('Updated ' + field.replace(/_/g, ' '));
                }
            }
        });

        var incomingBlocks = patch.blocks || patch.sections || (patch.wireframe && patch.wireframe.blocks) || (patch.sitemap && (patch.sitemap.sections || patch.sitemap.nodes));
        if (Array.isArray(incomingBlocks) && incomingBlocks.length > 0) {
            var seenSlot = false;
            var normalized = normalizeBlocks(incomingBlocks).map(function (blk) {
                if (blk.type === 'product_cards_slot') {
                    if (seenSlot) {
                        blk.type = 'product_spotlight';
                        if (blk.body.trim() === PRODUCT_TOKEN) {
                            blk.body = '';
                        }
                    } else {
                        seenSlot = true;
                        if (!blk.body.trim()) {
                            blk.body = PRODUCT_TOKEN;
                        }
                    }
                }
                return blk;
            });
            nextState.blocks = normalized;
            if (!nextState.blocks.some(function (b) { return b.id === nextState.ui.selectedBlockId; })) {
                nextState.ui.selectedBlockId = nextState.blocks[0] ? nextState.blocks[0].id : '';
            }
            changes.push('Updated ' + normalized.length + ' wireframe blocks');
        }

        if (Array.isArray(patch.block_updates) && patch.block_updates.length > 0) {
            patch.block_updates.forEach(function (upd) {
                if (!upd || typeof upd !== 'object') {
                    return;
                }
                var normUpd = createBlock(upd, nextState.blocks);
                var matched = false;
                for (var bi = 0; bi < nextState.blocks.length; bi++) {
                    if (nextState.blocks[bi].id === normUpd.id) {
                        nextState.blocks[bi] = normUpd;
                        matched = true;
                        break;
                    }
                }
                if (!matched) {
                    nextState.blocks.push(normUpd);
                }
            });
            changes.push('Applied ' + patch.block_updates.length + ' block updates');
        }

        var singleBlock = patch.block_update || patch.update_block;
        if (singleBlock && typeof singleBlock === 'object' && singleBlock.id) {
            var beforeJson = JSON.stringify(nextState.blocks);
            nextState = updateBlock(nextState, singleBlock.id, singleBlock);
            if (JSON.stringify(nextState.blocks) !== beforeJson) {
                changes.push('Updated block ' + singleBlock.id);
            }
        }

        if (Array.isArray(patch.internal_links) && patch.internal_links.length > 0) {
            var linkBody = patch.internal_links.map(function (lnk) {
                var anchor = asString(lnk.anchor || lnk.label || lnk.url_key).trim();
                var key = asString(lnk.url_key).trim();
                var reason = asString(lnk.reason).trim();
                return '- ' + anchor + (key ? ' (/blog/' + key + ')' : '') + (reason ? ' — ' + reason : '');
            }).join('\n');
            var linkIdx = -1;
            for (var li = 0; li < nextState.blocks.length; li++) {
                if (nextState.blocks[li].type === 'internal_links') {
                    linkIdx = li;
                    break;
                }
            }
            if (linkIdx >= 0) {
                nextState.blocks[linkIdx].body = linkBody;
            } else {
                nextState = addBlock(nextState, {
                    type: 'internal_links',
                    heading: 'Related Guides',
                    summary: 'Suggested internal links verified against published posts.',
                    body: linkBody
                });
            }
            changes.push('Updated internal links section');
        }

        if (patch.product_slot_position !== undefined) {
            var slotIdx = -1;
            for (var si = 0; si < nextState.blocks.length; si++) {
                if (nextState.blocks[si].type === 'product_cards_slot') {
                    slotIdx = si;
                    break;
                }
            }
            var slotBlock = slotIdx >= 0
                ? nextState.blocks.splice(slotIdx, 1)[0]
                : createBlock({ type: 'product_cards_slot', heading: 'Featured Products', body: PRODUCT_TOKEN }, nextState.blocks);
            var targetIdx = nextState.blocks.length;
            if (patch.product_slot_position === 'after_intro') {
                targetIdx = Math.min(1, nextState.blocks.length);
            } else if (patch.product_slot_position === 'mid_article') {
                targetIdx = Math.max(1, Math.floor(nextState.blocks.length / 2));
            } else if (patch.product_slot_position === 'before_faq') {
                targetIdx = Math.max(0, nextState.blocks.length - 1);
            } else if (typeof patch.product_slot_position === 'number') {
                targetIdx = Math.max(0, Math.min(nextState.blocks.length, patch.product_slot_position));
            }
            nextState.blocks.splice(targetIdx, 0, slotBlock);
            changes.push('Moved [blog-products] slot to ' + String(patch.product_slot_position));
        }

        if (typeof patch.design_preset === 'string') {
            var normalizedTopPreset = normalizePresetId(patch.design_preset);
            if (normalizedTopPreset !== nextState.design.preset) {
                nextState.design.preset = normalizedTopPreset;
                changes.push('Switched Forma preset to ' + normalizedTopPreset);
            }
        }
        if (patch.design_tokens && typeof patch.design_tokens === 'object' && !Array.isArray(patch.design_tokens)) {
            nextState.design.tokens = deepClone(patch.design_tokens);
            changes.push('Updated Forma token overrides');
        }
        if (Array.isArray(patch.layout_notes) && patch.layout_notes.length > 0) {
            nextState.design.notes = patch.layout_notes.map(function (n) { return asString(n, 320).trim(); }).filter(Boolean).join('\n');
            changes.push('Updated design audit notes');
        }
        if (patch.design && typeof patch.design === 'object') {
            var presetCandidate = patch.design.preset !== undefined ? patch.design.preset : patch.design.theme;
            if (presetCandidate !== undefined) {
                var normalizedPreset = normalizePresetId(presetCandidate);
                if (normalizedPreset !== nextState.design.preset) {
                    nextState.design.preset = normalizedPreset;
                    changes.push('Switched Forma preset to ' + normalizedPreset);
                }
            }
            if (patch.design.reading_mode !== undefined) {
                nextState.design.reading_mode = Boolean(patch.design.reading_mode);
            }
            if (patch.design.show_toc !== undefined) {
                nextState.design.show_toc = Boolean(patch.design.show_toc);
            }
            if (typeof patch.design.notes === 'string' && patch.design.notes !== nextState.design.notes) {
                nextState.design.notes = asString(patch.design.notes, 2000);
                changes.push('Updated design notes');
            }
        }

        if (typeof patch.language === 'string' && LANGUAGES.indexOf(patch.language) >= 0 && patch.language !== nextState.language) {
            nextState.language = patch.language;
            changes.push('Set output language to ' + patch.language);
        }

        return {
            nextState: nextState,
            previousState: previousState,
            changes: changes
        };
    }

    /**
     * Serialize state to the exact persistence format expected by StateRepository::save().
     */
    function serializeStateForSave(state) {
        var s = normalizeState(state);
        return {
            version: 1,
            language: s.language,
            store_id: s.store_id,
            brief: deepClone(s.brief),
            seo: deepClone(s.seo),
            sitemap: {
                nodes: s.blocks.map(function (b, i) {
                    return {
                        id: 'node-' + (i + 1),
                        title: b.heading,
                        level: b.level,
                        block_id: b.id,
                        goal: b.summary,
                        type: b.type,
                        skus: b.skus.slice()
                    };
                })
            },
            wireframe: {
                blocks: s.blocks.map(function (b) {
                    return {
                        id: b.id,
                        type: b.type,
                        heading: b.heading,
                        heading_level: b.level,
                        body: b.body,
                        sku: b.skus[0] || '',
                        skus: b.skus.slice()
                    };
                })
            },
            design_preset: s.design.preset,
            design_tokens: deepClone(s.design.tokens || {}),
            design: deepClone(s.design),
            agent_runs: Array.isArray(s.agent_runs) ? s.agent_runs.slice(-20) : []
        };
    }

    function pushUndo(stack, snapshot, limit) {
        var maxItems = typeof limit === 'number' && limit > 0 ? limit : 20;
        var next = Array.isArray(stack) ? stack.slice() : [];
        next.push(deepClone(snapshot));
        if (next.length > maxItems) {
            next = next.slice(next.length - maxItems);
        }
        return next;
    }

    function popUndo(stack) {
        if (!Array.isArray(stack) || stack.length === 0) {
            return { snapshot: null, stack: [] };
        }
        var next = stack.slice(0, stack.length - 1);
        var snapshot = deepClone(stack[stack.length - 1]);
        return { snapshot: snapshot, stack: next };
    }

    return {
        STAGES: STAGES,
        BREAKPOINTS: BREAKPOINTS,
        BREAKPOINT_WIDTHS: BREAKPOINT_WIDTHS,
        AGENTS: AGENTS,
        BLOCK_TYPES: BLOCK_TYPES,
        BLOCK_TYPE_LABELS: BLOCK_TYPE_LABELS,
        LANGUAGES: LANGUAGES,
        PRODUCT_TOKEN: PRODUCT_TOKEN,
        DEFAULT_PRESETS: DEFAULT_PRESETS,
        AGENT_QUICK_ACTIONS: AGENT_QUICK_ACTIONS,
        toBackendAgentId: toBackendAgentId,
        resolveBackendStage: resolveBackendStage,
        deepClone: deepClone,
        escapeHtml: escapeHtml,
        escapeAttr: escapeAttr,
        sanitizeUrl: sanitizeUrl,
        parseSkuTokens: parseSkuTokens,
        toggleSkuToken: toggleSkuToken,
        formatSkuToken: formatSkuToken,
        normalizePresetId: normalizePresetId,
        presetToThemeAttr: presetToThemeAttr,
        createBlock: createBlock,
        createDefaultBlocks: createDefaultBlocks,
        createDefaultState: createDefaultState,
        normalizeState: normalizeState,
        parseHash: parseHash,
        serializeHash: serializeHash,
        scoreBrief: scoreBrief,
        addBlock: addBlock,
        removeBlock: removeBlock,
        moveBlock: moveBlock,
        updateBlock: updateBlock,
        compileWireframeHtml: compileWireframeHtml,
        computeContentStats: computeContentStats,
        buildPreviewSrcdoc: buildPreviewSrcdoc,
        summarizePatchDiff: summarizePatchDiff,
        applyAgentPatch: applyAgentPatch,
        serializeStateForSave: serializeStateForSave,
        pushUndo: pushUndo,
        popUndo: popUndo
    };
}));
