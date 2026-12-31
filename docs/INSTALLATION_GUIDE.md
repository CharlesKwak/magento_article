# Installation Guide

Install **Forma Editorial Studio for Magento 2** 2.36.0 (unreleased) (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`) into an existing Magento Open Source or Adobe Commerce 2.4.8+ (2.4.x) installation with PHP 8.3 or later. First choose the code revision, then install by **one** method and complete the [upgrade and verification steps](#5-enable-and-upgrade).

Use [`develop`](https://github.com/forma-editorial/magento-editorial-studio/tree/develop) to evaluate 2.36.0 on staging or [check out the fixed `v2.36.0-alpha.1` snapshot](PACKAGIST.md#how-do-i-reproduce-the-phase-13-snapshot). Record the commit you build. The latest published [release v2.35.0](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) still requires PHP ≥ 8.4. See the [release notes](RELEASE_NOTES.md) before choosing your version.

**Before upgrading**, check the CLI, web and cron runtimes against the installed Magento patch. Test the schema upgrade in staging, review [Admin permissions](#73-acl-restricted-admin-roles) and verify Magento cron for scheduled revisions and any enabled digests.

---

## 1. What this module does

After a successful install, the module:

1. Registers itself with Magento as `ThirdParty_BlogArticle`.
2. Creates the article, category, tag, link, comment and commerce analytics tables.
3. On a fresh install with an empty post table, creates two disabled examples. See [sample data](#6-sample-data) for upgrades and earlier versions.
4. Exposes a **storefront list page** at `/blog/index/index` (frontName: `blog`).
5. Exposes an **Admin list + CRUD** under **Content → Blog Posts** (Add / Edit / Delete).

### Capability matrix (2.36.0 development build)

| Capability | Status |
|---|---|
| List posts on storefront | Supported (enabled, **paginated**, **searchable**) |
| List posts in Admin | Supported (**search** + status filter + UI grids) |
| Create / edit / delete posts in Admin UI | **Supported** |
| Sample (seed) posts on install | **Supported** (empty table only) |
| Single-post detail page | **Supported** (`/blog/{url_key}`) |
| URL key + publish status + schedule | **Supported** |
| Categories / tags / multi-store | **Supported** |
| Comments (moderation, replies, spam, email, reCAPTCHA) | **Supported** |
| Post author + OG/JSON-LD SEO | **Supported** |
| Clean category and tag URLs | **Supported** |
| Admin mass Enable/Disable posts/categories/tags | **Supported** |
| CLI posts + categories + tags + comments export | **Supported** (`blogarticle:*`) |
| CSV post import / export | **Supported** (`post:import`, `post:export`) |
| Comment / taxonomy CSV export | **Supported** |
| Storefront share, prev/next, breadcrumbs | **Supported** |
| Admin WYSIWYG content editor | **Supported** (TinyMCE / Magento CMS) |
| Admin Media Gallery featured image | **Supported** (CMS media browser) |
| REST API (read + write surfaces) | **Supported** |
| GraphQL (read + mutations + comments) | **Supported** |
| Configurable page size / comments / media | **Supported** (Admin config) |
| Admin post grid image thumbnail | **Supported** |
| Post table of contents (h2–h4) | **Supported** (Display config) |
| Monthly archive URLs + sidebar | **Supported** |
| Related posts by category/tags | **Supported** |
| [Product cards, comparison and content health](COMMERCE_GUIDES.md) | Select products in Admin and review guides affected by catalog changes. Eligible simple products support direct cart additions. |
| [Commerce analytics](ANALYTICS.md) and [AI providers](AI_STUDIO.md) | Both disabled by default. Review consent and external processing before activation. |
| [Revisions](REVISIONS.md) and [Studio patterns](PATTERNS_AND_INSIGHTS.md) | Propose updates without replacing live posts. Direct saves can still update live posts. Catalog search reporting is disabled by default. |
| [Shopping](SHOPPING.md) | Comparison and selected-item cart actions start enabled. Substitute and accessory offers start disabled. |
| [Weekly digest](DIGEST.md) | Disabled by default. Requires store and category consent, email confirmation, Magento mail and cron. |
| [MCP](MCP_INTEGRATION.md) | Inbound HTTP and outbound connections are disabled by default. |
| [Discovery feeds and read-only WebMCP](AI_DISCOVERY.md) | Enabled by default for eligible public articles. Review settings per store. |

For dependency and runtime inventory (PHP, MySQL, Magento, SBOM-style notes), see [DEPENDENCIES_AND_SBOM.md](./DEPENDENCIES_AND_SBOM.md).

---

## 2. Requirements

### 2.1 Host Magento environment

Use a staging copy of the target Magento store to verify the exact release, theme, store views and extensions together.

| Component | Requirement | Notes |
|---|---|---|
| Magento Open Source / Adobe Commerce | **2.4.8+ within 2.4.x** with host-provided `magento/framework` ^103.0.8 | The root `composer.json` records this expectation under `suggest` and `extra.magento`. Its only runtime `require` entry is PHP. The module-root package declares Magento dependencies explicitly. |
| PHP | **≥ 8.3** on `develop` | The published 2.35.0 release requires PHP ≥ 8.4. Check the host patch before choosing a runtime. |
| Database | MySQL or MariaDB version appropriate for your Magento patch | Check the host requirements before deployment. |
| Search engine | Elasticsearch / OpenSearch as required by Magento | Not used by this module, but required by Magento itself |
| Web server | Nginx or Apache as required by Magento | Standard Magento vhost |
| Composer | 2.x recommended | For Magento and optional package-based install |

The [integration targets](../tests/magento/README.md) are Magento Open Source 2.4.8-p5 with PHP 8.3 or 8.4 and Magento Open Source 2.4.9 with PHP 8.5. Verify the results for the commit you plan to deploy.

Always follow the [official Magento system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements) for your exact Magento patch version. That document is authoritative for MySQL, Elasticsearch, and PHP pairings.

### 2.2 Magento PHP extensions (host)

Typical Magento 2.4.x extensions (not unique to this module) include: `bcmath`, `ctype`, `curl`, `dom`, `gd`, `hash`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `simplexml`, `soap`, `xsl`, `zip`.  
Use `composer check-platform-reqs` in the Magento root to check the dependencies installed on that host.

### 2.3 Access you need

- SSH or shell access to the Magento application server
- Ability to run `php bin/magento` as the Magento file owner
- Database write access (for `setup:upgrade` and optional sample `INSERT`)
- Admin user with permission to manage roles (to grant **Blog Posts** ACL if using a restricted role)

---

## 3. Pre-install checklist

- [ ] Magento store boots successfully (storefront and Admin login work).
- [ ] PHP meets both the selected module version and Magento patch requirements.
- [ ] Database version matches the Magento patch.
- [ ] You can run `php bin/magento --version`.
- [ ] Deployment mode is known (`developer` or `production`).
- [ ] Back up the database, code, `composer.lock`, configuration and media before an upgrade. Test recovery on staging.
- [ ] Record the existing store scopes, post counts and a few post URLs and product links for comparison after upgrading.

```bash
php -v
php bin/magento --version
php bin/magento deploy:mode:show
```

---

## 4. Installation methods

Choose **one** method.

### Method A — Copy into `app/code` (typical for this repository)

For a fresh installation, set `MAGENTO_ROOT` to the absolute path of the existing Magento root. From the selected repository checkout, record its revision and copy the module. For upgrades, replace the existing module directory as part of your deployment so that removed files do not remain.

```bash
git rev-parse HEAD
mkdir -p "${MAGENTO_ROOT:?Set the Magento root}/app/code/ThirdParty/BlogArticle"
cp -R app/code/ThirdParty/BlogArticle/. "$MAGENTO_ROOT/app/code/ThirdParty/BlogArticle/"
```

Expected path after copy:

```text
$MAGENTO_ROOT/app/code/ThirdParty/BlogArticle/
  registration.php
  etc/module.xml
  etc/db_schema.xml
  ...
```

### Method B — Composer via GitHub VCS

From the Magento root, add the source repository once. This example pins the published version for PHP ≥ 8.4.

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/forma-editorial/magento-editorial-studio
composer require thirdparty/module-blog-article:2.35.0
composer show thirdparty/module-blog-article
```

For the 2.36.0 candidate on staging, replace `:2.35.0` with `:dev-develop`. Check the resolved version and review changes to `composer.lock` on staging. Retain the tested lockfile for subsequent builds. See [Composer setup](PACKAGIST.md) for revision and path details.

### Method C — Manual ZIP package

To build 2.36.0 outside Magento, use a clean checkout of `develop`. Use PHP CLI with SimpleXML and ZIP enabled. Run the following in a new working directory.

```bash
git clone --branch develop --single-branch https://github.com/forma-editorial/magento-editorial-studio.git
cd magento-editorial-studio
git rev-parse HEAD
php scripts/package_module.php
php scripts/package_module.php --module-root
```

Choose **one** locally built ZIP from `dist/`. For the published [v2.35.0 release](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0), download the matching 2.35.0 archive and verify it against `SHA256SUMS`. **Extract outside the Magento root** to protect the store’s `composer.json` and other files.

| Archive built from develop | What to install |
|---|---|
| `thirdparty-blog-article-2.36.0.zip` | Copy only the `app/code/ThirdParty/BlogArticle/` subtree as in Method A. |
| `thirdparty-blog-article-module-2.36.0.zip` | Copy the extracted contents directly into `$MAGENTO_ROOT/app/code/ThirdParty/BlogArticle/`. This archive has `registration.php` at its root. |

Check that `$MAGENTO_ROOT/app/code/ThirdParty/BlogArticle/registration.php` exists before continuing. See the [Marketplace preparation guide](MARKETPLACE.md) for distribution checks.

---

## 5. Enable and upgrade

Run these commands from **`$MAGENTO_ROOT`** as the Magento file owner. Run `setup:upgrade` to apply schema and data patches, including tables for Studio state, revisions, reusable patterns, daily search counts, digest subscriptions and request limits. Follow the host's maintenance and deployment procedure.

```bash
cd "$MAGENTO_ROOT"

# Register / enable the module
php bin/magento module:enable ThirdParty_BlogArticle

# Apply pending schema changes and data patches
php bin/magento setup:upgrade

# Confirm schema status and refresh Magento caches
php bin/magento setup:db:status
php bin/magento cache:clean
```

### Production mode extra steps

If `deploy:mode:show` reports `production`:

```bash
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US ko_KR
php bin/magento cache:clean
```

Replace the example locales with those enabled on the target store. Stop and inspect any failures before switching traffic.

### Verify module registration

```bash
php bin/magento module:status ThirdParty_BlogArticle
# Expected: Module is enabled

php bin/magento list blogarticle
php bin/magento setup:db:status
```

### Verify database table

Use a read-only database connection. Adjust the table names for your Magento table prefix.

```sql
SHOW TABLES LIKE 'thirdparty_blogarticle_post';
DESCRIBE thirdparty_blogarticle_post;
SHOW TABLES LIKE 'thirdparty_blogarticle_analytics';
```

Expected columns:

| Column | Purpose |
|---|---|
| `post_id` | Primary key (auto increment) |
| `title` | Post title (required) |
| `url_key` | Unique slug for detail URL |
| `content` | Post body (required; may contain HTML) |
| `is_active` | 1 = enabled on storefront, 0 = hidden |
| `creation_time` | Created timestamp (default: current time) |
| `update_time` | Updated timestamp |

---

## 6. Sample data

Since 2.34.0 the first application of `AddSampleBlogPosts` inserts two **disabled** posts when the post table is empty. A populated table is left alone. Magento records successful data patches, so rerunning `setup:upgrade` on a store that already applied this patch does not create new examples or change their publishing status.

The earlier `v2.33.0` tag inserts enabled examples in an empty table. Check **Content → Blog Posts** after upgrading and review any public sample content before launch.

For a staging check, use **Add New Post** and save a draft with a unique URL key. Record the selected store view and leave the publication time blank or in the past. Keep test content off the production storefront. See the [User Guide](USER_GUIDE.md) for editing and the [migration guide](MIGRATION.md) for CSV workflows.

---

## 7. Post-install verification

### 7.1 Storefront

1. Before publishing, verify a guest cannot open the draft URL. An empty list is expected on a fresh installation.
2. Publish the staging post from section 6. Open `/blog/`, search for its title, and follow the post link to `/blog/{url_key}` in the selected store view.
3. If the post has an exclusive store scope, verify it stays hidden in other views. Check selected product links and images. On upgrades, compare the original post URLs, counts and relationships against the pre-upgrade inventory.
4. Check the public REST list at `/rest/V1/blogarticle/posts` and send the following query to `/graphql` for the same store.

```graphql
{ blogPosts(pageSize: 5) { total_count items { title url_key } } }
```

### 7.2 Admin

1. Open **Content → Blog Posts** and save a change to the staging post. Reload it and confirm its store scope, SKU links and publication state.
2. Review **Stores → Configuration → Third Party → Blog Article** at the relevant scope. Recheck the storefront as a guest with normal caches enabled.
3. Disable the temporary staging post and verify it disappears from the public list and detail route.

### 7.3 ACL (restricted Admin roles)

Open **System → Permissions → User Roles → [Role] → Role Resources** and grant only the access a role needs. Save, sign in again and verify access with that role.

| Task | Required permissions |
|---|---|
| Edit posts | **Blog Posts** (`ThirdParty_BlogArticle::posts`). Product search also requires catalog product access. |
| Review catalog warnings | **Blog Content Health** (`ThirdParty_BlogArticle::health`) and catalog product access |
| Propose revisions | **Edit Blog Revisions** (`ThirdParty_BlogArticle::revisions`) and catalog product access |
| Approve or schedule revisions | Revision permissions plus **Approve Blog Revisions** (`ThirdParty_BlogArticle::approve_revisions`) |
| Manage patterns | **Manage Studio Pattern Library** (`ThirdParty_BlogArticle::patterns`). Batch proposals also require Blog Posts, Edit Blog Revisions and catalog product access. |
| View interaction counts | **Blog Commerce Analytics** (`ThirdParty_BlogArticle::analytics`) |
| Request editorial suggestions | **Use Blog Editorial Assistant** (`ThirdParty_BlogArticle::assistant`), Blog Posts and catalog product access |

---

## 8. Uninstall / rollback

Before disabling or removing the module, take a recoverable backup and review dependent extensions. The module ships declarative database schema. Changing module registration followed by `setup:upgrade` may affect stored data. Test the full rollback on a staging copy and account for any orders placed since the backup.

Use the previous tested code revision or Composer lockfile and matching database and media recovery plan. Review any [migration redirects](MIGRATION.md) separately. Verify database status, compile dependencies, deploy store assets and repeat the guest and Admin checks before reopening traffic.

## 9. Troubleshooting

| Symptom | Likely cause | What to try |
|---|---|---|
| `Module "ThirdParty_BlogArticle" cannot be found` | Wrong path or missing `registration.php` | Confirm `app/code/ThirdParty/BlogArticle/registration.php` exists; re-run `module:enable` |
| Menu **Blog Posts** missing | Module disabled or ACL denied | `module:status`; grant `ThirdParty_BlogArticle::posts` |
| Storefront 404 on `/blog` | Cache / not enabled / wrong base URL | `cache:flush`; confirm module enabled; try `/blog/index/index` |
| Empty storefront list | Disabled drafts, future publish date, empty table or store scope | Check publication status, time and store view in **Content → Blog Posts**. See [sample data](#6-sample-data). |
| Admin form 404 on new/edit | Cache / generated code stale | `cache:flush`; production: `setup:di:compile` |
| Table does not exist | `setup:upgrade` not run | Re-run `setup:upgrade`; check DB user privileges |
| Production white screen after deploy | DI / static content stale | `setup:di:compile`, `setup:static-content:deploy`, `cache:flush` |
| Class not found | Autoload not refreshed | `composer dump-autoload` (Composer install) or clear generated code |
| Permission errors writing `generated/` or `var/` | Wrong file owner | Fix ownership to Magento runtime user |

Useful diagnostics:

```bash
php bin/magento module:status ThirdParty_BlogArticle
php bin/magento cache:status
php bin/magento setup:db:status
tail -n 100 var/log/system.log
tail -n 100 var/log/exception.log
```

---

## 10. Related documents

| Document | Purpose |
|---|---|
| [USER_GUIDE.md](./USER_GUIDE.md) | Admin editing and storefront features |
| [PACKAGIST.md](./PACKAGIST.md) | Choosing a Composer version and checking installation paths |
| [MIGRATION.md](./MIGRATION.md) | CSV imports, exports and URL redirects |
| [DEPENDENCIES_AND_SBOM.md](./DEPENDENCIES_AND_SBOM.md) | Dependency inventory, MySQL/PHP matrix, SBOM notes |
| [RELEASE_NOTES.md](./RELEASE_NOTES.md) | Version history |
| [README.md](../README.md) | Project overview, packaging, CI |

---

## 11. License note

The Magento Blog Article Module is licensed under [GPL-2.0-only](../LICENSE), as declared in [composer.json](../composer.json).
