<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\GroupTaskService;
use App\Services\SoloProjectService;
use RuntimeException;

class GroupTaskController
{
    /**
     * Resolve the active FYP group for the logged-in student.
     * Computes dynamic solo/group classification:
     * - Exactly 1 active member: Solo Group (is_solo = true, is_leader = false, can_manage = true).
     * - 2 or more members: Multi-Member Group (designated leader has is_leader = true, can_manage = true).
     */
    private function resolveStudentGroup(int $studentId): ?array
    {
        $group = Database::fetchOne(
            "SELECT fg.*,
                    (SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = fg.`id` AND gm2.`is_active` = 1) AS `active_members_count`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`section`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1
             ORDER BY fg.`created_at` DESC LIMIT 1",
            [$studentId]
        );

        if ($group) {
            $memCount = (int)$group['active_members_count'];
            $group['is_solo'] = ($memCount === 1);
            $group['is_leader'] = ($memCount >= 2 && (int)$group['leader_student_id'] === $studentId);
            $group['can_manage'] = ($group['is_solo'] || $group['is_leader']);
        }

        return $group;
    }

    /**
     * Check if a task belongs to a solo project owned by the given student.
     */
    private function getOwnedSoloTask(int $taskId, int $studentId): ?array
    {
        return Database::fetchOne(
            "SELECT gt.*, sp.`student_id` AS `solo_student_id`, sp.`class_id` AS `solo_class_id`
             FROM `group_tasks` gt
             JOIN `solo_projects` sp ON gt.`solo_project_id` = sp.`id`
             WHERE gt.`id` = ? AND sp.`student_id` = ?",
            [$taskId, $studentId]
        );
    }

