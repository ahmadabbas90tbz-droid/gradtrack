<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ClassService;
use App\Services\SuspensionService;

class SupervisorStudentController
{
    /**
     * Enforce active supervisor authentication and per-class Primary Supervisor ownership for Co-Supervisor management.
     */
    private function requirePrimaryClassOwner(Request $req, int $classId, string $redirectUrl, string $unauthorizedMsg): int
    {
        if (!Auth::check() || Auth::role() !== 'supervisor' || (Auth::user()['status'] ?? '') !== 'active') {
            if ($req->isAjax()) {
                Response::json(['success' => false, 'message' => 'Access restricted to approved supervisors only.'], 401);
            }
            Session::flash('error', 'Access restricted to approved supervisors only.');
            Response::redirect('/login');
        }

        $csrfToken = $req->input('_csrf_token') ?? $req->input('csrf_token');
        if (!Session::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            if ($req->isAjax()) {
                Response::json(['success' => false, 'message' => 'Invalid security token.'], 403);
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect($redirectUrl);
        }

        $supervisorId = (int)(Auth::id() ?? 0);
        if (!ClassService::isPrimarySupervisorOfClass($supervisorId, $classId)) {
            if ($req->isAjax()) {
                Response::json(['success' => false, 'message' => $unauthorizedMsg], 403);
            }
            Session::flash('error', $unauthorizedMsg);
            Response::redirect($redirectUrl);
        }

        return $supervisorId;
    }
    /**
     * Supervisor Students Management Dashboard.
     * Route: GET /supervisor/students
     */
    public function index(Request $req): void
    {
        $supervisorId = Auth::id();

        $statusParam = $req->query('status');
        $status = ($statusParam === null || $statusParam === '') ? 'all' : (string)$statusParam;

        $filters = [
            'status' => $status,
            'class_id' => $req->query('class_id', ''),
            'group_id' => $req->query('group_id', ''),
            'search' => $req->query('search', ''),
            'page' => max(1, (int)$req->query('page', 1)),
            'per_page' => 20,
        ];

        // 1. KPI Statistics
        $stats = SuspensionService::getSupervisorStudentsStats($supervisorId);

        // 2. Paginated Student Roster
        $students = SuspensionService::getSupervisorStudents($supervisorId, $filters);

        // 3. Dropdown filter options (Classes & Groups belonging to this supervisor)
        $classes = Database::fetchAll(
            "SELECT DISTINCT fc.`id`, fc.`name`, fc.`class_code`
             FROM `fyp_classes` fc
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))
             ORDER BY fc.`name` ASC",
            [$supervisorId, $supervisorId]
        );

        $groups = Database::fetchAll(
            "SELECT DISTINCT fg.`id`, COALESCE(fg.`title`, fg.`group_code`) AS `name`, fg.`group_code`, fc.`class_code`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE (fc.`primary_supervisor_id` = ? OR fg.`supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))
               AND fg.`status` != 'archived'
             ORDER BY `name` ASC",
            [$supervisorId, $supervisorId, $supervisorId]
        );

        // 4. Secondary Supervisors across this supervisor's classes
        $secondarySupervisors = SuspensionService::getSecondarySupervisorsForPrimary($supervisorId);

