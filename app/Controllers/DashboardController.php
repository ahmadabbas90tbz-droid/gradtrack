<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\ProposalDeadlineService;

class DashboardController
{
    /**
     * Central role-based router.
     */
    public function index(Request $req): void
    {
        $role = Auth::role();

        if ($role === 'admin') {
            Response::redirect('/admin/dashboard');
        } elseif ($role === 'supervisor') {
            Response::redirect('/supervisor/dashboard');
        } elseif ($role === 'student') {
            Response::redirect('/student/dashboard');
        } else {
            Response::redirect('/login');
        }
    }

    /**
     * Supervisor landing page (Phase 1B).
     */
    /**
     * Supervisor landing page (Phase 2).
     */
    public function supervisorDashboard(Request $req): void
    {
        $user = Auth::user();
        $supervisorId = (int)$user['id'];

        $supervisor = Database::fetchOne(
            "SELECT sp.*, d.`name` AS `department_name`, d.`code` AS `department_code`,
                    verifier.`name` AS `verifier_name`
             FROM `supervisor_profiles` sp 
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id` 
             LEFT JOIN `users` verifier ON sp.`verified_by` = verifier.`id`
             WHERE sp.`user_id` = ?",
            [$supervisorId]
        );

        $notifications = Database::fetchAll(
            "SELECT * FROM `notifications` WHERE `user_id` = ? ORDER BY `created_at` DESC LIMIT 10",
            [$supervisorId]
        );

        $classes = \App\Services\ClassService::getSupervisorClasses($supervisorId);
        $groups = \App\Services\GroupService::getSupervisorGroups($supervisorId);
        $scopes = \App\Services\AdminService::getSupervisorScopes($supervisorId);

        $metrics = \App\Services\AnalyticsService::getSupervisorDashboardMetrics($supervisorId);
        $chartData = \App\Services\AnalyticsService::getSupervisorChartData($supervisorId);
        $classOverview = \App\Services\AnalyticsService::getSupervisorClassOverview($supervisorId);
        $groupOverview = \App\Services\AnalyticsService::getSupervisorGroupOverview($supervisorId);

        $pendingStudentRequests = Database::fetchAll(
            "SELECT ce.`id`, ce.`class_id`, ce.`student_id`, ce.`request_note`, ce.`created_at`,
                    u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no`,
                    fc.`name` AS `class_name`, fc.`class_code`,
                    d.`name` AS `department_name`
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             JOIN `users` u ON ce.`student_id` = u.`id`
             JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             JOIN `departments` d ON sp.`department_id` = d.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE ce.`status` = 'pending' AND (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))
             ORDER BY ce.`created_at` DESC",
            [$supervisorId, $supervisorId]
        );

        $pendingGroupChangesCount = \App\Services\GroupService::getSupervisorPendingGroupChangesCount($supervisorId);
        $pendingRenameCount = \App\Services\GroupNameService::getSupervisorPendingRenameCount($supervisorId);
        $soloProjects = \App\Services\SoloProjectService::getSupervisorSoloProjects($supervisorId);
        $proposalDeadline = ProposalDeadlineService::getSupervisorCommonDeadline($supervisorId);
        $roleSummary = \App\Services\ClassService::getSupervisorRoleSummary($supervisorId);

        $recentConversations = [];
        try {
            $recentConversations = \App\Services\ChatService::getSupervisorConversations($supervisorId);
        } catch (\Throwable $e) {
            $recentConversations = [];
        }

        $supervisorBroadcasts = [];
        if (!empty($roleSummary['primary_count'])) {
            try {
                $supervisorBroadcasts = \App\Services\BroadcastService::getSupervisorBroadcasts($supervisorId);
            } catch (\Throwable $e) {
                $supervisorBroadcasts = [];
            }
        }

        $supCapabilities = \App\Services\DashboardWidgetService::resolveSupervisorCapabilities($supervisorId, $classes, $roleSummary);

