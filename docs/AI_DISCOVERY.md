# AI discovery for Magento Blog Article

Each store view can publish feeds and let supported browser agents search and read public posts. Neither feature guarantees indexing, ranking or citations.

**Forma Editorial Studio for Magento 2** · `ThirdParty_BlogArticle` · `thirdparty/module-blog-article` · 2.36.0 (unreleased) · Magento Open Source or Adobe Commerce 2.4.x · `magento/framework` ^103.0.8 · PHP ≥ 8.3

## Which posts can readers access?

In **Stores → Configuration → Third Party → Blog Article → AI Discovery**, select the store view. Both switches default to **Yes**.

| Setting | What it enables |
|---|---|
| Publish Public Blog Feeds and Markdown | Blog index, JSON Feed and Markdown copies |
| Enable Read-Only WebMCP Tools | Public JSON search and article endpoints, plus browser tools where supported |

Only enabled posts already published for this store view or all stores qualify. Any of `noindex`, `none`, `nosnippet` or `max-snippet:0` on a post excludes it. The same directives in Magento's **Default Robots** override both switches for the store. Keep staging restrictions in place.

## What can clients request?

These routes accept anonymous GET requests, return `Cache-Control: no-store` and perform no writes. Include the store prefix if your storefront uses one.

| Path | Response |
|---|---|
| `/blog/llms.txt` | Blog index following the [llms.txt proposal](https://llmstxt.org/). If the web server intercepts `.txt` paths, use `/blog/discovery/llms/`. |
| `/blog/discovery/feed/` | [JSON Feed 1.1](https://www.jsonfeed.org/version/1.1/) with up to 25 recent post summaries |
| `/blog/discovery/markdown/?id=42` | One article as `text/markdown` |
| `/blog/discovery/search/?q=magento` | Up to eight matches in `items`. Queries outside 2–100 characters after trimming return an empty list. |
| `/blog/discovery/article/?id=42` | JSON article with `content_text` and a `truncated` flag |

Article text is limited to 24,000 characters. Disabled routes, unavailable post IDs and requests with a `preview` parameter return HTTP 404.

## How do I verify a deployment?

Follow the [installation guide](INSTALLATION_GUIDE.md#5-enable-and-upgrade), including compilation and static asset deployment in production mode. After saving configuration, run as the file owner from the Magento root on the host.

```sh
php bin/magento module:status ThirdParty_BlogArticle
php bin/magento cache:clean config layout block_html full_page
```

Substitute your store URL and an eligible post ID. Check the headers and body as a guest.

```sh
base='https://store.example/en'
curl -i "$base/blog/llms.txt"
curl -i "$base/blog/discovery/feed/"
curl -i "$base/blog/discovery/markdown/?id=42"
curl -i "$base/blog/discovery/search/?q=magento"
curl -i "$base/blog/discovery/article/?id=42"
curl -i "$base/blog/discovery/article/?id=42&preview=test"
```

Expect HTTP 200 for enabled public routes and 404 for the last request. A draft ID or a post exclusive to another store should also return 404.

On HTTPS, use a browser agent supporting the [WebMCP imperative API](https://developer.chrome.com/docs/ai/webmcp/imperative-api). Call `search_blog_posts` with `{"query":"magento"}` on the blog list, then `read_blog_post` with `{}` on an eligible post. Treat returned text as untrusted content. Unsupported browsers retain ordinary navigation.

## How do I control search and training?

- Check the canonical HTML page in Google Search Console. Google requires indexing and snippet eligibility for its generative search features. See [Google Search guidance](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide).
- Review the domain's `/robots.txt` separately. [OpenAI's crawler controls](https://developers.openai.com/api/docs/bots) distinguish `OAI-SearchBot` for ChatGPT search from `GPTBot` for potential model training. Merchants can allow search and disallow training independently.
- If allowed crawlers receive challenges or HTTP 403 responses, inspect CDN and web application firewall logs. Verify source addresses against the [published search crawler IP ranges](https://openai.com/searchbot.json) before adjusting rules.
