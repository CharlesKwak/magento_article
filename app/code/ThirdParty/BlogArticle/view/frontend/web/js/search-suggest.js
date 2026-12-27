define([], function () {
    'use strict';

    return function (config, input) {
        if (!window.fetch || !window.AbortController) {
            return;
        }

        var list = document.createElement('ul'),
            status = document.createElement('span'),
            timer,
            request,
            active = -1;

        list.id = input.id + '-suggestions';
        list.className = 'blog-suggestions';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', input.dataset.suggestLabel);
        list.hidden = true;
        status.className = 'blog-suggestions-status';
        status.setAttribute('role', 'status');
        input.after(list, status);
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');

        function close() {
            clearTimeout(timer);
            timer = null;
            if (request) {
                request.abort();
                request = null;
            }
            active = -1;
            input.removeAttribute('aria-activedescendant');
            input.setAttribute('aria-expanded', 'false');
            list.hidden = true;
            list.textContent = '';
            status.textContent = '';
        }

        function render(items) {
            items.forEach(function (item, index) {
                var option = document.createElement('li');

                option.id = list.id + '-' + index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.textContent = item.title;
                option.addEventListener('click', function () {
                    window.location.assign(item.url);
                });
                list.appendChild(option);
            });
            list.hidden = !items.length;
            input.setAttribute('aria-expanded', String(!list.hidden));
            status.textContent = items.length ? '' : input.dataset.suggestEmpty;
        }

        function search(event) {
            var query = Array.from(input.value.trim()).slice(0, 64).join('');

            close();
            if (event.isComposing || Array.from(query).length < 2) {
                return;
            }
            timer = setTimeout(function () {
                var url = new URL(input.dataset.suggestUrl, document.baseURI),
                    controller = new AbortController();

                url.searchParams.set('q', query);
                request = controller;
                fetch(url, {signal: controller.signal})
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (data) {
                        if (request === controller && data && Array.isArray(data.items)) {
                            render(data.items);
                        }
                    })
                    .catch(function () {
                        // An aborted or unavailable endpoint must never prevent normal search.
                        if (request === controller) {
                            close();
                        }
                    });
            }, 250);
        }

        input.addEventListener('input', search);
        input.addEventListener('compositionstart', close);
        input.addEventListener('compositionend', search);
        input.addEventListener('blur', close);
        list.addEventListener('mousedown', function (event) {
            // Keep focus on the combobox until the option click is delivered.
            event.preventDefault();
        });
        input.addEventListener('keydown', function (event) {
            var options = list.children, count = options.length;

            if (event.isComposing || event.keyCode === 229) {
                return;
            }
            if (event.key === 'Escape' && (count || request || timer)) {
                event.preventDefault();
                close();
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                options[active].click();
            } else if (count && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                event.preventDefault();
                if (active >= 0) {
                    options[active].setAttribute('aria-selected', 'false');
                }
                if (event.key === 'ArrowDown') {
                    active = (active + 1) % count;
                } else {
                    active = active <= 0 ? count - 1 : active - 1;
                }
                options[active].setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', options[active].id);
                options[active].scrollIntoView({block: 'nearest'});
            }
        });
    };
});
