# How do I publish and maintain buying guides?

Connect an article to catalog products, place the product cards next to your recommendations and review the guide when the catalog changes. Use **Blog Content Health** to find articles that need attention. **Blog Commerce Analytics** can measure product interactions after consent.

**Forma Editorial Studio for Magento 2** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.36.0 (unreleased) · Magento Open Source or Adobe Commerce 2.4.x with `magento/framework` ^103.0.8 and PHP ≥ 8.3.

## How do I publish a shoppable article?

1. In **Content → Blog Posts**, open an article. Choose a store view, find a product by name or SKU and select **Add**. The picker requires catalog product access.
2. Use `sku:00123` for a literal SKU or `id:123` for a numeric Magento ID. Enter multiple references separated by commas. The picker encodes special characters. Plain values prefer an exact SKU before trying an ID. An intentionally empty selection removes the links.
3. Place `[blog-products]` in its own paragraph where readers will choose a product. Omit it to place the cards below the article. The block appears once. Preview the draft and check that the products match the surrounding advice.
4. Publish and check the correct store view. Eligible simple products without extra options have an add-to-cart form. Other products link to their detail pages. If two or more products are shown, readers can expand a comparison of prices, SKUs and availability. Signed previews disable direct purchases.
5. To help readers narrow their choices, [configure comparison rules](SHOPPING.md#how-can-shoppers-narrow-down-a-guide) and test two criteria together. After publication, use [Editorial priorities](PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) to check guides with declining clicks for catalog issues.

The catalog supplies the image, price renderer and destination. Product IDs in REST and GraphQL remain IDs. Invalid product references stop a save before links are replaced. Recheck storefront cache after catalog imports and reindexing.

## How do I find articles affected by a catalog change?

Grant **Blog Content Health** and catalog product access to the reviewer. **Blog Posts** access is needed to open the editor. In **Content → Blog Content Health**, select a store, enter an exact SKU or leave it empty, and choose an age threshold. The report covers published articles for that store and global articles. The count above the table is for the current page of up to 20 posts.

- Missing product IDs, hidden products, disabled products, website mismatches and stock index warnings identify links to review. A deleted SKU may no longer resolve. Leave the SKU filter empty to see orphan IDs.
- A price check runs for one linked simple product and one explicit amount in the website base currency. It understands currency codes, KRW won notation, the euro and pound signs. Compare amounts manually because discounts, group pricing and taxes can affect the result.
- A stale article or restricted search visibility is a review prompt. The dashboard cannot tell if a restriction was intentional. It never rewrites an article.

Open a flagged title, inspect the recommendation and choose an appropriate replacement in the product picker. Check stock and website assignment before saving. Reopen the report to verify the change. The previous SKU can be selected again if it remains available.

## How can an editor request AI suggestions?

The optional assistant runs on the server through the [OpenAI Responses API](https://developers.openai.com/api/docs/guides/text). The browser WebMCP tools described in [AI discovery](AI_DISCOVERY.md) work independently. Enabling the editorial assistant requires an API project and may incur charges.

1. Under **Stores → Configuration → Third Party → Blog Article → Blog Editorial Assistant**, enter a Responses-compatible model ID available to your organization and a project API key. Enable suggestions and refresh configuration cache. Settings apply at the default scope. The API key uses encrypted Magento configuration and is marked sensitive.
2. Assign **Use Blog Editorial Assistant**, **Blog Posts** and catalog product permissions to selected roles. Refresh the Admin session. Expand **Blog Editorial Assistant** below the edit form. Choose a task, the relevant storefront and an output language.
3. Enter a brief or load a copy of the editor text. Review the selection, remove confidential data and check the store before selecting **Send to OpenAI**. The maximum source length is 12,000 characters. No background generation occurs.
4. Review the result as plain text. Only an excerpt can be placed directly in a form field and undone before saving. Copy other suggestions selectively into the editor. Verify SKUs, prices, claims, links and translations. The assistant cannot publish posts.

| Task | Additional context sent with the selected text |
|---|---|
| Buying guide, product recommendations, product claim review | Names, SKUs and available guest price snapshots for up to eight selected available products in the chosen store. Review can also run without products. |
| Internal link suggestions | Titles and URL keys from up to 25 recent eligible articles. The current saved post is excluded. |
| Translation or excerpt | No catalog or article list. Supported output languages are English, Korean, Japanese, French, German and Spanish. |

Requests set `store` to false. Check the provider's data controls before sending confidential materials. Disabling the feature prevents new requests. A failed request leaves the editor content intact.

## How should we measure adoption?

Start with one product category and compare the time needed to identify and correct stale references before and after rollout. Review the [opt-in event definitions](ANALYTICS.md) when measuring clicks, cart additions and assisted orders. A counted interaction alone cannot establish incremental sales. Use the [migration runbook](MIGRATION.md) before moving existing guides.

## How should we present this extension?

Use **Forma Editorial Studio for Magento 2** (`ThirdParty_BlogArticle`) as the project name and the [book and shopping bag mark](brand/article.svg) in project materials. Lead with the 4-stage × 4-agent BYOK AI Studio, bidirectional MCP connections and a buying guide that remains useful after a catalog change. Keep the merchant's own identity on the storefront. For a demonstration, show a published guide, disable one of its products on a test store, use the SKU filter in Blog Content Health to find affected articles, jump directly to **Fix with MD Agent**, and confirm the storefront no longer offers the disabled item.
