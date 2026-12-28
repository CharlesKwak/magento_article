# Disposable Magento integration checks

Run this suite in Docker Compose from the repository root. It creates a private Magento Open Source 2.4.8 installation with PHP 8.4, MariaDB 11.4 and OpenSearch 3.1. The application and database contain disposable fixtures. No host ports or existing Magento files are required.

```bash
docker compose -p blogarticle-test -f tests/magento/compose.yaml up -d --wait --wait-timeout 240
docker compose -p blogarticle-test -f tests/magento/compose.yaml exec -T shop bash /checks/run.sh
docker compose -p blogarticle-test -f tests/magento/compose.yaml down -v
```

Use a fresh Compose project for each run. The final command removes its disposable containers and volumes. Run it after failures as well. The first run downloads the Magento source, locked Composer dependencies and container images.

The runner installs a clean store, copies the current module, enables it and runs setup upgrade and dependency injection compilation. PHP fixtures verify numeric SKU handling, website scope, disabled products, CSV round trips, redirect rollback, consent, event observers, aggregation, content health, Admin ACL and configuration. A loopback HTTP test checks blog pages, machine-readable routes and a guest cart submission. The guest test synchronizes the form key as the Magento page cache widget does.

The 2.35.0 integration suite for Forma Editorial Studio for Magento 2 (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`) also exercises [revision approval and restoration](../../docs/REVISIONS.md), [shopping comparisons and cart rules](../../docs/SHOPPING.md), [editorial patterns and search reporting](../../docs/PATTERNS_AND_INSIGHTS.md) and [topic subscriptions](../../docs/DIGEST.md). Run the catalog fixture first. The digest fixture renders the Magento email templates, captures requests in a fake transport and rolls back its data. It sends no email.

Checkout attribution uses unsaved order models and the real counter table in a rolled-back transaction. The assistant uses a fake API transport. No payment, external AI request or remote analytics event is sent. JavaScript behavior tests run separately under Node.
