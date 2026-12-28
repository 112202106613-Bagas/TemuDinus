<?php

// TemuDinus submits HTML forms and signs uploads with an empty POST.
// Reject unexpected JSON before Laravel captures or decodes the request.
if (str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'json')) {
    http_response_code(415);
    exit;
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
    http_response_code(413);
    exit;
}
unset($_SERVER['HTTP_X_FORWARDED_PREFIX']);
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store');

$host = getenv('VERCEL_PROJECT_PRODUCTION_URL') ?: getenv('VERCEL_URL');
if (!getenv('APP_URL') && $host && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
    $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'https://'.$host;
    putenv('APP_URL=https://'.$host);
}

// The function bundle is read-only. Never use /tmp for sessions or rate limits.
$runtime = sys_get_temp_dir().'/temudinus-'.hash('sha256', __DIR__.getenv('VERCEL_URL'));
if (!is_dir($runtime) && !mkdir($runtime, 0700, true) && !is_dir($runtime)) {
    http_response_code(503);
    exit;
}
foreach ([
    'DB_SSL_REQUIRED' => 'true',
    'APP_ENV' => 'production', 'APP_DEBUG' => 'false',
    'LOG_CHANNEL' => 'stderr', 'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'database', 'SESSION_ENCRYPT' => 'true', 'SESSION_SECURE_COOKIE' => 'true',
    'CACHE_STORE' => 'database', 'CLOUDINARY_ENABLED' => 'true',
    'VIEW_COMPILED_PATH' => $runtime,
    'APP_SERVICES_CACHE' => $runtime.'/services.php',
    'APP_PACKAGES_CACHE' => $runtime.'/packages.php',
    'APP_CONFIG_CACHE' => $runtime.'/config.php',
    'APP_ROUTES_CACHE' => $runtime.'/routes.php',
    'APP_EVENTS_CACHE' => $runtime.'/events.php',
] as $name => $value) {
    $_ENV[$name] = $_SERVER[$name] = $value;
    putenv("$name=$value");
}

$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('LARAVEL_START', microtime(true));
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
if (PHP_OS_FAMILY === 'Windows') {
    $app->addAbsoluteCachePathPrefix(substr($runtime, 0, 3));
}
$app->handleRequest(Illuminate\Http\Request::capture());
