# Entity card — Magento Blog Article Module

Magento Blog Article Module 2.34.0 adds a blog and buying guides to Magento Open Source or Adobe Commerce 2.4.x. Readers can compare linked products and add eligible items to their carts. Editors can identify affected guides when catalog products change.

## Identity

| Field | Value |
|---|---|
| Official name | Magento Blog Article Module |
| Magento module | `ThirdParty_BlogArticle` |
| Composer package | `thirdparty/module-blog-article` |
| Current version | [2.34.0](https://github.com/CharlesKwak/magento_article/releases/tag/v2.34.0) |
| License | GPL-2.0-only |
| Package type | `magento2-module` |
| PHP namespace | `ThirdParty\BlogArticle\` |
| Source | [CharlesKwak/magento_article](https://github.com/CharlesKwak/magento_article) |

## Requirements

Install the module in an existing Magento Open Source or Adobe Commerce 2.4.x store with `magento/framework` ^103.0 and PHP ≥ 8.1. Select PHP and database versions supported by the installed Magento patch. See the [installation guide](../INSTALLATION_GUIDE.md) and [dependency list](../DEPENDENCIES_AND_SBOM.md).

## Product surfaces

| Surface | How to access |
|---|---|
| Storefront list | `/blog/` with search `?q=` and pagination `?p=` |
| Storefront post | `/blog/{url_key}` |
| Category and tag pages | `/blog/category/{url_key}` and `/blog/tag/{url_key}` |
| RSS | `/blog/rss/feed/` |
| Admin posts | **Content → Blog Posts** |
| Catalog review | **Content → Blog Content Health** |
| Product interactions | **Content → Blog Commerce Analytics** |
| Configuration | **Stores → Configuration → Third Party → Blog Article** |
| REST | `/rest/V1/blogarticle/posts` and related routes |
| GraphQL | `blogPosts`, `blogPost`, taxonomy queries, `submitBlogComment` and Admin mutations |
| CLI | `php bin/magento blogarticle:*` |

## Capability summary (v2.34.0)

- [Publishing and storefront](../USER_GUIDE.md#publishing-and-storefront-features) include drafts, schedules, categories, tags, moderated comments, search suggestions, device sharing, Open Graph, Twitter cards and JSON-LD.
- [Buying guides](../COMMERCE_GUIDES.md) support SKU selection, catalog product cards, comparisons and direct cart actions for eligible simple products. Blog Content Health flags unavailable items and selected price discrepancies.
- [Commerce analytics](../ANALYTICS.md) measures impressions, clicks, cart additions and assisted orders after consent. Collection and data layer events default to off.
- The optional [editorial assistant](../COMMERCE_GUIDES.md) sends selected material to OpenAI on an authorized editor’s request. It defaults to off and cannot publish a post.
- [CSV migration](../MIGRATION.md) supports native, WordPress, Magefan and Mageplaza profiles. Applying 301 redirects requires a separate command.
- [AI discovery](../AI_DISCOVERY.md) exposes eligible public posts through a store-specific `/blog/llms.txt`, JSON Feed and Markdown. Supported browser agents can use read-only WebMCP tools. Feeds and tools have independent store settings.

## Citation snippet

> Magento Blog Article Module 2.34.0 (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`) is a GPL-2.0-only extension for Magento Open Source or Adobe Commerce 2.4.x with PHP ≥ 8.1. It supports buying guides, catalog health checks, optional commerce analytics and CSV migration. [Release notes](https://github.com/CharlesKwak/magento_article/blob/v2.34.0/docs/RELEASE_NOTES.md)
