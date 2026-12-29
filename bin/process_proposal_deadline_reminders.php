<?php

declare(strict_types=1);

/**
 * GradTrack Proposal Submission Deadline Reminder Worker
 *
 * Scans active proposal submission deadlines (both supervisor common initial deadlines
 * and per-proposal rejection resubmission deadlines) and dispatches automated email
 * reminders at exactly 3 days and 1 day prior to deadline expiration.
 *
 * Execution:
 * CLI: php bin/process_proposal_deadline_reminders.php
 * Cron: php /path/to/gradtrack/cron/process_proposal_deadline_reminders.php
 */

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
        if (file_exists($file)) {
            require_once $file;
        }
        return;
    }
    $prefix = 'App\\';
    $baseDir = GRADTRACK_ROOT . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

use App\Core\Config;
use App\Core\Logger;
use App\Services\EmailQueueService;
use App\Services\ProposalDeadlineService;

Config::loadEnv(GRADTRACK_ROOT . '/.env');

$timezone = Config::get('app.timezone', 'Asia/Karachi');
date_default_timezone_set($timezone);

echo "========================================================\n";
echo " GradTrack Proposal Submission Deadline Reminder Job\n";
echo " Timezone: {$timezone}\n";
echo " Executed At: " . date('Y-m-d H:i:s T') . "\n";
echo "========================================================\n\n";

// Concurrency lock to prevent overlapping worker instances
$lockFilePath = sys_get_temp_dir() . '/gradtrack_proposal_deadline_reminders.lock';
$lockFp = fopen($lockFilePath, 'c+');

if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    echo "[ABORT] Another proposal reminder worker is currently executing. Exiting.\n";
    exit(0);
}

try {
    $stats = ProposalDeadlineService::processDueReminders();

    echo "[SUCCESS] Reminder Processing Summary:\n";
    echo "  - Total Eligibility Checks:   " . $stats['checked'] . "\n";
    echo "  - Initial Reminders Sent:     " . $stats['initial_reminders_sent'] . "\n";
    echo "  - Resubmission Reminders:     " . $stats['resubmission_reminders_sent'] . "\n";
    echo "  - Processing Errors:          " . $stats['errors'] . "\n";

    // Pump email outbox queue to dispatch any enqueued emails immediately
    if (($stats['initial_reminders_sent'] + $stats['resubmission_reminders_sent']) > 0) {
        echo "\nPumping email outbox queue...\n";
        try {
            $pumpResult = EmailQueueService::pumpQueue(10);
            echo "  - Outbox jobs processed: " . ($pumpResult['processed'] ?? 0) . "\n";
        } catch (\Throwable $pe) {
            echo "  - Outbox pump error: " . $pe->getMessage() . "\n";
        }
    }

    echo "\nJob finished successfully at " . date('Y-m-d H:i:s T') . ".\n";
} catch (\Throwable $e) {
    echo "[FATAL ERROR] " . $e->getMessage() . "\n";
    Logger::error("[process_proposal_deadline_reminders] " . $e->getMessage());
    exit(1);
} finally {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}

