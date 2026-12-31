# AI Editorial Studio & BYOK Token Configuration

**Forma Editorial Studio for Magento 2** (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`, version **2.36.0 (unreleased)**) adds a single-screen 4-stage (`Brief · Sitemap · Wireframe · Design`) and 4-agent (`Strategist · MD · Copywriter · Designer`) workspace inside Magento Admin alongside the Classic Magento editor. Merchants enter their own LLM API token (BYOK) encrypted at rest in Magento configuration; manual editing and live Forma storefront previews work without any API key.

Requires Magento Open Source or Adobe Commerce 2.4.x with `magento/framework` ^103.0.8 and PHP ≥ 8.3.

## How does the 4-stage × 4-agent Studio work?

Open **Content → Blog Posts** and edit or create an article. The **AI Studio** workspace mounts alongside the **Classic Form** and syncs shared fields (`title`, `author`, `url_key`, `store_id`, `product_skus`, `excerpt`, `meta_title`, `meta_description`, `content`, `featured_image`) bidirectionally.

| Stage | Purpose | Magento Core Integration |
|---|---|---|
| **Brief** | Define overview, goals, target audience, brand voice, constraints, store view and language | Live SKU Picker (`blogarticle/post/productSearch`) + `CatalogSnapshot` |
| **Sitemap** | Build and reorder the `H2`–`H4` section outline, block roles, SEO metadata and internal links | `PublicArticles`, categories, tags and `RobotsPolicy` |
| **Wireframe** | Assemble structured product description blocks and `[blog-products]` slot; review agent diffs | Deterministic `WireframeCompiler` → strict HTML allow-list + `PostWriter` |
| **Design** | Live sandboxed Forma CSS preview across `Desktop (1440px)`, `Tablet (768px)` and `Mobile (390px)` | Storefront `blogarticle-*.css` + optional `data-blog-theme` presets (`forma`, `warm-linen`, `crisp-commerce`, `minimal-mono`) |

### The 4 specialized agents

| Agent | Role | Primary Actions |
|---|---|---|
| **Strategist** | Positioning, SEO/GEO structure, internal links | Structure Brief & Score, Generate Sitemap & SEO, Audit GEO Answerability |
| **MD (Merchandiser)** | Catalog curation, pricing/stock fact checks, Day-2 refresh | Audit Catalog Claims & Prices, Optimize SKU Mix & Placement, Day-2 Health Refresh |
| **Copywriter** | Brand-consistent product descriptions, excerpts, localization | Draft Full Wireframe, Rewrite Selected Block, Write Excerpt (≤200 chars), Translate |
| **Designer** | Reading rhythm, visual polish, responsive checks | Audit Visual Rhythm & Mobile, Recommend Forma Preset |

Every agent request requires explicit confirmation, treats article text, catalog values and MCP outputs as untrusted source data, returns structured JSON diffs for review/undo, and **never publishes a post automatically**.

## How do customers enter their own API token (BYOK)?

Choose one of three paths. All three write to the same encrypted Magento configuration (`blogarticle/assistant/*`) and support **Default** and **Website** scope inheritance.

### Option 1 — Inline Studio modal (Admin UI)

1. Ensure your Admin role has `ThirdParty_BlogArticle::config`.
2. In the AI Studio top bar, select **API Token**.
3. Choose a provider (`OpenAI`, `Anthropic Claude`, `Google Gemini`, or `OpenAI-Compatible`), enter the model ID and API key, and click **Test Connection**.
4. Click **Save & Encrypt** to persist the key via `Magento\Config\Model\Config\Backend\Encrypted`.

### Option 2 — Magento System Configuration

Go to **Stores → Configuration → Third Party → Blog Article → AI Editorial Studio & BYOK Tokens**. Configure at Default or Website scope and flush the `config` cache.

### Option 3 — CLI or environment variable

```bash
printf '%s' "$MY_PROVIDER_API_KEY" | php bin/magento blogarticle:ai:configure \
  --provider=openai \
  --model=gpt-4.1-mini \
  --enable \
  --api-key-stdin \
  --test
```

Magento also supports `CONFIG__DEFAULT__BLOGARTICLE__ASSISTANT__API_KEY` through standard deployment environment variables.

## Security and cost guardrails

- **Encrypted & sensitive**: `blogarticle/assistant/api_key` uses `Magento\Config\Model\Config\Backend\Encrypted` and is registered under `Magento\Config\Model\Config\TypePool` (`sensitive`), excluding it from `bin/magento app:config:dump`.
- **Server-side proxy only**: Browser code never calls LLM APIs directly and never stores API keys in `localStorage`. All Studio endpoints return `Cache-Control: no-store` and only return masked key hints (`••••xxxx`).
- **SSRF protection**: Custom `OpenAI-Compatible` endpoints require `https://`, disallow userinfo credentials, disable HTTP redirects, and block private, loopback, link-local and cloud metadata IP ranges.
- **Usage & quotas**: Each response reports `input_tokens`, `output_tokens`, `model`, `provider` and `latency_ms`. Configure `daily_request_limit` (default `100`) and `max_output_tokens` (default `3000`) per scope.
- **Zero-downtime persistence**: Studio state is stored in the `thirdparty_blogarticle_studio_state` sidecar table. Existing HTML posts without studio state are reverse-parsed on read by `WireframeParser`.
