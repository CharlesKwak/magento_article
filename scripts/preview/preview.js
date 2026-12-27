(() => {
    'use strict';
    const config = JSON.parse(document.getElementById('journal-data').textContent);
    const posts = config.posts;
    const language = document.documentElement.lang;
    const list = document.querySelector('.blog-post-list');
    const form = list.querySelector('form.blog-search');
    const grid = list.querySelector('.blog-post-grid');
    const summary = list.querySelector('.blog-search-summary');
    const input = form.elements.q;
    const select = form.elements.sort;
    const details = [...document.querySelectorAll('div[id^="post-"]')];
    const cards = [...grid.querySelectorAll('.blog-post-summary')].map(element => ({
        element,
        data: posts[element.querySelector('h2 a').getAttribute('href')]
    }));
    const reset = document.createElement('a');
    reset.href = '#list';
    reset.textContent = config.clear;
    summary.after(reset);
    summary.setAttribute('role', 'status');
    const empty = document.createElement('div');
    empty.className = 'blog-empty';
    empty.textContent = config.empty;
    grid.after(empty);

    const optionSets = ['category', 'tag'].map(key => {
        const selector = key === 'category' ? '.blog-categories' : '.blog-tags';
        const group = list.querySelector(selector + ' .blog-filter-options');
        return {
            key, group, options: [...group.children].map(node => ({
                key: new URLSearchParams((node.hash || '').split('?')[1]).get(key) || '',
                label: node.textContent.trim()
            }))
        };
    });
    const params = () => new URLSearchParams(location.hash.split('?')[1]);
    const url = p => '#list' + (String(p) ? '?' + p : '');
    const change = (p, name, value) => value ? p.set(name, value) : p.delete(name);
    function updateListing() {
        const p = params();
        const q = p.get('q') || '';
        input.value = q;
        select.value = p.get('sort') || 'newest';
        if (!select.value) {
            select.value = 'newest';
        }
        for (const { key, group, options } of optionSets) {
            group.replaceChildren(...options.map(option => {
                const selected = (p.get(key) || '') === option.key;
                const node = document.createElement(selected ? 'span' : 'a');
                node.textContent = option.label;
                if (selected) {
                    node.setAttribute('aria-current', 'true');
                } else {
                    const next = new URLSearchParams(p);
                    change(next, key, option.key);
                    node.href = url(next);
                }
                return node;
            }));
        }
        const order = {
            newest: (a, b) => b.date.localeCompare(a.date),
            oldest: (a, b) => a.date.localeCompare(b.date),
            title_asc: (a, b) => a.title.localeCompare(b.title, language),
            title_desc: (a, b) => b.title.localeCompare(a.title, language),
            most_viewed: (a, b) => b.views - a.views
        }[select.value];
        const query = q.toLocaleLowerCase(language);
        const matches = cards.filter(({ element, data }) =>
            (!p.has('category') || data.category === p.get('category')) &&
            (!p.has('tag') || data.labels.includes(p.get('tag'))) &&
            (!p.has('month') || data.date.startsWith(p.get('month'))) &&
            (!query || element.textContent.toLocaleLowerCase(language).includes(query))
        );
        matches.sort((a, b) => order(a.data, b.data));
        // Keep first-child and grid selectors aligned with the visible result set.
        grid.replaceChildren(...matches.map(card => card.element));
        const count = matches.length;
        empty.hidden = count > 0;
        grid.hidden = !count;
        const month = p.get('month')?.match(/^(\d{4})-(\d\d)$/);
        const period = month
            ? new Intl.DateTimeFormat(language, { month: 'long', year: 'numeric' })
                .format(new Date(Number(month[1]), Number(month[2]) - 1)) + ' · '
            : '';
        summary.textContent = period + (q
            ? config.results.replace('%2', count).replace('%1', () => q)
            : config.summary.replace('%1', count));
        reset.hidden = !String(p);
    }
    function navigate() {
        const target = document.getElementById(location.hash.slice(1));
        const detail = target?.closest('div[id^="post-"]');
        list.hidden = !!detail;
        details.forEach(node => node.hidden = node !== detail);
        if (!detail) {
            updateListing();
        }
        const heading = (detail || list).querySelector('h1');
        document.title = heading.textContent.trim() + ' · Forma';
        if (detail && target !== detail) {
            target.scrollIntoView();
        } else {
            window.scrollTo(0, 0);
        }
    }
    function submit(event) {
        event.preventDefault();
        const p = params();
        change(p, 'q', input.value.trim());
        change(p, 'sort', select.value === 'newest' ? '' : select.value);
        location.hash = url(p);
    }
    form.addEventListener('submit', submit);
    select.addEventListener('change', submit);
    input.addEventListener('search', submit);
    window.addEventListener('hashchange', navigate);
    navigate();
})();