    /**
     * Group Leader or Solo Student Project Task Management Dashboard.
     * Route: GET /student/tasks/manage
     */
    public function manageDashboard(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        // Check if student is a Solo student (not in any group)
        if (!$group) {
            if (SoloProjectService::isSoloStudent($userId)) {
                $soloProject = SoloProjectService::getOrCreateSoloProject($userId);
                if (!$soloProject) {
                    Session::flash('error', 'You must be enrolled in an approved FYP class to access project task management.');
                    Response::redirect('/student/dashboard');
                    return;
                }

                $soloProjectId = (int)$soloProject['id'];
                $proposalStatus = SoloProjectService::getSoloProposalStatus($soloProjectId);
                $isProposalApproved = ($proposalStatus === 'approved');

                $selectedWeek = $req->get('week', 'all');
                $selectedStatus = $req->get('status', 'all');
                $selectedAssignee = (int)$req->get('assignee_id', 0);

                $filterParams = ['include_archived' => true];
                if ($selectedWeek !== 'all' && is_numeric($selectedWeek) && (int)$selectedWeek > 0) {
                    $filterParams['week_number'] = (int)$selectedWeek;
                }
                if ($selectedStatus !== 'all' && in_array($selectedStatus, ['pending', 'in_progress', 'completed'], true)) {
                    $filterParams['status'] = $selectedStatus;
                }

                $tasks = SoloProjectService::getSoloTasks($soloProjectId, $filterParams);
                $allTasks = SoloProjectService::getSoloTasks($soloProjectId, ['include_archived' => false]);
                $pendingCompletions = array_values(array_filter($allTasks, fn($t) => ($t['completion_status'] ?? '') === 'pending_review'));
                $history = GroupTaskService::getActivityHistory(null, $userId, 30);

                $progress = SoloProjectService::calculateSoloProjectProgress($soloProjectId);
                $calendar = SoloProjectService::getSoloReportingCalendar($soloProjectId);

                $weeklyProgress = null;
                if ($selectedWeek !== 'all' && is_numeric($selectedWeek) && (int)$selectedWeek > 0) {
                    $wk = (int)$selectedWeek;
                    $wkTasks = array_values(array_filter($allTasks, fn($t) => (int)($t['week_number'] ?? 1) === $wk));
                    $wkTotal = count($wkTasks);
                    $wkCompleted = count(array_filter($wkTasks, fn($t) => ($t['status'] ?? '') === 'completed'));
                    $wkPct = $wkTotal > 0 ? (int)round(($wkCompleted / $wkTotal) * 100) : 0;
                    $weeklyProgress = [
                        'week_number' => $wk,
                        'total_tasks' => $wkTotal,
                        'completed_tasks' => $wkCompleted,
                        'completion_percentage' => $wkPct,
                    ];
                }

                $project = [
                    'id' => $soloProject['id'],
                    'is_solo' => true,
                    'group_code' => 'SOLO-' . ($soloProject['student_roll_no'] ?: $userId),
                    'group_title' => $soloProject['title'],
                    'project_title' => $soloProject['title'],
                    'class_name' => $soloProject['class_name'] ?? 'FYP Class',
                    'section' => $soloProject['section'] ?? '',
                    'leader_name' => ($user['name'] ?? 'Student') . ' (Solo)',
                    'student_name' => $soloProject['student_name'] ?? $user['name'],
                    'student_roll_no' => $soloProject['student_roll_no'] ?? '',
                    'duration_weeks' => (int)$soloProject['duration_weeks'],
                    'start_date' => $soloProject['start_date'],
                    'reporting_frequency' => $soloProject['reporting_frequency'],
                    'reporting_interval_days' => (int)($soloProject['reporting_interval_days'] ?? 7),
                    'members' => [
                        [
                            'id' => $userId,
                            'student_id' => $userId,
                            'name' => $user['name'] ?? 'Student',
                            'email' => $user['email'] ?? '',
                            'roll_no' => $soloProject['student_roll_no'] ?? '',
                            'is_leader' => 0,
                            'is_solo' => 1,
                        ]
                    ],
                    'progress' => $progress,
                    'calendar' => $calendar,
                ];

                View::render('student/leader/tasks', [
                    'user' => $user,
                    'is_solo' => true,
                    'group' => $project,
                    'project' => $project,
                    'tasks' => $tasks,
                    'history' => $history,
                    'progress' => $progress,
                    'weeklyProgress' => $weeklyProgress,
                    'weeksBreakdown' => $progress['weeks_breakdown'] ?? [],
                    'pendingCompletions' => $pendingCompletions,
                    'calendar' => $calendar,
                    'isProposalApproved' => $isProposalApproved,
                    'proposalStatus' => $proposalStatus,
                    'selectedWeek' => $selectedWeek,
                    'selectedStatus' => $selectedStatus,
                    'selectedAssignee' => $selectedAssignee,
                ]);
                return;
            }

            Session::flash('error', 'You are not currently enrolled in an active FYP group.');
            Response::redirect('/student/dashboard');
            return;
        }

        if (empty($group['can_manage'])) {
            Session::flash('info', 'Task management is reserved for the designated Group Leader. You can view your assigned tasks here.');
            Response::redirect('/student/tasks');
            return;
        }

        $groupId = (int)$group['id'];
        $project = GroupTaskService::getGroupProjectDetails($groupId);

        $proposalStatus = GroupTaskService::getGroupProposalStatus($groupId);
        $isProposalApproved = ($proposalStatus === 'approved');

        // Optional filter parameters
        $selectedWeek = $req->get('week', 'all');
        $selectedStatus = $req->get('status', 'all');
        $selectedAssignee = (int)$req->get('assignee_id', 0);

        $filterParams = ['include_archived' => true];
        if ($selectedWeek !== 'all' && is_numeric($selectedWeek) && (int)$selectedWeek > 0) {
            $filterParams['week_number'] = (int)$selectedWeek;
        }
        if ($selectedStatus !== 'all' && in_array($selectedStatus, ['pending', 'in_progress', 'completed'], true)) {
            $filterParams['status'] = $selectedStatus;
        }
        if ($selectedAssignee > 0) {
            $filterParams['student_id'] = $selectedAssignee;
        }

        $tasks = GroupTaskService::getGroupTasks($groupId, $filterParams);
        $allTasks = GroupTaskService::getGroupTasks($groupId, ['include_archived' => false]);
        $pendingCompletions = array_values(array_filter($allTasks, fn($t) => ($t['completion_status'] ?? '') === 'pending_review'));
        $history = GroupTaskService::getActivityHistory($groupId, null, 30);

        $weeklyProgress = null;
        if ($selectedWeek !== 'all' && is_numeric($selectedWeek) && (int)$selectedWeek > 0) {
            $weeklyProgress = GroupTaskService::calculateWeeklyProgress($groupId, (int)$selectedWeek);
        }

        View::render('student/leader/tasks', [
            'user' => $user,
            'is_solo' => !empty($group['is_solo']),
            'group' => $group,
            'project' => $project,
            'tasks' => $tasks,
            'history' => $history,
            'progress' => $project['progress'],
            'weeklyProgress' => $weeklyProgress,
            'weeksBreakdown' => $project['progress']['weeks_breakdown'] ?? [],
            'pendingCompletions' => $pendingCompletions,
            'calendar' => $project['calendar'],
            'isProposalApproved' => $isProposalApproved,
            'proposalStatus' => $proposalStatus,
            'selectedWeek' => $selectedWeek,
            'selectedStatus' => $selectedStatus,
            'selectedAssignee' => $selectedAssignee,
        ]);
    }

