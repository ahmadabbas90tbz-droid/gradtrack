<?php

declare(strict_types=1);

define('GRADTRACK_ROOT', dirname(__DIR__));

// Autoload application classes
spl_autoload_register(function ($class) {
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

// Load environment configuration
\App\Core\Config::loadEnv(GRADTRACK_ROOT . '/.env');

// Increase time limit for worker execution
@set_time_limit(60);
@ini_set('memory_limit', '128M');

$isCli = (php_sapi_name() === 'cli');

if (!$isCli) {
    // 1. Strict HTTP Security Headers
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    // 2. Allowed HTTP Methods check
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, ['GET', 'POST'], true)) {
        http_response_code(405);
        header('Allow: GET, POST');
        echo json_encode([
            'success' => false,
            'error' => 'Method Not Allowed: Only GET and POST requests are permitted.'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // 3. Comprehensive token extraction (Query param, POST body, X-Cron-Token header, or Authorization header)
    $providedToken = (string)($_GET['token'] ?? $_POST['token'] ?? '');

    if (empty($providedToken) && !empty($_SERVER['HTTP_X_CRON_TOKEN'])) {
        $providedToken = trim((string)$_SERVER['HTTP_X_CRON_TOKEN']);
    }

    if (empty($providedToken)) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (empty($authHeader) && function_exists('getallheaders')) {
            $headers = getallheaders();
            $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
            if (empty($providedToken) && (!empty($headers['X-Cron-Token']) || !empty($headers['x-cron-token']))) {
                $providedToken = trim((string)($headers['X-Cron-Token'] ?? $headers['x-cron-token']));
            }
        }
        if (!empty($authHeader) && preg_match('/Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            $providedToken = trim($matches[1]);
        }
    }

    // 4. Validate server token integrity (fail-closed if token is uninitialized or too short)
    $validToken = \App\Services\EmailQueueService::ensureCronToken();

    if (empty($validToken) || strlen((string)$validToken) < 16) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Server security configuration error: Cron authentication token is not properly configured.'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // 5. Constant-time token verification to prevent timing attacks
    if (empty($providedToken) || !hash_equals((string)$validToken, (string)$providedToken)) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Unauthorized: Invalid or missing cron execution token.',
            'hint' => 'Pass token as ?token=YOUR_CRON_TOKEN or X-Cron-Token header or Authorization: Bearer YOUR_CRON_TOKEN'
        ], JSON_PRETTY_PRINT);
        exit;
    }
}

try {
    $meetingReminders = ['checked' => 0, 'reminded_meetings' => 0, 'queued_emails' => 0];
    try {
        if (class_exists(\App\Services\MeetingService::class)) {
            $meetingReminders = \App\Services\MeetingService::processDueMeetingReminders();
        }
    } catch (\Throwable $e) {}

    $limit = isset($_GET['limit']) ? max(1, min(50, (int)$_GET['limit'])) : 30;
    $results = \App\Services\EmailQueueService::processQueue($limit);

    // Non-blocking daily check for automated chat retention cleanup
    $chatCleanup = \App\Services\ChatRetentionService::runScheduledCleanupIfDue();

    $response = [
        'success' => true,
        'timestamp' => gmdate('Y-m-d H:i:s') . ' UTC',
        'jobs_processed' => $results['processed'],
        'emails_sent' => $results['sent'],
        'emails_failed' => $results['failed'],
        'errors' => $results['errors'],
        'meeting_reminders' => $meetingReminders,
        'chat_retention' => $chatCleanup
    ];

    if ($isCli) {
        echo "GradTrack Queue Worker\n";
        echo "Time: " . $response['timestamp'] . "\n";
        echo "Processed: {$response['jobs_processed']}, Sent: {$response['emails_sent']}, Failed: {$response['emails_failed']}\n";
        if (!empty($response['errors'])) {
            echo "Errors:\n" . implode("\n", $response['errors']) . "\n";
        }
        if ($chatCleanup !== null) {
            echo "Chat Retention Cleanup: {$chatCleanup['status']} - {$chatCleanup['message']}\n";
        }
    } else {
        http_response_code(200);
        echo json_encode($response, JSON_PRETTY_PRINT);
    }
} catch (\Throwable $e) {
    \App\Core\Logger::error("Cron worker error: " . $e->getMessage());
    if ($isCli) {
        echo "FATAL ERROR: " . $e->getMessage() . "\n";
        exit(1);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Internal server error while processing email queue.'
        ], JSON_PRETTY_PRINT);
    }
}
