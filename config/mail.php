<?php

// Check database settings first if available, otherwise fallback to getenv/.env
$dbSettings = [];
try {
    if (class_exists(\App\Core\Database::class) && \App\Core\Database::getConnection()) {
        $rows = \App\Core\Database::fetchAll("SELECT `setting_key`, `setting_value` FROM `app_settings` WHERE `setting_key` LIKE 'mail_%' OR `setting_key` = 'cron_token'");
        foreach ($rows as $r) {
            $dbSettings[$r['setting_key']] = $r['setting_value'];
        }
    }
} catch (\Throwable $e) {
    // Database uninitialized or during early bootstrapping
}

// Helper to resolve string with priority: non-empty DB setting -> non-empty env key(s) -> default
$resolveVal = function(string $dbKey, array|string $envKeys, mixed $default = '') use ($dbSettings): mixed {
    if (isset($dbSettings[$dbKey]) && trim((string)$dbSettings[$dbKey]) !== '') {
        return $dbSettings[$dbKey];
    }
    $keys = (array)$envKeys;
    foreach ($keys as $k) {
        $val = $_ENV[$k] ?? $_SERVER[$k] ?? getenv($k);
        if ($val !== false && $val !== null && trim((string)$val) !== '') {
            return $val;
        }
    }
    return $default;
};

$mailer = (string)$resolveVal('mail_mailer', ['MAIL_MAILER', 'MAIL_DRIVER'], 'smtp');
$host = (string)$resolveVal('mail_host', ['MAIL_HOST', 'SMTP_HOST'], 'smtp.gmail.com');
$port = (int)$resolveVal('mail_port', ['MAIL_PORT', 'SMTP_PORT'], 587);
$username = (string)$resolveVal('mail_username', ['MAIL_USERNAME', 'SMTP_USERNAME'], '');
$password = (string)$resolveVal('mail_password', ['MAIL_PASSWORD', 'SMTP_PASSWORD'], '');
$encryption = (string)$resolveVal('mail_encryption', ['MAIL_ENCRYPTION', 'SMTP_ENCRYPTION'], 'tls');
$fromAddress = (string)$resolveVal('mail_from_address', ['MAIL_FROM_ADDRESS'], '');
$fromName = (string)$resolveVal('mail_from_name', ['MAIL_FROM_NAME'], 'GradTrack FYP System');
$apiKey = (string)$resolveVal('mail_api_key', ['MAIL_API_KEY', 'BREVO_API_KEY', 'RESEND_API_KEY'], '');
$cronToken = (string)$resolveVal('cron_token', ['CRON_TOKEN', 'APP_CRON_TOKEN'], '');

// Gmail requirement: If using Gmail SMTP and fromAddress is empty or generic default, enforce username as From address
if (str_contains(strtolower($host), 'gmail.com') && !empty($username)) {
    if (empty($fromAddress) || str_contains($fromAddress, 'gradtrack.edu.pk')) {
        $fromAddress = $username;
    }
}

if (empty($fromAddress)) {
    $fromAddress = !empty($username) ? $username : 'gradtrack.fyp@gmail.com';
}

return [
    'mailer' => strtolower($mailer),
    'host' => $host,
    'port' => $port,
    'username' => $username,
    'password' => $password,
    'encryption' => ($encryption === 'null' || $encryption === '' || $encryption === 'none') ? null : strtolower($encryption),
    'api_key' => $apiKey,
    'cron_token' => $cronToken,
    'from' => [
        'address' => $fromAddress,
        'name' => $fromName,
    ],
];
