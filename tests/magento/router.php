<?php
declare(strict_types=1);

// Router only for the isolated production-mode test server. No host port is published.
if (PHP_SAPI !== 'cli-server' || getenv('BLOG_INTEGRATION_FIXTURE') !== 'yes') {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/health_check.php') {
    require getcwd() . '/pub/health_check.php';
    return;
}
if (is_string($path) && preg_match('~^/(static|media)/[A-Za-z0-9/_.@-]+\.(js|css|png|jpe?g|webp|gif|svg|woff2?|ttf|ico|html|json|map)$~iD', $path)
    && !str_contains($path, '..') && is_file(getcwd() . '/pub' . $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/pub/index.php';
require $_SERVER['SCRIPT_FILENAME'];
