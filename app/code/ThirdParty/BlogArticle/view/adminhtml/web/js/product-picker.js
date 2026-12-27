define(['mage/translate'], function ($t) {
    'use strict';

    return function (config, element) {
        var field = document.getElementById('product_skus'),
            store = document.getElementById('store_id'),
            query = element.querySelector('input'),
            submit = element.querySelector('[data-role="product-search"]'),
            status = element.querySelector('[data-role="product-status"]'),
            results = element.querySelector('[data-role="product-results"]'),
            sequence = 0;

        if (!field || !window.fetch || !element.dataset.searchUrl) {
            return;
        }
        element.hidden = false;

        function tokens() {
            return field.value.split(/[\s,;]+/).filter(Boolean);
        }

        function reset() {
            sequence++;
            results.textContent = '';
            status.textContent = '';
        }

        function render(item) {
            var li = document.createElement('li'),
                button = document.createElement('button'),
                label = item.name + ' (' + item.sku + ')' + (item.enabled ? '' : ' ' + $t('Disabled'));

            function update() {
                var selected = tokens().includes(item.token);
                button.setAttribute('aria-pressed', String(selected));
                button.textContent = (selected ? $t('Remove') : $t('Add')) + ' · ' + label;
            }

            button.type = 'button';
            button.className = 'action-default';
            button.addEventListener('click', function () {
                var current = tokens();
                field.value = (current.includes(item.token) ?
                    current.filter(function (token) { return token !== item.token; }) :
                    current.concat(item.token)).join(', ');
                field.dispatchEvent(new Event('input', {bubbles: true}));
                field.dispatchEvent(new Event('change', {bubbles: true}));
            });
            button.refreshSelection = update;
            update();
            li.appendChild(button);
            results.appendChild(li);
        }

        function search() {
            var url = new URL(element.dataset.searchUrl, window.location.href),
                term = query.value.trim(),
                request;

            reset();
            request = sequence;
            if (!term || term.length > 100 || url.origin !== window.location.origin) {
                status.textContent = $t('Enter a product name or SKU.');
                return;
            }
            url.searchParams.set('q', term);
            url.searchParams.set('store_id', store && store.value || '0');
            status.textContent = $t('Searching products…');
            window.fetch(url.href, {
                credentials: 'same-origin',
                mode: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error();
                }
                return response.json();
            }).then(function (data) {
                if (sequence !== request) {
                    return;
                }
                if (!Array.isArray(data.items)) {
                    throw new Error();
                }
                data.items.slice(0, 10).forEach(render);
                status.textContent = data.items.length ? $t('Select products to add or remove.') : $t('No matching products.');
            }).catch(function () {
                if (sequence === request) {
                    status.textContent = $t('Product search is unavailable. Enter the SKU below.');
                }
            });
        }

        field.addEventListener('input', function () {
            results.querySelectorAll('button').forEach(function (button) {
                button.refreshSelection();
            });
        });
        submit.addEventListener('click', search);
        query.addEventListener('input', reset);
        query.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                search();
            }
        });
        if (store) {
            store.addEventListener('change', reset);
        }
    };
});