    /**
     * Group Leader or Solo Student Creates Task.
     * Route: POST /student/tasks
     */
    public function storeTask(Request $req): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group) {
            if (SoloProjectService::isSoloStudent($userId)) {
                $soloProject = SoloProjectService::getOrCreateSoloProject($userId);
                if (!$soloProject) {
                    Session::flash('error', 'Cannot create task: Solo project not found or enrollment unapproved.');
                    Response::redirect('/student/tasks/manage');
                    return;
                }

                $proposalStatus = SoloProjectService::getSoloProposalStatus((int)$soloProject['id']);
                if ($proposalStatus !== 'approved') {
                    $errorMsg = match ($proposalStatus) {
                        'pending_review' => 'Cannot create tasks: Your FYP proposal is currently under review by your supervisor. Task creation will unlock once approved.',
                        'rejected' => 'Cannot create tasks: Your proposal was rejected. Please review supervisor feedback and resubmit your proposal.',
                        default => 'Cannot create tasks: A proposal must be submitted and approved by your supervisor before defining tasks.',
                    };
                    Session::flash('error', $errorMsg);
                    Response::redirect('/student/tasks/manage');
                    return;
                }

                $data = [
                    'title' => (string)$req->post('title', ''),
                    'description' => (string)$req->post('description', ''),
                    'expected_deliverable' => (string)$req->post('expected_deliverable', ''),
                    'week_number' => (int)$req->post('week_number', 1),
                    'priority' => (string)$req->post('priority', 'medium'),
                    'start_date' => $req->post('start_date') ?: null,
                    'due_date' => $req->post('due_date') ?: null,
                    'additional_notes' => (string)$req->post('additional_notes', ''),
                ];

                try {
                    $result = SoloProjectService::createSoloTask((int)$soloProject['id'], $userId, $data);
                    Session::flash('success', $result['message']);
                } catch (\Throwable $e) {
                    Session::flashOldInput($req->all());
                    Session::flashErrors(['general' => $e->getMessage()]);
                    Session::flash('error', $e->getMessage());
                }

                Response::redirect('/student/tasks/manage');
                return;
            }

            Session::flash('error', 'Unauthorized: You are not enrolled in an active FYP group.');
            Response::redirect('/student/tasks');
            return;
        }

        if (empty($group['can_manage'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can add tasks.');
            Response::redirect('/student/tasks');
            return;
        }

        $groupId = (int)$group['id'];
        $proposalStatus = GroupTaskService::getGroupProposalStatus($groupId);
        $isProposalApproved = ($proposalStatus === 'approved');

        if (!$isProposalApproved) {
            $errorMsg = match ($proposalStatus) {
                'pending_review' => 'Cannot create tasks: Your FYP proposal is currently under review by your supervisor. Task creation will unlock once approved.',
                'rejected' => 'Cannot create tasks: Your group proposal was rejected. Please review supervisor feedback in the Proposal Workspace and resubmit your proposal.',
                default => 'Cannot create tasks: A proposal must be submitted and approved by your supervisor before defining tasks.',
            };
            Session::flash('error', $errorMsg);
            Response::redirect('/student/tasks/manage');
            return;
        }

        $data = [
            'title' => (string)$req->post('title', ''),
            'description' => (string)$req->post('description', ''),
            'expected_deliverable' => (string)$req->post('expected_deliverable', ''),
            'week_number' => (int)$req->post('week_number', 1),
            'priority' => (string)$req->post('priority', 'medium'),
            'start_date' => $req->post('start_date') ?: null,
            'due_date' => $req->post('due_date') ?: null,
            'additional_notes' => (string)$req->post('additional_notes', ''),
            'assignee_id' => $req->post('assignee_id'),
            'assignee_ids' => $req->post('assignee_ids', []),
        ];

        try {
            $result = GroupTaskService::createTask($groupId, $userId, $data);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flashOldInput($req->all());
            Session::flashErrors(['general' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Group Leader or Solo Student Updates Task.
     * Route: POST /student/tasks/{id}/update
     */
    public function updateTask(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $group = $this->resolveStudentGroup($userId);

        // Check if solo task
        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if (!$group && $soloTask) {
            $title = trim((string)$req->post('title', ''));
            $desc = trim((string)$req->post('description', ''));
            $deliv = trim((string)$req->post('expected_deliverable', ''));
            $weekNo = (int)$req->post('week_number', 1);
            if ($weekNo < 1) $weekNo = 1;
            $priority = in_array($req->post('priority'), ['low', 'medium', 'high'], true) ? $req->post('priority') : 'medium';
            $startDate = $req->post('start_date') ?: null;
            $dueDate = $req->post('due_date') ?: null;
            $notes = trim((string)$req->post('additional_notes', ''));

            try {
                if (empty($title)) throw new RuntimeException("Task title is required.");
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `title` = ?, `description` = ?, `expected_deliverable` = ?, `week_number` = ?,
                         `priority` = ?, `start_date` = ?, `due_date` = ?, `additional_notes` = ?, `updated_at` = NOW()
                     WHERE `id` = ?",
                    [$title, $desc, $deliv, $weekNo, $priority, $startDate, $dueDate, $notes, $taskId]
                );
                Session::flash('success', 'Solo task updated successfully.');
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        if (!$group || empty($group['can_manage'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can edit tasks.');
            Response::redirect('/student/tasks');
            return;
        }

        $data = [
            'title' => (string)$req->post('title', ''),
            'description' => (string)$req->post('description', ''),
            'expected_deliverable' => (string)$req->post('expected_deliverable', ''),
            'week_number' => (int)$req->post('week_number', 1),
            'priority' => (string)$req->post('priority', 'medium'),
            'start_date' => $req->post('start_date') ?: null,
            'due_date' => $req->post('due_date') ?: null,
            'additional_notes' => (string)$req->post('additional_notes', ''),
            'assignee_id' => $req->post('assignee_id'),
            'assignee_ids' => $req->post('assignee_ids', []),
        ];

        try {
            $result = GroupTaskService::updateTask($taskId, $userId, $data);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Group Leader or Solo Student Deletes Task.
     * Route: POST /student/tasks/{id}/delete
     */
    public function deleteTask(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $group = $this->resolveStudentGroup($userId);
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        // Solo task check
        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if (!$group && $soloTask) {
            try {
                Database::execute("DELETE FROM `group_task_assignees` WHERE `task_id` = ?", [$taskId]);
                Database::execute("DELETE FROM `weekly_report_task_links` WHERE `task_id` = ?", [$taskId]);
                Database::execute("DELETE FROM `group_tasks` WHERE `id` = ?", [$taskId]);

                if ($isAjax) {
                    Response::json(['success' => true, 'message' => 'Solo task deleted successfully.', 'task_id' => $taskId]);
                    return;
                }
                Session::flash('success', 'Solo task deleted successfully.');
            } catch (\Throwable $e) {
                if ($isAjax) {
                    Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                    return;
                }
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        if (!$group || empty($group['can_manage'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can delete tasks.');
            Response::redirect('/student/tasks');
            return;
        }

        try {
            $result = GroupTaskService::deleteTask($taskId, $userId);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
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

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Mark Task as Complete.
     * Route: POST /student/tasks/{id}/complete
     */
    public function markComplete(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $notes = $req->post('completion_notes');
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if ($soloTask) {
            try {
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `status` = 'completed', `approval_status` = 'approved', `completion_status` = 'approved',
                         `completed_by` = ?, `completed_at` = NOW(), `completion_notes` = ?, `updated_at` = NOW()
                     WHERE `id` = ?",
                    [$userId, $notes ?: null, $taskId]
                );

                if ($isAjax) {
                    Response::json(['success' => true, 'message' => 'Task completed successfully.', 'task_id' => $taskId, 'status' => 'completed']);
                    return;
                }
                Session::flash('success', 'Task completed successfully.');
            } catch (\Throwable $e) {
                if ($isAjax) {
                    Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                    return;
                }
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        try {
            $result = GroupTaskService::markTaskComplete($taskId, $userId, $notes);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'status' => 'completed',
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

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Reopen Task.
     * Route: POST /student/tasks/{id}/reopen
     */
    public function reopenTask(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $reason = trim((string)$req->post('reason', ''));
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        if (empty($reason)) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Please provide a clear reason for reopening this completed task.'], 422);
                return;
            }
            Session::flash('error', 'Please provide a clear reason for reopening this completed task.');
            Response::redirect('/student/tasks/manage');
            return;
        }

        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if ($soloTask) {
            try {
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `status` = 'in_progress', `completed_by` = NULL, `completed_at` = NULL,
                         `completion_status` = NULL, `reviewed_by` = NULL, `reviewed_at` = NULL,
                         `review_feedback` = NULL, `additional_notes` = CONCAT(COALESCE(`additional_notes`,''), '\n[Reopened]: ', ?),
                         `updated_at` = NOW()
                     WHERE `id` = ?",
                    [$reason, $taskId]
                );

                if ($isAjax) {
                    Response::json(['success' => true, 'message' => 'Task reopened successfully.', 'task_id' => $taskId, 'status' => 'in_progress']);
                    return;
                }
                Session::flash('success', 'Task reopened successfully.');
            } catch (\Throwable $e) {
                if ($isAjax) {
                    Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                    return;
                }
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        try {
            $result = GroupTaskService::reopenTask($taskId, $userId, $reason);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'status' => 'in_progress',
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

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Archive Task.
     * Route: POST /student/tasks/{id}/archive
     */
    public function archiveTask(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $reason = trim((string)$req->post('archive_reason', ''));
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if ($soloTask) {
            try {
                Database::execute(
                    "UPDATE `group_tasks`
                     SET `is_archived` = 1, `archive_reason` = ?, `archived_at` = NOW(), `updated_at` = NOW()
                     WHERE `id` = ?",
                    [$reason ?: null, $taskId]
                );

                if ($isAjax) {
                    Response::json(['success' => true, 'message' => 'Task archived successfully.', 'task_id' => $taskId, 'status' => 'archived']);
                    return;
                }
                Session::flash('success', 'Task archived successfully.');
            } catch (\Throwable $e) {
                if ($isAjax) {
                    Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                    return;
                }
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        try {
            $result = GroupTaskService::archiveTask($taskId, $userId, $reason);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'status' => 'archived',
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

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Change Task Status (Pending / In Progress).
     * Route: POST /student/tasks/{id}/status
     */
    public function changeStatus(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $status = (string)$req->post('status', 'in_progress');
        $redirect = (string)$req->post('redirect', '/student/tasks/manage');
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if ($soloTask) {
            try {
                if (!in_array($status, ['pending', 'in_progress', 'completed'], true)) {
                    throw new RuntimeException("Invalid status.");
                }
                Database::execute(
                    "UPDATE `group_tasks` SET `status` = ?, `updated_at` = NOW() WHERE `id` = ?",
                    [$status, $taskId]
                );

                if ($isAjax) {
                    Response::json(['success' => true, 'message' => 'Task status updated.', 'task_id' => $taskId, 'status' => $status]);
                    return;
                }
                Session::flash('success', 'Task status updated.');
            } catch (\Throwable $e) {
                if ($isAjax) {
                    Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                    return;
                }
                Session::flash('error', $e->getMessage());
            }

            Response::redirect($redirect);
            return;
        }

        try {
            $result = GroupTaskService::changeTaskStatus($taskId, $userId, $status);
            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'task_id' => $taskId,
                    'status' => $status,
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

        Response::redirect($redirect);
    }

    /**
     * Student Weekly Tasks Workspace (Assigned Tasks).
     * Route: GET /student/tasks
     */
    public function myTasks(Request $req): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group) {
            // Solo students manage all tasks directly from their unified manage workspace
            if (SoloProjectService::isSoloStudent($userId)) {
                Response::redirect('/student/tasks/manage');
                return;
            }
            Session::flash('error', 'You are not currently enrolled in an active FYP group.');
            Response::redirect('/student/dashboard');
            return;
        }

        $groupId = (int)$group['id'];
        $project = GroupTaskService::getGroupProjectDetails($groupId);

        $proposalStatus = GroupTaskService::getGroupProposalStatus($groupId);
        $isProposalApproved = ($proposalStatus === 'approved');

        $filter = $req->get('filter', 'assigned');
        $selectedWeek = $req->get('week', 'all');

        $filterParams = ['include_archived' => false];
        if ($filter === 'assigned') {
            $filterParams['student_id'] = $userId;
        }
        if ($selectedWeek !== 'all' && is_numeric($selectedWeek) && (int)$selectedWeek > 0) {
            $filterParams['week_number'] = (int)$selectedWeek;
        }

        $tasks = GroupTaskService::getGroupTasks($groupId, $filterParams);
        $calendar = GroupTaskService::getWeeklyReportingCalendar($groupId);

        View::render('student/tasks/index', [
            'user' => $user,
            'group' => $group,
            'isLeader' => !empty($group['is_leader']),
            'isSolo' => !empty($group['is_solo']),
            'project' => $project,
            'progress' => $project['progress'] ?? [],
            'weeksBreakdown' => $project['progress']['weeks_breakdown'] ?? [],
            'tasks' => $tasks,
            'calendar' => $calendar,
            'isProposalApproved' => $isProposalApproved,
            'proposalStatus' => $proposalStatus,
            'filter' => $filter,
            'selectedWeek' => $selectedWeek,
        ]);
    }

    /**
     * Group Leader or Solo Student Configures FYP Project Timeline & Reporting Schedule.
     * Route: POST /student/timeline/configure
     */
    public function configureTimeline(Request $req): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        $data = [
            'duration_weeks' => (int)$req->post('duration_weeks', 0),
            'start_date' => (string)$req->post('start_date', ''),
            'reporting_frequency' => (string)$req->post('reporting_frequency', 'weekly'),
            'reporting_interval_days' => (int)$req->post('reporting_interval_days', 7),
        ];

        // Check if solo student
        if (!$group) {
            if (SoloProjectService::isSoloStudent($userId)) {
                $soloProject = SoloProjectService::getOrCreateSoloProject($userId);
                if (!$soloProject) {
                    Session::flash('error', 'Solo project not found.');
                    Response::redirect('/student/tasks/manage');
                    return;
                }

                try {
                    $result = SoloProjectService::configureSoloTimeline((int)$soloProject['id'], $userId, $data);
                    Session::flash('success', $result['message']);
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }

                Response::redirect('/student/tasks/manage');
                return;
            }

            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can configure the timeline.');
            Response::redirect('/student/tasks');
            return;
        }

        if (empty($group['can_manage'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can configure the project timeline.');
            Response::redirect('/student/tasks');
            return;
        }

        $groupId = (int)$group['id'];
        try {
            $result = GroupTaskService::configureProjectTimeline($groupId, $userId, $data);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Group Leader or Solo Student Transfers Incomplete Task to Later Week with Completion Carry-Forward %.
     * Route: POST /student/tasks/{id}/transfer
     */
    public function transferTask(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $destWeek = (int)$req->post('destination_week', 0);
        $transferPct = (int)$req->post('transfer_percentage', 0);
        $reason = $req->post('transfer_reason') ?: null;

        $group = $this->resolveStudentGroup($userId);

        // Check if solo task
        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if (!$group && $soloTask) {
            try {
                $result = SoloProjectService::transferSoloTask($taskId, (int)$soloTask['solo_project_id'], $userId, $destWeek, $reason);
                Session::flash('success', $result['message']);
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        if (!$group || empty($group['can_manage'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can transfer tasks between weeks.');
            Response::redirect('/student/tasks');
            return;
        }

        try {
            $result = GroupTaskService::transferTask($taskId, $userId, $destWeek, $transferPct, $reason);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Group Member, Leader or Solo Student Submits Task for Completion Review.
     * Route: POST /student/tasks/{id}/submit-completion
     */
    public function submitCompletion(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $notes = $req->post('completion_notes') ?: null;
        $file = $_FILES['proof_file'] ?? [];

        $group = $this->resolveStudentGroup($userId);

        // Check if solo task
        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if (!$group && $soloTask) {
            try {
                $result = SoloProjectService::submitSoloTaskCompletion($taskId, $userId, $notes, $file);
                Session::flash('success', $result['message']);
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        if (!$group) {
            Session::flash('error', 'You are not enrolled in an active FYP group.');
            Response::redirect('/student/tasks');
            return;
        }

        try {
            $result = GroupTaskService::submitTaskCompletion($taskId, $userId, $notes, $file);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        $redirect = $req->post('redirect_url', '/student/tasks');
        Response::redirect($redirect);
    }

    /**
     * Group Leader or Solo Student Reviews Task Completion Submission.
     * Route: POST /student/tasks/{id}/review-completion
     */
    public function reviewCompletion(Request $req, array $params): void
    {
        $user = Auth::user();
        $userId = (int)$user['id'];
        $taskId = (int)($params['id'] ?? 0);
        $decision = (string)$req->post('decision', '');
        $feedback = (string)$req->post('feedback', '');

        $group = $this->resolveStudentGroup($userId);

        // Check if solo task
        $soloTask = $this->getOwnedSoloTask($taskId, $userId);
        if (!$group && $soloTask) {
            try {
                $result = SoloProjectService::reviewSoloTaskCompletion($taskId, $userId, $decision, $feedback);
                Session::flash('success', $result['message']);
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/student/tasks/manage');
            return;
        }

        if (!$group || empty($group['can_manage'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader or Solo Student can review task completions.');
            Response::redirect('/student/tasks');
            return;
        }

        try {
            $result = GroupTaskService::reviewTaskCompletion($taskId, $userId, $decision, $feedback);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/tasks/manage');
    }

    /**
     * Download or view Task Completion Evidence Proof File.
     * Route: GET /student/tasks/evidence/{id}/download
     */
    public function downloadCompletionEvidence(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $taskId = (int)($params['id'] ?? 0);
        try {
            $stream = GroupTaskService::getCompletionEvidenceFileStream($taskId, (int)$user['id'], (string)$user['role']);
            header('Content-Type: ' . $stream['mime_type']);
            header('Content-Disposition: attachment; filename="' . $stream['filename'] . '"');
            header('Content-Length: ' . filesize($stream['file_path']));
            readfile($stream['file_path']);
            exit;
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/tasks');
        }
    }

    /**
     * Student Submit Weekly Progress Report Form.
     * Route: GET /student/reports/submit
     */
    public function submitReportForm(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group) {
            if (SoloProjectService::isSoloStudent($userId)) {
                $soloProject = SoloProjectService::getOrCreateSoloProject($userId);
                if (!$soloProject) {
                    Session::flash('error', 'You must be enrolled in an approved FYP class.');
                    Response::redirect('/student/dashboard');
                    return;
                }

                $proposalStatus = SoloProjectService::getSoloProposalStatus((int)$soloProject['id']);
                if ($proposalStatus !== 'approved') {
                    Session::flash('warning', 'Weekly progress reporting will become available once your FYP proposal is approved by your supervisor.');
                    Response::redirect('/student/dashboard');
                    return;
                }

                $calendar = SoloProjectService::getSoloReportingCalendar((int)$soloProject['id']);
                $tasks = SoloProjectService::getSoloTasks((int)$soloProject['id']);

                $existingReport = Database::fetchOne(
                    "SELECT * FROM `weekly_progress_reports` WHERE `student_id` = ? AND `week_number` = ?",
                    [$userId, $calendar['current_week']]
                );

                $linkedTaskIds = [];
                if ($existingReport) {
                    $links = Database::fetchAll("SELECT `task_id` FROM `weekly_report_task_links` WHERE `report_id` = ?", [(int)$existingReport['id']]);
                    $linkedTaskIds = array_column($links, 'task_id');
                }

                View::render('student/reports/submit', [
                    'user' => $user,
                    'group' => [
                        'id' => $soloProject['id'],
                        'group_name' => $soloProject['title'],
                        'group_code' => 'SOLO-' . ($soloProject['student_roll_no'] ?: $userId),
                        'is_solo' => true,
                    ],
                    'calendar' => $calendar,
                    'tasks' => $tasks,
                    'existingReport' => $existingReport,
                    'linkedTaskIds' => $linkedTaskIds,
                    'isLeader' => false,
                ]);
                return;
            }

            Session::flash('error', 'You must belong to an active FYP group to submit progress reports.');
            Response::redirect('/student/dashboard');
            return;
        }

        $groupId = (int)$group['id'];
        $project = GroupTaskService::getGroupProjectDetails($groupId);

        if (empty($project['proposal_status']) || $project['proposal_status'] !== 'approved') {
            Session::flash('warning', 'Weekly progress reporting will become available once your FYP proposal is approved by your supervisor.');
            Response::redirect('/student/dashboard');
            return;
        }

        $calendar = GroupTaskService::getWeeklyReportingCalendar($groupId);
        $tasks = GroupTaskService::getGroupTasks($groupId);

        // Check if student already has a report for the current week
        $existingReport = Database::fetchOne(
            "SELECT * FROM `weekly_progress_reports` WHERE `group_id` = ? AND `student_id` = ? AND `week_number` = ?",
            [$groupId, $userId, $calendar['current_week']]
        );

        $linkedTaskIds = [];
        if ($existingReport) {
            $links = Database::fetchAll("SELECT `task_id` FROM `weekly_report_task_links` WHERE `report_id` = ?", [(int)$existingReport['id']]);
            $linkedTaskIds = array_column($links, 'task_id');
        }

        View::render('student/reports/submit', [
            'user' => $user,
            'group' => $group,
            'calendar' => $calendar,
            'tasks' => $tasks,
            'existingReport' => $existingReport,
            'linkedTaskIds' => $linkedTaskIds,
            'isLeader' => !empty($group['is_leader']),
        ]);
    }

    /**
     * Process Weekly Report Submission.
     * Route: POST /student/reports/submit
     */
    public function processSubmitReport(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group) {
            Session::flash('error', 'You must belong to an active FYP group.');
            Response::redirect('/student/dashboard');
            return;
        }

        $groupId = (int)$group['id'];
        $project = GroupTaskService::getGroupProjectDetails($groupId);

        if (empty($project['proposal_status']) || $project['proposal_status'] !== 'approved') {
            Session::flash('error', 'Weekly progress reports can only be submitted after your FYP proposal has been approved by your supervisor.');
            Response::redirect('/student/dashboard');
            return;
        }

        $data = [
            'week_number' => (int)$req->post('week_number', 0),
            'period_start_date' => $req->post('period_start_date'),
            'period_end_date' => $req->post('period_end_date'),
            'work_completed' => $req->post('work_completed'),
            'detailed_description' => $req->post('detailed_description'),
            'challenges_faced' => $req->post('challenges_faced'),
            'next_week_plan' => $req->post('next_week_plan'),
            'task_ids' => $req->post('task_ids', []),
        ];

        $files = $_FILES['evidence_files'] ?? [];

        try {
            $result = GroupTaskService::submitWeeklyReport($groupId, $userId, $data, $files);
            Session::flash('success', $result['message']);
            Response::redirect('/student/reports');
        } catch (\Throwable $e) {
            Session::flashOldInput($req->all());
            Session::flashErrors(['general' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/reports/submit');
        }
    }

    /**
     * Student Weekly Reports History.
     * Route: GET /student/reports
     */
    public function myReports(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group) {
            if (SoloProjectService::isSoloStudent($userId)) {
                $soloProject = SoloProjectService::getOrCreateSoloProject($userId);
                if (!$soloProject) {
                    Session::flash('error', 'You must be enrolled in an approved FYP class.');
                    Response::redirect('/student/dashboard');
                    return;
                }

                $calendar = SoloProjectService::getSoloReportingCalendar((int)$soloProject['id']);
                $reports = Database::fetchAll(
                    "SELECT wpr.*, u.`name` AS `student_name`, u.`email` AS `student_email`
                     FROM `weekly_progress_reports` wpr
                     JOIN `users` u ON wpr.`student_id` = u.`id`
                     WHERE wpr.`student_id` = ?
                     ORDER BY wpr.`week_number` DESC, wpr.`submitted_at` DESC",
                    [$userId]
                );

                View::render('student/reports/index', [
                    'user' => $user,
                    'group' => [
                        'id' => $soloProject['id'],
                        'group_name' => $soloProject['title'],
                        'group_code' => 'SOLO-' . ($soloProject['student_roll_no'] ?: $userId),
                        'is_solo' => true,
                    ],
                    'reports' => $reports,
                    'calendar' => $calendar,
                    'isLeader' => false,
                ]);
                return;
            }

            Session::flash('error', 'You must belong to an active FYP group.');
            Response::redirect('/student/dashboard');
            return;
        }

        $groupId = (int)$group['id'];
        $reports = GroupTaskService::getGroupWeeklyReports($groupId, ['student_id' => $userId]);
        $calendar = GroupTaskService::getWeeklyReportingCalendar($groupId);

        View::render('student/reports/index', [
            'user' => $user,
            'group' => $group,
            'reports' => $reports,
            'calendar' => $calendar,
            'isLeader' => !empty($group['is_leader']),
        ]);
    }

    /**
     * Group Leader Weekly Reports Inbox.
     * Route: GET /student/reports/inbox
     */
    public function leaderReportsInbox(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group || empty($group['is_leader'])) {
            Session::flash('error', 'Only the designated Group Leader can access the Weekly Reports inbox.');
            Response::redirect('/student/reports');
            return;
        }

        $groupId = (int)$group['id'];
        $project = GroupTaskService::getGroupProjectDetails($groupId);

        if (empty($project['proposal_status']) || $project['proposal_status'] !== 'approved') {
            Session::flash('warning', 'Weekly progress reporting will become available once your FYP proposal is approved by your supervisor.');
            Response::redirect('/student/dashboard');
            return;
        }

        $reports = GroupTaskService::getGroupWeeklyReports($groupId);

        View::render('student/leader/reports', [
            'user' => $user,
            'group' => $group,
            'reports' => $reports,
            'isLeader' => true,
        ]);
    }

    /**
     * Group Leader Reviews a Member's Weekly Report.
     * Route: POST /student/reports/{id}/review
     */
    public function leaderReviewReport(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $group = $this->resolveStudentGroup($userId);

        if (!$group || empty($group['is_leader'])) {
            Session::flash('error', 'Unauthorized: Only the designated Group Leader can review weekly reports.');
            Response::redirect('/student/reports');
            return;
        }

        $reportId = (int)($params['id'] ?? 0);
        $action = trim((string)$req->post('action', 'reviewed'));
        $feedback = trim((string)$req->post('feedback', ''));

        try {
            $result = GroupTaskService::reviewWeeklyReport($reportId, $userId, $action, $feedback);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/reports/inbox');
    }

    /**
     * Download or view Weekly Report Evidence File.
     * Route: GET /student/reports/evidence/{id}/download
     */
    public function downloadEvidence(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $fileId = (int)($params['id'] ?? 0);
        try {
            $stream = GroupTaskService::getReportEvidenceFileStream($fileId, (int)$user['id'], (string)$user['role']);
            header('Content-Type: ' . $stream['mime_type']);
            header('Content-Disposition: attachment; filename="' . $stream['download_filename'] . '"');
            header('Content-Length: ' . (int)$stream['size_bytes']);
            readfile($stream['file_path']);
            exit;
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/reports');
        }
    }
}