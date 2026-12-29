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

$force = in_array('--force-reminders', $argv, true) || in_array('-f', $argv, true);
$emailLimit = 25;

echo "========================================================\n";
echo " GradTrack Master Scheduled Tasks Runner\n";
echo " Timezone: " . Config::get('app.timezone', 'Asia/Karachi') . "\n";
echo " Executed At: " . date('Y-m-d H:i:s T') . "\n";
echo "========================================================\n\n";

$result = SchedulerService::runMasterScheduler($force, $emailLimit);

echo "[1] Deadline & Overdue Check:\n";
echo "    - Flagged Overdue: " . $result['results']['overdue']['flagged_count'] . "\n";
echo "    - Cleared Overdue: " . $result['results']['overdue']['cleared_count'] . "\n\n";

echo "[2] Saturday Reminder Check:\n";
if (!empty($result['results']['reminders']['executed'])) {
    echo "    - Status: Dispatched\n";
    echo "    - Students Reminded: " . $result['results']['reminders']['students_count'] . "\n";
    echo "    - Pending Tasks:     " . $result['results']['reminders']['tasks_count'] . "\n";
    echo "    - Emails Enqueued:   " . $result['results']['reminders']['emails_enqueued'] . "\n";
} else {
    echo "    - Status: Skipped (" . ($result['results']['reminders']['reason'] ?? 'Not due yet') . ")\n";
}
echo "\n";

echo "[3] Email Outbox Queue Worker:\n";
echo "    - Processed: " . $result['results']['email_worker']['processed'] . "\n";
echo "    - Delivered: " . $result['results']['email_worker']['sent'] . "\n";
echo "    - Failed:    " . $result['results']['email_worker']['failed'] . "\n";

if (!empty($result['results']['email_worker']['errors'])) {
    foreach ($result['results']['email_worker']['errors'] as $err) {
        echo "      [WARN] {$err}\n";
    }
}

echo "\n========================================================\n";
echo " Master Scheduler run complete.\n";
echo "========================================================\n";
