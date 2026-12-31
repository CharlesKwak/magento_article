# Disposable Magento integration checks

Use Docker Compose to test Forma Editorial Studio for Magento 2 **2.36.0** (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`) in a fresh Magento Open Source store. The development build requires PHP ≥ 8.3 and `magento/framework` ^103.0.8. The [CI matrix](../../.github/workflows/ci.yml) targets these combinations.

| Magento Open Source | PHP | MariaDB |
|---|---|---|
| 2.4.8-p5 | 8.3 | 11.4 |
| 2.4.8-p5 | 8.4 | 11.4 |
| 2.4.9 | 8.5 | 11.8 |

Each job uses OpenSearch 3.1 and Varnish 7.7. Check the workflow results for the exact commit. Adobe Commerce and upgrades from an existing store require separate verification.

## Reproduce one matrix job

Run the Bash block from the repository root with Docker Compose available. Change the three version variables together for another row. The first run downloads images, Magento source and Composer dependencies. The test server listens inside the Compose network. No host ports or existing Magento files are required.

```bash
(
  set -euo pipefail
  export COMPOSE_FILE=tests/magento/compose.yaml
  export COMPOSE_PROJECT_NAME="forma-test-$$-$RANDOM"
  export BLOG_MAGENTO_VERSION=2.4.8-p5
  export BLOG_PHP_VERSION=8.4
  export BLOG_DB_VERSION=11.4
  export BLOG_INSTALL_METHOD=zip
  BLOG_VCL_PATH=$(mktemp)
  export BLOG_VCL_PATH
  cleanup() {
    docker compose --profile production down -v
    rm -f "$BLOG_VCL_PATH"
  }
  trap cleanup EXIT

  docker compose up -d --wait --wait-timeout 240
  docker compose exec -T shop bash /checks/run.sh
  docker compose exec -T shop bash /checks/production.sh
  docker compose exec -T -d shop php -d memory_limit=2G -d zlib.output_compression=0 -S 0.0.0.0:8080 -t pub /checks/router.php
  docker compose cp shop:/tmp/default.vcl "$BLOG_VCL_PATH"
  docker compose --profile production up -d --no-deps cache
  docker compose exec -T shop bash /checks/varnish.sh
)
```

The subshell creates a separate project and removes its containers, volumes and temporary VCL on exit. For a source-only check, set `BLOG_INSTALL_METHOD=source` before startup. This copies the module into `app/code` and skips the ZIP installation. Use a fresh project when changing methods.

## What does each stage verify?

1. [The installation script](run.sh) builds a clean store. In ZIP mode, [install-zip.sh](install-zip.sh) builds the module-root archive from the checkout, prints its SHA-256 digest, installs it through a Composer artifact repository and checks the installed registration file. Magento enables the module, runs `setup:upgrade` and compiles dependency injection.
2. The PHP fixtures start with catalog data. They exercise numeric SKU handling, store and website scope, disabled products, CSV and redirect rollback, content health, permissions, [revisions](../../docs/REVISIONS.md), [shopping](../../docs/SHOPPING.md), [patterns and search reports](../../docs/PATTERNS_AND_INSIGHTS.md) and [digest consent](../../docs/DIGEST.md). Loopback HTTP tests cover blog pages, discovery endpoints, a guest cart submission and opt-in catalog search.
3. [Production mode](production.sh) recompiles the module, deploys `en_US` and `ko_KR`, checks storefront and Admin JavaScript for both locales, reindexes and generates a Varnish 7 configuration. The isolated [router](router.php) serves the shop after the earlier loopback server exits.
4. [Varnish checks](varnish.sh) request the blog and article through the cache, require a cache hit on the second article request, exclude the disabled product and verify that a discovery preview request returns HTTP 404.

Checkout attribution uses unsaved orders and rolled-back counters. The email fixture uses a fake transport and the assistant uses a fake API transport. No payment, email, external AI call or remote analytics event is sent.

## Separate build checks

The PHP 8.4 build job runs PHPUnit, lints PHP and templates under `app`, `tests` and `scripts`, runs JavaScript tests, builds the preview and checks both archives with the PHP ZIP extension available. Run `bash scripts/check_magento_cs.sh` from the repository root with PHP 8.4 and Composer for the Magento coding standard check. It writes `dist/magento-coding-standard.json` and fails on errors or warnings of severity 10 or higher.
