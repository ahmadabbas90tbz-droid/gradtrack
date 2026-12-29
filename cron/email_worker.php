<?php

declare(strict_types=1);

// CLI execution gatekeeper
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die(json_encode(['error' => 'Direct HTTP access forbidden. CLI execution only.']));
}

define('GRADTRACK_ROOT', dirname(__DIR__));

// PSR-4 Autoloader
spl_autoload_register(function (string $class) {
    if (str_starts_with($class, 'PHPMailer\\PHPMailer\\')) {
        $file = GRADTRACK_ROOT . '/app/Vendor/PHPMailer/' . substr($class, 20) . '.php';
        if (file_exists($file)) require_once $file;
        return;
    }
    $prefix = 'App\\';
    $baseDir = GRADTRACK_ROOT . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) require_once $file;
});

use App\Core\Config;
use App\Services\EmailQueueService;

Config::loadEnv(GRADTRACK_ROOT . '/.env');

$limit = isset($argv[1]) ? (int)$argv[1] : 20;

echo "========================================================\n";
echo " GradTrack Email Outbox Queue Worker\n";
echo " Executed At: " . date('Y-m-d H:i:s T') . "\n";
echo " Batch Limit: {$limit}\n";
echo "========================================================\n\n";

$result = EmailQueueService::processQueue($limit);

echo "Processing Summary:\n";
echo "  - Processed: {$result['processed']}\n";
echo "  - Delivered: {$result['sent']}\n";
echo "  - Failed:    {$result['failed']}\n";

if (!empty($result['errors'])) {
    echo "\nDelivery Errors / Warnings:\n";
    foreach ($result['errors'] as $err) {
        echo "  [WARN] {$err}\n";
    }
}

echo "\nWorker finished.\n";
