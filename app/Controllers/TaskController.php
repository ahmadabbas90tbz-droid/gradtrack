<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ClassService;
use App\Services\GroupService;
use App\Services\GroupTaskService;
use App\Services\TaskService;
use App\Services\SoloProjectService;
use RuntimeException;

class TaskController
{
    /**
     * Supervisor Task Management Directory.
     * Route: GET /supervisor/tasks
     */
    public function supervisorIndex(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }
        $supervisorId = (int)$user['id'];
        $classId = (int)$req->get('class_id', 0);
        $groupId = (int)$req->get('group_id', 0);
        $state = (string)$req->get('state', 'all');

        GroupTaskService::ensureTaskApprovalColumns();
        $classes = ClassService::getSupervisorClasses($supervisorId);
        $groups = GroupService::getSupervisorGroups($supervisorId, $classId ?: null);

        // 1. Group Progress Overview using new Group Leader Task Management system
        $overviewFilters = [];
        if ($classId > 0) {
            $overviewFilters['class_id'] = $classId;
        }
        if ($groupId > 0) {
            $overviewFilters['group_id'] = $groupId;
        }
        $groupProgressOverview = GroupTaskService::getSupervisorGroupOverview($supervisorId, $overviewFilters);

        // 2. Query Group Leader-created tasks (`group_tasks`) across supervisor's groups
        $taskParams = [$supervisorId, $supervisorId];
        $whereClauses = [
            "(fg.`supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            "fg.`status` != 'archived'",
            "gt.`is_archived` = 0"
        ];

        if ($classId > 0) {
            $whereClauses[] = "fc.`id` = ?";
            $taskParams[] = $classId;
        }

        if ($groupId > 0) {
            $whereClauses[] = "gt.`group_id` = ?";
            $taskParams[] = $groupId;
        }

        $today = date('Y-m-d');
        if ($state !== 'all') {
            if ($state === 'overdue') {
                $whereClauses[] = "gt.`due_date` IS NOT NULL AND gt.`due_date` < ? AND gt.`status` != 'completed' AND COALESCE(gt.`approval_status`, 'approved') = 'approved'";
                $taskParams[] = $today;
            } elseif ($state === 'pending_approval') {
                $whereClauses[] = "gt.`approval_status` = 'pending'";
            } elseif ($state === 'approved') {
                $whereClauses[] = "COALESCE(gt.`approval_status`, 'approved') = 'approved'";
            } elseif ($state === 'rejected') {
                $whereClauses[] = "gt.`approval_status` = 'rejected'";
            } elseif (in_array($state, ['pending', 'in_progress', 'completed'], true)) {
                $whereClauses[] = "gt.`status` = ? AND COALESCE(gt.`approval_status`, 'approved') = 'approved'";
                $taskParams[] = $state;
            } elseif ($state === 'high_priority') {
                $whereClauses[] = "gt.`priority` = 'high'";
            }
        }

        $whereSql = implode(' AND ', $whereClauses);

