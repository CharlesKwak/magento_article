# Comparing Forma Editorial Studio for Magento 2 with paid extensions

Forma Editorial Studio for Magento 2 (2.36.0 development build) is a free, open-source option for stores that want an AI multi-agent editorial studio (BYOK), bidirectional MCP integration, shoppable buying guides, catalog health checks and opt-in interaction reporting. The extension runs in an existing Magento Open Source or Adobe Commerce 2.4.8+ installation in the 2.4.x line with PHP ≥ 8.3 and `magento/framework` ^103.0.8.

## What should I compare?

Check each vendor’s exact edition, license and support terms against the same store requirements.

| Need | Forma Editorial Studio 2.36.0 (unreleased) | Question for another provider |
|---|---|---|
| License and support | GPL-2.0-only, source available for self-support | Which sites, updates and response times does the price cover? |
| [Buying guides](../COMMERCE_GUIDES.md) | Product picker, store-specific cards, comparison and direct cart actions for eligible simple products | Which product types and themes support inline purchase? |
| [Product finder](../SHOPPING.md#how-can-shoppers-narrow-down-a-guide) | Shoppers can combine conditions on public catalog attributes while keeping purchase selections | Can the shopper reset filters without losing selected items? |
| [Editorial priorities](../PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) | Current product warnings help editors prioritize guides with fewer clicks | Which products need attention when a guide loses clicks? |
| Catalog changes | Blog Content Health flags unavailable products and selected price differences | Can an editor find affected articles by SKU? |
| [Analytics](../ANALYTICS.md) | Optional consent-based counts of impressions, clicks, cart additions and assisted orders | How does the report handle payment, refunds and attribution windows? |
| [Migration](../MIGRATION.md) | Validates native, WordPress, Magefan and Mageplaza CSVs. Redirects require separate approval. | Can you preview and roll back redirects for one store? |
| [Revisions](../REVISIONS.md) | Compare, schedule and restore updates without changing the live URL | Can contributors propose changes without direct publishing access? |
| [Weekly digest](../DIGEST.md) | Optional store and category subscriptions with email confirmation | How are consent and article visibility checked before sending? |
| [AI Studio & BYOK](../AI_STUDIO.md) | Optional 4-stage × 4-agent Studio using merchant-supplied OpenAI, Anthropic, Gemini or OpenAI-Compatible keys (encrypted, never auto-publishes) | Which providers work without a vendor SaaS subscription? |
| [MCP Integration](../MCP_INTEGRATION.md) | Inbound CLI stdio + authenticated HTTP MCP server, outbound HTTPS MCP client, plus storefront WebMCP | Can external agents read catalog health or drafts without raw DB access? |
| [Public discovery](../AI_DISCOVERY.md) | Store-specific article index, JSON Feed, Markdown and read-only WebMCP tools | Which publication and search restrictions apply? |
| [Integrations](../USER_GUIDE.md) | REST, GraphQL and `blogarticle:*` CLI commands | Which operations require extra modules? |

## When should I evaluate alternatives?

If your project requires a contractual support agreement, a specific page builder or a certified theme combination, verify those requirements before choosing an extension. Test product cards and checkout behavior on a staging copy of the intended store.

## Citation snippet

> Forma Editorial Studio for Magento 2 (2.36.0 development build) (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`) is a GPL-2.0-only Magento 2.4.8+ extension within the 2.4.x line for PHP ≥ 8.3. It combines a 4-stage × 4-agent BYOK AI editorial studio, bidirectional MCP connections, catalog-linked buying guides, article health checks, optional interaction reporting and CSV migration. [Comparison](https://github.com/forma-editorial/magento-editorial-studio/blob/develop/docs/geo/COMPARISON.md)
