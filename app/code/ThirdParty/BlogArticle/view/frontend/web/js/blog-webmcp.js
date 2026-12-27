define([], function () {
    'use strict';

    var initialized = false;

    function localUrl(value) {
        var url;

        if (typeof value !== 'string' || !value.trim()) {
            return null;
        }
        try {
            url = new URL(value, window.location.origin);
            if (/^https?:$/.test(url.protocol) && url.origin === window.location.origin &&
                !url.username && !url.password && !url.hash) {
                return url;
            }
        } catch (error) {
            return null;
        }
        return null;
    }

    function post(row, detail) {
        var url = row && localUrl(row.url), result;

        if (!url || url.search || typeof row.title !== 'string' || !row.title.trim()) {
            throw new Error('Invalid blog post.');
        }
        // Only return the documented public fields, even if the server adds metadata.
        result = {title: row.title, url: url.href};
        ['author', 'date_published', 'date_modified'].forEach(function (key) {
            if (typeof row[key] === 'string' && row[key]) {
                result[key] = row[key];
            }
        });
        if (detail) {
            if (typeof row.content_text !== 'string' || typeof row.truncated !== 'boolean') {
                throw new Error('Invalid blog article.');
            }
            result.content_text = row.content_text;
            result.truncated = row.truncated;
        } else {
            if (typeof row.summary !== 'string') {
                throw new Error('Invalid blog summary.');
            }
            result.summary = row.summary;
        }
        return result;
    }

    function request(url, lifetime, options) {
        var signal = lifetime;

        if (options && options.signal && typeof AbortSignal.any === 'function') {
            signal = AbortSignal.any([lifetime, options.signal]);
        }
        if (signal.aborted || (options && options.signal && options.signal.aborted)) {
            return Promise.reject(new Error('Blog request cancelled.'));
        }
        return window.fetch(url.href, {
            method: 'GET',
            mode: 'same-origin',
            credentials: 'same-origin',
            referrerPolicy: 'no-referrer',
            redirect: 'error',
            cache: 'no-store',
            headers: {Accept: 'application/json'},
            signal: signal
        }).then(function (response) {
            if (!response.ok || !/^application\/json(?:;|$)/i.test(response.headers.get('Content-Type'))) {
                throw new Error('Invalid blog response.');
            }
            return response.json();
        }).then(function (data) {
            if (signal.aborted) {
                throw new Error('Blog request cancelled.');
            }
            return data;
        }).catch(function () {
            // Do not forward server responses or browser error details to tool callers.
            throw new Error(signal.aborted ? 'Blog request cancelled.' : 'Blog data is unavailable.');
        });
    }

    function searchTool(endpoint, signal) {
        return {
            name: 'search_blog_posts',
            description: 'Find up to eight public posts in the store blog by search phrase.',
            annotations: {readOnlyHint: true, untrustedContentHint: true},
            inputSchema: {
                type: 'object',
                properties: {query: {type: 'string', minLength: 2, maxLength: 100}},
                required: ['query'],
                additionalProperties: false
            },
            execute: function (input, options) {
                var query = input && typeof input.query === 'string' ? input.query.trim() : '',
                    // 100 Unicode code points use at most 200 UTF-16 units. Count one extra to reject longer input.
                    length = Array.from(query.slice(0, 201)).length,
                    url;

                if (length < 2 || length > 100 || Object.keys(input).length !== 1) {
                    return Promise.reject(new Error('Provide a search phrase of 2 to 100 characters.'));
                }
                url = new URL(endpoint.href);
                url.searchParams.set('q', query);
                return request(url, signal, options).then(function (data) {
                    if (!data || !Array.isArray(data.items)) {
                        throw new Error('Invalid blog search results.');
                    }
                    return {
                        items: data.items.slice(0, 8).map(function (item) {
                            return post(item, false);
                        })
                    };
                });
            }
        };
    }

    function articleTool(endpoint, signal) {
        return {
            name: 'read_blog_post',
            description: 'Read the current public blog post as plain text. Check truncated for omitted text.',
            annotations: {readOnlyHint: true, untrustedContentHint: true},
            inputSchema: {type: 'object', properties: {}, additionalProperties: false},
            execute: function (input, options) {
                if (!input || typeof input !== 'object' || Array.isArray(input) || Object.keys(input).length) {
                    return Promise.reject(new Error('Reading the current post takes no arguments.'));
                }
                return request(endpoint, signal, options).then(function (data) {
                    return post(data, true);
                });
            }
        };
    }

    return function (config, element) {
        var context, search, article, controller;

        if (initialized || !window.isSecureContext || !window.fetch || !window.AbortController) {
            return;
        }
        try {
            context = document.modelContext;
            if (!context || typeof context.registerTool !== 'function') {
                return;
            }
        } catch (error) {
            return;
        }

        search = localUrl(element.dataset.searchUrl);
        article = localUrl(element.dataset.articleUrl);
        if (!search || search.search || !/\/blog\/discovery\/search\/?$/.test(search.pathname)) {
            return;
        }
        initialized = true;

        function register(tool) {
            try {
                return Promise.resolve(context.registerTool(tool, {signal: controller.signal})).catch(function () {
                    // Policy restrictions and duplicate names must not affect the storefront.
                });
            } catch (error) {
                // Some implementations reject a registration synchronously.
                return Promise.resolve();
            }
        }

        function start() {
            var pending;

            if (controller) {
                return;
            }
            controller = new AbortController();
            pending = [register(searchTool(search, controller.signal))];
            if (article && article.pathname.replace(/\/$/, '') === search.pathname.replace(/search\/?$/, 'article') &&
                /^\?id=[1-9]\d*$/.test(article.search)) {
                pending.push(register(articleTool(article, controller.signal)));
            }
            try {
                if (typeof context.waitForToolsUntil === 'function') {
                    context.waitForToolsUntil(Promise.all(pending));
                }
            } catch (error) {
                // Registration also works in contexts that disallow the optional readiness signal.
            }
        }

        start();
        window.addEventListener('pagehide', function () {
            if (controller) {
                controller.abort();
                controller = null;
            }
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                start();
            }
        });
    };
});