        $sql = "SELECT gt.*, 
                       COALESCE(gt.`approval_status`, 'approved') AS `approval_status`,
                       fg.`group_code`, 
                       COALESCE(
                           (SELECT pv.`title` FROM `proposals` p 
                            JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id` 
                            WHERE p.`group_id` = fg.`id` AND pv.`title` IS NOT NULL AND TRIM(pv.`title`) != '' 
                            LIMIT 1),
                           fg.`title`, 
                           fg.`group_code`
                       ) AS `project_title`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                       u_creator.`name` AS `creator_name`, u_creator.`email` AS `creator_email`,
                       u_comp.`name` AS `completer_name`,
                       u_rev.`name` AS `reviewer_name`,
                       (SELECT COUNT(*) FROM `weekly_report_task_links` wrtl WHERE wrtl.`task_id` = gt.`id`) AS `linked_reports_count`
                FROM `group_tasks` gt
                JOIN `fyp_groups` fg ON gt.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                LEFT JOIN `users` u_creator ON gt.`created_by` = u_creator.`id`
                LEFT JOIN `users` u_comp ON gt.`completed_by` = u_comp.`id`
                LEFT JOIN `users` u_rev ON gt.`reviewed_by` = u_rev.`id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                WHERE {$whereSql}
                ORDER BY FIELD(COALESCE(gt.`approval_status`, 'approved'), 'pending', 'rejected', 'approved'),
                         FIELD(gt.`status`, 'in_progress', 'pending', 'completed'),
                         FIELD(gt.`priority`, 'high', 'medium', 'low'),
                         gt.`due_date` ASC, gt.`id` DESC";

        $tasks = Database::fetchAll($sql, $taskParams);

        // Fetch assignees and calculate overdue flag for each task
        foreach ($tasks as &$t) {
            $assignees = Database::fetchAll(
                "SELECT u.`id`, u.`name`, u.`email`, sp.`roll_no`
                 FROM `group_task_assignees` gta
                 JOIN `users` u ON gta.`student_id` = u.`id`
                 LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE gta.`task_id` = ?
                 ORDER BY u.`name` ASC",
                [(int)$t['id']]
            );
            $t['assignees'] = $assignees;
            $t['assignee_names'] = array_column($assignees, 'name');
            $t['is_overdue'] = (!empty($t['due_date']) && $t['due_date'] < $today && $t['status'] !== 'completed');
        }
        unset($t);

        // 3. KPI Metric Counts across supervised groups
        $metricParams = [$supervisorId, $supervisorId];
        $metricWhere = ["(fg.`supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)", "fg.`status` != 'archived'"];
        if ($classId > 0) {
            $metricWhere[] = "fc.`id` = ?";
            $metricParams[] = $classId;
        }
        if ($groupId > 0) {
            $metricWhere[] = "fg.`id` = ?";
            $metricParams[] = $groupId;
        }
        $metricWhereSql = implode(' AND ', $metricWhere);

        // Task counts by status
        $taskCountsRow = Database::fetchOne(
            "SELECT 
                COUNT(*) AS `total`,
                SUM(CASE WHEN gt.`status` = 'in_progress' AND gt.`is_archived` = 0 AND COALESCE(gt.`approval_status`, 'approved') = 'approved' THEN 1 ELSE 0 END) AS `in_progress`,
                SUM(CASE WHEN gt.`status` = 'completed' AND gt.`is_archived` = 0 AND COALESCE(gt.`approval_status`, 'approved') = 'approved' THEN 1 ELSE 0 END) AS `completed`,
                SUM(CASE WHEN gt.`status` = 'pending' AND gt.`is_archived` = 0 AND COALESCE(gt.`approval_status`, 'approved') = 'approved' THEN 1 ELSE 0 END) AS `pending`,
                SUM(CASE WHEN gt.`approval_status` = 'pending' AND gt.`is_archived` = 0 THEN 1 ELSE 0 END) AS `pending_approval`,
                SUM(CASE WHEN gt.`approval_status` = 'rejected' AND gt.`is_archived` = 0 THEN 1 ELSE 0 END) AS `rejected`,
                SUM(CASE WHEN gt.`due_date` IS NOT NULL AND gt.`due_date` < CURDATE() AND gt.`status` != 'completed' AND gt.`is_archived` = 0 AND COALESCE(gt.`approval_status`, 'approved') = 'approved' THEN 1 ELSE 0 END) AS `overdue`
             FROM `group_tasks` gt
             JOIN `fyp_groups` fg ON gt.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE {$metricWhereSql} AND gt.`is_archived` = 0",
            $metricParams
        );

        $counts = [
            'all' => (int)($taskCountsRow['total'] ?? 0),
            'in_progress' => (int)($taskCountsRow['in_progress'] ?? 0),
            'completed' => (int)($taskCountsRow['completed'] ?? 0),
            'pending' => (int)($taskCountsRow['pending'] ?? 0),
            'pending_approval' => (int)($taskCountsRow['pending_approval'] ?? 0),
            'rejected' => (int)($taskCountsRow['rejected'] ?? 0),
            'overdue' => (int)($taskCountsRow['overdue'] ?? 0),
        ];

        // Total weekly reports count
        $reportCount = (int)Database::fetchColumn(
            "SELECT COUNT(*)
             FROM `weekly_progress_reports` wpr
             JOIN `fyp_groups` fg ON wpr.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE {$metricWhereSql}",
            $metricParams
        );
        $counts['reports'] = $reportCount;

        View::render('supervisor/tasks/index', [
            'user' => $user,
            'classes' => $classes,
            'groups' => $groups,
            'tasks' => $tasks,
            'counts' => $counts,
            'groupProgressOverview' => $groupProgressOverview,
            'selectedClassId' => $classId,
            'selectedGroupId' => $groupId,
            'selectedState' => $state,
        ]);
    }

    /**
     * Dedicated Group Weekly Tasks & Progress View.
     * Route: GET /supervisor/groups/{id}/tasks
     */
    public function groupTasks(Request $req, string $id): void
    {
        $groupId = (int)$id;
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        // 1. Fetch Group Project Details under new Leader-Based model
        $project = GroupTaskService::getGroupProjectDetails($groupId);
        if (!$project) {
            Session::flash('error', 'Group not found or access denied.');
            Response::redirect('/supervisor/tasks');
            return;
        }

        if (!GroupTaskService::isGroupSupervisor($groupId, (int)$user['id'])) {
            Session::flash('error', 'Unauthorized: You do not supervise this FYP group.');
            Response::redirect('/supervisor/tasks');
            return;
        }

        $activeGroupTasks = GroupTaskService::getGroupTasks($groupId, ['include_archived' => false]);
        $allTasksWithArchived = GroupTaskService::getGroupTasks($groupId, ['include_archived' => true]);
        $archivedGroupTasks = array_values(array_filter($allTasksWithArchived, fn($t) => !empty($t['is_archived'])));
        $weeklyReports = GroupTaskService::getGroupWeeklyReports($groupId);
        $activityHistory = GroupTaskService::getActivityHistory($groupId, null, 50);
        $progress = GroupTaskService::calculateProjectProgress($groupId);
        $calendar = GroupTaskService::getWeeklyReportingCalendar($groupId);

        View::render('supervisor/tasks/group', [
            'user' => $user,
            'project' => $project,
            'group' => $project,
            'activeGroupTasks' => $activeGroupTasks,
            'archivedGroupTasks' => $archivedGroupTasks,
            'weeklyReports' => $weeklyReports,
            'activityHistory' => $activityHistory,
            'progress' => $progress,
            'calendar' => $calendar,
        ]);
    }

    /**
     * Supervisor assigns a task to an eligible group member.
     */
    /**
     * Supervisor attempts to assign a task.
     * Enforces backend read-only restriction for group tasks.
     */
    public function assign(Request $req, string $id): void
    {
        Session::flash('error', 'Unauthorized: Supervisors have read-only visibility into group tasks. Task creation and assignment are reserved strictly for the Group Leader.');
        $redirect = $req->post('redirect_url', '/supervisor/tasks');
        Response::redirect($redirect);
    }

    /**
     * Supervisor reviews a student task submission.
     */
    public function review(Request $req, string $id): void
    {
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        if (!Csrf::validate($req->post('csrf_token') ?? $req->header('X-CSRF-TOKEN'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/tasks');
            return;
        }

        $taskId = (int)$id;
        $decision = trim($req->post('decision', ''));
        $feedback = trim($req->post('feedback_text', ''));
        $revisionDue = $req->post('revision_due_at') ?: null;
        $user = Auth::user();

        try {
            $result = TaskService::reviewTask($taskId, $user['id'], $decision, $feedback, $revisionDue);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'decision' => $decision,
                    'feedback' => $feedback,
                    'status' => ($decision === 'approved') ? 'approved' : 'changes_requested',
                ]);
                return;
            }
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }

        $redirect = $req->post('redirect_url', '/supervisor/tasks');
        Response::redirect($redirect);
    }

