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
use App\Services\SchedulerService;

Config::loadEnv(GRADTRACK_ROOT . '/.env');

echo "========================================================\n";
echo " GradTrack Monday Deadline & Overdue Detection Job\n";
echo " Timezone: " . Config::get('app.timezone', 'Asia/Karachi') . "\n";
echo " Executed At: " . date('Y-m-d H:i:s T') . "\n";
echo "========================================================\n\n";

$result = SchedulerService::checkAndFlagOverdueTasks();

echo "[SUCCESS] Overdue Tracking Complete:\n";
echo "  - Newly Flagged Overdue: " . $result['flagged_count'] . "\n";
echo "  - Cleared / Resolved:     " . $result['cleared_count'] . "\n";
echo "\nJob finished.\n";
