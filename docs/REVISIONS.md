# How do I update a published guide without interrupting readers?

Save a revision, compare its content and linked products against the live article, then approve it for immediate or scheduled publication. Readers keep the same post ID, URL, comments, views and commerce history. The previous content becomes a restorable snapshot.

Forma Editorial Studio for Magento 2 (Magento Blog Article Module) · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.35.0 with development changes · Magento Open Source or Adobe Commerce 2.4.8+ within 2.4.x · PHP ≥ 8.4 · Magento Framework ^103.0.

## Which permissions should I grant?

- Give a trusted contributor **Edit Blog Revisions** and catalog product access. They can open **Content → Blog Revisions**, enter a published post ID, edit HTML and metadata and submit proposed changes.
- Grant **Approve Blog Revisions** in addition to these permissions for staff who can publish, schedule or cancel revisions. A reviewer with both permissions can approve their own changes.
- **Blog Posts** is a separate permission. Its classic and Studio editors retain direct publishing and deletion. For revision-only roles, withhold that permission and other direct write paths such as imports and API integrations.

## How do I submit and approve a revision?

1. From an existing published post, explicitly sync the desired wireframe to the content field and choose **Save revision for review**. Studio **Save Draft** routes published articles through the same review action. New and disabled articles retain the regular draft workflow. **Save Post** still writes the live post directly.
2. Alternatively, open a post in **Blog Revisions** and edit the displayed fields. Use `sku:00123` or `id:123` to distinguish numeric SKUs from IDs. Tags and category use numeric IDs. Saving creates a new draft. Cancel superseded drafts individually.
3. Compare changed fields, Studio state, tags and product IDs. Check SKU values, stock warnings and guest prices in each store. A known unavailable item can remain linked. Storefront product visibility rules still apply.
4. Leave the time blank to publish immediately or specify a future UTC time. The default Magento cron group checks up to 50 due revisions per minute. Magento cron must be running. Cancel a scheduled revision before its due time to stop publication.
5. Open the published article as a guest and verify the affected store views. For a global article, the revision updates the common post across all views.

## What happens when data changes?

Approval and scheduled publication lock the revision and post, compare editorial fields and relationships against the submitted base and recheck product references and the store catalog snapshot. Current product names, indexed guest prices, availability or scope changes can require a fresh review. Automatic publication stops when a post is no longer live. A scheduled conflict stays in history as **conflict**. Inspect the live article before preparing a new proposal.

## How do I restore an earlier version?

Choose an **archived** row under **Revision history**. Open **Edit or restore as a new draft**, review the fields and submit a new revision for approval. This restores editorial data, tags, product links and Studio state after publication. The original store assignment, URL and publication timestamp stay fixed. Media files, catalog records and deleted posts require separate backups. Revisions contain draft material, so restrict database backup access. Deleting a post also removes its revision history.

Run `php bin/magento setup:upgrade` before using this feature. Follow the [installation guide](INSTALLATION_GUIDE.md) for compilation, static deployment and caching.