    /**
     * Supervisor reviews a Group Leader-created group task.
     * Enforces backend read-only restriction for group tasks.
     * Route: POST /supervisor/group-tasks/{id}/review
     */
    public function reviewGroupTask(Request $req, string $id): void
    {
        Session::flash('info', 'Task completion review is managed directly by the Group Leader within the team.');
        $redirect = $req->post('redirect_url', '/supervisor/tasks');
        Response::redirect($redirect);
    }

    /**
     * Student Weekly Task Dashboard.
     */
    public function studentIndex(Request $req): void
    {
        $user = Auth::user();
        $filter = $req->get('filter', 'all');

        $tasks = TaskService::getStudentTasks($user['id'], ['filter' => $filter]);

        // Calculate summary counters for student
        $allTasks = TaskService::getStudentTasks($user['id']);
        $counters = [
            'total' => count($allTasks),
            'pending' => 0,
            'in_progress' => 0,
            'submitted' => 0,
            'approved' => 0,
            'changes_requested' => 0,
            'overdue' => 0,
        ];
        foreach ($allTasks as $t) {
            if ($t['is_overdue']) {
                $counters['overdue']++;
            }
            $st = $t['state'];
            if (isset($counters[$st])) {
                $counters[$st]++;
            }
        }

        // Check student's group plan status
        $studentGroupPlan = Database::fetchOne(
            "SELECT pp.`id`, pp.`status`, pp.`duration_weeks`, pp.`version_no`,
                    COALESCE(fg.`title`, fg.`group_code`) AS `group_name`, fg.`group_code`,
                    u.`name` AS `supervisor_name`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             LEFT JOIN `project_plans` pp ON fg.`id` = pp.`group_id` AND pp.`status` != 'archived'
             LEFT JOIN `users` u ON fg.`supervisor_id` = u.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1
             ORDER BY pp.`version_no` DESC LIMIT 1",
            [$user['id']]
        );

        View::render('student/tasks/index', [
            'user' => $user,
            'tasks' => $tasks,
            'counters' => $counters,
            'selectedFilter' => $filter,
            'groupPlan' => $studentGroupPlan,
        ]);
    }

