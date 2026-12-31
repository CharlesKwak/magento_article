# Commerce Marketplace submission

Use the **module-root ZIP** for Forma Editorial Studio for Magento 2 version **2.36.0**. This development build installs as `thirdparty/module-blog-article` (`ThirdParty_BlogArticle`, GPL-2.0-only) into an existing Magento Open Source or Adobe Commerce 2.4.8+ store in the 2.4.x line. It requires PHP ≥ 8.3 and `magento/framework` ^103.0.8. Choose a PHP version supported by the exact host patch.

The [2.35.1 Marketplace candidate](https://github.com/forma-editorial/magento-editorial-studio/tree/944eecb2d7e1dc8a9169c85eb711e01e8ebd6211) uses the seller package name `forma-editorial/module-blog-article`. Both distributions register the same Magento module. Keep the original candidate archive separate from 2.36.0 development builds and install only one distribution per store.

## What should I test?

Use Composer to install the exact candidate in disposable Magento Open Source stores on 2.4.8-p5 with PHP 8.3 and 8.4 and on 2.4.9 with PHP 8.5. The [Docker instructions](../tests/magento/README.md) reproduce the checks. They cover database setup, Admin and storefront behavior, guest cart actions, production compilation, English and Korean static deployment, reindexing and Varnish 7.7 cache hits. Tests use a fake mail transport and offline editorial requests.

Review the [CI run for the exact commit](https://github.com/forma-editorial/magento-editorial-studio/actions/workflows/ci.yml?query=branch%3Adevelop) and verify any additional editions separately. Adobe Commerce, live AI providers and real mail delivery need separate checks. The seller portal records the actual submission and review status.

## Which archive should I upload?

1. Confirm the seller profile, existing products and [registered Vendor Name](https://developer.adobe.com/commerce/php/development/build/composer-integration). The Composer vendor is `thirdparty`. If the account differs, stop and resolve package identity and the upgrade path before submission.
2. From a clean checkout, run the following commands using PHP 8.4 with ZIP, DOM, SimpleXML and Composer. Supply the exact vendor copied from the seller profile. The guard checks the provided value locally and has no access to the portal.

```bash
composer install --no-interaction
DUMMY_DATA_FILE=tests/Data/dummy_posts.json vendor/bin/phpunit --configuration tests/phpunit.xml
bash scripts/check_magento_cs.sh
php scripts/package_module.php --module-root --marketplace-vendor="${MARKETPLACE_VENDOR:?Set the registered vendor}"
unzip -tq dist/thirdparty-blog-article-module-2.36.0.zip
sha256sum dist/thirdparty-blog-article-module-2.36.0.zip
```

3. Review the full coding standard report at `dist/magento-coding-standard.json`. The local check fails on PHPCS errors or severity 10 findings. Lower-severity warnings remain visible for review. Adobe runs its own [technical review](https://developer.adobe.com/commerce/marketplace/guides/sellers/technical-review-guidelines).
4. Match the SHA-256 with the ZIP installed by the Docker jobs using the same toolchain. Confirm that `composer.json`, `registration.php`, `etc/module.xml` and `LICENSE` are at the expected paths. The module-root manifest declares its [runtime dependencies](DEPENDENCIES_AND_SBOM.md). The separate archive containing `app/code` is for manual installation.

## What belongs in the seller portal?

- **Technical review** — Use the existing extension if present. Otherwise create a new extension. Enter the version, tested editions, license, [release notes](RELEASE_NOTES.md) and service disclosures. Attach the module-root ZIP and a current English PDF based on [installation](INSTALLATION_GUIDE.md) and the [user guide](USER_GUIDE.md). Follow [Adobe's technical submission steps](https://developer.adobe.com/commerce/marketplace/guides/sellers/submit-for-technical-review).
- **Marketing review** — Check availability of the proposed title **Shoppable Blog**. Explain how a reader can compare items, choose products and see each cart result. Include a concise description, feature list, category, seller support and privacy details, price and any extra charges. Disclose optional model providers, custom endpoints, reCAPTCHA and outbound MCP integrations. See [product descriptions](https://developer.adobe.com/commerce/marketplace/guides/sellers/product-descriptions) and [marketing submission](https://developer.adobe.com/commerce/marketplace/guides/sellers/submit-for-marketing-review).
- **Gallery** — Use an icon and 2–15 [product images](https://developer.adobe.com/commerce/marketplace/guides/sellers/image-tips) from a disposable store with sample data. Show desktop shopping, mobile comparison, cart feedback and the revision comparison component. Check each image for private data and confirm asset rights.
- **Publication** — Record the submission identifier, review decisions and final public URL. Verify a clean installation from the approved channel and search by title after publication.
