define(['jquery', 'mage/cookies'], function ($) {
    'use strict';
    return function (config, element) {
        var data = element.dataset;
        function send(event) {
            try {
                var endpoint = new URL(data.endpoint, location.origin);
                var key = $.mage.cookies.get('form_key');
                var native = JSON.parse($.mage.cookies.get('user_allowed_save_cookie') || '{}');
                var accepted = native && native[data.website] === 1;
                var optIn = $.mage.cookies.get('blog_analytics_consent');
                if (!key || navigator.globalPrivacyControl || navigator.doNotTrack === '1' ||
                    (data.restricted === '1' && !accepted) ||
                    (optIn == null ? !accepted : JSON.parse(optIn)[data.website] !== 1) ||
                    endpoint.origin !== location.origin || !/\/blog\/analytics\/search\/?$/.test(endpoint.pathname)) {
                    return;
                }
                window.fetch(endpoint.href, {
                    method: 'POST', mode: 'same-origin', credentials: 'same-origin', keepalive: true,
                    referrerPolicy: 'no-referrer', cache: 'no-store', redirect: 'error',
                    body: new URLSearchParams({form_key: key, query_id: data.query, event: event})
                }).catch(function () {});
            } catch (error) {
                // Missing cookies or browser APIs must not affect navigation.
            }
        }
        if (document.visibilityState === 'visible') {
            send('view');
        }
        document.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-guide-results] a')) {
                send('guide');
            } else if (ev.target.closest('.products.list .product-item a.product-item-link, .products.list .product-item a.product.photo')) {
                send('product');
            }
        });
    };
});
