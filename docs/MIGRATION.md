# Moving a blog into Magento Blog Article

Validate a trusted UTF-8 post CSV with `--dry-run`, review product links and source URLs, then import it. Redirects require a second, explicit command after the destination posts are public.

**Magento Blog Article Module** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.33.0 with unreleased development changes · Magento Open Source or Adobe Commerce 2.4.x · `magento/framework` ^103.0 · PHP ≥ 8.1

## What should I prepare?

Use a staging copy of the target Magento installation first. Run commands as its filesystem owner. Back up the database and media together, record the current code revision and pause concurrent editorial changes during the final migration. Check restoration on staging. A CSV export covers post fields and relationships, but a full backup is needed to recover comments, files and database state.

```sh
mkdir -p var/import var/export
php bin/magento blogarticle:post:export --file=var/export/before-migration.csv
```

Keep exports outside the public web root. Treat HTML and CSV as trusted editor input. Inspect text in a CSV editor with formula evaluation disabled. Use manageable batches because Magento reads the CSV into memory.

## Which columns are recognized?

Use comma-separated records, double quotes around fields containing commas, a header row and UTC publication dates. The profiles operate on CSV snapshots. Export or adapt your data to the columns below before running the CLI.

| Format | Required columns | Common optional columns |
|---|---|---|
| [native](samples/posts_import_sample.csv) | `title`, `content` | `url_key`, `status`, `featured_image`, `published_at`, `excerpt`, `store_id` |
| [wordpress](samples/wordpress_posts_import_sample.csv) | `post_title`, `post_content` | `post_name`, `permalink`, `post_status`, `post_date_gmt`, `post_excerpt`, `featured_image_url`, `categories`, `tags` |
| [magefan](https://github.com/magefan/module-blog/blob/master/etc/db_schema.xml) | `title`, `content` | `identifier`, `is_active`, `publish_time`, `short_content`, `featured_img` |
| [mageplaza](https://github.com/mageplaza/magento-2-blog/blob/master/etc/db_schema.xml) | `name`, `post_content` | `url_key`, `enabled`, `publish_date`, `short_description`, `image`, `store_ids` |

- Provide `source_url` for each legacy URL that needs a 301. A full HTTP(S) permalink contributes only its path. Remove store prefixes, credentials, query strings and fragments. Supply plain ASCII paths and a stable ASCII destination slug. With no explicit slug, the importer uses the legacy filename or title.
- New native rows default to enabled. New rows in other profiles default to disabled if no status is supplied. WordPress drafts, private posts and future posts stay disabled. A nonzero `post_date_gmt` takes precedence. Use `YYYY-MM-DD HH:MM:SS` in UTC.
- Verify each **target** `store_id`. A blank or zero store on a new post means all stores. Resolve multiple source store IDs before import. An existing post cannot be moved to another scope through this command.
- Supply a single existing `category_id` or `category_names` value and existing `tag_ids` or `tag_names` separated by commas or pipes. IDs take precedence. Unknown or ambiguous terms fail preflight. Prepare target terms first. The native export uses the current taxonomy IDs, which can differ between installations.
- Supply `product_skus` for linked products. An explicit `sku:00123` preserves leading zeros. `id:123` identifies a target product by ID. Exports use URL-encoded SKU tokens such as `sku:Cup%2C%20red`. A bare numeric token tries the literal SKU before the legacy ID fallback. The exporter fails on a missing product so the operator can repair the link first.
- For vendor tables that store authors, products, tags or stores separately, flatten those relationships into the fields above and the display-name column `author`. The importer does not connect to a live vendor database, copy users, translate proprietary widgets or read WordPress XML.
- To update existing posts, use `--update` and an explicit URL key matching the intended post. Confirm the normalized keys in staging. Omit columns to retain existing values. A present but blank product or tag column clears those links.

Example Magefan snapshot for store view 3, with existing target SKU `00123` and category `Kitchen`:

```csv
title,content,identifier,is_active,publish_time,featured_img,source_url,store_id,product_skus,category_names
Tea guide,<p>Choosing a cup.</p>,tea-guide,1,2025-03-01 10:00:00,https://old.example/cup.jpg,https://old.example/journal/tea/,3,sku:00123,Kitchen
```

## How do I map images and import posts?

Stage the images first. An optional local JSON file maps exact source values in featured images and quoted HTML image `src` attributes. Use an HTTP(S) destination with a JPG, JPEG, PNG, GIF, WebP or AVIF path for inline images. The renderer discards unknown image formats and unapproved local paths. Featured images also accept media-relative paths. The importer never downloads images. Unmapped URLs remain as supplied.

```json
{"https://old.example/cup.jpg": "https://store.example/media/blogarticle/cup.jpg"}
```

```sh
php bin/magento blogarticle:post:import var/import/posts.csv --format=magefan \
  --media-map=var/import/images.json --dry-run --redirect-map=var/export/review.csv

php bin/magento blogarticle:post:import var/import/posts.csv --format=magefan \
  --media-map=var/import/images.json --redirect-map=var/export/applied.csv
```

A dry run leaves Magento unchanged and writes a review CSV only when requested. Choose a new output path on each run. The importer checks all rows before saving, including duplicate destination keys, duplicate legacy paths, dates, image references, taxonomy and product references. Any preflight error blocks the batch. Each subsequent save includes its own post, tags and products. If a runtime failure interrupts the import, earlier saves may have committed. Check the error line and counts before retrying.

## How do I apply and undo 301 redirects?

Review the generated `request_path,target_path,redirect_type,store_id` manifest against the old site and confirm the new URLs load. Separate manifests by source prefix and destination store. Exclude drafts and future posts until published. Store value 0 in the manifest allows an all-store post to be mapped to the one storefront you explicitly select. Run each operation separately for other stores.

```sh
php bin/magento blogarticle:post:import var/export/applied.csv \
  --redirects=apply --store-id=3 --source-prefix=journal --dry-run

php bin/magento blogarticle:post:import var/export/applied.csv \
  --redirects=apply --store-id=3 --source-prefix=journal
php bin/magento cache:clean full_page
```

Automatic application targets public `blog/{slug}` paths only. It rejects conflicts with existing URL rewrites, CMS pages and registered storefront routes. The reserved `blog` prefix allows only unoccupied legacy `.htm` or `.html` post URLs. Inspect any third-party routers, web server redirects and CDN rules separately. Verify the legacy URL returns 301 and the destination returns 200 in the selected store. Reapplying unchanged records is idempotent.

To reverse a redirect batch, keep the reviewed manifest and use the same scope. Preview with `--dry-run` before removing matching, module-owned rewrites. A conflicting rewrite stops the batch.

```sh
php bin/magento blogarticle:post:import var/export/applied.csv \
  --redirects=rollback --store-id=3 --source-prefix=journal --dry-run

php bin/magento blogarticle:post:import var/export/applied.csv \
  --redirects=rollback --store-id=3 --source-prefix=journal
php bin/magento cache:clean full_page
```

Redirect rollback leaves posts, products and media unchanged. To undo content changes, use the pre-migration backup under your normal recovery procedure, accounting for any orders placed since that backup. Check caches, store scope, draft visibility, image URLs, product links and canonical URLs before reopening traffic.
