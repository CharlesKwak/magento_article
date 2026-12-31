# Blog commerce analytics

The **Blog Commerce Analytics** report shows how often readers see a linked product, follow its link, add it to a cart and reach the order success page. Both collection and data layer events are off by default. Enable collection only after configuring consent for the target website.

Forma Editorial Studio for Magento 2 · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.36.0 (unreleased) · Magento Open Source or Adobe Commerce 2.4.x · `magento/framework` ^103.0.8 · PHP 8.3 or newer

## How do I enable collection?

1. Follow the [installation guide](INSTALLATION_GUIDE.md#5-enable-and-upgrade) to apply the schema, compile when required and deploy updated storefront assets.
2. In **Stores → Configuration → Third Party → Blog Article → Blog Commerce Analytics**, select a store view. Enable **Enable Commerce Analytics** and save. Refresh configuration, layout, block HTML and full-page caches.
3. Use a consent mechanism that covers analytics for the current website. Without a positive choice, there are no events. See the rules below before turning this on for real visitors.
4. Grant the report's ACL resource `ThirdParty_BlogArticle::analytics` to the appropriate Admin roles. Open **Content → Blog Commerce Analytics**, select a store view and choose 7, 30 or 90 days.

## How can I prioritize articles with fewer product clicks?

The [Editorial priorities table](PATTERNS_AND_INSIGHTS.md#which-guides-should-i-review-first) uses the existing store and date range. It checks up to 20 declining articles for current catalog and editorial warnings. Roles also need `ThirdParty_BlogArticle::health` and `Magento_Catalog::products` to see the table. The report uses existing counters. Selecting [product finder criteria](SHOPPING.md#how-can-shoppers-narrow-down-a-guide) adds no analytics events.

## Which consent signals count?

Both the browser and the server check website-specific consent. The cached page contains the website ID and public event URL. Browser consent and session form keys are read when events occur.

- Magento's `user_allowed_save_cookie` must contain a numeric `1` for the current website ID when Cookie Restriction Mode is on. If this is the only consent signal, confirm that your site's notice and choice cover analytics.
- To provide a separate analytics preference, let your consent manager set a first-party, JavaScript-readable `blog_analytics_consent` cookie with JSON keyed by **website ID**. For example, `{"7":1,"8":0}` enables website 7 and denies website 8. A present custom cookie must explicitly allow the current website. It cannot override Magento's restriction when native acceptance is required. To withdraw, write `0` for the website instead of deleting the cookie.
- On changes without a reload, trigger the jQuery event `blog:analytics-consent` on `document`. The script also listens for Magento's `user:allowed:save:cookie` event. The browser and server respect Global Privacy Control and Do Not Track where available.
- The module sets no analytics cookie. Existing checkout session storage holds up to 100 active article and product pairs, including the quote reference for a successful cart action. An entry stops earning credit after 30 minutes. A rejected consent check on a tracking or checkout request clears tracking state.
- The daily aggregate table `thirdparty_blogarticle_analytics` stores only store ID, UTC date, article ID, product ID and counters. It holds no user, quote or order identifiers. Disabling collection preserves aggregates. The report date filter does not delete historical rows.

## How are counts attributed?

Each row represents one article and product pair for the selected store view. The report lists up to 100 pairs by impressions and resolves current article titles and SKUs. Each stage counts at most once per pair in a fixed 30-minute window in the same storefront session. All counts use the UTC date on which that window began. Reloading a page or repeating a successful action during that window does not increase its count.

| Metric | Condition |
|---|---|
| Impressions | At least half of the product card is visible in the foreground. A click or direct cart addition also establishes exposure if the view was missed. |
| Product clicks | The reader follows a product link in the article. Click rate divides these counts by impressions. |
| Cart additions | Magento reports a successful cart addition for a directly linked card or for the most recently clicked article recommending this product. Cart rate divides these counts by impressions. Direct additions do not generate artificial product link clicks. |
| Assisted orders | A non-canceled order reaches standard one-page checkout success with the same quote, product, store and active attribution window as a successful cart addition. For a given product and quote the latest qualifying cart addition wins. |

Counts represent assisted activity. They do not establish incremental sales, paid revenue or total unique orders. An order with several products can contribute to several rows. Configurable products use the visible parent product ID. Cancellations and refunds after the success page do not reverse counts. Changed quote IDs, expired sessions, alternate payment flows that skip the success page and headless checkouts can leave events uncounted.

The browser sends form-key-protected same-origin POST requests to `/blog/analytics/track/` only for impressions and clicks. The server checks publication, store visibility, linked product identity and catalog eligibility before writing counters. Browser requests are limited to 120 per minute per checkout session. Only Magento's [cart completion event](https://github.com/magento/magento2/blob/2.4.8/app/code/Magento/Checkout/Controller/Cart/Add.php#L128-L135) and [checkout success event](https://github.com/magento/magento2/blob/2.4.8/app/code/Magento/Checkout/Controller/Onepage/Success.php#L23-L33) can advance the two checkout stages.

## Can I use GA4?

Enable **Send Product Events to the Data Layer** to publish consented `view_item_list` and `select_item` events to `window.dataLayer`. The [GA4 ecommerce format](https://developers.google.com/analytics/devguides/collection/ga4/ecommerce) uses `item_list_id` equal to `blog_<post ID>` and `item_id` equal to the SKU, falling back to the product ID. Configure your own tag manager to forward events. The module loads no tracking script and sends no requests to Google. It leaves existing cart and purchase tags alone. Data layer counts are per page, so they may differ from the deduplicated report.

## How can I check it on a Magento host?

- In a test store, open a published article with an eligible linked product. Check a signed preview, a guest without consent and a guest who explicitly denied analytics. None should produce tracking requests.
- Grant consent, scroll the card into view and follow its product link. Check for a same-origin tracking POST. Repeat the action within 30 minutes and verify one impression and one click for that pair in Admin.
- Add the product and complete a test order using standard checkout. Verify one cart addition and one assisted order. Repeat with an unrelated product, a different store or a changed quote. No additional assisted order should appear for the original product.
- Verify the direct-add button separately. It should count a successful cart addition without a link click. Confirm the report remains available to permitted roles only.
