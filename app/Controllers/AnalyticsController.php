<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AnalyticsService;

class AnalyticsController
{
    /**
     * Dedicated Admin Institutional Analytics page.
     */
    public function adminAnalytics(Request $req): void
    {
        $filters = [
            'department_id' => $req->query('department_id', ''),
            'academic_session' => $req->query('academic_session', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'semester' => $req->query('semester', ''),
            'class_id' => $req->query('class_id', ''),
            'supervisor_id' => $req->query('supervisor_id', ''),
            'date_from' => $req->query('date_from', ''),
            'date_to' => $req->query('date_to', ''),
        ];

        $activeTab = strtolower(trim((string)$req->query('tab', 'students')));
        if (!in_array($activeTab, ['students', 'supervisors', 'projects', 'tasks'], true)) {
            $activeTab = 'students';
        }

        $metrics = AnalyticsService::getAdminDashboardMetrics($filters);
        $chartData = AnalyticsService::getAdminChartData($filters);
        $deptBreakdown = AnalyticsService::getAdminDepartmentBreakdown($filters);
        $supDeptBreakdown = AnalyticsService::getAdminSupervisorBreakdown($filters);
        $classBreakdown = AnalyticsService::getAdminClassBreakdown($filters);

        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");
        $cohorts = Database::fetchAll("SELECT `id`, `label`, `academic_year` FROM `cohorts` WHERE `is_active` = 1 ORDER BY `label` ASC");
        $supervisors = Database::fetchAll("SELECT u.`id`, u.`name` FROM `users` u WHERE u.`role` = 'supervisor' AND u.`status` = 'active' ORDER BY u.`name` ASC");
        $sessions = Database::fetchAll("SELECT DISTINCT `academic_session` FROM `fyp_classes` WHERE `academic_session` IS NOT NULL ORDER BY `academic_session` DESC");

        View::render('admin/analytics', [
            'metrics' => $metrics,
            'chartData' => $chartData,
            'deptBreakdown' => $deptBreakdown,
            'supDeptBreakdown' => $supDeptBreakdown,
            'classBreakdown' => $classBreakdown,
            'activeTab' => $activeTab,
            'filters' => $filters,
            'departments' => $departments,
            'cohorts' => $cohorts,
            'supervisors' => $supervisors,
            'sessions' => $sessions,
            'title' => 'Full Analytics',
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * Dedicated Supervisor Analytics page (with Overview, Projects, Students, Tasks tabs
     * and authorized Class / Session filters).
     */
    public function supervisorAnalytics(Request $req): void
    {
        $supervisorId = (int)Auth::id();
        $activeTab = strtolower(trim((string)$req->query('tab', 'overview')));
        if (!in_array($activeTab, ['overview', 'projects', 'students', 'tasks'], true)) {
            $activeTab = 'overview';
        }

        // Authorized classes & sessions strictly scoped to this supervisor
        $authorizedClasses = \App\Services\ClassService::getSupervisorClasses($supervisorId);
        $authorizedClassIds = array_map(static fn($c) => (int)($c['id'] ?? $c['class_id'] ?? 0), $authorizedClasses);
        $sessions = [];
        foreach ($authorizedClasses as $c) {
            $sess = trim((string)($c['academic_session'] ?? ''));
            if ($sess !== '' && !in_array($sess, $sessions, true)) {
                $sessions[] = $sess;
            }
        }
        rsort($sessions);

        $classIdFilter = (int)$req->query('class_id', 0);
        if ($classIdFilter > 0 && !in_array($classIdFilter, $authorizedClassIds, true)) {
            $classIdFilter = 0; // Block unauthorized class ID tampering
        }
        $sessionFilter = trim((string)$req->query('academic_session', ''));
        if ($sessionFilter !== '' && !in_array($sessionFilter, $sessions, true)) {
            $sessionFilter = '';
        }

        $filters = [
            'class_id' => $classIdFilter > 0 ? $classIdFilter : '',
            'academic_session' => $sessionFilter,
        ];

        $metrics = AnalyticsService::getSupervisorDashboardMetrics($supervisorId, $filters);
        $chartData = AnalyticsService::getSupervisorChartData($supervisorId);
        $classOverview = AnalyticsService::getSupervisorClassOverview($supervisorId);
        $groupOverview = AnalyticsService::getSupervisorGroupOverview($supervisorId);
        $soloProjects = [];
        try {
            $soloProjects = \App\Services\SoloProjectService::getSupervisorSoloProjects($supervisorId);
        } catch (\Throwable $e) {}

        // Apply authorized Class/Session scope consistently to class/project summaries
        if ($classIdFilter > 0 || $sessionFilter !== '') {
            $classOverview = array_values(array_filter($classOverview, static function ($cls) use ($classIdFilter, $sessionFilter) {
                $cid = (int)($cls['class_id'] ?? $cls['id'] ?? 0);
                $csess = trim((string)($cls['academic_session'] ?? ''));
                if ($classIdFilter > 0 && $cid !== $classIdFilter) return false;
                if ($sessionFilter !== '' && $csess !== $sessionFilter) return false;
                return true;
            }));
            $allowedClassIdsFiltered = array_map(static fn($cls) => (int)($cls['class_id'] ?? $cls['id'] ?? 0), $classOverview);
            $groupOverview = array_values(array_filter($groupOverview, static function ($grp) use ($allowedClassIdsFiltered) {
                return in_array((int)($grp['class_id'] ?? 0), $allowedClassIdsFiltered, true);
            }));
            $soloProjects = array_values(array_filter($soloProjects, static function ($sp) use ($allowedClassIdsFiltered) {
                return in_array((int)($sp['class_id'] ?? 0), $allowedClassIdsFiltered, true);
            }));
        }

        // Compute accurate per-project proposal status counts (no version subtraction!)
        $propStatusCounts = [
            'pending_review' => 0,
            'not_submitted'  => 0,
            'approved'       => 0,
            'rejected'       => 0,
        ];
        foreach ($groupOverview as $g) {
            $st = strtolower((string)($g['proposal_status'] ?? 'not_submitted'));
            if ($st === 'pending_review') $propStatusCounts['pending_review']++;
            elseif ($st === 'approved') $propStatusCounts['approved']++;
            elseif ($st === 'rejected') $propStatusCounts['rejected']++;
            else $propStatusCounts['not_submitted']++;
        }
        foreach ($soloProjects as $sp) {
            $st = strtolower((string)($sp['proposal_status'] ?? 'not_submitted'));
            if ($st === 'pending_review') $propStatusCounts['pending_review']++;
            elseif ($st === 'approved') $propStatusCounts['approved']++;
            elseif ($st === 'rejected') $propStatusCounts['rejected']++;
            else $propStatusCounts['not_submitted']++;
        }

        View::render('supervisor/analytics', [
            'metrics' => $metrics,
            'chartData' => $chartData,
            'classOverview' => $classOverview,
            'groupOverview' => $groupOverview,
            'soloProjects' => $soloProjects,
            'authorizedClasses' => $authorizedClasses,
            'sessions' => $sessions,
            'filters' => $filters,
            'activeTab' => $activeTab,
            'propStatusCounts' => $propStatusCounts,
            'title' => 'My Analytics',
            'user' => Auth::user(),
        ]);
    }

    /**
     * Dedicated Student Progress & Milestone Timeline page.
     */
    public function studentProgress(Request $req): void
    {
        $studentId = Auth::id();
        $dashData = AnalyticsService::getStudentDashboardData($studentId);

        View::render('student/progress', [
            'profile' => $dashData['profile'],
            'kpis' => $dashData['kpis'],
            'weeklyProgress' => $dashData['weekly_progress'],
            'upcomingDeadlines' => $dashData['upcoming_deadlines'],
            'recentFeedback' => $dashData['recent_feedback'],
            'milestones' => $dashData['milestones'],
            'leaderProposal' => $dashData['leader_proposal'],
            'title' => 'My FYP Progress & Milestones',
            'user' => Auth::user(),
        ]);
    }

    /**
     * JSON API Endpoint for Admin Charts dynamic refresh.
     */
    public function adminAnalyticsApi(Request $req): void
    {
        $filters = [
            'department_id' => $req->query('department_id', ''),
            'academic_session' => $req->query('academic_session', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'class_id' => $req->query('class_id', ''),
            'supervisor_id' => $req->query('supervisor_id', ''),
            'date_from' => $req->query('date_from', ''),
            'date_to' => $req->query('date_to', ''),
        ];

        $chartData = AnalyticsService::getAdminChartData($filters);
        $metrics = AnalyticsService::getAdminDashboardMetrics($filters);
        $deptBreakdown = AnalyticsService::getAdminDepartmentBreakdown($filters);
        $supDeptBreakdown = AnalyticsService::getAdminSupervisorBreakdown($filters);
        $classBreakdown = AnalyticsService::getAdminClassBreakdown($filters);

        Response::json([
            'status' => 'success',
            'metrics' => $metrics,
            'chartData' => $chartData,
            'deptBreakdown' => $deptBreakdown,
            'supDeptBreakdown' => $supDeptBreakdown,
            'classBreakdown' => $classBreakdown,
            'updatedAt' => date('c'),
        ]);
    }

    /**
     * JSON API Endpoint for Supervisor Charts dynamic refresh.
     */
    public function supervisorAnalyticsApi(Request $req): void
    {
        $supervisorId = Auth::id();
        $chartData = AnalyticsService::getSupervisorChartData($supervisorId);
        $metrics = AnalyticsService::getSupervisorDashboardMetrics($supervisorId);

        Response::json([
            'status' => 'success',
            'metrics' => $metrics,
            'chartData' => $chartData,
        ]);
    }
}
