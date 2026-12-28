<img src="docs/brand/article.svg" alt="Forma Editorial Studio" width="72" height="72">

# Forma Editorial Studio for Magento 2

**Forma Editorial Studio for Magento 2** (2.35.0 development) lets editors build buying guides, review changes without interrupting a live article and see where shoppers need more help. Readers can compare products, choose items for their cart and follow a topic by email.

The [v2.34.0 tag](https://github.com/forma-editorial/magento-editorial-studio/tree/v2.34.0) preserves the previous release. This development branch targets Magento Open Source and Adobe Commerce 2.4.8+ in the 2.4.x line. The four-stage editor works without an API key. Merchants can connect their own AI providers and MCP tools.

[![CI/CD](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml)
**[2.35.0 development](https://github.com/forma-editorial/magento-editorial-studio/tree/develop)** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · PHP ≥ 8.4 · `magento/framework` ^103.0 · [GPL-2.0-only](LICENSE)

[AI Studio](#single-screen-4-stage--4-agent-ai-studio) · [BYOK Tokens](#customer-supplied-byok-tokens) · [MCP Integration](#bidirectional-mcp-connections) · [Storefront Preview](#storefront-preview) · [Installation](#installation) · [Upgrade](#upgrading-to-2350) · [Testing](#development-and-testing)

---

## From a draft to a returning reader

| Task | Where to start |
|---|---|
| Change a published guide | [Compare, approve, schedule or restore a revision](docs/REVISIONS.md) while keeping its public URL. |
| Reuse a successful layout | [Insert a template or linked block](docs/PATTERNS_AND_INSIGHTS.md) and propose updates as separate drafts for selected articles. |
| Help shoppers choose | [Compare public attributes, show differences and add selected items](docs/SHOPPING.md). Review catalog links before enabling alternatives and accessories. |
| Find the next article to improve | [Review product trends, unresolved searches and Search Console exports](docs/PATTERNS_AND_INSIGHTS.md). CSV comparisons run in the browser. |
| Invite readers back | [Enable weekly topic email](docs/DIGEST.md) with a separate confirmation and unsubscribe link per store and category. |

Catalog search suggestions for guides, commerce analytics and the weekly digest default to off. Public attribute comparison and selected-item cart controls default to on.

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
    Studio -->|"Deterministic WireframeCompiler"| Writer
    Studio <--> State
    Catalog --> Studio
    Health -->|"Day-2 deep links"| Studio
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

> **Assembled, not raw-generated:** Agents return structured JSON patches rather than raw HTML, treat all article text, catalog values, and MCP responses as untrusted source data, require explicit review and apply (with Undo), and **never auto-publish a post**. Existing HTML posts open cleanly in AI Studio via `WireframeParser`.

**Day-2 operations loop:** **Content → Blog Content Health** flags out-of-stock/disabled SKUs or price mismatches with a direct **Fix with MD Agent** link (`#mode=wireframe&agent=md`), and **Content → Blog Commerce Analytics** links directly to **Optimize with AI Team**.

Full walkthrough: [AI Studio & BYOK Guide](docs/AI_STUDIO.md)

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

The storefront keeps the clean **Forma** editorial design system untouched by default. Optional `data-blog-theme` CSS variable presets (`warm-linen`, `crisp-commerce`, `minimal-mono`) can be previewed and applied per article from the Studio **Design** stage without altering default theme styling.

### Desktop · 1440px

![Journal index with category filters, the lead story and a three-column article grid](docs/screenshots/journal-list.webp)

![Article with an oak chair cover, table of contents and a narrow reading column](docs/screenshots/journal-post.webp)

### Mobile · 390px

| Journal index | Article |
| --- | --- |
| ![Single-column index with stacked search controls and a featured story](docs/screenshots/journal-list-mobile.webp) | ![Mobile article with title, metadata, cover and table of contents](docs/screenshots/journal-post-mobile.webp) |

### Try the offline bilingual preview

Build the **English and Korean** storefront previews directly from the module templates with PHP 8.4+ and SimpleXML (no Magento install or database required):

```bash
php scripts/preview/build.php
```

Open `dist/preview/index.html` or `dist/preview/ko.html` locally. See [preview notes](docs/screenshots/README.md).

---

## Installation

Choose **one** installation method on a staging store first and run Magento commands as the file owner. Requires Magento Open Source or Adobe Commerce 2.4.8+ (2.4.x) with `magento/framework` ^103.0 and **PHP ≥ 8.4**.

### Option A — Composer via GitHub VCS

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/forma-editorial/magento-editorial-studio
composer require thirdparty/module-blog-article:dev-develop
```

Review the source commit in the host project's `composer.lock` and keep the lockfile for reproducible builds.

### Option B — Copy the module

Check out the [develop branch](https://github.com/forma-editorial/magento-editorial-studio/tree/develop) outside your Magento root. Copy only `app/code/ThirdParty/BlogArticle/` to the matching directory. Keep Magento's root `composer.json` intact. Use one installation method per store.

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

### Upgrading to 2.35.0

1. Verify PHP ≥ 8.4 and the supported environment for your Magento patch. Back up code, configuration, media and database on staging.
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

Run the PHP 8.4 unit/smoke suite and Node.js behavior tests locally without a full Magento installation:

```bash
composer install
DUMMY_DATA_FILE=tests/Data/dummy_posts.json ./vendor/bin/phpunit --configuration tests/phpunit.xml --display-deprecations
for test in tests/js/*.test.js; do node --unhandled-rejections=strict "$test"; done
php scripts/preview/build.php
bash scripts/package_module.sh
bash scripts/package_module.sh --module-root
```

The [Docker integration suite](tests/magento/README.md) provisions a disposable **Magento Open Source 2.4.8** store with **PHP 8.4 (`markoshust/magento-php:8.4-fpm`)**, **MariaDB 11.4** and **OpenSearch 3.1** to test installation, `setup:upgrade`, `setup:di:compile`, catalog visibility, CSV migration, 301 redirects, analytics, ACLs, MCP initialization, Studio DB persistence, and guest storefront HTTP flows.

[CI workflow runs](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml) execute on pull requests and pushes to `develop`, `master` and `main`.

## Documentation & GEO / AEO corpus

- **Guides:** [AI Studio & BYOK](docs/AI_STUDIO.md) · [MCP Integration](docs/MCP_INTEGRATION.md) · [Buying Guides & Health](docs/COMMERCE_GUIDES.md) · [Commerce Analytics](docs/ANALYTICS.md) · [AI Discovery](docs/AI_DISCOVERY.md) · [User Guide](docs/USER_GUIDE.md) · [CSV Migration](docs/MIGRATION.md) · [Dependencies & SBOM](docs/DEPENDENCIES_AND_SBOM.md)
- **Machine-readable & citation docs:** [llms.txt](llms.txt) · [Entity card](docs/geo/ENTITY.md) · [FAQ](docs/geo/FAQ.md) · [Atomic facts](docs/geo/ANSWERS.md) · [Comparison](docs/geo/COMPARISON.md)

## Contributing & license

Include reproduction steps, Magento and PHP versions, and a focused regression test where possible. See [AGENTS.md](AGENTS.md). Never include API keys, MCP tokens, customer records, or store credentials in issues or pull requests.

Licensed under [GPL-2.0-only](LICENSE).
