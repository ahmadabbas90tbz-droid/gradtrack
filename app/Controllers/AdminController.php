<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AdminService;
use App\Services\ClassService;
use App\Services\EnrollmentService;
use App\Services\GroupService;
use App\Services\PasswordRecoveryService;
use App\Services\SupervisorManagementService;

class AdminController
{
    /**
     * Enforce administrator role and active account status.
     */
    private function requireAdmin(): void
    {
        if (!Auth::check() || !Auth::isAdmin() || (Auth::user()['status'] ?? '') !== 'active') {
            Session::flash('error', 'Access restricted to active administrators only.');
            Response::redirect('/login');
        }
    }

    /**
     * Admin Institutional Dashboard Overview (Phase 6 Upgrade).
     */
    public function dashboard(Request $req): void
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

        $metrics = \App\Services\AnalyticsService::getAdminDashboardMetrics($filters);
        $chartData = \App\Services\AnalyticsService::getAdminChartData($filters);
        $adminSummaryMetrics = AdminService::getDashboardMetrics();
        $recentPendingSupervisors = AdminService::getSupervisors(['status' => 'pending_admin_approval']);
        $pendingResetsCount = 0;
        try {
            $pendingResetsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'");
        } catch (\Throwable $e) {
            $pendingResetsCount = 0;
        }

        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");
        $cohorts = Database::fetchAll("SELECT `id`, `label`, `academic_year` FROM `cohorts` WHERE `is_active` = 1 ORDER BY `label` ASC");
        $supervisors = Database::fetchAll("SELECT u.`id`, u.`name` FROM `users` u WHERE u.`role` = 'supervisor' AND u.`status` = 'active' ORDER BY u.`name` ASC");
        $sessions = Database::fetchAll("SELECT DISTINCT `academic_session` FROM `fyp_classes` WHERE `academic_session` IS NOT NULL ORDER BY `academic_session` DESC");
        $classes = Database::fetchAll("SELECT `id`, `name`, `class_code` FROM `fyp_classes` ORDER BY `name` ASC");

