<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use DateTime;
use DateTimeZone;
use Throwable;

class ChatRetentionService
{
    public const TIMEZONE = 'Asia/Karachi';
    public const ALLOWED_DURATIONS = ['7', '15', '30', '60', '90', '180', '365', 'never'];
    public const DEFAULT_BATCH_SIZE = 100;
    public const MAX_BATCHES_PER_RUN = 50; // Safety cap: max 5,000 messages per execution

    /**
     * Retrieve all chat retention configuration settings with defaults.
     */
    public static function getSettings(): array
    {
        $enabled = (string)SettingsService::get('chat_retention_enabled', '0');
        $groupDays = (string)SettingsService::get('chat_retention_group_days', 'never');
        $supervisorDays = (string)SettingsService::get('chat_retention_supervisor_days', 'never');
        $lastRunAt = (string)SettingsService::get('chat_retention_last_run_at', '');
        $lastRunStatus = (string)SettingsService::get('chat_retention_last_run_status', '');
        $lastRunSummary = (string)SettingsService::get('chat_retention_last_run_summary', '');

        if (!in_array($groupDays, self::ALLOWED_DURATIONS, true)) {
            $groupDays = 'never';
        }
        if (!in_array($supervisorDays, self::ALLOWED_DURATIONS, true)) {
            $supervisorDays = 'never';
        }

        return [
            'enabled' => ($enabled === '1'),
            'enabled_raw' => $enabled,
            'group_days' => $groupDays,
            'supervisor_days' => $supervisorDays,
            'last_run_at' => $lastRunAt,
            'last_run_status' => $lastRunStatus,
            'last_run_summary' => $lastRunSummary,
        ];
    }

