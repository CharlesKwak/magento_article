#!/usr/bin/env bash
# Exercise the exact module ZIP with Magento's own project and component versions.
set -euo pipefail
test "${BLOG_INTEGRATION_FIXTURE:-}" = yes
test "$PWD" = /var/www/html
test ! -e app/code/ThirdParty/BlogArticle
stage=$(mktemp -d)
mkdir -p "$stage/app/code/ThirdParty/BlogArticle"
cp -R /fixture/. "$stage/"
cp -R /module/. "$stage/app/code/ThirdParty/BlogArticle/"
php "$stage/scripts/package_module.php" --module-root
version=$(php -r 'echo json_decode(file_get_contents($argv[1]))->version;' "$stage/composer.json")
sha256sum "$stage/dist/"*.zip
composer config --no-plugins repositories.blogarticle artifact "$stage/dist"
composer require --no-plugins --no-scripts --no-interaction --no-progress --update-no-dev \
    --prefer-dist "thirdparty/module-blog-article:$version"
composer show thirdparty/module-blog-article
test -f vendor/thirdparty/module-blog-article/registration.php
