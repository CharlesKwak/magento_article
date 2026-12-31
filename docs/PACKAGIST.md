# Composer installation and package publication

Install **Forma Editorial Studio for Magento 2** 2.36.0 (unreleased) (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`) into an existing Magento Open Source or Adobe Commerce 2.4.8+ installation in the 2.4.x line with PHP ≥ 8.3. Use `dev-develop` on staging or [build from source](INSTALLATION_GUIDE.md#method-c--manual-zip-package). This route works independently of public Packagist availability.

The host supplies `magento/framework` ^103.0.8. The module's [composer.json](../composer.json) records the framework expectation in `suggest` and `extra.magento` and requires PHP. The 2.36.0 module-root ZIP declares its Magento runtime dependencies directly. Confirm your exact Magento patch, PHP and database combination against [Adobe’s system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements).

## Which revision should I choose?

| Source | Composer constraint | Use |
|---|---|---|
| [v2.35.0](https://github.com/forma-editorial/magento-editorial-studio/releases/tag/v2.35.0) | `2.35.0` | Latest published release. Requires PHP ≥ 8.4. |
| [master](https://github.com/forma-editorial/magento-editorial-studio/tree/master) | `dev-master` | Inspect the repository's default branch. |
| [develop](https://github.com/forma-editorial/magento-editorial-studio/tree/develop) | `dev-develop` | Evaluate 2.36.0 on staging with PHP ≥ 8.3. |

Branches move independently of tags. Confirm the commit in the Magento project's `composer.lock` before deployment. See [Composer branch constraints](https://getcomposer.org/doc/articles/versions.md#branches).

## How do I reproduce the Phase 13 snapshot?

Use [`v2.36.0-alpha.1`](https://github.com/forma-editorial/magento-editorial-studio/tree/v2.36.0-alpha.1) as a **Git reference**. Clone into a new directory outside Magento, check out the tag and build with PHP CLI, SimpleXML and ZIP.

```bash
git clone https://github.com/forma-editorial/magento-editorial-studio.git forma-alpha
cd forma-alpha
git checkout --detach v2.36.0-alpha.1
git rev-parse HEAD
php scripts/package_module.php --module-root
```

The package builder requires a numeric version in both `composer.json` and `etc/module.xml`. This checkout produces `dist/thirdparty-blog-article-module-2.36.0.zip`. Keep the commit SHA with the file because other snapshots can share this name. Follow [Method C](INSTALLATION_GUIDE.md#method-c--manual-zip-package) on staging. The alpha tag names a source snapshot only. Use `dev-develop` with Composer to follow the development branch.

## How do I install from GitHub?

The example pins the published 2.35.0 release for PHP ≥ 8.4. To evaluate the development build, replace `:2.35.0` with `:dev-develop`. Run from the Magento root. Configure the [VCS repository](https://getcomposer.org/doc/05-repositories.md#vcs) once. If you installed a copy directly under `app/code`, plan a switch to a single installation method before enabling a Composer copy.

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/forma-editorial/magento-editorial-studio
composer require thirdparty/module-blog-article:2.35.0
composer show thirdparty/module-blog-article
composer check-platform-reqs
```

Verify the version and source reference on staging. Review and retain the tested lockfile, then use `composer install` to reproduce it.

The repository uses the `magento2-module` package type, PSR-4 mapping under `app/code/ThirdParty/BlogArticle/` and Composer file autoload for `registration.php`. Use `composer show --path thirdparty/module-blog-article` to locate the installed package.

## How do I verify an installation or upgrade?

Back up the target first. From the Magento root as the file owner, run the Magento upgrade even when the package version string is unchanged.

```bash
php bin/magento module:enable ThirdParty_BlogArticle
php bin/magento setup:upgrade
php bin/magento setup:db:status
php bin/magento module:status ThirdParty_BlogArticle
php bin/magento cache:clean
```

Finish [compilation, asset deployment and verification](INSTALLATION_GUIDE.md#5-enable-and-upgrade). A fresh installation with an empty table creates two disabled examples. An existing store that already applied the data patch keeps its current posts and publication states.

## How do I use a local checkout or ZIP?

For a local checkout, use a [Composer path repository](https://getcomposer.org/doc/05-repositories.md#path) pointing to the checkout root. The working tree controls the revision for a symlinked copy. Inspect the checked-out commit and the installed path before running the same upgrade steps.

For ZIP packaging, run the following from the module repository root with PHP CLI, SimpleXML and ZIP.

```bash
php scripts/package_module.php
php scripts/package_module.php --module-root
```

The default archive places the module under `app/code/ThirdParty/BlogArticle/`. Extract outside the store and copy only that subtree into Magento. The second archive places `registration.php` and a rewritten Composer autoload map at the ZIP root. Follow the [manual ZIP instructions](INSTALLATION_GUIDE.md#method-c--manual-zip-package) and record the source commit alongside each build.

## What should maintainers verify before publishing?

1. Match the version in Composer metadata, Magento module metadata, release notes, README and GEO documents.
2. Verify clean installation and upgrade from the prior tag on a disposable Magento instance. Record the exact environment and test results.
3. Create a new tag for each release and preserve all published tags.
4. Check package ownership and availability on [Packagist](https://packagist.org/). If publishing for the first time, submit the source repository and configure tag synchronization.
5. Verify package resolution in a clean Magento project without the VCS override before advertising public registry installation.
