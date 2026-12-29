<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;
use Throwable;

class SoloProjectService
{
    private static bool $schemaChecked = false;

    /**
     * Self-healing runtime schema check.
     */
    public static function ensureSoloProjectSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }

        try {
            $tableExists = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES 
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'solo_projects'"
            );

            if ($tableExists === 0) {
                Database::execute(
                    "CREATE TABLE IF NOT EXISTS `solo_projects` (
                        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `student_id` BIGINT UNSIGNED NOT NULL,
                        `class_id` BIGINT UNSIGNED NOT NULL,
                        `supervisor_id` BIGINT UNSIGNED NOT NULL,
                        `title` VARCHAR(255) NULL,
                        `status` ENUM('proposal_pending', 'active', 'completed', 'archived') NOT NULL DEFAULT 'proposal_pending',
                        `duration_weeks` INT UNSIGNED NULL DEFAULT 8,
                        `start_date` DATE NULL,
                        `target_end_date` DATE NULL,
                        `reporting_frequency` ENUM('daily', '2_days', '3_days', 'weekly', 'custom') NOT NULL DEFAULT 'weekly',
                        `reporting_interval_days` INT UNSIGNED NOT NULL DEFAULT 7,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY `uk_solo_student` (`student_id`),
                        INDEX `idx_solo_student` (`student_id`),
                        INDEX `idx_solo_class` (`class_id`),
                        INDEX `idx_solo_supervisor` (`supervisor_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            // Ensure proposals table has solo_project_id and nullable group_id
            $propColExists = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proposals' AND COLUMN_NAME = 'solo_project_id'"
            );
            if ($propColExists === 0) {
                Database::execute("ALTER TABLE `proposals` MODIFY COLUMN `group_id` BIGINT UNSIGNED NULL");
                Database::execute("ALTER TABLE `proposals` ADD COLUMN `solo_project_id` BIGINT UNSIGNED NULL AFTER `group_id`");
                Database::execute("ALTER TABLE `proposals` ADD UNIQUE KEY `uk_proposal_solo` (`solo_project_id`)");
            }

            // Ensure group_tasks table has solo_project_id and nullable group_id
            $gtColExists = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_tasks' AND COLUMN_NAME = 'solo_project_id'"
            );
            if ($gtColExists === 0) {
                Database::execute("ALTER TABLE `group_tasks` MODIFY COLUMN `group_id` BIGINT UNSIGNED NULL");
                Database::execute("ALTER TABLE `group_tasks` ADD COLUMN `solo_project_id` BIGINT UNSIGNED NULL AFTER `group_id`");
                Database::execute("ALTER TABLE `group_tasks` ADD INDEX `idx_gt_solo_project` (`solo_project_id`)");
            }

            self::$schemaChecked = true;
        } catch (Throwable $e) {
            // Silently permit ongoing operations if already altered or restricted
            self::$schemaChecked = true;
        }
    }

    /**
     * Determine if a student is an active Solo student.
     * A student is Solo ONLY if:
     * - They are in an active group with exactly 1 member (or is_solo = 1) in fyp_groups, OR
     * - They have an existing manual record in solo_projects.
     * Ungrouped students (no group, no solo_projects record) are NOT solo students.
     */
    public static function isSoloStudent(int $studentId): bool
    {
        // 1. Check if student is an active member of a solo FYP group
        $activeSoloGroup = Database::fetchOne(
            "SELECT 1 FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1 AND (fg.`is_solo` = 1 OR (
                 SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = fg.`id` AND gm2.`is_active` = 1
             ) = 1) LIMIT 1",
            [$studentId]
        );
        if (!empty($activeSoloGroup)) {
            return true;
        }

        // 2. Check if student has an existing manual solo_projects record
        $hasSoloProject = Database::fetchOne(
            "SELECT 1 FROM `solo_projects` WHERE `student_id` = ? LIMIT 1",
            [$studentId]
        );
        return !empty($hasSoloProject);
    }

    /**
     * Get a student's active approved class details.
     */
    public static function getSoloStudentClass(int $studentId): ?array
    {
        return Database::fetchOne(
            "SELECT ce.`id` AS `enrollment_id`, ce.`status` AS `enrollment_status`,
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`,
                    fc.`cohort_id`, fc.`department_id`, fc.`default_duration_weeks`, fc.`reporting_start_date`,
                    fc.`primary_supervisor_id`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                    dept.`name` AS `department_name`, dept.`code` AS `department_code`,
                    coh.`label` AS `cohort_label`
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             JOIN `departments` dept ON fc.`department_id` = dept.`id`
             JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
             JOIN `users` sup ON fc.`primary_supervisor_id` = sup.`id`
             WHERE ce.`student_id` = ? AND ce.`status` = 'approved'
             ORDER BY ce.`id` DESC LIMIT 1",
            [$studentId]
        );
    }

    /**
     * Fetch existing solo project record for a student.
     * DOES NOT automatically create fake solo projects.
     */
    public static function getSoloProjectByStudentId(int $studentId): ?array
    {
        self::ensureSoloProjectSchema();

        return Database::fetchOne(
            "SELECT sp.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    prof.`roll_no`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`,
                    dept.`name` AS `department_name`, coh.`label` AS `cohort_label`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`
             FROM `solo_projects` sp
             JOIN `users` u ON sp.`student_id` = u.`id`
             LEFT JOIN `student_profiles` prof ON u.`id` = prof.`user_id`
             JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
             JOIN `departments` dept ON fc.`department_id` = dept.`id`
             JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
             JOIN `users` sup ON sp.`supervisor_id` = sup.`id`
             WHERE sp.`student_id` = ?
             LIMIT 1",
            [$studentId]
        );
    }

    /**
     * Retrieve solo project record for a student.
     * CRITICAL RULE: NEVER automatically create or insert solo projects into MySQL.
     * Returns the existing record or null if the student is ungrouped.
     */
    public static function getOrCreateSoloProject(int $studentId): ?array
    {
        return self::getSoloProjectByStudentId($studentId);
    }

    /**
     * Get solo project by ID.
     */
    public static function getSoloProjectById(int $soloProjectId): ?array
    {
        self::ensureSoloProjectSchema();

        return Database::fetchOne(
            "SELECT sp.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    prof.`roll_no`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`,
                    dept.`name` AS `department_name`, coh.`label` AS `cohort_label`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`
             FROM `solo_projects` sp
             JOIN `users` u ON sp.`student_id` = u.`id`
             LEFT JOIN `student_profiles` prof ON u.`id` = prof.`user_id`
             JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
             JOIN `departments` dept ON fc.`department_id` = dept.`id`
             JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
             JOIN `users` sup ON sp.`supervisor_id` = sup.`id`
             WHERE sp.`id` = ?
             LIMIT 1",
            [$soloProjectId]
        );
    }

    /**
     * Get solo project proposal status.
     */
    public static function getSoloProposalStatus(int $soloProjectId): string
    {
        self::ensureSoloProjectSchema();

        $status = Database::fetchColumn(
            "SELECT `status` FROM `proposals` WHERE `solo_project_id` = ? LIMIT 1",
            [$soloProjectId]
        );
        return (string)($status ?: 'not_submitted');
    }

    /**
     * Configure solo project duration, timeline, and reporting frequency.
     */
    public static function configureSoloTimeline(int $soloProjectId, int $studentId, array $data): array
    {
        self::ensureSoloProjectSchema();

        $project = self::getSoloProjectById($soloProjectId);
        if (!$project) {
            throw new RuntimeException("Solo project #{$soloProjectId} not found.");
        }

        if ((int)$project['student_id'] !== $studentId) {
            throw new RuntimeException("Unauthorized: You do not own this solo project.");
        }

        $durationWeeks = max(1, min(104, (int)($data['duration_weeks'] ?? 8)));
        $startDate = !empty($data['start_date']) ? date('Y-m-d', strtotime((string)$data['start_date'])) : date('Y-m-d');
        $targetEndDate = !empty($data['target_end_date'])
            ? date('Y-m-d', strtotime((string)$data['target_end_date']))
            : date('Y-m-d', strtotime("{$startDate} +{$durationWeeks} weeks"));

        $frequency = strtolower(trim((string)($data['reporting_frequency'] ?? 'weekly')));
        if (!in_array($frequency, ['daily', '2_days', '3_days', 'weekly', 'custom'], true)) {
            $frequency = 'weekly';
        }

        $intervalDays = match ($frequency) {
            'daily' => 1,
            '2_days' => 2,
            '3_days' => 3,
            'weekly' => 7,
            'custom' => max(1, min(30, (int)($data['reporting_interval_days'] ?? 7))),
        };

        Database::execute(
            "UPDATE `solo_projects`
             SET `duration_weeks` = ?,
                 `start_date` = ?,
                 `target_end_date` = ?,
                 `reporting_frequency` = ?,
                 `reporting_interval_days` = ?
             WHERE `id` = ?",
            [$durationWeeks, $startDate, $targetEndDate, $frequency, $intervalDays, $soloProjectId]
        );

        return [
            'success' => true,
            'duration_weeks' => $durationWeeks,
            'start_date' => $startDate,
            'target_end_date' => $targetEndDate,
            'reporting_frequency' => $frequency,
            'reporting_interval_days' => $intervalDays,
        ];
    }

    /**
     * Calculate weekly progress and overall project progress for a solo project.
     * Formula: Average of weekly progress percentages across all configured weeks 1..N.
     */
    public static function calculateSoloProjectProgress(int $soloProjectId): array
    {
        self::ensureSoloProjectSchema();

        $project = self::getSoloProjectById($soloProjectId);
        $totalWeeks = max(1, (int)($project['duration_weeks'] ?? 8));

        $tasks = Database::fetchAll(
            "SELECT `id`, `week_number`, `status`, `completion_status`, `is_archived`
             FROM `group_tasks`
             WHERE `solo_project_id` = ? AND `is_archived` = 0",
            [$soloProjectId]
        );

        $tasksByWeek = [];
        $totalTasks = count($tasks);
        $completedTasks = 0;
        $inProgressTasks = 0;
        $pendingTasks = 0;

        foreach ($tasks as $t) {
            $w = (int)($t['week_number'] ?? 1);
            if (!isset($tasksByWeek[$w])) {
                $tasksByWeek[$w] = ['total' => 0, 'approved' => 0];
            }
            $tasksByWeek[$w]['total']++;

            $isApproved = ($t['completion_status'] === 'approved' || $t['status'] === 'completed');
            if ($isApproved) {
                $tasksByWeek[$w]['approved']++;
                $completedTasks++;
            } elseif ($t['status'] === 'in_progress') {
                $inProgressTasks++;
            } else {
                $pendingTasks++;
            }
        }

        $weeksBreakdown = [];
        $weeklySumPercent = 0.0;

        for ($w = 1; $w <= $totalWeeks; $w++) {
            $weekTotal = $tasksByWeek[$w]['total'] ?? 0;
            $weekApproved = $tasksByWeek[$w]['approved'] ?? 0;

            if ($weekTotal > 0) {
                $weekPct = round(($weekApproved / $weekTotal) * 100, 1);
            } else {
                $weekPct = 0.0;
            }

            $weeklySumPercent += $weekPct;
            $weeksBreakdown[$w] = [
                'week_number' => $w,
                'total_tasks' => $weekTotal,
                'approved_tasks' => $weekApproved,
                'completion_percent' => $weekPct,
                'has_tasks' => ($weekTotal > 0),
            ];
        }

        $overallProgress = round($weeklySumPercent / $totalWeeks, 1);

        return [
            'total_weeks' => $totalWeeks,
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'in_progress_tasks' => $inProgressTasks,
            'pending_tasks' => $pendingTasks,
            'completion_percentage' => min(100.0, max(0.0, $overallProgress)),
            'weeks_breakdown' => $weeksBreakdown,
            'status_label' => $totalTasks > 0 ? "{$completedTasks}/{$totalTasks} Tasks Approved" : 'No Tasks Added Yet',
        ];
    }

    /**
     * Get reporting calendar for a solo project.
     */
    public static function getSoloReportingCalendar(int $soloProjectId): ?array
    {
        $project = self::getSoloProjectById($soloProjectId);
        if (!$project) {
            return null;
        }

        $totalWeeks = max(1, (int)($project['duration_weeks'] ?? 8));
        $startDate = $project['start_date'] ? date('Y-m-d', strtotime($project['start_date'])) : date('Y-m-d');
        $intervalDays = max(1, (int)($project['reporting_interval_days'] ?? 7));

        $weeks = [];
        for ($w = 1; $w <= $totalWeeks; $w++) {
            $offsetDays = ($w - 1) * 7;
            $weekStart = date('Y-m-d', strtotime("{$startDate} +{$offsetDays} days"));
            $weekEnd = date('Y-m-d', strtotime("{$weekStart} +6 days"));
            $deadline = date('Y-m-d 23:59:59', strtotime($weekEnd));

            $weeks[$w] = [
                'week_number' => $w,
                'start_date' => $weekStart,
                'end_date' => $weekEnd,
                'deadline' => $deadline,
                'is_current' => (date('Y-m-d') >= $weekStart && date('Y-m-d') <= $weekEnd),
                'is_past' => (date('Y-m-d') > $weekEnd),
            ];
        }

        return [
            'total_weeks' => $totalWeeks,
            'reporting_frequency' => $project['reporting_frequency'] ?? 'weekly',
            'interval_days' => $intervalDays,
            'weeks' => $weeks,
        ];
    }

    /**
     * Get solo tasks.
     */
    public static function getSoloTasks(int $soloProjectId, array $filters = []): array
    {
        self::ensureSoloProjectSchema();

        $where = ["gt.`solo_project_id` = ?"];
        $params = [$soloProjectId];

        if (empty($filters['include_archived'])) {
            $where[] = "gt.`is_archived` = 0";
        }

        if (!empty($filters['week_number']) && (int)$filters['week_number'] > 0) {
            $where[] = "gt.`week_number` = ?";
            $params[] = (int)$filters['week_number'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'in_progress', 'completed'], true)) {
            $where[] = "gt.`status` = ?";
            $params[] = $filters['status'];
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT gt.*, 
                       u.`name` AS `creator_name`,
                       rev.`name` AS `reviewer_name`
                FROM `group_tasks` gt
                JOIN `users` u ON gt.`created_by` = u.`id`
                LEFT JOIN `users` rev ON gt.`leader_reviewed_by` = rev.`id`
                WHERE {$whereSql}
                ORDER BY gt.`week_number` ASC, gt.`id` ASC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Create a task for a solo project.
     * Automatically assigns to the solo student.
     */
    public static function createSoloTask(int $soloProjectId, int $studentId, array $data): array
    {
        self::ensureSoloProjectSchema();

        $project = self::getSoloProjectById($soloProjectId);
        if (!$project) {
            throw new RuntimeException("Solo project not found.");
        }

        if ((int)$project['student_id'] !== $studentId) {
            throw new RuntimeException("Unauthorized: You do not own this solo project.");
        }

        $title = trim((string)($data['title'] ?? ''));
        if (empty($title)) {
            throw new RuntimeException("Task title is required.");
        }

        $description = trim((string)($data['description'] ?? ''));
        $expectedDeliverable = trim((string)($data['expected_deliverable'] ?? ''));
        $priority = in_array($data['priority'] ?? '', ['low', 'medium', 'high'], true) ? $data['priority'] : 'medium';
        $weekNumber = max(1, (int)($data['week_number'] ?? 1));
        $startDate = !empty($data['start_date']) ? date('Y-m-d', strtotime((string)$data['start_date'])) : null;
        $dueDate = !empty($data['due_date']) ? date('Y-m-d', strtotime((string)$data['due_date'])) : null;

        Database::execute(
            "INSERT INTO `group_tasks`
                (`group_id`, `solo_project_id`, `created_by`, `title`, `description`, `expected_deliverable`,
                 `priority`, `status`, `start_date`, `due_date`, `week_number`, `completion_status`, `created_at`)
             VALUES (NULL, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, 'not_submitted', UTC_TIMESTAMP())",
            [
                $soloProjectId,
                $studentId,
                $title,
                $description,
                $expectedDeliverable,
                $priority,
                $startDate,
                $dueDate,
                $weekNumber
            ]
        );

        $taskId = (int)Database::lastInsertId();

        // Also add to group_task_assignees for schema consistency
        try {
            Database::execute(
                "INSERT INTO `group_task_assignees` (`task_id`, `student_id`) VALUES (?, ?)",
                [$taskId, $studentId]
            );
        } catch (Throwable $e) {}

        return ['success' => true, 'task_id' => $taskId];
    }

    /**
     * Transfer an incomplete solo task to another week with carry-forward %.
     */
    public static function transferSoloTask(int $taskId, int $studentId, int $targetWeek, int $percentage, string $reason): array
    {
        self::ensureSoloProjectSchema();

        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task || empty($task['solo_project_id'])) {
            throw new RuntimeException("Task not found.");
        }

        $project = self::getSoloProjectById((int)$task['solo_project_id']);
        if (!$project || (int)$project['student_id'] !== $studentId) {
            throw new RuntimeException("Unauthorized: You do not own this solo task.");
        }

        $targetWeek = max(1, min(104, $targetWeek));
        $percentage = max(0, min(100, $percentage));
        $originalWeek = (int)($task['week_number'] ?? 1);

        Database::execute(
            "UPDATE `group_tasks`
             SET `week_number` = ?,
                 `original_week_number` = COALESCE(`original_week_number`, ?),
                 `transfer_percentage` = ?,
                 `transferred_at` = UTC_TIMESTAMP(),
                 `transferred_by` = ?,
                 `transfer_reason` = ?,
                 `status` = 'in_progress',
                 `completion_status` = 'not_submitted'
             WHERE `id` = ?",
            [$targetWeek, $originalWeek, $percentage, $studentId, trim($reason), $taskId]
        );

        return ['success' => true, 'target_week' => $targetWeek];
    }

    /**
     * Submit solo task for completion review.
     */
    public static function submitSoloTaskCompletion(int $taskId, int $studentId, ?string $notes, ?array $file): array
    {
        self::ensureSoloProjectSchema();

        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task || empty($task['solo_project_id'])) {
            throw new RuntimeException("Task not found.");
        }

        $project = self::getSoloProjectById((int)$task['solo_project_id']);
        if (!$project || (int)$project['student_id'] !== $studentId) {
            throw new RuntimeException("Unauthorized: You do not own this solo task.");
        }

        $storedProofFile = null;
        if (!empty($file) && !empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
            $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'task_evidence';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }
            $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            $filename = 'evidence_solo_' . $taskId . '_' . time() . '.' . $ext;
            $dest = $uploadDir . DIRECTORY_SEPARATOR . $filename;
            if (move_uploaded_file($file['tmp_name'], $dest)) {
                $storedProofFile = $filename;
            }
        }

        Database::execute(
            "UPDATE `group_tasks`
             SET `completion_status` = 'pending_review',
                 `completion_submitted_at` = UTC_TIMESTAMP(),
                 `completion_submitted_by` = ?,
                 `completion_notes` = ?,
                 `completion_proof_file` = COALESCE(?, `completion_proof_file`)
             WHERE `id` = ?",
            [$studentId, trim((string)$notes), $storedProofFile, $taskId]
        );

        return ['success' => true];
    }

    /**
     * Review completion of a solo task (by supervisor or student auto-approval).
     */
    public static function reviewSoloTaskCompletion(int $taskId, int $reviewerId, string $status, string $feedback): array
    {
        self::ensureSoloProjectSchema();

        $task = Database::fetchOne("SELECT * FROM `group_tasks` WHERE `id` = ?", [$taskId]);
        if (!$task || empty($task['solo_project_id'])) {
            throw new RuntimeException("Task not found.");
        }

        $status = ($status === 'approved') ? 'approved' : 'rejected';
        if ($status === 'rejected' && empty(trim($feedback))) {
            throw new RuntimeException("Constructive feedback is required when requesting revisions.");
        }

        $taskStatus = ($status === 'approved') ? 'completed' : 'in_progress';
        $completedAt = ($status === 'approved') ? date('Y-m-d H:i:s') : null;

        Database::execute(
            "UPDATE `group_tasks`
             SET `completion_status` = ?,
                 `status` = ?,
                 `completed_at` = ?,
                 `leader_feedback` = ?,
                 `leader_reviewed_at` = UTC_TIMESTAMP(),
                 `leader_reviewed_by` = ?
             WHERE `id` = ?",
            [$status, $taskStatus, $completedAt, trim($feedback), $reviewerId, $taskId]
        );

        return ['success' => true, 'status' => $status];
    }

    /**
     * Fetch all solo projects supervised by a supervisor.
     */
    public static function getSupervisorSoloProjects(int $supervisorId, array $filters = []): array
    {
        self::ensureSoloProjectSchema();

        $sql = "SELECT sp.*, 
                       u.`name` AS `student_name`, u.`email` AS `student_email`,
                       prof.`roll_no`,
                       fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`,
                       dept.`name` AS `department_name`,
                       p.`status` AS `proposal_status`, p.`id` AS `proposal_id`,
                       pv.`title` AS `proposal_title`, pv.`id` AS `current_version_id`
                FROM `solo_projects` sp
                JOIN `users` u ON sp.`student_id` = u.`id`
                LEFT JOIN `student_profiles` prof ON u.`id` = prof.`user_id`
                JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                JOIN `departments` dept ON fc.`department_id` = dept.`id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                LEFT JOIN `proposals` p ON p.`solo_project_id` = sp.`id`
                LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                WHERE (fc.`primary_supervisor_id` = ? OR sp.`supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                  AND NOT EXISTS (
                      SELECT 1 FROM `group_members` gm 
                      WHERE gm.`student_id` = sp.`student_id` AND gm.`is_active` = 1
                  )";

        $params = [$supervisorId, $supervisorId, $supervisorId];

        if (!empty($filters['class_id'])) {
            $sql .= " AND fc.`id` = ?";
            $params[] = (int)$filters['class_id'];
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $sql .= " AND (u.`name` LIKE ? OR prof.`roll_no` LIKE ? OR sp.`title` LIKE ? OR pv.`title` LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY u.`name` ASC";

        $rows = Database::fetchAll($sql, $params);

        foreach ($rows as &$r) {
            $progress = self::calculateSoloProjectProgress((int)$r['id']);
            $r['progress'] = $progress;
            $r['completion_percentage'] = $progress['completion_percentage'];
            $r['total_tasks'] = $progress['total_tasks'];
            $r['completed_tasks'] = $progress['completed_tasks'];
        }
        unset($r);

        return $rows;
    }

    /**
     * Fetch all registered solo students in a class.
     * Must only return students who actually have an active solo_projects record.
     * Ungrouped students without solo projects are excluded.
     */
    public static function getSoloStudentsInClass(int $classId): array
    {
        return Database::fetchAll(
            "SELECT u.`id` AS `student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    u.`status` AS `user_status`,
                    sp.`roll_no`,
                    sp_proj.`id` AS `solo_project_id`, sp_proj.`status` AS `project_status`,
                    sp_proj.`title` AS `project_title`,
                    p.`status` AS `proposal_status`, p.`id` AS `proposal_id`
             FROM `solo_projects` sp_proj
             JOIN `users` u ON sp_proj.`student_id` = u.`id`
             JOIN `class_enrollments` ce ON ce.`student_id` = u.`id` AND ce.`class_id` = sp_proj.`class_id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `proposals` p ON p.`solo_project_id` = sp_proj.`id`
             WHERE sp_proj.`class_id` = ? AND ce.`status` = 'approved'
               AND NOT EXISTS (
                   SELECT 1 FROM `group_members` gm 
                   WHERE gm.`student_id` = u.`id` AND gm.`is_active` = 1
               )
             ORDER BY sp.`roll_no` ASC, u.`name` ASC",
            [$classId]
        );
    }
}

