#!/usr/bin/env bash
# Production mode is confined to the disposable shop. Run after run.sh.
set -euo pipefail
test "${BLOG_INTEGRATION_FIXTURE:-}" = yes
test "$PWD" = /var/www/html
test -f app/etc/env.php
mage() { php -d memory_limit=3G bin/magento "$@"; }
mage deploy:mode:set production --skip-compilation
mage setup:di:compile
mage setup:static-content:deploy -f --jobs=2 en_US ko_KR
for locale in en_US ko_KR; do
    test -s "pub/static/frontend/Magento/luma/$locale/ThirdParty_BlogArticle/js/guide-shopping.js"
    test -s "pub/static/adminhtml/Magento/backend/$locale/ThirdParty_BlogArticle/js/studio/library.js"
done
mage indexer:reindex
mage config:set system/full_page_cache/caching_application 2
mage config:set dev/static/sign 0
# On 2.4.9 setup can write serializer options without an explicit cache backend.
# Declare the actual file backend so Magento's health_check.php can test both stores.
php -r '
    $file = "app/etc/env.php";
    $env = require $file;
    foreach ($env["cache"]["frontend"] ?? [] as $key => $cache) {
        if (isset($cache["backend_options"]) && !isset($cache["backend"])) {
            $env["cache"]["frontend"][$key]["backend"] = "file";
        }
    }
    if ($env !== (require $file)) {
        if (!file_put_contents($file, "<?php\nreturn " . var_export($env, true) . ";\n", LOCK_EX)) {
            exit(1);
        }
    }
'
php pub/health_check.php
mage cache:clean
mage varnish:vcl:generate --access-list=localhost --backend-host=shop --backend-port=8080 \
    --export-version=7 --output-file=/tmp/default.vcl
test -s /tmp/default.vcl
mage deploy:mode:show
echo 'Production compilation, English and Korean assets, reindex and VCL passed.'
