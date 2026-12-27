# Storefront preview

Run `php scripts/preview/build.php` from a source checkout with PHP 8.1 or newer and SimpleXML. This builds English and Korean examples of the unreleased journal layout for the Magento Blog Article Module (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`, released version 2.33.0 for Magento 2.4.x). The preview reads the actual storefront templates, CSS, translated labels and local WebP files. It requires no database, Composer installation or network access.

| Open locally | Contents |
|---|---|
| `dist/preview/index.html` | English journal |
| `dist/preview/ko.html` | Korean journal |

Open either file in a browser. Search for a word, combine a category with a tag, sort the filtered results, open a post and follow a table of contents link. Use the Journal link to return to the index. Rebuild after template, translation or CSS changes.

## What is simulated?

Forma, its six articles, authors, dates and view counts are sample data. The cover images in [media](media/) are AI-generated illustrations for this example store. The [index illustration](journal-list.webp) and [article illustration](journal-post.webp) in the README use this content and the module palette. They are documentation artwork, not live Magento captures. The prior [Admin grid example](admin-posts.png) is a legacy mockup.

The preview includes a sample store header. The module uses the installed Magento theme's header. Filtering and sorting work in memory. Magento routing, autocomplete requests, comments, sharing, feeds, pagination and Admin actions need a real store for end-to-end checks. The full extension requires Magento Open Source or Adobe Commerce with `magento/framework` ^103.0.

## Design reference

[Interiorglobe on Awwwards](https://www.awwwards.com/sites/interiorglobe) presents a journal of objects, spaces and stories. Its [index](https://www.awwwards.com/inspiration/index-interiorglobe) and [article](https://www.awwwards.com/inspiration/article-interiorglobe) are the editorial reference. The module pairs an off-white page (`#faf9f9`) with dark olive text (`#262d1d`), serif headings and a restrained sans-serif interface. The cover assets, store mark and implementation are original to the fixture or module.

## Where can contributors work independently?

Paths below are relative to `app/code/ThirdParty/BlogArticle/view/frontend/`. The two top-level templates compose partials via Magento's block template lookup, so a theme can override individual sections.

| Area | Templates | Styles and behavior |
|---|---|---|
| Foundation | `layout/default.xml` | `web/css/blogarticle-base.css` owns type, spacing, colors and widget styles. `blogarticle.css` owns page layout and controls. |
| Search | `templates/list/search.phtml`, `templates/sidebar/search.phtml` | `blogarticle-search.css`, `web/js/search-suggest.js` |
| Journal | `templates/article.phtml`, `templates/list/{filters,cards,pager}.phtml` | `blogarticle-list.css`, `web/js/search-highlight.js` |
| Article | `templates/post/{view,body,share,navigation,related}.phtml` | `blogarticle-post.css`, TOC and progress CSS, sharing and reading scripts |
| Conversation | `templates/post/{comments,comment_form}.phtml` | `blogarticle-comments.css`, `web/js/comment-reply.js` |

The [preview builder](../../scripts/preview/) keeps sample data, the block adapter, the store shell and navigation separate. Keep production behavior in the module. Check small and wide viewports, missing covers, long titles, keyboard focus and color contrast in the installed theme.
