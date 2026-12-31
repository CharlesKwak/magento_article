# Release Notes

## 2.36.0 - Unreleased

**Forma Editorial Studio for Magento 2** helps shoppers narrow down products in a guide and editors spot guides that need attention. The [Phase 13 Git tag](https://github.com/forma-editorial/magento-editorial-studio/tree/v2.36.0-alpha.1) identifies a development snapshot for staging. The latest stable GitHub release remains [v2.35.0](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0).

`thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · GPL-2.0-only · Magento Open Source or Adobe Commerce 2.4.8+ within 2.4.x · `magento/framework` ^103.0.8 · PHP ≥ 8.3

### Added in Phase 13

- [Product finder](SHOPPING.md#how-can-shoppers-narrow-down-a-guide) lets shoppers combine merchant-defined criteria and count saleable products that match every selection. The browser keeps these choices on the current page. Resetting the finder preserves purchase selections.
- [Editorial priorities](PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) combines declining product clicks with current content health checks in **Blog Commerce Analytics**. Authorized editors can see which guides have issues with linked products before investigating other declines.

### Installation and upgrade

[Check out `v2.36.0-alpha.1`](PACKAGIST.md#how-do-i-reproduce-the-phase-13-snapshot) in a separate working directory. The module and Composer manifests use `2.36.0` for this development series. Record the commit with each ZIP. Run `bin/magento setup:upgrade`, refresh static assets and clean Magento caches on staging. Phase 13 adds no database tables, store tracking events or external service requirements.

## 2.35.1 - Unreleased Marketplace candidate

**Forma Editorial Studio for Magento 2** lowers the module’s PHP minimum from 8.4 to 8.3 at [commit `944eecb`](https://github.com/forma-editorial/magento-editorial-studio/tree/944eecb2d7e1dc8a9169c85eb711e01e8ebd6211). The [published 2.35.0 release](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) still requires PHP ≥ 8.4.

`thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · GPL-2.0-only · Magento Open Source or Adobe Commerce 2.4.8+ within 2.4.x · `magento/framework` ^103.0.8

### Comment privacy

Public REST and GraphQL comment lists and submission responses no longer include the author's email address. GraphQL keeps the nullable `author_email` field and returns `null` in public responses. REST consumers must accept an absent or null value. Authorized moderation and configured notification emails retain access. Purge any cached public comment responses when upgrading.

### Phase 12 · Compatibility and packaging

- The module-root ZIP passed [Docker integration tests](../tests/magento/README.md) on Magento Open Source 2.4.8-p5 with PHP 8.3 or 8.4 and Magento Open Source 2.4.9 with PHP 8.5. Verify results for the specific commit and test Adobe Commerce separately.
- Fresh installs use the declarative `etc/db_schema.xml` and setup patches. The legacy `InstallSchema.php` has been removed.
- The PHP archive builder checks the module version and normalizes ZIP entries. The module-root ZIP declares its Magento runtime dependencies in its Composer manifest. The repository still supports standalone tests without a Magento installation.
- The Docker checks compile production code, deploy static files for en_US and ko_KR, reindex and verify Varnish cache hits and preview rejection. The coding standard check reports all warnings and fails on errors or severity 10 findings.
- The [Marketplace preparation guide](MARKETPLACE.md) covers package checks and submission prerequisites.

### Testing an upgrade

[Build from source](INSTALLATION_GUIDE.md#method-c--manual-zip-package) and record the commit. Confirm the PHP version used by the web server, CLI and cron against your Magento patch. Back up the store, run `bin/magento setup:upgrade` on staging and verify compilation, storefront and Admin access.

## 2.35.0 - 2026-12-28

**Forma Editorial Studio for Magento 2** lets editors update a buying guide while the published article stays online. Shoppers can compare catalog details, choose what to add to their cart and follow a topic by email.

`thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · GPL-2.0-only · Magento Open Source or Adobe Commerce 2.4.8+ within 2.4.x · `magento/framework` ^103.0 · **PHP ≥ 8.4**

> **Upgrade requirement.** The minimum PHP version has increased from 8.1 to 8.4. Verify the web, CLI and cron runtimes against your Magento patch before upgrading.

### Added in Phases 6–11

| Phase | What changes for merchants and readers |
|---|---|
| [6 · Revision review](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/REVISIONS.md) | Compare content, product links and Studio data. Approve immediately or schedule in UTC. Publication keeps the URL, comments and counters. Restore an archived version as a new draft. A changed post or catalog can require a new review. |
| [7 · Product comparison](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/SHOPPING.md) | Choose up to five public catalog attributes per category, with optional unit labels and use cases. Readers can hide matching rows and compare two products at a time on mobile. |
| [8 · Reusable layouts](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/PATTERNS_AND_INSIGHTS.md) | Start from a comparison, first purchase or kit template. Copy a layout or link one block. Review affected articles and propose revisions for up to 20 at once. A mismatched live article requires individual review. Preview search text and check product warnings before publication. |
| [9 · Shopping from guides](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/SHOPPING.md) | Offer merchant-selected up-sells when a product is unavailable and cross-sells as extras. Shoppers choose eligible simple products. Each cart addition is checked independently, so successful additions remain if another fails. |
| [10 · Search and reports](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/PATTERNS_AND_INSIGHTS.md) | Show up to two public guides in catalog search. Review terms with at least five consented views and compare article activity over 7, 30 or 90 days. Compare two Search Console Pages CSV exports in the browser without uploading them. |
| [11 · Weekly email](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/DIGEST.md) | Readers confirm a subscription for one store and category. A weekly digest includes up to three eligible articles from the previous UTC week. It checks visibility and availability before sending. Readers can unsubscribe even when delivery is disabled. |

### Studio and integrations

- [Editorial Studio](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/AI_STUDIO.md) adds Brief, Sitemap, Wireframe and Design alongside the Classic Form. Manual editing and responsive previews work without an AI key. Merchants can configure their own OpenAI, Anthropic, Gemini or compatible HTTPS provider for optional drafting assistance.
- [Model Context Protocol](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/MCP_INTEGRATION.md) adds a CLI server, an optional authenticated HTTP endpoint and an outbound client for approved tools. Draft writes require separate permission. Storefront WebMCP remains read-only.

### Changed and default settings

- The Magento Blog Article Module now uses the Forma Editorial Studio name. Composer and Magento identifiers stay the same.
- Attribute comparison and selected-item cart controls start enabled for eligible products. Substitutes, extras, guide results in catalog search, analytics and weekly email start disabled. Analytics also requires consent.
- AI provider requests, inbound HTTP MCP and outbound MCP connections require explicit configuration. Direct post publishing remains available to roles with Blog Posts permission.

### Installation and upgrade

1. Back up the database, configuration, code and media. Follow the [installation guide](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/INSTALLATION_GUIDE.md) on staging. Pin Composer to `thirdparty/module-blog-article:2.35.0` through GitHub VCS or use one ZIP below.
2. Verify the download against `SHA256SUMS`. For a manual installation, extract `thirdparty-blog-article-2.35.0.zip` outside Magento and copy only `app/code/ThirdParty/BlogArticle/`. The alternative `thirdparty-blog-article-module-2.35.0.zip` has the module manifest at the archive root.
3. Enable `ThirdParty_BlogArticle` on a fresh installation. Run `php bin/magento setup:upgrade` for Studio state, revisions, patterns, search counters, subscriptions and rate limits. Compile DI, deploy static assets for your locales and refresh caches.
4. Check role permissions, cron and store URLs. Test scheduled changes and mail with a staging inbox before enabling delivery. Verify catalog links and guest cart behavior with your theme.

### Verification

The Docker integration suite uses Magento Open Source 2.4.8, PHP 8.4, MariaDB 11.4 and OpenSearch 3.1. It covers upgrade, DI compilation, revision conflicts and restoration, linked proposals, product selection, consent, catalog search and weekly digest delivery through a fake mail transport.

[User guide](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.35.0/docs/USER_GUIDE.md) · [Full comparison](https://github.com/forma-editorial/magento-editorial-studio/compare/v2.34.0...v2.35.0)

---

## 2.34.0 - 2026-12-27

Magento Blog Article Module 2.34.0 connects buying guides to the store catalog. Readers can compare products and add eligible items to their carts. Editors can find guides affected by a catalog change and measure which articles assisted checkout.

`thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · GPL-2.0-only · Magento Open Source or Adobe Commerce 2.4.x · `magento/framework` ^103.0 · PHP ≥ 8.1, subject to the host's requirements.

### Added

- **Product selection and shopping.** Search by SKU or name in Admin. Place `[blog-products]` in its own paragraph to show images, catalog prices, availability and product comparison. Eligible simple products support direct cart additions. Signed previews disable purchases. [Buying guides](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.34.0/docs/COMMERCE_GUIDES.md)
- **Blog Content Health.** Filter published guides by store, SKU and age. Inspect missing or disabled products, website and visibility mismatches, stock warnings and indexing restrictions. The price check compares a single unambiguous article amount with the guest price of one linked simple product.
- **Blog Commerce Analytics.** Count consented impressions, product clicks, cart additions and assisted orders by store, post and product. Optional data layer events work with a merchant's tag manager. Assisted orders indicate checkout activity, not paid revenue. [Measurement and consent](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.34.0/docs/ANALYTICS.md)
- **Editorial assistant.** Request a guide, recommendations, claim review, internal links, an excerpt or a translation. The editor must confirm each request and review the suggestion. The optional integration requires an OpenAI project key and may incur charges.
- **Migration.** Import supported WordPress, Magefan and Mageplaza CSV snapshots. Map staged media and existing categories and tags. Preview and explicitly apply store-specific 301 redirects, then roll back eligible redirects using the manifest. [Migration runbook](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.34.0/docs/MIGRATION.md)
- **Public discovery.** Store-specific article indexes, JSON Feed, Markdown and read-only WebMCP tools respect post and store restrictions. Feeds and WebMCP default to enabled and have independent switches. [AI discovery](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.34.0/docs/AI_DISCOVERY.md)

### Changed and fixed

- Numeric SKUs retain leading zeroes. Explicit `sku:00123` and `id:123` remove ambiguity. Bare values try exact SKU matches first. REST and GraphQL accept product IDs. Invalid references stop saves before replacing links. Post, tag and product changes share a transaction.
- The storefront filters ineligible catalog products. CSV export and reimport preserve product SKUs. Approved article images retain alt text and captions through restricted HTML rendering.
- The responsive journal layout includes search suggestions, match highlighting and native sharing with fallbacks. Keyboard focus, text contrast, pagination, filter state and narrow layouts received updates.
- Editors can save drafts and schedule posts in UTC. Save conflicts preserve editor input. New sample posts start as drafts. Existing examples keep their publication status.
- Public article metadata uses canonical identifiers. The sitemap excludes posts with `noindex` or `none`. View counts no longer change the last edit time.
- Fixed routing loops, Admin ACL structure, related-post queries and REST update IDs. Added real Magento Open Source 2.4.8 installation, DI compilation and guest cart checks to CI.

### Installation and upgrade

1. Back up the store database, media and code. Test on staging. Choose the GitHub VCS constraint `2.34.0` or a single ZIP format. The application ZIP includes the `app/code` path. Copy only the module directory into Magento. The module-root ZIP is for tools that expect `registration.php` at the root.
2. Run `php bin/magento setup:upgrade` to create the `thirdparty_blogarticle_analytics` table. Use your normal deployment process to recompile DI, deploy static assets for active themes and locales and refresh caches.
3. Review Admin role permissions and previously published sample content. Check numeric product references, dry-run imports and verify a guide in each store view.
4. Commerce analytics, data layer events and the editorial assistant start **disabled**. Configure consent and review the information sent to the AI provider before enabling them.

[Installation guide](https://github.com/forma-editorial/magento-editorial-studio/blob/v2.34.0/docs/INSTALLATION_GUIDE.md) · [Full comparison](https://github.com/forma-editorial/magento-editorial-studio/compare/v2.33.0...v2.34.0)

---

## 2.33.0 - 2026-07-14

### Added
- **Category sort order** (`sort_order` column, Admin edit/grid, storefront/API sort by order then name)
- **Show Share Links on Post** config (disable X/Facebook/LinkedIn/Email/Copy block)
- **Open Graph article meta**: `article:author` (name + profile URL), `article:published_time`, `article:modified_time`, `article:section`, `article:tag`, `og:site_name`
- JSON-LD author `url`, `articleSection`, `keywords`

### Changed
- Module / package version **2.33.0**
- Category CLI create supports `--sort-order`

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Adds `sort_order` (unsigned int, default 0) on `thirdparty_blogarticle_category`.

---

## 2.32.0 - 2026-07-14

### Added
- **List sort modes**: newest, oldest, title A–Z / Z–A, most viewed (config + `?sort=` + GraphQL/REST `sort`)
- Storefront sort dropdown on blog list / filters
- **CLI** `blogarticle:post:preview-url --id=N` (optional `--url-key`, `--force-token`, `--store`, `--ttl`)
- RSS feed honors `sort` (and config default)

### Changed
- Module / package version **2.32.0**
- `PostFilter::applySort()`; `applyDefaultSort()` maps to newest

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.32.0.

---
## 2.31.0 - 2026-07-14

### Added
- **RSS archive filters**: `year` / `month` on `/blog/rss/feed/` (list page RSS keeps archive params)
- **Signed draft preview**: Admin **Preview draft** for disabled or scheduled posts (`?preview=` HMAC token)
- Config **Display → Draft Preview Token Lifetime (hours)** (default 48)
- Preview mode storefront banner + `NOINDEX,NOFOLLOW`; view_count not incremented

### Changed
- Module / package version **2.31.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.31.0. Tokens use Magento `crypt/key` for HMAC.

---
## 2.30.0 - 2026-07-14

### Added
- **Sitemap** monthly archive URLs (`blog/archive/YYYY/MM`) via ItemProvider
- **Comment pagination** on REST: optional `page` / `pageSize` for post comments and admin list
- REST **counts**: `GET …/posts/:postId/comments/count`, `GET …/comments/count`
- GraphQL **`comments(pageSize, currentPage)`** optional paging; **`commentsConnection`** with `total_count`

### Changed
- Module / package version **2.30.0**
- Default GraphQL `comments` still returns all when `pageSize` is 0 (legacy)

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.30.0. Regenerate sitemap after deploy if needed.

---
## 2.29.0 - 2026-07-14

### Added
- **Tag description** (DB column + Admin edit + storefront tag list intro; GraphQL `BlogTag.description`)
- **REST** `GET /V1/blogarticle/archives?limit=24` (public monthly archive buckets)
- Filter intro helper `getFilterDescription()` (category or tag)

### Changed
- Module / package version **2.29.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Adds nullable `description` on `thirdparty_blogarticle_tag`.

---
## 2.28.0 - 2026-07-14

### Added
- **Admin mass Duplicate** for posts (max 20 per run) → disabled drafts
- **Category description** field (DB column + Admin edit + storefront category list intro)
- GraphQL **`blogArchives(limit)`** monthly buckets
- GraphQL / repository **`year` / `month`** filters on `blogPosts` / `getList`

### Changed
- Module / package version **2.28.0**
- Category GraphQL type includes `description`
- Taxonomy CSV export includes `description` column (empty for tags)

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Adds nullable `description` on `thirdparty_blogarticle_category`.

---
## 2.27.0 - 2026-07-14

### Added
- **Reading progress bar** on post detail (Display → Show Reading Progress Bar)
- **Admin post grid** **Published** column (`published_at`, date filter/sort)

### Changed
- Module / package version **2.27.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:static-content:deploy -f
php bin/magento setup:di:compile
```
No new DB columns in 2.27.0.

---
## 2.26.0 - 2026-07-14

### Added
- **Admin Duplicate** post (grid + edit) → disabled draft with unique `url_key`, tags & product links copied
- **CLI** `blogarticle:post:duplicate --id=N` (optional `--keep-status`)
- **Search** matches `excerpt`, `author`, and `meta_title` (in addition to title/content/url_key)
- **Post breadcrumbs / JSON-LD BreadcrumbList** include category when set

### Changed
- Module / package version **2.26.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.26.0.

---
## 2.25.0 - 2026-07-14

### Added
- **Admin storefront preview**: “View on storefront” on post edit; **View** action in post grid
- **Sidebar Recent Comments** (approved only) with post links
- Config: **Sidebar → Show Recent Comments** / count

### Changed
- Module / package version **2.25.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.25.0.

---
## 2.24.0 - 2026-07-14

### Added
- **Related posts** ranking: same category → shared tags → recent fill; config **Display → Related Posts Limit**
- **Monthly archive** URLs `/blog/archive/YYYY` and `/blog/archive/YYYY/MM`
- **Sidebar Archive** block with month counts (config under Sidebar)
- `PostFilter::applyYearMonth`, `Model/Archive` monthly buckets

### Changed
- Module / package version **2.24.0**
- `PostRepository::getRelated()` fills from tags when category matches are short

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.24.0.

---
## 2.23.0 - 2026-07-14

### Added
- **Admin post grid** featured **Image** thumbnail column (`FeaturedImage` UI column)
- **Storefront table of contents** on post detail from body `h2`–`h4` headings (auto IDs + anchor links)
- Config **Stores → Configuration → Blog Article → Display**: Show Table of Contents, Minimum Headings for TOC
- TOC stylesheet `view/frontend/web/css/blogarticle-toc.css`

### Changed
- Module / package version **2.23.0**
- `getPreparedContentHtml()` injects heading `id` attributes used by the TOC

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:static-content:deploy -f
php bin/magento setup:di:compile
```
No new DB columns in 2.23.0.

---
## 2.22.0 - 2026-07-14

### Added
- **Full Page Cache** tag purge via `Magento\PageCache\Model\Cache\Type` when posts/comments change
- **Admin post grid** column **Views** (`view_count`, sortable/filterable)
- **Body content lazy images**: `getPreparedContentHtml()` adds `loading="lazy"` to `<img>` in post HTML (when lazy-load config is on)
- Allowed content tags now include `img`, `figure`, `figcaption`, `blockquote`, `code`, `pre`

### Changed
- Module / package version **2.22.0**
- Module sequence includes `Magento_PageCache`

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.22.0.

---

## 2.21.0 - 2026-07-14

### Added
- **CLI** `blogarticle:stats` — posts/comments/views summary
- **Cache flush observer** for Post/Comment save & delete (block cache tags only)
- **Admin dashboard**: pending badge, recently updated posts, top viewed posts
- **Featured image dimensions** (`width`/`height`) when media file is local (CLS)
- Post view **cache identities** include related post tags

### Changed
- Module / package version **2.21.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.21.0.

---

## 2.20.0 - 2026-07-14

### Added
- **Pagination link rels**: `rel=prev` / `rel=next` on multi-page blog list (head + pageConfig)
- **FAQPage JSON-LD** on blog list (optional): built-in Q&A or custom JSON in config
- **CLI**
  - `blogarticle:post:create --meta-robots=…`
  - `blogarticle:post:update --id=… --meta-robots=…` (and other fields)
- CSV **export** includes `meta_robots`; `post:show` prints it

### Changed
- Module / package version **2.20.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.20.0 (uses `meta_robots` from 2.19).

---

## 2.19.0 - 2026-07-14

### Added
- **Per-post Meta Robots** (`meta_robots` column + Admin select + page robots meta)
- **Lazy-load featured images** on list/post (config Display → Lazy-load Featured Images)
- **Optional amphtml link hint** on post detail (SEO → amphtml pattern with `{base_url}`, `{url_key}`, `{post_id}`)
- GraphQL / CSV / WordPress mapper support for `meta_robots`

### Changed
- Module / package version **2.19.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Adds nullable column `meta_robots` on `thirdparty_blogarticle_post`.

---

## 2.18.0 - 2026-07-13

### Added
- **Canonical** `<link rel="canonical">` on list/filter and post detail pages
- **hreflang** alternates for multi-store (config: SEO → Emit hreflang Alternates), plus `x-default`
- **Reading mode** on post detail (`?reading=1`): 1-column layout, sidebar removed, toggle link (config: Display → Show Reading Mode Link)

### Changed
- Module / package version **2.18.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.18.0.

---

## 2.17.0 - 2026-07-13

### Added
- **List / filter page SEO**: Open Graph + Twitter cards + JSON-LD `CollectionPage` and `BreadcrumbList` (`list/seo.phtml`)
- **Post detail JSON-LD**: Article + `BreadcrumbList` in `@graph`
- **GraphQL** `related_posts(limit: Int = 3)` with max 20; uses shared PostMapper

### Changed
- Module / package version **2.17.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.17.0.

---

## 2.16.0 - 2026-07-13

### Added
- **GraphQL / REST author filter**: `blogPosts(author: "jane-doe")` and `getList(..., $author)`
- **RSS filtered feeds**: `/blog/rss/feed/?category=`, `?tag=`, `?author=` (title uses blog name)
- **Sitemap**: blog index, category URLs, tag URLs (in addition to posts)
- List page RSS link inherits active category/tag/author filters

### Changed
- Module / package version **2.16.0**
- GraphQL `Posts` resolver uses shared `PostMapper` (includes `view_count`)

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns. Regenerate sitemap after upgrade for new URLs.

---

## 2.15.0 - 2026-07-13

### Added
- **REST comment admin APIs**
  - `GET /V1/blogarticle/comments?status=all|approved|pending&postId=`
  - `GET /V1/blogarticle/comments/:commentId`
  - `PUT /V1/blogarticle/comments/:commentId` (save)
  - Existing: `PUT .../approve`, `DELETE .../:commentId`, public submit/list-by-post
- **REST stats**: `GET /V1/blogarticle/stats` (posts, comments, views, …)
- `BlogStatsManagementInterface` shared by REST + GraphQL `blogStats`

### Changed
- Module / package version **2.15.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.15.0.

---

## 2.14.0 - 2026-07-13

### Added
- **GraphQL**
  - `BlogPost.view_count`
  - `approveBlogComment(comment_id)` / `deleteBlogComment(comment_id)` (admin/integration)
  - `blogStats` query (posts, comments, categories, tags, views) for admin/integration
- **Admin dashboard** block: posts enabled/total, pending comments, total views + quick links
- **PostInterface `view_count`** exposed via repository / GraphQL mapper
- Packagist maintainer checklist in [PACKAGIST.md](./PACKAGIST.md)

### Changed
- Module / package version **2.14.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.14.0.

---

## 2.13.0 - 2026-07-13

### Added
- **Comment CSV import**: `blogarticle:comment:import path.csv [--dry-run] [--update]`
  - Columns: `post_id` or `post_url_key`, `author_name`, `content`, optional `parent_id`, `author_email`, `is_approved`, `comment_id`, `creation_time`
  - Sample: `docs/samples/comments_import_sample.csv`
- **Post CSV `product_skus` column** — links catalog products during `blogarticle:post:import`
- Git tag **v2.12.0** published for Packagist/VCS consumers

### Changed
- Module / package version **2.13.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
```
No new DB schema in 2.13.0.

---

## 2.12.0 - 2026-07-13

### Added
- **WordPress CSV import format**: `blogarticle:post:import file.csv --format=wordpress` maps `post_title`, `post_content`, `post_name`, `post_status`, Yoast-style meta columns, etc.
- Sample: `docs/samples/wordpress_posts_import_sample.csv`
- **Declarative schema**: `etc/db_schema.xml` + `db_schema_whitelist.json` for all core tables (including `view_count`, `post_product`, comment `parent_id`)
- **Packagist / Composer guide**: [docs/PACKAGIST.md](./PACKAGIST.md) (VCS, path, Packagist publish, ZIP modes)
- `scripts/package_module.sh` reads version from `composer.json`; supports `--module-root` flattened ZIP

### Changed
- Module / package version **2.12.0**
- `PostCsvImporter` accepts `format` argument (`native` | `wordpress`)

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
```
No new runtime tables beyond 2.11; declarative schema documents current DB state for Magento schema tools.

---

## 2.11.0 - 2026-07-13

### Added
- **Most viewed** posts: `view_count` column + storefront counter on post open + sidebar block
- **Product ↔ post** links: Admin “Related Product SKUs”, post detail related products, product page related posts
- **Author landing** URLs: `/blog/author/{slug}` (filter list by author)
- **Migration guide**: [docs/MIGRATION_GUIDE.md](./MIGRATION_GUIDE.md) (WordPress / CSV / Magento blogs)
- Config: sidebar most-viewed toggle/count; catalog related-posts toggle/limit
- Schema patch `AddViewCountAndProductLink`

### Changed
- Module / package version **2.11.0**
- Module sequence includes `Magento_Catalog`

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Adds `view_count` on `thirdparty_blogarticle_post` and table `thirdparty_blogarticle_post_product`.

---

## 2.10.0 - 2026-07-13

### Added
- **Merchant UX (Mageplaza-style discoverability)**
  - Admin **General**: blog name, show link in **top menu**, show **footer** link
  - Admin **SEO**: meta title/description for the blog list page
  - Admin **Sidebar**: enable sidebar, recent post count, optional search box
  - Storefront **top navigation** plugin (`Plugin/Topmenu`)
  - Storefront **footer** link (`Block/Link` + `default.xml`)
  - **Widget** “Blog Article — Recent Posts” for CMS pages/blocks (`etc/widget.xml`)
  - Blog **sidebar** on list + post pages (search + recent posts, `2columns-right`)
  - **CMS static block slots** on post view / sidebar (documented identities)
  - **i18n** packs: `en_US`, `ko_KR`

### Changed
- Module / package version **2.10.0**
- List/post layouts use `2columns-right` when sidebar is used
- Breadcrumbs and list title use configurable blog name

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.10.0. Configure under **Stores → Configuration → Third Party → Blog Article**.

---

## 2.9.0 - 2026-07-12

### Added
- CSV **export** CLI (writes under `var/export/` by default):
  - `blogarticle:post:export [--file=…] [--status=all|enabled|disabled]`
  - `blogarticle:comment:export [--file=…] [--status=all|approved|pending] [--post-id=N]`
  - `blogarticle:category:export` / `blogarticle:tag:export`
- Storefront UX polish on post detail:
  - Magento **breadcrumbs** (Home → Blog → post)
  - Clickable **category** and **tag** links (clean URLs)
  - **Reading time** estimate
  - **Share** links (X, Facebook, LinkedIn, email) + **Copy link**
  - **Previous / next** post navigation
- List page breadcrumbs (Home → Blog → filter heading when active)

### Changed
- Module / package version **2.9.0**
- Post export columns are import-compatible (plus post_id / timestamps)

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.9.0.

---

## 2.8.0 - 2026-07-12

### Added
- Admin **Media Gallery** picker for featured image (Magento CMS media browser)
- Clear featured image control + live preview
- Taxonomy delete CLI:
  - `blogarticle:category:delete <id|url_key> --force`
  - `blogarticle:tag:delete <id|url_key> --force`
- CSV bulk import:
  - `blogarticle:post:import path/to/file.csv [--dry-run] [--update]`
  - Sample file: `docs/samples/posts_import_sample.csv`
  - Service: `PostCsvImporter`

### Changed
- Module / package version **2.8.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns. Media Gallery requires Magento CMS media browser routes (standard Admin).

---

## 2.7.0 - 2026-07-12

### Added
- Admin post **WYSIWYG** (TinyMCE via Magento CMS editor) for the Content field
- Taxonomy CLI:
  - `blogarticle:category:list|create|set-status`
  - `blogarticle:tag:list|create|set-status`
- Module sequence dependency on `Magento_Cms` for WYSIWYG config

### Changed
- Module / package version **2.7.0**
- Post edit layout loads Magento `editor` handle for TinyMCE assets

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.7.0. Ensure Magento CMS module is enabled.

---

## 2.6.0 - 2026-07-12

### Added
- Category & tag Admin grid **mass Enable / Disable** (plus existing Delete)
- CLI create/delete posts:
  - `bin/magento blogarticle:post:create --title=... --content=... [options]`
  - `bin/magento blogarticle:post:delete <id|url_key> --force`

### Changed
- Module / package version **2.6.0**
- Full post CLI set: list, show, create, set-status, delete

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.6.0.

---

## 2.5.0 - 2026-07-12

### Added
- Admin post grid **mass actions**: Enable, Disable (plus existing Delete)
- CLI commands:
  - `bin/magento blogarticle:post:list [--status=all|enabled|disabled] [--limit=50] [--search=…]`
  - `bin/magento blogarticle:post:show <id|url_key>`
  - `bin/magento blogarticle:post:set-status <id> enabled|disabled`

### Changed
- Module / package version **2.5.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
No new DB columns in 2.5.0.

---

## 2.4.0 - 2026-07-12

### Added
- **Author** field on posts (Admin, storefront list/detail, REST data model, GraphQL `author`)
- **Clean category/tag URLs**:
  - `/blog/category/{url_key}`
  - `/blog/tag/{url_key}`
  - Legacy `?cat=` / `?tag=` query filters still work
- **SEO**: Open Graph + Twitter Card meta tags and **JSON-LD Article** on post detail
- List page heading and document title when a category/tag filter is active
- Schema patch `AddAuthorColumn`

### Changed
- Module / package version **2.4.0**
- Category/tag nav links use clean URLs

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```

---

## 2.3.0 - 2026-07-12

### Added
- **Threaded comments** (one nesting level): `parent_id` on `thirdparty_blogarticle_comment`
  - Storefront: Reply action nests under parent; deeper replies attach to the root parent
  - Admin comment grid: **Parent ID** column
  - GraphQL / REST data models expose `parent_id`
- **Optional Google reCAPTCHA** for storefront and GraphQL comment submit
  - Config: enable, site key, secret key (encrypted), v3 min score
  - Storefront v2 checkbox widget when enabled
  - GraphQL: `recaptcha_token` argument on `submitBlogComment`
- Schema patch `AddCommentParentId` for upgrades from 2.2.x

### Changed
- Module / package version **2.3.0**
- Fresh installs create comment table with `parent_id` from the start

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Configure reCAPTCHA under **Stores → Configuration → Third Party → Blog Article → Comments** (off by default).

---

## 2.2.0 - 2026-07-12

### Added
- Comment **spam protection**: honeypot, minimum submit delay, multi-link filter
- **Email notification** when a new comment is submitted (configurable recipient)
- Email template `blogarticle_comment_notification`
- Config: spam on/off, min seconds, notify on/off, notify email, max image upload KB
- Featured image upload: size limit + file dispersion under `media/blogarticle/`

### Changed
- Module / package version **2.2.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Ensure store email transport works for notifications. No new DB tables.

---

## 2.1.0 - 2026-07-12

### Added
- **GraphQL mutations** (admin/integration identity):
  - `createBlogPost`, `updateBlogPost`, `deleteBlogPost`
- **Comments**:
  - Table `thirdparty_blogarticle_comment`
  - Storefront list + submit form on post detail
  - Admin **Content → Blog Comments** UI grid (approve / mass approve / delete)
  - Config: enable comments, auto-approve
  - REST: list/submit public; approve/delete admin
  - GraphQL: `comments` on `BlogPost`, `submitBlogComment` mutation

### Changed
- Module / package version **2.1.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```
Configure comments under **Stores → Configuration → Third Party → Blog Article → Comments**.

---

## 2.0.0 - 2026-07-12

### Added
- **Scheduled publish visibility**: Enabled posts with future `published_at` stay hidden until that time
- FPC/block **cache identities** on posts and list/detail blocks
- Cron job every 5 minutes flushes blog cache tags when scheduled posts become due
- Admin **UI Component grids** for Categories and Tags (filters, mass delete)
- Mass delete controllers for categories/tags

### Changed
- Module / package version **2.0.0** (feature-complete blog MVP stack)
- Public surfaces (list, detail, REST, GraphQL, RSS, sitemap) honor publish schedule

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
# ensure cron is running: bin/magento cron:run
```
No new DB columns in 2.0.0 (uses existing `published_at`).

---

## 1.9.0 - 2026-07-12

### Added
- Multi-store field `store_id` (NULL/0 = all store views)
- Admin Store View selector on post form
- Storefront/API/RSS/sitemap filtered by current store
- Magento **Sitemap** item provider for blog posts (`blog/{url_key}`)
- Admin **UI Component** grid for Blog Posts (filters, paging, mass delete)
- Mass delete action `blogarticle/post/massDelete`

### Changed
- Module / package version **1.9.0**
- Sequence includes `Magento_Ui`, `Magento_Sitemap`

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
# regenerate sitemap from Marketing > SEO & Search > Site Map
```

---

## 1.8.0 - 2026-07-12

### Added
- Post `excerpt` and `published_at` fields (list summary + sort order)
- Admin **featured image file upload** to `pub/media/blogarticle/`
- `FeaturedImageUploader` helper (upload + URL resolve)
- Public **RSS 2.0** feed at `/blog/rss/feed`
- Storefront RSS link on blog list
- List sort uses `IFNULL(published_at, creation_time) DESC`

### Changed
- Module / package version **1.8.0**
- Manual excerpt preferred over auto-truncation when set

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
# ensure pub/media/blogarticle is writable by web/php user
```

---

## 1.7.0 - 2026-07-12

### Added
- Post fields: `featured_image`, `meta_title`, `meta_description`
- Schema patch `AddFeaturedImageAndMeta`
- Admin form fields for image URL and SEO meta
- Storefront list/detail featured image display
- Detail page **Related posts** (same category, fallback recent)
- REST `GET /V1/blogarticle/posts/:postId/related`
- GraphQL `related_posts` on `BlogPost` + media/meta fields
- Page title/description from meta fields on detail view

### Changed
- Module / package version **1.7.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```

---

## 1.6.0 - 2026-07-12

### Added
- **Tags** (`thirdparty_blogarticle_tag` + `thirdparty_blogarticle_post_tag` M2M)
- Admin **Content → Blog Tags** CRUD
- Post multi-select tags; storefront tag cloud filter (`?tag=news`)
- Sample tags **News** / **Guide** and links to sample posts
- REST `/V1/blogarticle/tags*` (read anonymous, write ACL)
- GraphQL `blogTags`, `blogTag`, `blogPosts(tagId)`, `tag_ids` on posts
- `PostInterface.tag_ids` for REST write

### Changed
- Module / package version **1.6.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```

---

## 1.5.0 - 2026-07-12

### Added
- **Blog categories** table `thirdparty_blogarticle_category` and `post.category_id`
- Admin **Content → Blog Categories** CRUD
- Post form category assignment; Admin/storefront category filters
- Default **General** category seed + assign existing posts
- REST category read/write (`/V1/blogarticle/categories*`)
- REST post **write** (POST/PUT/DELETE) with ACL `ThirdParty_BlogArticle::posts`
- GraphQL `blogCategories`, `blogCategory`, `blogPosts(categoryId)`
- Storefront category nav (`?cat=general`)

### Changed
- Module / package version **1.5.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile
```

---

## 1.4.0 - 2026-07-12

### Added
- **Storefront search** (`?q=`) on title, content, and url_key
- **Admin list filters**: free-text search + status (All / Enabled / Disabled)
- **GraphQL** queries:
  - `blogPosts(pageSize, currentPage, search)`
  - `blogPost(id, url_key)`
- Admin config: **Stores → Configuration → Third Party → Blog Article → Posts Per Page**
- REST `GET /V1/blogarticle/posts/count?search=`
- REST/GraphQL list `search` parameter
- Shared `PostFilter` + `Config` helpers
- Module sequence: Backend, Store, GraphQl

### Changed
- Module / package version **1.4.0**
- Default list page size still 5 (now configurable 1–50)

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento setup:di:compile   # production / GraphQL schema
```
No DB schema change from 1.3.0.

---

## 1.3.0 - 2026-07-12

### Added
- Storefront **pagination** on the blog list (`?p=2`, 5 posts per page by default)
- **Clean URLs** via custom router: `/blog/{url_key}` → post detail
- **REST API** (anonymous read, enabled posts only):
  - `GET /rest/V1/blogarticle/posts?page=1&pageSize=10`
  - `GET /rest/V1/blogarticle/posts/:postId`
  - `GET /rest/V1/blogarticle/posts/url/:urlKey`
- Service contracts: `PostRepositoryInterface`, `PostInterface`

### Changed
- List/detail/Admin “View” links prefer `/blog/{url_key}`
- Module / package version **1.3.0**

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
# production:
php bin/magento setup:di:compile
```
No database schema change from 1.2.0 → 1.3.0 (code/config only).

---

## 1.2.0 - 2026-07-12

### Added
- Storefront **detail page**: `/blog/post/view/url_key/<key>` (or `id/<post_id>`)
- List page links with excerpt + **Read more**
- Schema fields: `url_key` (unique), `is_active`, `update_time`
- Schema patch `AddUrlKeyAndStatusColumns` + data patch `BackfillUrlKeysAndStatus`
- Admin form fields: URL Key, Status (Enabled/Disabled)
- Admin list columns: URL Key, Status, storefront **View** link
- `UrlKeyGenerator` for unique slug generation from title
- Frontend shows **enabled posts only**

### Changed
- Module / package version **1.2.0**
- InstallSchema creates full column set for new installs

### Upgrade notes
```bash
php bin/magento setup:upgrade
php bin/magento cache:flush
```
Existing posts receive auto-generated `url_key` values; `is_active` defaults to enabled.

---

## 1.1.0 - 2026-07-12

### Added
- Admin CRUD for blog posts:
  - **Content → Blog Posts** list with Add / Edit / Delete
  - New & Edit form (title, content)
  - Save / Save and Continue Edit
- Data patch `AddSampleBlogPosts`: seeds two sample posts when the table is empty
- Frontend empty-state message and safer content rendering (allowed HTML tags only)
- `PostFactory` for Admin controllers/blocks

### Changed
- Module setup version `1.0.0` → `1.1.0`
- Package version `1.1.0`; package ZIP name updated
- `composer.json` license field aligned to **GPL-2.0-only** (matches root `LICENSE`)
- Installation / user / dependency docs updated for CRUD and seed behavior

### Security
- Storefront `content` is filtered through `escapeHtml()` with a limited allow-list (`p`, `br`, `em`, `strong`, `a`, lists, headings)

---

## 1.0.1 - 2026-07-12 (documentation)

Documentation-only release. Module runtime code unchanged from 1.0.0.

### Added
- Expanded installation guide: requirements, install methods, seed data, production steps, uninstall, troubleshooting
- Expanded user guide: operator workflows, data model, SQL CRUD workaround, ACL, XSS notes, FAQ
- New `docs/DEPENDENCIES_AND_SBOM.md`: compatibility matrix, runtime/dev inventory, MySQL/PHP notes, SBOM generation tips

### Changed
- README reorganized for installer-first reading with links to all docs

### Known limitations (as of 1.0.x)
- No Admin UI to create/edit/delete posts *(resolved in 1.1.0)*
- No sample Data Patch on install *(resolved in 1.1.0)*
- No single-post detail page
- License metadata mismatch *(resolved in 1.1.0 composer field)*

---

## 1.0.0 - 2026-05-12

- Added marketplace-ready package metadata in `composer.json`
- Added submission-oriented documentation set:
  - Installation guide (draft)
  - User guide (draft)
  - Release notes
- Added package script for ZIP artifact generation
- Module features:
  - DB table `thirdparty_blogarticle_post`
  - Storefront list at `/blog/index/index`
  - Admin list under **Content → Blog Posts**
