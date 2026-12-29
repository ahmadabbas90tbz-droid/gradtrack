<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\GroupTaskService;
use App\Services\PlanningService;
use App\Services\TaskService;
use RuntimeException;

class PlanningController
{
    /**
     * Show Weekly Planning Setup Wizard for an FYP Group.
     */
    public function wizard(Request $req, string $id): void
    {
        $groupId = (int)$id;
        $user = Auth::user();

        try {
            $group = PlanningService::verifyGroupPlanningEligibility($groupId, $user['id']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/dashboard');
        }

        // Check if an existing plan exists for this group
        $existingPlan = PlanningService::getGroupPlan($groupId);

        // Load 24-task master library and worked presets (4, 6, 8, 10, 12 weeks)
        $masterCatalog = PlanningService::getMasterTaskCatalog();
        $presets = PlanningService::getWorkedPresets();

        // Load standard module templates
        $defaultModules = PlanningService::getDefaultModuleTemplates();

        // Load available skills catalog
        $skills = Database::fetchAll("SELECT * FROM `skills` ORDER BY `category` ASC, `name` ASC");

        View::render('supervisor/planning/wizard', [
            'user' => $user,
            'group' => $group,
            'existingPlan' => $existingPlan,
            'defaultModules' => $defaultModules,
            'masterCatalog' => $masterCatalog,
            'presets' => $presets,
            'skills' => $skills,
            'isApprovedRedirect' => (bool)$req->get('approved', 0),
        ]);
    }

    /**
     * Process Planning Wizard submission and generate rule-based schedule.
     */
    public function generate(Request $req, string $id): void
    {
        if (!Csrf::validate($req->post('csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/dashboard');
        }

        $groupId = (int)$id;
        $user = Auth::user();

        $durationWeeks = (int)$req->post('duration_weeks', 8);
        if ($durationWeeks < 1 || $durationWeeks > 52) {
            Session::flash('error', 'Project duration must be a positive integer between 1 and 52 weeks.');
            Response::redirect("/supervisor/groups/{$groupId}/planning");
        }
        $startDate = trim($req->post('start_date', date('Y-m-d')));
        $notes = trim($req->post('notes', ''));

        // Parse submitted custom modules (e.g. Hospital Management / E-Commerce modules)
        $rawModules = $req->post('modules', []);
        $modules = [];

        if (is_array($rawModules)) {
            foreach ($rawModules as $rm) {
                if (empty($rm['name'])) continue;
                $modules[] = [
                    'name' => trim($rm['name']),
                    'description' => trim($rm['description'] ?? ''),
                    'complexity' => $rm['complexity'] ?? 'medium',
                    'dependencies' => isset($rm['dependencies']) ? (array)$rm['dependencies'] : [],
                ];
            }
        }

        $activateImmediately = (bool)$req->post('activate_immediately', 1);

        try {
            $result = PlanningService::createOrUpdatePlan(
                $groupId,
                $user['id'],
                $durationWeeks,
                $startDate,
                $modules,
                [],
                $notes
            );

            if ($activateImmediately) {
                $approveResult = PlanningService::approvePlan((int)$result['plan_id'], $user['id']);
                Session::flash('success', "Weekly project plan generated and published successfully! {$approveResult['tasks_activated']} weekly tasks are now active for student tracking.");
            } else {
                Session::flash('success', $result['message'] . " (Draft preview saved. You can review or edit before publishing.)");
            }

            Response::redirect('/supervisor/plans/' . $result['plan_id']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/supervisor/groups/{$groupId}/planning");
        }
    }

    /**
     * Show Plan Timeline Preview, task list, Before & After comparison (if rescheduled), and approval controls.
     */
    public function show(Request $req, string $id): void
    {
        $planId = (int)$id;
        $user = Auth::user();

        try {
            $planDetails = PlanningService::getPlanDetails($planId, $user['id']);
            if (!$planDetails) {
                Session::flash('error', 'Project plan not found.');
                Response::redirect('/supervisor/dashboard');
            }
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/dashboard');
        }

        // Fetch active group members for assignment options
        $members = Database::fetchAll(
            "SELECT gm.`student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1 AND u.`status` = 'active'",
            [(int)$planDetails['plan']['group_id']]
        );

        // If this plan is a rescheduled plan, load parent plan info for comparison
        $parentPlan = null;
        if (!empty($planDetails['plan']['parent_plan_id'])) {
            $parentPlan = PlanningService::getPlanDetails((int)$planDetails['plan']['parent_plan_id'], $user['id']);
        }

        // Fetch proposal approval status for this group
        $proposal = Database::fetchOne(
            "SELECT `id`, `status` FROM `proposals` WHERE `group_id` = ?",
            [(int)$planDetails['plan']['group_id']]
        );
        $proposalStatus = $proposal['status'] ?? 'not_submitted';

        View::render('supervisor/planning/show', [
            'user' => $user,
            'plan' => $planDetails['plan'],
            'parentPlan' => $parentPlan ? $parentPlan['plan'] : null,
            'timeline' => $planDetails['timeline'],
            'modules' => $planDetails['modules'],
            'tasks' => $planDetails['tasks'],
            'members' => $members,
            'reschedulingHistory' => $planDetails['rescheduling_history'] ?? [],
            'proposalStatus' => $proposalStatus,
            'proposal' => $proposal,
        ]);
    }

    /**
     * Update an individual planned task in the plan preview.
     */
    public function updateTask(Request $req, string $id): void
    {
        if (!Csrf::validate($req->post('csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/dashboard');
        }

        $taskId = (int)$id;
        $planId = (int)$req->post('plan_id', 0);
        $user = Auth::user();

        try {
            $result = PlanningService::updatePlannedTask($taskId, $user['id'], [
                'title' => $req->post('title'),
                'description' => $req->post('description'),
                'expected_deliverable' => $req->post('expected_deliverable'),
                'week_number' => (int)$req->post('week_number'),
                'priority' => $req->post('priority'),
                'assigned_student_id' => $req->post('assigned_student_id') ?: null,
            ]);

            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/supervisor/plans/' . $planId);
    }

    /**
     * Primary Supervisor officially approves and publishes the student-proposed weekly project plan.
     */
    public function approve(Request $req, string $id): void
    {
        $isAjax = $req->isAjax();
        if (!Csrf::validate($req->post('csrf_token'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/dashboard');
            return;
        }

        $planId = (int)$id;
        $user = Auth::user();
        $redirect = $req->post('redirect') ?: ('/supervisor/plans/' . $planId);

        try {
            $result = PlanningService::approvePlan($planId, (int)$user['id']);
            if ($isAjax) {
                Response::json($result);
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
     * Primary Supervisor rejects / requests revision on the proposed weekly plan with mandatory written feedback.
     */
    public function reject(Request $req, string $id): void
    {
        $isAjax = $req->isAjax();
        if (!Csrf::validate($req->post('csrf_token'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/dashboard');
            return;
        }

        $planId = (int)$id;
        $user = Auth::user();
        $feedbackText = trim((string)$req->post('feedback_text', ''));
        $redirect = $req->post('redirect') ?: ('/supervisor/plans/' . $planId);

        try {
            $result = PlanningService::rejectPlan($planId, (int)$user['id'], $feedbackText);
            if ($isAjax) {
                Response::json($result);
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
     * Group Leader modifies and resubmits the revised weekly project plan.
     */
    public function studentResubmit(Request $req): void
    {
        $isAjax = $req->isAjax();
        if (!Csrf::validate($req->post('csrf_token'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/student/dashboard');
            return;
        }

        $user = Auth::user();
        $studentUserId = (int)$user['id'];

        $membership = Database::fetchOne(
            "SELECT gm.`group_id`, fg.`leader_student_id`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1 LIMIT 1",
            [$studentUserId]
        );

        if (!$membership || (int)$membership['leader_student_id'] !== $studentUserId) {
            $msg = "Forbidden: Only the appointed Group Leader can revise and resubmit the weekly project plan.";
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $msg], 403);
                return;
            }
            Session::flash('error', $msg);
            Response::redirect('/student/dashboard');
            return;
        }

        $groupId = (int)$membership['group_id'];
        $durationWeeks = (int)$req->post('duration_weeks', $req->post('timeline_duration_weeks', 8));
        $rawTimeline = $req->post('timeline_data', $req->post('project_timeline', ''));
        $weeksData = $req->post('weeks', []);

        if (empty($weeksData) && !empty($rawTimeline)) {
            $decoded = json_decode($rawTimeline, true);
            if (is_array($decoded)) {
                $durationWeeks = (int)($decoded['duration_weeks'] ?? $durationWeeks);
                $weeksData = $decoded['weeks'] ?? $decoded;
            }
        }

        $isDraft = (bool)$req->post('is_draft', 0);

        try {
            $result = PlanningService::saveProposedWeeklyPlan(
                $groupId,
                $studentUserId,
                $durationWeeks,
                $weeksData,
                $isDraft
            );

            // Synchronize with latest proposal version's project_timeline field
            $latestVersion = Database::fetchOne(
                "SELECT pv.`id` FROM `proposal_versions` pv
                 JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                 WHERE p.`group_id` = ? ORDER BY pv.`version_no` DESC LIMIT 1",
                [$groupId]
            );
            if ($latestVersion) {
                Database::execute(
                    "UPDATE `proposal_versions` SET `project_timeline` = ? WHERE `id` = ?",
                    [$result['timeline_json'], (int)$latestVersion['id']]
                );
            }

            if ($isAjax) {
                Response::json($result);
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

        Response::redirect('/student/dashboard');
    }

    /**
     * Display Dynamic Project Rescheduling Page.
     * Shows current task breakdown, remaining workload, and allows choosing new remaining weeks or end date.
     */
    public function rescheduleForm(Request $req, string $id): void
    {
        $planId = (int)$id;
        $user = Auth::user();

        try {
            $context = PlanningService::getReschedulingContext($planId, $user['id']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/dashboard');
        }

        View::render('supervisor/planning/reschedule', array_merge($context, [
            'user' => $user,
        ]));
    }

    /**
     * Reschedule Project Timeline under Group Leader Task Model.
     */
    public function groupReschedule(Request $req, string $id): void
    {
        $groupId = (int)$id;
        $user = Auth::user();

        if (!GroupTaskService::isGroupSupervisor($groupId, (int)$user['id'])) {
            Session::flash('error', 'Unauthorized: You do not supervise this group.');
            Response::redirect('/supervisor/tasks');
            return;
        }

        $project = GroupTaskService::getGroupProjectDetails($groupId);
        if (!$project) {
            Session::flash('error', 'Group not found.');
            Response::redirect('/supervisor/tasks');
            return;
        }

        $calendar = GroupTaskService::getWeeklyReportingCalendar($groupId);
        $tasks = GroupTaskService::getGroupTasks($groupId);

        View::render('supervisor/planning/group_reschedule', [
            'user' => $user,
            'project' => $project,
            'calendar' => $calendar,
            'tasks' => $tasks,
        ]);
    }

    /**
     * Process Project Timeline Rescheduling under Group Leader Model.
     */
    public function processGroupReschedule(Request $req, string $id): void
    {
        if (!Csrf::validate($req->post('csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/groups/{$id}/reschedule");
            return;
        }

        $groupId = (int)$id;
        $user = Auth::user();

        $data = [
            'duration_weeks' => $req->post('duration_weeks'),
            'target_end_date' => $req->post('target_end_date'),
            'reason' => $req->post('reason'),
        ];

        try {
            $result = GroupTaskService::rescheduleProjectDeadline($groupId, (int)$user['id'], $data);
            Session::flash('success', $result['message']);
            Response::redirect("/supervisor/groups/{$groupId}/tasks");
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/supervisor/groups/{$groupId}/reschedule");
        }
    }

    /**
     * Process Rescheduling Request and generate revised draft schedule with Before & After comparison.
     */
    public function reschedulePreview(Request $req, string $id): void
    {
        if (!Csrf::validate($req->post('csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/plans/{$id}/reschedule");
        }

        $planId = (int)$id;
        $user = Auth::user();

        $newRemainingWeeks = (int)$req->post('remaining_weeks', 0);
        $newFinalDate = $req->post('new_final_date') ?: null;
        $reason = trim($req->post('reason', ''));

        try {
            $result = PlanningService::generateRevisedDraftPlan(
                $planId,
                $user['id'],
                $newRemainingWeeks,
                $newFinalDate,
                $reason
            );

            Session::flash('success', "Revised draft schedule (Plan v{$result['version_no']}) generated successfully. Review the Before & After comparison below before approving activation.");
            Response::redirect('/supervisor/plans/' . (int)$result['draft_plan_id']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/supervisor/plans/{$planId}/reschedule");
        }
    }

    /**
     * Supervisor officially approves and activates the revised project plan.
     */
    public function rescheduleApprove(Request $req, string $id): void
    {
        if (!Csrf::validate($req->post('csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/dashboard');
        }

        $planId = (int)$id;
        $user = Auth::user();

        try {
            $result = PlanningService::approveRevisedPlan($planId, $user['id']);
            Session::flash('success', $result['message']);
            Response::redirect('/supervisor/plans/' . $planId);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/plans/' . $planId);
        }
    }

    /**
     * JSON API endpoint for task skill recommendations modal.
     */
    public function recommendations(Request $req, string $id): void
    {
        $taskId = (int)$id;
        $user = Auth::user();

        try {
            $data = TaskService::calculateStudentTaskRecommendations($taskId, $user['id']);
            Response::json(['success' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }
}
