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

$force = in_array('--force', $argv, true) || in_array('-f', $argv, true);

echo "========================================================\n";
echo " GradTrack Saturday Weekly Reminder Job\n";
echo " Timezone: " . Config::get('app.timezone', 'Asia/Karachi') . "\n";
echo " Executed At: " . date('Y-m-d H:i:s T') . "\n";
if ($force) {
    echo " Mode: Manual Force Trigger (--force)\n";
} else {
    echo " Mode: Scheduled Check (Target: Saturday 18:00 PKT)\n";
}
echo "========================================================\n\n";

$result = SchedulerService::runSaturdayReminders($force);

if (!empty($result['executed'])) {
    echo "[SUCCESS] Saturday Reminders Dispatched:\n";
    echo "  - Weekly Cycle (PKT):   " . $result['cycle']['tuesday_pkt_date'] . " -> " . $result['cycle']['monday_pkt_datetime'] . "\n";
    echo "  - Students Reminded:    " . $result['students_count'] . "\n";
    echo "  - Pending Tasks Count:  " . $result['tasks_count'] . "\n";
    echo "  - Emails Enqueued:      " . $result['emails_enqueued'] . "\n";
    echo "  - In-App Notifications: " . $result['notifications_created'] . "\n";
} else {
    echo "[SKIPPED] " . ($result['reason'] ?? 'Not due yet.') . "\n";
}

echo "\nJob finished.\n";
