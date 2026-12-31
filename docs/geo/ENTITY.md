# Entity card — Forma Editorial Studio for Magento 2

Forma Editorial Studio for Magento 2 (2.36.0 development build, `ThirdParty_BlogArticle`) adds a single-screen 4-stage × 4-agent BYOK AI editorial studio, bidirectional MCP server/client support, shoppable buying guides, catalog health checks and opt-in commerce analytics to Magento Open Source or Adobe Commerce 2.4.8+ in the 2.4.x line.

## Identity

| Field | Value |
|---|---|
| Official name | Forma Editorial Studio for Magento 2 (Magento Blog Article Module) |
| Magento module | `ThirdParty_BlogArticle` |
| Composer package | `thirdparty/module-blog-article` |
| Development version | [2.36.0](https://github.com/forma-editorial/magento-editorial-studio/tree/develop) (unreleased) |
| Phase 13 Git snapshot | [`v2.36.0-alpha.1`](https://github.com/forma-editorial/magento-editorial-studio/tree/v2.36.0-alpha.1) · [Checkout instructions](../PACKAGIST.md#how-do-i-reproduce-the-phase-13-snapshot) |
| Latest published release (PHP ≥ 8.4) | [2.35.0](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) |
| License | GPL-2.0-only |
| Package type | `magento2-module` |
| PHP namespace | `ThirdParty\BlogArticle\` |
| Source | [forma-editorial/magento-editorial-studio](https://github.com/forma-editorial/magento-editorial-studio) |

## Requirements

Install the module in an existing Magento Open Source or Adobe Commerce store (2.4.8+ within 2.4.x) with `magento/framework` ^103.0.8 and PHP ≥ 8.3 for the development build. Select PHP and database versions supported by the installed Magento patch. See the [installation guide](../INSTALLATION_GUIDE.md) and [dependency list](../DEPENDENCIES_AND_SBOM.md).

## Product surfaces

| Surface | How to access |
|---|---|
| Storefront list | `/blog/` with search `?q=` and pagination `?p=` |
| Storefront post | `/blog/{url_key}` |
| Category and tag pages | `/blog/category/{url_key}` and `/blog/tag/{url_key}` |
| RSS | `/blog/rss/feed/` |
| Admin posts & AI Studio | **Content → Blog Posts** (AI Studio + Classic Form toggle) |
| Article updates | **Content → Blog Revisions** |
| Catalog review | **Content → Blog Content Health** (with `Fix with MD Agent` links) |
| Product interactions | **Content → Blog Commerce Analytics** (with `Optimize with AI Team` links) |
| Configuration | **Stores → Configuration → Third Party → Blog Article** |
| Inbound MCP | CLI stdio `php bin/magento blogarticle:mcp:serve` and opt-in `POST /blog/mcp/endpoint` |
| REST | `/rest/V1/blogarticle/posts` and related routes |
| GraphQL | `blogPosts`, `blogPost`, taxonomy queries, `submitBlogComment` and Admin mutations |
| CLI | `php bin/magento blogarticle:*` |

## Capability summary (2.36.0)

- [Find your match](../SHOPPING.md#how-can-shoppers-narrow-down-a-guide) filters saleable primary product cards by all selected criteria from the active comparison profile.
- [Editorial priorities](../PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) combines falling product clicks with current health checks on up to 20 guides in Blog Commerce Analytics.
- [Revisions](../REVISIONS.md) support review, scheduled updates and restoration through a new draft. Direct publishing remains available with post permissions.
- [Studio patterns and insights](../PATTERNS_AND_INSIGHTS.md) support reusable layouts, linked updates proposed as individual drafts, product trends and search analysis.
- [Shopping](../SHOPPING.md) enables public attribute comparison and separate cart requests per selected product by default. Substitute and accessory offers start disabled.
- [Weekly topic subscriptions](../DIGEST.md) require store enablement and email confirmation. The module rechecks article visibility before delivery.

- [AI Editorial Studio](../AI_STUDIO.md) combines 4 stages (`Brief · Sitemap · Wireframe · Design`) and 4 agents (`Strategist · MD · Copywriter · Designer`) with customer-supplied BYOK tokens (OpenAI, Anthropic, Gemini, OpenAI-Compatible), Default/Website scope encryption, deterministic allow-list HTML compilation and live Forma preview across desktop/tablet/mobile.
- [MCP integration](../MCP_INTEGRATION.md) provides an inbound MCP server (CLI stdio + opt-in Bearer-authenticated Streamable HTTP) and an outbound HTTPS MCP client with SSRF protection and allow-listed tool discovery, alongside read-only storefront WebMCP tools.
- [Publishing and storefront](../USER_GUIDE.md#publishing-and-storefront-features) include drafts, schedules, categories, tags, moderated comments, search suggestions, device sharing, Open Graph, Twitter cards and JSON-LD.
- [Buying guides](../COMMERCE_GUIDES.md) support SKU selection, catalog product cards, comparisons and direct cart actions for eligible simple products. Blog Content Health flags unavailable items and selected price discrepancies.
- [Commerce analytics](../ANALYTICS.md) measures impressions, clicks, cart additions and assisted orders after consent. Collection and data layer events default to off.
- [CSV migration](../MIGRATION.md) supports native, WordPress, Magefan and Mageplaza profiles. Applying 301 redirects requires a separate command.
- [AI discovery](../AI_DISCOVERY.md) exposes eligible public posts through a store-specific `/blog/llms.txt`, JSON Feed and Markdown. Supported browser agents can use read-only WebMCP tools.

## Citation snippet

> Forma Editorial Studio for Magento 2 (2.36.0 development build) (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`) is a GPL-2.0-only extension for Magento Open Source or Adobe Commerce 2.4.8+ in the 2.4.x line with PHP ≥ 8.3. It combines a 4-stage × 4-agent BYOK AI editorial studio, bidirectional MCP server/client support, catalog-linked buying guides, content health checks, optional commerce analytics and CSV migration. [Release notes](../RELEASE_NOTES.md)
