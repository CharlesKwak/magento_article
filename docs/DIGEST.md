# How do readers follow a topic?

Readers can subscribe to a weekly email for a blog category in one store view. A subscription starts only after the recipient confirms the email address. Each message includes a link to stop that topic without signing in.

**Forma Editorial Studio for Magento 2** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.36.0 (unreleased) · Magento Open Source or Adobe Commerce 2.4.8+ · `magento/framework` ^103.0.8 · PHP ≥ 8.3

## How do I enable the digest?

1. Complete the [module upgrade](INSTALLATION_GUIDE.md#5-enable-and-upgrade) to install the subscription and rate limit tables. Set up Magento cron, a working **General Contact** sender, store-specific HTTPS base URLs and the site's email transport.
2. Verify the target store allows discovery and has an active category containing a published, discoverable post. Review the subscription language, privacy policy and mail templates for that store.
3. Open **Stores → Configuration → Third Party → Blog Article → Weekly Blog Digest**. Select the store view, set **Enable Topic Subscriptions** to **Yes**, save and refresh configuration, layout, block and full-page caches. The feature defaults to **No**.
4. Check the blog list and article pages. The signup form stays hidden when no public topics qualify, in reading mode and during draft previews. Test on staging with a mail sink before enabling production delivery.

The module uses Magento email templates `blogarticle_digest_confirm` and `blogarticle_digest_weekly`. Subscribers are independent of customer accounts and Magento's general newsletter. The topic a reader explicitly selects determines recommendations. Browsing history and purchase data are not used.

## How does consent work?

- Select a topic, enter an email and check the consent box. Both guests and customers use the same form.
- Open the email within 24 hours and press **Confirm weekly subscription**. Opening a link alone leaves consent unchanged. The confirmation URL works once for that store view.
- Choose **Unsubscribe from this topic** in a digest and confirm removal. The original request email can also cancel a pending or confirmed subscription. Removing one topic leaves other subscriptions unchanged. Unsubscribe continues to work while delivery is disabled.
- The public form returns a generic response to avoid revealing subscriber status. A pending request cannot replace a previous request within 24 hours. The module limits signup attempts to ten per source address and three per recipient across store views in a UTC hour.

## What gets delivered?

The `blogarticle_weekly_digest` job runs every 15 minutes and processes up to 50 eligible subscriptions per enabled store per run. Each confirmed address and topic gets at most one send attempt for the previous Monday-to-Monday week in UTC. Confirmation must precede the closing Monday at 00:00 UTC.

At delivery the job checks the latest 25 published articles in that store and topic for the closed week, using the publication time or creation time when the publication time is empty. It includes up to three eligible titles and article links. Global posts can qualify. The job excludes hidden categories, disabled articles, restricted robots settings and guides with unavailable linked products. No eligible titles means no email. Category subscriptions are separate, so a reader following two topics may receive two emails.

The worker claims the week before sending. It checks for withdrawal again before handing the message to Magento. Repeated or concurrent jobs skip a claimed delivery, including ambiguous transport failures. Failed deliveries log a warning without the recipient address. Check the mail provider for delivery status. The worker does not backfill missed weeks or retry an uncertain handoff.

## What data is retained?

The module stores the store and category IDs, encrypted contact details, a keyed address fingerprint, token hashes, consent timestamps and the claimed week. Unsubscribe removes the matching subscription. Cron clears expired pending requests and temporary rate limit buckets. Disabling the digest pauses new requests and weekly delivery but retains existing consents.

Treat email links as private. Redact the `token` parameter from web server, proxy and monitoring logs for `/blog/digest/manage/`. Test encryption key changes and data recovery on a staging copy first.

## How is delivery tested?

The [disposable Magento suite](../tests/magento/README.md) uses a fake mail transport and rolls back its database fixtures. It checks confirmation, expiration, replay, throttling, store and topic boundaries, catalog eligibility, weekly deduplication and unsubscribe. No external email is sent.
