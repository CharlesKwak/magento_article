# How can editors reuse a guide and decide what to update?

In **Content → Blog Posts**, open **Wireframe → Templates, linked blocks and publication checks**. Start with a guide template, reuse a block, or check a recommendation. In **Content → Blog Commerce Analytics**, look for unanswered catalog searches and articles with falling product clicks.

Forma Editorial Studio for Magento 2 (Magento Blog Article Module) · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.36.0 (unreleased) · Magento Open Source or Adobe Commerce 2.4.8+ within 2.4.x, Magento Framework ^103.0.8 and PHP ≥ 8.3. Apply the schema upgrade and run Magento cron. These features require no AI provider.

## How do I create and reuse a pattern?

1. With **Blog Posts** access and Studio enabled, choose **Compare two choices**, **First purchase guide** or **Build a kit**. Inserting appends blocks to the current wireframe. Review the headings and supply real copy and product references. A wireframe supports 50 blocks and one product slot.
2. With **Manage Studio Pattern Library**, name a selected block or save the whole wireframe as a template. Each store scope, including All Store Views, has its own library of up to 60 entries. Changing the article scope requires reloading the library. Portable blocks include type, heading, heading level and body. They omit product associations, credentials and agent history.
3. **Insert copy** makes independent blocks. **Insert linked block** connects a single block to a version. **Detach selected block** keeps local content and removes that connection. **Update library entry** creates a new current version. A stale save requires a reload. Keep single blocks and multi-block templates separate.
4. **Sync linked blocks** asks before replacing outdated linked blocks in this wireframe, including local edits to them. **Undo library edit** works until the next independent wireframe change. Apply the wireframe to the article and save or [submit a revision](REVISIONS.md).

## Can I update several published articles safely?

Select the updated library entry to inspect linked articles and the oldest version each uses. Open a link for individual editing or select 1–20 outdated articles and choose **Create revisions for selected articles**. This requires Blog Posts, Manage Studio Pattern Library, Edit Blog Revisions and catalog product access.

Each selected article gets its own proposed change, based on its saved wireframe. A missing association, a newer library version, conflicting product slots or a difference between the live HTML and the recompiled wireframe can prevent that individual draft. Review the per-article results. Unsaved edits in an open tab are outside the batch. Only a reviewer can approve or schedule each draft in **Blog Revisions**. Updating the library alone never modifies live articles.

## What does the publication check cover?

**Check before publishing** displays a text preview of the title, approximate path and description. Search engines can choose different snippets. Catalog access is required. For All Store Views, Studio uses its first available storefront for this check. Check other stores separately.

The check uses the current wireframe and article SKU references. It flags restricted discovery, empty product placeholders and problems with visibility, website assignment or availability. Price checks apply to a single linked simple product and one unambiguous amount in the guest catalog currency. The check is advisory. Confirm final storefront pricing and the Classic editor content before publishing.

## How do guides appear in catalog search?

Enable **Stores → Configuration → Third Party → Blog Article → Guide Discovery → Show Guides in Catalog Search** for a store. It defaults to off. The standard Magento catalog results page can show up to two matching public guides in a separate section. The product search index and its ranking stay intact. Custom search pages need the corresponding layout block.

Search counters also require **Commerce Analytics**, website consent and a valid form key. Tracking respects Do Not Track and Global Privacy Control. The module uses Magento's existing store-scoped query ID. A first search without a persisted ID can show guides without being counted. Within 30 minutes, a session counts once per query and store and contributes at most the first observed guide or product click.

Daily counts expire after 90 UTC days through cron. The module stores query IDs and counters. It reads display text from Magento's native search table. Short, long, punctuation-heavy and long numeric inputs are filtered, but even plain words may identify individuals. Limit report access and review your store's retention policy for the native search table.

## Which guides should I review first?

Open **Content → Blog Commerce Analytics**, choose a store and select 7, 30 or 90 days. **Editorial priorities** combines a decline in product clicks with current [Blog Content Health](COMMERCE_GUIDES.md) warnings. This read-only table requires Blog Commerce Analytics, Blog Content Health and catalog product permissions. Opening an article for editing also requires Blog Posts access.

1. The report compares the selected UTC period, including today, with the preceding period of equal length. It considers up to 100 active published articles for that store or all stores, ranked by previous product clicks.
2. It checks up to 20 of the largest declines for current issues. Guides with linked product availability or stock index warnings come first. Other warnings, including the 180-day article age check, come next. Remaining declines follow.
3. Within each group, larger click losses come first. An equal loss is resolved by ascending post ID.

For example, a chair guide with fewer clicks and a newly unavailable product deserves a catalog check before a rewrite. The report cannot establish why clicks fell. Review consent coverage, campaigns and the partial current day before acting. For articles without a measured decline, use **Blog Content Health** directly.

## How should I interpret the reports?

- **Unresolved catalog searches** shows up to 30 terms with at least five counted views in the selected window. Empty product results can overlap with no tracked clicks. Click tracking depends on standard Magento product selectors. **Start a guide** opens an unsaved, inactive post for the selected store and requires Blog Posts permission.
- The article table compares 7, 30 or 90 UTC days including today with the preceding equal period. It considers up to 100 active published articles ranked by previous product clicks, then shows the biggest declines first. Check data coverage, availability, campaigns and the incomplete current day before acting. Assisted orders count orders without assigning revenue.
- For organic traffic, select two UTF-8 Search Console **Pages** CSV exports of up to 5 MB each. English and Korean page and click headers are supported. The browser compares direct article URLs under the selected store's blog path that appear in both files, showing up to 20 losses. Missing rows are not treated as zero. Files stay in the browser. There is no Google account connection or background upload.
