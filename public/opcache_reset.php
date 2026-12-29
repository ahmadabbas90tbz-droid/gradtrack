<?php

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

$status = [];

// Clear OPcache
if (function_exists('opcache_reset')) {
    $result = @opcache_reset();
    $status[] = "PHP OPcache Reset: " . ($result ? "SUCCESS" : "FAILED / RESTRICTED");
} else {
    $status[] = "PHP OPcache: Not enabled or function disabled";
}

// Clear APC / APCu cache if present
if (function_exists('apcu_clear_cache')) {
    @apcu_clear_cache();
    $status[] = "APCu Cache: Cleared";
}

// Check verification file timestamps and method existence
$baseDir = dirname(__DIR__);
$files = [
    'GroupTaskController' => $baseDir . '/app/Controllers/GroupTaskController.php',
    'GroupTaskService' => $baseDir . '/app/Services/GroupTaskService.php',
    'SoloProjectService' => $baseDir . '/app/Services/SoloProjectService.php',
    'ProposalDeadlineService' => $baseDir . '/app/Services/ProposalDeadlineService.php',
    'AdminCleanupController' => $baseDir . '/app/Controllers/AdminCleanupController.php',
    'AdminCleanupService' => $baseDir . '/app/Services/AdminCleanupService.php',
    'AdminCleanupView' => $baseDir . '/views/admin/cleanup/index.php',
    'AccountDeletionModal' => $baseDir . '/views/admin/partials/account_deletion_modal.php',
    'StudentReportsIndexView' => $baseDir . '/views/student/reports/index.php',
    'StudentReportsSubmitView' => $baseDir . '/views/student/reports/submit.php',
    'StudentLeaderReportsView' => $baseDir . '/views/student/leader/reports.php',
    'Router' => $baseDir . '/public/index.php',
];

$status[] = "\n--- Verified Server File Timestamps ---";
foreach ($files as $name => $path) {
    if (file_exists($path)) {
        $mtime = date('Y-m-d H:i:s T', filemtime($path));
        $status[] = "{$name}: OK (Last Modified: {$mtime})";
    } else {
        $status[] = "{$name}: NOT FOUND at {$path}";
    }
}

// Check if myReports method exists in GroupTaskController
$gtcPath = $baseDir . '/app/Controllers/GroupTaskController.php';
if (file_exists($gtcPath)) {
    $content = file_get_contents($gtcPath);
    if (strpos($content, 'function myReports') !== false) {
        $status[] = "\nGroupTaskController::myReports method: PRESENT (OK)";
    } else {
        $status[] = "\nGroupTaskController::myReports method: MISSING! (File on server is OUTDATED. Please upload the new app/Controllers/GroupTaskController.php)";
    }
} else {
    $status[] = "\nGroupTaskController: NOT FOUND on server!";
}

echo implode("\n", $status);
