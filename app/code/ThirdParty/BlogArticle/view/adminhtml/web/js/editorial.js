define(['mage/translate'], function (translate) {
    'use strict';

    return function (config, root) {
        var form = document.querySelector('.blogarticle-post-edit form[data-mage-init], .blogarticle-post-edit form'),
            previous, applied;

        if (!form) {
            return;
        }

        function part(name) {
            return root.querySelector('[data-part="' + name + '"]');
        }

        function field(name) {
            return form.elements.namedItem(name);
        }

        function value(name) {
            return field(name) ? field(name).value : '';
        }

        function status(message) {
            part('status').textContent = message;
        }

        function setExcerpt(text) {
            field('excerpt').value = text;
            field('excerpt').dispatchEvent(new Event('input', {bubbles: true}));
        }

        if (+value('store_id') > 0) {
            part('store').value = value('store_id');
        }
        part('load').addEventListener('click', function () {
            var editor = window.tinymce && window.tinymce.get('content'),
                markup = editor && !editor.isHidden() ? editor.getContent() : value('content'),
                template = document.createElement('template'), text;

            // Template contents are inert. Do not attach author HTML to the live document.
            template.innerHTML = markup;
            template.content.querySelectorAll('script,style,iframe,object,[hidden],[data-nosnippet]').forEach(function (node) {
                node.remove();
            });
            template.content.querySelectorAll('br,p,li,div,h2,h3,h4').forEach(function (node) {
                node.after('\n');
            });
            text = template.content.textContent.trim();
            part('source').value = text.slice(0, 12000);
            status(text.length > 12000 ? translate('Only the first 12,000 characters were copied.') : '');
        });

        part('send').addEventListener('click', async function () {
            var mode = part('mode').value, text = part('source').value.trim(), response, data;

            if (!text || !part('store').value) {
                status(translate('Select a store and enter text first.'));
                return;
            }
            part('send').disabled = true;
            part('review').hidden = true;
            part('result').value = '';
            status(translate('Preparing a suggestion…'));
            try {
                response = await window.fetch(root.dataset.endpoint, {
                    method: 'POST',
                    mode: 'same-origin',
                    credentials: 'same-origin',
                    redirect: 'error',
                    cache: 'no-store',
                    headers: {'X-Requested-With': 'XMLHttpRequest'},
                    body: new URLSearchParams({
                        form_key: value('form_key'), mode: mode, store_id: part('store').value,
                        language: part('language').value, source: text, confirm: '1',
                        references: ['guide', 'products', 'review'].includes(mode) ? value('product_skus') : '',
                        post_id: value('post_id')
                    })
                });
                if (response.status === 422) {
                    status(translate('Check the selected store, source text and available products or articles.'));
                    return;
                }
                if (!response.ok) {
                    throw new Error();
                }
                data = await response.json();
                if (!data || typeof data.text !== 'string' || !data.text.trim()) {
                    throw new Error();
                }
                part('result').value = data.text;
                part('apply').hidden = mode !== 'summary';
                part('review').hidden = false;
                status(translate('Suggestion ready. No article changes have been saved.'));
            } catch (error) {
                status(translate('The assistant is unavailable. Check the model, credentials and connection.'));
            } finally {
                part('send').disabled = false;
            }
        });

        part('apply').addEventListener('click', function () {
            previous = value('excerpt');
            applied = part('result').value;
            setExcerpt(applied);
            part('apply').hidden = true;
            part('undo').hidden = false;
        });
        part('undo').addEventListener('click', function () {
            if (value('excerpt') === applied) {
                setExcerpt(previous);
            }
            part('undo').hidden = true;
        });
    };
});
