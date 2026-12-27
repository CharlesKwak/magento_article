define([], function () {
    'use strict';

    return function (config, grid) {
        var registry = window.CSS && window.CSS.highlights,
            query = grid.dataset.blogQuery,
            name = 'blogarticle-match',
            highlight, pattern, fields, walker, node, match, range, i;

        if (!registry || typeof window.Highlight !== 'function') {
            return;
        }

        registry.delete(name);
        if (!query || query.length > 512) {
            return;
        }

        // Match literal text. Use the original UTF-16 offsets when creating DOM ranges.
        pattern = new RegExp(query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'giu');
        highlight = new window.Highlight();
        fields = grid.querySelectorAll('h2 a, .excerpt p, .blog-author');
        for (i = 0; i < fields.length; i++) {
            walker = document.createTreeWalker(fields[i], NodeFilter.SHOW_TEXT);
            while ((node = walker.nextNode())) {
                pattern.lastIndex = 0;
                while ((match = pattern.exec(node.data))) {
                    range = document.createRange();
                    range.setStart(node, match.index);
                    range.setEnd(node, pattern.lastIndex);
                    highlight.add(range);
                    // Bound the work for single-character searches on large pages.
                    if (highlight.size >= 500) {
                        registry.set(name, highlight);
                        return;
                    }
                }
            }
        }

        if (highlight.size) {
            registry.set(name, highlight);
        }
    };
});
