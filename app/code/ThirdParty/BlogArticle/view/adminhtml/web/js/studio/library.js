define(['ThirdParty_BlogArticle/js/studio/studio-core', 'mage/translate'], function (Core, $t) {
    'use strict';

    var starters = {
        compare: [['buying_criteria', $t('What matters most?')], ['product_cards_slot', $t('Compare the options')],
            ['scenario_matrix', $t('Which one fits your routine?')]],
        starter: [['hero_lead', $t('Who is this for?')], ['buying_criteria', $t('Three things to check')],
            ['product_cards_slot', $t('Our starting picks')], ['care_and_faq', $t('Common questions')]],
        kit: [['rich_section', $t('Start with the essentials')], ['product_spotlight', $t('The core product')],
            ['product_cards_slot', $t('Select the pieces')], ['care_and_faq', $t('Check compatibility')]]
    };

    function linked(id) {
        return /^lib-([0-9]+)-v([0-9]+)-/.exec(id);
    }

    function freshId(used, base) {
        var id = base, i = 1;
        while (used.has(id)) {id = base + '-' + i++;}
        used.add(id);
        return id;
    }

    function append(blocks, source, pattern) {
        var result = blocks.slice();
        source.forEach(function (raw) {
            if (raw.type === 'product_cards_slot' && result.some(function (b) {return b.type === raw.type;})) {
                return;
            }
            var block = Core.createBlock(Object.assign({}, raw, {id: ''}), result);
            if (pattern) {
                block.id = freshId(new Set(result.map(function (b) {return b.id;})),
                    'lib-' + pattern.pattern_id + '-v' + pattern.version + '-' + block.id);
            }
            result.push(block);
        });
        if (result.length > 50 || blocks.length === result.length) {
            throw Error($t('Check the 50 block limit and the single product slot.'));
        }
        return result;
    }

    function sync(blocks, catalog) {
        var changed = 0, used = new Set(blocks.map(function (b) {return b.id;}));
        var result = blocks.map(function (block) {
            var ref = linked(block.id), pattern = ref && catalog[ref[1]];
            if (!pattern || Number(ref[2]) >= Number(pattern.version) || pattern.blocks.length !== 1) {
                return block;
            }
            changed++;
            return Core.createBlock(Object.assign({}, pattern.blocks[0], {
                id: freshId(used, block.id.replace(/-v\d+-/, '-v' + pattern.version + '-'))
            }), blocks);
        });
        if (result.filter(function (b) {return b.type === 'product_cards_slot';}).length > 1) {
            throw Error($t('Keep one product slot per template.'));
        }
        return {blocks: result, changed: changed};
    }

    function mount(element, api) {
        var field = function (name) {return element.querySelector('[data-lib="' + name + '"]');};
        var catalog = {}, scope = -1, lastChange = null, seq = 0;
        var status = function (message) {field('status').textContent = message;};
        var current = function () {return catalog[field('select').value];};
        var selected = function () {
            return api.state().blocks.find(function (b) {return b.id === api.state().ui.selectedBlockId;});
        };
        function requireBlock() {
            var block = selected();
            if (!block) {throw Error($t('Select a wireframe block first.'));}
            return block;
        }
        function edit(blocks) {
            lastChange = {before: Core.deepClone(api.state().blocks), after: JSON.stringify(blocks)};
            api.edit(blocks);
            status($t('Wireframe updated. Review it before applying to the article.'));
        }
        function post(scopeId, params) {
            var data = Object.assign({form_key: api.formKey(), scope: scopeId}, params);
            return fetch(api.url, {method: 'POST', mode: 'same-origin', credentials: 'same-origin',
                redirect: 'error', body: new URLSearchParams(data)}).then(function (response) {
                return response.json();
            }).then(function (answer) {
                if (answer.error) {throw Error(answer.error);}
                return answer;
            });
        }
        async function propose(pattern) {
            var rows = Array.from(field('uses').querySelectorAll('input:checked:not(:disabled)'));
            if (!rows.length || rows.length > 20) {
                return status($t('Select between 1 and 20 linked articles.'));
            }
            if (!window.confirm($t('Create draft revisions for selected articles? Each requires approval.'))) {return;}
            var store = scope, batch = ++seq, button = field('propose'), completed = 0;
            function compile(blocks) {
                return Core.compileWireframeHtml(blocks.map(function (b) {return Core.createBlock(b, []);}));
            }
            button.disabled = true;
            try {
                for (var i = 0; i < rows.length; ++i) {
                    if (batch !== seq || store !== Number(api.state().store_id || 0)) {return;}
                    var input = rows[i], output = input.parentElement.querySelector('span');
                    var params = {pattern_id: pattern.pattern_id, version: pattern.version, post_id: input.value};
                    input.disabled = true;
                    try {
                        var data = await post(store, Object.assign({operation: 'prepare'}, params));
                        if (batch !== seq || store !== Number(api.state().store_id || 0)) {return;}
                        var answer = await post(store, Object.assign({operation: 'propose', hash: data.hash,
                            before: compile(data.before), after: compile(data.after)}, params));
                        var link = document.createElement('a');
                        link.textContent = $t('Review draft');
                        link.href = answer.review;
                        link.target = '_blank';
                        link.rel = 'noopener';
                        output.replaceChildren(link);
                        completed++;
                    } catch (e) {
                        output.textContent = e.message;
                        input.disabled = false;
                    }
                    input.checked = false;
                }
                if (batch === seq) {
                    status($t('Drafts created') + ' · ' + completed + '/' + rows.length);
                }
            } finally {
                button.disabled = false;
            }
        }
        function request(params) {
            var scopeId = Number(api.state().store_id || 0), token = ++seq;
            return post(scopeId, params).then(function (answer) {
                if (token !== seq || scopeId !== Number(api.state().store_id || 0)) {return;}
                if (params.operation === 'check') {
                    field('preview').textContent = [params.title, params.path, params.description].join('\n');
                    status(answer.issues.length ? answer.issues.join(' · ') : $t('No catalog or visibility warnings.'));
                    return;
                }
                scope = scopeId;
                catalog = {};
                field('select').replaceChildren(new Option($t('Choose a saved pattern'), ''));
                answer.patterns.forEach(function (p) {
                    catalog[p.pattern_id] = p;
                    field('select').add(new Option(p.label + ' · v' + p.version, p.pattern_id));
                });
                field('select').value = answer.id || '';
                field('uses').replaceChildren();
                var button = field('propose');
                if (button) {button.hidden = true;}
                if (answer.uses.length) {
                    field('uses').textContent = $t('Linked articles to review') + ' · ';
                    answer.uses.forEach(function (row) {
                        var a = document.createElement('a');
                        a.textContent = row.title + ' (v' + row.version + ')';
                        a.href = row.url;
                        a.target = '_blank';
                        a.rel = 'noopener';
                        var entry = document.createElement('div');
                        if (button && current() && row.version < Number(current().version)) {
                            var input = document.createElement('input');
                            input.type = 'checkbox';
                            input.value = row.id;
                            input.setAttribute('aria-label', row.title);
                            entry.append(input);
                            button.hidden = false;
                        }
                        entry.append(a, document.createElement('span'));
                        field('uses').append(entry);
                    });
                }
                field('preview').textContent = current() ? current().blocks.map(function (b) {
                    return b.heading + '\n' + b.body;
                }).join('\n') : '';
                if (field('label')) {field('label').value = current() ? current().label : '';}
                var pending = sync(api.state().blocks, catalog).changed;
                status(pending ? $t('Linked updates available') + ' · ' + pending : $t('Library loaded for this scope.'));
            }).catch(function (e) {if (token === seq) {status(e.message || $t('Reload the library.'));}});
        }
        function load() {
            return request({operation: 'list', pattern_id: field('select').value});
        }
        function action(key) {
            var s = api.state(), p = current(), block, updated;
            if (key === 'append') {
                edit(append(s.blocks, starters[field('template').value].map(function (pair) {
                    return {type: pair[0], heading: pair[1]};
                })));
                return;
            }
            if (key === 'undo') {
                if (!lastChange || JSON.stringify(s.blocks) !== lastChange.after) {
                    throw Error($t('Undo is unavailable after other wireframe edits.'));
                }
                api.edit(lastChange.before);
                lastChange = null;
                status($t('Prior wireframe restored.'));
                return;
            }
            if (key === 'check') {
                var seo = s.seo, robots = api.field('meta_robots');
                return request({operation: 'check', scope: api.store(), sku: seo.product_skus || '',
                    title: seo.meta_title || seo.title || '', path: '/blog/' + (seo.url_key || ''),
                    description: seo.meta_description || seo.excerpt || '', robots: robots ? robots.value : '',
                    body: Core.compileWireframeHtml(s.blocks)});
            }
            if (key === 'refresh') {return load();}
            if (scope !== Number(s.store_id || 0)) {throw Error($t('Reload the library for this scope.'));}
            if (key === 'detach') {
                block = requireBlock();
                if (!linked(block.id)) {throw Error($t('Select a linked block first.'));}
                edit(s.blocks.map(function (b) {
                    return b === block ? Core.createBlock(Object.assign({}, b, {id: ''}), s.blocks) : b;
                }));
                return;
            }
            if (key === 'sync') {
                updated = sync(s.blocks, catalog);
                if (!updated.changed) {return status($t('No pending updates.'));}
                if (window.confirm($t('Replace linked blocks in this wireframe? Local changes to those blocks will be lost.'))) {
                    edit(updated.blocks);
                }
                return;
            }
            if (!p && key !== 'single' && key !== 'save') {throw Error($t('Choose a saved pattern'));}
            if (key === 'propose') {return propose(p);}
            if (key === 'copy' || key === 'link') {
                if (key === 'link' && p.blocks.length !== 1) {throw Error($t('Only single blocks can stay linked.'));}
                edit(append(s.blocks, p.blocks, key === 'link' ? p : null));
                return;
            }
            var replace = key === 'replace';
            var blocks = key === 'single' || (replace && p.blocks.length === 1) ? [requireBlock()] : s.blocks;
            if (replace && !window.confirm($t('Update the library? Linked articles will require review before publishing.'))) {
                return;
            }
            request({operation: 'save', pattern_id: replace ? p.pattern_id : 0, version: replace ? p.version : 0,
                label: field('label').value, blocks: JSON.stringify(blocks)});
        }
        element.addEventListener('toggle', function () {if (element.open) {load();}});
        field('select').addEventListener('change', load);
        element.querySelectorAll('button[data-lib]').forEach(function (button) {
            button.addEventListener('click', function () {
                try {return action(button.dataset.lib);} catch (e) {status(e.message);}
            });
        });
    }
    return {mount: mount, append: append, sync: sync};
});
