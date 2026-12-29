<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use PDO;

class ReportService
{
    /**
     * Get report catalogue accessible by the given role.
     */
    public static function getAvailableReports(string $role): array
    {
        $all = [
            'admin' => [
                'admin_univ_overview' => [
                    'title' => 'University FYP Overview Report',
                    'description' => 'Institutional summary of departments, classes, supervisors, students, proposals, and task completion metrics.',
                    'category' => 'Executive & Institutional',
                ],
                'admin_dept_fyp' => [
                    'title' => 'Department-Wise FYP Report',
                    'description' => 'Breakdown of academic departments with student enrollment, supervisor allocation, groups, and progress.',
                    'category' => 'Academic Departments',
                ],
                'admin_class_progress' => [
                    'title' => 'Class-Wise Progress Report',
                    'description' => 'Performance, proposal approval, and task completion tracking across all active and archived classes.',
                    'category' => 'Classes & Cohorts',
                ],
                'admin_supervisor_workload' => [
                    'title' => 'Supervisor Workload Report',
                    'description' => 'Supervisory load audit including assigned classes, supervised FYP groups, and task review activity.',
                    'category' => 'Faculty & Supervision',
                ],
                'admin_student_perf' => [
                    'title' => 'Student Performance Report',
                    'description' => 'Comprehensive performance metrics for students including task completion, approvals, and overdue counts.',
                    'category' => 'Student Performance',
                ],
                'admin_group_perf' => [
                    'title' => 'Group Performance Report',
                    'description' => 'Institutional FYP group progress, approved proposals, and completion rates across all batches.',
                    'category' => 'FYP Groups',
                ],
                'admin_proposal_status' => [
                    'title' => 'Proposal Status Report',
                    'description' => 'University-wide proposal submissions, version histories, and current review determinations.',
                    'category' => 'Proposals',
                ],
                'admin_task_completion' => [
                    'title' => 'Weekly Task Completion Report',
                    'description' => 'Aggregate breakdown of weekly tasks, approval rates, and progression through the project lifecycle.',
                    'category' => 'Task Execution',
                ],
                'admin_ontime_late' => [
                    'title' => 'On-Time and Late Submission Report',
                    'description' => 'Punctuality analysis comparing task deadlines against student submission timestamps.',
                    'category' => 'Punctuality & Deadlines',
                ],
                'admin_overdue_tasks' => [
                    'title' => 'Overdue Task Report',
                    'description' => 'Detailed list of past-deadline tasks requiring administrative or supervisory intervention.',
                    'category' => 'Overdue & Exceptions',
                ],
            ],
            'supervisor' => [
                'sup_class_progress' => [
                    'title' => 'Class Progress Report',
                    'description' => 'Progress and task completion overview for all academic classes assigned to you.',
                    'category' => 'My Classes',
                ],
                'sup_group_progress' => [
                    'title' => 'Group Progress Report',
                    'description' => 'Project progress, approved proposals, and task statistics for your supervised FYP groups.',
                    'category' => 'My Groups',
                ],
                'sup_student_contrib' => [
                    'title' => 'Individual Student Contribution Report',
                    'description' => 'Individual task distribution and approved deliverables for students in your supervised groups.',
                    'category' => 'Student Contributions',
                ],
                'sup_weekly_task' => [
                    'title' => 'Weekly Task Report',
                    'description' => 'Full directory of assigned weekly tasks across your groups with real-time states and deadlines.',
                    'category' => 'Tasks & Milestones',
                ],
                'sup_proposal_summary' => [
                    'title' => 'Proposal Review Summary',
                    'description' => 'Historical summary of all proposal versions and review determinations for your groups.',
                    'category' => 'Proposals',
                ],
                'sup_student_submissions' => [
                    'title' => 'Student Submission History',
                    'description' => 'Record of all deliverables submitted by students in your supervised groups including punctuality.',
                    'category' => 'Submissions & Evidence',
                ],
                'sup_pending_overdue' => [
                    'title' => 'Pending and Overdue Work Report',
                    'description' => 'Actionable list of all pending submissions and overdue tasks across your supervised groups.',
                    'category' => 'Pending & Overdue',
                ],
            ],
            'student' => [
                'stu_assigned_tasks' => [
                    'title' => 'Assigned Tasks Report',
                    'description' => 'Complete ledger of all individual FYP tasks assigned to you by your supervisor.',
                    'category' => 'My Tasks',
                ],
                'stu_submitted_tasks' => [
                    'title' => 'Submitted Tasks Report',
                    'description' => 'Record of all task deliverables and evidence files you have submitted for review.',
                    'category' => 'My Submissions',
                ],
                'stu_approved_tasks' => [
                    'title' => 'Approved Tasks Report',
                    'description' => 'Verified record of all tasks approved by your supervisor toward your final graduation.',
                    'category' => 'Approved Milestones',
                ],
                'stu_weekly_progress' => [
                    'title' => 'Personal Weekly Progress Report',
                    'description' => 'Week-by-week timeline of assigned versus completed project deliverables.',
                    'category' => 'My Progress',
                ],
                'stu_submission_history' => [
                    'title' => 'Task Submission History Report',
                    'description' => 'Chronological submission history with version timestamps and punctuality records.',
                    'category' => 'Submission Log',
                ],
                'stu_supervisor_feedback' => [
                    'title' => 'Supervisor Task Feedback Report',
                    'description' => 'Summary of written review comments, directives, and approvals provided on your tasks.',
                    'category' => 'Faculty Feedback',
                ],
            ],
        ];

        return $all[$role] ?? [];
    }

