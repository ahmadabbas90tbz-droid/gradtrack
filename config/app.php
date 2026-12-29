<?php

$appUrl = getenv('APP_URL');

// Auto-detect URL from HTTP request if not set or if APP_URL points to localhost but request is on a live host
$requestHost = $_SERVER['HTTP_HOST'] ?? '';
$isLocalHost = in_array(strtolower(explode(':', $requestHost)[0]), ['localhost', '127.0.0.1', '::1', ''], true);

if (!empty($requestHost) && (empty($appUrl) || (str_contains($appUrl, 'localhost') && !$isLocalHost))) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    $scheme = $isHttps ? 'https://' : 'http://';

    // Auto-detect base folder from SCRIPT_NAME (e.g. /GradTrack/public or empty for root domain)
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = ($scriptDir === '/' || $scriptDir === '\\' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');

    $appUrl = $scheme . $requestHost . $basePath;
}

return [
    'name' => getenv('APP_NAME') ?: 'GradTrack',
    'env' => getenv('APP_ENV') ?: 'local',
    'debug' => filter_var(getenv('APP_DEBUG') ?: true, FILTER_VALIDATE_BOOLEAN),
    'key' => getenv('APP_KEY') ?: 'YOUR_APP_KEY',
    'url' => rtrim($appUrl ?: (getenv('APP_URL') ?: 'http://localhost/gradtrack-localhost/public'), '/'),
    'timezone' => getenv('APP_TIMEZONE') ?: 'Asia/Karachi',
];

