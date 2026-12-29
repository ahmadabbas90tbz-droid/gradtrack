<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ChatRetentionService;
use App\Services\DepartmentService;
use App\Services\EmailQueueService;
use App\Services\SettingsService;

class SettingsController
{
    /**
     * Display University System Settings interface.
     */
    public function index(Request $req): void
    {
        $settings = SettingsService::getAllSettings();
        $deptSearch = $req->query('dept_search', '');

        // Dynamic Department catalog with stats
        $departmentList = DepartmentService::getAll($deptSearch);

        // Academic summary info
        $departments = DepartmentService::getAll();
        $cohorts = Database::fetchAll("SELECT c.`id`, c.`label`, c.`academic_year`, d.`name` AS `department_name` FROM `cohorts` c JOIN `departments` d ON c.`department_id` = d.`id` ORDER BY c.`label` ASC");
        $activeClassesCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_classes` WHERE `status` = 'active'");

        // Outbox Queue Metrics & Recent Emails
        $outboxStats = Database::fetchOne("
            SELECT 
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN `status` = 'queued' THEN 1 ELSE 0 END), 0) AS queued_count,
                COALESCE(SUM(CASE WHEN `status` = 'processing' THEN 1 ELSE 0 END), 0) AS processing_count,
                COALESCE(SUM(CASE WHEN `status` = 'sent' THEN 1 ELSE 0 END), 0) AS sent_count,
                COALESCE(SUM(CASE WHEN `status` = 'failed' THEN 1 ELSE 0 END), 0) AS failed_count
            FROM `email_outbox`
        ") ?: ['total' => 0, 'queued_count' => 0, 'processing_count' => 0, 'sent_count' => 0, 'failed_count' => 0];

        $recentEmails = Database::fetchAll("
            SELECT `id`, `event_type`, `recipient_email`, `subject`, `status`, `attempt_count`, `last_error`, `created_at`, `sent_at`
            FROM `email_outbox`
            ORDER BY `id` DESC
            LIMIT 15
        ");

        $cronToken = EmailQueueService::ensureCronToken();

        // Chat Retention & Automatic Message Deletion Settings & Preview
        $chatRetentionSettings = ChatRetentionService::getSettings();
        $chatRetentionPreview = ChatRetentionService::getPreview();
        $chatCleanupHistory = ChatRetentionService::getCleanupHistory(15);

        View::render('admin/settings', [
            'settings' => $settings,
            'departments' => $departments,
            'departmentList' => $departmentList,
            'deptSearch' => $deptSearch,
            'cohorts' => $cohorts,
            'activeClassesCount' => $activeClassesCount,
            'outboxStats' => $outboxStats,
            'recentEmails' => $recentEmails,
            'cronToken' => $cronToken,
            'chatRetentionSettings' => $chatRetentionSettings,
            'chatRetentionPreview' => $chatRetentionPreview,
            'chatCleanupHistory' => $chatCleanupHistory,
            'title' => 'University System Settings',
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * Process Admin System Settings update.
     */
    public function update(Request $req): void
    {
        $adminId = Auth::id();
        $ip = $req->ip();

        $postData = $req->all();
        $result = SettingsService::updateSettings($postData, $adminId, $ip);

        if (!$result['success']) {
            Session::flashOldInput($postData);
            Session::flashErrors($result['errors']);
            Session::flash('error', implode(' ', $result['errors']));
            Response::redirect('/admin/settings');
            return;
        }

        Session::flash('success', 'University System Settings updated successfully.');
        Response::redirect('/admin/settings');
    }

    /**
     * Process Outgoing SMTP Mail Settings update.
     */
    public function updateMail(Request $req): void
    {
        $adminId = Auth::id();
        $ip = $req->ip();

        $postData = $req->all();
        $result = SettingsService::updateMailSettings($postData, $adminId, $ip);

        if (!$result['success']) {
            Session::flashOldInput($postData);
            Session::flashErrors($result['errors']);
            Session::flash('error', implode(' ', $result['errors']));
            Response::redirect('/admin/settings#mail-settings');
            return;
        }

        Session::flash('success', $result['message']);
        Response::redirect('/admin/settings#mail-settings');
    }

    /**
     * Send a live test email from Settings dashboard.
     */
    public function sendTestEmail(Request $req): void
    {
        $recipient = $req->input('test_recipient_email', Auth::user()['email'] ?? '');
        $result = SettingsService::sendTestEmail($recipient);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
        } else {
            Session::flash('success', $result['message']);
        }

        Response::redirect('/admin/settings#mail-settings');
    }

    /**
     * Create a new Academic Department.
     */
    public function createDepartment(Request $req): void
    {
        $adminId = Auth::id();
        $data = [
            'name' => $req->input('name', ''),
            'code' => $req->input('code', ''),
            'description' => $req->input('description', ''),
            'status' => $req->input('status', 'active'),
        ];

        $result = DepartmentService::create($data, $adminId);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
        } else {
            Session::flash('success', $result['message']);
        }

        Response::redirect('/admin/settings#department-management');
    }

    /**
     * Update an Academic Department.
     */
    public function updateDepartment(Request $req, string $id): void
    {
        $deptId = (int)$id;
        $adminId = Auth::id();
        $data = [
            'name' => $req->input('name', ''),
            'code' => $req->input('code', ''),
            'description' => $req->input('description', ''),
            'status' => $req->input('status', 'active'),
        ];

        $result = DepartmentService::update($deptId, $data, $adminId);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
        } else {
            Session::flash('success', $result['message']);
        }

        Response::redirect('/admin/settings#department-management');
    }

    /**
     * Toggle department active / inactive status.
     */
    public function toggleDepartmentStatus(Request $req, string $id): void
    {
        $deptId = (int)$id;
        $adminId = Auth::id();

        $result = DepartmentService::toggleStatus($deptId, $adminId);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
        } else {
            Session::flash('success', $result['message']);
        }

        Response::redirect('/admin/settings#department-management');
    }

    /**
     * Permanently delete a department (only if 0 associated records).
     */
    public function deleteDepartment(Request $req, string $id): void
    {
        $deptId = (int)$id;
        $adminId = Auth::id();

        $result = DepartmentService::delete($deptId, $adminId);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
        } else {
            Session::flash('success', $result['message']);
        }

        Response::redirect('/admin/settings#department-management');
    }

    /**
     * Trigger immediate processing of pending outbox emails.
     */
    public function processOutbox(Request $req): void
    {
        $limit = min((int)$req->input('limit', 20), 50);
        $result = EmailQueueService::processQueue($limit);

        if (!empty($result['sent']) && $result['sent'] > 0) {
            Session::flash('success', "Dispatched {$result['sent']} email(s) successfully from outbox queue.");
        } elseif (!empty($result['failed']) && $result['failed'] > 0) {
            $errText = implode('; ', $result['errors']);
            Session::flash('error', "Outbox processing encountered failures on {$result['failed']} email(s): {$errText}");
        } else {
            Session::flash('info', "No pending emails currently in the outbox queue.");
        }

        Response::redirect('/admin/settings#mail-settings');
    }

    /**
     * Retry a specific failed email from outbox.
     */
    public function retryEmail(Request $req, string $id): void
    {
        $emailId = (int)$id;
        $success = EmailQueueService::retryEmail($emailId);

        if ($success) {
            Session::flash('success', "Email #{$emailId} has been reset to queued status for immediate retry.");
        } else {
            Session::flash('error', "Could not retry email #{$emailId}.");
        }

        Response::redirect('/admin/settings#email-outbox');
    }

    /**
     * Cancel a queued email from outbox.
     */
    public function cancelEmail(Request $req, string $id): void
    {
        $emailId = (int)$id;
        $success = EmailQueueService::cancelEmail($emailId);

        if ($success) {
            Session::flash('success', "Email #{$emailId} has been cancelled.");
        } else {
            Session::flash('error', "Could not cancel email #{$emailId}.");
        }

        Response::redirect('/admin/settings#email-outbox');
    }

    /**
     * Update Chat Retention & Automatic Message Deletion policy settings.
     */
    public function updateChatRetention(Request $req): void
    {
        $adminId = Auth::id();
        $ip = $req->ip();

        $postData = $req->all();
        $result = ChatRetentionService::updateSettings($postData, $adminId, $ip);

        if (!$result['success']) {
            Session::flash('error', implode(' ', $result['errors']));
            Response::redirect('/admin/settings#chat-retention-settings');
            return;
        }

        $enabled = ($result['updated']['chat_retention_enabled'] === '1');
        $group = $result['updated']['chat_retention_group_days'];
        $sup = $result['updated']['chat_retention_supervisor_days'];

        $groupLabel = ($group === 'never') ? 'Never Auto Delete' : "{$group} Days";
        $supLabel = ($sup === 'never') ? 'Never Auto Delete' : "{$sup} Days";

        if ($enabled) {
            Session::flash('success', "Chat Retention Policy enabled successfully. Student Group Chat: {$groupLabel}, Supervisor Chat: {$supLabel}. Expired messages will be cleaned during scheduled runs.");
        } else {
            Session::flash('info', "Automatic Chat Deletion is currently disabled. Retention settings saved: Group Chat ({$groupLabel}), Supervisor Chat ({$supLabel}). No messages will be deleted automatically.");
        }

        Response::redirect('/admin/settings#chat-retention-settings');
    }

    /**
     * AJAX endpoint to preview message and attachment deletion impact for chosen durations.
     */
    public function previewChatRetention(Request $req): void
    {
        $groupDays = $req->input('group_days');
        $supervisorDays = $req->input('supervisor_days');
        $enabled = $req->input('enabled');

        $preview = ChatRetentionService::getPreview(
            $groupDays !== null ? (string)$groupDays : null,
            $supervisorDays !== null ? (string)$supervisorDays : null,
            $enabled !== null ? in_array((string)$enabled, ['1', 'true', 'on'], true) : null
        );

        Response::json([
            'success' => true,
            'preview' => $preview,
        ]);
    }

    /**
     * Process manual trigger: "Run Expired Chat Cleanup Now".
     */
    public function runManualChatCleanup(Request $req): void
    {
        $adminId = Auth::id();
        $result = ChatRetentionService::runCleanup('admin', $adminId);

        if ($result['status'] === 'skipped') {
            Session::flash('info', $result['message']);
        } elseif ($result['status'] === 'failed') {
            $err = !empty($result['errors']) ? implode('; ', $result['errors']) : 'Unknown cleanup error.';
            Session::flash('error', "Chat cleanup failed: {$err}");
        } elseif ($result['status'] === 'partial') {
            Session::flash('warning', "Chat cleanup partially completed with warnings: {$result['message']}");
        } else {
            Session::flash('success', "Chat cleanup executed successfully! {$result['message']}");
        }

        Response::redirect('/admin/settings#chat-retention-settings');
    }

    /**
     * Upload and update website logo branding asset.
     */
    public function uploadWebsiteLogo(Request $req): void
    {
        $adminId = Auth::id();
        $ip = $req->ip();

        $file = $_FILES['website_logo'] ?? [];
        $result = SettingsService::saveWebsiteLogo($file, $adminId, $ip);

        $isJson = $req->isJson() || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

        if (!$result['success']) {
            if ($isJson) {
                Response::json($result, 422);
                return;
            }
            Session::flash('error', $result['message']);
            Response::redirect('/admin/settings#website-branding');
            return;
        }

        if ($isJson) {
            Response::json($result, 200);
            return;
        }

        Session::flash('success', $result['message']);
        Response::redirect('/admin/settings#website-branding');
    }

    /**
     * Restore default website logo branding.
     */
    public function restoreDefaultWebsiteLogo(Request $req): void
    {
        $adminId = Auth::id();
        $ip = $req->ip();

        $result = SettingsService::restoreDefaultWebsiteLogo($adminId, $ip);

        $isJson = $req->isJson() || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

        if (!$result['success']) {
            if ($isJson) {
                Response::json($result, 422);
                return;
            }
            Session::flash('error', $result['message']);
            Response::redirect('/admin/settings#website-branding');
            return;
        }

        if ($isJson) {
            Response::json($result, 200);
            return;
        }

        Session::flash('success', $result['message']);
        Response::redirect('/admin/settings#website-branding');
    }

    /**
     * Publicly serve the active website branding logo asset with cache headers and fallback.
     */
    public function serveLogo(Request $req): void
    {
        $path = SettingsService::getWebsiteLogoAbsolutePath();
        if ($path === null || !file_exists($path) || !is_file($path)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Logo not found';
            exit;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $path) ?: 'image/png';
        finfo_close($finfo);

        $size = filesize($path);
        $mtime = filemtime($path);
        $etag = '"' . md5($mtime . '_' . $size) . '"';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $size);
        header('Cache-Control: public, max-age=604800, stale-while-revalidate=86400');
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            exit;
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        readfile($path);
        exit;
    }
}

