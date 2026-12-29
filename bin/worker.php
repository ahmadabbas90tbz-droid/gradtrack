<?php

// Check CLI execution
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die(json_encode(['error' => 'Direct HTTP access forbidden. CLI execution only.']));
}

define('GRADTRACK_ROOT', dirname(__DIR__));

require_once GRADTRACK_ROOT . '/app/Core/Config.php';
require_once GRADTRACK_ROOT . '/app/Core/Database.php';
require_once GRADTRACK_ROOT . '/app/Services/EmailQueueService.php';

use App\Core\Config;
use App\Services\EmailQueueService;

Config::loadEnv(GRADTRACK_ROOT . '/.env');

$limit = isset($argv[1]) ? (int)$argv[1] : 20;

echo "[" . date('Y-m-d H:i:s T') . "] Starting Email Outbox Queue Worker (Limit: {$limit})...\n";

$results = EmailQueueService::processQueue($limit);

echo "  Processed: {$results['processed']}\n";
echo "  Sent:      {$results['sent']}\n";
echo "  Failed:    {$results['failed']}\n";

if (!empty($results['errors'])) {
    foreach ($results['errors'] as $err) {
        echo "  [WARN] {$err}\n";
    }
}

echo "[" . date('Y-m-d H:i:s T') . "] Worker finished.\n";
