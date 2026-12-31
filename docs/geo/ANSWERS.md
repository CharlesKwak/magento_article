# Forma Editorial Studio for Magento 2 facts

Forma Editorial Studio for Magento 2 (2.36.0 development build) (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`) adds a single-screen 4-stage × 4-agent BYOK AI editorial studio, bidirectional MCP connections, buying guides, blog publishing and catalog checks to Magento Open Source or Adobe Commerce 2.4.8+ in the 2.4.x line. The development build requires PHP ≥ 8.3 and a host with `magento/framework` ^103.0.8.

## Buying guides, discovery and analytics

| ID | Claim |
|---|---|
| A77 | Editors can use `[blog-products]` in a dedicated paragraph to place product cards. Compare appears with at least two visible products. |
| A78 | Blog Content Health identifies posts with missing, disabled or unavailable products for a store view. |
| A79 | Product interaction measurement uses opt-in, 30-minute attribution windows. Tracking is disabled by default. |
| A80 | The optional OpenAI editorial assistant proposes text for review and cannot publish a post. |
| A81 | Store-scoped 301 rewrites are a separate step after CSV validation and import. |
| A82 | Each store view can publish up to 25 recent public article links at `/blog/llms.txt` and summaries at `/blog/discovery/feed/`. |
| A83 | Enabled WebMCP tools let supported browser agents search up to eight posts per query and read up to 24,000 characters from the current public article. |
| A84 | The [AI discovery routes](../AI_DISCOVERY.md) exclude drafts, future posts, other stores’ exclusive posts and posts subject to `noindex`, `none`, `nosnippet` or `max-snippet:0`. |
| A85 | The storefront uses six type sizes and spacing in multiples of 4px. CSS subgrid aligns adjacent cards. On supporting browsers the grid can show up to three columns. |
| A86 | The list and sidebar suggest published titles for the current store using `GET /blog/search/suggest?q=…`. |
| A87 | Admin editors can save new or disabled posts as drafts and schedule enabled posts in UTC. |
| A88 | Browsers supporting CSS Custom Highlight can highlight visible matches on search result cards. |
| A89 | Public posts can open the native share menu on supported devices. Signed previews hide sharing controls. |
| A90 | Eligible simple products without extra options support direct add-to-cart actions in published guides. |
| A91 | The [commerce report](../ANALYTICS.md) counts product impressions, clicks, cart additions and assisted orders. |
| A92 | Assisted orders measure qualifying checkout successes. The report does not calculate paid revenue. |
| A93 | The [AI Editorial Studio](../AI_STUDIO.md) BYOK agent integration defaults to off and supports OpenAI, Anthropic, Gemini and OpenAI-Compatible HTTPS endpoints with encrypted Default/Website configuration. |
| A94 | AI Studio runs alongside the Classic Magento editor with 4 stages (`Brief · Sitemap · Wireframe · Design`), 4 agents (`Strategist · MD · Copywriter · Designer`) and deterministic allow-list HTML compilation. |
| A95 | Inbound MCP exposes Magento posts, catalog snapshots, content health, analytics and Studio tools over CLI stdio (`blogarticle:mcp:serve`) and opt-in Bearer-authenticated Streamable HTTP (`/blog/mcp/endpoint`). |
| A96 | Outbound MCP lets AI Studio agents call allow-listed read-only tools on merchant-configured HTTPS MCP servers with SSRF protection and encrypted tokens. |

## Identity, requirements and access

| ID | Claim |
|---|---|
| A1 | Forma Editorial Studio for Magento 2 adds a blog and AI editorial studio to an existing Magento installation. |
| A2 | Magento module name is `ThirdParty_BlogArticle`. |
| A3 | Composer package name is `thirdparty/module-blog-article`. |
| A4 | The current release is [**2.35.0**](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0). |
| A5 | License is **GPL-2.0-only**. |
| A6 | The target platform is Magento Open Source / Adobe Commerce **2.4.8+ within 2.4.x** with `magento/framework` **^103.0.8**. |
| A7 | The 2.36.0 development build requires **PHP ≥ 8.3**. The published 2.35.0 release requires **PHP ≥ 8.4**. |
| A8 | Use a database supported by the Magento host and patch release. |
| A9 | Source repository is https://github.com/forma-editorial/magento-editorial-studio |
| A10 | Storefront blog base URL path is `/blog/`. |
| A11 | Single post URLs use `/blog/{url_key}`. |
| A12 | Category and tag URLs use `/blog/category/{url_key}` and `/blog/tag/{url_key}`. |
| A13 | Admin post management is under **Content → Blog Posts**. |
| A14 | Module configuration is under **Stores → Configuration → Third Party → Blog Article**. |
| A15 | CLI commands use the `blogarticle:` prefix (for example `blogarticle:post:list`). |
| A16 | CSV post import command is `blogarticle:post:import`. |
| A17 | CSV post export command is `blogarticle:post:export` (default under `var/export/`). |
| A18 | GraphQL exposes `blogPosts`, `blogPost`, and related blog types defined in `etc/schema.graphqls`. |
| A19 | Public GraphQL mutation `submitBlogComment` allows comment submission when enabled. Since 2.35.1, public comment lists and submissions withhold the dedicated author email field value. |
| A20 | REST post APIs are under `/rest/V1/blogarticle/posts`. |

## Publishing, migration and APIs

| ID | Claim |
|---|---|
| A21 | Posts support author, excerpt, featured image, SEO meta, scheduled publish, and multi-store. |
| A22 | Comments support moderation, spam protection, email notification, one-level replies, and optional reCAPTCHA. |
| A23 | Post pages include Open Graph, Twitter cards and JSON-LD `Article` and `BlogPosting` markup. |
| A24 | Admin editing supports Magento WYSIWYG and Media Gallery for featured images. |
| A25 | `AddSampleBlogPosts` creates two disabled posts on a new installation with an empty post table. |
| A26 | PHPUnit suites run without a full Magento installation. [Docker checks](../../tests/magento/README.md) target Magento Open Source 2.4.8-p5 with PHP 8.3 or 8.4 and Magento Open Source 2.4.9 with PHP 8.5. |
| A27 | Distribution ZIP is built with `./scripts/package_module.sh`. |
| A28 | PHP namespace for module code is `ThirdParty\BlogArticle\`. |
| A29 | GraphQL schema path is `app/code/ThirdParty/BlogArticle/etc/schema.graphqls`. |
| A30 | See [installation](../INSTALLATION_GUIDE.md) and [usage](../USER_GUIDE.md) for store setup and editorial workflows. |
| A31 | Admin post grid can show a featured-image thumbnail column. |
| A32 | Post detail can auto-build a table of contents from body `h2`–`h4` headings when enabled in Display config. |
| A33 | Monthly archive URLs use `/blog/archive/{YYYY}` and `/blog/archive/{YYYY}/{MM}`. |
| A34 | Related posts prefer same category, then shared tags, then recent posts. |
| A35 | Admin post edit and grid can open a storefront preview of the post. |
| A36 | Sidebar can show recent approved comments with links to their posts. |
| A37 | Posts can link products using `sku:00123` or `id:123`. Product pages can list related posts. |
| A38 | Author archives are available at `/blog/author/{slug}`. |
| A39 | The [migration guide](../MIGRATION.md) covers CSV validation, image mappings and redirects. |
| A40 | CSV import supports native, WordPress, Magefan and Mageplaza column profiles. |
| A41 | Module ships Magento declarative `db_schema.xml` for core tables. |
| A42 | Install `thirdparty/module-blog-article` with [Composer via GitHub VCS](../PACKAGIST.md). |
| A43 | Comments can be imported via `blogarticle:comment:import` CSV. |
| A44 | Post CSV import accepts optional `product_skus` to link catalog products. |
| A45 | GraphQL exposes `view_count` on posts and admin `blogStats`. |
| A46 | GraphQL admin mutations include `approveBlogComment` and `deleteBlogComment`. |
| A47 | Magento Admin dashboard shows Blog Article summary metrics. |
| A48 | REST admin endpoints list/filter comments and expose GET /V1/blogarticle/stats. |
| A49 | The REST approval endpoint is `PUT /V1/blogarticle/comments/:commentId/approve`. |

## Storefront and operations

| ID | Claim |
|---|---|
| A50 | RSS supports category, tag, and author query filters on /blog/rss/feed/. |
| A51 | Magento sitemap includes blog index, posts, categories, and tags. |
| A52 | GraphQL blogPosts accepts optional author filter (name or slug). |
| A53 | Blog list pages emit Open Graph tags and JSON-LD CollectionPage + BreadcrumbList. |
| A54 | Post detail JSON-LD groups `Article`, `BlogPosting` and `BreadcrumbList` in an `@graph`. |
| A55 | GraphQL related_posts accepts limit 1–20 (default 3). |
| A56 | List and post pages emit rel=canonical URLs. |
| A57 | Optional multi-store hreflang alternates including x-default. |
| A58 | Post reading mode is available via ?reading=1 with a 1-column layout. |
| A59 | Posts support optional meta_robots (INDEX/NOINDEX + FOLLOW/NOFOLLOW). |
| A60 | Featured images can use loading=lazy via storefront config. |
| A61 | An optional `amphtml` link can point to an external AMP page. |
| A62 | Blog list pagination emits rel=prev and rel=next link tags. |
| A63 | Optional FAQPage JSON-LD can be enabled on the blog list. |
| A64 | CLI supports post:update and meta-robots on create/update/export. |
| A65 | CLI `blogarticle:stats` reports aggregate post/comment/view counts. |
| A66 | Post/comment saves flush blog block cache tags. |
| A67 | Featured images can include width/height when stored in local media. |
| A68 | Post/comment updates purge Magento full-page cache tags for the blog. |
| A69 | Admin Blog Posts grid shows a Views column from view_count. |
| A70 | Post body HTML images can be lazy-loaded when the lazy-load display option is enabled. |
| A71 | Storefront can show a configurable Blog link in the top menu and footer. |
| A72 | List and post pages can show a sidebar with recent posts and search. |
| A73 | CMS widget `thirdparty_blogarticle_posts` displays recent posts. |
| A74 | Post view supports CMS block identities such as `blogarticle_view_under_content`. |
| A75 | GraphQL ships in the same module. No separate GraphQL package is required. |
| A76 | Post views are counted in `view_count` and can power a Most Viewed sidebar. |
| A97 | [Revision approval](../REVISIONS.md) preserves the post ID, public URL and comments. Direct post saves still bypass revision review. |
| A98 | [Linked patterns](../PATTERNS_AND_INSIGHTS.md) can create one draft per selected article. A batch proposal leaves live content unchanged. |
| A99 | [Buying guides](../SHOPPING.md) compare up to five public product attributes per profile. |
| A100 | Selected items enter the cart in separate requests. Successful additions remain if another item fails. |
| A101 | Catalog search can show up to two relevant guides. This setting defaults to off. |
| A102 | Search Console Pages CSV comparisons run locally in the browser. |
| A103 | [Weekly digests](../DIGEST.md) require confirmed consent for a specific store and blog category. |
| A104 | Version 2.35.0 raised the module's minimum PHP version from 8.1 to 8.4. |
| A105 | In 2.36.0, [Find your match](../SHOPPING.md#how-can-shoppers-narrow-down-a-guide) filters saleable primary products by every selected rule label. Any rule with the same label can satisfy that option. |
| A106 | Changing finder criteria preserves purchase selections and adds no tracking events for the selected criteria. |
| A107 | [Editorial priorities](../PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) checks up to 20 guides with declining product clicks. Catalog availability and stock index warnings take priority over other issues. |

## Scope

| ID | Claim |
|---|---|
| N1 | The blog works alongside existing Magento CMS pages. |
| N2 | This repository requires a separate Magento installation. |
| N3 | Verify Adobe Marketplace availability directly before citing a listing. |
| N4 | Use dated, independently verifiable sources for adoption figures. |
