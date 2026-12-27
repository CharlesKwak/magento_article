# Composer installation and package publication

Install **Magento Blog Article Module** (`thirdparty/module-blog-article`, `ThirdParty_BlogArticle`) into an existing Magento Open Source or Adobe Commerce 2.4.x installation with PHP ≥ 8.1. For unreleased features, select `dev-develop` through a GitHub VCS repository. This route works independently of public Packagist availability.

The package and module metadata currently say **2.33.0**. The host supplies `magento/framework` ^103.0. The module's [composer.json](../composer.json) records the framework expectation in `suggest` and `extra.magento` and requires PHP. Confirm your exact Magento patch, PHP and database combination against [Adobe’s system requirements](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements).

## Which revision should I choose?

| Source | Composer constraint | Use |
|---|---|---|
| [v2.33.0](https://github.com/CharlesKwak/magento_article/tree/v2.33.0) | `2.33.0` | Reproduce the earlier tagged release. |
| [master](https://github.com/CharlesKwak/magento_article/tree/master) | `dev-master` | Inspect the repository's default branch. |
| [develop](https://github.com/CharlesKwak/magento_article/tree/develop) | `dev-develop` | Evaluate unreleased changes on staging. |

Branches move independently of tags. Confirm the commit in the Magento project's `composer.lock` before deployment. See [Composer branch constraints](https://getcomposer.org/doc/articles/versions.md#branches).

## How do I install from GitHub?

Run from the Magento root. Configure the [VCS repository](https://getcomposer.org/doc/05-repositories.md#vcs) once. If you installed a copy directly under `app/code`, plan a switch to a single installation method before enabling a Composer copy.

```bash
cd "$MAGENTO_ROOT"
composer config repositories.blogarticle vcs https://github.com/CharlesKwak/magento_article
composer require thirdparty/module-blog-article:dev-develop
composer show thirdparty/module-blog-article
composer check-platform-reqs
```

For the earlier tagged release, replace the require line with `composer require thirdparty/module-blog-article:2.33.0`. For a previously installed branch, run `composer update thirdparty/module-blog-article` in the staging build. Review and retain the tested lockfile, then use `composer install` to reproduce it.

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

Finish [compilation, asset deployment and verification](INSTALLATION_GUIDE.md#5-enable-and-upgrade). A first development install with an empty table creates two disabled examples. An existing store that already applied the data patch keeps its current posts and publication states.

## How do I use a local checkout or ZIP?

For a local checkout, use a [Composer path repository](https://getcomposer.org/doc/05-repositories.md#path) pointing to the checkout root. The working tree controls the revision for a symlinked copy. Inspect the checked-out commit and the installed path before running the same upgrade steps.

For ZIP packaging, run the following from the module repository root.

```bash
./scripts/package_module.sh
./scripts/package_module.sh --module-root
```

The default archive places the module under `app/code/ThirdParty/BlogArticle/`. Copy only that subtree into Magento. The second archive places `registration.php` and a rewritten Composer autoload map at the ZIP root. Both filenames use the current package version, so record the source commit alongside each build.

## What should maintainers verify before publishing?

1. Match the version in Composer metadata, Magento module metadata, release notes, README and GEO documents.
2. Verify clean installation and upgrade from the prior tag on a disposable Magento instance. Record the exact environment and test results.
3. Use a new release tag for a new release. Preserve the existing `v2.33.0` tag.
4. Check package ownership and availability on [Packagist](https://packagist.org/). If publishing for the first time, submit the source repository and configure tag synchronization.
5. Verify package resolution in a clean Magento project without the VCS override before advertising public registry installation.