    /**
     * Generate report dataset based on key, role, user ID, and applied filters.
     * Enforces strict backend authorization and isolation.
     */
    public static function generateReport(string $reportKey, string $role, int $userId, array $filters = []): array
    {
        $available = self::getAvailableReports($role);
        if (!isset($available[$reportKey])) {
            throw new \InvalidArgumentException("Unauthorized or non-existent report key [{$reportKey}] for role [{$role}].");
        }

        $meta = $available[$reportKey];
        $user = Database::fetchOne("SELECT `name`, `role` FROM `users` WHERE `id` = ?", [$userId]);
        $userName = $user ? "{$user['name']} (" . ucfirst($user['role']) . ")" : 'System User';

        $report = [
            'key' => $reportKey,
            'title' => $meta['title'],
            'description' => $meta['description'],
            'category' => $meta['category'],
            'generated_at' => date('Y-m-d H:i:s T'),
            'generated_by' => $userName,
            'filters' => $filters,
            'kpis' => [],
            'headers' => [],
            'rows' => [],
            'summary' => '',
        ];

        switch ($reportKey) {
            // ==========================================
            // ADMIN REPORTS (1-10)
            // ==========================================
            case 'admin_univ_overview':
                return self::genAdminUnivOverview($report, $filters);
            case 'admin_dept_fyp':
                return self::genAdminDeptFyp($report, $filters);
            case 'admin_class_progress':
                return self::genAdminClassProgress($report, $filters);
            case 'admin_supervisor_workload':
                return self::genAdminSupervisorWorkload($report, $filters);
            case 'admin_student_perf':
                return self::genAdminStudentPerf($report, $filters);
            case 'admin_group_perf':
                return self::genAdminGroupPerf($report, $filters);
            case 'admin_proposal_status':
                return self::genAdminProposalStatus($report, $filters);
            case 'admin_task_completion':
                return self::genAdminTaskCompletion($report, $filters);
            case 'admin_ontime_late':
                return self::genAdminOntimeLate($report, $filters);
            case 'admin_overdue_tasks':
                return self::genAdminOverdueTasks($report, $filters);

            // ==========================================
            // SUPERVISOR REPORTS (1-7)
            // ==========================================
            case 'sup_class_progress':
                return self::genSupClassProgress($report, $userId, $filters);
            case 'sup_group_progress':
                return self::genSupGroupProgress($report, $userId, $filters);
            case 'sup_student_contrib':
                return self::genSupStudentContrib($report, $userId, $filters);
            case 'sup_weekly_task':
                return self::genSupWeeklyTask($report, $userId, $filters);
            case 'sup_proposal_summary':
                return self::genSupProposalSummary($report, $userId, $filters);
            case 'sup_student_submissions':
                return self::genSupStudentSubmissions($report, $userId, $filters);
            case 'sup_pending_overdue':
                return self::genSupPendingOverdue($report, $userId, $filters);

            // ==========================================
            // STUDENT REPORTS (1-6)
            // ==========================================
            case 'stu_assigned_tasks':
                return self::genStuAssignedTasks($report, $userId, $filters);
            case 'stu_submitted_tasks':
                return self::genStuSubmittedTasks($report, $userId, $filters);
            case 'stu_approved_tasks':
                return self::genStuApprovedTasks($report, $userId, $filters);
            case 'stu_weekly_progress':
                return self::genStuWeeklyProgress($report, $userId, $filters);
            case 'stu_submission_history':
                return self::genStuSubmissionHistory($report, $userId, $filters);
            case 'stu_supervisor_feedback':
                return self::genStuSupervisorFeedback($report, $userId, $filters);

            default:
                throw new \InvalidArgumentException("Handler for report [{$reportKey}] not implemented.");
        }
    }

    // --------------------------------------------------------------------------
    // ADMIN REPORT BUILDERS
    // --------------------------------------------------------------------------

