# Dependencies & SBOM-oriented inventory

**Forma Editorial Studio for Magento 2** 2.36.0 (unreleased) (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`) runs inside Magento Open Source or Adobe Commerce 2.4.8+ (2.4.x) with PHP ≥ 8.3 and `magento/framework` ^103.0.8.

This inventory describes runtime services and development dependencies. Generate a formal SBOM from your Magento root if compliance tooling requires it (see [§6](#6-generating-a-machine-readable-sbom)).

---

## 1. Summary for installers

| Layer | What you need |
|---|---|
| Application host | Magento Open Source or Adobe Commerce **2.4.8+ within 2.4.x** |
| Language runtime | **PHP ≥ 8.3**. Choose a version that [Adobe supports for your exact Magento patch](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements). The [published release](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) requires PHP ≥ 8.4. |
| Database | A MySQL or MariaDB version supported by the host Magento patch |
| Search / cache | Elasticsearch/OpenSearch + Redis as required by **Magento**, not by this module |
| Host libraries | Magento modules, PSR logging and Symfony Console. The module-root ZIP declares the dependencies. |

This module’s production footprint is essentially:

```text
Your Magento 2.4.x stack
  └── ThirdParty_BlogArticle (this code)
        └── magento/framework (^103.0.8)  [provided by Magento]
```

---

## 2. Compatibility and verification

Check [Adobe’s system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements) for the exact Magento patch and confirm the deployment on staging.

| Scope | Environment |
|---|---|
| Module metadata | PHP ≥ 8.3 is required by Composer. The repository records the host framework in `suggest` and `extra.magento`. The module-root ZIP explicitly requires Magento dependencies. |
| Repository tests | PHP 8.3 or later, PHPUnit 10 and Node.js |
| [Docker integration tests](https://github.com/forma-editorial/magento-editorial-studio/tree/develop/tests/magento) | Targets include Magento Open Source 2.4.8-p5 with PHP 8.3 or 8.4 and Magento Open Source 2.4.9 with PHP 8.5 |

Check the test results for the source commit you built. Test Adobe Commerce, other patch levels, custom themes and third-party checkout flows on the target stack.

---

## 3. Software bill of materials (logical)

### 3.1 Runtime (production) — direct

| Component | Version / constraint | Supplier | License (as packaged) | Required |
|---|---|---|---|---|
| `ThirdParty_BlogArticle` source | 2.36.0 | This repository | GPL-2.0-only | Yes |
| PHP | ≥ 8.3 | php.net / distro | PHP License | Yes |
| `magento/framework` | ^103.0.8 | Adobe / Magento | OSL-3.0 / AFL-3.0 (Magento components) | Yes (peer via Magento) |

The [module-root package builder](../scripts/package_module.php) declares the Magento component versions, `psr/log` (`^2 || ^3`) and `symfony/console` (`^6.4 || ^7.4`). Inspect the ZIP’s `composer.json` for exact constraints and the store’s lockfile for the installed versions.

**Important:** `composer.lock` in this repository lists **zero** production packages (`"packages": []`).  
`magento/framework` is expected to be satisfied by the **host Magento installation**, not by installing this repo alone on a blank machine.

### 3.2 Runtime (production) — transitive / host platform

The host provides the following services and modules. Check the module-root Composer manifest for explicit dependencies.

| Component | Role relative to this module |
|---|---|
| Magento application (OS/Commerce) | Hosts controllers, layout, blocks, ACL, setup |
| MySQL / MariaDB | Stores articles, terms, links, comments and aggregate counters |
| Catalog, inventory, checkout and cookies | Supply product availability, cart operations and consent checks |
| URL rewrites | Store redirects created by the explicit migration command |
| Web server (Nginx/Apache) | Serves storefront & Admin |
| Magento DB adapter (`pdo_mysql`) | Table create & collection load |
| Magento Adminhtml / Backend | Admin menu, ACL, backend controllers |

### 3.3 Development / CI only (`require-dev`)

Locked versions from this repository’s `composer.lock` (dev tree). **Do not deploy `vendor/` from this repo into Magento production** for module runtime—these are for repository unit tests only.

| Package | Locked version | Purpose |
|---|---|---|
| `phpunit/phpunit` | 10.5.64 | Test runner |
| `phpunit/php-code-coverage` | 10.1.16 | Coverage |
| `phpunit/php-file-iterator` | 4.1.0 | PHPUnit support |
| `phpunit/php-invoker` | 4.0.0 | PHPUnit support |
| `phpunit/php-text-template` | 3.0.1 | PHPUnit support |
| `phpunit/php-timer` | 6.0.0 | PHPUnit support |
| `myclabs/deep-copy` | 1.13.4 | Test helper |
| `nikic/php-parser` | 5.8.0 | Parser (coverage ecosystem) |
| `phar-io/manifest` | 2.0.4 | PHAR metadata |
| `phar-io/version` | 3.2.1 | Version parsing |
| `sebastian/cli-parser` | 2.0.1 | PHPUnit ecosystem |
| `sebastian/code-unit` | 2.0.0 | PHPUnit ecosystem |
| `sebastian/code-unit-reverse-lookup` | 3.0.0 | PHPUnit ecosystem |
| `sebastian/comparator` | 5.0.5 | PHPUnit ecosystem |
| `sebastian/complexity` | 3.2.0 | PHPUnit ecosystem |
| `sebastian/diff` | 5.1.1 | PHPUnit ecosystem |
| `sebastian/environment` | 6.1.0 | PHPUnit ecosystem |
| `sebastian/exporter` | 5.1.4 | PHPUnit ecosystem |
| `theseer/tokenizer` | 1.3.1 | Coverage |
| Other `sebastian/*` packages | See `composer.lock` | PHPUnit ecosystem |

Declared in `composer.json`:

```json
"require-dev": {
  "phpunit/phpunit": "^10"
}
```

### 3.4 Database schema artifact (data plane)

Run `setup:upgrade` to apply the module's declarative schema and patches. Each module table uses the prefix `thirdparty_blogarticle_` after any Magento table prefix.

| Table suffix | Contents |
|---|---|
| `post`, `category`, `tag` | Articles, metadata and taxonomy |
| `post_tag`, `post_product` | Article relationships |
| `comment` | Comment author, optional email, text, reply relationship and approval |
| `analytics` | Impressions, clicks, cart additions and assisted orders by UTC day, store, post and product |
| `studio_state`, `pattern` | Per-post Studio state and reusable store-view patterns |
| `revision` | Proposed edits, scheduling information and article snapshots |
| `search_daily` | Consented daily counts by native catalog search query ID |
| `digest`, `digest_limit` | Store and topic consent, encrypted recipient addresses, delivery status and short-lived request limits |

---

## 4. Network & external services

| Destination | Used by module at runtime? |
|---|---|
| [AI providers](AI_STUDIO.md) | Disabled by default. Confirmed requests send selected content and context to the configured OpenAI, Anthropic, Gemini or OpenAI-Compatible endpoint. |
| [MCP](MCP_INTEGRATION.md) | Inbound HTTP and outbound connections to external tools are disabled by default. |
| [Weekly digest](DIGEST.md) | Disabled by default. Magento mail handles email confirmation and delivery. |
| Google reCAPTCHA | Optional. When enabled, the comment form uses Google resources and the server verifies tokens with Google. |
| External images | Browsers may fetch media from configured hosts or URLs in articles. |
| [Commerce analytics](ANALYTICS.md) | Disabled by default. Consented events use the store's own endpoint. Optional data layer events can be forwarded by merchant-configured tags. |
| [AI discovery](AI_DISCOVERY.md) | Store-hosted public endpoints and browser tools are enabled by default for eligible posts. These features do not call an AI provider. |
| License servers | No |
| Composer / Packagist | Install-time only (if using Composer) |

---

## 5. Security & compliance notes for operators

| Topic | Note |
|---|---|
| Public access | Storefront search, articles, discovery endpoints, REST and GraphQL expose public content. Review store-level discovery and robots settings. |
| Editor access | The storefront filters article HTML and image attributes. Limit Admin access and external editorial requests to authorized staff. |
| Secrets | Exclude credentials and private digest links from logs and exports. |
| License | Root `LICENSE` = GPL-2.0; `composer.json` = `GPL-2.0-only` (aligned from 1.1.0) |
| Personal data | Comments include a name and may contain an email address. Digest subscriptions store encrypted email addresses and consent records. Review retention, analytics consent and content selected for external requests. |

---

## 6. Generating a machine-readable SBOM

### 6.1 For this repository only (dev dependencies)

From the **module repository** root (after `composer install`):

```bash
composer show -t
composer licenses
```

Optional (if you install CycloneDX tooling in your environment):

```bash
# Example — requires a CycloneDX Composer plugin in that environment
composer CycloneDX:make-sbom
```

### 6.2 For a real store (recommended for compliance)

Generate SBOM from the **Magento root** that includes this module, so Magento + all modules are included:

```bash
cd "$MAGENTO_ROOT"
composer show
composer licenses
# Plus your org’s preferred SBOM scanner (Syft, Trivy, CycloneDX, etc.)
```

That inventory is what production actually runs.

---

## 7. CI environment (reference)

GitHub Actions workflow (`.github/workflows/ci.yml`) currently:

| Item | Value |
|---|---|
| Runner | `ubuntu-latest` |
| PHP | See the runtime settings in the [workflow](../.github/workflows/ci.yml). |
| Extensions (CI) | `mbstring`, `intl`, `dom` |
| Build | Composer install, PHPUnit, PHP and template syntax, JavaScript tests, preview build and ZIP checks |
| Integration | Docker Compose provisions the Magento environment in section 2, installs and compiles the module, runs the fixtures and removes test services. |
| Triggers | Pull requests, manual dispatch and pushes to `develop`, `master` or `main` |
| Server deployment | Optional SCP on a `main` push after the required checks pass, when deployment secrets are configured |

---

## 8. Packaging contents vs runtime

Run `php scripts/package_module.php` with SimpleXML and ZIP enabled. The shell wrapper `scripts/package_module.sh` invokes the same builder. The default archive includes the following files.

- `app/code/ThirdParty/BlogArticle`
- `composer.json`
- `README.md`
- `LICENSE`
- `docs/`
- `llms.txt`

Build from `develop` and record the source commit. The default archive is `thirdparty-blog-article-2.36.0.zip`. The `--module-root` option creates `thirdparty-blog-article-module-2.36.0.zip` with module files, a license and a Composer manifest at the archive root. The manifest lists explicit Magento dependencies and adjusts autoload paths for this layout. [Extract outside the store](INSTALLATION_GUIDE.md#method-c--manual-zip-package) to avoid overwriting Magento's root files.

See [Marketplace preparation](MARKETPLACE.md) for distribution checks. Both archives omit `vendor/`, `composer.lock` and Magento core. Install into an existing Magento environment.

---

## 9. Related documents

| Document | Purpose |
|---|---|
| [INSTALLATION_GUIDE.md](./INSTALLATION_GUIDE.md) | Install & verify on Magento |
| [USER_GUIDE.md](./USER_GUIDE.md) | Manage articles and storefront settings |
| [RELEASE_NOTES.md](./RELEASE_NOTES.md) | Changelog |
| [README.md](../README.md) | Project overview |