        View::render('supervisor/students/index', [
            'stats' => $stats,
            'students' => $students,
            'classes' => $classes,
            'groups' => $groups,
            'secondarySupervisors' => $secondarySupervisors,
            'filters' => $filters,
            'title' => 'Supervisor Students Management',
        ]);
    }

    /**
     * View detailed student profile, technical skills, and suspension info.
     * Route: GET /supervisor/students/{id}
     */
    public function show(Request $req, string $id): void
    {
        $supervisorId = Auth::id();
        $studentId = (int)$id;

        $student = SuspensionService::getStudentDetailsForSupervisor($studentId, $supervisorId);

        $acceptHeader = (string)$req->header('Accept', '');
        $isJson = ($req->query('format') === 'json' || str_contains($acceptHeader, 'application/json'));

        if (!$student) {
            if ($isJson) {
                Response::json(['success' => false, 'message' => 'Student record not found or outside your authorized academic scope.'], 404);
                return;
            }
            Session::flash('error', 'Student record not found or outside your authorized academic scope.');
            Response::redirect('/supervisor/students');
            return;
        }

        $classId = (int)($student['class_id'] ?? 0);
        $primarySupId = (int)($student['primary_supervisor_id'] ?? 0);
        $isPrimary = ($primarySupId === (int)$supervisorId);

        // Enforce Co-Supervisor profile viewing permission
        if (!$isPrimary && !\App\Services\CoSupervisorPermissionService::isPermissionGranted((int)$supervisorId, $classId, 'can_view_student_profiles')) {
            if ($isJson) {
                Response::json(['success' => false, 'message' => 'Student profile viewing has been restricted by the Primary Supervisor for this class.'], 403);
                return;
            }
            Session::flash('error', 'Student profile viewing has been restricted by the Primary Supervisor for this class.');
            Response::redirect('/supervisor/students');
            return;
        }

        $canViewSkills = $isPrimary || \App\Services\CoSupervisorPermissionService::isPermissionGranted((int)$supervisorId, $classId, 'can_view_student_skills');

        if ($isJson) {
            Response::json(['success' => true, 'student' => $student, 'can_view_skills' => $canViewSkills]);
            return;
        }

        View::render('supervisor/students/show', [
            'student' => $student,
            'title' => 'Student Details: ' . $student['name'],
            'isPrimary' => $isPrimary,
            'canViewSkills' => $canViewSkills,
            'categories' => \App\Services\SkillService::getCategories(),
        ]);
    }

        /**
     * Suspend a student under this supervisor's authorized classes.
     * Route: POST /supervisor/students/{id}/suspend
     */
    public function suspend(Request $req, string $id): void
    {
        $supervisorId = Auth::id();
        $studentId = (int)$id;
        $reason = $req->input('reason', 'Suspended by Primary Supervisor');

        $result = SuspensionService::suspendStudentBySupervisor($studentId, $supervisorId, $reason);

        if ($req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', '/supervisor/students'));
    }

    /**
     * Reactivate a student under this supervisor's authorized classes.
     * Route: POST /supervisor/students/{id}/reactivate
     */
    public function reactivate(Request $req, string $id): void
    {
        $supervisorId = Auth::id();
        $studentId = (int)$id;
        $reason = $req->input('reason', 'Reactivated by Primary Supervisor');

        $result = SuspensionService::reactivateStudentBySupervisor($studentId, $supervisorId, $reason);

        if ($req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', '/supervisor/students'));
    }

    /**
     * Permanently delete an authorized suspended student.
     * Route: POST /supervisor/students/{id}/delete
     */
    public function deleteStudent(Request $req, string $id): void
    {
        $supervisorId = Auth::id();
        $studentId = (int)$id;
        $confirmation = (string)$req->input('confirmation', '');

        $result = SuspensionService::deleteStudentBySupervisor($studentId, $supervisorId, $confirmation);

        if ($req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', '/supervisor/students'));
    }

    /**
     * Permanently delete an authorized suspended Co-Supervisor.
     * Route: POST /supervisor/classes/{classId}/supervisors/{supervisorId}/delete
     */
    public function deleteSecondarySupervisor(Request $req, string $classId, string $supervisorId): void
    {
        $cId = (int)$classId;
        $targetSupId = (int)$supervisorId;
        $redirect = $req->query('redirect', "/supervisor/classes/{$cId}");
        $primarySupervisorId = $this->requirePrimaryClassOwner(
            $req,
            $cId,
            $redirect,
            'You do not have permission to manage this account. Class access denied.'
        );
        $confirmation = (string)$req->input('confirmation', '');

        $result = SuspensionService::deleteSecondarySupervisorByPrimary($cId, $targetSupId, $primarySupervisorId, $confirmation);

        if ($req->isAjax()) {
            $status = !empty($result['success']) ? 200 : (str_contains((string)($result['message'] ?? ''), 'permission') || str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
            Response::json($result, $status);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($redirect);
    }

    /**
     * Primary Supervisor suspends a Secondary Supervisor's class-level access.
     * Route: POST /supervisor/classes/{classId}/supervisors/{supervisorId}/suspend
     */
    public function suspendSecondarySupervisor(Request $req, string $classId, string $supervisorId): void
    {
        $cId = (int)$classId;
        $targetSupId = (int)$supervisorId;
        $redirect = $req->query('redirect', "/supervisor/classes/{$cId}");
        $primarySupervisorId = $this->requirePrimaryClassOwner(
            $req,
            $cId,
            $redirect,
            'Unauthorized: Only the Primary Supervisor of this class can suspend secondary supervisor access.'
        );
        $reason = (string)$req->input('reason', '');

        $result = SuspensionService::suspendSecondarySupervisor($cId, $targetSupId, $primarySupervisorId, $reason);

        if ($req->isAjax()) {
            $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
            Response::json($result, $status);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($redirect);
    }

    /**
     * Primary Supervisor reactivates a Secondary Supervisor's class-level access.
     * Route: POST /supervisor/classes/{classId}/supervisors/{supervisorId}/reactivate
     */
    public function reactivateSecondarySupervisor(Request $req, string $classId, string $supervisorId): void
    {
        $cId = (int)$classId;
        $targetSupId = (int)$supervisorId;
        $redirect = $req->query('redirect', "/supervisor/classes/{$cId}");
        $primarySupervisorId = $this->requirePrimaryClassOwner(
            $req,
            $cId,
            $redirect,
            'Unauthorized: Only the Primary Supervisor of this class can restore access.'
        );

        $result = SuspensionService::reactivateSecondarySupervisor($cId, $targetSupId, $primarySupervisorId);

        if ($req->isAjax()) {
            $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
            Response::json($result, $status);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($redirect);
    }
}