    /**
     * Update chat retention policy settings with validation and audit logging.
     */
    public static function updateSettings(array $data, int $adminUserId, string $ipAddress): array
    {
        $enabled = isset($data['chat_retention_enabled']) && in_array((string)$data['chat_retention_enabled'], ['1', 'true', 'on'], true) ? '1' : '0';
        $groupDays = trim((string)($data['chat_retention_group_days'] ?? 'never'));
        $supervisorDays = trim((string)($data['chat_retention_supervisor_days'] ?? 'never'));

        $errors = [];
        if (!in_array($groupDays, self::ALLOWED_DURATIONS, true)) {
            $errors['chat_retention_group_days'] = 'Invalid Group Chat retention duration selected.';
        }
        if (!in_array($supervisorDays, self::ALLOWED_DURATIONS, true)) {
            $errors['chat_retention_supervisor_days'] = 'Invalid Supervisor Chat retention duration selected.';
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $now = gmdate('Y-m-d H:i:s');
        $settingsToUpdate = [
            'chat_retention_enabled' => $enabled,
            'chat_retention_group_days' => $groupDays,
            'chat_retention_supervisor_days' => $supervisorDays,
        ];

        foreach ($settingsToUpdate as $key => $val) {
            Database::execute(
                "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`, `updated_at`)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_by` = VALUES(`updated_by`), `updated_at` = VALUES(`updated_at`)",
                [$key, $val, $adminUserId, $now]
            );
        }

        // Institutional audit log
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`, `created_at`)
             VALUES (?, 'update_chat_retention_settings', 'app_settings', NULL, ?, ?, ?)",
            [
                $adminUserId,
                json_encode([
                    'enabled' => ($enabled === '1'),
                    'group_days' => $groupDays,
                    'supervisor_days' => $supervisorDays,
                ]),
                $ipAddress,
                $now
            ]
        );

        return ['success' => true, 'updated' => $settingsToUpdate];
    }

    /**
     * Compute cutoff datetime in UTC based on retention duration days.
     * Returns null if duration is 'never' or not a positive integer.
     */
    public static function getCutoffUtc(?string $days): ?string
    {
        if ($days === null || $days === 'never' || !is_numeric($days) || (int)$days <= 0) {
            return null;
        }

        $intDays = (int)$days;
        return (new DateTime('now', new DateTimeZone('UTC')))
            ->modify("-{$intDays} days")
            ->format('Y-m-d H:i:s');
    }

    /**
     * Preview count of messages and attachments that would be eligible for deletion
     * under the specified or active retention policy, without exposing confidential message text.
     */
    public static function getPreview(?string $groupDays = null, ?string $supervisorDays = null, ?bool $enabled = null): array
    {
        $current = self::getSettings();
        $groupDays = ($groupDays !== null) ? $groupDays : $current['group_days'];
        $supervisorDays = ($supervisorDays !== null) ? $supervisorDays : $current['supervisor_days'];
        $enabled = ($enabled !== null) ? $enabled : $current['enabled'];

        $grpCutoff = self::getCutoffUtc($groupDays);
        $supCutoff = self::getCutoffUtc($supervisorDays);

        $expiredGroupMessages = 0;
        if ($grpCutoff !== null) {
            $expiredGroupMessages = (int)Database::fetchColumn(
                "SELECT COUNT(*) 
                 FROM `chat_messages` cm
                 JOIN `chat_conversations` cc ON cm.`conversation_id` = cc.`id`
                 WHERE cc.`type` = 'group_chat' AND cm.`created_at` < ?",
                [$grpCutoff]
            );
        }

        $expiredSupervisorMessages = 0;
        if ($supCutoff !== null) {
            $expiredSupervisorMessages = (int)Database::fetchColumn(
                "SELECT COUNT(*) 
                 FROM `chat_messages` cm
                 JOIN `chat_conversations` cc ON cm.`conversation_id` = cc.`id`
                 WHERE cc.`type` = 'leader_supervisor' AND cm.`created_at` < ?",
                [$supCutoff]
            );
        }

        $totalExpiredMessages = $expiredGroupMessages + $expiredSupervisorMessages;

        // Calculate affected attachments count & oldest eligible message date
        $affectedAttachments = 0;
        $oldestEligibleDateUtc = null;
        $oldestEligibleDateFormatted = null;

        $conditions = [];
        $params = [];

        if ($grpCutoff !== null) {
            $conditions[] = "(cc.`type` = 'group_chat' AND cm.`created_at` < ?)";
            $params[] = $grpCutoff;
        }
        if ($supCutoff !== null) {
            $conditions[] = "(cc.`type` = 'leader_supervisor' AND cm.`created_at` < ?)";
            $params[] = $supCutoff;
        }

        if (!empty($conditions)) {
            $whereClause = implode(' OR ', $conditions);

            $affectedAttachments = (int)Database::fetchColumn(
                "SELECT COUNT(ca.`id`)
                 FROM `chat_attachments` ca
                 JOIN `chat_messages` cm ON ca.`message_id` = cm.`id`
                 JOIN `chat_conversations` cc ON cm.`conversation_id` = cc.`id`
                 WHERE {$whereClause}",
                $params
            );

            $oldestEligibleDateUtc = Database::fetchColumn(
                "SELECT MIN(cm.`created_at`)
                 FROM `chat_messages` cm
                 JOIN `chat_conversations` cc ON cm.`conversation_id` = cc.`id`
                 WHERE {$whereClause}",
                $params
            );

            if (!empty($oldestEligibleDateUtc)) {
                $tz = new DateTimeZone(self::TIMEZONE);
                $dt = new DateTime((string)$oldestEligibleDateUtc, new DateTimeZone('UTC'));
                $dt->setTimezone($tz);
                $oldestEligibleDateFormatted = $dt->format('M d, Y h:i A') . ' PKT';
            }
        }

        return [
            'enabled' => $enabled,
            'group_days' => $groupDays,
            'supervisor_days' => $supervisorDays,
            'group_days_label' => ($groupDays === 'never' ? 'Never Auto Delete' : "{$groupDays} Days"),
            'supervisor_days_label' => ($supervisorDays === 'never' ? 'Never Auto Delete' : "{$supervisorDays} Days"),
            'expired_group_messages' => $expiredGroupMessages,
            'expired_supervisor_messages' => $expiredSupervisorMessages,
            'total_expired_messages' => $totalExpiredMessages,
            'affected_attachments' => $affectedAttachments,
            'oldest_eligible_date_utc' => $oldestEligibleDateUtc,
            'oldest_eligible_date_formatted' => $oldestEligibleDateFormatted,
        ];
    }

    /**
     * Retrieve recent execution history logs for Admin dashboard.
     */
    public static function getCleanupHistory(int $limit = 15): array
    {
        $limit = max(1, min($limit, 50));
        $rows = Database::fetchAll(
            "SELECT ccl.*, u.`name` AS `admin_name`, u.`username` AS `admin_username`
             FROM `chat_cleanup_logs` ccl
             LEFT JOIN `users` u ON ccl.`admin_user_id` = u.`id`
             ORDER BY ccl.`id` DESC
             LIMIT {$limit}"
        );

        $tz = new DateTimeZone(self::TIMEZONE);
        $history = [];

        foreach ($rows as $r) {
            $dt = new DateTime($r['executed_at'], new DateTimeZone('UTC'));
            $dt->setTimezone($tz);

            $history[] = [
                'id' => (int)$r['id'],
                'executed_at_utc' => $r['executed_at'],
                'executed_at_formatted' => $dt->format('M d, Y h:i A'),
                'executed_by' => $r['executed_by'],
                'admin_name' => $r['admin_name'] ?? null,
                'admin_username' => $r['admin_username'] ?? null,
                'group_messages_deleted' => (int)$r['group_messages_deleted'],
                'supervisor_messages_deleted' => (int)$r['supervisor_messages_deleted'],
                'total_messages_deleted' => (int)$r['group_messages_deleted'] + (int)$r['supervisor_messages_deleted'],
                'attachments_deleted' => (int)$r['attachments_deleted'],
                'status' => $r['status'],
                'error_summary' => $r['error_summary'],
                'duration_seconds' => (float)$r['duration_seconds'],
            ];
        }

        return $history;
    }

    /**
     * Acquire concurrency execution lock.
     */
    private static function acquireLock(): bool
    {
        try {
            $acquired = (int)Database::fetchColumn("SELECT GET_LOCK('gradtrack_chat_retention_lock', 2)");
            if ($acquired !== 1) {
                return false;
            }

            // Also check app_settings running timestamp for redundancy
            $runningSince = (string)SettingsService::get('chat_retention_running_since', '');
            if (!empty($runningSince)) {
                $elapsed = time() - strtotime($runningSince);
                if ($elapsed < 600) { // Lock active if < 10 mins old
                    Database::execute("SELECT RELEASE_LOCK('gradtrack_chat_retention_lock')");
                    return false;
                }
            }

            Database::execute(
                "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_at`)
                 VALUES ('chat_retention_running_since', ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = UTC_TIMESTAMP()",
                [gmdate('Y-m-d H:i:s')]
            );

            return true;
        } catch (Throwable $e) {
            Logger::error("Failed to acquire chat retention lock: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Release concurrency execution lock.
     */
    private static function releaseLock(): void
    {
        try {
            Database::execute(
                "UPDATE `app_settings` SET `setting_value` = '' WHERE `setting_key` = 'chat_retention_running_since'"
            );
            Database::execute("SELECT RELEASE_LOCK('gradtrack_chat_retention_lock')");
        } catch (Throwable $e) {
            Logger::error("Error releasing chat retention lock: " . $e->getMessage());
        }
    }

    /**
     * Execute chat retention cleanup:
     * - Deletes expired messages in controlled batches.
     * - Safely purges unreferenced file attachments from disk and stored_files.
     * - Preserves academic files, foreign keys, unexpired messages, and conversation structure.
     *
     * @param string $executedBy 'scheduler' or 'admin'
     * @param int|null $adminId Optional ID of admin who manually triggered cleanup
     * @param int $batchSize Messages processed per transaction batch
     * @return array Summary of cleanup operations
     */
    public static function runCleanup(
        string $executedBy = 'scheduler',
        ?int $adminId = null,
        int $batchSize = self::DEFAULT_BATCH_SIZE
    ): array {
        $startTime = microtime(true);
        $settings = self::getSettings();

        // If automated scheduler, check master enabled switch
        if ($executedBy === 'scheduler' && !$settings['enabled']) {
            return [
                'status' => 'skipped',
                'message' => 'Automatic chat message retention is currently disabled by Admin.',
                'group_deleted' => 0,
                'supervisor_deleted' => 0,
                'total_deleted' => 0,
                'attachments_deleted' => 0,
                'files_unlinked' => 0,
                'duration_seconds' => 0.0,
            ];
        }

        // If both retention policies are set to 'never', nothing is eligible
        if ($settings['group_days'] === 'never' && $settings['supervisor_days'] === 'never') {
            return [
                'status' => 'skipped',
                'message' => 'Both Group Chat and Supervisor Chat retention durations are set to Never Auto Delete.',
                'group_deleted' => 0,
                'supervisor_deleted' => 0,
                'total_deleted' => 0,
                'attachments_deleted' => 0,
                'files_unlinked' => 0,
                'duration_seconds' => 0.0,
            ];
        }

        if (!self::acquireLock()) {
            return [
                'status' => 'skipped',
                'message' => 'Another chat cleanup process is currently running. Execution skipped to prevent lock contention.',
                'group_deleted' => 0,
                'supervisor_deleted' => 0,
                'total_deleted' => 0,
                'attachments_deleted' => 0,
                'files_unlinked' => 0,
                'duration_seconds' => 0.0,
            ];
        }

        $grpCutoff = self::getCutoffUtc($settings['group_days']);
        $supCutoff = self::getCutoffUtc($settings['supervisor_days']);

        $groupDeleted = 0;
        $supervisorDeleted = 0;
        $attachmentsDeleted = 0;
        $filesUnlinked = 0;
        $errors = [];
        $batchCount = 0;

        $attachmentStorageDir = ChatService::getAttachmentStorageDir();

        try {
            while ($batchCount < self::MAX_BATCHES_PER_RUN) {
                $batchCount++;

                // 1. Fetch next batch of expired message IDs
                $candidateRows = [];

                if ($grpCutoff !== null) {
                    $grpRows = Database::fetchAll(
                        "SELECT cm.`id`, 'group_chat' AS `type`
                         FROM `chat_messages` cm
                         JOIN `chat_conversations` cc ON cm.`conversation_id` = cc.`id`
                         WHERE cc.`type` = 'group_chat' AND cm.`created_at` < ?
                         ORDER BY cm.`id` ASC
                         LIMIT {$batchSize}",
                        [$grpCutoff]
                    );
                    $candidateRows = array_merge($candidateRows, $grpRows);
                }

                $remainingLimit = max(1, $batchSize - count($candidateRows));
                if ($supCutoff !== null && $remainingLimit > 0) {
                    $supRows = Database::fetchAll(
                        "SELECT cm.`id`, 'leader_supervisor' AS `type`
                         FROM `chat_messages` cm
                         JOIN `chat_conversations` cc ON cm.`conversation_id` = cc.`id`
                         WHERE cc.`type` = 'leader_supervisor' AND cm.`created_at` < ?
                         ORDER BY cm.`id` ASC
                         LIMIT {$remainingLimit}",
                        [$supCutoff]
                    );
                    $candidateRows = array_merge($candidateRows, $supRows);
                }

                if (empty($candidateRows)) {
                    // No more eligible messages to delete
                    break;
                }

                $batchMsgIds = array_map(fn($r) => (int)$r['id'], $candidateRows);
                $batchGrpIds = array_values(array_map(fn($r) => (int)$r['id'], array_filter($candidateRows, fn($r) => $r['type'] === 'group_chat')));
                $batchSupIds = array_values(array_map(fn($r) => (int)$r['id'], array_filter($candidateRows, fn($r) => $r['type'] === 'leader_supervisor')));

                $inPlaceholders = implode(',', array_fill(0, count($batchMsgIds), '?'));

                // 2. Inspect attachments associated with these messages
                $attachments = Database::fetchAll(
                    "SELECT ca.`id` AS `attachment_id`, ca.`message_id`, ca.`stored_file_id`, sf.`disk_key`
                     FROM `chat_attachments` ca
                     JOIN `stored_files` sf ON ca.`stored_file_id` = sf.`id`
                     WHERE ca.`message_id` IN ({$inPlaceholders})",
                    $batchMsgIds
                );

                $storedFilesToPurge = [];
                $diskFilesToUnlink = [];

                if (!empty($attachments)) {
                    foreach ($attachments as $att) {
                        $storedFileId = (int)$att['stored_file_id'];
                        $diskKey = (string)$att['disk_key'];

                        if (isset($storedFilesToPurge[$storedFileId])) {
                            continue;
                        }

                        // Check external references across all academic modules:
                        // A. Other chat messages NOT in current deletion batch
                        $otherChatRefs = (int)Database::fetchColumn(
                            "SELECT COUNT(*) FROM `chat_attachments` 
                             WHERE `stored_file_id` = ? AND `message_id` NOT IN ({$inPlaceholders})",
                            array_merge([$storedFileId], $batchMsgIds)
                        );
                        if ($otherChatRefs > 0) {
                            continue;
                        }

                        // B. Academic Proposal Versions
                        $proposalRefs = (int)Database::fetchColumn(
                            "SELECT COUNT(*) FROM `proposal_versions` WHERE `file_id` = ?",
                            [$storedFileId]
                        );
                        if ($proposalRefs > 0) {
                            continue;
                        }

                        // C. Weekly Task Submissions
                        $taskRefs = (int)Database::fetchColumn(
                            "SELECT COUNT(*) FROM `task_submissions` WHERE `evidence_file_id` = ?",
                            [$storedFileId]
                        );
                        if ($taskRefs > 0) {
                            continue;
                        }

                        // D. Weekly Report Multi-Attachments
                        $reportRefs = (int)Database::fetchColumn(
                            "SELECT COUNT(*) FROM `weekly_report_attachments` WHERE `file_id` = ?",
                            [$storedFileId]
                        );
                        if ($reportRefs > 0) {
                            continue;
                        }

                        // E. Final Documentation Versions
                        $thesisRefs = (int)Database::fetchColumn(
                            "SELECT COUNT(*) FROM `thesis_versions` WHERE `file_id` = ?",
                            [$storedFileId]
                        );
                        if ($thesisRefs > 0) {
                            continue;
                        }

                        // Completely unreferenced by any academic record or other chat: safe to purge
                        $storedFilesToPurge[$storedFileId] = true;
                        if (!empty($diskKey)) {
                            $diskFilesToUnlink[] = $diskKey;
                        }
                    }
                }

                // 3. Execute atomic deletion within transaction
                Database::beginTransaction();
                try {
                    // Delete chat attachments
                    Database::execute(
                        "DELETE FROM `chat_attachments` WHERE `message_id` IN ({$inPlaceholders})",
                        $batchMsgIds
                    );

                    // Delete dependent receipt records
                    Database::execute(
                        "DELETE FROM `chat_message_receipts` WHERE `message_id` IN ({$inPlaceholders})",
                        $batchMsgIds
                    );

                    // Delete stored_files records that have 0 references
                    if (!empty($storedFilesToPurge)) {
                        $purgeIds = array_keys($storedFilesToPurge);
                        $purgePlaceholders = implode(',', array_fill(0, count($purgeIds), '?'));
                        Database::execute(
                            "DELETE FROM `stored_files` WHERE `id` IN ({$purgePlaceholders})",
                            $purgeIds
                        );
                    }

                    // Delete chat messages
                    Database::execute(
                        "DELETE FROM `chat_messages` WHERE `id` IN ({$inPlaceholders})",
                        $batchMsgIds
                    );

                    Database::commit();

                    // 4. Safely unlink physical disk files AFTER DB commit
                    foreach ($diskFilesToUnlink as $dKey) {
                        $safeName = basename($dKey);
                        $filePath = $attachmentStorageDir . '/' . $safeName;
                        if (file_exists($filePath) && is_file($filePath)) {
                            if (@unlink($filePath)) {
                                $filesUnlinked++;
                            }
                        }
                    }

                    $groupDeleted += count($batchGrpIds);
                    $supervisorDeleted += count($batchSupIds);
                    $attachmentsDeleted += count($attachments);

                } catch (Throwable $batchError) {
                    Database::rollBack();
                    $errors[] = "Batch #{$batchCount} failed: " . $batchError->getMessage();
                    Logger::error("Chat retention cleanup batch failure: " . $batchError->getMessage());
                    break; // Stop loop on failure to preserve consistency
                }
            }
        } catch (Throwable $e) {
            $errors[] = "Cleanup failure: " . $e->getMessage();
            Logger::error("Chat retention process fatal error: " . $e->getMessage());
        } finally {
            self::releaseLock();
        }

        $duration = round(microtime(true) - $startTime, 2);
        $totalDeleted = $groupDeleted + $supervisorDeleted;

        $status = 'success';
        if (!empty($errors)) {
            $status = ($totalDeleted > 0) ? 'partial' : 'failed';
        }

        $errorSummary = !empty($errors) ? implode('; ', $errors) : null;
        $summaryText = "Deleted {$groupDeleted} group message(s), {$supervisorDeleted} supervisor message(s), {$attachmentsDeleted} attachment(s) ({$filesUnlinked} file(s) removed) in {$duration}s.";

        // Record execution history
        try {
            Database::execute(
                "INSERT INTO `chat_cleanup_logs` 
                 (`executed_at`, `executed_by`, `admin_user_id`, `group_messages_deleted`, `supervisor_messages_deleted`, `attachments_deleted`, `status`, `error_summary`, `duration_seconds`)
                 VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $executedBy,
                    $adminId,
                    $groupDeleted,
                    $supervisorDeleted,
                    $attachmentsDeleted,
                    $status,
                    $errorSummary,
                    $duration
                ]
            );

            // Update app_settings operational state
            $now = gmdate('Y-m-d H:i:s');
            $statusToSave = [
                'chat_retention_last_run_at' => $now,
                'chat_retention_last_run_status' => $status,
                'chat_retention_last_run_summary' => $summaryText,
            ];

            foreach ($statusToSave as $k => $v) {
                Database::execute(
                    "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_at`)
                     VALUES (?, ?, UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = UTC_TIMESTAMP()",
                    [$k, $v]
                );
            }
        } catch (Throwable $logErr) {
            Logger::error("Failed to persist chat retention execution log: " . $logErr->getMessage());
        }

        return [
            'status' => $status,
            'message' => $summaryText,
            'group_deleted' => $groupDeleted,
            'supervisor_deleted' => $supervisorDeleted,
            'total_deleted' => $totalDeleted,
            'attachments_deleted' => $attachmentsDeleted,
            'files_unlinked' => $filesUnlinked,
            'duration_seconds' => $duration,
            'errors' => $errors,
        ];
    }

    /**
     * Check if scheduled chat retention cleanup is due (runs at most once every 24 hours)
     * and invoke cleanup safely without delaying background email processing.
     */
    public static function runScheduledCleanupIfDue(): ?array
    {
        try {
            $settings = self::getSettings();
            if (!$settings['enabled']) {
                return null;
            }

            if ($settings['group_days'] === 'never' && $settings['supervisor_days'] === 'never') {
                return null;
            }

            $lastRun = $settings['last_run_at'];
            if (!empty($lastRun)) {
                $lastTime = strtotime($lastRun);
                // If last execution was less than 23 hours ago, skip
                if ($lastTime > 0 && (time() - $lastTime) < 82800) {
                    return null;
                }
            }

            return self::runCleanup('scheduler');
        } catch (Throwable $e) {
            Logger::error("Error in runScheduledCleanupIfDue: " . $e->getMessage());
            return null;
        }
    }
}