    /**
     * Student saves draft progress (percentage & notes).
     */
    public function saveProgress(Request $req, string $id): void
    {
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        if (!Csrf::validate($req->post('csrf_token') ?? $req->header('X-CSRF-TOKEN'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/student/tasks');
            return;
        }

        $taskId = (int)$id;
        $progress = (int)$req->post('progress_percent', 0);
        $draftNote = trim($req->post('draft_note', ''));
        $user = Auth::user();

        try {
            $result = TaskService::saveDraftProgress($taskId, $user['id'], $progress, $draftNote);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'progress_percent' => $progress,
                    'draft_note' => $draftNote,
                ]);
                return;
            }
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks');
    }

    /**
     * Student manually submits completed work for Supervisor review.
     */
    public function submit(Request $req, string $id): void
    {
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        if (!Csrf::validate($req->post('csrf_token') ?? $req->header('X-CSRF-TOKEN'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/student/tasks');
            return;
        }

        $taskId = (int)$id;
        $note = trim($req->post('student_note', ''));
        $file = $_FILES['evidence_file'] ?? null;
        $user = Auth::user();

        try {
            $result = TaskService::submitTask($taskId, $user['id'], $note, $file);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'status' => 'submitted',
                ]);
                return;
            }
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks');
    }

    /**
     * Download task submission evidence file securely.
     */
    public function downloadEvidence(Request $req, string $id): void
    {
        $fileId = (int)$id;
        $user = Auth::user();

        try {
            $file = TaskService::getEvidenceFileStream($fileId, $user['id'], $user['role']);
            $realPath = realpath($file['file_path']);

            if (!$realPath || !file_exists($realPath)) {
                throw new \RuntimeException('Requested evidence document not found on storage.');
            }

            $safeFilename = str_replace(['"', "\r", "\n", '/', '\\'], '', $file['download_filename']);
            if (empty($safeFilename)) {
                $safeFilename = 'evidence_document';
            }

            header('Content-Type: ' . $file['mime_type']);
            header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
            header('Content-Length: ' . filesize($realPath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            header('X-Content-Type-Options: nosniff');

            readfile($realPath);
            exit;
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            $redirect = ($user['role'] === 'supervisor') ? '/supervisor/tasks' : '/student/tasks';
            Response::redirect($redirect);
        }
    }

    /**
     * Dedicated Solo Student Weekly Tasks & Progress View.
     * Route: GET /supervisor/solo/{id}/tasks
     */
    public function soloTasks(Request $req, string $id): void
    {
        $soloProjectId = (int)$id;
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $soloProject = SoloProjectService::getSoloProjectById($soloProjectId);
        if (!$soloProject) {
            Session::flash('error', 'Solo student project not found or access denied.');
            Response::redirect('/supervisor/dashboard');
            return;
        }

        $supervisorId = (int)$user['id'];
        $isSupervisor = ((int)$soloProject['supervisor_id'] === $supervisorId);
        if (!$isSupervisor && $user['role'] !== 'admin') {
            $cls = Database::fetchOne(
                "SELECT fc.id FROM `fyp_classes` fc
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE fc.`id` = ? AND (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
                [$supervisorId, (int)$soloProject['class_id'], $supervisorId]
            );
            if (!$cls) {
                Session::flash('error', 'Unauthorized: You do not supervise this solo student project.');
                Response::redirect('/supervisor/dashboard');
                return;
            }
        }

        $activeGroupTasks = SoloProjectService::getSoloTasks($soloProjectId, ['include_archived' => false]);
        $allTasksWithArchived = SoloProjectService::getSoloTasks($soloProjectId, ['include_archived' => true]);
        $archivedGroupTasks = array_values(array_filter($allTasksWithArchived, fn($t) => !empty($t['is_archived'])));
        $activityHistory = GroupTaskService::getActivityHistory(null, (int)$soloProject['student_id'], 50);
        $progress = SoloProjectService::calculateSoloProjectProgress($soloProjectId);
        $calendar = SoloProjectService::getSoloReportingCalendar($soloProjectId);

        $project = [
            'id' => $soloProject['id'],
            'is_solo' => true,
            'group_code' => 'SOLO-' . ($soloProject['student_roll_no'] ?: $soloProject['student_id']),
            'project_title' => $soloProject['title'],
            'class_name' => $soloProject['class_name'] ?? 'FYP Class',
            'section' => $soloProject['section'] ?? '',
            'leader_name' => $soloProject['student_name'] . ' (Solo)',
            'student_name' => $soloProject['student_name'],
            'student_roll_no' => $soloProject['student_roll_no'],
            'student_email' => $soloProject['student_email'],
            'duration_weeks' => (int)$soloProject['duration_weeks'],
            'start_date' => $soloProject['start_date'],
            'reporting_frequency' => $soloProject['reporting_frequency'],
        ];

        View::render('supervisor/tasks/group', [
            'user' => $user,
            'is_solo' => true,
            'project' => $project,
            'group' => $project,
            'activeGroupTasks' => $activeGroupTasks,
            'archivedGroupTasks' => $archivedGroupTasks,
            'weeklyReports' => [],
            'activityHistory' => $activityHistory,
            'progress' => $progress,
            'calendar' => $calendar,
        ]);
    }

    /**
     * Supervisor reviews a Solo Student Task Completion submission.
     * Route: POST /supervisor/solo/tasks/{id}/review
     */
    public function reviewSoloGroupTask(Request $req, string $taskId): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $token = $req->post('csrf_token') ?? $req->post('_csrf_token') ?? $req->header('X-CSRF-TOKEN');
        if (!Csrf::validate($token)) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/dashboard');
            return;
        }

        $id = (int)$taskId;
        $decision = trim((string)$req->post('decision', ''));
        $feedback = trim((string)$req->post('feedback', ''));
        $redirect = $req->post('redirect_url', '/supervisor/dashboard');

        try {
            $result = SoloProjectService::reviewSoloTaskCompletion($id, (int)$user['id'], $decision, $feedback);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirect);
    }
}