    private static function genAdminUnivOverview(array $rep, array $filters): array
    {
        $metrics = AnalyticsService::getAdminDashboardMetrics($filters);
        $rep['kpis'] = [
            'Total Registered Students' => number_format($metrics['total_students']),
            'Active Students' => number_format($metrics['active_students']),
            'Total Supervisors' => number_format($metrics['total_supervisors']),
            'Academic Departments' => number_format($metrics['total_departments']),
            'Active Classes' => number_format($metrics['active_classes']),
            'FYP Groups' => number_format($metrics['total_groups']),
            'Approved Proposals' => number_format($metrics['approved_proposals']),
            'Approved Tasks' => number_format($metrics['approved_tasks']),
        ];

        $rep['headers'] = ['Department', 'Code', 'Total Students', 'Active Students', 'Supervisors', 'Active Classes', 'FYP Groups', 'Approved Tasks %'];
        $depts = Database::fetchAll("
            SELECT 
                d.`name`, d.`code`,
                (SELECT COUNT(*) FROM `student_profiles` sp WHERE sp.`department_id` = d.`id`) AS stu_total,
                (SELECT COUNT(*) FROM `student_profiles` sp JOIN `users` u ON sp.`user_id` = u.`id` WHERE sp.`department_id` = d.`id` AND u.`status` = 'active') AS stu_active,
                (SELECT COUNT(*) FROM `supervisor_profiles` sup WHERE sup.`department_id` = d.`id`) AS sup_total,
                (SELECT COUNT(*) FROM `fyp_classes` c WHERE c.`department_id` = d.`id` AND c.`status` = 'active') AS class_active,
                (SELECT COUNT(*) FROM `fyp_groups` g JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id`) AS group_total,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id` AND t.`state` != 'cancelled') AS total_tasks,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id` AND t.`state` = 'approved') AS approved_tasks
            FROM `departments` d
            ORDER BY d.`name` ASC
        ");

        foreach ($depts as $d) {
            $tt = (int)$d['total_tasks'];
            $at = (int)$d['approved_tasks'];
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                $d['name'], $d['code'], (string)$d['stu_total'], (string)$d['stu_active'],
                (string)$d['sup_total'], (string)$d['class_active'], (string)$d['group_total'], $pct
            ];
        }

        $rep['summary'] = "University FYP operations cover " . count($depts) . " departments with " . $metrics['total_groups'] . " registered FYP groups.";
        return $rep;
    }

    private static function genAdminDeptFyp(array $rep, array $filters): array
    {
        $rep['headers'] = ['Department Name', 'Code', 'Cohorts', 'Active Classes', 'Supervisors', 'Students', 'FYP Groups', 'Approved Proposals', 'Task Completion %'];
        $rows = Database::fetchAll("
            SELECT 
                d.`name`, d.`code`,
                (SELECT COUNT(*) FROM `cohorts` co WHERE co.`department_id` = d.`id`) AS cohort_count,
                (SELECT COUNT(*) FROM `fyp_classes` c WHERE c.`department_id` = d.`id` AND c.`status` = 'active') AS class_count,
                (SELECT COUNT(*) FROM `supervisor_profiles` sup WHERE sup.`department_id` = d.`id`) AS sup_count,
                (SELECT COUNT(*) FROM `student_profiles` sp WHERE sp.`department_id` = d.`id`) AS stu_count,
                (SELECT COUNT(*) FROM `fyp_groups` g JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id`) AS group_count,
                (SELECT COUNT(*) FROM `proposals` p JOIN `fyp_groups` g ON p.`group_id` = g.`id` JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id` AND p.`status` = 'approved') AS app_props,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id` AND t.`state` != 'cancelled') AS total_tasks,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` JOIN `fyp_classes` c ON g.`class_id` = c.`id` WHERE c.`department_id` = d.`id` AND t.`state` = 'approved') AS app_tasks
            FROM `departments` d
            ORDER BY d.`name` ASC
        ");

        $totalGroups = 0;
        foreach ($rows as $r) {
            $totalGroups += (int)$r['group_count'];
            $tt = (int)$r['total_tasks'];
            $at = (int)$r['app_tasks'];
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                $r['name'], $r['code'], (string)$r['cohort_count'], (string)$r['class_count'],
                (string)$r['sup_count'], (string)$r['stu_count'], (string)$r['group_count'],
                (string)$r['app_props'], $pct
            ];
        }

        $rep['kpis'] = [
            'Total Departments' => count($rows),
            'Total FYP Groups' => $totalGroups,
        ];
        return $rep;
    }

    private static function genAdminClassProgress(array $rep, array $filters): array
    {
        $rep['headers'] = ['Class Code', 'Class Name', 'Department', 'Session', 'Primary Supervisor', 'Students', 'Groups', 'Approved Tasks %', 'Overdue Tasks', 'Status'];
        $sql = "
            SELECT 
                c.`class_code`, c.`name`, d.`name` AS `department_name`, c.`academic_session`,
                uSup.`name` AS `supervisor_name`, c.`status`,
                (SELECT COUNT(*) FROM `class_enrollments` e WHERE e.`class_id` = c.`id` AND e.`status` = 'approved') AS stu_count,
                (SELECT COUNT(*) FROM `fyp_groups` g WHERE g.`class_id` = c.`id`) AS group_count,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` WHERE g.`class_id` = c.`id` AND t.`state` != 'cancelled') AS total_tasks,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` WHERE g.`class_id` = c.`id` AND t.`state` = 'approved') AS approved_tasks,
                (SELECT COUNT(*) FROM `weekly_tasks` t JOIN `fyp_groups` g ON t.`group_id` = g.`id` WHERE g.`class_id` = c.`id` AND (t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')))) AS overdue_tasks
            FROM `fyp_classes` c
            JOIN `departments` d ON c.`department_id` = d.`id`
            JOIN `users` uSup ON c.`primary_supervisor_id` = uSup.`id`
            WHERE 1=1
        ";
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND c.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        $sql .= " ORDER BY c.`created_at` DESC";

        $classes = Database::fetchAll($sql, $params);
        $totalOverdue = 0;
        foreach ($classes as $c) {
            $totalOverdue += (int)$c['overdue_tasks'];
            $tt = (int)$c['total_tasks'];
            $at = (int)$c['approved_tasks'];
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                $c['class_code'], $c['name'], $c['department_name'], $c['academic_session'],
                $c['supervisor_name'], (string)$c['stu_count'], (string)$c['group_count'],
                $pct, (string)$c['overdue_tasks'], ucfirst($c['status'])
            ];
        }

        $rep['kpis'] = [
            'Total Classes Reported' => count($classes),
            'Total Overdue Deliverables' => $totalOverdue,
        ];
        return $rep;
    }

    private static function genAdminSupervisorWorkload(array $rep, array $filters): array
    {
        $rep['headers'] = ['Supervisor Name', 'Email', 'Staff Code', 'Department', 'Assigned Classes', 'Supervised Groups', 'Total Students', 'Pending Proposals', 'Assigned Tasks', 'Status'];
        $sql = "
            SELECT 
                u.`name`, u.`email`, sp.`staff_code`, d.`name` AS `department_name`, u.`status`,
                (SELECT COUNT(*) FROM `fyp_classes` c WHERE c.`primary_supervisor_id` = u.`id` AND c.`status` = 'active') AS active_classes,
                (SELECT COUNT(*) FROM `fyp_groups` g WHERE g.`supervisor_id` = u.`id`) AS supervised_groups,
                (SELECT COUNT(DISTINCT e.`student_id`) FROM `class_enrollments` e JOIN `fyp_classes` c ON e.`class_id` = c.`id` WHERE c.`primary_supervisor_id` = u.`id` AND e.`status` = 'approved') AS enrolled_students,
                (SELECT COUNT(*) FROM `proposals` p JOIN `fyp_groups` g ON p.`group_id` = g.`id` WHERE g.`supervisor_id` = u.`id` AND p.`status` = 'pending_review') AS pending_proposals,
                (SELECT COUNT(*) FROM `weekly_tasks` t WHERE t.`supervisor_id` = u.`id` AND t.`state` != 'cancelled') AS total_tasks
            FROM `users` u
            JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `departments` d ON sp.`department_id` = d.`id`
            WHERE u.`role` = 'supervisor'
        ";
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND sp.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        $sql .= " ORDER BY u.`name` ASC";

        $sups = Database::fetchAll($sql, $params);
        foreach ($sups as $s) {
            $rep['rows'][] = [
                $s['name'], $s['email'], $s['staff_code'] ?: 'N/A', $s['department_name'],
                (string)$s['active_classes'], (string)$s['supervised_groups'],
                (string)$s['enrolled_students'], (string)$s['pending_proposals'],
                (string)$s['total_tasks'], ucfirst($s['status'])
            ];
        }

        $rep['kpis'] = ['Total Supervisors' => count($sups)];
        return $rep;
    }

    private static function genAdminStudentPerf(array $rep, array $filters): array
    {
        $rep['headers'] = ['Roll No', 'Student Name', 'Department', 'Class', 'Group', 'Assigned Tasks', 'Approved Tasks', 'Overdue Tasks', 'Completion %'];
        $sql = "
            SELECT 
                sp.`roll_no`, u.`name` AS `student_name`, d.`name` AS `department_name`,
                fc.`class_code`, g.`group_code`,
                COUNT(t.`id`) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue_tasks`
            FROM `users` u
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `departments` d ON sp.`department_id` = d.`id`
            LEFT JOIN `group_members` gm ON u.`id` = gm.`student_id` AND gm.`is_active` = 1
            LEFT JOIN `fyp_groups` g ON gm.`group_id` = g.`id`
            LEFT JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
            LEFT JOIN `weekly_tasks` t ON u.`id` = t.`assignee_student_id` AND t.`state` != 'cancelled'
            WHERE u.`role` = 'student'
        ";
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND sp.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        $sql .= " GROUP BY u.`id`, sp.`roll_no`, u.`name`, d.`name`, fc.`class_code`, g.`group_code` ORDER BY sp.`roll_no` ASC";

