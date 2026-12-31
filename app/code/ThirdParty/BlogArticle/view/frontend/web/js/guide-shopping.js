define(['jquery', 'Magento_Customer/js/customer-data', 'mage/translate', 'mage/cookies'], function ($, customerData) {
    'use strict';

    function finder(root) {
        const panel = root.querySelector('.blog-guide-finder');
        if (!panel) {
            return;
        }
        const options = Array.from(panel.querySelectorAll('input[type="checkbox"]'));
        const cards = Array.from(root.querySelectorAll('[data-guide-fits]')).map(card => ({
            card,
            tokens: new Set(card.dataset.guideFits.split(' '))
        }));
        const clear = panel.querySelector('button');
        const status = panel.querySelector('[role="status"]');
        const scope = panel.querySelector('[data-finder-scope]');
        if (!options.length || cards.length < 2 || !clear || !status || !scope) {
            return;
        }

        function update() {
            const needs = options.filter(option => option.checked).map(option => option.value);
            let count = 0;
            cards.forEach(({card, tokens}) => {
                card.hidden = !needs.every(token => tokens.has(token));
                if (!card.hidden) {
                    count++;
                }
            });
            clear.disabled = !needs.length;
            scope.hidden = !needs.length;
            status.textContent = count
                ? $.mage.__('Showing %1 of %2 products').replace('%1', count).replace('%2', cards.length)
                : $.mage.__('No matches. Try removing a filter.');
        }

        panel.addEventListener('change', update);
        clear.addEventListener('click', function () {
            options.forEach(option => { option.checked = false; });
            update();
            options[0].focus();
        });
        update();
        panel.hidden = false;
    }

    function compare(root) {
        const tools = root.querySelector('.blog-compare-tools');
        if (!tools || !window.matchMedia) {
            return;
        }
        const media = window.matchMedia('(max-width: 767px)');
        const pair = tools.querySelector('.blog-compare-pair');
        const pickers = Array.from(pair.querySelectorAll('[data-compare-picker]'));
        const filter = tools.querySelector('[data-compare-filter]');
        const rows = Array.from(root.querySelectorAll('tr'));
        const equal = root.querySelector('[data-compare-equal]');

        function update() {
            const selected = pickers.map(picker => picker.selectedIndex);
            let differences = 0;
            pair.hidden = !media.matches || pickers[0].options.length === 2;
            root.classList.toggle('blog-compare-compact', media.matches);
            rows.forEach(row => {
                const values = [];
                Array.from(row.cells).slice(1).forEach((cell, i) => {
                    cell.hidden = media.matches && !selected.includes(i);
                    if (!cell.hidden) {
                        cell.style.order = String(selected.indexOf(i) + 1);
                        values.push(cell.textContent.trim().replace(/\s+/g, ' '));
                    }
                });
                if (row.hasAttribute('data-compare-row')) {
                    const different = new Set(values).size > 1;
                    row.hidden = filter.checked && !different;
                    differences += different ? 1 : 0;
                }
            });
            equal.hidden = !filter.checked || differences > 0;
        }
        pickers.forEach((picker, side) => {
            picker.addEventListener('change', function () {
                const other = pickers[1 - side];
                if (other.selectedIndex === picker.selectedIndex) {
                    other.selectedIndex = picker.selectedIndex === 0 ? 1 : 0;
                }
                update();
            });
        });
        filter.addEventListener('change', update);
        if (media.addEventListener) {
            media.addEventListener('change', update);
        } else {
            media.addListener(update);
        }
        tools.hidden = false;
        update();
    }

    function allowCredit(root) {
        const detail = {post: root.dataset.blogPostId, allowed: false};
        try {
            document.dispatchEvent(new CustomEvent('blog:selection-credit', {detail}));
        } catch (error) {
            return false;
        }
        return detail.allowed;
    }

    function shopping(root) {
        const form = root.querySelector('.blog-guide-selection');
        if (!form || !window.fetch || !window.URLSearchParams) {
            return;
        }
        const button = form.querySelector('button');
        const status = form.querySelector('[role="status"]');
        const boxes = Array.from(form.querySelectorAll('input[type="checkbox"]'));
        let busy = false;

        function update() {
            button.disabled = busy || !boxes.some(box => box.checked && !box.disabled);
        }
        form.addEventListener('change', update);
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const selected = boxes.filter(box => box.checked && !box.disabled);
            if (busy || !selected.length) {
                return;
            }
            busy = true;
            button.disabled = true;
            form.querySelector('fieldset').disabled = true;
            status.textContent = $.mage.__('Adding selected items…');
            let added = 0;
            for (const box of selected) {
                const message = box.parentElement.querySelector('[data-item-result]');
                try {
                    const body = new URLSearchParams({
                        form_key: $.mage.cookies.get('form_key') || form.elements.form_key.value,
                        post_id: root.dataset.blogPostId,
                        source_id: box.dataset.source,
                        product_id: box.value,
                        credit: box.dataset.role === 'primary' && allowCredit(root) ? '1' : '0',
                        role: box.dataset.role
                    });
                    const response = await window.fetch(form.action, {
                        method: 'POST', credentials: 'same-origin', mode: 'same-origin',
                        redirect: 'error', cache: 'no-store', body: body
                    });
                    const result = response.ok ? await response.json() : {};
                    if (result.added === true) {
                        added++;
                        box.checked = false;
                        box.disabled = true;
                        message.textContent = $.mage.__('Added');
                    } else if (result.added === false) {
                        message.textContent = $.mage.__('Not added. Check availability or options.');
                    } else {
                        throw new Error('Unconfirmed cart response');
                    }
                } catch (error) {
                    // Never retry an interrupted write automatically. The cart may already contain it.
                    box.checked = false;
                    box.disabled = true;
                    message.textContent = $.mage.__('Check your cart before trying again.');
                }
            }
            status.textContent = $.mage.__('Added %1 of %2 selected items.').replace('%1', added).replace('%2', selected.length);
            form.querySelector('fieldset').disabled = false;
            busy = false;
            update();
            customerData.invalidate(['cart']);
            customerData.reload(['cart'], true);
        });
        form.hidden = false;
        update();
    }

    return function (config, root) {
        const table = root.querySelector('.blog-product-compare');
        if (table) {
            compare(table);
        }
        shopping(root);
        finder(root);
    };
});
