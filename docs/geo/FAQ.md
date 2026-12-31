# Forma Editorial Studio for Magento 2 FAQ

## What is Forma Editorial Studio for Magento 2?

Forma Editorial Studio for Magento 2 (2.36.0 development build) (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`) adds a single-screen 4-stage × 4-agent BYOK AI editorial studio, bidirectional MCP server/client support, blog posts, catalog-linked buying guides, categories, tags and moderated comments to Magento Open Source or Adobe Commerce 2.4.8+ in the 2.4.x line. It requires PHP ≥ 8.3 and a compatible Magento host with `magento/framework` ^103.0.8.

## How can I try the Phase 13 features?

[Check out the `v2.36.0-alpha.1` Git tag](../PACKAGIST.md#how-do-i-reproduce-the-phase-13-snapshot) and build the module on staging. This source snapshot and its ZIP use the numeric module version `2.36.0`. The latest stable GitHub release is `v2.35.0`.

## Can I install the development build on PHP 8.3?

The 2.36.0 development build allows PHP 8.3 when the host Magento patch supports it. [Build the ZIP from source](../INSTALLATION_GUIDE.md#method-c--manual-zip-package) on `develop` and record the commit. The published 2.35.0 package requires PHP 8.4 or newer.

## What changed when upgrading from 2.34.0 to 2.35.0?

The PHP minimum rose from 8.1 to 8.4. Check your exact Magento patch against PHP 8.4, back up the store and test the [schema upgrade](../INSTALLATION_GUIDE.md#5-enable-and-upgrade) in staging. Review the new Admin permissions and check Magento cron before scheduling revisions or enabling the weekly digest.

## Can editors revise a live article without taking it offline?

Yes. [Save a revision](../REVISIONS.md), review changes and approve immediate or scheduled publication. A reviewer can approve their own work. Restrict direct post access if approval is required.

## Can I reuse a guide layout?

Yes. [Studio patterns](../PATTERNS_AND_INSIGHTS.md) can be copied or inserted as a linked block. Select the linked articles that should receive a revision draft. Each article requires its own review. If the live HTML has diverged from its wireframe, reconcile the two before proposing an update.

## How do I find underperforming guides?

[Editorial priorities](../PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) in **Blog Commerce Analytics** checks up to 20 guides with declining product clicks for current health warnings. It prioritizes linked product availability issues. This view requires analytics, health and catalog product permissions. A warning alone cannot establish the cause of a decline.

[Article insights](../PATTERNS_AND_INSIGHTS.md) compare product activity across two periods. With search discovery enabled and analytics consent, repeated unresolved queries can inform a new brief. Search Console exports are compared separately in the browser and cannot attribute an order to a specific search query.

## Can readers subscribe to just one category?

Yes, when the store enables the [weekly digest](../DIGEST.md). Readers confirm their address and chosen topic by email. Each message links to an unsubscribe page.

## Can readers shop from buying guides?

`ThirdParty_BlogArticle` supports [product cards and comparison](../SHOPPING.md) inside a guide. Eligible simple products support direct cart actions. Products with required choices link to their product pages.

## Can shoppers filter products in a buying guide?

Yes. [Find your match](../SHOPPING.md#how-can-shoppers-narrow-down-a-guide) uses the merchant’s public comparison rules to show saleable products matching all chosen options. It needs JavaScript, two visible primary cards and at least one matching saleable product. **Clear filters** restores the original cards and preserves purchase selections.

## How can I identify buying guides that need updates?

Open **Content → Blog Content Health**, select a store view and filter by SKU. The [health report](../COMMERCE_GUIDES.md) flags issues including missing or disabled products, stock warnings and older articles. It checks prices only when a single simple product and a single explicit amount can be compared.

## Are AI agents, MCP connections and commerce analytics enabled by default?

No. BYOK AI agent suggestions, inbound HTTP MCP, outbound external MCP servers and commerce analytics are all disabled by default. Store owners enter their own encrypted API tokens (OpenAI, Anthropic, Gemini or OpenAI-Compatible) at Default or Website scope via **AI Studio**, **Stores → Configuration**, or `bin/magento blogarticle:ai:configure`. Manual 4-stage Studio editing and Forma previews work without an API key. See [AI Studio](../AI_STUDIO.md) and [MCP Integration](../MCP_INTEGRATION.md).

## Does Blog Commerce Analytics report revenue?

No. The [report](../ANALYTICS.md) counts product impressions, clicks, cart additions and assisted orders for each article and product in a 30-minute session window. An assisted order records a qualifying checkout success. The count does not establish payment or account for later refunds.

## Does the module support MCP and WebMCP?

Yes. `ThirdParty_BlogArticle` supports three MCP surfaces: (1) an inbound JSON-RPC 2.0 MCP server over CLI stdio (`php bin/magento blogarticle:mcp:serve`) and opt-in Bearer-authenticated Streamable HTTP (`/blog/mcp/endpoint`), (2) an outbound HTTPS MCP client allowing AI Studio agents to call allow-listed external read-only MCP tools, and (3) two read-only browser WebMCP tools (`search_blog_posts` and `read_blog_post`) on the storefront. See [MCP Integration](../MCP_INTEGRATION.md).

## Does enabling AI discovery guarantee a search result or citation?

No. The public discovery feeds and read-only browser tools default to on and can be disabled independently per store. `ThirdParty_BlogArticle` provides a store-specific `/blog/llms.txt` index, JSON Feed, Markdown copies and linked JSON-LD. Search providers control crawling, indexing and citation. The [AI discovery guide](../AI_DISCOVERY.md) covers crawler permissions and the two store settings.

## How are blog post cards aligned on small and large screens?

`ThirdParty_BlogArticle` uses a single column in narrow spaces. With container queries, the list switches to two columns at 624px and three at 1040px. If the first post has an image, it spans the row at widths of 800px or more. Browsers with CSS subgrid align the titles, excerpts and footers in each row. The card background and metadata are static. The title, thumbnail and **Read more** open the post.

## Does storefront search offer autocomplete?

`ThirdParty_BlogArticle` offers up to eight matching titles after two characters. Store owners can disable suggestions per store view. The regular search form works independently.

## Can readers use a phone's share menu?

`ThirdParty_BlogArticle` offers device sharing for public posts when the browser supports the Web Share API and sharing is enabled. On other devices, readers can use the social links or copy the URL.

## Is ThirdParty_BlogArticle free?

Yes. It is licensed under **GPL-2.0-only**. You can use, study, modify, and redistribute it under the terms of that license. There is no paid core edition of this package in the public repository.

## Which Magento versions are supported?

The module targets **Magento Open Source and Adobe Commerce 2.4.8+ in the 2.4.x line** with a host installation providing `magento/framework` **^103.0.8**. The integration targets are Magento Open Source 2.4.8-p5 with PHP 8.3 or 8.4 and Magento Open Source 2.4.9 with PHP 8.5. Verify the results for your commit. Always match the PHP version allowed by your exact Magento patch release.

## How do I install ThirdParty_BlogArticle?

For the latest published version, copy only `app/code/ThirdParty/BlogArticle/` from the [v2.35.0 release](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) into the matching Magento directory or follow the [GitHub VCS instructions](../INSTALLATION_GUIDE.md#method-b--composer-via-github-vcs) to install `thirdparty/module-blog-article:2.35.0`. Run the following commands from the Magento root.

```bash
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento cache:flush
```

After install, open `https://<store>/blog/` and **Content → Blog Posts** in Admin. See the [installation guide](../INSTALLATION_GUIDE.md) for deployment steps.

## Does it support GraphQL and headless Magento?

Yes. The module ships a GraphQL schema (`etc/schema.graphqls`) with public queries such as `blogPosts` and `blogPost`, taxonomy queries, public `submitBlogComment`, and authenticated mutations for creating/updating/deleting posts. It is designed to work with Magento’s GraphQL endpoint for headless or PWA storefronts.

## Do public comments expose the author’s email address?

Since 2.35.1, public REST and GraphQL comment lists and submission responses omit the email field or return `null`. The store can retain a submitted address for moderation and notifications. See [comment privacy](../USER_GUIDE.md#who-can-see-a-commenters-email).

## Does it support REST APIs?

Yes. REST routes are declared under `/rest/V1/blogarticle/…` (posts and related resources). Use Magento’s standard REST authentication and ACL for write operations as configured by the module.

## Can I import and export blog posts with CSV?

Yes. Validate a [sample post CSV](../samples/posts_import_sample.csv) with `php bin/magento blogarticle:post:import path/to/file.csv --dry-run`. Remove `--dry-run` to import after review. Use `php bin/magento blogarticle:post:export` to export posts and their product SKUs.

## Can I migrate from WordPress, Magefan or Mageplaza?

Yes, with the matching [CSV profile](../MIGRATION.md). Stage images and map the source references before importing. Validate old URLs and apply store-specific 301 redirects separately.

## Does the blog support comments and spam protection?

Yes. Comments can be moderated in Admin, support one-level replies, optional email notification to store operators, a spam guard, and optional reCAPTCHA validation when configured.

## What SEO features does the module provide for blog posts?

On post detail pages the module emits Open Graph and Twitter card meta tags plus JSON-LD structured data for `Article` and `BlogPosting`. Posts also support meta title, meta description, clean `url_key` paths, featured images, RSS, and Magento sitemap integration for post URLs.

## How is this different from commercial Magento blog extensions?

The GPL-2.0-only module includes buying guides, catalog checks, REST, GraphQL and CLI tools. The optional editorial assistant requires an OpenAI API account and can incur charges. Use the [comparison checklist](./COMPARISON.md) to evaluate support, migration and storefront requirements.

## Where is the source code?

The public repository is https://github.com/forma-editorial/magento-editorial-studio. Module code lives at `app/code/ThirdParty/BlogArticle/`.

## How do I verify the install worked?

1. Publish a post and open `/blog/`. New installations with an empty post table seed two disabled examples. Existing sample posts keep their publication status on upgrade.
2. Open `/blog/{url_key}` with the key of that published post.
3. Query GraphQL with `{ blogPosts { total_count items { title } } }`
4. Open **Content → Blog Posts**
5. Check **Stores → Configuration → Third Party → Blog Article**

## Who should use this module?

Magento merchants who need a **native blog** without a paid extension, and Magento developers who need **GraphQL/REST/CLI** control over blog content for content marketing, headless storefronts, or operational bulk import/export.
