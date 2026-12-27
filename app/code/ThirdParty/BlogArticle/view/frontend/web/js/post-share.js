define([], function () {
    'use strict';

    return function (config, element) {
        var share = element.querySelector('.blog-share-native'),
            copy = element.querySelector('#blog-copy-link'),
            status = element.querySelector('.blog-share-status'),
            link = element.querySelector('.blog-share-url'),
            data = {title: element.dataset.title, url: link.value};

        function reset() {
            link.hidden = true;
            status.textContent = '';
        }

        function selectLink(message) {
            link.hidden = false;
            link.focus();
            link.select();
            status.textContent = message;
        }

        function copyFailed() {
            selectLink(element.dataset.manual);
        }

        function shareFailed(error) {
            if (!error || error.name !== 'AbortError') {
                selectLink(element.dataset.unavailable);
            }
        }

        if (!data.url) {
            return;
        }

        copy.hidden = false;
        copy.addEventListener('click', function () {
            reset();
            try {
                if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                    copyFailed();
                    return;
                }
                navigator.clipboard.writeText(data.url).then(function () {
                    status.textContent = element.dataset.copied;
                }, copyFailed);
            } catch (error) {
                copyFailed();
            }
        });

        try {
            if (typeof navigator.share !== 'function' ||
                (typeof navigator.canShare === 'function' && !navigator.canShare(data))) {
                return;
            }
        } catch (error) {
            return;
        }

        share.hidden = false;
        share.addEventListener('click', function () {
            reset();
            try {
                // Start sharing inside the click handler to preserve transient activation.
                navigator.share(data).catch(shareFailed);
            } catch (error) {
                shareFailed(error);
            }
        });
    };
});