        $students = Database::fetchAll($sql, $params);
        foreach ($students as $s) {
            $tt = (int)$s['total_tasks'];
            $at = (int)$s['approved_tasks'];
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                $s['roll_no'], $s['student_name'], $s['department_name'],
                $s['class_code'] ?: 'Unassigned', $s['group_code'] ?: 'None',
                (string)$tt, (string)$at, (string)$s['overdue_tasks'], $pct
            ];
        }

        $rep['kpis'] = ['Reported Students' => count($students)];
        return $rep;
    }

    private static function genAdminGroupPerf(array $rep, array $filters): array
    {
        $rep['headers'] = ['Group Code', 'Class', 'Supervisor', 'Leader', 'Approved Project Title', 'Proposal Status', 'Tasks Assigned', 'Approved Tasks', 'Completion %'];
        $sql = "
            SELECT 
                g.`group_code`, c.`name` AS `class_name`, uSup.`name` AS `supervisor_name`,
                uLeader.`name` AS `leader_name`, pv.`title` AS `project_title`,
                p.`status` AS `proposal_status`,
                COUNT(t.`id`) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`
            FROM `fyp_groups` g
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            JOIN `users` uSup ON g.`supervisor_id` = uSup.`id`
            LEFT JOIN `users` uLeader ON g.`leader_student_id` = uLeader.`id`
            LEFT JOIN `proposals` p ON g.`id` = p.`group_id`
            LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
            LEFT JOIN `weekly_tasks` t ON g.`id` = t.`group_id` AND t.`state` != 'cancelled'
            WHERE 1=1
        ";
        $params = [];
        if (!empty($filters['department_id'])) {
            $sql .= " AND c.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }
        $sql .= " GROUP BY g.`id`, g.`group_code`, c.`name`, uSup.`name`, uLeader.`name`, pv.`title`, p.`status` ORDER BY g.`group_code` ASC";

        $groups = Database::fetchAll($sql, $params);
        foreach ($groups as $g) {
            $tt = (int)$g['total_tasks'];
            $at = (int)$g['approved_tasks'];
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                $g['group_code'], $g['class_name'], $g['supervisor_name'],
                $g['leader_name'] ?: 'None', $g['project_title'] ?: 'Untitled',
                ucwords(str_replace('_', ' ', $g['proposal_status'] ?? 'None')),
                (string)$tt, (string)$at, $pct
            ];
        }

        $rep['kpis'] = ['Total FYP Groups' => count($groups)];
        return $rep;
    }

    private static function genAdminProposalStatus(array $rep, array $filters): array
    {
        $rep['headers'] = ['Group Code', 'Class', 'Supervisor', 'Project Title', 'Version', 'Submitted At', 'Decision', 'Decided At'];
        $sql = "
            SELECT 
                g.`group_code`, c.`name` AS `class_name`, uSup.`name` AS `supervisor_name`,
                pv.`title`, pv.`version_no`, pv.`submitted_at`,
                pr.`decision`, pr.`decided_at`
            FROM `proposal_versions` pv
            JOIN `proposals` p ON pv.`proposal_id` = p.`id`
            JOIN `fyp_groups` g ON p.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            JOIN `users` uSup ON g.`supervisor_id` = uSup.`id`
            LEFT JOIN `proposal_reviews` pr ON pv.`id` = pr.`proposal_version_id`
            ORDER BY pv.`submitted_at` DESC
        ";

        $versions = Database::fetchAll($sql);
        foreach ($versions as $v) {
            $rep['rows'][] = [
                $v['group_code'], $v['class_name'], $v['supervisor_name'],
                $v['title'], 'v' . $v['version_no'], $v['submitted_at'],
                ucfirst($v['decision'] ?? 'Pending Review'), $v['decided_at'] ?: 'N/A'
            ];
        }

        $rep['kpis'] = ['Total Proposal Versions Logged' => count($versions)];
        return $rep;
    }

    private static function genAdminTaskCompletion(array $rep, array $filters): array
    {
        $rep['headers'] = ['Week Number', 'Total Tasks', 'Approved', 'Submitted', 'In Progress', 'Pending', 'Overdue', 'Completion Rate %'];
        $trends = Database::fetchAll("
            SELECT 
                t.`week_number`,
                COUNT(t.`id`) AS `total`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved`,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS `submitted`,
                SUM(CASE WHEN t.`state` = 'in_progress' THEN 1 ELSE 0 END) AS `in_progress`,
                SUM(CASE WHEN t.`state` = 'pending' THEN 1 ELSE 0 END) AS `pending`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue`
            FROM `weekly_tasks` t
            WHERE t.`state` != 'cancelled'
            GROUP BY t.`week_number`
            ORDER BY t.`week_number` ASC
        ");

        $totalTasksAll = 0;
        $totalAppAll = 0;
        foreach ($trends as $tr) {
            $tt = (int)$tr['total'];
            $at = (int)$tr['approved'];
            $totalTasksAll += $tt;
            $totalAppAll += $at;
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                'Week ' . $tr['week_number'], (string)$tt, (string)$at,
                (string)$tr['submitted'], (string)$tr['in_progress'],
                (string)$tr['pending'], (string)$tr['overdue'], $pct
            ];
        }

        $rep['kpis'] = [
            'Total Active Deliverables' => $totalTasksAll,
            'Institutional Approved' => $totalAppAll,
            'Overall Completion' => $totalTasksAll > 0 ? round(($totalAppAll / $totalTasksAll) * 100, 1) . '%' : '0.0%',
        ];
        return $rep;
    }

    private static function genAdminOntimeLate(array $rep, array $filters): array
    {
        $rep['headers'] = ['Student Name', 'Roll No', 'Task Title', 'Week', 'Due Date', 'Submitted At', 'Punctuality', 'Review Decision'];
        $sql = "
            SELECT 
                u.`name` AS `student_name`, sp.`roll_no`, t.`title` AS `task_title`,
                t.`week_number`, t.`due_at`, s.`submitted_at`, s.`is_late`,
                tr.`decision` AS `review_decision`
            FROM `task_submissions` s
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            JOIN `users` u ON s.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `task_reviews` tr ON s.`id` = tr.`task_submission_id`
            ORDER BY s.`submitted_at` DESC
            LIMIT 500
        ";

        $subs = Database::fetchAll($sql);
        $lateCount = 0;
        $ontimeCount = 0;
        foreach ($subs as $s) {
            $isLate = (int)$s['is_late'] === 1;
            if ($isLate) $lateCount++; else $ontimeCount++;
            $rep['rows'][] = [
                $s['student_name'], $s['roll_no'] ?: 'N/A', $s['task_title'],
                'Week ' . $s['week_number'], $s['due_at'], $s['submitted_at'],
                $isLate ? 'Late Submission' : 'On-Time',
                ucwords(str_replace('_', ' ', $s['review_decision'] ?? 'Pending Review'))
            ];
        }

        $rep['kpis'] = [
            'Total Submissions' => count($subs),
            'On-Time Submissions' => $ontimeCount,
            'Late Submissions' => $lateCount,
        ];
        return $rep;
    }

    private static function genAdminOverdueTasks(array $rep, array $filters): array
    {
        $rep['headers'] = ['Task Title', 'Assignee Roll No', 'Assignee Name', 'Supervisor', 'Class', 'Week', 'Deadline', 'State'];
        $sql = "
            SELECT 
                t.`title`, sp.`roll_no`, uStu.`name` AS `student_name`,
                uSup.`name` AS `supervisor_name`, c.`class_code`, t.`week_number`,
                COALESCE(t.`revision_due_at`, t.`due_at`) AS `active_deadline`, t.`state`
            FROM `weekly_tasks` t
            JOIN `users` uStu ON t.`assignee_student_id` = uStu.`id`
            LEFT JOIN `student_profiles` sp ON uStu.`id` = sp.`user_id`
            JOIN `users` uSup ON t.`supervisor_id` = uSup.`id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            WHERE (t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')))
            ORDER BY `active_deadline` ASC
        ";

        $tasks = Database::fetchAll($sql);
        foreach ($tasks as $t) {
            $rep['rows'][] = [
                $t['title'], $t['roll_no'] ?: 'N/A', $t['student_name'],
                $t['supervisor_name'], $t['class_code'], 'Week ' . $t['week_number'],
                $t['active_deadline'], ucwords(str_replace('_', ' ', $t['state']))
            ];
        }

        $rep['kpis'] = ['Total Overdue Deliverables' => count($tasks)];
        return $rep;
    }

    // --------------------------------------------------------------------------
    // SUPERVISOR REPORT BUILDERS (Strictly Scoped)
    // --------------------------------------------------------------------------

    private static function genSupClassProgress(array $rep, int $supervisorId, array $filters): array
    {
        $classes = AnalyticsService::getSupervisorClassOverview($supervisorId);
        $rep['headers'] = ['Class Code', 'Class Name', 'Session', 'Enrolled Students', 'FYP Groups', 'Approved Proposals %', 'Task Completion %', 'Students With Overdue'];
        
        $totalStudents = 0;
        foreach ($classes as $c) {
            $totalStudents += (int)$c['total_students'];
            $rep['rows'][] = [
                $c['class_code'], $c['name'], $c['academic_session'],
                (string)$c['total_students'], (string)$c['total_groups'],
                $c['proposal_approval_percent'] . '%',
                $c['task_completion_percent'] . '%',
                (string)$c['students_with_overdue']
            ];
        }

        $rep['kpis'] = [
            'Assigned Classes' => count($classes),
            'Total Enrolled Students' => $totalStudents,
        ];
        return $rep;
    }

    private static function genSupGroupProgress(array $rep, int $supervisorId, array $filters): array
    {
        $groups = AnalyticsService::getSupervisorGroupOverview($supervisorId);
        $rep['headers'] = ['Group Code', 'Class', 'Leader Name', 'Approved Project Title', 'Proposal Status', 'Tasks Assigned', 'Approved Tasks', 'Overdue Tasks', 'Overall Progress %'];

        $totalApproved = 0;
        foreach ($groups as $g) {
            $totalApproved += (int)$g['approved_tasks'];
            $rep['rows'][] = [
                $g['group_code'], $g['class_name'], $g['leader_name'] ?: 'None',
                $g['approved_project_title'] ?: 'Untitled Project',
                ucwords(str_replace('_', ' ', $g['proposal_status'] ?? 'Not Submitted')),
                (string)$g['total_tasks'], (string)$g['approved_tasks'],
                (string)$g['overdue_tasks'], $g['overall_progress_percent'] . '%'
            ];
        }

        $rep['kpis'] = [
            'Supervised Groups' => count($groups),
            'Total Approved Tasks' => $totalApproved,
        ];
        return $rep;
    }

    private static function genSupStudentContrib(array $rep, int $supervisorId, array $filters): array
    {
        $rep['headers'] = ['Roll No', 'Student Name', 'Group Code', 'Tasks Assigned', 'Approved Tasks', 'Pending Tasks', 'Overdue Tasks', 'Completion %'];
        $sql = "
            SELECT 
                sp.`roll_no`, u.`name` AS `student_name`, g.`group_code`,
                COUNT(t.`id`) AS `total_tasks`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved_tasks`,
                SUM(CASE WHEN t.`state` IN ('pending', 'in_progress', 'submitted', 'changes_requested') THEN 1 ELSE 0 END) AS `pending_tasks`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue_tasks`
            FROM `weekly_tasks` t
            JOIN `users` u ON t.`assignee_student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) AND t.`state` != 'cancelled'
            GROUP BY u.`id`, sp.`roll_no`, u.`name`, g.`group_code`
            ORDER BY `approved_tasks` DESC
        ";

        $students = Database::fetchAll($sql, [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);
        foreach ($students as $s) {
            $tt = (int)$s['total_tasks'];
            $at = (int)$s['approved_tasks'];
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                $s['roll_no'] ?: 'N/A', $s['student_name'], $s['group_code'],
                (string)$tt, (string)$at, (string)$s['pending_tasks'],
                (string)$s['overdue_tasks'], $pct
            ];
        }

        $rep['kpis'] = ['Supervised Students' => count($students)];
        return $rep;
    }

    private static function genSupWeeklyTask(array $rep, int $supervisorId, array $filters): array
    {
        $rep['headers'] = ['Week', 'Group', 'Task Title', 'Assignee', 'State', 'Priority', 'Deadline', 'Overdue?'];
        $sql = "
            SELECT 
                t.`week_number`, g.`group_code`, t.`title`, u.`name` AS `student_name`,
                t.`state`, t.`priority`, COALESCE(t.`revision_due_at`, t.`due_at`) AS `active_deadline`,
                t.`is_overdue`
            FROM `weekly_tasks` t
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            LEFT JOIN `users` u ON t.`assignee_student_id` = u.`id`
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) AND t.`state` != 'cancelled'
            ORDER BY t.`week_number` ASC, `active_deadline` ASC
        ";

        $tasks = Database::fetchAll($sql, [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);
        foreach ($tasks as $t) {
            $rep['rows'][] = [
                'Week ' . $t['week_number'], $t['group_code'], $t['title'],
                $t['student_name'] ?: 'Unassigned',
                ucwords(str_replace('_', ' ', $t['state'])),
                ucfirst($t['priority'] ?? 'Medium'),
                $t['active_deadline'],
                ((int)$t['is_overdue'] === 1) ? 'YES' : 'No'
            ];
        }

        $rep['kpis'] = ['Total Tasks In Directory' => count($tasks)];
        return $rep;
    }

    private static function genSupProposalSummary(array $rep, int $supervisorId, array $filters): array
    {
        $rep['headers'] = ['Group Code', 'Class', 'Project Title', 'Version', 'Submitted At', 'Review Status', 'Review Decision', 'Decided At'];
        $sql = "
            SELECT 
                g.`group_code`, c.`name` AS `class_name`, pv.`title`, pv.`version_no`,
                pv.`submitted_at`, pv.`status` AS `ver_status`,
                pr.`decision`, pr.`decided_at`
            FROM `proposal_versions` pv
            JOIN `proposals` p ON pv.`proposal_id` = p.`id`
            JOIN `fyp_groups` g ON p.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            LEFT JOIN `proposal_reviews` pr ON pv.`id` = pr.`proposal_version_id`
            WHERE (g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            ORDER BY pv.`submitted_at` DESC
        ";

        $versions = Database::fetchAll($sql, [$supervisorId, $supervisorId, $supervisorId]);
        foreach ($versions as $v) {
            $rep['rows'][] = [
                $v['group_code'], $v['class_name'], $v['title'],
                'v' . $v['version_no'], $v['submitted_at'],
                ucwords(str_replace('_', ' ', $v['ver_status'])),
                ucwords(str_replace('_', ' ', $v['decision'] ?? 'Pending')),
                $v['decided_at'] ?: 'N/A'
            ];
        }

        $rep['kpis'] = ['Total Proposal Versions' => count($versions)];
        return $rep;
    }

    private static function genSupStudentSubmissions(array $rep, int $supervisorId, array $filters): array
    {
        $rep['headers'] = ['Student Name', 'Roll No', 'Group Code', 'Task Title', 'Week', 'Version', 'Submitted At', 'Punctuality', 'Review Decision'];
        $sql = "
            SELECT 
                u.`name` AS `student_name`, sp.`roll_no`, g.`group_code`,
                t.`title` AS `task_title`, t.`week_number`, s.`version_no`,
                s.`submitted_at`, s.`is_late`, tr.`decision`
            FROM `task_submissions` s
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            JOIN `users` u ON s.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `task_reviews` tr ON s.`id` = tr.`task_submission_id`
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
            ORDER BY s.`submitted_at` DESC
        ";

        $subs = Database::fetchAll($sql, [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);
        foreach ($subs as $s) {
            $rep['rows'][] = [
                $s['student_name'], $s['roll_no'] ?: 'N/A', $s['group_code'],
                $s['task_title'], 'Week ' . $s['week_number'], 'v' . $s['version_no'],
                $s['submitted_at'], ((int)$s['is_late'] === 1) ? 'Late' : 'On-Time',
                ucwords(str_replace('_', ' ', $s['decision'] ?? 'Pending Review'))
            ];
        }

        $rep['kpis'] = ['Total Submissions Logged' => count($subs)];
        return $rep;
    }

    private static function genSupPendingOverdue(array $rep, int $supervisorId, array $filters): array
    {
        $rep['headers'] = ['Task Title', 'Group Code', 'Assignee Roll No', 'Assignee Name', 'Week', 'State', 'Deadline', 'Status'];
        $sql = "
            SELECT 
                t.`title`, g.`group_code`, sp.`roll_no`, u.`name` AS `student_name`,
                t.`week_number`, t.`state`, COALESCE(t.`revision_due_at`, t.`due_at`) AS `active_deadline`,
                t.`is_overdue`
            FROM `weekly_tasks` t
            JOIN `fyp_groups` g ON t.`group_id` = g.`id`
            JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            LEFT JOIN `users` u ON t.`assignee_student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            WHERE (t.`supervisor_id` = ? OR g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL) AND t.`state` NOT IN ('approved', 'cancelled')
            ORDER BY `active_deadline` ASC
        ";

        $tasks = Database::fetchAll($sql, [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);
        $overdueCount = 0;
        foreach ($tasks as $t) {
            $isOverdue = (int)$t['is_overdue'] === 1 || strtotime($t['active_deadline']) < time();
            if ($isOverdue) $overdueCount++;
            $rep['rows'][] = [
                $t['title'], $t['group_code'], $t['roll_no'] ?: 'N/A',
                $t['student_name'] ?: 'Unassigned', 'Week ' . $t['week_number'],
                ucwords(str_replace('_', ' ', $t['state'])),
                $t['active_deadline'],
                $isOverdue ? 'OVERDUE' : 'Pending On-Schedule'
            ];
        }

        $rep['kpis'] = [
            'Total Incomplete Tasks' => count($tasks),
            'Overdue Deliverables' => $overdueCount,
        ];
        return $rep;
    }

    // --------------------------------------------------------------------------
    // STUDENT REPORT BUILDERS (Strictly Scoped to Calling Student)
    // --------------------------------------------------------------------------

    private static function genStuAssignedTasks(array $rep, int $studentId, array $filters): array
    {
        $rep['headers'] = ['Week', 'Task Title', 'State', 'Priority', 'Start Date', 'Deadline', 'Progress %'];
        $sql = "
            SELECT `week_number`, `title`, `state`, `priority`, `week_start_date`,
                   COALESCE(`revision_due_at`, `due_at`) AS `active_deadline`, `progress_percent`
            FROM `weekly_tasks`
            WHERE `assignee_student_id` = ? AND `state` != 'cancelled'
            ORDER BY `week_number` ASC, `active_deadline` ASC
        ";

        $tasks = Database::fetchAll($sql, [$studentId]);
        foreach ($tasks as $t) {
            $rep['rows'][] = [
                'Week ' . $t['week_number'], $t['title'],
                ucwords(str_replace('_', ' ', $t['state'])),
                ucfirst($t['priority'] ?? 'Medium'),
                $t['week_start_date'] ?: 'N/A',
                $t['active_deadline'],
                $t['progress_percent'] . '%'
            ];
        }

        $rep['kpis'] = ['Total Assigned Tasks' => count($tasks)];
        return $rep;
    }

    private static function genStuSubmittedTasks(array $rep, int $studentId, array $filters): array
    {
        $rep['headers'] = ['Task Title', 'Week', 'Version', 'Submitted At', 'Punctuality', 'Current Task State'];
        $sql = "
            SELECT t.`title`, t.`week_number`, s.`version_no`, s.`submitted_at`, s.`is_late`, t.`state`
            FROM `task_submissions` s
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            WHERE s.`student_id` = ?
            ORDER BY s.`submitted_at` DESC
        ";

        $subs = Database::fetchAll($sql, [$studentId]);
        foreach ($subs as $s) {
            $rep['rows'][] = [
                $s['title'], 'Week ' . $s['week_number'], 'v' . $s['version_no'],
                $s['submitted_at'], ((int)$s['is_late'] === 1) ? 'Late' : 'On-Time',
                ucwords(str_replace('_', ' ', $s['state']))
            ];
        }

        $rep['kpis'] = ['Total Submissions' => count($subs)];
        return $rep;
    }

    private static function genStuApprovedTasks(array $rep, int $studentId, array $filters): array
    {
        $rep['headers'] = ['Task Title', 'Week', 'Due Date', 'Submitted At', 'Approved At', 'Supervisor Notes'];
        $sql = "
            SELECT 
                t.`title`, t.`week_number`, t.`due_at`, s.`submitted_at`,
                tr.`reviewed_at` AS `approved_at`, tr.`feedback_text`
            FROM `weekly_tasks` t
            JOIN `task_submissions` s ON t.`id` = s.`task_id` AND s.`student_id` = ?
            JOIN `task_reviews` tr ON s.`id` = tr.`task_submission_id` AND tr.`decision` = 'approved'
            WHERE t.`assignee_student_id` = ? AND t.`state` = 'approved'
            ORDER BY t.`week_number` ASC
        ";

        $tasks = Database::fetchAll($sql, [$studentId, $studentId]);
        foreach ($tasks as $t) {
            $rep['rows'][] = [
                $t['title'], 'Week ' . $t['week_number'], $t['due_at'],
                $t['submitted_at'], $t['approved_at'], $t['feedback_text'] ?: 'Approved'
            ];
        }

        $rep['kpis'] = ['Verified Approved Deliverables' => count($tasks)];
        return $rep;
    }

    private static function genStuWeeklyProgress(array $rep, int $studentId, array $filters): array
    {
        $rep['headers'] = ['Week Number', 'Assigned Tasks', 'Approved Tasks', 'Submitted Tasks', 'Overdue Tasks', 'Completion %'];
        $sql = "
            SELECT 
                t.`week_number`,
                COUNT(t.`id`) AS `total`,
                SUM(CASE WHEN t.`state` = 'approved' THEN 1 ELSE 0 END) AS `approved`,
                SUM(CASE WHEN t.`state` = 'submitted' THEN 1 ELSE 0 END) AS `submitted`,
                SUM(CASE WHEN t.`is_overdue` = 1 OR (t.`due_at` < NOW() AND t.`state` NOT IN ('approved', 'cancelled')) THEN 1 ELSE 0 END) AS `overdue`
            FROM `weekly_tasks` t
            WHERE t.`assignee_student_id` = ? AND t.`state` != 'cancelled'
            GROUP BY t.`week_number`
            ORDER BY t.`week_number` ASC
        ";

        $weeks = Database::fetchAll($sql, [$studentId]);
        $allTotal = 0;
        $allApproved = 0;
        foreach ($weeks as $w) {
            $tt = (int)$w['total'];
            $at = (int)$w['approved'];
            $allTotal += $tt;
            $allApproved += $at;
            $pct = $tt > 0 ? round(($at / $tt) * 100, 1) . '%' : '0.0%';
            $rep['rows'][] = [
                'Week ' . $w['week_number'], (string)$tt, (string)$at,
                (string)$w['submitted'], (string)$w['overdue'], $pct
            ];
        }

        $overallPct = $allTotal > 0 ? round(($allApproved / $allTotal) * 100, 1) . '%' : '0.0%';
        $rep['kpis'] = [
            'Total Assigned Tasks' => $allTotal,
            'Total Approved Tasks' => $allApproved,
            'Overall Completion' => $overallPct,
        ];
        return $rep;
    }

    private static function genStuSubmissionHistory(array $rep, int $studentId, array $filters): array
    {
        $rep['headers'] = ['Task Title', 'Week', 'Version', 'Submitted At', 'Punctuality', 'Supervisor Review', 'Feedback'];
        $sql = "
            SELECT 
                t.`title`, t.`week_number`, s.`version_no`, s.`submitted_at`, s.`is_late`,
                tr.`decision`, tr.`feedback_text`
            FROM `task_submissions` s
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            LEFT JOIN `task_reviews` tr ON s.`id` = tr.`task_submission_id`
            WHERE s.`student_id` = ?
            ORDER BY s.`submitted_at` DESC
        ";

        $subs = Database::fetchAll($sql, [$studentId]);
        foreach ($subs as $s) {
            $rep['rows'][] = [
                $s['title'], 'Week ' . $s['week_number'], 'v' . $s['version_no'],
                $s['submitted_at'], ((int)$s['is_late'] === 1) ? 'Late' : 'On-Time',
                ucwords(str_replace('_', ' ', $s['decision'] ?? 'Awaiting Review')),
                $s['feedback_text'] ?: 'None'
            ];
        }

        $rep['kpis'] = ['Total Submission Events' => count($subs)];
        return $rep;
    }

    private static function genStuSupervisorFeedback(array $rep, int $studentId, array $filters): array
    {
        $rep['headers'] = ['Task Title', 'Week', 'Review Decision', 'Written Feedback', 'Reviewed At', 'Supervisor'];
        $sql = "
            SELECT 
                t.`title`, t.`week_number`, tr.`decision`, tr.`feedback_text`,
                tr.`reviewed_at`, uSup.`name` AS `supervisor_name`
            FROM `task_reviews` tr
            JOIN `task_submissions` s ON tr.`task_submission_id` = s.`id`
            JOIN `weekly_tasks` t ON s.`task_id` = t.`id`
            JOIN `users` uSup ON tr.`supervisor_id` = uSup.`id`
            WHERE s.`student_id` = ?
            ORDER BY tr.`reviewed_at` DESC
        ";

        $reviews = Database::fetchAll($sql, [$studentId]);
        foreach ($reviews as $r) {
            $rep['rows'][] = [
                $r['title'], 'Week ' . $r['week_number'],
                ucwords(str_replace('_', ' ', $r['decision'])),
                $r['feedback_text'] ?: 'No comments provided.',
                $r['reviewed_at'], $r['supervisor_name']
            ];
        }

        $rep['kpis'] = ['Total Reviews Received' => count($reviews)];
        return $rep;
    }

    /**
     * Export report data to CSV string with RFC 4180 escaping and CSV Injection prevention.
     */
    public static function exportToCsv(array $report): string
    {
        $output = fopen('php://memory', 'r+');

        // Prepend UTF-8 BOM for Microsoft Excel compatibility
        fwrite($output, "\xEF\xBB\xBF");

        // Report Title & Metadata Header
        fputcsv($output, ['GradTrack FYP Management System — Official Academic Report']);
        fputcsv($output, ['Report Title:', self::sanitizeCsvCell($report['title'])]);
        fputcsv($output, ['Generated At:', self::sanitizeCsvCell($report['generated_at'])]);
        fputcsv($output, ['Generated By:', self::sanitizeCsvCell($report['generated_by'])]);
        fputcsv($output, []);

        // Key Performance Indicators (KPIs)
        if (!empty($report['kpis'])) {
            fputcsv($output, ['--- Key Performance Indicators ---']);
            foreach ($report['kpis'] as $kpiKey => $kpiVal) {
                fputcsv($output, [self::sanitizeCsvCell((string)$kpiKey), self::sanitizeCsvCell((string)$kpiVal)]);
            }
            fputcsv($output, []);
        }

        // Table Header
        $safeHeaders = array_map([self::class, 'sanitizeCsvCell'], $report['headers']);
        fputcsv($output, $safeHeaders);

        // Table Rows
        foreach ($report['rows'] as $row) {
            $safeRow = array_map([self::class, 'sanitizeCsvCell'], (array)$row);
            fputcsv($output, $safeRow);
        }

        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        return $csvContent ?: '';
    }

    /**
     * Protect against CSV Formula Injection (DDE attacks).
     * If cell starts with '=', '+', '-', '@', '\t', or '\r', prefix with single quote.
     */
    public static function sanitizeCsvCell(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        // Also check if after spaces there is a formula trigger
        $trimmed = ltrim($value, ' ');
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
