define([], function () {
    'use strict';

    return function (config, element) {
        var article = element.closest('.blog-post-view').querySelector('.blog-post .content'),
            bar = element.firstElementChild,
            pending = false;

        function update() {
            var rect = article.getBoundingClientRect(),
                distance = rect.height - window.innerHeight,
                progress = distance > 0 ? -rect.top / distance : Number(rect.bottom <= window.innerHeight);

            bar.style.width = Math.max(0, Math.min(100, progress * 100)) + '%';
            pending = false;
        }

        function schedule() {
            if (!pending) {
                pending = true;
                window.requestAnimationFrame(update);
            }
        }

        if (article) {
            window.addEventListener('scroll', schedule, {passive: true});
            window.addEventListener('resize', schedule);
            article.addEventListener('load', schedule, true);
            update();
        }
    };
});
