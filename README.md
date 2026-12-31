<img src="docs/brand/article.svg" alt="Forma Editorial Studio" width="72" height="72">

# Forma Editorial Studio for Magento 2

**Forma Editorial Studio 2.36.0 (unreleased)** turns a Magento blog post into a buying guide. Editors can revise a published article without taking it offline. Readers can compare catalog details, add selected products to the cart and subscribe to a weekly digest by topic.

[![CI/CD](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml)
[**Stable release v2.35.0 · PHP ≥ 8.4**](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) · [Release notes](docs/RELEASE_NOTES.md) · [Installation](#installation) · [Upgrade](#upgrading) · [Storefront preview](#storefront-preview)

| Requirement | Details |
|---|---|
| Host | Existing Magento Open Source or Adobe Commerce 2.4.8+ store in the 2.4.x line |
| Runtime | **PHP ≥ 8.3** for `develop` and `magento/framework` ^103.0.8. Use a PHP version supported by your Magento patch. |
| Composer package | `thirdparty/module-blog-article` |
| Magento module | `ThirdParty_BlogArticle` (Magento Blog Article Module) |
| License | [GPL-2.0-only](LICENSE) |

## Phase 13 · Find products and prioritize guide updates

**Shoppers** can select “For narrow rooms” and “For an oak interior” in the [product finder](docs/SHOPPING.md#how-can-shoppers-narrow-down-a-guide). The guide counts saleable chairs that meet both conditions. Resetting the criteria leaves the shopper’s purchase selections intact.

**Editors** can open [Editorial priorities](docs/PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) in **Content → Blog Commerce Analytics**. The report checks guides with falling product clicks for current catalog issues, so an editor can investigate a missing or unavailable chair before rewriting the article.

**Version tracking.** [`v2.36.0-alpha.1`](https://github.com/forma-editorial/magento-editorial-studio/tree/v2.36.0-alpha.1) marks the first 2.36.0 development snapshot. [Check out the tag](docs/PACKAGIST.md#how-do-i-reproduce-the-phase-13-snapshot) to reproduce it. The [2.35.1 Marketplace candidate](https://github.com/forma-editorial/magento-editorial-studio/tree/944eecb2d7e1dc8a9169c85eb711e01e8ebd6211) remains separate.

### Phase 12 · Compatibility and packaging

The [development branch](https://github.com/forma-editorial/magento-editorial-studio/tree/develop) lowers the module’s PHP minimum to 8.3. The module-root ZIP declares the Magento dependencies in its own Composer manifest. The integration targets are Magento Open Source 2.4.8-p5 with PHP 8.3 or 8.4 and Magento Open Source 2.4.9 with PHP 8.5. See [test instructions](tests/magento/README.md) and the [Marketplace preparation guide](docs/MARKETPLACE.md) for the checks to run before distribution.

## Buying guide workflows introduced in 2.35.0

A chair guide can now show which models fit a narrow room. Choose width and seat height from the catalog, show only the differences, and offer a merchant-selected alternative when a chair becomes unavailable. The editor can review a replacement recommendation before it goes live at the original URL.

| Workflow | What you can do |
|---|---|
| [6 · Revisions](docs/REVISIONS.md) | Compare the live article with a draft, including product links and Studio blocks. Approve now, schedule in UTC or restore an earlier version for review. |
| [7 · Product comparison](docs/SHOPPING.md) | Choose up to five public attributes by catalog category. Readers can filter for differences and compare two products at a time on mobile. |
| [8 · Templates and shared blocks](docs/PATTERNS_AND_INSIGHTS.md) | Start with a comparison, a first purchase or a kit. Preview search metadata, check catalog warnings and propose a separate revision for each selected article that uses a linked block. |
| [9 · Shopping from a guide](docs/SHOPPING.md) | Use catalog up-sells as alternatives and cross-sells as extras. Shoppers select eligible simple products and see a result for each cart addition. |
| [10 · Search and editorial reports](docs/PATTERNS_AND_INSIGHTS.md) | Show up to two guides in catalog search. Review repeated searches with no products or clicks, compare article trends and check two Search Console CSV exports locally. |
| [11 · Weekly digest](docs/DIGEST.md) | Let readers confirm a subscription for one store and topic. Each digest checks that its articles are still eligible and includes an unsubscribe link. |

**Default settings.** Attribute comparisons and selected-item cart controls are enabled where eligible. Alternative products, extras, catalog search integration, analytics and weekly email each require configuration. Analytics also requires consent.

### Publish your first guide

1. Open **Content → Blog Posts** and create a draft. Choose the store view and link two catalog products.
2. In **Wireframe**, insert a template, edit the copy and run **Check before publishing**. Apply the wireframe to the article and preview it in **Design**.
3. Save and publish the guide. For later updates, submit a revision and compare it in **Content → Blog Revisions**. Review [role permissions](docs/REVISIONS.md) if contributors should only propose changes.

The four-stage editor works without an API key. Optional [AI providers](#customer-supplied-byok-tokens) and [MCP connections](#bidirectional-mcp-connections) can assist with drafting and catalog checks.

## Architecture overview

The module runs inside Magento. External AI calls, the inbound HTTP MCP endpoint and outbound MCP connections require explicit configuration.

```mermaid
flowchart LR
    subgraph Admin["Magento Admin (Content -> Blog Posts)"]
        Studio["Single-Screen AI Studio\nBrief | Sitemap | Wireframe | Design"]
        Classic["Classic Magento Editor\n(Bidirectional Form Sync)"]
        Agents["4 Specialized Agents\nStrategist | MD | Copywriter | Designer"]
        Studio <--> Classic
        Studio <--> Agents
    end

    subgraph Core["Magento 2 Core (ThirdParty_BlogArticle)"]
        Writer["PostWriter & PostProductLink"]
        Catalog["CatalogSnapshot & StorefrontProducts"]
        Health["Blog Content Health & Commerce Analytics"]
        State["thirdparty_blogarticle_studio_state"]
        Forma["Forma Storefront CSS & Allow-List Renderer"]
    end

    subgraph BYOK["Customer BYOK LLM Providers (Encrypted Config)"]
        LLM["OpenAI | Anthropic | Gemini | OpenAI-Compatible"]
    end

    subgraph MCP["Bidirectional MCP"]
        InMCP["Inbound MCP Server\nCLI stdio + /blog/mcp/endpoint"]
        OutMCP["Outbound HTTPS MCP Client\n(SSRF Guard + Tool Allow-List)"]
        WebMCP["Storefront WebMCP\n/blog/llms.txt + JSON Feed + Markdown"]
    end

    Agents -->|"Server-side proxy (BYOK)"| LLM
    Agents <-->|"Allow-listed read-only tools"| OutMCP
    Studio -->|"Submit draft"| Review["Blog Revisions"]
    Review -->|"Approve or schedule"| Writer
    Studio -->|"Direct save with permission"| Writer
    Studio <--> Patterns["Store-scoped pattern library"]
    Catalog --> Compare["Attribute comparison and offers"]
    Compare --> Forma
    Forma --> Digest["Weekly digest for confirmed subscribers"]
    Studio <--> State
    Catalog --> Studio
    Health -->|"Review article"| Studio
    Writer --> Forma
    InMCP <--> Core
    Forma --> WebMCP
```

---

## Single-screen 4-stage × 4-agent AI Studio

Open **Content → Blog Posts** to create or edit an article. **AI Studio** mounts directly above the **Classic Form** with an instant `[AI Studio | Classic Form]` toggle and bidirectional field sync (`title`, `author`, `url_key`, `store_id`, `product_skus`, `excerpt`, `meta_title`, `meta_description`, `content`, `featured_image`). Manual 4-stage editing and live Forma previews work even when no API key is configured.

### Four editorial stages (`#mode=brief|sitemap|wireframe|design`)

| Stage | Purpose | Native Magento Core Binding |
|---|---|---|
| **Brief** | Define overview, goals, audience, brand voice, constraints, store view and language | Live SKU Picker (`blogarticle/post/productSearch`) + `CatalogSnapshot` stock/price status |
| **Sitemap** | Build and reorder `H2`–`H4` section nodes, SKU bindings, SEO meta and internal links | `PublicArticles`, categories, tags and `RobotsPolicy` |
| **Wireframe** | Assemble structured product blocks (`hero_lead`, `buying_criteria`, `product_spotlight`, `product_cards_slot`, `scenario_matrix`, `care_and_faq`, `internal_links`) and review agent diffs | Deterministic `WireframeCompiler` → strict allow-list HTML + single `<p>[blog-products]</p>` → `PostWriter` |
| **Design** | Live sandboxed Forma CSS preview across `Desktop (1440px)`, `Tablet (768px)` and `Mobile (390px)` | Real storefront `blogarticle-*.css` + optional `data-blog-theme` presets (`forma`, `warm-linen`, `crisp-commerce`, `minimal-mono`) |

### Four specialized agents

| Agent | Focus | Primary 1-Click Actions |
|---|---|---|
| **Strategist** | Positioning, SEO/GEO structure, internal links | Structure Brief & completeness score, Generate Sitemap & SEO meta, Audit GEO answerability |
| **MD (Merchandiser)** | Catalog curation, pricing/stock accuracy, Day-2 refresh | Audit catalog claims & prices, Optimize SKU mix & `[blog-products]` placement, Day-2 Health refresh |
| **Copywriter** | Brand-consistent product descriptions, excerpts, localization | Draft full wireframe, Rewrite selected block, Write excerpt (≤200 chars), Translate while locking SKUs & numbers |
| **Designer** | Visual rhythm, scannability, responsive polish | Audit reading rhythm & mobile layout, Recommend Forma theme preset |

Agents propose structured edits. Review a proposal before applying it or use **Undo** to revert it. They cannot publish an article. Studio can also parse existing HTML into editable blocks.

**Content → Blog Content Health** links availability and price warnings to the merchandising tools. **Content → Blog Commerce Analytics** opens the corresponding article in Studio.

[AI Studio and provider setup](docs/AI_STUDIO.md)

---

## Customer-supplied BYOK tokens

Merchants enter and control their own LLM API tokens with **Default** and **Website** scope inheritance. Supported providers (extensible via Magento DI `ProviderRegistry`):

| Provider | Endpoint | Structured JSON Mode |
|---|---|---|
| **OpenAI** | `https://api.openai.com/v1/responses` | Responses API (`store: false`, `json_object`) |
| **Anthropic Claude** | `https://api.anthropic.com/v1/messages` | Messages API (`x-api-key`) |
| **Google Gemini** | `https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent` | `x-goog-api-key` header only, `application/json` |
| **OpenAI-Compatible** | Custom HTTPS gateway (OpenRouter, Azure OpenAI, vLLM, LiteLLM) | `EndpointGuard` HTTPS + SSRF protection |

### Three ways to configure your API key

1. **Inline Studio Modal (Admin UI):** Click **API Token** in the Studio top bar (requires `ThirdParty_BlogArticle::config`), choose provider/model, paste your key, run **Test Connection**, and click **Save & Encrypt**.
2. **Magento System Configuration:** **Stores → Configuration → Third Party → Blog Article → AI Editorial Studio & BYOK Tokens** (Default or Website scope).
3. **CLI or Magento Environment Variables:**
   ```bash
   printf '%s' "$MY_PROVIDER_API_KEY" | php bin/magento blogarticle:ai:configure \
     --provider=openai \
     --model=gpt-4.1-mini \
     --enable \
     --api-key-stdin \
     --test
   ```
   Or deploy via `CONFIG__DEFAULT__BLOGARTICLE__ASSISTANT__API_KEY`.

**Security & cost guardrails:** Keys are encrypted with `Magento\Config\Model\Config\Backend\Encrypted`, excluded from `app:config:dump` via `TypePool` (`sensitive`), never stored in `localStorage` or returned raw to the browser (`Cache-Control: no-store`), proxied strictly through Magento Admin controllers, guarded against SSRF (`EndpointGuard` blocks non-HTTPS, userinfo, redirects, loopback/private/link-local/metadata IPs), and bounded by configurable `daily_request_limit` and `max_output_tokens` with per-run token usage badges.

---

## Bidirectional MCP connections

`ThirdParty_BlogArticle` implements three complementary Model Context Protocol (MCP) surfaces directly inside Magento Core:

| Surface | Transport / Route | Default | Capabilities |
|---|---|---|---|
| **Inbound MCP Server (CLI)** | `php bin/magento blogarticle:mcp:serve` (stdio) | Available via CLI | JSON-RPC 2.0 (`2025-03-26` / `2024-11-05`) with 9 tools, 4 resources, 4 prompts; diagnostics on `STDERR` only |
| **Inbound MCP Server (HTTP)** | `POST /blog/mcp/endpoint` (Streamable HTTP) | **Disabled (`404`)** | Encrypted Bearer token verified in constant time (`hash_equals`); draft-only `blog_save_draft` defaults to **Off** and forces `is_active = 0` |
| **Outbound MCP Client** | External HTTPS Streamable HTTP servers | **Disabled** | Up to 10 merchant-configured servers, live `initialize` + `tools/list` discovery, explicit `allowed_tools` allow-list, 64 KB response cap, `EndpointGuard` SSRF guard |
| **Storefront WebMCP** | Browser `document.modelContext` + `/blog/discovery/*` | Opt-out per store | Read-only `search_blog_posts` & `read_blog_post`, plus `/blog/llms.txt`, JSON Feed and Markdown |

### Connect Claude Desktop, Cursor, or Antigravity over stdio

```json
{
  "mcpServers": {
    "forma-editorial-studio": {
      "command": "php",
      "args": ["/path/to/magento/bin/magento", "blogarticle:mcp:serve"]
    }
  }
}
```

**Exposed Inbound MCP tools:** `blog_list_posts`, `blog_get_post`, `blog_get_catalog_snapshot`, `blog_get_content_health`, `blog_get_commerce_analytics`, `blog_studio_get_state`, `blog_studio_compile_wireframe`, `blog_studio_run_agent` (gated by `allow_agent_tools` + BYOK), and `blog_save_draft` (gated by `allow_draft_writes`, draft-only — never publishes live).

Full protocol & security reference: [MCP Integration Guide](docs/MCP_INTEGRATION.md) · [AI Discovery Guide](docs/AI_DISCOVERY.md)

---

## Storefront preview

The screenshots show the English journal and article layouts. In **Design**, preview desktop, tablet and mobile widths and choose a theme preset for the article.

### Desktop · 1440px

![Journal index with category filters, the lead story and a three-column article grid](docs/screenshots/journal-list.webp)

![Article with an oak chair cover, table of contents and a narrow reading column](docs/screenshots/journal-post.webp)

### Mobile · 390px

| Journal index | Article |
| --- | --- |
| ![Single-column index with stacked search controls and a featured story](docs/screenshots/journal-list-mobile.webp) | ![Mobile article with title, metadata, cover and table of contents](docs/screenshots/journal-post-mobile.webp) |

### Try the offline bilingual preview

Build the **English and Korean** storefront previews directly from the module templates with PHP 8.3+ and SimpleXML (no Magento install or database required):

```bash
php scripts/preview/build.php
```

Open `dist/preview/index.html` or `dist/preview/ko.html` locally. See [preview notes](docs/screenshots/README.md).

---

## Installation

Choose one installation method and test on staging. Run Magento commands as the file owner. Use the PHP version supported by your exact Magento patch.

### Evaluate 2.36.0 from source

Use PHP CLI with SimpleXML and ZIP enabled. Run these commands **outside the Magento root**. Record the commit because `develop` changes over time.

```bash
git clone --branch develop --single-branch https://github.com/forma-editorial/magento-editorial-studio.git
cd magento-editorial-studio
git rev-parse HEAD
php scripts/package_module.php
```

Extract `dist/thirdparty-blog-article-2.36.0.zip` outside Magento. Copy only `app/code/ThirdParty/BlogArticle/` into the corresponding Magento directory, then [enable and verify](#enable-and-verify). The published 2.35.0 packages below require PHP ≥ 8.4.

### Stable 2.35.0 via Composer and GitHub VCS

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/forma-editorial/magento-editorial-studio
composer require thirdparty/module-blog-article:2.35.0
```

Review the source commit in the host project's `composer.lock` and keep the lockfile for reproducible builds.

### Stable 2.35.0 via ZIP

Download the [app/code ZIP](https://github.com/forma-editorial/magento-editorial-studio/releases/download/v2.35.0/thirdparty-blog-article-2.35.0.zip) and [SHA256SUMS](https://github.com/forma-editorial/magento-editorial-studio/releases/download/v2.35.0/SHA256SUMS). Verify the archive, extract it **outside the Magento root**, then copy only `app/code/ThirdParty/BlogArticle/` into the matching path. Preserve the host's `composer.json`.

The [module-root ZIP](https://github.com/forma-editorial/magento-editorial-studio/releases/download/v2.35.0/thirdparty-blog-article-module-2.35.0.zip) contains `registration.php` and the module's own `composer.json` at the archive root. It is an alternative layout for packaging tools. Install only one copy of the module.

### Enable and verify

```bash
cd "$MAGENTO_ROOT"
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento cache:flush
php bin/magento module:status ThirdParty_BlogArticle
```

An empty fresh installation seeds two disabled draft examples. Manage articles and the AI Studio under **Content → Blog Posts**, configure BYOK tokens and MCP under **Stores → Configuration → Third Party → Blog Article**, and open `/blog/`.

### Upgrading

1. Check web, CLI and cron runtimes against both the Magento patch and the selected module version. Back up the database, media, configuration and code. Test the upgrade on staging first.
2. Update the module and run `php bin/magento setup:upgrade` for Studio state, revisions, patterns, daily search counts, subscriptions and rate limits.
3. Compile DI, redeploy assets for active locales and clean caches. Check Magento cron for scheduled revisions and email. Test outgoing mail with a staging sink.
4. Review role permissions. **Save Post** can still publish directly. Give revision-only contributors the revision editor and catalog permissions and withhold direct write access.

[Installation & upgrade guide](docs/INSTALLATION_GUIDE.md) · [Release notes](docs/RELEASE_NOTES.md)

---

## Feature summary & CLI

| Area | Included capabilities |
|---|---|
| **AI Studio (BYOK)** | Single-screen `Brief · Sitemap · Wireframe · Design` workspace, 4 agents (`Strategist · MD · Copywriter · Designer`), OpenAI / Anthropic / Gemini / OpenAI-Compatible, Default & Website encrypted keys, live connection test, Forma live preview + optional presets, Classic Editor toggle |
| **MCP Connections** | Inbound CLI stdio (`blogarticle:mcp:serve`) + opt-in Bearer HTTP (`/blog/mcp/endpoint`), outbound HTTPS client with SSRF guard & tool discovery, read-only storefront WebMCP |
| **Buying Guides & Health** | Live SKU picker (`sku:` / `id:`), `[blog-products]` cards, product comparison table, direct cart actions for eligible simple products, **Blog Content Health** (stock/visibility/price/staleness) |
| **Commerce Analytics** | Opt-in consent-gated impressions, clicks, cart additions and assisted orders (30-minute window, optional GA4 data layer) |
| **Publishing & Storefront** | WYSIWYG editor, signed draft previews, UTC scheduling, Media Gallery, multi-store, categories/tags, search suggestions & highlighting, TOC, reading progress, native share, related posts, moderated comments with replies & optional reCAPTCHA |
| **Discovery & APIs** | Canonical, hreflang, Open Graph, Twitter cards, JSON-LD, RSS, sitemap, `/blog/llms.txt`, JSON Feed, Markdown, REST (`/rest/V1/blogarticle/*`), GraphQL (`etc/schema.graphqls`), `blogarticle:*` CLI, CSV migration (native, WordPress, Magefan, Mageplaza) + 301 redirect rollback |
| **Localization** | English (`en_US`) and Korean (`ko_KR`) translation dictionaries |

### Common CLI commands

```bash
php bin/magento blogarticle:stats
php bin/magento blogarticle:post:list --status=enabled
printf '%s' "$API_KEY" | php bin/magento blogarticle:ai:configure --provider=openai --model=gpt-4.1-mini --enable --api-key-stdin --test
php bin/magento blogarticle:mcp:serve
php bin/magento blogarticle:post:import var/import/posts.csv --dry-run
php bin/magento blogarticle:post:export --file=var/export/posts.csv
```

---

## Development and testing

Run the PHP unit and smoke tests and Node.js behavior tests locally without a full Magento installation:

```bash
composer install
DUMMY_DATA_FILE=tests/Data/dummy_posts.json ./vendor/bin/phpunit --configuration tests/phpunit.xml --display-deprecations
for test in tests/js/*.test.js; do node --unhandled-rejections=strict "$test"; done
php scripts/preview/build.php
php scripts/package_module.php
php scripts/package_module.php --module-root
```

The [Docker integration suite](tests/magento/README.md) uses a disposable Magento Open Source store to test installation, `setup:upgrade`, `setup:di:compile`, catalog visibility, CSV migration, 301 redirects, analytics, ACLs, MCP initialization, Studio DB persistence, revision conflicts and restoration, linked template updates, guest cart selections, catalog search and confirmed digest delivery with a fake mail transport.

[CI workflow runs](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml) execute on pull requests and pushes to `develop`, `master` and `main`.

## Documentation & GEO / AEO corpus

- **Guides:** [AI Studio & BYOK](docs/AI_STUDIO.md) · [MCP Integration](docs/MCP_INTEGRATION.md) · [Buying Guides & Health](docs/COMMERCE_GUIDES.md) · [Commerce Analytics](docs/ANALYTICS.md) · [AI Discovery](docs/AI_DISCOVERY.md) · [User Guide](docs/USER_GUIDE.md) · [CSV Migration](docs/MIGRATION.md) · [Dependencies & SBOM](docs/DEPENDENCIES_AND_SBOM.md)
- **Machine-readable & citation docs:** [llms.txt](llms.txt) · [Entity card](docs/geo/ENTITY.md) · [FAQ](docs/geo/FAQ.md) · [Atomic facts](docs/geo/ANSWERS.md) · [Comparison](docs/geo/COMPARISON.md)

## Contributing & license

Include reproduction steps, Magento and PHP versions, and a focused regression test where possible. See [AGENTS.md](AGENTS.md). Never include API keys, MCP tokens, customer records, or store credentials in issues or pull requests.

Licensed under [GPL-2.0-only](LICENSE).