        View::render('supervisor/dashboard', [
            'user' => $user,
            'supervisor' => $supervisor,
            'roleSummary' => $roleSummary,
            'supCapabilities' => $supCapabilities,
            'notifications' => $notifications,
            'classes' => $classes,
            'groups' => $groups,
            'soloProjects' => $soloProjects,
            'proposalDeadline' => $proposalDeadline,
            'recentConversations' => $recentConversations,
            'supervisorBroadcasts' => $supervisorBroadcasts,
            'scopes' => $scopes,
            'metrics' => $metrics,
            'chartData' => $chartData,
            'classOverview' => $classOverview,
            'groupOverview' => $groupOverview,
            'pendingStudentRequests' => $pendingStudentRequests,
            'pendingGroupChangesCount' => $pendingGroupChangesCount,
            'pendingRenameCount' => $pendingRenameCount,
            'title' => 'Supervisor Dashboard',
        ]);
    }

    /**
     * Student landing page (Phase 6 Upgrade).
     */
    public function studentDashboard(Request $req): void
    {
        $user = Auth::user();
        $studentId = (int)$user['id'];

        $student = Database::fetchOne(
            "SELECT sp.*, d.`name` AS `department_name`, c.`label` AS `cohort_label`
             FROM `student_profiles` sp
             JOIN `departments` d ON sp.`department_id` = d.`id`
             JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
             WHERE sp.`user_id` = ?",
            [$studentId]
        );

        $skills = Database::fetchAll(
            "SELECT s.`name`, s.`category`, ss.`proficiency`
             FROM `student_skills` ss
             JOIN `skills` s ON ss.`skill_id` = s.`id`
             WHERE ss.`student_id` = ?
             ORDER BY s.`category` ASC, s.`name` ASC",
            [$studentId]
        );

        // Fetch FYP Group and Proposal details (Phase 3)
        $proposalData = \App\Services\ProposalService::getStudentProposalData($studentId);

        // Fetch student in-app notifications
        $notifications = Database::fetchAll(
            "SELECT * FROM `notifications` WHERE `user_id` = ? ORDER BY `created_at` DESC LIMIT 10",
            [$studentId]
        );

        // Fetch Analytics & KPIs (Phase 6)
        $dashData = \App\Services\AnalyticsService::getStudentDashboardData($studentId);

        // Fetch Group Leader Task Management metrics, reporting calendar, and report counts
        $groupTaskProgress = [
            'total_tasks' => 0,
            'completed_tasks' => 0,
            'in_progress_tasks' => 0,
            'pending_tasks' => 0,
            'completion_percentage' => 0,
            'has_tasks' => false,
            'status_label' => 'No Tasks Added Yet',
        ];
        $reportingCalendar = null;
        $pendingReportsCount = 0;
        $myReportsSummary = ['total_submitted' => 0, 'latest_week' => null];
        $unreadCounts = ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];

        if (!empty($proposalData['group'])) {
            $groupId = (int)$proposalData['group']['group_id'];
            try {
                $groupTaskProgress = \App\Services\GroupTaskService::calculateProjectProgress($groupId);
                $reportingCalendar = \App\Services\GroupTaskService::getWeeklyReportingCalendar($groupId);
            } catch (\Throwable $e) {}

            try {
                $pendingReportsCount = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `weekly_progress_reports` WHERE `group_id` = ? AND `status` = 'submitted'",
                    [$groupId]
                );
                $myReportsSummary = Database::fetchOne(
                    "SELECT COUNT(*) AS `total_submitted`, MAX(`week_number`) AS `latest_week` 
                     FROM `weekly_progress_reports` 
                     WHERE `group_id` = ? AND `student_id` = ?",
                    [$groupId, $studentId]
                ) ?: ['total_submitted' => 0, 'latest_week' => null];
            } catch (\Throwable $e) {}

            try {
                $unreadCounts = \App\Services\ChatService::getUserUnreadCounts($studentId, 'student');
            } catch (\Throwable $e) {}
        } elseif (!empty($proposalData['is_solo'])) {
            $soloProject = $proposalData['solo_project'] ?? [];
            $soloProjectId = (int)($soloProject['id'] ?? 0);
            if ($soloProjectId > 0) {
                try {
                    $groupTaskProgress = \App\Services\SoloProjectService::calculateSoloProjectProgress($soloProjectId);
                    $reportingCalendar = \App\Services\SoloProjectService::getSoloReportingCalendar($soloProjectId);
                } catch (\Throwable $e) {}
            }
            try {
                $unreadCounts = \App\Services\ChatService::getUserUnreadCounts($studentId, 'student');
            } catch (\Throwable $e) {}
        }

        $pendingLeaderChangeRequest = null;
        $pendingLeaderRenameRequest = null;
        $groupRenameHistory = [];
        $availableClassStudents = [];
        if (!empty($proposalData['group'])) {
            $groupId = (int)$proposalData['group']['group_id'];
            if (!empty($proposalData['is_leader']) || !empty($proposalData['is_solo'])) {
                try {
                    $pendingLeaderChangeRequest = Database::fetchOne(
                        "SELECT * FROM `group_member_change_requests` WHERE `group_id` = ? AND `requested_by` = ? AND `status` = 'pending' ORDER BY `created_at` DESC LIMIT 1",
                        [$groupId, $studentId]
                    );
                } catch (\Throwable $e) {}

                $classId = (int)($proposalData['group']['class_id'] ?? 0);
                $cohortId = (int)($proposalData['group']['cohort_id'] ?? 0);
                if ($classId > 0) {
                    try {
                        $availableClassStudents = Database::fetchAll(
                            "SELECT u.`id`, u.`name`, sp.`roll_no`, u.`email`
                             FROM `class_enrollments` ce
                             JOIN `users` u ON ce.`student_id` = u.`id`
                             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                             WHERE ce.`class_id` = ? AND ce.`status` = 'approved' AND u.`status` = 'active'
                               AND NOT EXISTS (
                                   SELECT 1 FROM `group_members` gm 
                                   WHERE gm.`student_id` = u.`id` AND gm.`cohort_id` = ? AND gm.`is_active` = 1
                               )
                             ORDER BY u.`name` ASC",
                            [$classId, $cohortId]
                        );
                    } catch (\Throwable $e) {}
                }
            }
            try {
                $pendingLeaderRenameRequest = \App\Services\GroupNameService::getPendingRenameRequest($groupId);
                $groupRenameHistory = \App\Services\GroupNameService::getGroupRenameHistory($groupId);
            } catch (\Throwable $e) {}
        }

        $proposalDeadline = ProposalDeadlineService::getStudentActiveProposalDeadline($studentId);

        View::render('student/dashboard', [
            'user' => $user,
            'student' => $student,
            'skills' => $skills,
            'proposalData' => $proposalData,
            'proposalDeadline' => $proposalDeadline,
            'notifications' => $notifications,
            'dashData' => $dashData,
            'groupTaskProgress' => $groupTaskProgress,
            'reportingCalendar' => $reportingCalendar,
            'pendingReportsCount' => $pendingReportsCount,
            'myReportsSummary' => $myReportsSummary,
            'unreadCounts' => $unreadCounts,
            'title' => 'Student Dashboard',
        ]);
    }

    /**
     * Dedicated My Proposal Page (Route: GET /student/proposal).
     * Reuses the complete existing proposal workspace view with all 10 fields,
     * template download, PDF import/auto-fill, version history, and feedback.
     */
    public function studentProposal(Request $req): void
    {
        $user = Auth::user();
        $studentId = (int)$user['id'];

        $student = Database::fetchOne(
            "SELECT sp.*, d.`name` AS `department_name`, c.`label` AS `cohort_label`
             FROM `student_profiles` sp
             JOIN `departments` d ON sp.`department_id` = d.`id`
             JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
             WHERE sp.`user_id` = ?",
            [$studentId]
        );
        $proposalData = \App\Services\ProposalService::getStudentProposalData($studentId);
        $proposalDeadline = ProposalDeadlineService::getStudentActiveProposalDeadline($studentId);
        $dashData = \App\Services\AnalyticsService::getStudentDashboardData($studentId);

        View::render('student/landing', [
            'user' => $user,
            'student' => $student,
            'skills' => [],
            'proposalData' => $proposalData,
            'proposalDeadline' => $proposalDeadline,
            'notifications' => [],
            'dashData' => $dashData,
            'groupTaskProgress' => ['total_tasks' => 0, 'completed_tasks' => 0, 'in_progress_tasks' => 0, 'pending_tasks' => 0, 'completion_percentage' => 0, 'has_tasks' => false, 'status_label' => 'No Tasks Added Yet'],
            'reportingCalendar' => null,
            'pendingReportsCount' => 0,
            'myReportsSummary' => ['total_submitted' => 0, 'latest_week' => null],
            'unreadCounts' => ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0],
            'pendingLeaderChangeRequest' => null,
            'pendingLeaderRenameRequest' => null,
            'groupRenameHistory' => [],
            'availableClassStudents' => [],
            'pageMode' => 'proposal',
            'title' => 'My Proposal',
        ]);
    }

    /**
     * Dedicated My Group / Solo Details Page (Route: GET /student/group).
     * Reuses the complete existing group/solo details card and change request modals.
     */
    public function studentGroup(Request $req): void
    {
        $user = Auth::user();
        $studentId = (int)$user['id'];

        $student = Database::fetchOne(
            "SELECT sp.*, d.`name` AS `department_name`, c.`label` AS `cohort_label`
             FROM `student_profiles` sp
             JOIN `departments` d ON sp.`department_id` = d.`id`
             JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
             WHERE sp.`user_id` = ?",
            [$studentId]
        );
        $proposalData = \App\Services\ProposalService::getStudentProposalData($studentId);
        $dashData = \App\Services\AnalyticsService::getStudentDashboardData($studentId);
        $proposalDeadline = ProposalDeadlineService::getStudentActiveProposalDeadline($studentId);

        $pendingLeaderChangeRequest = null;
        $pendingLeaderRenameRequest = null;
        $groupRenameHistory = [];
        $availableClassStudents = [];
        if (!empty($proposalData['group'])) {
            $groupId = (int)$proposalData['group']['group_id'];
            if (!empty($proposalData['is_leader']) || !empty($proposalData['is_solo'])) {
                try {
                    $pendingLeaderChangeRequest = Database::fetchOne(
                        "SELECT * FROM `group_member_change_requests` WHERE `group_id` = ? AND `requested_by` = ? AND `status` = 'pending' ORDER BY `created_at` DESC LIMIT 1",
                        [$groupId, $studentId]
                    );
                } catch (\Throwable $e) {}

                $classId = (int)($proposalData['group']['class_id'] ?? 0);
                $cohortId = (int)($proposalData['group']['cohort_id'] ?? 0);
                if ($classId > 0) {
                    try {
                        $availableClassStudents = Database::fetchAll(
                            "SELECT u.`id`, u.`name`, sp.`roll_no`, u.`email`
                             FROM `class_enrollments` ce
                             JOIN `users` u ON ce.`student_id` = u.`id`
                             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                             WHERE ce.`class_id` = ? AND ce.`status` = 'approved' AND u.`status` = 'active'
                               AND NOT EXISTS (
                                   SELECT 1 FROM `group_members` gm 
                                   WHERE gm.`student_id` = u.`id` AND gm.`cohort_id` = ? AND gm.`is_active` = 1
                               )
                             ORDER BY u.`name` ASC",
                            [$classId, $cohortId]
                        );
                    } catch (\Throwable $e) {}
                }
            }
            try {
                $pendingLeaderRenameRequest = \App\Services\GroupNameService::getPendingRenameRequest($groupId);
                $groupRenameHistory = \App\Services\GroupNameService::getGroupRenameHistory($groupId);
            } catch (\Throwable $e) {}
        }

        View::render('student/landing', [
            'user' => $user,
            'student' => $student,
            'skills' => [],
            'proposalData' => $proposalData,
            'proposalDeadline' => $proposalDeadline,
            'notifications' => [],
            'dashData' => $dashData,
            'groupTaskProgress' => ['total_tasks' => 0, 'completed_tasks' => 0, 'in_progress_tasks' => 0, 'pending_tasks' => 0, 'completion_percentage' => 0, 'has_tasks' => false, 'status_label' => 'No Tasks Added Yet'],
            'reportingCalendar' => null,
            'pendingReportsCount' => 0,
            'myReportsSummary' => ['total_submitted' => 0, 'latest_week' => null],
            'unreadCounts' => ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0],
            'pendingLeaderChangeRequest' => $pendingLeaderChangeRequest,
            'pendingLeaderRenameRequest' => $pendingLeaderRenameRequest,
            'groupRenameHistory' => $groupRenameHistory,
            'availableClassStudents' => $availableClassStudents,
            'pageMode' => 'group',
            'title' => !empty($proposalData['is_solo']) ? 'Solo Project Details' : 'My Group Details',
        ]);
    }

    /**
     * My Project Overview — Central Project Hub (Screen 3)
     * Route: GET /student/project
     */
    public function studentProject(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $studentId = (int)$user['id'];
        $proposalData = \App\Services\ProposalService::getStudentProposalData($studentId);
        $group = $proposalData['group'] ?? null;
        $isSolo = !empty($proposalData['is_solo']);
        $isLeader = !empty($proposalData['is_leader']);
        $members = $proposalData['members'] ?? [];
        $proposal = $proposalData['proposal'] ?? null;
        $currentVersion = $proposalData['current_version'] ?? null;
        $proposalStatus = $proposal['status'] ?? 'not_submitted';
        $coSupervisors = $proposalData['co_supervisors'] ?? [];
        $groupId = (int)($group['id'] ?? ($proposalData['group']['id'] ?? 0));

        $projectStage = ['level' => 1, 'stage' => 'proposal_pending'];
        $groupTaskProgress = ['total_tasks' => 0, 'completed_tasks' => 0, 'completion_percentage' => 0];
        $reportingCalendar = null;
        $durationWeeks = 8;

        if ($groupId > 0) {
            try {
                $projectStage = \App\Services\GroupTaskService::getProjectStage($groupId);
                $groupTaskProgress = \App\Services\GroupTaskService::calculateProjectProgress($groupId);
                $reportingCalendar = \App\Services\GroupTaskService::getWeeklyReportingCalendar($groupId);
                $durationWeeks = (int)($reportingCalendar['duration_weeks'] ?? 8);
            } catch (\Throwable $e) {}
        } elseif ($isSolo) {
            $soloProject = $proposalData['solo_project'] ?? [];
            $soloProjectId = (int)($soloProject['id'] ?? 0);
            if ($soloProjectId > 0) {
                try {
                    $groupTaskProgress = \App\Services\SoloProjectService::calculateSoloProjectProgress($soloProjectId);
                    $reportingCalendar = \App\Services\SoloProjectService::getSoloReportingCalendar($soloProjectId);
                    $durationWeeks = (int)($reportingCalendar['duration_weeks'] ?? 8);
                } catch (\Throwable $e) {}
            }
        }

        $projectTitle = $currentVersion['title'] ?? ($proposalData['solo_project']['title'] ?? ($group['project_title'] ?? 'Title Pending Approval'));
        $supervisorName = $group['supervisor_name'] ?? ($proposalData['solo_project']['supervisor_name'] ?? 'Not Assigned');

        View::render('student/project', [
            'title' => 'My Project — GradTrack',
            'user' => $user,
            'group' => $group,
            'isSolo' => $isSolo,
            'isLeader' => $isLeader,
            'members' => $members,
            'proposal' => $proposal,
            'proposalStatus' => $proposalStatus,
            'currentVersion' => $currentVersion,
            'coSupervisors' => $coSupervisors,
            'projectTitle' => $projectTitle,
            'supervisorName' => $supervisorName,
            'projectStage' => $projectStage,
            'groupTaskProgress' => $groupTaskProgress,
            'reportingCalendar' => $reportingCalendar,
            'durationWeeks' => $durationWeeks,
        ]);
    }

    /**
     * Submissions Hub — Task Completion & Evidence (Screen 5)
     * Route: GET /student/submissions
     */
    public function studentSubmissions(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $studentId = (int)$user['id'];
        $proposalData = \App\Services\ProposalService::getStudentProposalData($studentId);
        $group = $proposalData['group'] ?? null;
        $isSolo = !empty($proposalData['is_solo']);
        $isLeader = !empty($proposalData['is_leader']);
        $groupId = (int)($group['id'] ?? ($proposalData['group']['id'] ?? 0));
        $proposalStatus = $proposalData['proposal']['status'] ?? 'not_submitted';

        $tasks = [];
        $weeklyReports = [];
        if ($groupId > 0) {
            try {
                $tasks = \App\Services\GroupTaskService::getGroupTasks($groupId);
                $weeklyReports = Database::fetchAll(
                    "SELECT wpr.*, u.name as student_name 
                     FROM weekly_progress_reports wpr 
                     JOIN users u ON wpr.student_id = u.id 
                     WHERE wpr.group_id = ? 
                     ORDER BY wpr.week_number DESC, wpr.submitted_at DESC",
                    [$groupId]
                );
            } catch (\Throwable $e) {}
        } elseif ($isSolo) {
            $soloProject = $proposalData['solo_project'] ?? [];
            $soloProjectId = (int)($soloProject['id'] ?? 0);
            if ($soloProjectId > 0) {
                try {
                    $tasks = \App\Services\SoloProjectService::getSoloTasks($soloProjectId);
                    $weeklyReports = Database::fetchAll(
                        "SELECT * FROM weekly_progress_reports WHERE student_id = ? ORDER BY week_number DESC, submitted_at DESC",
                        [$studentId]
                    );
                } catch (\Throwable $e) {}
            }
        }

        View::render('student/submissions', [
            'title' => 'Submissions — GradTrack',
            'user' => $user,
            'group' => $group,
            'isSolo' => $isSolo,
            'isLeader' => $isLeader,
            'proposalStatus' => $proposalStatus,
            'tasks' => $tasks,
            'weeklyReports' => $weeklyReports,
        ]);
    }

    /**
     * Student Profile & Session Management (Screen 9)
     * Route: GET /student/profile
     */
    public function studentProfile(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $studentId = (int)$user['id'];
        $student = Database::fetchOne(
            "SELECT sp.*, d.`name` AS `department_name`, c.`label` AS `cohort_label`
             FROM `student_profiles` sp
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             LEFT JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
             WHERE sp.`user_id` = ?",
            [$studentId]
        );

        $proposalData = \App\Services\ProposalService::getStudentProposalData($studentId);
        $group = $proposalData['group'] ?? null;
        $isSolo = !empty($proposalData['is_solo']);
        $isLeader = !empty($proposalData['is_leader']);

        View::render('student/profile', [
            'title' => 'Profile — GradTrack',
            'user' => $user,
            'student' => $student,
            'group' => $group,
            'isSolo' => $isSolo,
            'isLeader' => $isLeader,
        ]);
    }

    /**
     * Supervisor Hub: Academic Management (Mobile & Responsive)
     * Route: GET /supervisor/academics
     */
    public function supervisorAcademics(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $supervisorId = (int)$user['id'];
        $classes = \App\Services\ClassService::getSupervisorClasses($supervisorId);
        $metrics = \App\Services\AnalyticsService::getSupervisorDashboardMetrics($supervisorId);

        $pendingEnrollmentsCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE ce.`status` = 'pending' AND (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$supervisorId, $supervisorId]
        );

        $scopes = \App\Services\AdminService::getSupervisorScopes($supervisorId);

        View::render('supervisor/academics', [
            'title' => 'Academic Management — GradTrack',
            'user' => $user,
            'classes' => $classes,
            'metrics' => $metrics,
            'pendingEnrollmentsCount' => $pendingEnrollmentsCount,
            'scopes' => $scopes,
        ]);
    }

    /**
     * Supervisor Hub: Project & Reviews (Mobile & Responsive)
     * Route: GET /supervisor/projects
     */
    public function supervisorProjects(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $supervisorId = (int)$user['id'];
        $groups = \App\Services\GroupService::getSupervisorGroups($supervisorId);
        $soloProjects = \App\Services\SoloProjectService::getSupervisorSoloProjects($supervisorId);
        $metrics = \App\Services\AnalyticsService::getSupervisorDashboardMetrics($supervisorId);

        $pendingThesisCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `thesis_submissions` ts
             JOIN `fyp_groups` fg ON fg.`id` = ts.`group_id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE ts.`status` = 'pending_review' AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$supervisorId, $supervisorId, $supervisorId]
        );

        $pendingGroupChangesCount = \App\Services\GroupService::getSupervisorPendingGroupChangesCount($supervisorId);
        $proposalDeadline = ProposalDeadlineService::getSupervisorCommonDeadline($supervisorId);

        View::render('supervisor/projects', [
            'title' => 'Project & Reviews — GradTrack',
            'user' => $user,
            'groups' => $groups,
            'soloProjects' => $soloProjects,
            'metrics' => $metrics,
            'pendingThesisCount' => $pendingThesisCount,
            'pendingGroupChangesCount' => $pendingGroupChangesCount,
            'proposalDeadline' => $proposalDeadline,
        ]);
    }

    /**
     * Supervisor Hub: Communication (Mobile & Responsive)
     * Route: GET /supervisor/communication
     */
    public function supervisorCommunication(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $supervisorId = (int)$user['id'];
        $supCounts = \App\Services\ChatService::getUserUnreadCounts($supervisorId, 'supervisor');
        $unreadMessagesCount = (int)($supCounts['supervisor_messages'] ?? 0);

        $conversations = \App\Services\ChatService::getSupervisorConversations($supervisorId);

        $broadcasts = [];
        try {
            $broadcasts = \App\Services\BroadcastService::getSupervisorBroadcasts($supervisorId);
        } catch (\Throwable $e) {}

        $classes = \App\Services\ClassService::getSupervisorClasses($supervisorId);

        View::render('supervisor/communication', [
            'title' => 'Communication — GradTrack',
            'user' => $user,
            'unreadMessagesCount' => $unreadMessagesCount,
            'conversations' => $conversations,
            'broadcasts' => $broadcasts,
            'classes' => $classes,
        ]);
    }

    /**
     * Supervisor Hub: Co-Supervisor Management (Mobile & Responsive)
     * Route: GET /supervisor/co-supervisors
     */
    public function supervisorCoSupervisors(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $supervisorId = (int)$user['id'];
        $classes = \App\Services\ClassService::getSupervisorClasses($supervisorId);
        $roleSummary = \App\Services\ClassService::getSupervisorRoleSummary($supervisorId);
        $primaryClassesCount = count(array_filter($classes, static fn($c) => !empty($c['is_primary'])));

        $coSupervisors = Database::fetchAll(
            "SELECT cs.*, u.`name` AS `supervisor_name`, u.`email` AS `supervisor_email`, u.`status` AS `user_status`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_session`, fc.`section`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
             WHERE fc.`primary_supervisor_id` = ? AND cs.`role` = 'co_supervisor'
             ORDER BY fc.`name` ASC, u.`name` ASC",
            [$supervisorId]
        );

        View::render('supervisor/co_supervisors', [
            'title' => 'Co-Supervisor Management — GradTrack',
            'user' => $user,
            'classes' => $classes,
            'primaryClassesCount' => $primaryClassesCount,
            'roleSummary' => $roleSummary,
            'coSupervisors' => $coSupervisors,
        ]);
    }

    /**
     * Supervisor Dedicated My Profile & Verification Page
     * Route: GET /supervisor/profile
     */
    public function supervisorProfile(Request $req): void
    {
        $sessionUser = Auth::user();
        if (!$sessionUser) {
            Response::redirect('/login');
            return;
        }

        $supervisorId = (int)$sessionUser['id'];
        $freshUser = Database::fetchOne(
            "SELECT `id`, `name`, `username`, `email`, `role`, `status`, `created_at`
             FROM `users`
             WHERE `id` = ?",
            [$supervisorId]
        );
        $user = $freshUser ?: $sessionUser;

        $supervisor = Database::fetchOne(
            "SELECT sp.*, d.`name` AS `department_name`, d.`code` AS `department_code`,
                    verifier.`name` AS `verifier_name`
             FROM `supervisor_profiles` sp
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             LEFT JOIN `users` verifier ON sp.`verified_by` = verifier.`id`
             WHERE sp.`user_id` = ?",
            [$supervisorId]
        );

        $roleSummary = \App\Services\ClassService::getSupervisorRoleSummary($supervisorId);
        $classes = \App\Services\ClassService::getSupervisorClasses($supervisorId);

        View::render('supervisor/profile', [
            'title' => 'My Profile & Verification',
            'user' => $user,
            'supervisor' => $supervisor,
            'roleSummary' => $roleSummary,
            'classes' => $classes,
        ]);
    }

    /**
     * Real-time Cross-User Live Status Sync Endpoint.
     * Route: GET /api/live/status
     */
    public function apiLiveStatus(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'error' => 'Unauthenticated'], 401);
            return;
        }

        $userId = (int)$user['id'];
        $role = (string)$user['role'];

        // 1. Fetch user's current live account status
        $liveStatus = Database::fetchColumn("SELECT `status` FROM `users` WHERE `id` = ?", [$userId]);

        // 2. Unread notification count
        $unreadNotifs = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `notifications` WHERE `user_id` = ? AND `read_at` IS NULL",
            [$userId]
        );

        // 3. Unread chat counts
        $unreadChat = \App\Services\ChatService::getUserUnreadCounts($userId, $role);

        // 4. Role-specific live context
        $roleData = [];

        if ($role === 'student') {
            $group = Database::fetchOne(
                "SELECT fg.`id` AS `group_id`, fg.`group_code`, fg.`title`, p.`status` AS `proposal_status`,
                        (fg.`leader_student_id` = ?) AS `is_leader`
                 FROM `group_members` gm
                 JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
                 LEFT JOIN `proposals` p ON p.`group_id` = fg.`id`
                 WHERE gm.`student_id` = ? AND gm.`is_active` = 1
                 LIMIT 1",
                [$userId, $userId]
            );

            if ($group) {
                $groupId = (int)$group['group_id'];
                $thesis = Database::fetchOne(
                    "SELECT `status` FROM `thesis_submissions` WHERE `group_id` = ? ORDER BY `id` DESC LIMIT 1",
                    [$groupId]
                );

                $taskProgress = \App\Services\GroupTaskService::calculateProjectProgress($groupId);

                $roleData = [
                    'has_group' => true,
                    'group_id' => $groupId,
                    'group_code' => $group['group_code'],
                    'is_leader' => (bool)$group['is_leader'],
                    'proposal_status' => $group['proposal_status'] ?? 'pending',
                    'thesis_status' => $thesis['status'] ?? 'not_submitted',
                    'task_progress' => [
                        'completion_percentage' => $taskProgress['completion_percentage'] ?? 0,
                        'completed_tasks' => $taskProgress['completed_tasks'] ?? 0,
                        'total_tasks' => $taskProgress['total_tasks'] ?? 0,
                        'in_progress_tasks' => $taskProgress['in_progress_tasks'] ?? 0,
                    ],
                ];
            } else {
                $roleData = ['has_group' => false];
            }

            // Acknowledge delivery for active student browser session and fetch unread announcements count
            try {
                \App\Services\BroadcastService::markAllBroadcastsDeliveredForStudent($userId);
                $unreadBroadcasts = \App\Services\BroadcastService::getStudentUnreadBroadcastsCount($userId);
                $roleData['unread_broadcasts'] = $unreadBroadcasts;
            } catch (\Throwable $e) {
                $unreadBroadcasts = 0;
            }
        } elseif ($role === 'supervisor') {
            $pendingProposals = (int)Database::fetchColumn(
                "SELECT COUNT(DISTINCT p.`id`) FROM `fyp_groups` fg
                 JOIN `proposals` p ON p.`group_id` = fg.`id`
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fg.`class_id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE (fg.`supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                   AND p.`status` = 'pending_review'",
                [$userId, $userId]
            );

            $pendingThesis = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `thesis_submissions` ts
                 JOIN `fyp_groups` fg ON fg.`id` = ts.`group_id`
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fg.`class_id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE (fg.`supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                   AND ts.`status` = 'pending_review'",
                [$userId, $userId]
            );

            $pendingEnrollments = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `class_enrollments` ce
                 JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE ce.`status` = 'pending' AND (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
                [$userId, $userId]
            );

            $suspendedRows = Database::fetchAll(
                "SELECT DISTINCT u.`id`
                 FROM `class_enrollments` ce
                 JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
                 JOIN `users` u ON ce.`student_id` = u.`id`
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                   AND (u.`status` = 'suspended' OR EXISTS (SELECT 1 FROM `user_suspensions` us WHERE us.`user_id` = u.`id` AND us.`status` = 'active'))",
                [$userId, $userId]
            );
            $suspendedStudentIds = array_map(fn($r) => (int)$r['id'], $suspendedRows);

            $roleData = [
                'pending_proposals' => $pendingProposals,
                'pending_thesis' => $pendingThesis,
                'pending_enrollments' => $pendingEnrollments,
                'suspended_student_ids' => $suspendedStudentIds,
            ];
        } elseif ($role === 'admin') {
            $pendingSupervisors = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` = 'pending_admin_approval'"
            );
            $pendingResets = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'"
            );
            $outboxQueued = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `email_outbox` WHERE `status` = 'queued'"
            );

            $roleData = [
                'pending_supervisors' => $pendingSupervisors,
                'pending_resets' => $pendingResets,
                'outbox_queued' => $outboxQueued,
            ];
        }

        // Bounded queue drain: process 1 pending outbox email during routine polling
        try {
            \App\Services\EmailQueueService::pumpQueue(1, 1);
        } catch (\Throwable $e) {}

        Response::json([
            'success' => true,
            'timestamp' => gmdate('Y-m-d H:i:s') . ' UTC',
            'user' => [
                'id' => $userId,
                'role' => $role,
                'status' => $liveStatus ?: ($user['status'] ?? 'active'),
            ],
            'unread_notifications' => $unreadNotifs,
            'unread_chat' => $unreadChat,
            'unread_broadcasts' => $unreadBroadcasts ?? 0,
            'live_data' => $roleData,
        ]);
    }
}
