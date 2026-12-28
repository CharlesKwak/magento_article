# Migration Guide — Importing posts into ThirdParty_BlogArticle

Import articles from CSV with `blogarticle:post:import`. Start with a staging copy and a dry run, then verify article URLs, product links and store scopes.

**Forma Editorial Studio for Magento 2** · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.35.1 (unreleased) · Magento Open Source or Adobe Commerce 2.4.x · `magento/framework` ^103.0.8 · PHP ≥ 8.3

Follow the [CSV and redirect guide](MIGRATION.md) for explicit SKU and ID references, media mappings, WordPress, Magefan, Mageplaza and store-scoped redirect rollback.

---

## 1. Recommended path: CSV

### Sample columns

Required:

- `title`
- `content`

Optional:

- `url_key`, `author`, `status` (`enabled` / `disabled`), `excerpt`
- `category_id`, `tag_ids` (comma-separated tag IDs)
- `store_id`, `published_at`
- `meta_title`, `meta_description`, `featured_image`
- `product_skus` (for example `sku:00123` or `id:123`), `source_url` (for the redirect manifest)

With `--update`, omit the product and tag columns to keep existing links. A blank value in a supplied column clears those links. New native rows default to enabled, so supply `status=disabled` for drafts.

See [samples/posts_import_sample.csv](./samples/posts_import_sample.csv).

### Import commands

```bash
# Native Blog Article columns
php bin/magento blogarticle:post:import /path/to/posts.csv --dry-run

# WordPress-style column names (post_title, post_content, post_name, …)
php bin/magento blogarticle:post:import /path/to/wp-export.csv --format=wordpress --dry-run
php bin/magento blogarticle:post:import /path/to/wp-export.csv --format=wordpress --update
```

Sample WP-style CSV: [samples/wordpress_posts_import_sample.csv](./samples/wordpress_posts_import_sample.csv).

### Import commands (detail)

```bash
# Dry run (validate only)
php bin/magento blogarticle:post:import /path/to/posts.csv --dry-run

# Create new rows
php bin/magento blogarticle:post:import /path/to/posts.csv

# Upsert by url_key
php bin/magento blogarticle:post:import /path/to/posts.csv --update
```

Export (round-trip):

```bash
php bin/magento blogarticle:post:export --status=enabled
# → var/export/blogarticle_posts_*.csv
```

---

## 2. From WordPress

1. Export a CSV or convert WordPress XML to CSV before importing.
2. Use `--format=wordpress` with the [supported WordPress fields](MIGRATION.md#which-columns-are-recognized), or map the source values to native CSV columns using this table.

| WordPress | Blog Article CSV |
|---|---|
| post_title | `title` |
| post_content (HTML) | `content` |
| post_name | `url_key` |
| post_author display name | `author` |
| post_excerpt | `excerpt` |
| post_date_gmt | `published_at` |
| post_status = publish | `status=enabled` |
| categories (first) | create category in Admin → use `category_id` |
| tags | create tags → use `tag_ids` as IDs |
| featured image URL | `featured_image` (media path or URL Magento can resolve) |
| Yoast/RankMath title | `meta_title` |
| Yoast/RankMath description | `meta_description` |

3. Stage images in Magento media first. Supply the target paths or a [media map](MIGRATION.md#how-do-i-map-images-and-import-posts).
4. Run import with `--dry-run`, fix rows, then import.

---

## 3. From Mageplaza / Magefan / other Magento blogs

1. Export a CSV using the [Mageplaza or Magefan profile](MIGRATION.md#which-columns-are-recognized). Other sources can use the native columns above.
2. Flatten related data into each row. Match the target category, tags, products and store view. Supply `product_skus` with explicit SKU tokens when product IDs differ between installations.
3. Run the importer with `--format=mageplaza` or `--format=magefan` and `--dry-run`. Review the report before removing `--dry-run`.
4. Review and apply any redirects separately after the target articles are public.

Product-to-post links live in `thirdparty_blogarticle_post_product` (post_id, product_id).

---

## 4. Verification checklist

- [ ] Storefront `/blog/` lists imported posts  
- [ ] Detail URLs `/blog/{url_key}` open  
- [ ] Category/tag filters work  
- [ ] Author pages `/blog/author/{slug}` (slug = author name with spaces → hyphens)  
- [ ] GraphQL `{ blogPosts { items { title url_key } } }`  
- [ ] Export CSV and re-import with `--update` (round-trip)

---

## 5. What this module does **not** auto-import

- Full WordPress media library / attachment IDs  
- Nested comment threads from third-party engines (Disqus/Facebook)  
- Mageplaza Topics / post attributes / traffic history  

Use CSV + Admin for those, or open a contribution if you need a dedicated importer class.


---

## Comment import (v2.13+)

```bash
php bin/magento blogarticle:comment:import /path/to/comments.csv --dry-run
```

Required columns: `author_name`, `content`, and either `post_id` or `post_url_key`.  
Optional: `is_approved`, `parent_id`, `author_email`, `comment_id` (with `--update`).

Sample: [samples/comments_import_sample.csv](./samples/comments_import_sample.csv).
