define(['mage/translate'], function ($t) {
    'use strict';

    // CSV exports may use quoted headers, escaped quotes, grouped digits and CRLF.
    function read(text) {
        const rows = [];
        let row = [], field = '', quoted = false, closed = false;
        text = text.replace(/^\uFEFF/, '') + '\n';
        for (let i = 0; i < text.length; i++) {
            const c = text[i];
            if (quoted) {
                if (c !== '"') {
                    field += c;
                } else if (text[i + 1] === '"') {
                    field += '"';
                    i++;
                } else {
                    quoted = false;
                    closed = true;
                }
            } else if (c === ',' || c === '\r' || c === '\n') {
                row.push(field.trim());
                field = '';
                closed = false;
                if (c !== ',') {
                    if (row.some(Boolean)) {
                        rows.push(row);
                    }
                    row = [];
                }
            } else if (!closed && c === '"' && !field) {
                quoted = true;
            } else if (closed || c === '"') {
                throw new Error('Invalid quoting');
            } else {
                field += c;
            }
            if (row.length > 100 || rows.length > 20001 || field.length > 8192) {
                throw new Error('CSV limits');
            }
        }
        if (quoted || rows.length < 2) {
            throw new Error('Incomplete file');
        }
        return rows;
    }

    function article(raw, base) {
        if (!/^https?:\/\//i.test(raw) || /[\\\u0000-\u001f\u007f]/.test(raw)) {
            return null;
        }
        try {
            const url = new URL(raw);
            if (url.origin !== base.origin || url.username || url.password ||
                !url.pathname.startsWith(base.pathname) || url.searchParams.has('preview')) {
                return null;
            }
            const slug = decodeURIComponent(url.pathname.slice(base.pathname.length).replace(/\/$/, ''));
            if (!/^[\p{L}\p{N}_-]+$/u.test(slug)) {
                return null;
            }
            return base.origin + base.pathname + encodeURIComponent(slug);
        } catch (error) {
            return null;
        }
    }

    function totals(text, base) {
        const rows = read(text);
        const columns = rows.shift().map(field => field.toLowerCase().replace(/\s/g, ''));
        const page = columns.findIndex(field =>
            ['page', 'pages', 'toppages', 'pageurl', 'url', '페이지', '상위페이지', '인기페이지', '페이지url'].includes(field));
        const clicks = columns.findIndex(field => ['clicks', '클릭', '클릭수', '클릭횟수'].includes(field));
        if (page < 0 || clicks < 0) {
            throw new Error('Invalid headers');
        }
        const map = new Map();
        rows.forEach(row => {
            const key = article(row[page], base);
            if (!key) {
                return;
            }
            if (row.length !== columns.length || !/^(?:\d+|\d{1,3}(?:,\d{3})+)$/.test(row[clicks])) {
                throw new Error('Invalid clicks');
            }
            const count = (map.get(key) || 0) + Number(row[clicks].replace(/,/g, ''));
            if (!Number.isSafeInteger(count)) {
                throw new Error('Invalid count');
            }
            map.set(key, count);
        });
        return map;
    }

    return function (config, root) {
        const previous = root.querySelector('[data-previous]');
        const current = root.querySelector('[data-current]');
        const status = root.querySelector('[role="status"]');
        const compare = root.querySelector('button');
        const list = root.querySelector('ol');
        let revision = 0;

        function reset() {
            revision++;
            list.textContent = '';
            status.textContent = '';
            compare.disabled = !previous.files.length || !current.files.length;
        }
        previous.addEventListener('change', reset);
        current.addEventListener('change', reset);
        compare.addEventListener('click', async function () {
            reset();
            const run = revision;
            const files = [previous.files[0], current.files[0]];
            if (files.some(file => !file || file.size > 5000000)) {
                status.textContent = $t('Choose two CSV files of up to 5 MB each.');
                return;
            }
            compare.disabled = true;
            try {
                const base = new URL(root.dataset.base);
                if (!['http:', 'https:'].includes(base.protocol) || base.username || base.password ||
                    !base.pathname.endsWith('/blog/') || base.search || base.hash) {
                    throw new Error('Invalid selected store');
                }
                const [before, after] = (await Promise.all(files.map(file => file.text()))).map(text => totals(text, base));
                if (run !== revision) {
                    return;
                }
                const common = Array.from(before.keys()).filter(url => after.has(url));
                const drops = common.map(url => ({url, lost: before.get(url) - after.get(url)}))
                    .filter(row => row.lost > 0)
                    .sort((a, b) => b.lost - a.lost || a.url.localeCompare(b.url)).slice(0, 20);
                drops.forEach(row => {
                    const item = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = row.url;
                    link.rel = 'noopener noreferrer';
                    link.target = '_blank';
                    link.textContent = decodeURIComponent(row.url);
                    item.appendChild(link);
                    item.appendChild(document.createTextNode(' ' + $t('%1 → %2 clicks (−%3)')
                        .replace('%1', before.get(row.url)).replace('%2', after.get(row.url)).replace('%3', row.lost)));
                    list.appendChild(item);
                });
                status.textContent = $t('Compared %1 matching articles. Showing %2 largest declines.')
                    .replace('%1', common.length).replace('%2', drops.length);
            } catch (error) {
                if (run === revision) {
                    status.textContent = $t('Check your Pages CSV files for valid page URLs and whole-number click counts.');
                }
            } finally {
                if (run === revision) {
                    compare.disabled = false;
                }
            }
        });
    };
});
