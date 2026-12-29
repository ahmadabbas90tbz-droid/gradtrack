<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTime;
use DateTimeZone;
use RuntimeException;

class GroupTaskService
{
    private const TIMEZONE = 'Asia/Karachi';
    private const ALLOWED_EVIDENCE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'pdf', 'txt', 'zip', 'doc', 'docx'];
    private const MAX_FILE_SIZE = 20 * 1024 * 1024; // 20 MB
    private static bool $schemaChecked = false;
    private static bool $lifecycleSchemaChecked = false;

    /**
     * Ensure fyp_groups and group_tasks have timeline and completion lifecycle columns.
     * Backwards-compatible runtime check to protect against pending migration execution.
     */
    public static function ensureTaskLifecycleColumns(): void
    {
        self::ensureTaskApprovalColumns();
        if (self::$lifecycleSchemaChecked) {
            return;
        }
        self::$lifecycleSchemaChecked = true;
        try {
            $colExists = Database::fetchOne("SHOW COLUMNS FROM `fyp_groups` LIKE 'reporting_frequency'");
            if (!$colExists) {
                Database::execute("ALTER TABLE `fyp_groups`
                    ADD COLUMN `reporting_frequency` ENUM('daily', '2_days', '3_days', 'weekly', 'custom') NOT NULL DEFAULT 'weekly' AFTER `target_end_date`,
                    ADD COLUMN `reporting_interval_days` INT UNSIGNED NOT NULL DEFAULT 7 AFTER `reporting_frequency`");
            }
        } catch (\Throwable $e) {}

        try {
            $colExists = Database::fetchOne("SHOW COLUMNS FROM `group_tasks` LIKE 'completion_status'");
            if (!$colExists) {
                Database::execute("ALTER TABLE `group_tasks`
                    ADD COLUMN `completion_status` ENUM('not_submitted', 'pending_review', 'approved', 'rejected') NOT NULL DEFAULT 'not_submitted' AFTER `status`,
                    ADD COLUMN `completion_submitted_at` DATETIME NULL AFTER `completion_status`,
                    ADD COLUMN `completion_submitted_by` BIGINT UNSIGNED NULL AFTER `completion_submitted_at`,
                    ADD COLUMN `completion_proof_file` VARCHAR(255) NULL AFTER `completion_submitted_by`,
                    ADD COLUMN `leader_feedback` TEXT NULL AFTER `completion_proof_file`,
                    ADD COLUMN `leader_reviewed_at` DATETIME NULL AFTER `leader_feedback`,
                    ADD COLUMN `leader_reviewed_by` BIGINT UNSIGNED NULL AFTER `leader_reviewed_at`,
                    ADD COLUMN `original_week_number` INT UNSIGNED NULL AFTER `leader_reviewed_by`,
                    ADD COLUMN `transfer_percentage` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `original_week_number`,
                    ADD COLUMN `transferred_at` DATETIME NULL AFTER `transfer_percentage`,
                    ADD COLUMN `transferred_by` BIGINT UNSIGNED NULL AFTER `transferred_at`,
                    ADD COLUMN `transfer_reason` TEXT NULL AFTER `transferred_by`");
                Database::execute("UPDATE `group_tasks` SET `completion_status` = 'approved' WHERE `status` = 'completed'");
            }
        } catch (\Throwable $e) {}
    }

    /**
     * Ensure group_tasks has mandatory task approval workflow columns.
     * Backwards-compatible runtime check to protect against pending migration execution.
     */
    public static function ensureTaskApprovalColumns(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $colExists = Database::fetchOne("SHOW COLUMNS FROM `group_tasks` LIKE 'approval_status'");
            if (!$colExists) {
                Database::execute("ALTER TABLE `group_tasks` 
                    ADD COLUMN `approval_status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending' AFTER `status`,
                    ADD COLUMN `rejection_reason` TEXT NULL AFTER `approval_status`,
                    ADD COLUMN `supervisor_feedback` TEXT NULL AFTER `rejection_reason`,
                    ADD COLUMN `reviewed_by` BIGINT UNSIGNED NULL AFTER `supervisor_feedback`,
                    ADD COLUMN `reviewed_at` DATETIME NULL AFTER `reviewed_by`");
                Database::execute("UPDATE `group_tasks` SET `approval_status` = 'approved' WHERE `approval_status` IS NULL OR `approval_status` = ''");
            }
        } catch (\Throwable $e) {}
    }

    /**
     * Get private evidence storage directory.
     */
    public static function getEvidenceStorageDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/evidence';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Calculate current academic week and deadline for Pakistan Time.
     * Incorporates configured reporting frequency (daily, 2_days, 3_days, weekly, custom).
     */
    public static function getWeeklyReportingCalendar(int $groupId): array
    {
        self::ensureTaskLifecycleColumns();

        $group = Database::fetchOne(
            "SELECT fg.*, fc.`default_duration_weeks`, fc.`reporting_start_date` AS `class_start_date`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            throw new RuntimeException("Group not found.");
        }

        $stage = self::getProjectStage($groupId);
        if ($stage['level'] < 3) {
            return [
                'group_id' => $groupId,
                'duration_weeks' => 0,
                'current_week' => 0,
                'start_date' => null,
                'end_date' => null,
                'has_configured_timeline' => false,
                'is_proposal_approved' => $stage['is_proposal_approved'],
                'is_locked' => true,
                'level' => $stage['level'],
                'lock_title' => $stage['lock_title'],
                'lock_message' => $stage['lock_message'],
                'reporting_frequency' => 'weekly',
                'reporting_frequency_days' => 7,
                'reporting_day' => 'Sunday',
                'reporting_time' => '23:59:59',
                'weeks' => [],
            ];
        }

        $durationWeeks = (int)($group['duration_weeks'] ?? 0);
        if ($durationWeeks < 1) {
            $durationWeeks = 1;
        }
        $startDateStr = $group['start_date'] ?? $group['class_start_date'] ?? date('Y-m-d', strtotime($group['created_at']));
        
        $tz = new DateTimeZone(self::TIMEZONE);
        $now = new DateTime('now', $tz);
        $startDate = new DateTime($startDateStr . ' 00:00:00', $tz);

        // Calculate current week number based on days elapsed since start date
        $diffDays = (int)$startDate->diff($now)->format('%r%a');
        if ($diffDays < 0) {
            $currentWeek = 1;
        } else {
            $currentWeek = (int)floor($diffDays / 7) + 1;
        }
        if ($currentWeek > $durationWeeks) {
            $currentWeek = $durationWeeks;
        }
        if ($currentWeek < 1) {
            $currentWeek = 1;
        }

        // Calculate reporting period for current week
        $weekOffsetDays = ($currentWeek - 1) * 7;
        $periodStart = clone $startDate;
        $periodStart->modify("+{$weekOffsetDays} days");

        $periodEnd = clone $periodStart;
        $periodEnd->modify('+6 days');

        // Target submission deadline: Sunday 23:59:59 of this period
        $sundayDeadline = clone $periodStart;
        $sundayDeadline->modify('+5 days');
        $sundayDeadline->setTime(23, 59, 59);

        // Monday grace period end: Monday 23:59:59
        $mondayGraceEnd = clone $periodEnd;
        $mondayGraceEnd->setTime(23, 59, 59);

        $isAfterSunday = $now > $sundayDeadline;

        // Reporting schedule metadata
        $frequency = $group['reporting_frequency'] ?? 'weekly';
        $intervalDays = (int)($group['reporting_interval_days'] ?? 7);
        if ($intervalDays < 1) {
            $intervalDays = 7;
        }

        $reportingLabel = match ($frequency) {
            'daily' => 'Daily (Every 24 hours)',
            '2_days' => 'Every 2 Days',
            '3_days' => 'Every 3 Days',
            'weekly' => 'Weekly (Every 7 days)',
            'custom' => "Custom Interval ({$intervalDays} days)",
            default => 'Weekly',
        };

        return [
            'duration_weeks' => $durationWeeks,
            'current_week' => $currentWeek,
            'start_date' => $periodStart->format('Y-m-d'),
            'end_date' => $periodEnd->format('Y-m-d'),
            'target_deadline' => $sundayDeadline->format('Y-m-d H:i:s'),
            'grace_deadline' => $mondayGraceEnd->format('Y-m-d H:i:s'),
            'is_after_target' => $isAfterSunday,
            'is_overdue' => $now > $mondayGraceEnd,
            'reporting_frequency' => $frequency,
            'reporting_interval_days' => $intervalDays,
            'reporting_label' => $reportingLabel,
        ];
    }

    /**
     * Compute dynamic overall project progress based on configured duration and weekly progress.
     * Formula: Overall Project Progress = Average of the progress percentages across all configured project weeks 1..N.
     * If Week 1 = 100%, Week 2 = 50%, Weeks 3-5 = 0%, Overall = (100+50+0+0+0)/5 = 30%.
     * A week with 0 tasks planned is 0% (not 100%).
     */
    public static function calculateProjectProgress(int $groupId): array
    {
        self::ensureTaskLifecycleColumns();

        $stage = self::getProjectStage($groupId);
        if ($stage['level'] < 3) {
            return [
                'group_id' => $groupId,
                'duration_weeks' => 0,
                'total_tasks' => 0,
                'completed_tasks' => 0,
                'approved_tasks' => 0,
                'in_progress_tasks' => 0,
                'pending_tasks' => 0,
                'pending_review_tasks' => 0,
                'completion_percentage' => 0,
                'status_label' => $stage['status_label'],
                'has_tasks' => false,
                'is_locked' => true,
                'level' => $stage['level'],
                'lock_title' => $stage['lock_title'],
                'lock_message' => $stage['lock_message'],
                'weeks_breakdown' => [],
                'thesis_status' => 'not_submitted',
            ];
        }

        $group = Database::fetchOne(
            "SELECT fg.`duration_weeks`, fc.`default_duration_weeks`
             FROM `fyp_groups` fg
             LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        $durationWeeks = (int)($group['duration_weeks'] ?? 0);
        if ($durationWeeks < 1) {
            $durationWeeks = 1;
        }

        $totalActiveTasks = 0;
        $totalApprovedTasks = 0;
        $totalInProgressTasks = 0;
        $totalPendingTasks = 0;
        $totalPendingReviewTasks = 0;
        $sumWeeklyPercentages = 0;
        $weeksBreakdown = [];

        for ($w = 1; $w <= $durationWeeks; $w++) {
            $wStats = self::calculateWeeklyProgress($groupId, $w);
            $weeksBreakdown[$w] = $wStats;
            $sumWeeklyPercentages += $wStats['completion_percentage'];
            $totalActiveTasks += $wStats['total_tasks'];
            $totalApprovedTasks += $wStats['approved_tasks'];
            $totalInProgressTasks += $wStats['in_progress_tasks'];
            $totalPendingTasks += $wStats['pending_tasks'];
            $totalPendingReviewTasks += $wStats['pending_review_tasks'];
        }

        // Overall Project Progress = Average of weekly progress percentages across all configured project weeks
        $rawOverallPercent = (int)round($sumWeeklyPercentages / $durationWeeks);

        // Check final documentation submission status
        $thesisStatus = Database::fetchColumn(
            "SELECT `status` FROM `thesis_submissions` WHERE `group_id` = ?",
            [$groupId]
        ) ?: 'not_submitted';

        if ($totalActiveTasks === 0) {
            $percentage = 0;
            $hasTasks = false;
            $displayLabel = 'No Tasks Added Yet';
        } else {
            $hasTasks = true;
            // Project completion rule: cannot reach 100% until Final Documentation is officially approved
            if ($rawOverallPercent >= 100 && $thesisStatus !== 'approved') {
                $percentage = 95;
                $displayLabel = 'Awaiting Final Documentation Approval (95%)';
            } elseif ($thesisStatus === 'approved' && $rawOverallPercent >= 100) {
                $percentage = 100;
                $displayLabel = 'Project Completed (100%)';
            } else {
                $percentage = $rawOverallPercent;
                $displayLabel = "Overall Project Progress: {$percentage}%";
            }
        }

        return [
            'duration_weeks' => $durationWeeks,
            'total_tasks' => $totalActiveTasks,
            'completed_tasks' => $totalApprovedTasks,
            'approved_tasks' => $totalApprovedTasks,
            'in_progress_tasks' => $totalInProgressTasks,
            'pending_tasks' => $totalPendingTasks,
            'pending_review_tasks' => $totalPendingReviewTasks,
            'completion_percentage' => $percentage,
            'raw_completion_percentage' => $rawOverallPercent,
            'has_tasks' => $hasTasks,
            'status_label' => $displayLabel,
            'thesis_status' => $thesisStatus,
            'weeks_breakdown' => $weeksBreakdown,
        ];
    }

    /**
     * Fetch full project and group details for dashboards.
     */
    public static function getGroupProjectDetails(int $groupId): ?array
    {
        self::ensureTaskLifecycleColumns();

        $group = Database::fetchOne(
            "SELECT fg.*, 
                    COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`section`, fc.`academic_program`, fc.`semester`,
                    fc.`default_duration_weeks`, fc.`reporting_start_date` AS `class_start_date`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                    lead.`name` AS `leader_name`, lead.`email` AS `leader_email`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` sup ON COALESCE(fg.`supervisor_id`, fc.`primary_supervisor_id`) = sup.`id`
             LEFT JOIN `users` lead ON fg.`leader_student_id` = lead.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if ($group) {
            $group['proposal_status'] = Database::fetchColumn(
                "SELECT `status` FROM `proposals` WHERE `group_id` = ? ORDER BY `id` DESC LIMIT 1",
                [$groupId]
            ) ?: 'not_submitted';
        }

        if (!$group) {
            return null;
        }

        // Fetch active group members
        $members = Database::fetchAll(
            "SELECT gm.`student_id`, u.`name`, u.`email`, sp.`roll_no`,
                    (gm.`student_id` = ?) AS `is_leader`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1
             ORDER BY `is_leader` DESC, u.`name` ASC",
            [(int)$group['leader_student_id'], $groupId]
        );

        $progress = self::calculateProjectProgress($groupId);
        $calendar = self::getWeeklyReportingCalendar($groupId);

        $group['members'] = $members;
        $group['progress'] = $progress;
        $group['calendar'] = $calendar;

        return $group;
    }

    /**
     * Verify if a user is the authorized group leader for a multi-member group (>= 2 active members).
     * Solo groups have NO group leader tag/role.
     */
    public static function isGroupLeader(int $groupId, int $userId): bool
    {
        $activeCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [$groupId]
        );
        if ($activeCount <= 1) {
            return false; // Solo or empty groups do NOT have a Group Leader tag!
        }

        $row = Database::fetchOne(
            "SELECT 1 FROM `fyp_groups` WHERE `id` = ? AND `leader_student_id` = ?",
            [$groupId, $userId]
        );
        return !empty($row);
    }

    /**
     * Verify if a user is the sole owner of a Solo group (exactly 1 active member).
     */
    public static function isSoloOwner(int $groupId, int $userId): bool
    {
        $activeMembers = Database::fetchAll(
            "SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [$groupId]
        );
        return count($activeMembers) === 1 && (int)$activeMembers[0]['student_id'] === $userId;
    }

    /**
     * Verify if a group is currently classified as a Solo group (exactly 1 active member).
     */
    public static function isSoloGroup(int $groupId): bool
    {
        $count = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [$groupId]
        );
        return $count === 1;
    }

    /**
     * Verify if a user has task management authority:
     * - Designated Group Leader in a multi-member group (>= 2 members).
     * - Solo Project Owner in a Solo group (exactly 1 member).
     */
    public static function canManageGroupTasks(int $groupId, int $userId): bool
    {
        return self::isGroupLeader($groupId, $userId) || self::isSoloOwner($groupId, $userId);
    }

    /**
     * Verify if a user is an active member of a group.
     */
    public static function isGroupMember(int $groupId, int $userId): bool
    {
        $row = Database::fetchOne(
            "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
            [$groupId, $userId]
        );
        return !empty($row);
    }

    /**
     * Verify if a supervisor oversees a group.
     */
    public static function isGroupSupervisor(int $groupId, int $supervisorId): bool
    {
        $row = Database::fetchOne(
            "SELECT 1 FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE fg.`id` = ? AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$supervisorId, $groupId, $supervisorId, $supervisorId]
        );
        return !empty($row);
    }

    /**
     * Get the current status of the group's FYP proposal.
     * Returns: 'approved', 'pending_review', 'rejected', or 'not_submitted'.
     */
    public static function getGroupProposalStatus(int $groupId): string
    {
        $status = Database::fetchColumn(
            "SELECT p.`status` 
             FROM `proposals` p
             JOIN `fyp_groups` fg ON (
                p.`group_id` = fg.`id`
                OR (p.`solo_project_id` IS NOT NULL AND p.`solo_project_id` = (
                    SELECT sp.`id` FROM `solo_projects` sp WHERE sp.`student_id` = fg.`leader_student_id` LIMIT 1
                ))
             )
             WHERE fg.`id` = ? ORDER BY p.`id` DESC LIMIT 1",
            [$groupId]
        );

        return $status ? (string)$status : 'not_submitted';
    }

    /**
     * Check if group proposal is officially approved by supervisor.
     */
    public static function isGroupProposalApproved(int $groupId): bool
    {
        return self::getGroupProposalStatus($groupId) === 'approved';
    }

    /**
     * Get structured Level-Based project progression stage for a group:
     * - Level 1: Proposal Submission & Approval (Task management & timeline locked)
     * - Level 2: Project Timeline Configuration (Explicit duration required; NO default weeks)
     * - Level 3: Weekly Task Creation & Management (Unlocked once duration configured)
     */
    public static function getProjectStage(int $groupId): array
    {
        $group = Database::fetchOne(
            "SELECT fg.`id`, fg.`duration_weeks`, fg.`start_date`, fg.`leader_student_id`
             FROM `fyp_groups` fg
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            return [
                'level' => 1,
                'stage' => 'not_found',
                'is_proposal_approved' => false,
                'has_configured_timeline' => false,
                'duration_weeks' => 0,
                'status_label' => 'Project Not Found',
                'lock_title' => 'Project Not Found',
                'lock_message' => 'Group not found.',
                'message' => 'Group not found.',
            ];
        }

        $proposalStatus = self::getGroupProposalStatus($groupId);
        $isProposalApproved = ($proposalStatus === 'approved');
        $durationWeeks = (int)($group['duration_weeks'] ?? 0);
        $hasConfiguredTimeline = ($durationWeeks > 0 && !empty($group['start_date']));

        if (!$isProposalApproved) {
            return [
                'level' => 1,
                'stage' => 'proposal_pending',
                'is_proposal_approved' => false,
                'has_configured_timeline' => false,
                'duration_weeks' => 0,
                'proposal_status' => $proposalStatus,
                'status_label' => 'Project Task Management Locked',
                'lock_title' => 'Project Task Management Locked',
                'lock_message' => 'The project proposal has not yet been approved. Weekly task management and timeline setup remain locked until official supervisor approval.',
                'message' => 'The project proposal has not yet been approved. Weekly task management and timeline setup remain locked until official supervisor approval.',
            ];
        }

        if (!$hasConfiguredTimeline) {
            return [
                'level' => 2,
                'stage' => 'timeline_required',
                'is_proposal_approved' => true,
                'has_configured_timeline' => false,
                'duration_weeks' => 0,
                'proposal_status' => 'approved',
                'status_label' => 'Awaiting Project Timeline Setup',
                'lock_title' => 'Awaiting Project Timeline Setup',
                'lock_message' => 'Proposal is approved. Awaiting student timeline configuration before weekly tasks can be assigned or tracked.',
                'message' => 'Proposal is approved. Awaiting student timeline configuration before weekly tasks can be assigned or tracked.',
            ];
        }

        return [
            'level' => 3,
            'stage' => 'active_tasks',
            'is_proposal_approved' => true,
            'has_configured_timeline' => true,
            'duration_weeks' => $durationWeeks,
            'proposal_status' => 'approved',
            'status_label' => 'Project Active',
            'lock_title' => 'Project Active',
            'lock_message' => 'Project timeline configured and weekly task management unlocked.',
            'message' => 'Project timeline configured and weekly task management unlocked.',
        ];
    }

    /**
     * Create a new flexible group task (Group Leader or Solo Student only).
     */
    public static function createTask(int $groupId, int $leaderUserId, array $data): array
    {
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can create tasks.");
        }

        // Level-Based Lock Enforcement Check
        $stage = self::getProjectStage($groupId);
        if ($stage['level'] === 1) {
            throw new RuntimeException("Cannot create tasks: Your FYP proposal must be approved by your supervisor before configuring timeline or defining tasks.");
        }
        if ($stage['level'] === 2) {
            throw new RuntimeException("Cannot create tasks: Awaiting project timeline setup. Please configure your project duration and start date before adding tasks.");
        }

        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $deliverable = trim($data['expected_deliverable'] ?? '');
        $priority = in_array($data['priority'] ?? '', ['low', 'medium', 'high'], true) ? $data['priority'] : 'medium';
        $startDate = !empty($data['start_date']) ? $data['start_date'] : null;
        $dueDate = !empty($data['due_date']) ? $data['due_date'] : null;
        $notes = trim($data['additional_notes'] ?? '');

        // Flexible project week number - not restricted to 24 weeks
        $weekNumber = (int)($data['week_number'] ?? 1);
        if ($weekNumber < 1) {
            $weekNumber = 1;
        }

        // Validate date order if both are provided
        if (!empty($startDate) && !empty($dueDate) && strtotime($dueDate) < strtotime($startDate)) {
            throw new RuntimeException("Due date cannot be earlier than the start date.");
        }

        // Support both single assignee_id and multiple assignee_ids
        $assigneeIds = [];
        if (!empty($data['assignee_id'])) {
            $assigneeIds[] = (int)$data['assignee_id'];
        }
        if (!empty($data['assignee_ids']) && is_array($data['assignee_ids'])) {
            foreach ($data['assignee_ids'] as $aid) {
                $aidInt = (int)$aid;
                if ($aidInt > 0 && !in_array($aidInt, $assigneeIds, true)) {
                    $assigneeIds[] = $aidInt;
                }
            }
        }

        if (empty($title)) {
            throw new RuntimeException("Task Title is required.");
        }
        if (empty($description)) {
            throw new RuntimeException("Task Description is required.");
        }

        // Auto-assign to solo student if solo group and no assignee explicitly passed
        if (empty($assigneeIds) && self::isSoloGroup($groupId)) {
            $assigneeIds = [$leaderUserId];
        }

        // Validate assignees belong to this group
        if (!empty($assigneeIds)) {
            $validMembers = Database::fetchAll(
                "SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $validMemberIds = array_map('intval', array_column($validMembers, 'student_id'));
            foreach ($assigneeIds as $aid) {
                if (!in_array($aid, $validMemberIds, true)) {
                    throw new RuntimeException("One or more assigned members are not active members of this group.");
                }
            }
        }

        self::ensureTaskLifecycleColumns();
        Database::beginTransaction();
        try {
            Database::execute(
                "INSERT INTO `group_tasks` 
                 (`group_id`, `created_by`, `title`, `description`, `expected_deliverable`, `week_number`, `priority`, `status`, `approval_status`, `completion_status`, `start_date`, `due_date`, `additional_notes`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 'approved', 'not_submitted', ?, ?, ?)",
                [
                    $groupId,
                    $leaderUserId,
                    $title,
                    $description,
                    $deliverable ?: null,
                    $weekNumber,
                    $priority,
                    $startDate,
                    $dueDate,
                    $notes ?: null
                ]
            );
            $taskId = (int)Database::lastInsertId();

            // Link assignees
            foreach ($assigneeIds as $aid) {
                Database::execute(
                    "INSERT INTO `group_task_assignees` (`task_id`, `student_id`) VALUES (?, ?)",
                    [$taskId, $aid]
                );
            }

            // Log activity
            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_CREATED',
                $leaderUserId,
                null,
                $title,
                null,
                ['priority' => $priority, 'week_number' => $weekNumber, 'assignees' => $assigneeIds, 'completion_status' => 'not_submitted']
            );

            // Notify assigned group members
            foreach ($assigneeIds as $aid) {
                if ($aid !== $leaderUserId) {
                    try {
                        Database::execute(
                            "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                             VALUES (?, 'task_assigned', 'New Task Assigned', ?)",
                            [
                                $aid,
                                "You have been assigned to task '{$title}' for Week {$weekNumber} by your Group Leader."
                            ]
                        );
                    } catch (\Throwable $notifErr) {}
                }
            }

            Database::commit();

            return [
                'success' => true,
                'task_id' => $taskId,
                'message' => "Task '{$title}' created successfully for Week {$weekNumber}.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Edit an existing group task (Group Leader only).
     */
    public static function updateTask(int $taskId, int $leaderUserId, array $data): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can edit tasks.");
        }

        if ($task['status'] === 'completed') {
            throw new RuntimeException("Completed tasks must be reopened before making edits that alter task scope.");
        }

        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $deliverable = trim($data['expected_deliverable'] ?? '');
        $priority = in_array($data['priority'] ?? '', ['low', 'medium', 'high'], true) ? $data['priority'] : 'medium';
        $startDate = !empty($data['start_date']) ? $data['start_date'] : null;
        $dueDate = !empty($data['due_date']) ? $data['due_date'] : null;
        $notes = trim($data['additional_notes'] ?? '');

        // Flexible project week number - not restricted to 24 weeks
        $weekNumber = isset($data['week_number']) ? (int)$data['week_number'] : (int)($task['week_number'] ?? 1);
        if ($weekNumber < 1) {
            $weekNumber = 1;
        }

        // Validate date order if both are provided
        if (!empty($startDate) && !empty($dueDate) && strtotime($dueDate) < strtotime($startDate)) {
            throw new RuntimeException("Due date cannot be earlier than the start date.");
        }

        // Support both single assignee_id and multiple assignee_ids
        $assigneeIds = [];
        if (!empty($data['assignee_id'])) {
            $assigneeIds[] = (int)$data['assignee_id'];
        }
        if (!empty($data['assignee_ids']) && is_array($data['assignee_ids'])) {
            foreach ($data['assignee_ids'] as $aid) {
                $aidInt = (int)$aid;
                if ($aidInt > 0 && !in_array($aidInt, $assigneeIds, true)) {
                    $assigneeIds[] = $aidInt;
                }
            }
        }

        if (empty($title)) {
            throw new RuntimeException("Task Title is required.");
        }
        if (empty($description)) {
            throw new RuntimeException("Task Description is required.");
        }

        // Auto-assign to solo student if solo group and no assignee explicitly passed
        if (empty($assigneeIds) && self::isSoloGroup($groupId)) {
            $assigneeIds = [$leaderUserId];
        }

        // Validate assignees belong to this group
        if (!empty($assigneeIds)) {
            $validMembers = Database::fetchAll(
                "SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $validMemberIds = array_map('intval', array_column($validMembers, 'student_id'));
            foreach ($assigneeIds as $aid) {
                if (!in_array($aid, $validMemberIds, true)) {
                    throw new RuntimeException("One or more assigned members are not active members of this group.");
                }
            }
        }

        self::ensureTaskLifecycleColumns();
        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_tasks` 
                 SET `title` = ?, `description` = ?, `expected_deliverable` = ?, `week_number` = ?, `priority` = ?,
                     `start_date` = ?, `due_date` = ?, `additional_notes` = ?,
                     `approval_status` = 'approved'
                 WHERE `id` = ?",
                [
                    $title,
                    $description,
                    $deliverable ?: null,
                    $weekNumber,
                    $priority,
                    $startDate,
                    $dueDate,
                    $notes ?: null,
                    $taskId
                ]
            );

            // Update assignees
            Database::execute("DELETE FROM `group_task_assignees` WHERE `task_id` = ?", [$taskId]);
            foreach ($assigneeIds as $aid) {
                Database::execute(
                    "INSERT INTO `group_task_assignees` (`task_id`, `student_id`) VALUES (?, ?)",
                    [$taskId, $aid]
                );
            }

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_EDITED',
                $leaderUserId,
                $task['title'],
                $title,
                null,
                ['changes' => ['title' => $title, 'week_number' => $weekNumber, 'priority' => $priority, 'assignees' => $assigneeIds]]
            );

            // Notify assigned members
            foreach ($assigneeIds as $aid) {
                if ($aid !== $leaderUserId) {
                    try {
                        Database::execute(
                            "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                             VALUES (?, 'task_assigned', 'Task Updated', ?)",
                            [
                                $aid,
                                "Task '{$title}' (Week {$weekNumber}) was updated by your Group Leader."
                            ]
                        );
                    } catch (\Throwable $notifErr) {}
                }
            }

            Database::commit();

            return [
                'success' => true,
                'message' => "Task updated successfully.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Permanently delete a task (Group Leader only).
     */
    public static function deleteTask(int $taskId, int $leaderUserId): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can delete tasks.");
        }

        Database::beginTransaction();
        try {
            // Delete assignees
            Database::execute("DELETE FROM `group_task_assignees` WHERE `task_id` = ?", [$taskId]);
            // Delete linked reports junction records
            Database::execute("DELETE FROM `weekly_report_task_links` WHERE `task_id` = ?", [$taskId]);
            // Delete task record
            Database::execute("DELETE FROM `group_tasks` WHERE `id` = ?", [$taskId]);

            self::logActivity(
                $groupId,
                null,
                null,
                'TASK_DELETED',
                $leaderUserId,
                $task['title'],
                null,
                "Task #{$taskId} was deleted by Group Leader.",
                ['deleted_task_id' => $taskId, 'title' => $task['title']]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Task '{$task['title']}' deleted successfully.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Change task status to 'pending' or 'in_progress'.
     * Allowed for Group Leader or assigned group member.
     */
    public static function changeTaskStatus(int $taskId, int $userId, string $newStatus): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        $isLeader = self::canManageGroupTasks($groupId, $userId);

        // Check if user is an assigned member
        $isAssignee = false;
        $assigneeCheck = Database::fetchOne(
            "SELECT 1 FROM `group_task_assignees` WHERE `task_id` = ? AND `student_id` = ?",
            [$taskId, $userId]
        );
        if (!empty($assigneeCheck)) {
            $isAssignee = true;
        }

        if (!$isLeader && !$isAssignee) {
            throw new RuntimeException("Unauthorized: You must be the Group Leader, Solo Project Owner, or an assigned member to update this task's status.");
        }

        self::ensureTaskApprovalColumns();
        if (($task['approval_status'] ?? 'approved') !== 'approved') {
            throw new RuntimeException("Cannot start or update work: This task has not yet been approved by your Supervisor (Status: " . ucfirst($task['approval_status'] ?? 'pending') . ").");
        }

        if ($newStatus === 'completed') {
            if (!$isLeader) {
                throw new RuntimeException("Unauthorized: Only the Group Leader can mark a task as completed.");
            }
            return self::markTaskComplete($taskId, $userId);
        }

        if ($task['status'] === 'completed') {
            throw new RuntimeException("Completed tasks cannot change status without explicit reopening reason.");
        }

        if (!in_array($newStatus, ['pending', 'in_progress'], true)) {
            throw new RuntimeException("Invalid status provided.");
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_tasks` SET `status` = ? WHERE `id` = ?",
                [$newStatus, $taskId]
            );

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_STATUS_CHANGED',
                $userId,
                $task['status'],
                $newStatus
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Task status changed to " . ucfirst(str_replace('_', ' ', $newStatus)) . ".",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Explicitly mark task as completed.
     * Records timestamp and who completed it.
     * Preserves all evidence and linked reports.
     * Recalculates progress %.
     */
    public static function markTaskComplete(int $taskId, int $leaderUserId, ?string $notes = null): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can mark tasks as complete.");
        }

        if ($task['is_archived']) {
            throw new RuntimeException("Archived tasks cannot be marked complete.");
        }

        self::ensureTaskLifecycleColumns();
        if ($task['status'] === 'completed') {
            return [
                'success' => true,
                'message' => "Task is already marked as completed.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_tasks` 
                 SET `status` = 'completed',
                     `completion_status` = 'approved',
                     `completed_at` = UTC_TIMESTAMP(),
                     `completed_by` = ?,
                     `completion_notes` = ?,
                     `leader_reviewed_at` = UTC_TIMESTAMP(),
                     `leader_reviewed_by` = ?
                 WHERE `id` = ?",
                [$leaderUserId, $notes ?: null, $leaderUserId, $taskId]
            );

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_MARKED_COMPLETE',
                $leaderUserId,
                $task['status'],
                'completed',
                $notes
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Task '{$task['title']}' has been marked as completed and approved.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Reopen a completed task (requires mandatory reason).
     */
    public static function reopenTask(int $taskId, int $leaderUserId, string $reason): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can reopen tasks.");
        }

        $reason = trim($reason);
        if (empty($reason)) {
            throw new RuntimeException("A clear reason is required to reopen a completed task.");
        }

        if ($task['status'] !== 'completed') {
            throw new RuntimeException("Only completed tasks can be reopened.");
        }

        self::ensureTaskLifecycleColumns();
        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_tasks` 
                 SET `status` = 'in_progress',
                     `completion_status` = 'not_submitted',
                     `completed_at` = NULL,
                     `completed_by` = NULL
                 WHERE `id` = ?",
                [$taskId]
            );

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_REOPENED',
                $leaderUserId,
                'completed',
                'in_progress',
                $reason
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Task '{$task['title']}' has been reopened for further work.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Archive task.
     * Pending tasks can be archived.
     * In-progress tasks can be archived.
     * Completed tasks require an explicit reason and retained audit history.
     */
    public static function archiveTask(int $taskId, int $leaderUserId, ?string $reason = null): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can archive tasks.");
        }

        if (strcasecmp(trim($task['title']), 'Final Documentation Submission') === 0) {
            throw new RuntimeException("The mandatory Final Documentation Submission task cannot be archived or removed.");
        }

        $reason = trim($reason ?? '');
        if ($task['status'] === 'completed' && empty($reason)) {
            throw new RuntimeException("Completed tasks require an explicit reason to be archived.");
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_tasks` 
                 SET `is_archived` = 1,
                     `archived_at` = UTC_TIMESTAMP(),
                     `archived_by` = ?,
                     `archive_reason` = ?
                 WHERE `id` = ?",
                [$leaderUserId, $reason ?: null, $taskId]
            );

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_ARCHIVED',
                $leaderUserId,
                $task['status'],
                'archived',
                $reason
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Task '{$task['title']}' has been archived and removed from active completion calculations.",
                'progress' => self::calculateProjectProgress($groupId),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Configure FYP Project Duration, Timeline Dates & Reporting Frequency (Group Leader or Solo Student only).
     * Supported frequencies: daily, 2_days, 3_days, weekly, custom (with interval days).
     * Unlocks only after proposal has been approved by supervisor.
     */
    public static function configureProjectTimeline(int $groupId, int $leaderUserId, array $data): array
    {
        self::ensureTaskLifecycleColumns();

        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can configure the project timeline.");
        }

        if (!self::isGroupProposalApproved($groupId)) {
            throw new RuntimeException("Cannot configure timeline: Your FYP proposal must be approved by your supervisor before setting up the timeline.");
        }

        $durationWeeks = (int)($data['duration_weeks'] ?? 0);
        if ($durationWeeks < 1) {
            throw new RuntimeException("Project duration must be at least 1 week.");
        }

        $startDateStr = trim($data['start_date'] ?? '');
        if (empty($startDateStr) || !strtotime($startDateStr)) {
            throw new RuntimeException("A valid project start date is required.");
        }

        $frequency = trim($data['reporting_frequency'] ?? 'weekly');
        $validFrequencies = ['daily', '2_days', '3_days', 'weekly', 'custom'];
        if (!in_array($frequency, $validFrequencies, true)) {
            $frequency = 'weekly';
        }

        $intervalDays = match ($frequency) {
            'daily' => 1,
            '2_days' => 2,
            '3_days' => 3,
            'weekly' => 7,
            'custom' => max(1, min(60, (int)($data['reporting_interval_days'] ?? 7))),
        };

        // Calculate target end date
        $tz = new DateTimeZone(self::TIMEZONE);
        $startDate = new DateTime($startDateStr, $tz);
        $totalDays = $durationWeeks * 7;
        $endDate = clone $startDate;
        $endDate->modify("+{$totalDays} days");
        $targetEndDateStr = $endDate->format('Y-m-d');

        Database::execute(
            "UPDATE `fyp_groups`
             SET `duration_weeks` = ?,
                 `start_date` = ?,
                 `target_end_date` = ?,
                 `reporting_frequency` = ?,
                 `reporting_interval_days` = ?
             WHERE `id` = ?",
            [
                $durationWeeks,
                $startDate->format('Y-m-d'),
                $targetEndDateStr,
                $frequency,
                $intervalDays,
                $groupId
            ]
        );

        self::logActivity(
            $groupId,
            null,
            null,
            'TIMELINE_CONFIGURED',
            $leaderUserId,
            null,
            "Project timeline configured: {$durationWeeks} weeks, Reporting: {$frequency}",
            null,
            [
                'duration_weeks' => $durationWeeks,
                'start_date' => $startDate->format('Y-m-d'),
                'target_end_date' => $targetEndDateStr,
                'reporting_frequency' => $frequency,
                'reporting_interval_days' => $intervalDays,
            ]
        );

        return [
            'success' => true,
            'message' => "FYP project timeline successfully configured ({$durationWeeks} weeks, {$frequency} reporting).",
            'duration_weeks' => $durationWeeks,
            'start_date' => $startDate->format('Y-m-d'),
            'target_end_date' => $targetEndDateStr,
            'reporting_frequency' => $frequency,
            'reporting_interval_days' => $intervalDays,
        ];
    }

    /**
     * Transfer an incomplete task to a later project week (Group Leader only).
     * Specifies percentage of work already completed (0% - 100%) as a progress carry-forward.
     * Preserves task identity, assignees, and historical records.
     */
    public static function transferTask(int $taskId, int $leaderUserId, int $destinationWeek, int $transferPercentage, ?string $reason = null): array
    {
        self::ensureTaskLifecycleColumns();

        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can transfer tasks between weeks.");
        }

        if (!empty($task['is_archived'])) {
            throw new RuntimeException("Archived tasks cannot be transferred.");
        }

        if (($task['completion_status'] ?? '') === 'approved' || $task['status'] === 'completed') {
            throw new RuntimeException("Completed tasks cannot be transferred. Reopen the task first if work scope has changed.");
        }

        if ($destinationWeek < 1) {
            throw new RuntimeException("Destination week must be at least Week 1.");
        }

        $currentWeek = (int)($task['week_number'] ?? 1);
        if ($destinationWeek === $currentWeek) {
            throw new RuntimeException("Destination week must be different from current week (Week {$currentWeek}).");
        }

        if ($transferPercentage < 0 || $transferPercentage > 100) {
            throw new RuntimeException("Completion percentage must be between 0% and 100%.");
        }

        $originalWeek = !empty($task['original_week_number']) ? (int)$task['original_week_number'] : $currentWeek;

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_tasks`
                 SET `original_week_number` = ?,
                     `week_number` = ?,
                     `transfer_percentage` = ?,
                     `transferred_at` = NOW(),
                     `transferred_by` = ?,
                     `transfer_reason` = ?
                 WHERE `id` = ?",
                [
                    $originalWeek,
                    $destinationWeek,
                    $transferPercentage,
                    $leaderUserId,
                    $reason ? trim($reason) : null,
                    $taskId
                ]
            );

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_TRANSFERRED',
                $leaderUserId,
                null,
                "Transferred '{$task['title']}' from Week {$currentWeek} to Week {$destinationWeek} ({$transferPercentage}% carry-forward)",
                null,
                [
                    'from_week' => $currentWeek,
                    'to_week' => $destinationWeek,
                    'original_week' => $originalWeek,
                    'transfer_percentage' => $transferPercentage,
                    'reason' => $reason
                ]
            );

            // Notify assignees of task transfer
            $assignees = Database::fetchAll("SELECT `student_id` FROM `group_task_assignees` WHERE `task_id` = ?", [$taskId]);
            foreach ($assignees as $asg) {
                try {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'task_transferred', 'Task Transferred to Another Week', ?)",
                        [
                            (int)$asg['student_id'],
                            "Task '{$task['title']}' was moved from Week {$currentWeek} to Week {$destinationWeek} by your Group Leader ({$transferPercentage}% progress carry-forward)."
                        ]
                    );
                } catch (\Throwable $e) {}
            }

            Database::commit();

            return [
                'success' => true,
                'message' => "Task '{$task['title']}' successfully transferred to Week {$destinationWeek} ({$transferPercentage}% progress carry-forward recorded).",
                'task_id' => $taskId,
                'from_week' => $currentWeek,
                'destination_week' => $destinationWeek,
                'transfer_percentage' => $transferPercentage,
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Submit an assigned task for completion review (Group Member or Leader).
     * Includes optional proof file (image/doc) and optional explanation message.
     */
    public static function submitTaskCompletion(int $taskId, int $studentId, ?string $notes = null, array $file = []): array
    {
        self::ensureTaskLifecycleColumns();

        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::isGroupMember($groupId, $studentId)) {
            throw new RuntimeException("Unauthorized: You must be an active member of this group.");
        }

        // Verify assignment: must be assigned to task OR can manage group tasks (Leader or Solo)
        $isAssigned = Database::fetchOne(
            "SELECT 1 FROM `group_task_assignees` WHERE `task_id` = ? AND `student_id` = ?",
            [$taskId, $studentId]
        );
        $canManage = self::canManageGroupTasks($groupId, $studentId);

        if (!$isAssigned && !$canManage) {
            throw new RuntimeException("Unauthorized: You are not assigned to this task.");
        }

        if (!empty($task['is_archived'])) {
            throw new RuntimeException("Cannot submit completion for an archived task.");
        }

        // Optional proof file upload
        $savedFilename = null;
        if (!empty($file) && !empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException("File upload failed with error code " . $file['error']);
            }
            if ($file['size'] > self::MAX_FILE_SIZE) {
                throw new RuntimeException("Proof file exceeds the maximum allowed size of 20MB.");
            }
            $origName = basename($file['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'pdf', 'txt', 'zip', 'doc', 'docx'];
            if (!in_array($ext, $allowedExts, true)) {
                throw new RuntimeException("Invalid file type '.{$ext}'. Allowed formats: " . implode(', ', $allowedExts));
            }

            $storageDir = self::getEvidenceStorageDir() . '/completions';
            if (!is_dir($storageDir)) {
                mkdir($storageDir, 0755, true);
            }
            $safeName = 'task_' . $taskId . '_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $destPath = $storageDir . '/' . $safeName;
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                throw new RuntimeException("Could not save uploaded proof file.");
            }
            $savedFilename = $safeName;
        }

        $cleanNotes = $notes !== null ? trim($notes) : '';

        Database::beginTransaction();
        try {
            $isSolo = self::isSoloGroup($groupId);

            if ($isSolo) {
                // Solo Project: Student manages independently, auto-complete without requiring non-existent leader
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `completion_status` = 'approved',
                         `status` = 'completed',
                         `completed_at` = NOW(),
                         `completed_by` = ?,
                         `completion_submitted_at` = NOW(),
                         `completion_submitted_by` = ?,
                         `completion_notes` = ?,
                         `completion_proof_file` = COALESCE(?, `completion_proof_file`),
                         `leader_reviewed_at` = NOW(),
                         `leader_reviewed_by` = ?
                     WHERE `id` = ?",
                    [
                        $studentId,
                        $studentId,
                        $cleanNotes ?: ($task['completion_notes'] ?? null),
                        $savedFilename,
                        $studentId,
                        $taskId
                    ]
                );

                self::logActivity(
                    $groupId,
                    $taskId,
                    null,
                    'TASK_MARKED_COMPLETE',
                    $studentId,
                    $task['status'],
                    'completed',
                    "Solo student completed task '{$task['title']}'" . (!empty($cleanNotes) ? ": {$cleanNotes}" : "")
                );

                Database::commit();

                return [
                    'success' => true,
                    'message' => "Task successfully completed and submitted.",
                    'task_id' => $taskId,
                    'completion_status' => 'approved',
                ];
            }

            Database::execute(
                "UPDATE `group_tasks`
                 SET `completion_status` = 'pending_review',
                     `completion_submitted_at` = NOW(),
                     `completion_submitted_by` = ?,
                     `completion_notes` = ?,
                     `completion_proof_file` = COALESCE(?, `completion_proof_file`),
                     `status` = 'in_progress'
                 WHERE `id` = ?",
                [
                    $studentId,
                    $cleanNotes ?: ($task['completion_notes'] ?? null),
                    $savedFilename,
                    $taskId
                ]
            );

            self::logActivity(
                $groupId,
                $taskId,
                null,
                'TASK_COMPLETION_SUBMITTED',
                $studentId,
                null,
                "Submitted completion review for task '{$task['title']}'",
                null,
                [
                    'has_proof_file' => !empty($savedFilename),
                    'has_notes' => !empty($cleanNotes),
                ]
            );

            // Notify Group Leader
            $leaderId = Database::fetchColumn("SELECT `leader_student_id` FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
            if ($leaderId && (int)$leaderId !== $studentId) {
                try {
                    $submitterName = Database::fetchColumn("SELECT `name` FROM `users` WHERE `id` = ?", [$studentId]) ?: 'A team member';
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'task_completion_review_requested', 'Task Completion Awaiting Review', ?)",
                        [
                            (int)$leaderId,
                            "{$submitterName} has submitted task '{$task['title']}' (Week {$task['week_number']}) for completion review."
                        ]
                    );
                } catch (\Throwable $e) {}
            }

            Database::commit();

            return [
                'success' => true,
                'message' => "Task successfully submitted for completion review by your Group Leader.",
                'task_id' => $taskId,
                'completion_status' => 'pending_review',
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Group Leader reviews task completion submission (Approve or Reject with mandatory feedback).
     */
    public static function reviewTaskCompletion(int $taskId, int $leaderUserId, string $decision, ?string $feedback = null): array
    {
        self::ensureTaskLifecycleColumns();

        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        $groupId = (int)$task['group_id'];
        if (!self::canManageGroupTasks($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader or Solo Project Owner can review task completion submissions.");
        }

        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException("Invalid decision. Must be 'approved' or 'rejected'.");
        }

        $cleanFeedback = $feedback !== null ? trim($feedback) : '';

        if ($decision === 'rejected' && empty($cleanFeedback)) {
            throw new RuntimeException("Mandatory written feedback is required when requesting revisions or rejecting a task completion submission.");
        }

        Database::beginTransaction();
        try {
            if ($decision === 'approved') {
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `completion_status` = 'approved',
                         `status` = 'completed',
                         `completed_at` = NOW(),
                         `completed_by` = ?,
                         `leader_reviewed_at` = NOW(),
                         `leader_reviewed_by` = ?,
                         `leader_feedback` = ?
                     WHERE `id` = ?",
                    [
                        $leaderUserId,
                        $leaderUserId,
                        $cleanFeedback ?: null,
                        $taskId
                    ]
                );

                self::logActivity(
                    $groupId,
                    $taskId,
                    null,
                    'TASK_COMPLETION_APPROVED',
                    $leaderUserId,
                    null,
                    "Approved completion for task '{$task['title']}'",
                    null,
                    ['leader_feedback' => $cleanFeedback]
                );

                // Notify submitter and assignees
                $targetIds = [];
                if (!empty($task['completion_submitted_by'])) {
                    $targetIds[] = (int)$task['completion_submitted_by'];
                }
                $asgs = Database::fetchAll("SELECT `student_id` FROM `group_task_assignees` WHERE `task_id` = ?", [$taskId]);
                foreach ($asgs as $a) {
                    $targetIds[] = (int)$a['student_id'];
                }
                $targetIds = array_unique($targetIds);

                foreach ($targetIds as $tid) {
                    if ($tid !== $leaderUserId) {
                        try {
                            Database::execute(
                                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                                 VALUES (?, 'task_completion_approved', 'Task Completion Approved!', ?)",
                                [
                                    $tid,
                                    "Your Group Leader approved the completion of task '{$task['title']}' (Week {$task['week_number']}). Great job!"
                                ]
                            );
                        } catch (\Throwable $e) {}
                    }
                }

                $msg = "Task '{$task['title']}' has been officially approved as completed.";
            } else {
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `completion_status` = 'rejected',
                         `status` = 'in_progress',
                         `leader_reviewed_at` = NOW(),
                         `leader_reviewed_by` = ?,
                         `leader_feedback` = ?
                     WHERE `id` = ?",
                    [
                        $leaderUserId,
                        $cleanFeedback,
                        $taskId
                    ]
                );

                self::logActivity(
                    $groupId,
                    $taskId,
                    null,
                    'TASK_COMPLETION_REJECTED',
                    $leaderUserId,
                    null,
                    "Requested revision for task '{$task['title']}': {$cleanFeedback}",
                    null,
                    ['leader_feedback' => $cleanFeedback]
                );

                // Notify submitter and assignees
                $targetIds = [];
                if (!empty($task['completion_submitted_by'])) {
                    $targetIds[] = (int)$task['completion_submitted_by'];
                }
                $asgs = Database::fetchAll("SELECT `student_id` FROM `group_task_assignees` WHERE `task_id` = ?", [$taskId]);
                foreach ($asgs as $a) {
                    $targetIds[] = (int)$a['student_id'];
                }
                $targetIds = array_unique($targetIds);

                foreach ($targetIds as $tid) {
                    if ($tid !== $leaderUserId) {
                        try {
                            Database::execute(
                                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                                 VALUES (?, 'task_completion_rejected', 'Task Revision Requested', ?)",
                                [
                                    $tid,
                                    "Your Group Leader requested revisions for task '{$task['title']}'. Leader Feedback: {$cleanFeedback}"
                                ]
                            );
                        } catch (\Throwable $e) {}
                    }
                }

                $msg = "Task '{$task['title']}' has been returned with revision feedback.";
            }

            Database::commit();

            return [
                'success' => true,
                'message' => $msg,
                'task_id' => $taskId,
                'decision' => $decision,
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Download or stream task completion proof evidence file securely.
     */
    public static function getCompletionEvidenceFileStream(int $taskId, int $userId, string $userRole): array
    {
        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task || empty($task['completion_proof_file'])) {
            throw new RuntimeException("Evidence file not found.");
        }

        $groupId = (int)($task['group_id'] ?? 0);
        $soloProjectId = (int)($task['solo_project_id'] ?? 0);

        $hasAccess = false;
        if ($userRole === 'admin') {
            $hasAccess = true;
        } elseif ($soloProjectId > 0) {
            $solo = Database::fetchOne("SELECT sp.*, fc.primary_supervisor_id FROM `solo_projects` sp JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id` WHERE sp.`id` = ?", [$soloProjectId]);
            if ($solo) {
                if ($userRole === 'supervisor') {
                    $hasAccess = ((int)$solo['supervisor_id'] === $userId || (int)$solo['primary_supervisor_id'] === $userId);
                    if (!$hasAccess) {
                        $cs = Database::fetchOne("SELECT 1 FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'", [(int)$solo['class_id'], $userId]);
                        $hasAccess = !empty($cs);
                    }
                } elseif ($userRole === 'student') {
                    $hasAccess = ((int)$solo['student_id'] === $userId);
                }
            }
        } elseif ($groupId > 0) {
            if ($userRole === 'supervisor') {
                $hasAccess = self::isGroupSupervisor($groupId, $userId);
            } elseif ($userRole === 'student') {
                $hasAccess = self::isGroupMember($groupId, $userId);
            }
        }

        if (!$hasAccess) {
            throw new RuntimeException("Unauthorized: You do not have permission to access this evidence file.");
        }

        $filePath = self::getEvidenceStorageDir() . '/completions/' . $task['completion_proof_file'];
        if (!file_exists($filePath)) {
            $filePath = self::getEvidenceStorageDir() . '/' . $task['completion_proof_file'];
            if (!file_exists($filePath)) {
                throw new RuntimeException("Evidence file is missing on the server storage.");
            }
        }

        $mime = mime_content_type($filePath) ?: 'application/octet-stream';
        $filename = 'Proof_' . preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $task['title']) . '_' . $task['completion_proof_file'];

        return [
            'file_path' => $filePath,
            'mime_type' => $mime,
            'filename' => $filename,
        ];
    }

    /**
     * Calculate task completion and metrics for a specific project week.
     * Only approved task completions count as officially completed.
     * Pending or rejected completion submissions do not count.
     * Weeks with 0 tasks planned are 0% (not 100%).
     */
    public static function calculateWeeklyProgress(int $groupId, int $weekNumber): array
    {
        self::ensureTaskLifecycleColumns();

        $stats = Database::fetchOne(
            "SELECT 
                COUNT(*) AS `total`,
                SUM(CASE 
                    WHEN COALESCE(`completion_status`, CASE WHEN `status` = 'completed' THEN 'approved' ELSE 'not_submitted' END) = 'approved' 
                    THEN 1 ELSE 0 
                END) AS `approved_count`,
                SUM(CASE 
                    WHEN `completion_status` = 'pending_review' 
                    THEN 1 ELSE 0 
                END) AS `pending_review_count`,
                SUM(CASE 
                    WHEN `completion_status` = 'rejected' 
                    THEN 1 ELSE 0 
                END) AS `rejected_count`,
                SUM(CASE 
                    WHEN `status` = 'in_progress' AND COALESCE(`completion_status`, 'not_submitted') NOT IN ('approved', 'pending_review') 
                    THEN 1 ELSE 0 
                END) AS `in_progress_count`,
                SUM(CASE 
                    WHEN `status` = 'pending' AND COALESCE(`completion_status`, 'not_submitted') = 'not_submitted' 
                    THEN 1 ELSE 0 
                END) AS `pending_count`
             FROM `group_tasks`
             WHERE `group_id` = ? AND `week_number` = ? AND `is_archived` = 0",
            [$groupId, $weekNumber]
        );

        $total = (int)($stats['total'] ?? 0);
        $approved = (int)($stats['approved_count'] ?? 0);
        $pendingReview = (int)($stats['pending_review_count'] ?? 0);
        $rejected = (int)($stats['rejected_count'] ?? 0);
        $inProgress = (int)($stats['in_progress_count'] ?? 0);
        $pending = (int)($stats['pending_count'] ?? 0);

        $pct = $total > 0 ? (int)round(($approved / $total) * 100) : 0;

        return [
            'week_number' => $weekNumber,
            'total_tasks' => $total,
            'completed_tasks' => $approved,
            'approved_tasks' => $approved,
            'pending_review_tasks' => $pendingReview,
            'rejected_tasks' => $rejected,
            'in_progress_tasks' => $inProgress,
            'pending_tasks' => $pending,
            'completion_percentage' => $pct,
            'has_tasks' => $total > 0,
            'status_label' => $total > 0 ? "{$pct}%" : 'Not Yet Planned (0%)',
        ];
    }

    /**
     * Retrieve tasks for a group with assignee, reporting, completion, and transfer metadata.
     */
    public static function getGroupTasks(int $groupId, array $filters = []): array
    {
        self::ensureTaskLifecycleColumns();
        $includeArchived = !empty($filters['include_archived']);
        $status = $filters['status'] ?? 'all';
        $approvalStatus = $filters['approval_status'] ?? 'all';
        $completionStatus = $filters['completion_status'] ?? 'all';
        $studentId = !empty($filters['student_id']) ? (int)$filters['student_id'] : 0;
        $weekNumber = !empty($filters['week_number']) ? (int)$filters['week_number'] : 0;

        $params = [$groupId];
        $where = ["gt.`group_id` = ?"];

        if (!$includeArchived) {
            $where[] = "gt.`is_archived` = 0";
        }

        if ($status !== 'all' && in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            $where[] = "gt.`status` = ?";
            $params[] = $status;
        }

        if ($approvalStatus !== 'all' && in_array($approvalStatus, ['pending', 'approved', 'rejected'], true)) {
            $where[] = "gt.`approval_status` = ?";
            $params[] = $approvalStatus;
        }

        if ($completionStatus !== 'all' && in_array($completionStatus, ['not_submitted', 'pending_review', 'approved', 'rejected'], true)) {
            $where[] = "gt.`completion_status` = ?";
            $params[] = $completionStatus;
        }

        if ($studentId > 0) {
            $where[] = "EXISTS (SELECT 1 FROM `group_task_assignees` gta WHERE gta.`task_id` = gt.`id` AND gta.`student_id` = ?)";
            $params[] = $studentId;
        }

        if ($weekNumber > 0) {
            $where[] = "gt.`week_number` = ?";
            $params[] = $weekNumber;
        }

        $whereSql = implode(' AND ', $where);

        $tasks = Database::fetchAll(
            "SELECT gt.*,
                    COALESCE(gt.`approval_status`, 'approved') AS `approval_status`,
                    COALESCE(gt.`completion_status`, CASE WHEN gt.`status` = 'completed' THEN 'approved' ELSE 'not_submitted' END) AS `completion_status`,
                    u_creator.`name` AS `creator_name`,
                    u_comp.`name` AS `completer_name`,
                    u_arch.`name` AS `archiver_name`,
                    u_rev.`name` AS `reviewer_name`,
                    u_sub.`name` AS `submitter_name`,
                    u_lrev.`name` AS `leader_reviewer_name`,
                    u_trans.`name` AS `transferred_by_name`,
                    (SELECT COUNT(*) FROM `weekly_report_task_links` wrtl WHERE wrtl.`task_id` = gt.`id`) AS `linked_reports_count`
             FROM `group_tasks` gt
             LEFT JOIN `users` u_creator ON gt.`created_by` = u_creator.`id`
             LEFT JOIN `users` u_comp ON gt.`completed_by` = u_comp.`id`
             LEFT JOIN `users` u_arch ON gt.`archived_by` = u_arch.`id`
             LEFT JOIN `users` u_rev ON gt.`reviewed_by` = u_rev.`id`
             LEFT JOIN `users` u_sub ON gt.`completion_submitted_by` = u_sub.`id`
             LEFT JOIN `users` u_lrev ON gt.`leader_reviewed_by` = u_lrev.`id`
             LEFT JOIN `users` u_trans ON gt.`transferred_by` = u_trans.`id`
             WHERE {$whereSql}
             ORDER BY gt.`is_archived` ASC, 
                      gt.`week_number` ASC,
                      FIELD(COALESCE(gt.`completion_status`, 'not_submitted'), 'pending_review', 'rejected', 'not_submitted', 'approved'),
                      FIELD(gt.`status`, 'in_progress', 'pending', 'completed'),
                      FIELD(gt.`priority`, 'high', 'medium', 'low'),
                      gt.`due_date` ASC, gt.`id` DESC",
            $params
        );

        // Fetch assignees for each task
        foreach ($tasks as &$task) {
            $assignees = Database::fetchAll(
                "SELECT u.`id`, u.`name`, u.`email`, sp.`roll_no`
                 FROM `group_task_assignees` gta
                 JOIN `users` u ON gta.`student_id` = u.`id`
                 LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE gta.`task_id` = ?
                 ORDER BY u.`name` ASC",
                [(int)$task['id']]
            );
            $task['assignees'] = $assignees;
            $task['assignee_names'] = array_column($assignees, 'name');
            $task['assignee_ids'] = array_column($assignees, 'id');
        }

        return $tasks;
    }

    /**
     * Submit a weekly progress report with multiple evidence attachments.
     */
    public static function submitWeeklyReport(int $groupId, int $studentId, array $data, array $files = []): array
    {
        if (!self::isGroupMember($groupId, $studentId)) {
            throw new RuntimeException("Unauthorized: You must be an active member of this group to submit weekly progress.");
        }

        $workCompleted = trim($data['work_completed'] ?? '');
        $description = trim($data['detailed_description'] ?? '');
        $challenges = trim($data['challenges_faced'] ?? '');
        $nextWeekPlan = trim($data['next_week_plan'] ?? '');
        $weekNumber = (int)($data['week_number'] ?? 0);
        $periodStart = !empty($data['period_start_date']) ? $data['period_start_date'] : null;
        $periodEnd = !empty($data['period_end_date']) ? $data['period_end_date'] : null;
        $linkedTaskIds = is_array($data['task_ids'] ?? null) ? array_map('intval', $data['task_ids']) : [];

        if (empty($workCompleted)) {
            throw new RuntimeException("Work Completed this week is required.");
        }
        if (empty($description)) {
            throw new RuntimeException("Detailed Work Description is required.");
        }

        // Calendar check
        $calendar = self::getWeeklyReportingCalendar($groupId);
        if ($weekNumber <= 0) {
            $weekNumber = $calendar['current_week'];
        }
        if (!$periodStart) {
            $periodStart = $calendar['start_date'];
        }
        if (!$periodEnd) {
            $periodEnd = $calendar['end_date'];
        }

        $tz = new DateTimeZone(self::TIMEZONE);
        $now = new DateTime('now', $tz);
        $targetDeadline = new DateTime($calendar['target_deadline'], $tz);
        $isLate = ($now > $targetDeadline) ? 1 : 0;

        $isLeader = self::isGroupLeader($groupId, $studentId) ? 1 : 0;

        Database::beginTransaction();
        try {
            // Check if there's already a report for this student for this week
            $existing = Database::fetchOne(
                "SELECT `id`, `status` FROM `weekly_progress_reports`
                 WHERE `group_id` = ? AND `student_id` = ? AND `week_number` = ?",
                [$groupId, $studentId, $weekNumber]
            );

            if ($existing) {
                // Update existing report (re-submission or draft revision)
                $reportId = (int)$existing['id'];
                Database::execute(
                    "UPDATE `weekly_progress_reports`
                     SET `period_start_date` = ?,
                         `period_end_date` = ?,
                         `work_completed` = ?,
                         `detailed_description` = ?,
                         `challenges_faced` = ?,
                         `next_week_plan` = ?,
                         `is_leader_report` = ?,
                         `status` = 'submitted',
                         `is_late` = ?,
                         `submitted_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [
                        $periodStart,
                        $periodEnd,
                        $workCompleted,
                        $description,
                        $challenges ?: null,
                        $nextWeekPlan ?: null,
                        $isLeader,
                        $isLate,
                        $reportId
                    ]
                );

                // Clear old task links
                Database::execute("DELETE FROM `weekly_report_task_links` WHERE `report_id` = ?", [$reportId]);
                $actionType = 'REPORT_UPDATED';
            } else {
                Database::execute(
                    "INSERT INTO `weekly_progress_reports`
                     (`group_id`, `student_id`, `week_number`, `period_start_date`, `period_end_date`,
                      `work_completed`, `detailed_description`, `challenges_faced`, `next_week_plan`,
                      `is_leader_report`, `status`, `is_late`, `submitted_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, UTC_TIMESTAMP())",
                    [
                        $groupId,
                        $studentId,
                        $weekNumber,
                        $periodStart,
                        $periodEnd,
                        $workCompleted,
                        $description,
                        $challenges ?: null,
                        $nextWeekPlan ?: null,
                        $isLeader,
                        $isLate
                    ]
                );
                $reportId = (int)Database::lastInsertId();
                $actionType = 'REPORT_SUBMITTED';
            }

            // Link tasks
            foreach ($linkedTaskIds as $tid) {
                if ($tid > 0) {
                    Database::execute(
                        "INSERT IGNORE INTO `weekly_report_task_links` (`report_id`, `task_id`) VALUES (?, ?)",
                        [$reportId, $tid]
                    );
                }
            }

            // Handle multi-file evidence uploads
            if (!empty($files)) {
                self::processReportEvidenceFiles($reportId, $studentId, $files);
            }

            // Log activity
            self::logActivity(
                $groupId,
                null,
                $reportId,
                $actionType,
                $studentId,
                null,
                "Week {$weekNumber} Report",
                null,
                ['is_late' => $isLate, 'tasks' => $linkedTaskIds, 'is_leader' => $isLeader]
            );

            // In-app notification to Group Leader (if submitted by member)
            $leaderId = (int)Database::fetchColumn("SELECT `leader_student_id` FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
            if ($studentId !== $leaderId) {
                $studentName = Database::fetchColumn("SELECT `name` FROM `users` WHERE `id` = ?", [$studentId]);
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'weekly_report_submitted', ?, ?)",
                    [
                        $leaderId,
                        "New Weekly Report: Week {$weekNumber}",
                        "{$studentName} has submitted their Week {$weekNumber} progress report."
                    ]
                );
            }

            Database::commit();

            return [
                'success' => true,
                'report_id' => $reportId,
                'message' => "Weekly progress report for Week {$weekNumber} submitted successfully." . ($isLate ? " (Noted as submitted after the Sunday 11:59 PM target)" : ""),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Process multi-attachment evidence files into stored_files & weekly_report_attachments.
     */
    private static function processReportEvidenceFiles(int $reportId, int $studentId, array $files): void
    {
        $storageDir = self::getEvidenceStorageDir();

        // Normalize files array (PHP $_FILES multi-file format or single file format)
        $normalizedFiles = [];
        if (isset($files['name']) && is_array($files['name'])) {
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                if (!empty($files['name'][$i]) && $files['error'][$i] === UPLOAD_ERR_OK) {
                    $normalizedFiles[] = [
                        'name' => $files['name'][$i],
                        'type' => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i],
                        'size' => $files['size'][$i],
                    ];
                }
            }
        } elseif (isset($files['name']) && !is_array($files['name']) && $files['error'] === UPLOAD_ERR_OK) {
            $normalizedFiles[] = $files;
        }

        foreach ($normalizedFiles as $file) {
            if ($file['size'] > self::MAX_FILE_SIZE) {
                throw new RuntimeException("File '{$file['name']}' exceeds the maximum allowed size of 20MB.");
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EVIDENCE_EXTENSIONS, true)) {
                throw new RuntimeException("File format '.{$ext}' is not permitted. Allowed formats: " . implode(', ', self::ALLOWED_EVIDENCE_EXTENSIONS));
            }

            // Secure disk key
            $diskKey = bin2hex(random_bytes(20)) . '.' . $ext;
            $destPath = $storageDir . '/' . $diskKey;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                if (!copy($file['tmp_name'], $destPath)) {
                    throw new RuntimeException("Failed to store file '{$file['name']}' securely.");
                }
            }

            $checksum = hash_file('sha256', $destPath);
            $mimeType = mime_content_type($destPath) ?: ($file['type'] ?? 'application/octet-stream');

            Database::execute(
                "INSERT INTO `stored_files` (`disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `uploaded_by`)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$diskKey, $file['name'], $mimeType, (int)$file['size'], $checksum, $studentId]
            );
            $fileId = (int)Database::lastInsertId();

            Database::execute(
                "INSERT INTO `weekly_report_attachments` (`report_id`, `file_id`, `caption`)
                 VALUES (?, ?, ?)",
                [$reportId, $fileId, $file['name']]
            );
        }
    }

    /**
     * Group Leader reviews weekly progress report.
     * CRITICAL RULE: Reviewing a report does NOT complete related tasks.
     */
    public static function reviewWeeklyReport(int $reportId, int $leaderUserId, string $action, ?string $feedback = null): array
    {
        $report = Database::fetchOne(
            "SELECT wpr.*, fg.`leader_student_id`, fg.`group_code`, u.`name` AS `student_name`
             FROM `weekly_progress_reports` wpr
             JOIN `fyp_groups` fg ON wpr.`group_id` = fg.`id`
             JOIN `users` u ON wpr.`student_id` = u.`id`
             WHERE wpr.`id` = ?",
            [$reportId]
        );

        if (!$report) {
            throw new RuntimeException("Weekly report not found.");
        }

        $groupId = (int)$report['group_id'];
        if (!self::isGroupLeader($groupId, $leaderUserId)) {
            throw new RuntimeException("Unauthorized: Only the assigned Group Leader can review weekly reports.");
        }

        if ($report['student_id'] == $leaderUserId) {
            throw new RuntimeException("Self-reported progress by Group Leader is submitted directly and reviewed by the Supervisor.");
        }

        if (!in_array($action, ['reviewed', 'changes_requested'], true)) {
            throw new RuntimeException("Invalid review action.");
        }

        $feedback = trim($feedback ?? '');

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `weekly_progress_reports`
                 SET `status` = ?,
                     `reviewed_by` = ?,
                     `reviewed_at` = UTC_TIMESTAMP(),
                     `leader_feedback` = ?
                 WHERE `id` = ?",
                [$action, $leaderUserId, $feedback ?: null, $reportId]
            );

            self::logActivity(
                $groupId,
                null,
                $reportId,
                $action === 'reviewed' ? 'REPORT_REVIEWED' : 'REPORT_CHANGES_REQUESTED',
                $leaderUserId,
                $report['status'],
                $action,
                $feedback
            );

            // Notify student
            $title = ($action === 'reviewed') ? "Weekly Report Reviewed" : "Changes Requested on Weekly Report";
            $body = ($action === 'reviewed') 
                ? "Your Group Leader marked your Week {$report['week_number']} report as reviewed."
                : "Your Group Leader requested changes on your Week {$report['week_number']} report. Feedback: {$feedback}";

            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'weekly_report_review', ?, ?)",
                [(int)$report['student_id'], $title, $body]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => ($action === 'reviewed') 
                    ? "Weekly report marked as reviewed. Note: Related tasks remain in their current status until explicitly marked complete."
                    : "Feedback sent and changes requested from student.",
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Fetch weekly reports for a group.
     */
    public static function getGroupWeeklyReports(int $groupId, array $filters = []): array
    {
        $params = [$groupId];
        $where = ["wpr.`group_id` = ?"];

        if (!empty($filters['student_id'])) {
            $where[] = "wpr.`student_id` = ?";
            $params[] = (int)$filters['student_id'];
        }

        if (!empty($filters['week_number'])) {
            $where[] = "wpr.`week_number` = ?";
            $params[] = (int)$filters['week_number'];
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "wpr.`status` = ?";
            $params[] = $filters['status'];
        }

        $whereSql = implode(' AND ', $where);

        $reports = Database::fetchAll(
            "SELECT wpr.*,
                    u.`name` AS `student_name`, u.`email` AS `student_email`, u.`username` AS `student_username`,
                    sp.`roll_no` AS `student_roll_no`,
                    u_rev.`name` AS `reviewer_name`,
                    (SELECT COUNT(*) FROM `weekly_report_attachments` wra WHERE wra.`report_id` = wpr.`id`) AS `attachment_count`
             FROM `weekly_progress_reports` wpr
             JOIN `users` u ON wpr.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `users` u_rev ON wpr.`reviewed_by` = u_rev.`id`
             WHERE {$whereSql}
             ORDER BY wpr.`week_number` DESC, wpr.`submitted_at` DESC",
            $params
        );

        foreach ($reports as &$rep) {
            // Fetch linked tasks
            $tasks = Database::fetchAll(
                "SELECT gt.`id`, gt.`title`, gt.`status`, gt.`priority`
                 FROM `weekly_report_task_links` wrtl
                 JOIN `group_tasks` gt ON wrtl.`task_id` = gt.`id`
                 WHERE wrtl.`report_id` = ?",
                [(int)$rep['id']]
            );
            $rep['tasks'] = $tasks;

            // Fetch attachments
            $attachments = Database::fetchAll(
                "SELECT wra.`id`, wra.`caption`, sf.`id` AS `file_id`, sf.`original_name`, sf.`mime_type`, sf.`size_bytes`
                 FROM `weekly_report_attachments` wra
                 JOIN `stored_files` sf ON wra.`file_id` = sf.`id`
                 WHERE wra.`report_id` = ?",
                [(int)$rep['id']]
            );
            $rep['attachments'] = $attachments;
        }

        return $reports;
    }

    /**
     * Fetch single report detail.
     */
    public static function getReportDetail(int $reportId): ?array
    {
        $report = Database::fetchOne(
            "SELECT wpr.*,
                    fg.`id` AS `group_id`, fg.`group_code`, COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    fg.`leader_student_id`,
                    u.`name` AS `student_name`, u.`email` AS `student_email`, u.`username` AS `student_username`,
                    sp.`roll_no` AS `student_roll_no`,
                    u_rev.`name` AS `reviewer_name`
             FROM `weekly_progress_reports` wpr
             JOIN `fyp_groups` fg ON wpr.`group_id` = fg.`id`
             JOIN `users` u ON wpr.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `users` u_rev ON wpr.`reviewed_by` = u_rev.`id`
             WHERE wpr.`id` = ?",
            [$reportId]
        );

        if (!$report) {
            return null;
        }

        $report['tasks'] = Database::fetchAll(
            "SELECT gt.`id`, gt.`title`, gt.`status`, gt.`priority`, gt.`expected_deliverable`
             FROM `weekly_report_task_links` wrtl
             JOIN `group_tasks` gt ON wrtl.`task_id` = gt.`id`
             WHERE wrtl.`report_id` = ?",
            [$reportId]
        );

        $report['attachments'] = Database::fetchAll(
            "SELECT wra.`id`, wra.`caption`, sf.`id` AS `file_id`, sf.`original_name`, sf.`mime_type`, sf.`size_bytes`
             FROM `weekly_report_attachments` wra
             JOIN `stored_files` sf ON wra.`file_id` = sf.`id`
             WHERE wra.`report_id` = ?",
            [$reportId]
        );

        return $report;
    }

    /**
     * Download authorized report evidence file stream.
     */
    public static function getReportEvidenceFileStream(int $fileId, int $userId, string $userRole): array
    {
        $fileRecord = Database::fetchOne(
            "SELECT sf.*, wra.`report_id`, wpr.`group_id`, fg.`supervisor_id`
             FROM `stored_files` sf
             JOIN `weekly_report_attachments` wra ON wra.`file_id` = sf.`id`
             JOIN `weekly_progress_reports` wpr ON wra.`report_id` = wpr.`id`
             JOIN `fyp_groups` fg ON wpr.`group_id` = fg.`id`
             WHERE sf.`id` = ?",
            [$fileId]
        );

        if (!$fileRecord) {
            throw new RuntimeException("Evidence file not found.");
        }

        if ($userRole === 'supervisor' && !self::isGroupSupervisor((int)$fileRecord['group_id'], $userId)) {
            throw new RuntimeException("Forbidden: You are not authorized to view evidence for this group.");
        }

        if ($userRole === 'student' && !self::isGroupMember((int)$fileRecord['group_id'], $userId)) {
            throw new RuntimeException("Forbidden: You are not a member of this FYP group.");
        }

        $filePath = self::getEvidenceStorageDir() . '/' . $fileRecord['disk_key'];
        if (!file_exists($filePath)) {
            throw new RuntimeException("Physical evidence document file missing from storage.");
        }

        return [
            'file_path' => $filePath,
            'download_filename' => $fileRecord['original_name'],
            'mime_type' => $fileRecord['mime_type'],
            'size_bytes' => (int)$fileRecord['size_bytes'],
        ];
    }

    /**
     * Supervisor Group Progress Overview table.
     */
    public static function getSupervisorGroupOverview(int $supervisorUserId, array $filters = []): array
    {
        $params = [$supervisorUserId, $supervisorUserId, $supervisorUserId];
        $where = ["(fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)"];
        $where[] = "fg.`status` != 'archived'";

        if (!empty($filters['class_id'])) {
            $where[] = "fg.`class_id` = ?";
            $params[] = (int)$filters['class_id'];
        }

        if (!empty($filters['group_id'])) {
            $where[] = "fg.`id` = ?";
            $params[] = (int)$filters['group_id'];
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $where[] = "(fg.`group_code` LIKE ? OR fg.`title` LIKE ? OR u_lead.`name` LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $whereSql = implode(' AND ', $where);

        $hasIsSoloCol = GroupService::hasIsSoloColumn();
        $selectIsSolo = $hasIsSoloCol ? "fg.`is_solo`," : "0 AS `is_solo`,";

        $groups = Database::fetchAll(
            "SELECT fg.`id`, fg.`group_code`, 
                    COALESCE(
                        (SELECT pv.`title` FROM `proposals` p 
                         JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id` 
                         WHERE p.`group_id` = fg.`id` AND pv.`title` IS NOT NULL AND TRIM(pv.`title`) != '' 
                         LIMIT 1),
                        (SELECT sp.`title` FROM `solo_projects` sp 
                         WHERE sp.`student_id` = fg.`leader_student_id` AND sp.`title` IS NOT NULL AND TRIM(sp.`title`) != '' 
                         LIMIT 1),
                        fg.`title`, 
                        fg.`group_code`
                    ) AS `project_title`,
                    fg.`status` AS `group_status`, fg.`duration_weeks`, fg.`start_date`, fg.`target_end_date`,
                    {$selectIsSolo}
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                    fc.`default_duration_weeks`,
                    u_lead.`id` AS `leader_id`, u_lead.`name` AS `leader_name`, u_lead.`email` AS `leader_email`,
                    (SELECT COUNT(*) FROM `group_members` gm WHERE gm.`group_id` = fg.`id` AND gm.`is_active` = 1) AS `member_count`,
                    (SELECT MAX(wpr.`submitted_at`) FROM `weekly_progress_reports` wpr WHERE wpr.`group_id` = fg.`id`) AS `latest_report_date`,
                    (SELECT p.`status` FROM `proposals` p WHERE p.`group_id` = fg.`id` ORDER BY p.`id` DESC LIMIT 1) AS `proposal_status`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` u_lead ON fg.`leader_student_id` = u_lead.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE {$whereSql}
             ORDER BY fc.`name` ASC, fg.`group_code` ASC",
            $params
        );

        $overview = [];
        foreach ($groups as $grp) {
            $gid = (int)$grp['id'];
            $progress = self::calculateProjectProgress($gid);
            $calendar = self::getWeeklyReportingCalendar($gid);

            $memberCount = (int)$grp['member_count'];
            $isSolo = ($memberCount === 1 || !empty($grp['is_solo']));
            $currentWeek = (int)($calendar['current_week'] ?? 1);

            // Fallback for leader details if leader_student_id is not set
            $leaderName = $grp['leader_name'] ?? '';
            $leaderEmail = $grp['leader_email'] ?? '';
            if (empty($leaderName) && $memberCount > 0) {
                $firstMember = Database::fetchOne(
                    "SELECT u.`name`, u.`email` FROM `group_members` gm
                     JOIN `users` u ON gm.`student_id` = u.`id`
                     WHERE gm.`group_id` = ? AND gm.`is_active` = 1
                     ORDER BY gm.`id` ASC LIMIT 1",
                    [$gid]
                );
                if ($firstMember) {
                    $leaderName = $firstMember['name'];
                    $leaderEmail = $firstMember['email'];
                }
            }

            // Accurate Weekly Report Status Logic:
            // 1. If proposal is not approved, weekly sprint deliverables & reporting have not officially started.
            // 2. If project has 0 tasks added, there are no tasks to report on (Awaiting Tasks).
            // 3. If no active members exist, no reports can be expected.
            // 4. If active, calculate reports submitted for current week vs deadline.
            $proposalStatus = strtolower((string)($grp['proposal_status'] ?? 'pending'));
            $isProposalApproved = ($proposalStatus === 'approved');
            $hasTasks = !empty($progress['has_tasks']) && (int)($progress['total_tasks'] ?? 0) > 0;

            if (!$isProposalApproved) {
                $reportingStatus = 'proposal_pending';
                $reportingStatusLabel = !empty($grp['proposal_status']) ? ('Proposal ' . ucfirst((string)$grp['proposal_status'])) : 'Awaiting Proposal';
                $missingReports = 0;
            } elseif (!$hasTasks) {
                $reportingStatus = 'awaiting_tasks';
                $reportingStatusLabel = 'Awaiting Tasks';
                $missingReports = 0;
            } elseif ($memberCount === 0) {
                $reportingStatus = 'no_members';
                $reportingStatusLabel = 'No Members';
                $missingReports = 0;
            } else {
                $reportsCount = (int)Database::fetchColumn(
                    "SELECT COUNT(DISTINCT `student_id`) FROM `weekly_progress_reports`
                     WHERE `group_id` = ? AND `week_number` = ?",
                    [$gid, $currentWeek]
                );
                $missingCurrentWeek = max(0, $memberCount - $reportsCount);
                $isOverdue = !empty($calendar['is_overdue']) || !empty($calendar['is_after_target']);

                if ($missingCurrentWeek === 0) {
                    $reportingStatus = 'up_to_date';
                    $reportingStatusLabel = 'Up to date';
                    $missingReports = 0;
                } elseif ($isOverdue) {
                    $reportingStatus = 'missing';
                    $missingReports = $missingCurrentWeek;
                    $reportingStatusLabel = "{$missingReports} missing (W{$currentWeek})";
                } else {
                    $reportingStatus = 'in_progress';
                    $missingReports = 0;
                    $reportingStatusLabel = "Due W{$currentWeek}";
                }
            }

            $overview[] = [
                'group_id' => $gid,
                'group_code' => $grp['group_code'],
                'project_title' => $grp['project_title'],
                'class_name' => $grp['class_name'] . ' (' . $grp['section'] . ')',
                'class_code' => $grp['class_code'],
                'leader_name' => $leaderName,
                'leader_email' => $leaderEmail,
                'is_solo' => $isSolo,
                'member_count' => $memberCount,
                'proposal_status' => $grp['proposal_status'] ?? 'pending',
                'group_status' => $grp['group_status'],
                'total_tasks' => $progress['total_tasks'],
                'completed_tasks' => $progress['completed_tasks'],
                'in_progress_tasks' => $progress['in_progress_tasks'],
                'pending_tasks' => $progress['pending_tasks'],
                'completion_percentage' => $progress['completion_percentage'],
                'has_tasks' => $progress['has_tasks'],
                'latest_report_date' => $grp['latest_report_date'],
                'missing_reports' => $missingReports,
                'reporting_status' => $reportingStatus,
                'reporting_status_label' => $reportingStatusLabel,
                'current_week' => $currentWeek,
                'duration_weeks' => $calendar['duration_weeks'],
            ];
        }

        return $overview;
    }

    /**
     * Get supervisor IDs associated with a group (direct supervisor, primary supervisor, and active co-supervisors).
     */
    public static function getGroupSupervisorIds(int $groupId): array
    {
        $group = Database::fetchOne(
            "SELECT fg.`supervisor_id`, fg.`class_id`, fc.`primary_supervisor_id`
             FROM `fyp_groups` fg
             LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );
        if (!$group) return [];
        $ids = [];
        if (!empty($group['supervisor_id'])) $ids[] = (int)$group['supervisor_id'];
        if (!empty($group['primary_supervisor_id'])) $ids[] = (int)$group['primary_supervisor_id'];
        if (!empty($group['class_id'])) {
            $cos = Database::fetchAll(
                "SELECT `supervisor_id` FROM `class_supervisors` WHERE `class_id` = ? AND `status` = 'active'",
                [(int)$group['class_id']]
            );
            foreach ($cos as $co) {
                $ids[] = (int)$co['supervisor_id'];
            }
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Supervisor reviews a group task (Approve or Reject with mandatory reason).
     */
    public static function supervisorReviewTask(int $taskId, int $supervisorId, string $decision, ?string $feedback = null): array
    {
        self::ensureTaskApprovalColumns();

        $task = Database::fetchOne(
            "SELECT gt.*, fg.`title` AS `group_name`, fg.`group_code`, fg.`leader_student_id`,
                    fg.`supervisor_id` AS `group_supervisor_id`, fc.`primary_supervisor_id`, fc.`id` AS `class_id`
             FROM `group_tasks` gt
             JOIN `fyp_groups` fg ON gt.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE gt.`id` = ?",
            [$taskId]
        );

        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        // Verify supervisor authorization
        $isAuthorized = (
            (int)$task['group_supervisor_id'] === $supervisorId ||
            (int)$task['primary_supervisor_id'] === $supervisorId ||
            (bool)Database::fetchColumn(
                "SELECT 1 FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
                [(int)$task['class_id'], $supervisorId]
            )
        );

        if (!$isAuthorized) {
            throw new RuntimeException("Unauthorized: You do not supervise this group or class.");
        }

        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException("Invalid review decision. Must be 'approved' or 'rejected'.");
        }

        $feedback = trim((string)$feedback);
        if ($decision === 'rejected' && strlen($feedback) < 5) {
            throw new RuntimeException("A mandatory rejection reason (minimum 5 characters) is required when rejecting a task.");
        }

        Database::beginTransaction();
        try {
            if ($decision === 'approved') {
                Database::execute(
                    "UPDATE `group_tasks` 
                     SET `approval_status` = 'approved',
                         `rejection_reason` = NULL,
                         `supervisor_feedback` = ?,
                         `reviewed_by` = ?,
                         `reviewed_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$feedback ?: null, $supervisorId, $taskId]
                );

                // Notify Group Leader
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'task_approved', 'Task Approved by Supervisor', ?)",
                    [
                        (int)$task['leader_student_id'],
                        "Your task '{$task['title']}' for Week {$task['week_number']} has been officially approved. Group members can now start working on it."
                    ]
                );
            } else {
                Database::execute(
                    "UPDATE `group_tasks` 
                     SET `approval_status` = 'rejected',
                         `rejection_reason` = ?,
                         `supervisor_feedback` = ?,
                         `reviewed_by` = ?,
                         `reviewed_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$feedback, $feedback, $supervisorId, $taskId]
                );

                // Notify Group Leader
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'task_rejected', 'Task Revision Required', ?)",
                    [
                        (int)$task['leader_student_id'],
                        "Your task '{$task['title']}' for Week {$task['week_number']} was rejected by your Supervisor. Reason: {$feedback}. Please edit and resubmit."
                    ]
                );
            }

            self::logActivity(
                (int)$task['group_id'],
                $taskId,
                null,
                ($decision === 'approved' ? 'TASK_SUPERVISOR_APPROVED' : 'TASK_SUPERVISOR_REJECTED'),
                $supervisorId,
                $task['approval_status'] ?? 'pending',
                $decision,
                $feedback
            );

            Database::commit();

            return [
                'success' => true,
                'decision' => $decision,
                'message' => ($decision === 'approved')
                    ? "Task '{$task['title']}' has been officially approved."
                    : "Task '{$task['title']}' was rejected with feedback recorded.",
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Reschedule Project Deadline (Supervisor only).
     */
    public static function rescheduleProjectDeadline(int $groupId, int $supervisorUserId, array $data): array
    {
        if (!self::isGroupSupervisor($groupId, $supervisorUserId)) {
            throw new RuntimeException("Unauthorized: You do not supervise this group.");
        }

        $group = Database::fetchOne("SELECT * FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
        if (!$group) {
            throw new RuntimeException("Group not found.");
        }

        $newWeeks = !empty($data['duration_weeks']) ? (int)$data['duration_weeks'] : null;
        $newEndDate = !empty($data['target_end_date']) ? $data['target_end_date'] : null;

        if (!$newWeeks && !$newEndDate) {
            throw new RuntimeException("Please provide a new duration in weeks or a new completion date.");
        }

        $tz = new DateTimeZone(self::TIMEZONE);
        $startDateStr = $group['start_date'] ?: date('Y-m-d', strtotime($group['created_at']));
        $startDate = new DateTime($startDateStr, $tz);

        if ($newWeeks) {
            $endDate = clone $startDate;
            $endDate->modify("+{$newWeeks} weeks");
            $newEndDate = $endDate->format('Y-m-d');
        } elseif ($newEndDate) {
            $endDate = new DateTime($newEndDate, $tz);
            $diffDays = (int)$startDate->diff($endDate)->format('%r%a');
            $newWeeks = max(1, (int)ceil($diffDays / 7));
        }

        Database::beginTransaction();
        try {
            $prevDuration = $group['duration_weeks'] ?? 'default';
            $prevEnd = $group['target_end_date'] ?? 'none';

            Database::execute(
                "UPDATE `fyp_groups` 
                 SET `duration_weeks` = ?, `target_end_date` = ?
                 WHERE `id` = ?",
                [$newWeeks, $newEndDate, $groupId]
            );

            // Log activity
            self::logActivity(
                $groupId,
                null,
                null,
                'PROJECT_DEADLINE_CHANGED',
                $supervisorUserId,
                "Duration: {$prevDuration} weeks, End: {$prevEnd}",
                "Duration: {$newWeeks} weeks, End: {$newEndDate}",
                $data['reason'] ?? null
            );

            // Notify group members
            $members = Database::fetchAll("SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1", [$groupId]);
            foreach ($members as $m) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'project_rescheduled', ?, ?)",
                    [
                        (int)$m['student_id'],
                        "Project Deadline Updated",
                        "Your supervisor has updated the project timeline to {$newWeeks} weeks (Target Completion: {$newEndDate})."
                    ]
                );
            }

            Database::commit();

            return [
                'success' => true,
                'message' => "Project deadline updated to {$newWeeks} weeks (Ending on {$newEndDate}). All historical reports and completed tasks have been preserved.",
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Log action in task_activity_history audit table.
     */
    public static function logActivity(
        int $groupId,
        ?int $taskId,
        ?int $reportId,
        string $actionType,
        int $performedBy,
        ?string $previousValue = null,
        ?string $newValue = null,
        ?string $reason = null,
        ?array $metadata = null
    ): void {
        Database::execute(
            "INSERT INTO `task_activity_history`
             (`group_id`, `task_id`, `report_id`, `action_type`, `performed_by`, `previous_value`, `new_value`, `reason`, `metadata_json`, `created_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
            [
                $groupId,
                $taskId,
                $reportId,
                $actionType,
                $performedBy,
                $previousValue,
                $newValue,
                $reason,
                $metadata ? json_encode($metadata) : null
            ]
        );
    }

    /**
     * Retrieve activity history for a group or task.
     */
    public static function getActivityHistory(int $groupId, ?int $taskId = null, int $limit = 50): array
    {
        $params = [$groupId];
        $where = ["tah.`group_id` = ?"];

        if ($taskId !== null) {
            $where[] = "tah.`task_id` = ?";
            $params[] = $taskId;
        }

        $whereSql = implode(' AND ', $where);

        return Database::fetchAll(
            "SELECT tah.*, u.`name` AS `actor_name`, u.`email` AS `actor_email`, u.`role` AS `actor_role`,
                    gt.`title` AS `task_title`,
                    wpr.`week_number` AS `report_week`
             FROM `task_activity_history` tah
             JOIN `users` u ON tah.`performed_by` = u.`id`
             LEFT JOIN `group_tasks` gt ON tah.`task_id` = gt.`id`
             LEFT JOIN `weekly_progress_reports` wpr ON tah.`report_id` = wpr.`id`
             WHERE {$whereSql}
             ORDER BY tah.`created_at` DESC
             LIMIT {$limit}",
            $params
        );
    }
}
