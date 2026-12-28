<img src="docs/brand/article.svg" alt="" width="72" height="72">

# Forma Editorial Studio for Magento 2

Build and maintain catalog-linked buying guides in Magento Open Source or Adobe Commerce 2.4.x. Work from a single-screen 4-stage (`Brief · Sitemap · Wireframe · Design`) × 4-agent (`Strategist · MD · Copywriter · Designer`) AI Studio alongside the Classic Magento editor, bring your own LLM API key (BYOK), and connect external AI tools over bidirectional MCP. Readers keep the fast Forma storefront design with product comparison and direct cart actions.

**[v2.35.0](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0)** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · [GPL-2.0-only](LICENSE)

Requires an existing Magento Open Source or Adobe Commerce 2.4.x store with `magento/framework` ^103.0 and PHP ≥ 8.4 (Magento 2.4.8+ recommended). Use a PHP and database combination supported by your specific Magento release.

[Install](#installation) · [Upgrade](#upgrading-to-2350) · [AI Studio & BYOK](docs/AI_STUDIO.md) · [MCP Integration](docs/MCP_INTEGRATION.md) · [Release notes](docs/RELEASE_NOTES.md) · [Catalog checks](docs/COMMERCE_GUIDES.md)

## What's new in 2.35.0

| What you want to do | Where to start |
|---|---|
| Draft and polish buying guides in a 4-stage (`Brief · Sitemap · Wireframe · Design`) × 4-agent (`Strategist · MD · Copywriter · Designer`) AI Studio | [AI Studio & BYOK guide](docs/AI_STUDIO.md) |
| Enter your own OpenAI, Anthropic, Gemini or OpenAI-Compatible API key in Magento (encrypted, Default or Website scope) | [BYOK Token Configuration](docs/AI_STUDIO.md#how-do-customers-enter-their-own-api-token-byok) |
| Connect Claude, Cursor or Antigravity to Magento over MCP (CLI stdio or authenticated HTTP) or attach external HTTPS MCP servers to Studio agents | [MCP Integration guide](docs/MCP_INTEGRATION.md) |
| Add product cards, a comparison table and cart actions while preserving the Forma storefront design | [Publish a buying guide](docs/COMMERCE_GUIDES.md) |
| Find guides affected by unavailable products, stale content or price changes and jump straight to MD Agent | [Blog Content Health](docs/COMMERCE_GUIDES.md#how-do-i-find-articles-affected-by-a-catalog-change) |
| Measure impressions, clicks, cart additions and assisted orders by article and product | [Blog Commerce Analytics](docs/ANALYTICS.md) |
| Migrate posts from WordPress, Magefan or Mageplaza with store-scoped 301 redirects | [CSV profiles and 301 redirects](docs/MIGRATION.md) |

### Publish your first buying guide with AI Studio

1. In **Content → Blog Posts**, open a draft. The **AI Studio** mounts alongside the **Classic Form** (toggle anytime with full bidirectional field sync).
2. In **Brief**, choose the store view, search catalog products by name or SKU, and define goals and target audience.
3. Optional: click **API Token** (requires `ThirdParty_BlogArticle::config`) to test and encrypt your own LLM API key, or click **MCP** to attach external read-only MCP servers or enable the inbound MCP server.
4. Shape the section outline in **Sitemap**, assemble product blocks and `[blog-products]` in **Wireframe** with the **Strategist**, **MD**, **Copywriter** and **Designer** agents, and verify desktop/tablet/mobile rendering in **Design** with real Forma CSS.
5. Save as draft or publish through Magento's standard `PostWriter` transaction. Review affected articles anytime in **Content → Blog Content Health** and jump directly to **Fix with MD Agent**.

**Privacy and security defaults.** BYOK AI agents, inbound HTTP MCP, outbound external MCP servers, commerce analytics and data layer events all start **disabled**. All keys and MCP tokens are encrypted with Magento's `Backend\Encrypted` and marked `sensitive` so `app:config:dump` excludes them. Browser code never holds raw keys or calls external LLMs directly. Agents never publish posts automatically.

## Installation

Choose one installation method. Use a staging store first and run Magento commands as the file owner.

### Composer from a GitHub tag

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/forma-editorial/magento-editorial-studio
composer require thirdparty/module-blog-article:2.35.0
```

Commit the host project's lockfile to reproduce the tested build. See [Composer setup](docs/PACKAGIST.md) for path installations and development builds.

### ZIP download

| Download | Use |
|---|---|
| [app/code ZIP](https://github.com/forma-editorial/magento-editorial-studio/releases/download/v2.35.0/thirdparty-blog-article-2.35.0.zip) | Extract into a temporary folder. Copy only `app/code/ThirdParty/BlogArticle` into the matching Magento directory. |
| [Module-root ZIP](https://github.com/forma-editorial/magento-editorial-studio/releases/download/v2.35.0/thirdparty-blog-article-module-2.35.0.zip) | For tooling that expects `registration.php` and the module's `composer.json` at the archive root. |
| [SHA256SUMS](https://github.com/forma-editorial/magento-editorial-studio/releases/download/v2.35.0/SHA256SUMS) | Download both ZIPs and run `sha256sum -c SHA256SUMS` in the download directory. |

Keep the store's root `composer.json` intact. Install the module only once, either through Composer or under `app/code`.

### Enable and verify

```bash
cd "$MAGENTO_ROOT"
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento cache:flush
php bin/magento module:status ThirdParty_BlogArticle
```

An empty, fresh installation creates two draft examples. Publish a post under **Content → Blog Posts** and open `/blog/`. Configure navigation, sidebar, AI Studio BYOK tokens, MCP and discovery settings in **Stores → Configuration → Third Party → Blog Article**.

### Upgrading to 2.35.0

Existing Magento module name (`ThirdParty_BlogArticle`) and Composer package (`thirdparty/module-blog-article`) are preserved for non-breaking upgrades. Back up the database, media and code, update the package, and run `php bin/magento setup:upgrade` to create the `thirdparty_blogarticle_studio_state` sidecar table. Recompile DI, deploy static assets and clean caches. Existing posts open seamlessly in AI Studio via `WireframeParser` and keep the default Forma storefront styling unchanged.

[Installation and upgrade guide](docs/INSTALLATION_GUIDE.md) · [What changed since 2.34.0](docs/RELEASE_NOTES.md)

## Storefront preview

These desktop and mobile views use the module's storefront templates and the Forma editorial design system. They were rendered offline from the generated HTML with a document renderer. Browser layout and the installed Magento theme can differ.

### Desktop · 1440px

![Journal index with category filters, the lead story and a three-column article grid](docs/screenshots/journal-list.webp)

![Article with an oak chair cover, table of contents and a narrow reading column](docs/screenshots/journal-post.webp)

### Mobile · 390px

| Journal index | Article |
| --- | --- |
| ![Single-column index with stacked search controls and a featured story](docs/screenshots/journal-list-mobile.webp) | ![Mobile article with title, metadata, cover and table of contents](docs/screenshots/journal-post-mobile.webp) |

### Try the interactive preview

Build the **English and Korean** previews from the module templates with PHP 8.4 or newer and SimpleXML.

```bash
php scripts/preview/build.php
```

Open `dist/preview/index.html` or `dist/preview/ko.html` locally. The previews work offline. See [preview scope and development notes](docs/screenshots/README.md) for details.

## Storefront, AI Studio, MCP and integrations

| Area | Included features |
|---|---|
| AI Studio (BYOK) | Single-screen `Brief · Sitemap · Wireframe · Design` workspace, 4 agents (`Strategist · MD · Copywriter · Designer`), OpenAI / Anthropic / Gemini / OpenAI-Compatible providers, encrypted Default/Website keys, inline connection test, Forma live preview + optional CSS presets, Classic Editor toggle |
| MCP Connections | Inbound CLI stdio (`blogarticle:mcp:serve`) + authenticated Streamable HTTP (`/blog/mcp/endpoint`) MCP server, outbound HTTPS MCP client with SSRF guard & tool discovery, read-only storefront WebMCP |
| Publishing | WYSIWYG editor, draft previews, UTC scheduling, Media Gallery, store views, authors, categories and tags |
| Reading | Search suggestions and highlighting, filters, archive, table of contents, reading progress, device sharing and related posts |
| Discussion | Moderation, spam checks, one-level replies, email notifications and optional reCAPTCHA |
| Store layout | Header and footer links, sidebar blocks, CMS placements, recent posts widget and related posts on product pages |
| Discovery | Canonical links, social metadata, JSON-LD, RSS, sitemap integration and store-scoped feeds |
| Integrations | REST, GraphQL, `blogarticle:*` CLI commands and CSV import/export |
| Localization | English and Korean translation dictionaries |

See the [publishing guide](docs/USER_GUIDE.md#publishing-and-storefront-features) for store settings and day-to-day editing.

### How can AI agents read published posts and connect over MCP?

Each store can serve `/blog/llms.txt`, a JSON Feed and Markdown articles, plus browser WebMCP tools (`search_blog_posts`, `read_blog_post`) under **Blog Article → AI Discovery**. For authenticated editorial workflows, connect external MCP clients via `php bin/magento blogarticle:mcp:serve` or opt-in `POST /blog/mcp/endpoint`, and connect AI Studio agents to external HTTPS MCP servers under **Blog Article → MCP Connections**.

[AI Studio guide](docs/AI_STUDIO.md) · [MCP integration guide](docs/MCP_INTEGRATION.md) · [AI discovery guide](docs/AI_DISCOVERY.md) · [Project index](llms.txt) · [Entity card](docs/geo/ENTITY.md) · [FAQ](docs/geo/FAQ.md) · [Feature reference](docs/geo/ANSWERS.md) · [Comparison](docs/geo/COMPARISON.md)

### CLI examples

Run from the Magento root. Stage trusted imports under `var/import` and review the dry run before writing posts.

```bash
php bin/magento blogarticle:stats
php bin/magento blogarticle:post:list --status=enabled
printf '%s' "$API_KEY" | php bin/magento blogarticle:ai:configure --provider=openai --model=gpt-4.1-mini --enable --api-key-stdin --test
php bin/magento blogarticle:mcp:serve
php bin/magento blogarticle:post:import var/import/posts.csv --dry-run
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

The [Docker integration suite](tests/magento/README.md) installs Magento Open Source 2.4.8 with PHP 8.4, MariaDB 11.4 and OpenSearch 3.1. It exercises module setup, DI compilation, catalog visibility, CSV transfers, redirects, permissions, analytics and guest cart submission. It uses simulated orders and an offline AI provider response.

[CI runs](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml) cover pull requests and pushes to `develop`, `master` and `main`. Server deployment is restricted to configured pushes to `main`.

## Contributing

Include steps to reproduce the issue, the affected Magento and PHP versions and a focused regression test where possible. See [project conventions](AGENTS.md). Keep customer records, API keys and store configuration out of reports.

## License

[GPL-2.0-only](LICENSE)
