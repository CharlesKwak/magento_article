#!/usr/bin/env bash
# Run inside the disposable shop service only.
set -euo pipefail
test "${BLOG_INTEGRATION_FIXTURE:-}" = yes
test "$PWD" = /var/www/html
test -r /module/registration.php
if [[ ! -f app/bootstrap.php ]]; then
    git clone --depth 1 --branch "${BLOG_MAGENTO_VERSION:-2.4.8-p5}" https://github.com/magento/magento2.git .
fi
if [[ ! -f vendor/autoload.php ]]; then
    composer install --no-dev --no-scripts --no-plugins --prefer-dist --no-interaction --no-progress
fi
if [[ ! -f app/etc/env.php ]]; then
    php -d memory_limit=2G bin/magento setup:install \
        --base-url=http://shop:8080/ --backend-frontname=backend \
        --db-host=db --db-name=blogtest --db-user=blogtest --db-password=local-fixture \
        --search-engine=opensearch --opensearch-host=search --opensearch-port=9200 \
        --language=en_US --currency=USD --timezone=UTC --use-rewrites=1
fi
case "${BLOG_INSTALL_METHOD:-source}" in
    source)
        mkdir -p app/code/ThirdParty/BlogArticle
        cp -R /module/. app/code/ThirdParty/BlogArticle/
        ;;
    zip)
        bash /checks/install-zip.sh
        ;;
    *) echo 'Choose source or zip installation.' >&2; exit 1 ;;
esac
php bin/magento module:enable ThirdParty_BlogArticle
php -d memory_limit=2G bin/magento setup:upgrade
php bin/magento module:status ThirdParty_BlogArticle
php -d memory_limit=3G bin/magento setup:di:compile
for check in catalog comment-privacy migration analytics smoke revisions shopping digest editorial search; do
    php -d memory_limit=2G "/checks/$check.php"
done
php bin/magento cache:clean full_page block_html
php -d memory_limit=2G -S 127.0.0.1:8080 -t pub pub/index.php >/tmp/blog-http.log 2>&1 &
server=$!
trap 'kill "$server" 2>/dev/null || true' EXIT
for attempt in {1..30}; do
    if curl -sS -H 'Host: shop:8080' http://127.0.0.1:8080/blog/ -o /dev/null 2>/dev/null; then break; fi
    sleep 1
done
kill -0 "$server"
php /checks/http.php
# Reuse the native query registered in the first request. Restore defaults for repeat runs.
reset_search() {
    kill "$server" 2>/dev/null || true
    php bin/magento config:set blogarticle/discovery_search/enabled 0
    php bin/magento config:set blogarticle/analytics/enabled 0
    php bin/magento cache:clean config layout full_page block_html
}
trap reset_search EXIT
php bin/magento config:set blogarticle/discovery_search/enabled 1
php bin/magento config:set blogarticle/analytics/enabled 1
php bin/magento cache:clean config layout full_page block_html
php /checks/http.php --guide-search
