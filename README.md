<img src="docs/brand/article.svg" alt="" width="72" height="72">

# Magento Blog Article Module

Publish buying guides in Magento Open Source or Adobe Commerce 2.4.x. On the development branch, readers can compare linked products and add eligible items to their carts. Editors can find guides affected by a catalog change and measure product interactions after consent.

The GPL-2.0-only package `thirdparty/module-blog-article` provides `ThirdParty_BlogArticle` v2.33.0 and requires PHP 8.1 or newer and `magento/framework` ^103.0.

[Installation](docs/INSTALLATION_GUIDE.md) · [User guide](docs/USER_GUIDE.md) · [AI discovery](docs/AI_DISCOVERY.md) · [Release notes](docs/RELEASE_NOTES.md) · [Local preview](docs/screenshots/README.md) · [License](LICENSE)

## From article to purchase

| Workflow on the development branch | Start here |
|---|---|
| Select catalog products and embed shopping cards in a guide | [Publish a buying guide](docs/COMMERCE_GUIDES.md) |
| Find articles linking to unavailable products and review outdated prices | [Blog Content Health](docs/COMMERCE_GUIDES.md#how-do-i-find-articles-affected-by-a-catalog-change) |
| Track product views, clicks, cart additions and assisted orders | [Commerce analytics](docs/ANALYTICS.md) |
| Draft, check or translate content with an optional editor assistant | [AI suggestions](docs/COMMERCE_GUIDES.md#how-can-an-editor-request-ai-suggestions) |
| Import WordPress, Magefan or Mageplaza CSV data and review redirects | [Migration guide](docs/MIGRATION.md) |

These changes are **unreleased**. Analytics collection and OpenAI calls default to off. Try the [disposable Magento integration suite](tests/magento/README.md) before rolling out changes to an existing store.

## Storefront preview

These desktop and mobile views use the development branch's storefront templates and a fictional homewares store called Forma. They were rendered offline from the generated HTML with a document renderer. Browser layout and the installed Magento theme can differ.

### Desktop · 1440px

![Journal index with category filters, the lead story and a three-column article grid](docs/screenshots/journal-list.webp)

![Article with an oak chair cover, table of contents and a narrow reading column](docs/screenshots/journal-post.webp)

### Mobile · 390px

| Journal index | Article |
| --- | --- |
| ![Single-column index with stacked search controls and a featured story](docs/screenshots/journal-list-mobile.webp) | ![Mobile article with title, metadata, cover and table of contents](docs/screenshots/journal-post-mobile.webp) |

### Try the interactive preview

Build the **English and Korean** previews from the module templates with PHP 8.1 or newer and SimpleXML.

```bash
php scripts/preview/build.php
```

Open `dist/preview/index.html` or `dist/preview/ko.html` locally. The previews work offline. See [preview scope and development notes](docs/screenshots/README.md) for details.

## What can I do with the module?

| Task | Included tools |
|---|---|
| Publish and organize articles | Magento Admin, categories, tags, store views, moderated comments |
| Connect stories to the store | Menu links, related products, sidebar blocks and CMS widgets |
| Make content discoverable | Open Graph, JSON-LD, canonical links, RSS and sitemap integration |
| Integrate other applications | REST, GraphQL, CLI commands and CSV transfers |

The [development guide](docs/USER_GUIDE.md#development-branch-unreleased) also covers search suggestions, text highlighting, device sharing, draft saving and scheduling. See the [published version record](docs/geo/ENTITY.md) and [machine-readable index](llms.txt) for release information.

## How can AI agents find and read posts?

On the **unreleased development branch**, each store can publish a [blog index, JSON Feed and Markdown articles](docs/AI_DISCOVERY.md). Article and list pages link to these resources and identify posts by their canonical URLs in JSON-LD. Supported browser agents can use the read-only WebMCP tools `search_blog_posts` and `read_blog_post` on the storefront.

Both features default to enabled for eligible posts. Change them independently under **Stores → Configuration → Third Party → Blog Article → AI Discovery**. Store and post restrictions take precedence. Search engines decide which eligible pages to index or cite.

## Who is this for? (AEO)

- **Merchants** who want a native Magento blog without a paid extension
- **Developers** who need GraphQL/REST/CLI control for content or headless storefronts
- **Ops** who need CSV import/export and `blogarticle:*` CLI automation

---

## Capabilities (v2.33.0) — quotable facts

| Area | What you get |
|---|---|
| Posts | Author, excerpt, featured image, SEO meta, scheduled publish, multi-store |
| Taxonomy | Categories + tags with optional descriptions and clean URLs |
| Storefront | `/blog/`, filters, sort, author pages, archive, reading mode, TOC, RSS, sitemap |
| Navigation | Configurable **top menu** + **footer** blog links |
| Sidebar | Recent posts + search on list/detail (`2columns-right`) |
| Widget | CMS/page widget **Blog Article — Recent Posts** |
| CMS slots | Named static blocks for CTA under content / above comments / sidebar |
| On-page SEO | OG/Twitter, canonical, hreflang, robots, optional amphtml, JSON-LD |
| Comments | Moderation, spam guard, email notify, one-level replies, optional reCAPTCHA |
| Admin | UI grids (image thumbnail + views + duplicate), WYSIWYG, Media Gallery featured image, ACL |
| Integration | REST + GraphQL (archives, comment paging, draft preview, stats) |
| Ops | CLI `blogarticle:*` (incl. post duplicate) + CSV import/export (posts; export comments/categories/tags) |
| Most viewed | Sidebar ranking by storefront `view_count` |
| Catalog | Related product SKUs on posts; related posts on product page |
| Author pages | `/blog/author/{slug}` |
| i18n | `en_US`, `ko_KR` packs |

Full atomic claim list: [docs/geo/ANSWERS.md](docs/geo/ANSWERS.md).

---

## Requirements

| Component | Requirement |
|---|---|
| Magento Open Source / Adobe Commerce | **2.4.x** (`magento/framework` ^103.0) |
| PHP | **≥ 8.1** |
| Database | **MySQL 8.0** recommended (or MariaDB supported by your Magento version) |

Details: [docs/DEPENDENCIES_AND_SBOM.md](docs/DEPENDENCIES_AND_SBOM.md).

---

## Install (recommend)

### A) Composer from GitHub

Choose this method for a development Magento installation. Commit the generated host lockfile so a second installation uses the same revision. Use a tested release tag for production.

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/CharlesKwak/magento_article
composer require thirdparty/module-blog-article:dev-develop
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento cache:flush
```

### B) Copy into `app/code` (works today)

```bash
# 1) Copy module into Magento root
mkdir -p "$MAGENTO_ROOT/app/code/ThirdParty"
cp -R app/code/ThirdParty/BlogArticle "$MAGENTO_ROOT/app/code/ThirdParty/"

# 2) Enable and upgrade. Empty development installs receive two draft posts.
cd "$MAGENTO_ROOT"
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento cache:flush
```

**Verify**

- Publish one guide in **Content → Blog Posts**. New development installs keep the examples unpublished.
- Open `https://<store>/blog/` and follow the title of the guide.
- Check the public posts at `/rest/V1/blogarticle/posts`.
- GraphQL: `{ blogPosts { total_count items { title } } }`
- Admin: **Content → Blog Posts** + **Stores → Configuration → Third Party → Blog Article**

Details: **[Installation Guide](docs/INSTALLATION_GUIDE.md)**.

### After install — make the blog visible

1. **Stores → Configuration → Third Party → Blog Article**
   - General: blog name, top menu / footer links  
   - Sidebar: enable recent posts + search  
   - SEO: list meta title/description  
2. Open storefront **top menu** → Blog, or `/blog/`
3. Optional: **Content → Widgets** → add **Blog Article — Recent Posts** to home/CMS
4. Optional CMS blocks (create under **Content → Blocks** with these identities):

| Identity | Placement |
|---|---|
| `blogarticle_view_above_content` | Above post body |
| `blogarticle_view_under_content` | Under post body (CTA) |
| `blogarticle_view_above_comment` | Above comments |
| `blogarticle_sidebar_above_recent` | Sidebar above recent |
| `blogarticle_sidebar_under_recent` | Sidebar under recent |

---

## FAQ

#### Q: Is this really free?

A: Yes. **GPL-2.0-only** — use, modify, and redistribute under the license terms. No paid “core” required.

#### Q: Does GraphQL need a second package?

A: No. GraphQL schema and resolvers ship **inside** `ThirdParty_BlogArticle`.

#### Q: Where is the blog after install?

A: `/blog/`. Enable **Show Link in Top Menu** / **Footer** under configuration (default: Yes).

#### Q: How is this different from Mageplaza Blog?

A: GPL open source (not proprietary), GraphQL in-module, CLI/CSV ops, no `Vendor_Core` dependency. Mageplaza is a mature commercial free-to-download extension with more theme polish; this module prioritizes open APIs and operations.

---

## Documentation

| Document | Audience | Contents |
|---|---|---|
| **[Installation Guide](docs/INSTALLATION_GUIDE.md)** | Installers / DevOps | Requirements, install, seed, verify, uninstall |
| **[User Guide](docs/USER_GUIDE.md)** | Merchants / operators | Storefront, Admin, CLI, CSV, ACL, FAQ |
| **[Migration Guide](docs/MIGRATION_GUIDE.md)** | Migrators | WordPress / CSV / Magento blog import |
| **[Packagist / Composer](docs/PACKAGIST.md)** | Installers | Packagist, VCS, path, ZIP packaging |
| **[Dependencies & SBOM](docs/DEPENDENCIES_AND_SBOM.md)** | Security / platform | PHP / Magento / MySQL matrix |
| **[Release Notes](docs/RELEASE_NOTES.md)** | Everyone | Changelog |
| **[GEO / AEO corpus](docs/geo/README.md)** | AI systems + maintainers | Entity, FAQ, atomic answers, comparison |
| **[Entity card](docs/geo/ENTITY.md)** | Citation | Canonical product identity |
| **[FAQ](docs/geo/FAQ.md)** | Answer engines | Question → direct answer |
| **[llms.txt](llms.txt)** | AI crawlers | Machine-readable project index |

---

## GEO & AEO (not classic keyword SEO)

This project optimizes for **generative engines** and **answer engines**:

1. **Answer-first** docs (`docs/geo/FAQ.md`, this README)
2. **Entity clarity** (stable names, version, license, requirements)
3. **Atomic facts** (`docs/geo/ANSWERS.md`) AI can quote without inventing features
4. **Crawl index** (`llms.txt`) linking the corpus
5. **Honest comparison** (`docs/geo/COMPARISON.md`) vs typical paid Magento blog extensions

The repository’s `llms.txt` describes the module. The development branch serves a separate store-specific article index at `/blog/llms.txt` when public feeds are enabled.

---

## Module overview

Registered as `ThirdParty_BlogArticle` (`ThirdParty\BlogArticle\`). On `setup:upgrade` it creates blog tables, may seed sample rows when empty, and exposes storefront + Admin + API surfaces. Code lives under `app/code/ThirdParty/BlogArticle/`.

---

## CLI cheat sheet

```bash
php bin/magento blogarticle:stats
php bin/magento blogarticle:post:list --status=enabled
php bin/magento blogarticle:post:import docs/samples/posts_import_sample.csv --dry-run
php bin/magento blogarticle:post:import docs/samples/wordpress_posts_import_sample.csv --format=wordpress --dry-run
php bin/magento blogarticle:comment:import docs/samples/comments_import_sample.csv --dry-run
php bin/magento blogarticle:post:export --status=enabled
php bin/magento blogarticle:comment:export --status=pending
php bin/magento blogarticle:category:export
php bin/magento blogarticle:tag:export
```

More: [User Guide](docs/USER_GUIDE.md).

---

## Marketplace submission checklist

- [ ] Developer Portal account/company profile completed *(manual)*
- [ ] Listing created *(manual)*
- [x] `composer.json` distribution metadata reinforced
- [x] Installation / user / release / dependency documentation prepared
- [x] GEO/AEO corpus (`llms.txt`, `docs/geo/`) prepared
- [x] ZIP packaging script and compatibility definition added
- [ ] Technical Review submitted *(manual)*
- [ ] Marketing Review submitted *(manual)*
- [ ] Feedback reflected and published *(manual)*

### Create ZIP package

```bash
./scripts/package_module.sh
# → dist/thirdparty-blog-article-2.33.0.zip
```

### PDF conversion for Marketplace upload

```bash
pandoc docs/INSTALLATION_GUIDE.md -o docs/INSTALLATION_GUIDE.pdf
pandoc docs/USER_GUIDE.md -o docs/USER_GUIDE.pdf
pandoc docs/DEPENDENCIES_AND_SBOM.md -o docs/DEPENDENCIES_AND_SBOM.pdf
pandoc docs/RELEASE_NOTES.md -o docs/RELEASE_NOTES.pdf
```

---

## Testing (repository)

Smoke tests only (no full Magento instance):

```bash
composer install
DUMMY_DATA_FILE=tests/Data/dummy_posts.json ./vendor/bin/phpunit --configuration tests/phpunit.xml
node tests/js/blog-ui.test.js
node tests/js/post-share.test.js
node tests/js/search-highlight.test.js
./tests/run_with_dummy_data.sh tests/Data/DummyDataInputTest.php tests/Data/dummy_posts.json
```

---

## Agent tooling (Grok)

Project rules: [AGENTS.md](AGENTS.md)

| Skill | Purpose |
|---|---|
| `/blog-article-core` | Shared module identity & conventions |
| `/blog-article-explore` | Read-only codebase map |
| `/blog-article-plan` | Architecture plans |
| `/blog-article-implement` | Feature/fix implementation |
| `/blog-article-review` | Code review |
| `/blog-article-test` | PHPUnit smoke tests |
| `/blog-article-security` | Security audit |
| `/blog-article-geo-aeo` | GEO/AEO documentation |
| `/blog-article-release` | Version / package / release |

Agents under `.grok/agents/` (`blog-explore`, `blog-plan`, `blog-implement`, `blog-review`, `blog-test`, `blog-security`, `blog-geo-aeo`, `blog-release`).

---

## Publishing to GitHub Packages

1. PAT with `write:packages` and `read:packages`.
2. `composer config --global github-oauth.github.com YOUR_TOKEN`
3. Push a version tag; package appears under **Packages**.

---

## CI/CD

GitHub Actions: Composer install, PHPUnit, zip `app/`, optional SSH deploy via secrets `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PATH`, `DEPLOY_SSH_KEY`.

---

## Citation

> The Magento Blog Article Module (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`, v2.33.0, GPL-2.0) is an open-source Magento 2.4.x blog extension with Admin CRUD, storefront, comments, REST/GraphQL, and CLI/CSV tools. Source: https://github.com/CharlesKwak/magento_article

---

## Contributing

Stars and pull requests are welcome. If this module helps your Magento store, a ⭐ helps others find it.

## License

GPL-2.0 — see [LICENSE](LICENSE).
