define([], function () {
    'use strict';

    return function (config, section) {
        var parent = section.querySelector('#blog_comment_parent_id'),
            hint = section.querySelector('#blog-comment-reply-hint'),
            author = section.querySelector('#blog-comment-reply-author'),
            cancel = section.querySelector('#blog-comment-reply-cancel'),
            content = section.querySelector('#comment_content');

        if (!parent || !hint || !author || !cancel || !content) {
            return;
        }

        cancel.addEventListener('click', function () {
            parent.value = '';
            author.textContent = '';
            hint.hidden = true;
            content.focus();
        });

        section.querySelectorAll('.blog-comment-reply').forEach(function (button) {
            button.addEventListener('click', function () {
                parent.value = button.dataset.parentId;
                author.textContent = button.dataset.author;
                hint.hidden = false;
                content.focus();
            });
            button.hidden = false;
        });
    };
});
