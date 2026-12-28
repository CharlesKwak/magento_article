define(['jquery', 'mage/cookies'], function ($) {
    'use strict';

    function allowed(data) {
        var native, custom, accepted;
        try {
            if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') {
                return false;
            }
            native = JSON.parse($.mage.cookies.get('user_allowed_save_cookie') || '{}');
            accepted = native && native[data.website] === 1;
            if (data.restricted === '1' && !accepted) {
                return false;
            }
            custom = $.mage.cookies.get('blog_analytics_consent');
            return custom == null ? accepted : JSON.parse(custom)[data.website] === 1;
        } catch (error) {
            return false;
        }
    }

    return function (config, element) {
        var data = element.dataset, seen = Object.create(null), endpoint, observer, cards;
        if (!window.fetch || !window.URLSearchParams || !/^[1-9]\d*$/.test(data.post)) {
            return;
        }
        try {
            endpoint = new URL(data.endpoint, window.location.origin);
        } catch (error) {
            return;
        }
        if (endpoint.origin !== window.location.origin || !/\/blog\/analytics\/track\/?$/.test(endpoint.pathname) ||
            endpoint.search || endpoint.hash || endpoint.username || endpoint.password) {
            return;
        }

        cards = document.querySelectorAll('[data-blog-post-id="' + data.post + '"] [data-blog-product-id]');
        if (!cards.length) {
            return;
        }

        function send(card, event) {
            var product = card.dataset.blogProductId, key = event + ':' + product, formKey, body;
            if (seen[key] || !/^[1-9]\d*$/.test(product) || !allowed(data)) {
                return;
            }
            try {
                formKey = $.mage.cookies.get('form_key');
                if (!formKey) {
                    return;
                }
                seen[key] = true;
                body = new URLSearchParams({form_key: formKey, post_id: data.post, product_id: product, event: event});
                window.fetch(endpoint.href, {
                    method: 'POST',
                    mode: 'same-origin',
                    credentials: 'same-origin',
                    referrerPolicy: 'no-referrer',
                    cache: 'no-store',
                    redirect: 'error',
                    keepalive: true,
                    body: body
                }).catch(function () {});
                if (data.layer === '1') {
                    window.dataLayer = window.dataLayer || [];
                    window.dataLayer.push({ecommerce: null});
                    window.dataLayer.push({
                        event: event === 'click' ? 'select_item' : 'view_item_list',
                        ecommerce: {
                            item_list_id: 'blog_' + data.post,
                            items: [{item_id: card.dataset.blogSku || product}]
                        }
                    });
                }
            } catch (error) {
                // Analytics must never block a product link or a cart submission.
            }
        }

        function observe() {
            if (!window.IntersectionObserver || document.hidden || !allowed(data)) {
                return;
            }
            if (!observer) {
                observer = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        if (!document.hidden && entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                            send(entry.target, 'impression');
                        }
                    });
                }, {threshold: 0.5});
            }
            observer.disconnect();
            cards.forEach(function (card) { observer.observe(card); });
        }

        cards.forEach(function (card) {
            // Set the opt-in field before Magento's add-to-cart widget serializes the form.
            card.addEventListener('submit', function (event) {
                var field = event.target.querySelector('input[name="blog_post_id"]');
                if (field && event.target.matches('[data-blog-add-cart]')) {
                    field.disabled = field.value !== data.post || !allowed(data);
                }
            }, true);
            card.addEventListener('click', function (event) {
                if (event.target.closest('[data-blog-product-link]')) {
                    send(card, 'click');
                }
            });
        });
        // Selection requests always need a post ID for validation. Consent is a separate decision.
        document.addEventListener('blog:selection-credit', function (event) {
            if (event.detail && event.detail.post === data.post && allowed(data)) {
                event.detail.allowed = true;
            }
        });
        document.addEventListener('visibilitychange', observe);
        $(document).on('user:allowed:save:cookie blog:analytics-consent', observe);
        observe();
    };
});
