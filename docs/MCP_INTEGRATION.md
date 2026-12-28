# MCP Integration Guide (Inbound Server, Outbound Client & WebMCP)

**Forma Editorial Studio for Magento 2** (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`, version **2.35.1 (unreleased)**) supports three complementary Model Context Protocol (MCP) surfaces directly inside Magento Core: an **Inbound MCP Server** (CLI stdio + authenticated Streamable HTTP), an **Outbound MCP Client** for AI Studio agents, and read-only storefront **WebMCP** browser tools.

Requires Magento Open Source or Adobe Commerce 2.4.8+ within 2.4.x with `magento/framework` ^103.0.8 and PHP ≥ 8.3.

Inbound HTTP MCP and outbound external MCP servers default to **disabled**. All tokens are encrypted at rest in Magento configuration.

## 1. Inbound MCP Server (Connect external MCP clients to Magento)

External MCP clients (Claude Desktop, Cursor, Antigravity, Codex or internal scripts) can inspect posts, catalog snapshots, content health, commerce analytics and Studio state directly from Magento.

### Transport A — CLI stdio (`php bin/magento blogarticle:mcp:serve`)

Zero HTTP exposure. Ideal for local development or SSH-tunneled admin access:

```json
{
  "mcpServers": {
    "magento-editorial-studio": {
      "command": "php",
      "args": ["/path/to/magento/bin/magento", "blogarticle:mcp:serve"]
    }
  }
}
```

Diagnostics write only to `STDERR`; newline-delimited JSON-RPC 2.0 frames read from `STDIN` and write to `STDOUT`.

### Transport B — Authenticated Streamable HTTP (`/blog/mcp/endpoint`)

1. Open **Stores → Configuration → Third Party → Blog Article → MCP Connections** (or the **MCP** modal inside AI Studio with `ThirdParty_BlogArticle::config` ACL).
2. Enable **Enable Inbound MCP HTTP Endpoint** and generate or enter a Bearer token (minimum 16 characters; generated tokens are 48 hex characters).
3. Send JSON-RPC 2.0 `POST` requests to `https://<your-store>/blog/mcp/endpoint` with:
   - `Content-Type: application/json`
   - `Authorization: Bearer <your-mcp-token>`

When disabled, `/blog/mcp/endpoint` returns HTTP `404`. Invalid or missing Bearer tokens return HTTP `401`. Token comparison uses constant-time `hash_equals()`.

### Exposed MCP tools, resources and prompts

| Surface | Name | Default | Notes |
|---|---|---|---|
| Tool | `blog_list_posts` | Read-only | Paginated post list with status/search filters |
| Tool | `blog_get_post` | Read-only | Single post by `post_id` or `url_key` |
| Tool | `blog_get_catalog_snapshot` | Read-only | Store-scoped SKU availability and guest prices (max 8 SKUs) |
| Tool | `blog_get_content_health` | Read-only | `Health\Report` catalog/price/freshness issues |
| Tool | `blog_get_commerce_analytics` | Read-only | `Analytics\Counters` impressions, clicks, carts and assisted orders |
| Tool | `blog_studio_get_state` | Read-only | Loads `thirdparty_blogarticle_studio_state` or reverse-parses post HTML |
| Tool | `blog_studio_compile_wireframe` | Read-only | Deterministic allow-list HTML + single `<p>[blog-products]</p>` compiler |
| Tool | `blog_studio_run_agent` | Opt-in (`allow_agent_tools`) | Runs Strategist, MD, Copywriter or Designer via BYOK credentials |
| Tool | `blog_save_draft` | **Disabled by default** (`allow_draft_writes`) | Forces `is_active = 0`; never publishes a live post |
| Resources | `blog://posts`, `blog://health`, `blog://studio/{post_id}`, `blog://presets` | Read-only | Structured JSON resources |
| Prompts | `buying-guide-brief`, `md-catalog-audit`, `copywriter-rewrite`, `designer-polish` | Read-only | Reusable editorial prompt templates |

## 2. Outbound MCP Client (Connect AI Studio agents to external MCP servers)

Merchants can register up to 10 external HTTPS Streamable HTTP MCP servers (for example PIM specs, brand style guides or editorial briefs) directly in Magento:

1. Open the **MCP** modal in AI Studio (or **Stores → Configuration → Third Party → Blog Article → MCP Connections**) and enable **Enable Outbound External MCP Servers**.
2. Add a server with an `https://` URL, optional Bearer token, timeout (`3–30s`) and explicit `allowed_tools` allow-list.
3. Click **Test & Discover Tools** to run `initialize` + `tools/list` from the Magento backend.
4. In the AI Studio right-hand Agent Inspector, select discovered read-only MCP tools to attach as untrusted source context during an agent run.

### Outbound MCP security controls

- `blogarticle/mcp/server_token` and `blogarticle/mcp/external_servers` are encrypted with `Magento\Config\Model\Config\Backend\Encrypted` and marked `sensitive` in `etc/di.xml`.
- All outbound server URLs pass `EndpointGuard::validateUrl()` (HTTPS-only, no userinfo, redirects disabled, private/loopback/link-local/metadata IP ranges blocked).
- Response bodies are capped at 64 KB and treated as untrusted source data inside agent prompts.

## 3. Storefront WebMCP

Read-only storefront browser tools (`search_blog_posts` and `read_blog_post` in `blog-webmcp.js`) remain independent under **Stores → Configuration → Third Party → Blog Article → AI Discovery**. See [AI Discovery](AI_DISCOVERY.md).
