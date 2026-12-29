<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

class AnalyticsService
{
    /**
     * Build consistent SQL WHERE fragments for student filters.
     */
    private static function buildStudentFilterSql(array $filters, string $userAlias = 'u', string $spAlias = 'sp'): array
    {
        $sql = '';
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND {$spAlias}.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['cohort_id'])) {
            $sql .= " AND {$spAlias}.`cohort_id` = ?";
            $params[] = (int)$filters['cohort_id'];
        }
        if (!empty($filters['academic_session']) || !empty($filters['class_id']) || !empty($filters['supervisor_id'])) {
            $enrConds = ["ce.`student_id` = {$userAlias}.`id`", "ce.`status` = 'approved'"];
            if (!empty($filters['academic_session'])) {
                $enrConds[] = "fc_f.`academic_session` = ?";
                $params[] = $filters['academic_session'];
            }
            if (!empty($filters['class_id'])) {
                $enrConds[] = "fc_f.`id` = ?";
                $params[] = (int)$filters['class_id'];
            }
            if (!empty($filters['supervisor_id'])) {
                $enrConds[] = "(fc_f.`primary_supervisor_id` = ? OR EXISTS (SELECT 1 FROM `class_supervisors` cs_f WHERE cs_f.`class_id` = fc_f.`id` AND cs_f.`supervisor_id` = ? AND cs_f.`status` = 'active'))";
                $params[] = (int)$filters['supervisor_id'];
                $params[] = (int)$filters['supervisor_id'];
            }
            $sql .= " AND EXISTS (SELECT 1 FROM `class_enrollments` ce JOIN `fyp_classes` fc_f ON ce.`class_id` = fc_f.`id` WHERE " . implode(' AND ', $enrConds) . ")";
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND {$userAlias}.`created_at` >= ?";
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND {$userAlias}.`created_at` <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }
        return [$sql, $params];
    }

    /**
     * Build consistent SQL WHERE fragments for supervisor filters (counts DISTINCT supervisor accounts).
     */
    private static function buildSupervisorFilterSql(array $filters, string $userAlias = 'u', string $spAlias = 'sp'): array
    {
        $sql = '';
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND {$spAlias}.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['supervisor_id'])) {
            $sql .= " AND {$userAlias}.`id` = ?";
            $params[] = (int)$filters['supervisor_id'];
        }
        if (!empty($filters['academic_session']) || !empty($filters['class_id']) || !empty($filters['cohort_id'])) {
            $clsConds = ["(fc_s.`primary_supervisor_id` = {$userAlias}.`id` OR EXISTS (SELECT 1 FROM `class_supervisors` cs_s WHERE cs_s.`class_id` = fc_s.`id` AND cs_s.`supervisor_id` = {$userAlias}.`id` AND cs_s.`status` = 'active'))"];
            if (!empty($filters['academic_session'])) {
                $clsConds[] = "fc_s.`academic_session` = ?";
                $params[] = $filters['academic_session'];
            }
            if (!empty($filters['class_id'])) {
                $clsConds[] = "fc_s.`id` = ?";
                $params[] = (int)$filters['class_id'];
            }
            if (!empty($filters['cohort_id'])) {
                $clsConds[] = "fc_s.`cohort_id` = ?";
                $params[] = (int)$filters['cohort_id'];
            }
            $sql .= " AND EXISTS (SELECT 1 FROM `fyp_classes` fc_s WHERE " . implode(' AND ', $clsConds) . ")";
        }
        return [$sql, $params];
    }

    /**
     * Build consistent SQL WHERE fragments for class-scoped entities.
     */
    private static function buildClassFilterSql(array $filters, string $classAlias = 'c'): array
    {
        $sql = '';
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND {$classAlias}.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['academic_session'])) {
            $sql .= " AND {$classAlias}.`academic_session` = ?";
            $params[] = $filters['academic_session'];
        }
        if (!empty($filters['cohort_id'])) {
            $sql .= " AND {$classAlias}.`cohort_id` = ?";
            $params[] = (int)$filters['cohort_id'];
        }
        if (!empty($filters['semester'])) {
            $sql .= " AND {$classAlias}.`semester` = ?";
            $params[] = $filters['semester'];
        }
        if (!empty($filters['class_id'])) {
            $sql .= " AND {$classAlias}.`id` = ?";
            $params[] = (int)$filters['class_id'];
        }
        if (!empty($filters['supervisor_id'])) {
            $sql .= " AND ({$classAlias}.`primary_supervisor_id` = ? OR EXISTS (SELECT 1 FROM `class_supervisors` cs_c WHERE cs_c.`class_id` = {$classAlias}.`id` AND cs_c.`supervisor_id` = ? AND cs_c.`status` = 'active'))";
            $params[] = (int)$filters['supervisor_id'];
            $params[] = (int)$filters['supervisor_id'];
        }
        return [$sql, $params];
    }

    /**
     * Compute Institutional KPIs for Admin Dashboard.
     * Supports optional institutional filters: department_id, academic_session, cohort_id, semester, class_id, supervisor_id, date_from, date_to.
     */
    public static function getAdminDashboardMetrics(array $filters = []): array
    {
        // 1. Students (distinct accounts)
        [$stuFilterSql, $stuParams] = self::buildStudentFilterSql($filters, 'u', 'sp');
        $studentSql = "
            SELECT 
                COUNT(DISTINCT u.`id`) AS total_students,
                COUNT(DISTINCT CASE WHEN u.`status` = 'active' THEN u.`id` END) AS active_students,
                COUNT(DISTINCT CASE WHEN u.`status` IN ('pending_admin_approval', 'pending_email_verification') THEN u.`id` END) AS pending_students,
                COUNT(DISTINCT CASE WHEN u.`status` = 'suspended' OR EXISTS (SELECT 1 FROM `user_suspensions` us WHERE us.`user_id` = u.`id` AND us.`status` = 'active') THEN u.`id` END) AS suspended_students
            FROM `users` u
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            WHERE u.`role` = 'student' {$stuFilterSql}
        ";
        $stuRow = Database::fetchOne($studentSql, $stuParams) ?: [];

        // 2. Supervisors (distinct accounts — multi-class assignments never double-counted)
        [$supFilterSql, $supParams] = self::buildSupervisorFilterSql($filters, 'u', 'sp');
        $supSql = "
            SELECT 
                COUNT(DISTINCT u.`id`) AS total_supervisors,
                COUNT(DISTINCT CASE WHEN u.`status` = 'active' THEN u.`id` END) AS active_supervisors,
                COUNT(DISTINCT CASE WHEN u.`status` IN ('pending_admin_approval', 'pending_email_verification') THEN u.`id` END) AS pending_supervisors,
                COUNT(DISTINCT CASE WHEN u.`status` = 'suspended' THEN u.`id` END) AS suspended_supervisors
            FROM `users` u
            LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            WHERE u.`role` = 'supervisor' {$supFilterSql}
        ";
        $supRow = Database::fetchOne($supSql, $supParams) ?: [];

        // 3. Departments & Active/Archived Classes
        $deptCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `departments`");
        [$clsFilterSql, $clsParams] = self::buildClassFilterSql($filters, 'c');
        $classRow = Database::fetchOne("
            SELECT 
                COUNT(c.`id`) AS total_classes,
                SUM(CASE WHEN c.`status` = 'active' THEN 1 ELSE 0 END) AS active_classes,
                SUM(CASE WHEN c.`status` != 'active' THEN 1 ELSE 0 END) AS archived_classes,
                COUNT(DISTINCT CASE WHEN c.`status` = 'active' THEN c.`department_id` END) AS active_departments_count
            FROM `fyp_classes` c
            WHERE 1=1 {$clsFilterSql}
        ", $clsParams) ?: [];

        // 4. FYP Groups & Solo Projects
        $totalGroups = (int)Database::fetchColumn("
            SELECT COUNT(DISTINCT g.`id`)
            FROM `fyp_groups` g
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            WHERE 1=1 {$clsFilterSql}
        ", $clsParams);

        $totalSolo = 0;
        try {
            $totalSolo = (int)Database::fetchColumn("
                SELECT COUNT(DISTINCT sp_p.`id`)
                FROM `solo_projects` sp_p
                JOIN `fyp_classes` c ON sp_p.`class_id` = c.`id`
                WHERE 1=1 {$clsFilterSql}
            ", $clsParams);
        } catch (\Throwable $e) {
            $totalSolo = 0;
        }

        // 5. Proposals (current proposal state per group/solo project — never counts versions as projects)
        $propRow = Database::fetchOne("
            SELECT 
                COUNT(DISTINCT p.`id`) AS total_proposals,
                COUNT(DISTINCT CASE WHEN p.`status` = 'approved' THEN p.`id` END) AS approved_proposals,
                COUNT(DISTINCT CASE WHEN p.`status` = 'rejected' THEN p.`id` END) AS rejected_proposals,
                COUNT(DISTINCT CASE WHEN p.`status` = 'pending_review' THEN p.`id` END) AS pending_proposals
            FROM `proposals` p
            LEFT JOIN `fyp_groups` g ON p.`group_id` = g.`id`
            LEFT JOIN `solo_projects` sp_p ON p.`solo_project_id` = sp_p.`id`
            JOIN `fyp_classes` c ON COALESCE(g.`class_id`, sp_p.`class_id`) = c.`id`
            WHERE p.`status` NOT IN ('not_submitted', 'draft') {$clsFilterSql}
        ", $clsParams) ?: [];

        $submittedGroupsCount = (int)Database::fetchColumn("
            SELECT COUNT(DISTINCT g.`id`)
            FROM `fyp_groups` g
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            JOIN `proposals` p ON p.`group_id` = g.`id` AND p.`status` NOT IN ('not_submitted', 'draft')
            WHERE 1=1 {$clsFilterSql}
        ", $clsParams);

        $notSubmittedGroupsCount = max(0, $totalGroups - $submittedGroupsCount);

        // 6. Weekly Tasks
        $taskParams = $clsParams;
        $taskDateSql = '';
        if (!empty($filters['date_from'])) {
            $taskDateSql .= " AND t.`created_at` >= ?";
            $taskParams[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $taskDateSql .= " AND t.`created_at` <= ?";
            $taskParams[] = $filters['date_to'] . ' 23:59:59';
        }
        $taskRow = Database::fetchOne("
            SELECT 
                COUNT(t.`id`) AS total_assigned_tasks,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS submitted_tasks,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS approved_tasks,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS overdue_tasks
            FROM `weekly_tasks` t
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            WHERE t.`state` != 'cancelled' {$clsFilterSql} {$taskDateSql}
        ", $taskParams) ?: [];

        return [
            'total_students' => (int)($stuRow['total_students'] ?? 0),
            'active_students' => (int)($stuRow['active_students'] ?? 0),
            'pending_students' => (int)($stuRow['pending_students'] ?? 0),
            'suspended_students' => (int)($stuRow['suspended_students'] ?? 0),
            'total_supervisors' => (int)($supRow['total_supervisors'] ?? 0),
            'active_supervisors' => (int)($supRow['active_supervisors'] ?? 0),
            'pending_supervisors' => (int)($supRow['pending_supervisors'] ?? 0),
            'suspended_supervisors' => (int)($supRow['suspended_supervisors'] ?? 0),
            'total_departments' => $deptCount,
            'active_departments_count' => (int)($classRow['active_departments_count'] ?? 0),
            'total_classes' => (int)($classRow['total_classes'] ?? 0),
            'active_classes' => (int)($classRow['active_classes'] ?? 0),
            'archived_classes' => (int)($classRow['archived_classes'] ?? 0),
            'total_groups' => $totalGroups,
            'total_solo_projects' => $totalSolo,
            'submitted_groups_count' => $submittedGroupsCount,
            'not_submitted_groups_count' => $notSubmittedGroupsCount,
            'total_submitted_proposals' => (int)($propRow['total_proposals'] ?? 0),
            'approved_proposals' => (int)($propRow['approved_proposals'] ?? 0),
            'rejected_proposals' => (int)($propRow['rejected_proposals'] ?? 0),
            'pending_proposals' => (int)($propRow['pending_proposals'] ?? 0),
            'total_assigned_tasks' => (int)($taskRow['total_assigned_tasks'] ?? 0),
            'submitted_tasks' => (int)($taskRow['submitted_tasks'] ?? 0),
            'approved_tasks' => (int)($taskRow['approved_tasks'] ?? 0),
            'overdue_tasks' => (int)($taskRow['overdue_tasks'] ?? 0),
        ];
    }

    /**
     * Get filtered datasets for Admin Dashboard & Full Analytics charts.
     */
    public static function getAdminChartData(array $filters = []): array
    {
        [$stuFilterSql, $stuParams] = self::buildStudentFilterSql($filters, 'u', 'sp');
        [$supFilterSql, $supParams] = self::buildSupervisorFilterSql($filters, 'u', 'sp');
        [$clsFilterSql, $clsParams] = self::buildClassFilterSql($filters, 'c');

        // 1. Students by Department (filtered)
        $deptWhere = !empty($filters['department_id']) ? "WHERE d.`id` = " . (int)$filters['department_id'] : "";
        $studentsByDept = Database::fetchAll("
            SELECT d.`id`, d.`code`, d.`name`,
                   COUNT(DISTINCT u.`id`) AS `count`
            FROM `departments` d
            LEFT JOIN `student_profiles` sp ON d.`id` = sp.`department_id`
            LEFT JOIN `users` u ON sp.`user_id` = u.`id` AND u.`role` = 'student' {$stuFilterSql}
            {$deptWhere}
            GROUP BY d.`id`, d.`code`, d.`name`
            ORDER BY d.`code` ASC, d.`name` ASC
        ", $stuParams);

        // 2. Supervisors by Department (distinct accounts, filtered)
        $supervisorsByDept = Database::fetchAll("
            SELECT d.`id`, d.`code`, d.`name`,
                   COUNT(DISTINCT u.`id`) AS `count`
            FROM `departments` d
            LEFT JOIN `supervisor_profiles` sp ON d.`id` = sp.`department_id`
            LEFT JOIN `users` u ON sp.`user_id` = u.`id` AND u.`role` = 'supervisor' {$supFilterSql}
            {$deptWhere}
            GROUP BY d.`id`, d.`code`, d.`name`
            ORDER BY d.`code` ASC, d.`name` ASC
        ", $supParams);

        // 3. FYP Groups by Department (filtered)
        $groupsByDept = Database::fetchAll("
            SELECT d.`id`, d.`code`, d.`name`,
                   COUNT(DISTINCT g.`id`) AS `count`
            FROM `departments` d
            LEFT JOIN `fyp_classes` c ON d.`id` = c.`department_id` {$clsFilterSql}
            LEFT JOIN `fyp_groups` g ON c.`id` = g.`class_id`
            {$deptWhere}
            GROUP BY d.`id`, d.`code`, d.`name`
            ORDER BY d.`code` ASC, d.`name` ASC
        ", $clsParams);

        // 4. Proposal Status Distribution (per project, accurate Not submitted without bad subtraction)
        $metricsForProp = self::getAdminDashboardMetrics($filters);
        $proposalStatus = [
            ['status' => 'not_submitted', 'label' => 'Not submitted', 'count' => (int)$metricsForProp['not_submitted_groups_count']],
            ['status' => 'pending_review', 'label' => 'Under review', 'count' => (int)$metricsForProp['pending_proposals']],
            ['status' => 'approved', 'label' => 'Approved', 'count' => (int)$metricsForProp['approved_proposals']],
            ['status' => 'rejected', 'label' => 'Rejected', 'count' => (int)$metricsForProp['rejected_proposals']],
        ];

        // 5. Weekly Task Completion Trends (filtered)
        $taskParams = $clsParams;
        $taskDateSql = '';
        if (!empty($filters['date_from'])) {
            $taskDateSql .= " AND t.`created_at` >= ?";
            $taskParams[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $taskDateSql .= " AND t.`created_at` <= ?";
            $taskParams[] = $filters['date_to'] . ' 23:59:59';
        }
        $taskWeeklyTrends = Database::fetchAll("
            SELECT 
                t.`week_number`,
                COUNT(t.`id`) AS `total`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved`,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS `submitted`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue`
            FROM `weekly_tasks` t
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            WHERE t.`state` != 'cancelled' {$clsFilterSql} {$taskDateSql}
            GROUP BY t.`week_number`
            ORDER BY t.`week_number` ASC
            LIMIT 16
        ", $taskParams);

        // 6. On-Time vs Late Submissions (filtered)
        $subStats = Database::fetchOne("
            SELECT 
                COUNT(ts.`id`) AS `total_submissions`,
                SUM(CASE WHEN ts.`is_late` = 1 THEN 1 ELSE 0 END) AS `late_submissions`,
                SUM(CASE WHEN ts.`is_late` = 0 THEN 1 ELSE 0 END) AS `ontime_submissions`
            FROM `task_submissions` ts
            JOIN `weekly_tasks` t ON ts.`task_id` = t.`id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            WHERE 1=1 {$clsFilterSql}
        ", $clsParams) ?: ['total_submissions' => 0, 'late_submissions' => 0, 'ontime_submissions' => 0];

        // 7. Active vs Archived Classes (filtered)
        $classStatus = Database::fetchAll("
            SELECT c.`status`, COUNT(c.`id`) AS `count`
            FROM `fyp_classes` c
            WHERE 1=1 {$clsFilterSql}
            GROUP BY c.`status`
        ", $clsParams);

        // 8. Enrollment by Session (filtered)
        $enrollmentTrends = Database::fetchAll("
            SELECT 
                COALESCE(c.`academic_session`, 'Unassigned') AS `session_name`,
                COUNT(DISTINCT e.`student_id`) AS `enrolled_count`
            FROM `class_enrollments` e
            JOIN `fyp_classes` c ON e.`class_id` = c.`id`
            WHERE e.`status` = 'approved' {$clsFilterSql}
            GROUP BY c.`academic_session`
            ORDER BY c.`academic_session` ASC
        ", $clsParams);

        return [
            'students_by_dept' => $studentsByDept,
            'supervisors_by_dept' => $supervisorsByDept,
            'groups_by_dept' => $groupsByDept,
            'proposal_status' => $proposalStatus,
            'task_weekly_trends' => $taskWeeklyTrends,
            'submission_stats' => $subStats,
            'class_status' => $classStatus,
            'enrollment_trends' => $enrollmentTrends,
        ];
    }

    /**
     * Department-by-department student breakdown table for Full Analytics (Students tab).
     */
    public static function getAdminDepartmentBreakdown(array $filters = []): array
    {
        [$stuFilterSql, $stuParams] = self::buildStudentFilterSql($filters, 'u', 'sp');
        $deptWhere = !empty($filters['department_id']) ? "WHERE d.`id` = " . (int)$filters['department_id'] : "";

        return Database::fetchAll("
            SELECT d.`id`, d.`code`, d.`name`,
                   COUNT(DISTINCT u.`id`) AS `total_students`,
                   COUNT(DISTINCT CASE WHEN u.`status` = 'active' THEN u.`id` END) AS `active_students`,
                   COUNT(DISTINCT CASE WHEN u.`status` IN ('pending_admin_approval', 'pending_email_verification') THEN u.`id` END) AS `pending_students`,
                   COUNT(DISTINCT CASE WHEN u.`status` = 'suspended' OR EXISTS (SELECT 1 FROM `user_suspensions` us WHERE us.`user_id` = u.`id` AND us.`status` = 'active') THEN u.`id` END) AS `suspended_students`
            FROM `departments` d
            LEFT JOIN `student_profiles` sp ON d.`id` = sp.`department_id`
            LEFT JOIN `users` u ON sp.`user_id` = u.`id` AND u.`role` = 'student' {$stuFilterSql}
            {$deptWhere}
            GROUP BY d.`id`, d.`code`, d.`name`
            ORDER BY d.`code` ASC, d.`name` ASC
        ", $stuParams);
    }

    /**
     * Department-by-department distinct supervisor breakdown table for Full Analytics (Supervisors tab).
     */
    public static function getAdminSupervisorBreakdown(array $filters = []): array
    {
        [$supFilterSql, $supParams] = self::buildSupervisorFilterSql($filters, 'u', 'sp');
        $deptWhere = !empty($filters['department_id']) ? "WHERE d.`id` = " . (int)$filters['department_id'] : "";

        return Database::fetchAll("
            SELECT d.`id`, d.`code`, d.`name`,
                   COUNT(DISTINCT u.`id`) AS `total_supervisors`,
                   COUNT(DISTINCT CASE WHEN u.`status` = 'active' THEN u.`id` END) AS `active_supervisors`,
                   COUNT(DISTINCT CASE WHEN u.`status` IN ('pending_admin_approval', 'pending_email_verification') THEN u.`id` END) AS `pending_supervisors`,
                   COUNT(DISTINCT CASE WHEN u.`status` = 'suspended' THEN u.`id` END) AS `suspended_supervisors`
            FROM `departments` d
            LEFT JOIN `supervisor_profiles` sp ON d.`id` = sp.`department_id`
            LEFT JOIN `users` u ON sp.`user_id` = u.`id` AND u.`role` = 'supervisor' {$supFilterSql}
            {$deptWhere}
            GROUP BY d.`id`, d.`code`, d.`name`
            ORDER BY d.`code` ASC, d.`name` ASC
        ", $supParams);
    }

    /**
     * Compact class overview table for Full Analytics (Projects tab).
     */
    public static function getAdminClassBreakdown(array $filters = []): array
    {
        [$clsFilterSql, $clsParams] = self::buildClassFilterSql($filters, 'c');

        return Database::fetchAll("
            SELECT c.`id`, c.`name`, c.`class_code`, c.`academic_session`, c.`status`,
                   d.`code` AS `department_code`, d.`name` AS `department_name`,
                   u.`name` AS `supervisor_name`,
                   (SELECT COUNT(*) FROM `fyp_groups` g WHERE g.`class_id` = c.`id`) AS `group_count`
            FROM `fyp_classes` c
            JOIN `departments` d ON c.`department_id` = d.`id`
            LEFT JOIN `users` u ON c.`primary_supervisor_id` = u.`id`
            WHERE 1=1 {$clsFilterSql}
            ORDER BY c.`status` ASC, c.`name` ASC
        ", $clsParams);
    }

    /**
     * Compute scoped KPI metrics for a Supervisor Dashboard.
     */
    public static function getSupervisorDashboardMetrics(int $supervisorId, array $filters = []): array
    {
        $classFilterId = !empty($filters['class_id']) ? (int)$filters['class_id'] : 0;
        $sessionFilter = !empty($filters['academic_session']) ? trim((string)$filters['academic_session']) : '';

        $clsScopeSql = '';
        $clsScopeParams = [];
        if ($classFilterId > 0) {
            $clsScopeSql .= " AND fc.`id` = ?";
            $clsScopeParams[] = $classFilterId;
        }
        if ($sessionFilter !== '') {
            $clsScopeSql .= " AND fc.`academic_session` = ?";
            $clsScopeParams[] = $sessionFilter;
        }

        // 1. Classes Assigned (primary or active co-supervisor)
        $classSql = "
            SELECT COUNT(DISTINCT fc.`id`) 
            FROM `fyp_classes` fc 
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) {$clsScopeSql}
        ";
        $assignedClasses = (int)Database::fetchColumn($classSql, array_merge([$supervisorId, $supervisorId], $clsScopeParams));

        // 2. Groups Supervised (group supervisor, primary class supervisor, or active co-supervisor)
        $groupSql = "
            SELECT COUNT(DISTINCT fg.`id`) 
            FROM `fyp_groups` fg 
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) {$clsScopeSql}
        ";
        $totalGroups = (int)Database::fetchColumn($groupSql, array_merge([$supervisorId, $supervisorId, $supervisorId], $clsScopeParams));

        // 3. Enrolled Students in Supervisor's Classes
        $stuSql = "
            SELECT COUNT(DISTINCT e.`student_id`)
            FROM `class_enrollments` e
            JOIN `fyp_classes` fc ON e.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) AND e.`status` = 'approved' {$clsScopeSql}
        ";
        $totalEnrolled = (int)Database::fetchColumn($stuSql, array_merge([$supervisorId, $supervisorId], $clsScopeParams));

        // 4. Proposals (Pending Reviews, Approved, Rejected)
        $propSql = "
            SELECT 
                SUM(CASE WHEN p.`status` = 'pending_review' THEN 1 ELSE 0 END) AS `pending_proposals`,
                SUM(CASE WHEN p.`status` = 'approved' THEN 1 ELSE 0 END) AS `approved_proposals`,
                SUM(CASE WHEN p.`status` = 'rejected' THEN 1 ELSE 0 END) AS `rejected_proposals`
            FROM `proposals` p
            JOIN `fyp_groups` g ON p.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) {$clsScopeSql}
        ";
        $propRow = Database::fetchOne($propSql, array_merge([$supervisorId, $supervisorId, $supervisorId], $clsScopeParams)) ?: [];

        // 5. Weekly Tasks
        $taskSql = "
            SELECT 
                COUNT(*) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS `awaiting_review`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue_tasks`
            FROM `weekly_tasks` t
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) 
              AND t.`state` != 'cancelled' {$clsScopeSql}
        ";
        $taskRow = Database::fetchOne($taskSql, array_merge([$supervisorId, $supervisorId, $supervisorId, $supervisorId], $clsScopeParams)) ?: [];

        // 6. On-Time vs Late Submissions
        $subSql = "
            SELECT 
                SUM(CASE WHEN s.`is_late` = 0 THEN 1 ELSE 0 END) AS `ontime_submissions`,
                SUM(CASE WHEN s.`is_late` = 1 THEN 1 ELSE 0 END) AS `late_submissions`
            FROM `task_submissions` s
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) {$clsScopeSql}
        ";
        $subRow = Database::fetchOne($subSql, array_merge([$supervisorId, $supervisorId, $supervisorId, $supervisorId], $clsScopeParams)) ?: [];

        return [
            'total_assigned_classes' => $assignedClasses,
            'total_supervised_groups' => $totalGroups,
            'total_enrolled_students' => $totalEnrolled,
            'pending_proposal_reviews' => (int)($propRow['pending_proposals'] ?? 0),
            'approved_proposals' => (int)($propRow['approved_proposals'] ?? 0),
            'rejected_proposals' => (int)($propRow['rejected_proposals'] ?? 0),
            'total_weekly_tasks' => (int)($taskRow['total_tasks'] ?? 0),
            'tasks_awaiting_review' => (int)($taskRow['awaiting_review'] ?? 0),
            'awaiting_review' => (int)($taskRow['awaiting_review'] ?? 0),
            'approved_tasks' => (int)($taskRow['approved_tasks'] ?? 0),
            'overdue_tasks' => (int)($taskRow['overdue_tasks'] ?? 0),
            'ontime_submissions' => (int)($subRow['ontime_submissions'] ?? 0),
            'late_submissions' => (int)($subRow['late_submissions'] ?? 0),
        ];
    }

    /**
     * Compute scoped analytics datasets for Supervisor Analytics & Dashboard.
     */
    public static function getSupervisorChartData(int $supervisorId): array
    {
        // 1. Group-Wise Project Progress
        $groups = Database::fetchAll("
            SELECT 
                g.`id`, g.`group_code`, g.`title`,
                COUNT(t.`id`) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`
            FROM `fyp_groups` g
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            LEFT JOIN `weekly_tasks` t ON g.`id` = t.`group_id` AND t.`state` != 'cancelled'
            WHERE (g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            GROUP BY g.`id`, g.`group_code`, g.`title`
            ORDER BY g.`group_code` ASC
        ", [$supervisorId, $supervisorId, $supervisorId]);

        $groupProgress = [];
        foreach ($groups as $g) {
            $total = (int)$g['total_tasks'];
            $app = (int)$g['approved_tasks'];
            $pct = $total > 0 ? round(($app / $total) * 100, 1) : 0;
            $groupProgress[] = [
                'id' => $g['id'],
                'group_code' => $g['group_code'],
                'title' => $g['title'] ?: $g['group_code'],
                'total_tasks' => $total,
                'approved_tasks' => $app,
                'progress_percent' => $pct,
            ];
        }

        // 2. Class-Wise Task Completion
        $classes = Database::fetchAll("
            SELECT 
                c.`id`, c.`name`, c.`class_code`,
                COUNT(t.`id`) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`
            FROM `fyp_classes` c
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            LEFT JOIN `fyp_groups` g ON c.`id` = g.`class_id`
            LEFT JOIN `weekly_tasks` t ON g.`id` = t.`group_id` AND t.`state` != 'cancelled'
            WHERE (c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            GROUP BY c.`id`, c.`name`, c.`class_code`
            ORDER BY c.`name` ASC
        ", [$supervisorId, $supervisorId]);

        $classCompletion = [];
        foreach ($classes as $c) {
            $total = (int)$c['total_tasks'];
            $app = (int)$c['approved_tasks'];
            $pct = $total > 0 ? round(($app / $total) * 100, 1) : 0;
            $classCompletion[] = [
                'id' => $c['id'],
                'name' => $c['name'],
                'class_code' => $c['class_code'],
                'total_tasks' => $total,
                'approved_tasks' => $app,
                'completion_percent' => $pct,
            ];
        }

        // 3. Student Contribution Distribution (Tasks approved per student)
        $studentContrib = Database::fetchAll("
            SELECT 
                u.`name` AS `student_name`,
                sp.`roll_no`,
                COUNT(t.`id`) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue_tasks`
            FROM `weekly_tasks` t
            JOIN `users` u ON t.`assignee_student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) AND t.`state` != 'cancelled'
            GROUP BY u.`id`, u.`name`, sp.`roll_no`
            ORDER BY `approved_tasks` DESC
            LIMIT 15
        ", [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);

        // 4. Weekly Submission Trends
        $weeklySubmissions = Database::fetchAll("
            SELECT 
                t.`week_number`,
                COUNT(s.`id`) AS `total_submissions`,
                SUM(CASE WHEN s.`is_late` = 0 THEN 1 ELSE 0 END) AS `ontime`,
                SUM(CASE WHEN s.`is_late` = 1 THEN 1 ELSE 0 END) AS `late`
            FROM `task_submissions` s
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            GROUP BY t.`week_number`
            ORDER BY t.`week_number` ASC
            LIMIT 16
        ", [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);

        // 5. Proposal Approval Statistics
        $propStats = Database::fetchAll("
            SELECT 
                p.`status`,
                COUNT(*) AS `count`
            FROM `proposals` p
            JOIN `fyp_groups` g ON p.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            GROUP BY p.`status`
        ", [$supervisorId, $supervisorId, $supervisorId]);

        // 6. Pending vs Completed Work (Doughnut)
        $rawWb = Database::fetchOne("
            SELECT 
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved`,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS `submitted`,
                SUM(CASE WHEN t.`state` = 'in_progress' THEN 1 ELSE 0 END) AS `in_progress`,
                SUM(CASE WHEN t.`state` = 'pending' THEN 1 ELSE 0 END) AS `pending`,
                SUM(CASE WHEN t.`state` = 'changes_requested' THEN 1 ELSE 0 END) AS `changes_requested`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue`
            FROM `weekly_tasks` t
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) AND t.`state` != 'cancelled'
        ", [$supervisorId, $supervisorId, $supervisorId, $supervisorId]) ?: [];

        $workBreakdown = [
            'approved' => (int)($rawWb['approved'] ?? 0),
            'submitted' => (int)($rawWb['submitted'] ?? 0),
            'in_progress' => (int)($rawWb['in_progress'] ?? 0),
            'pending' => (int)($rawWb['pending'] ?? 0),
            'changes_requested' => (int)($rawWb['changes_requested'] ?? 0),
            'overdue' => (int)($rawWb['overdue'] ?? 0),
        ];

        // 7. Student Skill Distribution (Skills among enrolled students in supervisor's classes)
        $skillDistribution = Database::fetchAll("
            SELECT 
                s.`name` AS `skill_name`,
                COUNT(ss.`student_id`) AS `student_count`
            FROM `student_skills` ss
            JOIN `skills` s ON ss.`skill_id` = s.`id`
            JOIN `class_enrollments` e ON ss.`student_id` = e.`student_id` AND e.`status` = 'approved'
            JOIN `fyp_classes` c ON e.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            GROUP BY s.`id`, s.`name`
            ORDER BY `student_count` DESC
            LIMIT 10
        ", [$supervisorId, $supervisorId]);

        return [
            'group_progress' => $groupProgress,
            'class_completion' => $classCompletion,
            'student_contribution' => $studentContrib,
            'weekly_submissions' => $weeklySubmissions,
            'proposal_stats' => $propStats,
            'work_breakdown' => $workBreakdown,
            'skill_distribution' => $skillDistribution,
        ];
    }

    /**
     * Get Class Performance Overview table data for Supervisor Dashboard.
     */
    public static function getSupervisorClassOverview(int $supervisorId): array
    {
        $classes = Database::fetchAll("
            SELECT 
                c.`id`, c.`name`, c.`class_code`, c.`academic_session`, c.`semester`, c.`status`,
                c.`primary_supervisor_id`,
                COALESCE(cs.`role`, 'primary') AS `user_class_role`,
                u_prim.`name` AS `primary_supervisor_name`,
                u_prim.`email` AS `primary_supervisor_email`,
                (
                    SELECT COUNT(*) 
                    FROM `class_enrollments` e 
                    WHERE e.`class_id` = c.`id` AND e.`status` = 'approved'
                ) AS `total_students`,
                (
                    SELECT COUNT(*) 
                    FROM `fyp_groups` g 
                    WHERE g.`class_id` = c.`id`
                ) AS `total_groups`,
                (
                    SELECT COUNT(p.`id`)
                    FROM `proposals` p
                    JOIN `fyp_groups` g ON p.`group_id` = g.`id`
                    WHERE g.`class_id` = c.`id` AND p.`status` = 'approved'
                ) AS `approved_proposals`,
                (
                    SELECT COUNT(t.`id`)
                    FROM `weekly_tasks` t
                    JOIN `fyp_groups` g ON t.`group_id` = g.`id`
                    WHERE g.`class_id` = c.`id` AND t.`state` != 'cancelled'
                ) AS `total_tasks`,
                (
                    SELECT COUNT(t.`id`)
                    FROM `weekly_tasks` t
                    JOIN `fyp_groups` g ON t.`group_id` = g.`id`
                    WHERE g.`class_id` = c.`id` AND t.`state` = 'approved'
                ) AS `approved_tasks`,
                (
                    SELECT COUNT(DISTINCT t.`assignee_student_id`)
                    FROM `weekly_tasks` t
                    JOIN `fyp_groups` g ON t.`group_id` = g.`id`
                    WHERE g.`class_id` = c.`id` AND (t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')))
                ) AS `students_with_overdue`
            FROM `fyp_classes` c
            LEFT JOIN `users` u_prim ON c.`primary_supervisor_id` = u_prim.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            ORDER BY c.`created_at` DESC
        ", [$supervisorId, $supervisorId]);

        foreach ($classes as &$cls) {
            $cid = (int)$cls['id'];
            $cls['is_primary'] = ((int)$cls['primary_supervisor_id'] === $supervisorId);
            $cls['co_supervisors'] = Database::fetchAll(
                "SELECT cs.`supervisor_id`, u.`name`, u.`email`, cs.`role`, cs.`status`, cs.`created_at`, sp.`staff_code`
                 FROM `class_supervisors` cs
                 JOIN `users` u ON cs.`supervisor_id` = u.`id`
                 LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE cs.`class_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
                   AND cs.`supervisor_id` != ?
                 ORDER BY u.`name` ASC",
                [$cid, (int)($cls['primary_supervisor_id'] ?? 0)]
            );

            $totalTasks = (int)$cls['total_tasks'];
            $appTasks = (int)$cls['approved_tasks'];
            $cls['task_completion_percent'] = $totalTasks > 0 ? round(($appTasks / $totalTasks) * 100, 1) : 0;

            $totalGroups = (int)$cls['total_groups'];
            $appProps = (int)$cls['approved_proposals'];
            $cls['proposal_approval_percent'] = $totalGroups > 0 ? round(($appProps / $totalGroups) * 100, 1) : 0;
        }
        unset($cls);

        return $classes;
    }

    /**
     * Get FYP Group Performance Overview table data for Supervisor Dashboard.
     */
    public static function getSupervisorGroupOverview(int $supervisorId): array
    {
        $groups = Database::fetchAll("
            SELECT 
                g.`id`, g.`group_code`, g.`title` AS `group_title`, g.`status` AS `group_status`,
                c.`name` AS `class_name`, c.`academic_session`,
                uLeader.`name` AS `leader_name`,
                p.`status` AS `proposal_status`,
                pv.`title` AS `approved_project_title`,
                pp.`duration_weeks`, pp.`start_date`,
                (
                    SELECT COUNT(*) 
                    FROM `group_members` gm 
                    WHERE gm.`group_id` = g.`id` AND gm.`is_active` = 1
                ) AS `active_members_count`,
                (
                    SELECT COUNT(*) 
                    FROM `weekly_tasks` t 
                    WHERE t.`group_id` = g.`id` AND t.`state` != 'cancelled'
                ) AS `total_tasks`,
                (
                    SELECT COUNT(*) 
                    FROM `weekly_tasks` t 
                    WHERE t.`group_id` = g.`id` AND t.`state` = 'approved'
                ) AS `approved_tasks`,
                (
                    SELECT COUNT(*) 
                    FROM `weekly_tasks` t 
                    WHERE t.`group_id` = g.`id` AND t.`state` IN ('pending', 'in_progress', 'changes_requested')
                ) AS `pending_tasks`,
                (
                    SELECT COUNT(*) 
                    FROM `weekly_tasks` t 
                    WHERE t.`group_id` = g.`id` AND (t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')))
                ) AS `overdue_tasks`
            FROM `fyp_groups` g
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            LEFT JOIN `users` uLeader ON g.`leader_student_id` = uLeader.`id`
            LEFT JOIN `proposals` p ON g.`id` = p.`group_id`
            LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
            LEFT JOIN `project_plans` pp ON g.`id` = pp.`group_id` AND pp.`status` = 'approved'
            WHERE (g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            ORDER BY g.`created_at` DESC
        ", [$supervisorId, $supervisorId, $supervisorId]);

        foreach ($groups as &$grp) {
            $totalTasks = (int)$grp['total_tasks'];
            $appTasks = (int)$grp['approved_tasks'];
            $grp['overall_progress_percent'] = $totalTasks > 0 ? round(($appTasks / $totalTasks) * 100, 1) : 0;

            // Calculate current project week based on start_date
            $grp['current_week'] = 1;
            if (!empty($grp['start_date'])) {
                $start = strtotime($grp['start_date']);
                $now = time();
                if ($now >= $start) {
                    $weeksDiff = (int)floor(($now - $start) / (7 * 86400)) + 1;
                    $duration = (int)($grp['duration_weeks'] ?: 16);
                    $grp['current_week'] = min($weeksDiff, $duration);
                }
            }
        }

        return $groups;
    }

    /**
     * Get Complete Student Dashboard Data.
     * Enforces strict student data privacy: regular members cannot view private proposal feedback.
     */
    public static function getStudentDashboardData(int $studentId): array
    {
        // 1. Student Academic Profile & Active FYP Group
        $profile = Database::fetchOne("
            SELECT 
                u.`id`, u.`name`, u.`email`,
                sp.`roll_no`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`academic_session`,
                g.`id` AS `group_id`, g.`group_code`, g.`leader_student_id`,
                uLeader.`name` AS `leader_name`,
                uSup.`name` AS `supervisor_name`, uSup.`email` AS `supervisor_email`,
                pp.`id` AS `plan_id`, pp.`duration_weeks`, pp.`start_date`,
                pv.`title` AS `approved_project_title`,
                p.`id` AS `proposal_id`, p.`status` AS `proposal_status`
            FROM `users` u
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `departments` d ON sp.`department_id` = d.`id`
            JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
            LEFT JOIN `group_members` gm ON u.`id` = gm.`student_id` AND gm.`is_active` = 1
            LEFT JOIN `fyp_groups` g ON gm.`group_id` = g.`id`
            LEFT JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `users` uLeader ON g.`leader_student_id` = uLeader.`id`
            LEFT JOIN `users` uSup ON COALESCE(g.`supervisor_id`, fc.`primary_supervisor_id`) = uSup.`id`
            LEFT JOIN `proposals` p ON g.`id` = p.`group_id`
            LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
            LEFT JOIN `project_plans` pp ON g.`id` = pp.`group_id` AND pp.`status` = 'approved'
            WHERE u.`id` = ?
        ", [$studentId]) ?: [];

        // Populate class and program context for Solo or approved ungrouped students
        if (!empty($profile) && empty($profile['class_id'])) {
            $soloFallback = null;
            try {
                $soloFallback = Database::fetchOne("
                    SELECT
                        fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`academic_session`,
                        uSup.`name` AS `supervisor_name`, uSup.`email` AS `supervisor_email`,
                        spj.`duration_weeks`, spj.`start_date`,
                        p.`id` AS `proposal_id`, p.`status` AS `proposal_status`,
                        pv.`title` AS `approved_project_title`
                    FROM `solo_projects` spj
                    JOIN `fyp_classes` fc ON spj.`class_id` = fc.`id`
                    LEFT JOIN `users` uSup ON spj.`supervisor_id` = uSup.`id`
                    LEFT JOIN `proposals` p ON spj.`id` = p.`solo_project_id`
                    LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                    WHERE spj.`student_id` = ?
                    LIMIT 1
                ", [$studentId]);
            } catch (\Throwable $e) {}

            if ($soloFallback) {
                $profile = array_merge($profile, $soloFallback);
            } else {
                try {
                    $enrolledFallback = Database::fetchOne("
                        SELECT
                            fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`academic_session`,
                            uSup.`name` AS `supervisor_name`, uSup.`email` AS `supervisor_email`
                        FROM `class_enrollments` ce
                        JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
                        LEFT JOIN `users` uSup ON fc.`primary_supervisor_id` = uSup.`id`
                        WHERE ce.`student_id` = ? AND ce.`status` = 'approved'
                        ORDER BY ce.`id` DESC
                        LIMIT 1
                    ", [$studentId]);

                    if ($enrolledFallback) {
                        $profile = array_merge($profile, $enrolledFallback);
                    }
                } catch (\Throwable $e) {}
            }
        }

        if (!empty($profile['class_id'])) {
            $profile['co_supervisors'] = Database::fetchAll("
                SELECT u.`id`, u.`name`, u.`email`
                FROM `class_supervisors` cs
                JOIN `users` u ON cs.`supervisor_id` = u.`id`
                WHERE cs.`class_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
                  AND cs.`supervisor_id` != (SELECT COALESCE(fc.`primary_supervisor_id`, 0) FROM `fyp_classes` fc WHERE fc.`id` = ?)
                ORDER BY u.`name` ASC
            ", [(int)$profile['class_id'], (int)$profile['class_id']]);
        }

        $isLeader = !empty($profile['leader_student_id']) && (int)$profile['leader_student_id'] === $studentId;

        // Current Project Week
        $currentWeek = 1;
        if (!empty($profile['start_date'])) {
            $start = strtotime($profile['start_date']);
            $now = time();
            if ($now >= $start) {
                $weeksDiff = (int)floor(($now - $start) / (7 * 86400)) + 1;
                $duration = (int)($profile['duration_weeks'] ?: 16);
                $currentWeek = min($weeksDiff, $duration);
            }
        }
        $profile['current_week'] = $currentWeek;
        $profile['is_leader'] = $isLeader;

        // 2. Personal Task KPIs (8 Cards)
        $taskKpis = Database::fetchOne("
            SELECT 
                COUNT(*) AS `total_tasks`,
                SUM(CASE WHEN `state` = 'pending' THEN 1 ELSE 0 END) AS `pending_tasks`,
                SUM(CASE WHEN `state` = 'in_progress' THEN 1 ELSE 0 END) AS `in_progress_tasks`,
                SUM(CASE WHEN `state` = 'submitted' THEN 1 ELSE 0 END) AS `submitted_tasks`,
                SUM(CASE WHEN `state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`,
                SUM(CASE WHEN `is_overdue` = 1 OR (`due_at` < NOW() AND `state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue_tasks`
            FROM `weekly_tasks`
            WHERE `assignee_student_id` = ? AND `state` != 'cancelled'
        ", [$studentId]) ?: [
            'total_tasks' => 0, 'pending_tasks' => 0, 'in_progress_tasks' => 0,
            'submitted_tasks' => 0, 'approved_tasks' => 0, 'overdue_tasks' => 0
        ];

        // On-Time Submissions
        $ontimeCount = (int)Database::fetchColumn("
            SELECT COUNT(DISTINCT s.`task_id`)
            FROM `task_submissions` s
            WHERE s.`student_id` = ? AND s.`is_late` = 0
        ", [$studentId]);

        $totalAssigned = (int)$taskKpis['total_tasks'];
        $approvedCount = (int)$taskKpis['approved_tasks'];
        $completionPct = $totalAssigned > 0 ? round(($approvedCount / $totalAssigned) * 100, 1) : 0;

        $kpis = [
            'total_assigned_tasks' => $totalAssigned,
            'pending_tasks' => (int)$taskKpis['pending_tasks'],
            'in_progress_tasks' => (int)$taskKpis['in_progress_tasks'],
            'submitted_tasks' => (int)$taskKpis['submitted_tasks'],
            'approved_tasks' => $approvedCount,
            'overdue_tasks' => (int)$taskKpis['overdue_tasks'],
            'ontime_submissions' => $ontimeCount,
            'personal_completion_percent' => $completionPct,
        ];

        // 3. Weekly Progress Breakdown (for Weekly Progress Chart)
        $weeklyProgress = Database::fetchAll("
            SELECT 
                t.`week_number`,
                COUNT(t.`id`) AS `assigned_count`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_count`,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS `submitted_count`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue_count`
            FROM `weekly_tasks` t
            WHERE t.`assignee_student_id` = ? AND t.`state` != 'cancelled'
            GROUP BY t.`week_number`
            ORDER BY t.`week_number` ASC
        ", [$studentId]);

        // 4. Upcoming Deadlines (tasks due soon or overdue)
        $upcomingDeadlines = Database::fetchAll("
            SELECT 
                t.`id`, t.`title`, t.`week_number`, t.`due_at`, t.`revision_due_at`, t.`state`, t.`priority`, t.`is_overdue`
            FROM `weekly_tasks` t
            WHERE t.`assignee_student_id` = ? AND t.`state` NOT IN ('approved', 'cancelled')
            ORDER BY COALESCE(t.`revision_due_at`, t.`due_at`) ASC
            LIMIT 5
        ", [$studentId]);

        // 5. Recent Supervisor Feedback on Student Submissions
        $recentFeedback = Database::fetchAll("
            SELECT 
                tr.`decision`, tr.`feedback_text`, tr.`reviewed_at`,
                t.`title` AS `task_title`, t.`week_number`,
                uSup.`name` AS `supervisor_name`
            FROM `task_reviews` tr
            JOIN `task_submissions` ts ON tr.`task_submission_id` = ts.`id`
            JOIN `weekly_tasks` t ON ts.`task_id` = t.`id`
            JOIN `users` uSup ON tr.`supervisor_id` = uSup.`id`
            WHERE ts.`student_id` = ?
            ORDER BY tr.`reviewed_at` DESC
            LIMIT 5
        ", [$studentId]);

        // 6. Recent Notifications
        $notifications = Database::fetchAll("
            SELECT `id`, `type`, `title`, `body`, `read_at`, `created_at`
            FROM `notifications`
            WHERE `user_id` = ?
            ORDER BY `created_at` DESC
            LIMIT 5
        ", [$studentId]);

        // 7. Project Milestone Timeline
        $milestones = [];
        if (!empty($profile['plan_id'])) {
            $milestones = Database::fetchAll("
                SELECT 
                    t.`week_number`, t.`week_start_date`, t.`due_at`,
                    COUNT(t.`id`) AS `total_group_tasks`,
                    SUM(CASE WHEN t.`assignee_student_id` = ? THEN 1 ELSE 0 END) AS `my_tasks`,
                    SUM(CASE WHEN t.`assignee_student_id` = ? AND t.`state` = 'approved' THEN 1 ELSE 0 END) AS `my_approved`
                FROM `weekly_tasks` t
                WHERE t.`plan_id` = ? AND t.`state` != 'cancelled'
                GROUP BY t.`week_number`, t.`week_start_date`, t.`due_at`
                ORDER BY t.`week_number` ASC
            ", [$studentId, $studentId, (int)$profile['plan_id']]);
        }

        // 8. Leader-Specific Proposal Information
        $leaderProposalData = null;
        if (!empty($profile['group_id'])) {
            if ($isLeader) {
                // Group Leader gets full proposal versions and supervisor review feedback
                $proposal = Database::fetchOne("
                    SELECT p.*, pv.`title`, pv.`summary`, pv.`objectives`, pv.`submitted_at`, pv.`version_no`,
                           pr.`decision` AS `review_decision`, pr.`feedback_text` AS `supervisor_feedback`, pr.`decided_at`
                    FROM `proposals` p
                    LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                    LEFT JOIN `proposal_reviews` pr ON pv.`id` = pr.`proposal_version_id`
                    WHERE p.`group_id` = ?
                ", [(int)$profile['group_id']]);

                $versions = Database::fetchAll("
                    SELECT pv.*, pr.`decision` AS `review_decision`, pr.`feedback_text`, pr.`decided_at`
                    FROM `proposal_versions` pv
                    LEFT JOIN `proposal_reviews` pr ON pv.`id` = pr.`proposal_version_id`
                    WHERE pv.`proposal_id` = ?
                    ORDER BY pv.`version_no` DESC
                ", [(int)($proposal['id'] ?? 0)]);

                $leaderProposalData = [
                    'proposal' => $proposal,
                    'versions' => $versions,
                    'can_resubmit' => in_array($proposal['status'] ?? '', ['rejected', 'changes_requested', 'not_submitted'], true),
                ];
            } else {
                // Regular member only sees high-level status without supervisor private review text
                $proposal = Database::fetchOne("
                    SELECT p.`id`, p.`group_id`, p.`status`, pv.`title`, pv.`version_no`, pv.`submitted_at`
                    FROM `proposals` p
                    LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                    WHERE p.`group_id` = ?
                ", [(int)$profile['group_id']]);

                $leaderProposalData = [
                    'proposal' => $proposal,
                    'versions' => [],
                    'can_resubmit' => false,
                ];
            }
        }

        return [
            'profile' => $profile,
            'kpis' => $kpis,
            'weekly_progress' => $weeklyProgress,
            'upcoming_deadlines' => $upcomingDeadlines,
            'recent_feedback' => $recentFeedback,
            'notifications' => $notifications,
            'milestones' => $milestones,
            'leader_proposal' => $leaderProposalData,
        ];
    }
}
