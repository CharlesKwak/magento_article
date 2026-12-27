<img src="docs/brand/article.svg" alt="" width="72" height="72">

# Magento Blog Article Module

Publish buying guides that use your Magento catalog. Readers can compare products and add eligible items to their carts. When a product goes out of stock, editors can find the affected guides by SKU and update them in Admin.

**[v2.34.0](https://github.com/CharlesKwak/magento_article/releases/tag/v2.34.0)** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · [GPL-2.0-only](LICENSE)

Requires an existing Magento Open Source or Adobe Commerce 2.4.x store with `magento/framework` ^103.0 and PHP ≥ 8.1. Use a PHP and database combination supported by your specific Magento release.

[Install](#installation) · [Upgrade](#upgrading-to-2340) · [User guide](docs/USER_GUIDE.md) · [Release notes](docs/RELEASE_NOTES.md) · [Catalog checks](docs/COMMERCE_GUIDES.md)

## What's new in 2.34.0

| What you want to do | Where to start |
|---|---|
| Select by SKU or ID and preserve product links during CSV transfers | [Product references and migration](docs/MIGRATION.md) |
| Add product cards, a comparison table and cart actions to an article | [Publish a buying guide](docs/COMMERCE_GUIDES.md) |
| Find guides affected by unavailable products, stale content or price changes | [Blog Content Health](docs/COMMERCE_GUIDES.md#how-do-i-find-articles-affected-by-a-catalog-change) |
| Measure impressions, clicks, cart additions and assisted orders by article and product | [Blog Commerce Analytics](docs/ANALYTICS.md) |
| Review AI suggestions or migrate posts from WordPress, Magefan or Mageplaza | [Editorial assistant](docs/COMMERCE_GUIDES.md#how-can-an-editor-request-ai-suggestions) · [CSV profiles and 301 redirects](docs/MIGRATION.md) |

### Publish your first buying guide

1. In **Content → Blog Posts**, open a draft and choose the store view. Search for a product by name or SKU. Add two products to enable comparison.
2. Put `[blog-products]` in its own paragraph where readers should see the cards. Without this marker, cards appear below the article.
3. Preview the guide, then publish. Check the storefront as a guest. Simple products with no required options can offer direct cart actions. Products that need a choice link to their detail pages.
4. In **Content → Blog Content Health**, filter by SKU to review related articles before changing a product or retiring it.

**Privacy defaults.** Commerce analytics, data layer events and the OpenAI assistant start disabled. Analytics requires consent. Assisted orders measure checkout activity and do not establish paid revenue. Editors must confirm each AI request and review the result. Provider charges may apply.

## Installation

Choose one installation method. Use a staging store first and run Magento commands as the file owner.

### Composer from a GitHub tag

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/CharlesKwak/magento_article
composer require thirdparty/module-blog-article:2.34.0
```

Commit the host project's lockfile to reproduce the tested build. See [Composer setup](docs/PACKAGIST.md) for path installations and development builds.

### ZIP download

| Download | Use |
|---|---|
| [app/code ZIP](https://github.com/CharlesKwak/magento_article/releases/download/v2.34.0/thirdparty-blog-article-2.34.0.zip) | Extract into a temporary folder. Copy only `app/code/ThirdParty/BlogArticle` into the matching Magento directory. |
| [Module-root ZIP](https://github.com/CharlesKwak/magento_article/releases/download/v2.34.0/thirdparty-blog-article-module-2.34.0.zip) | For tooling that expects `registration.php` and the module's `composer.json` at the archive root. |
| [SHA256SUMS](https://github.com/CharlesKwak/magento_article/releases/download/v2.34.0/SHA256SUMS) | Download both ZIPs and run `sha256sum -c SHA256SUMS` in the download directory. |

Keep the store's root `composer.json` intact. Install the module only once, either through Composer or under `app/code`.

### Enable and verify

```bash
cd "$MAGENTO_ROOT"
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento module:status ThirdParty_BlogArticle
```

An empty, fresh installation creates two draft examples. Publish a post under **Content → Blog Posts** and open `/blog/`. Configure navigation, sidebar and discovery settings in **Stores → Configuration → Third Party → Blog Article**.

### Upgrading to 2.34.0

Back up the database, media and current code. Update the package using the same installation method and run `php bin/magento setup:upgrade` to add the analytics table. Follow your production deployment process for dependency injection compilation, static assets and cache refresh. Review Admin role permissions and existing published examples. Test ambiguous numeric references using `sku:00123` or `id:123` before importing any CSV.

[Installation and upgrade guide](docs/INSTALLATION_GUIDE.md) · [What changed since 2.33.0](docs/RELEASE_NOTES.md)

## Storefront preview

These desktop and mobile views use the module's storefront templates and a fictional homewares store called Forma. They were rendered offline from the generated HTML with a document renderer. Browser layout and the installed Magento theme can differ.

### Desktop · 1440px

![Journal index with category filters, the lead story and a three-column article grid](docs/screenshots/journal-list.webp)

![Article with an oak chair cover, table of contents and a narrow reading column](docs/screenshots/journal-post.webp)

### Mobile · 390px

| Journal index | Article |
| --- | --- |
| ![Single-column index with stacked search controls and a featured story](docs/screenshots/journal-list-mobile.webp) | ![Mobile article with title, metadata, cover and table of contents](docs/screenshots/journal-post-mobile.webp) |

### Try the interactive preview

Build the **English and Korean** previews from the module templates with PHP 8.1 or newer and SimpleXML.

```bash
php scripts/preview/build.php
```

Open `dist/preview/index.html` or `dist/preview/ko.html` locally. The previews work offline. See [preview scope and development notes](docs/screenshots/README.md) for details.

## Storefront, publishing and integrations

| Area | Included features |
|---|---|
| Publishing | WYSIWYG editor, draft previews, UTC scheduling, Media Gallery, store views, authors, categories and tags |
| Reading | Search suggestions and highlighting, filters, archive, table of contents, reading progress, device sharing and related posts |
| Discussion | Moderation, spam checks, one-level replies, email notifications and optional reCAPTCHA |
| Store layout | Header and footer links, sidebar blocks, CMS placements, recent posts widget and related posts on product pages |
| Discovery | Canonical links, social metadata, JSON-LD, RSS, sitemap integration and store-scoped feeds |
| Integrations | REST, GraphQL, `blogarticle:*` CLI commands and CSV import/export |
| Localization | English and Korean translation dictionaries |

See the [publishing guide](docs/USER_GUIDE.md#publishing-and-storefront-features) for store settings and day-to-day editing.

### How can AI agents read published posts?

Each store can serve `/blog/llms.txt`, a JSON Feed and Markdown articles. Supported browsers can expose the read-only WebMCP tools `search_blog_posts` and `read_blog_post`. Feeds and WebMCP use separate settings under **Blog Article → AI Discovery**. Both default to enabled for eligible public posts. Store and post restrictions apply. Search engines decide what to index and cite.

[AI discovery guide](docs/AI_DISCOVERY.md) · [Project index](llms.txt) · [Entity card](docs/geo/ENTITY.md) · [FAQ](docs/geo/FAQ.md) · [Feature reference](docs/geo/ANSWERS.md) · [Comparison](docs/geo/COMPARISON.md)

### CLI examples

Run from the Magento root. Stage trusted imports under `var/import` and review the dry run before writing posts.

```bash
php bin/magento blogarticle:stats
php bin/magento blogarticle:post:list --status=enabled
php bin/magento blogarticle:post:import var/import/posts.csv --dry-run
php bin/magento blogarticle:post:import var/import/wordpress.csv --format=wordpress --dry-run
php bin/magento blogarticle:post:export --file=var/export/posts.csv
```

[Migration guide](docs/MIGRATION_GUIDE.md) · [Sample CSV files](docs/samples/) · [Dependencies and SBOM](docs/DEPENDENCIES_AND_SBOM.md)

## Development and testing

Run these checks in a source checkout. The PHP and JavaScript suites run without a Magento installation.

```bash
composer install
DUMMY_DATA_FILE=tests/Data/dummy_posts.json ./vendor/bin/phpunit --configuration tests/phpunit.xml
for test in tests/js/*.test.js; do node --unhandled-rejections=strict "$test"; done
bash scripts/package_module.sh
bash scripts/package_module.sh --module-root
```

The [Docker integration suite](tests/magento/README.md) installs Magento Open Source 2.4.8 with PHP 8.3, MariaDB 11.4 and OpenSearch 3.1. It exercises module setup, DI compilation, catalog visibility, CSV transfers, redirects, permissions, analytics and guest cart submission. It uses simulated orders and an offline AI provider response.

[CI runs](https://github.com/CharlesKwak/magento_article/actions/workflows/ci.yml) cover pull requests and pushes to `develop`, `master` and `main`. Server deployment is restricted to configured pushes to `main`.

## Contributing

Include steps to reproduce the issue, the affected Magento and PHP versions and a focused regression test where possible. See [project conventions](AGENTS.md). Keep customer records, API keys and store configuration out of reports.

## License

[GPL-2.0-only](LICENSE)
