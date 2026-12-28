#!/usr/bin/env bash
# Run with PHP 8.4 and Composer. Usage: bash scripts/check_magento_cs.sh [module-dir] [report.json]
# Exit nonzero for any PHPCS error or severity-10 warning. The JSON includes all warnings.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
module="${1:-$root/app/code/ThirdParty/BlogArticle}"
report="${2:-$root/dist/magento-coding-standard.json}"
test -f "$module/registration.php"
mkdir -p "$(dirname "$report")"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

# Keep the coding standard and its Composer dependencies out of the extension.
echo '{"require":{"magento/magento-coding-standard":"42","squizlabs/php_codesniffer":"3.13.6"}}' > "$work/composer.json"
composer --working-dir="$work" install --no-dev --no-plugins --no-scripts --no-interaction --no-progress
vendor="$work/vendor"
phpcs="$vendor/bin/phpcs"
"$phpcs" --config-set installed_paths "$vendor/magento/magento-coding-standard,$vendor/phpcsstandards/phpcsutils,$vendor/magento/php-compatibility-fork"
"$phpcs" --version
status=0
"$phpcs" -q --standard=Magento2 --report=json --report-file="$work/report.json" "$module" || status=$?
if (( status > 3 )); then exit "$status"; fi
cp "$work/report.json" "$report"
php -r '
    $data = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
    if (empty($data["files"]) || !isset($data["totals"]["errors"], $data["totals"]["warnings"])) {
        throw new RuntimeException("Empty or incomplete PHPCS report");
    }
    $critical = 0;
    foreach ($data["files"] as $file => $result) {
        foreach ($result["messages"] as $message) {
            if ($message["severity"] >= 10) {
                ++$critical;
            } elseif ($message["type"] !== "ERROR") {
                continue;
            }
            printf("%s:%d %s %s\n", $file, $message["line"], $message["source"], $message["message"]);
        }
    }
    printf("Magento2 v42: %d files, %d errors, %d warnings, %d severity 10. Report: %s\n",
        count($data["files"]), $data["totals"]["errors"], $data["totals"]["warnings"], $critical, $argv[1]);
    exit($data["totals"]["errors"] || $critical ? 1 : 0);
' "$report"
