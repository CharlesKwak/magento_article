#!/usr/bin/env bash
set -euo pipefail
test "${BLOG_INTEGRATION_FIXTURE:-}" = yes
test "$PWD" = /var/www/html
host='Host: shop:8080'
ready=0
for attempt in {1..45}; do
    if curl -fsS --max-time 6 -H "$host" http://cache/blog/ -o /tmp/cache-blog.html 2>/dev/null; then
        ready=1
        break
    fi
    sleep 1
done
test "$ready" = 1
grep -q 'Blog Test Guide' /tmp/cache-blog.html
# PHP's CLI router must serve compressed browser requests without prepending an empty gzip stream.
curl -fsS --compressed http://shop:8080/static/frontend/Magento/luma/en_US/ThirdParty_BlogArticle/js/guide-shopping.js -o /tmp/shopping.js
grep -q 'data-compare-filter' /tmp/shopping.js
for attempt in 1 2; do
    curl -fsS -H "$host" -D /tmp/headers-$attempt http://cache/blog/blog-test-guide -o /tmp/article-$attempt.html
    grep -q 'Blog QA Simple' /tmp/article-$attempt.html
    if grep -q 'Blog QA Disabled' /tmp/article-$attempt.html; then exit 1; fi
    grep -i '^X-Magento-Cache-Debug:' /tmp/headers-$attempt
done
grep -qi '^X-Magento-Cache-Debug: HIT' /tmp/headers-2
code=$(curl -sS -o /dev/null -w '%{http_code}' -H "$host" 'http://cache/blog/discovery/article/?id=1&preview=1')
test "$code" = 404
echo 'Magento Varnish storefront hit, hidden product exclusion and preview rejection passed.'
