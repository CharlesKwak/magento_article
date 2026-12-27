define([], function () {
    'use strict';

    return function (config, form) {
        var enabled = form.elements.is_active,
            date = form.elements.published_at,
            status = form.querySelector('#blog-visibility');

        function updateVisibility() {
            var value = date.value;

            if (enabled.value === '0') {
                status.textContent = status.dataset.draft;
            } else if (date.validity.badInput) {
                status.textContent = '';
            } else if (value && Date.parse(value + 'Z') > Date.now()) {
                status.textContent = status.dataset.scheduled.replace('%1', value.replace('T', ' '));
            } else {
                status.textContent = status.dataset.live;
            }
        }

        enabled.addEventListener('change', updateVisibility);
        date.addEventListener('input', updateVisibility);
        updateVisibility();

        ['title', 'excerpt', 'meta_title', 'meta_description'].forEach(function (name) {
            var input = form.elements[name],
                counter = document.createElement('span');

            function count() {
                counter.textContent = input.value.length + ' / ' + input.maxLength;
            }

            counter.className = 'admin__field-note';
            counter.id = 'blog-count-' + name;
            input.setAttribute('aria-describedby', counter.id);
            input.after(counter);
            input.addEventListener('input', count);
            count();
        });
    };
});