        View::render('admin/dashboard', [
            'metrics' => $metrics,
            'chartData' => $chartData,
            'adminSummaryMetrics' => $adminSummaryMetrics,
            'pendingResetsCount' => $pendingResetsCount,
            'filters' => $filters,
            'departments' => $departments,
            'cohorts' => $cohorts,
            'supervisors' => $supervisors,
            'sessions' => $sessions,
            'classes' => $classes,
            'recentPendingSupervisors' => array_slice($recentPendingSupervisors, 0, 8),
            'adminUser' => Auth::user(),
            'title' => 'Admin Institutional Dashboard',
        ]);
    }

    /**
     * Student roster and approval list with filters.
     */
    public function students(Request $req): void
    {
        $rawStatus = $req->query('status');
        $status = ($rawStatus === null) ? 'active' : (trim((string)$rawStatus) === '' ? 'all' : trim((string)$rawStatus));

        $filters = [
            'status' => $status,
            'department_id' => trim((string)$req->query('department_id', '')),
            'cohort_id' => trim((string)$req->query('cohort_id', '')),
            'search' => trim((string)$req->query('search', '')),
        ];

        $students = AdminService::getStudents($filters);
        $statusCounts = AdminService::getStudentStatusCounts();
        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");
        $cohorts = Database::fetchAll("SELECT `id`, `label`, `academic_year` FROM `cohorts` WHERE `is_active` = 1 ORDER BY `label` ASC");

        View::render('admin/students', [
            'students' => $students,
            'departments' => $departments,
            'cohorts' => $cohorts,
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * View detailed student verification profile.
     */
    public function studentDetail(Request $req, string $id): void
    {
        $studentId = (int)$id;
        $student = AdminService::getStudentDetail($studentId);

        if (!$student) {
            Session::flash('error', 'Student record not found.');
            Response::redirect('/admin/students');
        }

        $deletionImpact = ($student['status'] === 'suspended') ? AdminService::getStudentDeletionImpact($studentId) : null;

        View::render('admin/student_detail', [
            'student' => $student,
            'deletionImpact' => $deletionImpact,
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * Permanently delete a suspended student account.
     */
    public function deleteStudent(Request $req, string $id): void
    {
        $studentId = (int)$id;
        $adminId = Auth::id();
        $confirmation = $req->input('confirmation', '');

        $result = AdminService::deleteStudentPermanently($studentId, $adminId, $confirmation);

        if ($req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
            Response::redirect('/admin/students');
        } else {
            Session::flash('error', $result['message']);
            Response::redirect("/admin/students/{$studentId}");
        }
    }

    /**
     * Approve student registration.
     */
    public function approveStudent(Request $req, string $id): void
    {
        $studentId = (int)$id;
        $adminId = Auth::id();
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $result = AdminService::approveStudent($studentId, $adminId);

        if ($isAjax) {
            Response::json([
                'success' => $result['success'],
                'message' => $result['message'],
                'id' => $studentId,
                'status' => 'active',
            ], $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', "/admin/students/{$studentId}"));
    }

    /**
     * Reject student registration with mandatory written reason.
     */
    public function rejectStudent(Request $req, string $id): void
    {
        $studentId = (int)$id;
        $adminId = Auth::id();
        $reason = $req->input('reason', '');
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $result = AdminService::rejectStudent($studentId, $adminId, $reason);

        if ($isAjax) {
            Response::json([
                'success' => $result['success'],
                'message' => $result['message'],
                'id' => $studentId,
                'status' => 'rejected',
            ], $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', "/admin/students/{$studentId}"));
    }

    /**
     * Toggle student status (Suspend or Activate).
     */
    public function toggleStudentStatus(Request $req, string $id): void
    {
        $studentId = (int)$id;
        $adminId = Auth::id();
        $targetStatus = $req->input('target_status', 'active');
        $reason = $req->input('reason', '');
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $result = AdminService::toggleStudentStatus($studentId, $adminId, $targetStatus, $reason);

        if ($isAjax) {
            Response::json([
                'success' => $result['success'],
                'message' => $result['message'],
                'id' => $studentId,
                'status' => $targetStatus,
            ], $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', "/admin/students/{$studentId}"));
    }

    /**
     * Supervisor roster and verification list with filters.
     */
    public function supervisors(Request $req): void
    {
        $rawStatus = $req->query('status');
        $status = ($rawStatus === null) ? 'active' : (trim((string)$rawStatus) === '' ? 'all' : trim((string)$rawStatus));

        $filters = [
            'status' => $status,
            'department_id' => trim((string)$req->query('department_id', '')),
            'search' => trim((string)$req->query('search', '')),
        ];

        $supervisors = AdminService::getSupervisors($filters);
        $statusCounts = AdminService::getSupervisorStatusCounts();
        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");

        View::render('admin/supervisors', [
            'supervisors' => $supervisors,
            'departments' => $departments,
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * View detailed supervisor verification profile.
     */
    public function supervisorDetail(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $supervisor = AdminService::getSupervisorDetail($supervisorId);

        if (!$supervisor) {
            Session::flash('error', 'Supervisor record not found.');
            Response::redirect('/admin/supervisors');
        }

        $allCohorts = Database::fetchAll(
            "SELECT c.`id`, c.`label`, c.`academic_year`, d.`name` AS `department_name` 
             FROM `cohorts` c 
             JOIN `departments` d ON c.`department_id` = d.`id` 
             WHERE c.`is_active` = 1 
             ORDER BY c.`academic_year` DESC, c.`label` ASC"
        );

        $studentFilters = [
            'class_id' => $req->query('class_id', ''),
            'department_id' => $req->query('department_id', ''),
            'enrollment_status' => $req->query('enrollment_status', ''),
            'account_status' => $req->query('account_status', ''),
            'search' => $req->query('search', ''),
            'page' => $req->query('page', 1),
        ];

        $linkedStudents = \App\Services\SuspensionService::getAdminSupervisorLinkedStudents($supervisorId, $studentFilters);
        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");

        $deletionImpact = ($supervisor['status'] === 'suspended') ? AdminService::getSupervisorDeletionImpact($supervisorId) : null;

        // Supervisor Class Transfer, Academic Data Preservation & Offboarding data
        $academicSummary = \App\Services\SupervisorTransferService::getSupervisorAcademicSummary($supervisorId);
        $transferHistory = \App\Services\SupervisorTransferService::getTransferHistory($supervisorId);
        $offboardingHistory = \App\Services\SupervisorTransferService::getOffboardingHistory($supervisorId);
        $coSupervisorRemovalHistory = \App\Services\SupervisorTransferService::getCoSupervisorRemovalHistory(null, $supervisorId);
        $eligibleSupervisors = Database::fetchAll(
            "SELECT u.`id`, u.`name`, u.`email`, sp.`staff_code`, d.`name` AS `department_name`, d.`code` AS `department_code`
             FROM `users` u
             JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE u.`role` = 'supervisor' AND u.`status` = 'active' AND u.`id` != ?
             ORDER BY u.`name` ASC",
            [$supervisorId]
        );

        View::render('admin/supervisor_detail', [
            'supervisor' => $supervisor,
            'allCohorts' => $allCohorts,
            'linkedStudents' => $linkedStudents,
            'studentFilters' => $studentFilters,
            'departments' => $departments,
            'deletionImpact' => $deletionImpact,
            'academicSummary' => $academicSummary,
            'transferHistory' => $transferHistory,
            'offboardingHistory' => $offboardingHistory,
            'coSupervisorRemovalHistory' => $coSupervisorRemovalHistory,
            'eligibleSupervisors' => $eligibleSupervisors,
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * Transfer an academic class to a replacement supervisor.
     */
    public function transferClass(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id() ?? 0;
        $classId = (int)$req->input('class_id', 0);
        $newSupervisorId = (int)$req->input('new_supervisor_id', 0);
        $reason = (string)$req->input('transfer_reason', '');
        $effectiveDate = (string)$req->input('effective_date', date('Y-m-d'));
        $notes = (string)$req->input('transfer_notes', '');

        if ($classId <= 0 || $newSupervisorId <= 0) {
            Session::flash('error', 'Please select both the class to transfer and an eligible replacement supervisor.');
            Response::redirect("/admin/supervisors/{$supervisorId}");
        }

        $result = \App\Services\SupervisorTransferService::transferClass(
            $classId,
            $newSupervisorId,
            $adminId,
            $reason,
            $effectiveDate,
            $notes
        );

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/admin/supervisors/{$supervisorId}");
    }

    /**
     * Offboard a supervisor who is permanently leaving the university.
     */
    public function offboardSupervisor(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id() ?? 0;
        $reason = (string)$req->input('offboard_reason', '');
        $notes = (string)$req->input('offboard_notes', '');

        $result = \App\Services\SupervisorTransferService::offboardSupervisor(
            $supervisorId,
            $adminId,
            $reason,
            $notes
        );

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/admin/supervisors/{$supervisorId}");
    }

    /**
     * Remove co-supervisor assignment on another class for a departing supervisor.
     */
    public function removeCoSupervisorAssignment(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id() ?? 0;
        $classId = (int)$req->input('class_id', 0);
        $reason = trim((string)$req->input('reason', ''));

        if (empty($reason)) {
            Session::flash('error', 'A mandatory reason for removal must be provided.');
            Response::redirect("/admin/supervisors/{$supervisorId}");
            return;
        }

        $result = \App\Services\SupervisorTransferService::removeCoSupervisorAssignment(
            $classId,
            $supervisorId,
            $adminId,
            'admin',
            $reason
        );

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/admin/supervisors/{$supervisorId}");
    }

    /**
     * Permanently delete a suspended supervisor account.
     */
    public function deleteSupervisor(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id();
        $confirmation = $req->input('confirmation', '');

        $result = AdminService::deleteSupervisorPermanently($supervisorId, $adminId, $confirmation);

        if ($req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
            Response::redirect('/admin/supervisors');
        } else {
            Session::flash('error', $result['message']);
            Response::redirect("/admin/supervisors/{$supervisorId}");
        }
    }

    /**
     * Approve supervisor registration.
     */
    public function approveSupervisor(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id();
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $result = AdminService::approveSupervisor($supervisorId, $adminId);

        if ($isAjax) {
            Response::json([
                'success' => $result['success'],
                'message' => $result['message'],
                'id' => $supervisorId,
                'status' => 'active',
            ], $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', "/admin/supervisors/{$supervisorId}"));
    }

    /**
     * Reject supervisor registration with mandatory written reason.
     */
    public function rejectSupervisor(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id();
        $reason = $req->input('reason', '');
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $result = AdminService::rejectSupervisor($supervisorId, $adminId, $reason);

        if ($isAjax) {
            Response::json([
                'success' => $result['success'],
                'message' => $result['message'],
                'id' => $supervisorId,
                'status' => 'rejected',
            ], $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', "/admin/supervisors/{$supervisorId}"));
    }

    /**
     * Toggle supervisor status (Suspend or Activate).
     */
    public function toggleSupervisorStatus(Request $req, string $id): void
    {
        $supervisorId = (int)$id;
        $adminId = Auth::id();
        $targetStatus = $req->input('target_status', 'active');
        $reason = $req->input('reason', '');
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $result = AdminService::toggleSupervisorStatus($supervisorId, $adminId, $targetStatus, $reason);

        if ($isAjax) {
            Response::json([
                'success' => $result['success'],
                'message' => $result['message'],
                'id' => $supervisorId,
                'status' => $targetStatus,
            ], $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', "/admin/supervisors/{$supervisorId}"));
    }

    /**
     * Admin view institution-wide classes.
     */
    public function classes(Request $req): void
    {
        $filters = [
            'department_id' => $req->query('department_id', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'status' => $req->query('status', ''),
            'search' => $req->query('search', ''),
        ];

        $classes = ClassService::getAdminClasses($filters);
        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");
        $cohorts = Database::fetchAll("SELECT `id`, `label` FROM `cohorts` WHERE `is_active` = 1 ORDER BY `label` ASC");

        View::render('admin/classes', [
            'classes' => $classes,
            'departments' => $departments,
            'cohorts' => $cohorts,
            'filters' => $filters,
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * Admin view class enrollment requests queue.
     */
    public function enrollments(Request $req): void
    {
        $filters = [
            'status' => $req->query('status', 'pending'),
            'class_id' => $req->query('class_id', ''),
            'department_id' => $req->query('department_id', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'search' => $req->query('search', ''),
        ];

        $enrollments = EnrollmentService::getEnrollments($filters);
        $classes = Database::fetchAll("SELECT `id`, `name`, `class_code` AS `code`, `class_code` FROM `fyp_classes` ORDER BY `name` ASC");
        $departments = Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC");
        $cohorts = Database::fetchAll("SELECT `id`, `label` FROM `cohorts` WHERE `is_active` = 1 ORDER BY `label` ASC");

        View::render('admin/enrollments', [
            'enrollments' => $enrollments,
            'classes' => $classes,
            'departments' => $departments,
            'cohorts' => $cohorts,
            'filters' => $filters,
            'adminUser' => Auth::user(),
        ]);
    }

    /**
     * Approve a class enrollment request.
     */
    public function approveEnrollment(Request $req, string $id): void
    {
        $enrollmentId = (int)$id;
        $adminId = Auth::id();
        $note = $req->input('note', '');

        $result = EnrollmentService::approveEnrollment($enrollmentId, $adminId, $note);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', '/admin/enrollments'));
    }

    /**
     * Reject a class enrollment request.
     */
    public function rejectEnrollment(Request $req, string $id): void
    {
        $enrollmentId = (int)$id;
        $adminId = Auth::id();
        $reason = $req->input('reason', '');

        $result = EnrollmentService::rejectEnrollment($enrollmentId, $adminId, $reason);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect($req->query('redirect', '/admin/enrollments'));
    }

    /**
     * Admin view FYP Group membership change requests (Deprecated: handled by authorized Supervisors).
     */
    public function groupChanges(Request $req): void
    {
        $this->requireAdmin();
        Session::flash('info', 'Group change approval requests are now handled directly by the respective authorized Supervisor.');
        Response::redirect('/admin/dashboard');
    }

    /**
     * Admin review (approve or reject) a group member change request (Deprecated: handled by authorized Supervisors).
     */
    public function reviewGroupChange(Request $req, string $id): void
    {
        $this->requireAdmin();
        Session::flash('error', 'Admin review for group changes has been deprecated. Group changes are handled by the authorized Supervisor.');
        Response::redirect('/admin/dashboard');
    }

    /**
     * Assign academic cohort scope to supervisor.
     */
    public function assignScope(Request $req, string $id): void
    {
        $supId = (int)$id;
        $cohortId = (int)$req->input('cohort_id');
        $adminId = Auth::id() ?? 1;

        $result = AdminService::assignSupervisorScope($supId, $cohortId, $adminId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/admin/supervisors/{$supId}");
    }

    /**
     * Revoke academic cohort scope from supervisor.
     */
    public function revokeScope(Request $req, string $id, string $cohort_id): void
    {
        $supId = (int)$id;
        $cId = (int)$cohort_id;
        $adminId = Auth::id() ?? 1;

        $result = AdminService::revokeSupervisorScope($supId, $cId, $adminId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/admin/supervisors/{$supId}");
    }

    /**
     * Display Admin Password Reset Requests dashboard.
     */
    public function passwordResetRequests(Request $req): void
    {
        $filters = [
            'status' => $req->query('status', ''),
            'role' => $req->query('role', ''),
            'search' => $req->query('search', ''),
        ];

        $requests = PasswordRecoveryService::getAdminResetRequests($filters);
        $stats = PasswordRecoveryService::getAdminResetRequestStats();

        View::render('admin/password_resets', [
            'title' => 'Password Reset Requests',
            'requests' => $requests,
            'stats' => $stats,
            'filters' => $filters,
        ]);
    }

    /**
     * Approve an admin-assisted password reset request.
     */
    public function approvePasswordReset(Request $req, string $id): void
    {
        $requestId = (int)$id;
        $adminId = (int)(Auth::id() ?? 1);

        $result = PasswordRecoveryService::approveAdminResetRequest($requestId, $adminId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/admin/password-resets');
    }

    /**
     * Reject an admin-assisted password reset request.
     */
    public function rejectPasswordReset(Request $req, string $id): void
    {
        $requestId = (int)$id;
        $adminId = (int)(Auth::id() ?? 1);
        $reason = trim((string)$req->input('rejection_reason', ''));

        if ($reason === '') {
            Session::flash('error', 'A rejection reason is required to notify the user.');
            Response::redirect('/admin/password-resets');
            return;
        }

        $result = PasswordRecoveryService::rejectAdminResetRequest($requestId, $adminId, $reason);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/admin/password-resets');
    }

    /**
     * Admin creates a faculty supervisor account directly.
     */
    public function createSupervisor(Request $req): void
    {
        $adminId = (int)(Auth::id() ?? 1);
        $result = SupervisorManagementService::createSupervisorByAdmin($req->input(), $adminId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/admin/supervisors');
    }

    /**
     * Admin Mobile & Responsive Hub: User Management
     * Route: GET /admin/users
     */
    public function usersHub(Request $req): void
    {
        $studentCounts = ['total' => 0, 'active' => 0, 'pending' => 0, 'suspended' => 0];
        $supervisorCounts = ['total' => 0, 'active' => 0, 'pending' => 0, 'suspended' => 0];
        $pendingResets = 0;
        $totalResets = 0;

        try {
            $studentRows = Database::fetchAll("SELECT `status`, COUNT(*) as cnt FROM `users` WHERE `role` = 'student' GROUP BY `status`");
            foreach ($studentRows as $row) {
                $c = (int)$row['cnt'];
                $studentCounts['total'] += $c;
                if ($row['status'] === 'active') $studentCounts['active'] = $c;
                elseif ($row['status'] === 'pending_admin_approval') $studentCounts['pending'] = $c;
                elseif ($row['status'] === 'suspended') $studentCounts['suspended'] = $c;
            }
        } catch (\Throwable $e) {}

        try {
            $supRows = Database::fetchAll("SELECT `status`, COUNT(*) as cnt FROM `users` WHERE `role` = 'supervisor' GROUP BY `status`");
            foreach ($supRows as $row) {
                $c = (int)$row['cnt'];
                $supervisorCounts['total'] += $c;
                if ($row['status'] === 'active') $supervisorCounts['active'] = $c;
                elseif ($row['status'] === 'pending_admin_approval') $supervisorCounts['pending'] = $c;
                elseif ($row['status'] === 'suspended') $supervisorCounts['suspended'] = $c;
            }
        } catch (\Throwable $e) {}

        try {
            $pendingResets = (int)Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'");
            $totalResets = (int)Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests`");
        } catch (\Throwable $e) {}

        View::render('admin/users', [
            'title' => 'User Management Hub — GradTrack',
            'adminUser' => Auth::user(),
            'studentCounts' => $studentCounts,
            'supervisorCounts' => $supervisorCounts,
            'pendingResets' => $pendingResets,
            'totalResets' => $totalResets,
        ]);
    }

    /**
     * Admin Mobile & Responsive Hub: Academic Operations
     * Route: GET /admin/academics
     */
    public function academicsHub(Request $req): void
    {
        $classCounts = ['total' => 0, 'active' => 0, 'archived' => 0];
        $enrollmentCounts = ['total' => 0, 'pending' => 0, 'enrolled' => 0];
        $pendingGroupChanges = 0;
        $totalBroadcasts = 0;

        try {
            $classRows = Database::fetchAll("SELECT `status`, COUNT(*) as cnt FROM `fyp_classes` GROUP BY `status`");
            foreach ($classRows as $row) {
                $c = (int)$row['cnt'];
                $classCounts['total'] += $c;
                if (($row['status'] ?? '') === 'active') $classCounts['active'] = $c;
                else $classCounts['archived'] = $c;
            }
        } catch (\Throwable $e) {}

        try {
            $enrRows = Database::fetchAll("SELECT `status`, COUNT(*) as cnt FROM `class_enrollments` GROUP BY `status`");
            foreach ($enrRows as $row) {
                $c = (int)$row['cnt'];
                $enrollmentCounts['total'] += $c;
                if ($row['status'] === 'pending') $enrollmentCounts['pending'] = $c;
                elseif (in_array($row['status'], ['approved', 'enrolled'], true)) $enrollmentCounts['enrolled'] = $c;
            }
        } catch (\Throwable $e) {}

        try {
            $pMember = (int)Database::fetchColumn("SELECT COUNT(*) FROM `group_member_change_requests` WHERE `status` = 'pending'");
            $pRename = (int)Database::fetchColumn("SELECT COUNT(*) FROM `group_rename_requests` WHERE `status` = 'pending'");
            $pendingGroupChanges = $pMember + $pRename;
        } catch (\Throwable $e) {}

        try {
            $totalBroadcasts = (int)Database::fetchColumn("SELECT COUNT(*) FROM `supervisor_broadcasts`");
        } catch (\Throwable $e) {}

        View::render('admin/academics', [
            'title' => 'Academic Operations Hub — GradTrack',
            'adminUser' => Auth::user(),
            'classCounts' => $classCounts,
            'enrollmentCounts' => $enrollmentCounts,
            'pendingGroupChanges' => $pendingGroupChanges,
            'totalBroadcasts' => $totalBroadcasts,
        ]);
    }

    /**
     * Admin Mobile & Responsive Hub: Central Approvals
     * Route: GET /admin/approvals
     */
    public function approvalsHub(Request $req): void
    {
        $pendingSkills = 0;
        $pendingRecs = 0;
        $pendingSupervisors = 0;
        $pendingEnrollments = 0;
        $pendingResets = 0;
        $pendingGroupChanges = 0;

        try {
            $pendingSkills = (int)Database::fetchColumn("SELECT COUNT(*) FROM `custom_skill_requests` WHERE `status` = 'pending'");
        } catch (\Throwable $e) {}

        try {
            $pendingRecs = (int)Database::fetchColumn("SELECT COUNT(*) FROM `skill_recommendations` WHERE `status` = 'pending'");
        } catch (\Throwable $e) {}

        try {
            $pendingSupervisors = (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` = 'pending_admin_approval'");
        } catch (\Throwable $e) {}

        try {
            $pendingEnrollments = (int)Database::fetchColumn("SELECT COUNT(*) FROM `class_enrollments` WHERE `status` = 'pending'");
        } catch (\Throwable $e) {}

        try {
            $pendingResets = (int)Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'");
        } catch (\Throwable $e) {}

        try {
            $pMember = (int)Database::fetchColumn("SELECT COUNT(*) FROM `group_member_change_requests` WHERE `status` = 'pending'");
            $pRename = (int)Database::fetchColumn("SELECT COUNT(*) FROM `group_rename_requests` WHERE `status` = 'pending'");
            $pendingGroupChanges = $pMember + $pRename;
        } catch (\Throwable $e) {}

        $totalPendingApprovals = $pendingSkills + $pendingRecs + $pendingSupervisors + $pendingEnrollments + $pendingResets;

        View::render('admin/approvals', [
            'title' => 'Approvals & Verification Hub — GradTrack',
            'adminUser' => Auth::user(),
            'pendingSkills' => $pendingSkills,
            'pendingRecs' => $pendingRecs,
            'pendingSupervisors' => $pendingSupervisors,
            'pendingEnrollments' => $pendingEnrollments,
            'pendingResets' => $pendingResets,
            'totalPendingApprovals' => $totalPendingApprovals,
        ]);
    }
}

