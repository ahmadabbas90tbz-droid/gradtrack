<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use RuntimeException;
use DateTime;
use DateTimeZone;

/**
 * ProposalDeadlineService
 *
 * Implements:
 * 1. Common initial proposal deadline per supervisor (applies to all assigned group leaders and solo students)
 * 2. Mandatory rejection reason & new resubmission deadline on proposal rejection (unlimited cycles)
 * 3. Authoritative backend deadline enforcement and countdown calculations
 * 4. Automatic email reminders exactly 3 days and 1 day before every active deadline
 */
class ProposalDeadlineService
{
    private const APP_TIMEZONE = 'Asia/Karachi';

    /**
     * Runtime self-healing table initialization.
     * Ensures required tables exist without manual SQL intervention.
     */
    public static function ensureDeadlineSchema(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        try {
            $tableExists = Database::fetchOne("SHOW TABLES LIKE 'supervisor_proposal_deadlines'");
            if (!$tableExists) {
                Database::execute("
                    CREATE TABLE IF NOT EXISTS `supervisor_proposal_deadlines` (
                        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `supervisor_id` BIGINT UNSIGNED NOT NULL UNIQUE,
                        `deadline_at` DATETIME NOT NULL,
                        `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi',
                        `notes` TEXT NULL,
                        `created_by` BIGINT UNSIGNED NOT NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_spd_deadline` (`deadline_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            $resubExists = Database::fetchOne("SHOW TABLES LIKE 'proposal_resubmission_deadlines'");
            if (!$resubExists) {
                Database::execute("
                    CREATE TABLE IF NOT EXISTS `proposal_resubmission_deadlines` (
                        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `proposal_id` BIGINT UNSIGNED NOT NULL,
                        `proposal_version_id` BIGINT UNSIGNED NOT NULL,
                        `supervisor_id` BIGINT UNSIGNED NOT NULL,
                        `deadline_at` DATETIME NOT NULL,
                        `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi',
                        `rejection_reason` TEXT NOT NULL,
                        `cycle_number` INT UNSIGNED NOT NULL DEFAULT 1,
                        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_prd_proposal` (`proposal_id`),
                        INDEX `idx_prd_active` (`proposal_id`, `is_active`),
                        INDEX `idx_prd_deadline` (`deadline_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            $histExists = Database::fetchOne("SHOW TABLES LIKE 'proposal_deadline_history'");
            if (!$histExists) {
                Database::execute("
                    CREATE TABLE IF NOT EXISTS `proposal_deadline_history` (
                        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `deadline_type` ENUM('initial', 'resubmission') NOT NULL,
                        `supervisor_id` BIGINT UNSIGNED NOT NULL,
                        `proposal_id` BIGINT UNSIGNED NULL,
                        `previous_deadline_at` DATETIME NULL,
                        `new_deadline_at` DATETIME NOT NULL,
                        `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi',
                        `reason_or_notes` TEXT NULL,
                        `affected_count` INT UNSIGNED NOT NULL DEFAULT 0,
                        `ip_address` VARCHAR(45) NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX `idx_pdh_supervisor` (`supervisor_id`),
                        INDEX `idx_pdh_proposal` (`proposal_id`),
                        INDEX `idx_pdh_created` (`created_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            $remExists = Database::fetchOne("SHOW TABLES LIKE 'proposal_deadline_reminders'");
            if (!$remExists) {
                Database::execute("
                    CREATE TABLE IF NOT EXISTS `proposal_deadline_reminders` (
                        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `deadline_type` ENUM('initial', 'resubmission') NOT NULL,
                        `reference_id` BIGINT UNSIGNED NOT NULL,
                        `proposal_id` BIGINT UNSIGNED NULL,
                        `recipient_id` BIGINT UNSIGNED NOT NULL,
                        `recipient_role` ENUM('leader', 'solo') NOT NULL DEFAULT 'leader',
                        `recipient_email` VARCHAR(255) NOT NULL,
                        `reminder_type` ENUM('3_days', '1_day') NOT NULL,
                        `deadline_at` DATETIME NOT NULL,
                        `scheduled_for` DATETIME NOT NULL,
                        `sent_at` DATETIME NULL,
                        `status` ENUM('pending', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
                        `idempotency_key` VARCHAR(191) NOT NULL UNIQUE,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_pdr_recipient` (`recipient_id`),
                        INDEX `idx_pdr_status` (`status`, `scheduled_for`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            $checked = true;
        } catch (\Throwable $e) {
            Logger::error("[ProposalDeadlineService::ensureDeadlineSchema] " . $e->getMessage());
        }
    }

    /**
     * Get supervisor's active common initial proposal submission deadline.
     */
    public static function getSupervisorCommonDeadline(int $supervisorId): ?array
    {
        self::ensureDeadlineSchema();

        $deadline = Database::fetchOne(
            "SELECT spd.*, u.`name` AS `supervisor_name`, u.`email` AS `supervisor_email`
             FROM `supervisor_proposal_deadlines` spd
             JOIN `users` u ON spd.`supervisor_id` = u.`id`
             WHERE spd.`supervisor_id` = ?
             LIMIT 1",
            [$supervisorId]
        );

        $counts = self::getSupervisorCoveredCounts($supervisorId);

        if (!$deadline) {
            return [
                'has_deadline' => false,
                'supervisor_id' => $supervisorId,
                'status' => 'not_set',
                'covered_groups_count' => $counts['groups_count'],
                'covered_solo_count' => $counts['solo_count'],
                'covered_total_count' => $counts['total_count'],
            ];
        }

        $now = new DateTime('now', new DateTimeZone(self::APP_TIMEZONE));
        $dl = new DateTime($deadline['deadline_at'], new DateTimeZone($deadline['timezone'] ?: self::APP_TIMEZONE));

        $remainingSeconds = $dl->getTimestamp() - $now->getTimestamp();
        $isExpired = $remainingSeconds <= 0;

        return array_merge($deadline, [
            'has_deadline' => true,
            'is_expired' => $isExpired,
            'status' => $isExpired ? 'expired' : 'active',
            'remaining_seconds' => max(0, $remainingSeconds),
            'deadline_iso' => $dl->format('c'),
            'deadline_formatted' => $dl->format('M d, Y · h:i A') . ' PKT',
            'deadline_input_val' => $dl->format('Y-m-d\TH:i'),
            'covered_groups_count' => $counts['groups_count'],
            'covered_solo_count' => $counts['solo_count'],
            'covered_total_count' => $counts['total_count'],
        ]);
    }

    /**
     * Count covered groups and solo students under supervisor.
     */
    public static function getSupervisorCoveredCounts(int $supervisorId): array
    {
        // 1. Covered actual groups (primary supervisor or class primary supervisor)
        $groupsCountRow = Database::fetchOne(
            "SELECT COUNT(DISTINCT fg.`id`) AS `cnt`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE (fg.`supervisor_id` = ? OR (fg.`supervisor_id` IS NULL AND fc.`primary_supervisor_id` = ?))
               AND fg.`status` != 'archived'
               AND fg.`leader_student_id` IS NOT NULL",
            [$supervisorId, $supervisorId]
        );
        $groupsCount = (int)($groupsCountRow['cnt'] ?? 0);

        // 2. Covered solo students
        $soloCount = 0;
        try {
            $soloRow = Database::fetchOne(
                "SELECT COUNT(DISTINCT sp.`id`) AS `cnt`
                 FROM `solo_projects` sp
                 JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                 WHERE (sp.`supervisor_id` = ? OR (sp.`supervisor_id` IS NULL AND fc.`primary_supervisor_id` = ?))
                   AND sp.`status` != 'archived'",
                [$supervisorId, $supervisorId]
            );
            $soloCount = (int)($soloRow['cnt'] ?? 0);
        } catch (\Throwable $e) {
            $soloCount = 0;
        }

        return [
            'groups_count' => $groupsCount,
            'solo_count' => $soloCount,
            'total_count' => $groupsCount + $soloCount,
        ];
    }

    /**
     * Set, update, or extend the supervisor's common initial proposal submission deadline.
     */
    public static function setSupervisorCommonDeadline(int $supervisorId, string $deadlineAtStr, ?string $notes = null): array
    {
        self::ensureDeadlineSchema();

        $tz = new DateTimeZone(self::APP_TIMEZONE);
        $now = new DateTime('now', $tz);

        // Normalize input string
        $cleanDateStr = str_replace('T', ' ', trim($deadlineAtStr));
        if (strlen($cleanDateStr) === 16) {
            $cleanDateStr .= ':00'; // Append seconds if missing from datetime-local input
        }

        $dl = DateTime::createFromFormat('Y-m-d H:i:s', $cleanDateStr, $tz);
        if (!$dl) {
            try {
                $dl = new DateTime($deadlineAtStr, $tz);
            } catch (\Throwable $e) {
                throw new RuntimeException("Invalid deadline format. Please provide a valid date and time.");
            }
        }

        if ($dl->getTimestamp() <= $now->getTimestamp()) {
            throw new RuntimeException("The proposal submission deadline must be set to a future date and time.");
        }

        $formattedDeadlineAt = $dl->format('Y-m-d H:i:s');
        $existing = Database::fetchOne(
            "SELECT * FROM `supervisor_proposal_deadlines` WHERE `supervisor_id` = ?",
            [$supervisorId]
        );

        $previousDeadlineAt = $existing['deadline_at'] ?? null;
        $isUpdate = !empty($existing);

        Database::beginTransaction();
        try {
            if ($isUpdate) {
                Database::execute(
                    "UPDATE `supervisor_proposal_deadlines`
                     SET `deadline_at` = ?, `timezone` = ?, `notes` = ?, `updated_at` = UTC_TIMESTAMP()
                     WHERE `supervisor_id` = ?",
                    [$formattedDeadlineAt, self::APP_TIMEZONE, $notes, $supervisorId]
                );
                $spdId = (int)$existing['id'];
            } else {
                Database::execute(
                    "INSERT INTO `supervisor_proposal_deadlines`
                     (`supervisor_id`, `deadline_at`, `timezone`, `notes`, `created_by`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [$supervisorId, $formattedDeadlineAt, self::APP_TIMEZONE, $notes, $supervisorId]
                );
                $spdId = (int)Database::lastInsertId();
            }

            // Fetch all eligible recipients (Group Leaders and Solo Students)
            $recipients = self::getSupervisorCoveredRecipients($supervisorId);
            $affectedCount = count($recipients);

            // Record into audit history
            Database::execute(
                "INSERT INTO `proposal_deadline_history`
                 (`deadline_type`, `supervisor_id`, `proposal_id`, `previous_deadline_at`, `new_deadline_at`, `timezone`, `reason_or_notes`, `affected_count`, `ip_address`, `created_at`)
                 VALUES ('initial', ?, NULL, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                [
                    $supervisorId,
                    $previousDeadlineAt,
                    $formattedDeadlineAt,
                    self::APP_TIMEZONE,
                    $notes,
                    $affectedCount,
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // Fetch supervisor info for notification
            $supervisor = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorId]);
            $supervisorName = $supervisor['name'] ?? 'Assigned Supervisor';

            $deadlineData = [
                'deadline_id' => $spdId,
                'deadline_at' => $formattedDeadlineAt,
                'deadline_formatted' => $dl->format('F d, Y · h:i A') . ' PKT',
                'timezone' => self::APP_TIMEZONE,
                'notes' => $notes,
                'supervisor_name' => $supervisorName,
                'is_update' => $isUpdate,
                'previous_deadline' => $previousDeadlineAt ? (new DateTime($previousDeadlineAt, $tz))->format('M d, Y · h:i A') . ' PKT' : null,
            ];

            // In-app notifications & email dispatch to authorized recipients
            foreach ($recipients as $recipient) {
                // In-app notification
                $notifTitle = $isUpdate ? "Proposal Deadline Updated" : "Initial Proposal Deadline Set";
                $notifBody = $isUpdate
                    ? "Supervisor {$supervisorName} has updated the FYP proposal submission deadline to {$deadlineData['deadline_formatted']}."
                    : "Supervisor {$supervisorName} has set the FYP proposal submission deadline to {$deadlineData['deadline_formatted']}.";

                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'proposal_deadline', ?, ?)",
                    [(int)$recipient['user_id'], $notifTitle, $notifBody]
                );

                // Send / Enqueue Email
                try {
                    ProposalNotificationService::notifyDeadlineAssigned($recipient, $deadlineData, $isUpdate);
                } catch (\Throwable $emailErr) {
                    Logger::error("[ProposalDeadlineService::setSupervisorCommonDeadline Email Error] " . $emailErr->getMessage());
                }
            }

            // Cancel any previously scheduled reminders that are now outdated
            if ($isUpdate) {
                Database::execute(
                    "UPDATE `proposal_deadline_reminders`
                     SET `status` = 'cancelled'
                     WHERE `deadline_type` = 'initial' AND `reference_id` = ? AND `status` = 'pending'",
                    [$spdId]
                );
            }

            Database::commit();

            return [
                'success' => true,
                'is_update' => $isUpdate,
                'deadline_at' => $formattedDeadlineAt,
                'deadline_formatted' => $deadlineData['deadline_formatted'],
                'affected_count' => $affectedCount,
                'message' => $isUpdate
                    ? "Proposal submission deadline extended to {$deadlineData['deadline_formatted']}. All {$affectedCount} covered group leader(s) and solo student(s) have been notified."
                    : "Proposal submission deadline set to {$deadlineData['deadline_formatted']}. All {$affectedCount} covered group leader(s) and solo student(s) have been notified.",
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            Logger::error("[ProposalDeadlineService::setSupervisorCommonDeadline] " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Resolves all covered recipients (Group Leaders and Solo Students) assigned to a supervisor.
     */
    public static function getSupervisorCoveredRecipients(int $supervisorId): array
    {
        $recipients = [];

        // 1. Group Leaders
        $groups = Database::fetchAll(
            "SELECT fg.`id` AS `group_id`, fg.`title` AS `group_name`, fg.`group_code`,
                    u.`id` AS `user_id`, u.`name` AS `user_name`, u.`email` AS `user_email`,
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             JOIN `users` u ON fg.`leader_student_id` = u.`id`
             WHERE (fg.`supervisor_id` = ? OR (fg.`supervisor_id` IS NULL AND fc.`primary_supervisor_id` = ?))
               AND fg.`status` != 'archived'
               AND u.`status` != 'suspended'",
            [$supervisorId, $supervisorId]
        );

        foreach ($groups as $g) {
            $recipients[] = [
                'user_id' => (int)$g['user_id'],
                'name' => $g['user_name'],
                'email' => $g['user_email'],
                'role' => 'leader',
                'group_id' => (int)$g['group_id'],
                'group_name' => $g['group_name'] ?: 'FYP Group ' . $g['group_code'],
                'group_code' => $g['group_code'],
                'class_name' => $g['class_name'],
            ];
        }

        // 2. Solo Students
        try {
            $solo = Database::fetchAll(
                "SELECT sp.`id` AS `solo_project_id`, sp.`title` AS `project_title`,
                        u.`id` AS `user_id`, u.`name` AS `user_name`, u.`email` AS `user_email`,
                        fc.`id` AS `class_id`, fc.`name` AS `class_name`
                 FROM `solo_projects` sp
                 JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                 JOIN `users` u ON sp.`student_id` = u.`id`
                 WHERE (sp.`supervisor_id` = ? OR (sp.`supervisor_id` IS NULL AND fc.`primary_supervisor_id` = ?))
                   AND sp.`status` != 'archived'
                   AND u.`status` != 'suspended'",
                [$supervisorId, $supervisorId]
            );

            foreach ($solo as $s) {
                $recipients[] = [
                    'user_id' => (int)$s['user_id'],
                    'name' => $s['user_name'],
                    'email' => $s['user_email'],
                    'role' => 'solo',
                    'solo_project_id' => (int)$s['solo_project_id'],
                    'group_name' => 'Solo Project: ' . ($s['project_title'] ?: $s['user_name']),
                    'group_code' => 'SOLO',
                    'class_name' => $s['class_name'],
                ];
            }
        } catch (\Throwable $e) {
            // Solo projects table may be empty or not queried
        }

        return $recipients;
    }

    /**
     * Get active proposal deadline and enforcement details for a specific student.
     * Evaluates whether initial deadline or resubmission deadline is active.
     */
    public static function getStudentActiveProposalDeadline(int $studentId): array
    {
        self::ensureDeadlineSchema();

        $tz = new DateTimeZone(self::APP_TIMEZONE);
        $now = new DateTime('now', $tz);

        // 1. Find if student is in a group or solo project
        $groupMember = Database::fetchOne(
            "SELECT gm.`group_id`, gm.`is_active`, fg.`leader_student_id`, fg.`supervisor_id`, fg.`title` AS `group_name`,
                    fc.`primary_supervisor_id`, fc.`name` AS `class_name`,
                    p.`id` AS `proposal_id`, p.`status` AS `proposal_status`, p.`current_version_id`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `proposals` p ON p.`group_id` = fg.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1 AND fg.`status` != 'archived'
             LIMIT 1",
            [$studentId]
        );

        $soloProject = null;
        if (!$groupMember) {
            try {
                $soloProject = Database::fetchOne(
                    "SELECT sp.`id` AS `solo_project_id`, sp.`supervisor_id`, sp.`title` AS `project_title`,
                            fc.`primary_supervisor_id`, fc.`name` AS `class_name`,
                            p.`id` AS `proposal_id`, p.`status` AS `proposal_status`, p.`current_version_id`
                     FROM `solo_projects` sp
                     JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                     LEFT JOIN `proposals` p ON p.`solo_project_id` = sp.`id`
                     WHERE sp.`student_id` = ? AND sp.`status` != 'archived'
                     LIMIT 1",
                    [$studentId]
                );
            } catch (\Throwable $e) {}
        }

        if (!$groupMember && !$soloProject) {
            return [
                'has_deadline' => false,
                'can_submit' => false,
                'reason' => 'not_assigned',
                'message' => 'You must belong to an FYP group or be registered as a solo student to access proposal submission.',
            ];
        }

        $isSolo = !empty($soloProject);
        $isLeader = $isSolo || ((int)($groupMember['leader_student_id'] ?? 0) === $studentId);
        $proposalId = (int)($isSolo ? ($soloProject['proposal_id'] ?? 0) : ($groupMember['proposal_id'] ?? 0));
        $proposalStatus = (string)($isSolo ? ($soloProject['proposal_status'] ?? 'not_submitted') : ($groupMember['proposal_status'] ?? 'not_submitted'));
        $supervisorId = (int)($isSolo
            ? ($soloProject['supervisor_id'] ?: $soloProject['primary_supervisor_id'])
            : ($groupMember['supervisor_id'] ?: $groupMember['primary_supervisor_id']));

        // Fetch supervisor display name
        $supervisor = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorId]);
        $supervisorName = $supervisor['name'] ?? 'Assigned Supervisor';

        // CASE 1: Proposal is officially Approved
        if ($proposalStatus === 'approved') {
            return [
                'has_deadline' => false,
                'is_approved' => true,
                'is_pending_review' => false,
                'can_submit' => false,
                'deadline_type' => 'approved',
                'status' => 'approved',
                'supervisor_name' => $supervisorName,
                'message' => 'Your FYP proposal has been officially approved. Weekly task creation and project timeline are unlocked.',
            ];
        }

        // CASE 2: Proposal is Pending Supervisor Review
        if ($proposalStatus === 'pending_review') {
            return [
                'has_deadline' => false,
                'is_approved' => false,
                'is_pending_review' => true,
                'can_submit' => false,
                'deadline_type' => 'pending_review',
                'status' => 'pending_review',
                'supervisor_name' => $supervisorName,
                'message' => 'Your proposal is currently under supervisor review. Submission is locked until your supervisor provides feedback.',
            ];
        }

        // CASE 3: Proposal is Rejected (Revision Requested) -> Check Resubmission Deadline
        if ($proposalStatus === 'rejected') {
            $resubDeadline = null;
            if ($proposalId > 0) {
                $resubDeadline = Database::fetchOne(
                    "SELECT prd.*, pv.`version_no`
                     FROM `proposal_resubmission_deadlines` prd
                     LEFT JOIN `proposal_versions` pv ON prd.`proposal_version_id` = pv.`id`
                     WHERE prd.`proposal_id` = ? AND prd.`is_active` = 1
                     ORDER BY prd.`id` DESC
                     LIMIT 1",
                    [$proposalId]
                );
            }

            if ($resubDeadline) {
                $dl = new DateTime($resubDeadline['deadline_at'], new DateTimeZone($resubDeadline['timezone'] ?: self::APP_TIMEZONE));
                $remainingSeconds = $dl->getTimestamp() - $now->getTimestamp();
                $isExpired = $remainingSeconds <= 0;

                return [
                    'has_deadline' => true,
                    'deadline_type' => 'resubmission',
                    'deadline_id' => (int)$resubDeadline['id'],
                    'cycle_number' => (int)$resubDeadline['cycle_number'],
                    'rejection_reason' => $resubDeadline['rejection_reason'],
                    'deadline_at' => $resubDeadline['deadline_at'],
                    'deadline_iso' => $dl->format('c'),
                    'deadline_formatted' => $dl->format('M d, Y · h:i A') . ' PKT',
                    'is_expired' => $isExpired,
                    'remaining_seconds' => max(0, $remainingSeconds),
                    'can_submit' => $isLeader && !$isExpired,
                    'is_leader' => $isLeader,
                    'is_solo' => $isSolo,
                    'supervisor_name' => $supervisorName,
                    'status' => $isExpired ? 'expired' : 'active',
                    'message' => $isExpired
                        ? "Resubmission deadline expired on " . $dl->format('M d, Y · h:i A') . " PKT. Resubmissions are closed. Contact your supervisor for a deadline extension."
                        : "Revised proposal resubmission deadline: " . $dl->format('M d, Y · h:i A') . " PKT.",
                ];
            }

            // Fallback if supervisor rejected without recording a resubmission deadline
            return [
                'has_deadline' => false,
                'deadline_type' => 'resubmission_pending',
                'can_submit' => $isLeader,
                'is_expired' => false,
                'is_leader' => $isLeader,
                'is_solo' => $isSolo,
                'supervisor_name' => $supervisorName,
                'status' => 'pending_deadline',
                'message' => 'Proposal requires revision. Please check your supervisor\'s feedback and resubmit.',
            ];
        }

        // CASE 4: Proposal is not_submitted or draft -> Check Supervisor's Common Initial Deadline
        $initialDeadline = Database::fetchOne(
            "SELECT * FROM `supervisor_proposal_deadlines` WHERE `supervisor_id` = ? LIMIT 1",
            [$supervisorId]
        );

        if (!$initialDeadline) {
            return [
                'has_deadline' => false,
                'deadline_type' => 'initial',
                'status' => 'no_deadline_set',
                'can_submit' => $isLeader,
                'is_expired' => false,
                'is_leader' => $isLeader,
                'is_solo' => $isSolo,
                'supervisor_name' => $supervisorName,
                'message' => 'No proposal submission deadline has been set yet by your supervisor.',
            ];
        }

        $dl = new DateTime($initialDeadline['deadline_at'], new DateTimeZone($initialDeadline['timezone'] ?: self::APP_TIMEZONE));
        $remainingSeconds = $dl->getTimestamp() - $now->getTimestamp();
        $isExpired = $remainingSeconds <= 0;

        return [
            'has_deadline' => true,
            'deadline_type' => 'initial',
            'deadline_id' => (int)$initialDeadline['id'],
            'deadline_at' => $initialDeadline['deadline_at'],
            'deadline_iso' => $dl->format('c'),
            'deadline_formatted' => $dl->format('M d, Y · h:i A') . ' PKT',
            'notes' => $initialDeadline['notes'] ?? null,
            'is_expired' => $isExpired,
            'remaining_seconds' => max(0, $remainingSeconds),
            'can_submit' => $isLeader && !$isExpired,
            'is_leader' => $isLeader,
            'is_solo' => $isSolo,
            'supervisor_name' => $supervisorName,
            'status' => $isExpired ? 'expired' : 'active',
            'message' => $isExpired
                ? "Proposal submission deadline expired on " . $dl->format('M d, Y · h:i A') . " PKT. Submissions are closed. Contact your supervisor for a deadline extension."
                : "Initial proposal submission deadline: " . $dl->format('M d, Y · h:i A') . " PKT.",
        ];
    }

    /**
     * Record a new resubmission deadline when a supervisor rejects a proposal.
     * Enforces mandatory rejection reason and future datetime.
     */
    public static function recordRejectionDeadline(
        int $proposalId,
        int $proposalVersionId,
        int $supervisorId,
        string $rejectionReason,
        string $resubmissionDeadlineStr
    ): array {
        self::ensureDeadlineSchema();

        $tz = new DateTimeZone(self::APP_TIMEZONE);
        $now = new DateTime('now', $tz);

        $rejectionReason = trim($rejectionReason);
        if (empty($rejectionReason) || strlen($rejectionReason) < 5) {
            throw new RuntimeException("Rejection reason is mandatory (minimum 5 characters).");
        }

        $cleanDateStr = str_replace('T', ' ', trim($resubmissionDeadlineStr));
        if (strlen($cleanDateStr) === 16) {
            $cleanDateStr .= ':00';
        }

        $dl = DateTime::createFromFormat('Y-m-d H:i:s', $cleanDateStr, $tz);
        if (!$dl) {
            try {
                $dl = new DateTime($resubmissionDeadlineStr, $tz);
            } catch (\Throwable $e) {
                throw new RuntimeException("Invalid resubmission deadline format. Please provide a valid date and time.");
            }
        }

        if ($dl->getTimestamp() <= $now->getTimestamp()) {
            throw new RuntimeException("The resubmission deadline must be set to a future date and time.");
        }

        $formattedDeadlineAt = $dl->format('Y-m-d H:i:s');

        // Deactivate previous active resubmission deadlines for this proposal
        Database::execute(
            "UPDATE `proposal_resubmission_deadlines`
             SET `is_active` = 0
             WHERE `proposal_id` = ?",
            [$proposalId]
        );

        // Calculate cycle number
        $previousCycles = (int)(Database::fetchOne(
            "SELECT COUNT(*) AS `cnt` FROM `proposal_resubmission_deadlines` WHERE `proposal_id` = ?",
            [$proposalId]
        )['cnt'] ?? 0);
        $cycleNumber = $previousCycles + 1;

        // Insert new active resubmission deadline
        Database::execute(
            "INSERT INTO `proposal_resubmission_deadlines`
             (`proposal_id`, `proposal_version_id`, `supervisor_id`, `deadline_at`, `timezone`, `rejection_reason`, `cycle_number`, `is_active`, `created_at`, `updated_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [
                $proposalId,
                $proposalVersionId,
                $supervisorId,
                $formattedDeadlineAt,
                self::APP_TIMEZONE,
                $rejectionReason,
                $cycleNumber
            ]
        );
        $resubId = (int)Database::lastInsertId();

        // Record in audit log
        Database::execute(
            "INSERT INTO `proposal_deadline_history`
             (`deadline_type`, `supervisor_id`, `proposal_id`, `previous_deadline_at`, `new_deadline_at`, `timezone`, `reason_or_notes`, `affected_count`, `ip_address`, `created_at`)
             VALUES ('resubmission', ?, ?, NULL, ?, ?, ?, 1, ?, UTC_TIMESTAMP())",
            [
                $supervisorId,
                $proposalId,
                $formattedDeadlineAt,
                self::APP_TIMEZONE,
                $rejectionReason,
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
            ]
        );

        return [
            'id' => $resubId,
            'cycle_number' => $cycleNumber,
            'deadline_at' => $formattedDeadlineAt,
            'deadline_formatted' => $dl->format('F d, Y · h:i A') . ' PKT',
        ];
    }

    /**
     * Get complete deadline and rejection cycles history for a proposal.
     */
    public static function getProposalDeadlineHistory(int $proposalId): array
    {
        self::ensureDeadlineSchema();

        return Database::fetchAll(
            "SELECT prd.*, u.`name` AS `supervisor_name`, pv.`version_no`
             FROM `proposal_resubmission_deadlines` prd
             JOIN `users` u ON prd.`supervisor_id` = u.`id`
             JOIN `proposal_versions` pv ON prd.`proposal_version_id` = pv.`id`
             WHERE prd.`proposal_id` = ?
             ORDER BY prd.`cycle_number` ASC, prd.`id` ASC",
            [$proposalId]
        );
    }

    /**
     * Process due automated email reminders (3 days before and 1 day before expiration).
     * Designed to be invoked by the CLI scheduled task worker.
     */
    public static function processDueReminders(): array
    {
        self::ensureDeadlineSchema();

        $tz = new DateTimeZone(self::APP_TIMEZONE);
        $now = new DateTime('now', $tz);
        $nowTs = $now->getTimestamp();

        $stats = [
            'checked' => 0,
            'initial_reminders_sent' => 0,
            'resubmission_reminders_sent' => 0,
            'errors' => 0,
        ];

        // 1. Process INITIAL proposal deadline reminders
        $supervisors = Database::fetchAll(
            "SELECT spd.*, u.`name` AS `supervisor_name`, u.`email` AS `supervisor_email`
             FROM `supervisor_proposal_deadlines` spd
             JOIN `users` u ON spd.`supervisor_id` = u.`id`
             WHERE spd.`deadline_at` > UTC_TIMESTAMP()"
        );

        foreach ($supervisors as $spd) {
            $dl = new DateTime($spd['deadline_at'], new DateTimeZone($spd['timezone'] ?: self::APP_TIMEZONE));
            $dlTs = $dl->getTimestamp();
            $secondsRemaining = $dlTs - $nowTs;

            if ($secondsRemaining <= 0) {
                continue; // Deadline has already expired
            }

            // Determine reminder tier:
            // Tier 1: 1 day before (24 hours <= remaining < 48 hours, or under 24 hours if not sent)
            // Tier 2: 3 days before (72 hours <= remaining < 96 hours)
            $tiers = [];
            if ($secondsRemaining <= (24 * 3600)) {
                $tiers[] = '1_day';
            } elseif ($secondsRemaining <= (72 * 3600)) {
                $tiers[] = '3_days';
            }

            if (empty($tiers)) {
                continue;
            }

            $recipients = self::getSupervisorCoveredRecipients((int)$spd['supervisor_id']);

            foreach ($recipients as $recipient) {
                $stats['checked']++;

                // Check proposal status for this recipient: do NOT remind if already submitted or approved!
                $hasSubmitted = false;
                if (!empty($recipient['group_id'])) {
                    $prop = Database::fetchOne(
                        "SELECT `status` FROM `proposals` WHERE `group_id` = ? LIMIT 1",
                        [(int)$recipient['group_id']]
                    );
                    if ($prop && in_array($prop['status'], ['pending_review', 'approved'], true)) {
                        $hasSubmitted = true;
                    }
                } elseif (!empty($recipient['solo_project_id'])) {
                    $prop = Database::fetchOne(
                        "SELECT `status` FROM `proposals` WHERE `solo_project_id` = ? LIMIT 1",
                        [(int)$recipient['solo_project_id']]
                    );
                    if ($prop && in_array($prop['status'], ['pending_review', 'approved'], true)) {
                        $hasSubmitted = true;
                    }
                }

                if ($hasSubmitted) {
                    continue; // Skip: student has already submitted proposal or it's approved
                }

                foreach ($tiers as $tier) {
                    $idempotencyKey = "proposal-rem:init:spd:{$spd['id']}:u:{$recipient['user_id']}:t:{$tier}";

                    $alreadySent = Database::fetchOne(
                        "SELECT `id` FROM `proposal_deadline_reminders` WHERE `idempotency_key` = ? LIMIT 1",
                        [$idempotencyKey]
                    );

                    if ($alreadySent) {
                        continue;
                    }

                    // Enqueue and record reminder
                    try {
                        $deadlineData = [
                            'deadline_type' => 'initial',
                            'deadline_at' => $spd['deadline_at'],
                            'deadline_formatted' => $dl->format('F d, Y · h:i A') . ' PKT',
                            'timezone' => self::APP_TIMEZONE,
                            'notes' => $spd['notes'] ?? null,
                            'supervisor_name' => $spd['supervisor_name'],
                        ];

                        Database::execute(
                            "INSERT INTO `proposal_deadline_reminders`
                             (`deadline_type`, `reference_id`, `proposal_id`, `recipient_id`, `recipient_role`, `recipient_email`, `reminder_type`, `deadline_at`, `scheduled_for`, `sent_at`, `status`, `idempotency_key`, `created_at`, `updated_at`)
                             VALUES ('initial', ?, NULL, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'sent', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                            [
                                (int)$spd['id'],
                                (int)$recipient['user_id'],
                                $recipient['role'] ?? 'leader',
                                $recipient['email'],
                                $tier,
                                $spd['deadline_at'],
                                $idempotencyKey
                            ]
                        );

                        // In-app reminder notification
                        $tierLabel = ($tier === '1_day') ? '1 day' : '3 days';
                        Database::execute(
                            "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                             VALUES (?, 'proposal_deadline_reminder', ?, ?)",
                            [
                                (int)$recipient['user_id'],
                                "Proposal Submission Reminder ({$tierLabel} remaining)",
                                "Reminder: Your FYP proposal submission is due in {$tierLabel} on {$deadlineData['deadline_formatted']}."
                            ]
                        );

                        ProposalNotificationService::notifyDeadlineReminder($recipient, $deadlineData, $tier);
                        $stats['initial_reminders_sent']++;
                    } catch (\Throwable $sendErr) {
                        $stats['errors']++;
                        Logger::error("[processDueReminders Initial Error] " . $sendErr->getMessage());
                    }
                }
            }
        }

        // 2. Process RESUBMISSION deadline reminders
        $resubmissions = Database::fetchAll(
            "SELECT prd.*, p.`group_id`, p.`solo_project_id`, p.`status` AS `proposal_status`,
                    u.`name` AS `supervisor_name`,
                    fg.`title` AS `group_name`, fg.`group_code`, fg.`leader_student_id`,
                    leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                    sp_user.`id` AS `solo_student_id`, sp_user.`name` AS `solo_name`, sp_user.`email` AS `solo_email`
             FROM `proposal_resubmission_deadlines` prd
             JOIN `proposals` p ON prd.`proposal_id` = p.`id`
             JOIN `users` u ON prd.`supervisor_id` = u.`id`
             LEFT JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
             LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
             LEFT JOIN `solo_projects` sp ON p.`solo_project_id` = sp.`id`
             LEFT JOIN `users` sp_user ON sp.`student_id` = sp_user.`id`
             WHERE prd.`is_active` = 1
               AND p.`status` = 'rejected'
               AND prd.`deadline_at` > UTC_TIMESTAMP()"
        );

        foreach ($resubmissions as $resub) {
            $dl = new DateTime($resub['deadline_at'], new DateTimeZone($resub['timezone'] ?: self::APP_TIMEZONE));
            $dlTs = $dl->getTimestamp();
            $secondsRemaining = $dlTs - $nowTs;

            if ($secondsRemaining <= 0) {
                continue;
            }

            $tiers = [];
            if ($secondsRemaining <= (24 * 3600)) {
                $tiers[] = '1_day';
            } elseif ($secondsRemaining <= (72 * 3600)) {
                $tiers[] = '3_days';
            }

            if (empty($tiers)) {
                continue;
            }

            $isSolo = !empty($resub['solo_project_id']);
            $recipientId = (int)($isSolo ? $resub['solo_student_id'] : $resub['leader_student_id']);
            $recipientName = (string)($isSolo ? $resub['solo_name'] : $resub['leader_name']);
            $recipientEmail = (string)($isSolo ? $resub['solo_email'] : $resub['leader_email']);

            if (!$recipientId || empty($recipientEmail)) {
                continue;
            }

            $recipient = [
                'user_id' => $recipientId,
                'name' => $recipientName,
                'email' => $recipientEmail,
                'role' => $isSolo ? 'solo' : 'leader',
                'group_id' => (int)($resub['group_id'] ?? 0),
                'solo_project_id' => (int)($resub['solo_project_id'] ?? 0),
                'group_name' => $resub['group_name'] ?? 'Solo Project',
                'group_code' => $resub['group_code'] ?? 'SOLO',
            ];

            foreach ($tiers as $tier) {
                $idempotencyKey = "proposal-rem:resub:prd:{$resub['id']}:u:{$recipientId}:t:{$tier}";

                $alreadySent = Database::fetchOne(
                    "SELECT `id` FROM `proposal_deadline_reminders` WHERE `idempotency_key` = ? LIMIT 1",
                    [$idempotencyKey]
                );

                if ($alreadySent) {
                    continue;
                }

                try {
                    $deadlineData = [
                        'deadline_type' => 'resubmission',
                        'deadline_at' => $resub['deadline_at'],
                        'deadline_formatted' => $dl->format('F d, Y · h:i A') . ' PKT',
                        'timezone' => self::APP_TIMEZONE,
                        'rejection_reason' => $resub['rejection_reason'],
                        'cycle_number' => (int)$resub['cycle_number'],
                        'supervisor_name' => $resub['supervisor_name'],
                    ];

                    Database::execute(
                        "INSERT INTO `proposal_deadline_reminders`
                         (`deadline_type`, `reference_id`, `proposal_id`, `recipient_id`, `recipient_role`, `recipient_email`, `reminder_type`, `deadline_at`, `scheduled_for`, `sent_at`, `status`, `idempotency_key`, `created_at`, `updated_at`)
                         VALUES ('resubmission', ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'sent', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                        [
                            (int)$resub['id'],
                            (int)$resub['proposal_id'],
                            $recipientId,
                            $recipient['role'],
                            $recipientEmail,
                            $tier,
                            $resub['deadline_at'],
                            $idempotencyKey
                        ]
                    );

                    // In-app reminder notification
                    $tierLabel = ($tier === '1_day') ? '1 day' : '3 days';
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'proposal_deadline_reminder', ?, ?)",
                        [
                            $recipientId,
                            "Proposal Resubmission Reminder ({$tierLabel} remaining)",
                            "Reminder: Your revised FYP proposal submission is due in {$tierLabel} on {$deadlineData['deadline_formatted']}."
                        ]
                    );

                    ProposalNotificationService::notifyDeadlineReminder($recipient, $deadlineData, $tier);
                    $stats['resubmission_reminders_sent']++;
                } catch (\Throwable $sendErr) {
                    $stats['errors']++;
                    Logger::error("[processDueReminders Resubmission Error] " . $sendErr->getMessage());
                }
            }
        }

        return $stats;
    }
}

