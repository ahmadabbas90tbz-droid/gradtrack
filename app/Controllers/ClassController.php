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
use App\Services\InvitationService;
use App\Services\SupervisorManagementService;

class ClassController
{
    /**
     * Enforce supervisor role and active account status.
     */
    private function requireSupervisor(?Request $req = null): void
    {
        if (!Auth::check() || Auth::role() !== 'supervisor' || (Auth::user()['status'] ?? '') !== 'active') {
            if ($req !== null && $req->isAjax()) {
                Response::json([
                    'success' => false,
                    'message' => 'Access restricted to approved supervisors only.'
                ], 401);
            }
            Session::flash('error', 'Access restricted to approved supervisors only.');
            Response::redirect('/login');
        }
    }

    /**
     * Emit consistent HTTP 403/422 JSON for AJAX requests or flash + redirect for browser submissions.
     */
    private function respondClassActionResult(Request $req, bool $success, string $message, string $redirectUrl, int $errorStatus = 422, array $extra = []): void
    {
        if ($req->isAjax()) {
            Response::json(array_merge([
                'success' => $success,
                'message' => $message,
            ], $extra), $success ? 200 : $errorStatus);
        }

        Session::flash($success ? 'success' : 'error', $message);
        Response::redirect($redirectUrl);
    }

    /**
     * Enforce CSRF verification on class mutation endpoints.
     */
    private function verifyClassActionCsrf(Request $req, string $redirectUrl): void
    {
        $token = $req->input('_csrf_token') ?? $req->input('csrf_token');
        if (!Session::verifyCsrfToken(is_string($token) ? $token : null)) {
            $this->respondClassActionResult($req, false, 'Invalid security token.', $redirectUrl, 403);
        }
    }

    /**
     * Enforce that the authenticated supervisor is the authoritative Primary Supervisor of the target class.
     */
    private function requirePrimarySupervisorForClass(Request $req, int $classId, string $errorMessage, string $redirectUrl): int
    {
        $this->requireSupervisor($req);
        $supervisorId = (int)(Auth::id() ?? 0);

        if (!ClassService::isPrimarySupervisorOfClass($supervisorId, $classId)) {
            $this->respondClassActionResult($req, false, $errorMessage, $redirectUrl, 403);
        }

        return $supervisorId;
    }

    /**
     * List all classes owned by the authenticated supervisor.
     */
    public function index(Request $req): void
    {
        $this->requireSupervisor();
        $supervisorId = Auth::id();

        $filters = [
            'status' => $req->query('status', ''),
            'search' => $req->query('search', ''),
        ];

        $classes = ClassService::getSupervisorClasses($supervisorId, $filters);

        View::render('supervisor/classes/index', [
            'classes' => $classes,
            'filters' => $filters,
            'user' => Auth::user(),
        ]);
    }

    /**
     * Show class creation form.
     */
    public function create(Request $req): void
    {
        $this->requireSupervisor();
        $supervisorId = Auth::id();

        $scopes = AdminService::getSupervisorScopes($supervisorId);
        $departments = \App\Services\DepartmentService::getActive();

        View::render('supervisor/classes/create', [
            'scopes' => $scopes,
            'departments' => $departments,
            'user' => Auth::user(),
            'old' => Session::flash('_old_input') ?? [],
        ]);
    }

    /**
     * Store newly created class.
     */
    public function store(Request $req): void
    {
        $this->requireSupervisor();
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token. Please try again.');
            Response::redirect('/supervisor/classes/create');
        }

        $cohortId = (int)$req->input('cohort_id', 0);
        $deptId = (int)$req->input('department_id', 0);

        // Auto-fallback: if cohort_id was not explicitly passed, auto-use the supervisor's authorized scope
        if ($cohortId <= 0) {
            $supervisorScopes = AdminService::getSupervisorScopes($supervisorId);
            if (!empty($supervisorScopes)) {
                $cohortId = (int)$supervisorScopes[0]['cohort_id'];
                if ($deptId <= 0 && !empty($supervisorScopes[0]['department_id'])) {
                    $deptId = (int)$supervisorScopes[0]['department_id'];
                }
            }
        }

        // Auto-fallback: if department_id is still empty, resolve from cohort table
        if ($deptId <= 0 && $cohortId > 0) {
            $cohort = Database::fetchOne("SELECT `department_id` FROM `cohorts` WHERE `id` = ?", [$cohortId]);
            if ($cohort) {
                $deptId = (int)$cohort['department_id'];
            }
        }

        $data = [
            'name' => trim($req->input('name', '')),
            'department_id' => $deptId,
            'cohort_id' => $cohortId,
            'academic_program' => trim($req->input('academic_program', '')),
            'semester' => trim($req->input('semester', '')),
            'academic_session' => trim($req->input('academic_session', '')),
            'section' => trim($req->input('section', 'Morning')),
            'default_duration_weeks' => (int)$req->input('default_duration_weeks', 8),
            'reporting_start_date' => $req->input('reporting_start_date') ?: null,
        ];

        $result = ClassService::createClass($supervisorId, $data);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Session::flashOldInput($req->all());
            if (!empty($result['errors'])) {
                Session::flashErrors($result['errors']);
            }
            Response::redirect('/supervisor/classes/create');
            return;
        }

        Session::flash('success', $result['message']);
        Response::redirect("/supervisor/classes/{$result['class_id']}");
    }

    /**
     * Dedicated Class Dashboard.
     */
    public function show(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $classId = (int)$id;
        $supervisorId = Auth::id();

        $class = ClassService::getClassDetail($classId, $supervisorId);
        if (!$class) {
            Session::flash('error', 'Class not found or access denied.');
            Response::redirect('/supervisor/classes');
        }

        $students = EnrollmentService::getClassEnrolledStudents($classId);
        $groups = GroupService::getSupervisorGroups($supervisorId, $classId);
        $soloStudents = \App\Services\SoloProjectService::getSoloStudentsInClass($classId);
        $invitation = InvitationService::getActiveInvitation($classId, 'student');
        $isPrimarySupervisor = ClassService::isPrimarySupervisorOfClass((int)$supervisorId, $classId);
        $supervisorInvitation = $isPrimarySupervisor ? InvitationService::getActiveInvitation($classId, 'supervisor') : null;
        $classSupervisors = ClassService::getClassSupervisors($classId);
        $primarySupervisorId = (int)$class['primary_supervisor_id'];
        if ($isPrimarySupervisor) {
            foreach ($classSupervisors as &$cs) {
                $cs['permissions'] = \App\Services\CoSupervisorPermissionService::getPermissions(
                    $primarySupervisorId,
                    (int)$cs['supervisor_id'],
                    $classId
                );
            }
            unset($cs);
        }
        $removalHistory = $isPrimarySupervisor
            ? \App\Services\SupervisorTransferService::getCoSupervisorRemovalHistory($classId)
            : [];

        $pendingEnrollments = Database::fetchAll(
            "SELECT ce.`id`, ce.`created_at`, ce.`status`,
                    u.`id` AS `student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no`
             FROM `class_enrollments` ce
             JOIN `users` u ON ce.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE ce.`class_id` = ? AND ce.`status` = 'pending'
             ORDER BY ce.`created_at` DESC",
            [$classId]
        );
        $pendingEnrollmentCount = count($pendingEnrollments);
        $availableSupervisors = $isPrimarySupervisor ? Database::fetchAll(
            "SELECT u.`id`, u.`name`, u.`email`, sp.`staff_code`, d.`name` AS `department_name`
             FROM `users` u
             JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE u.`role` = 'supervisor' AND u.`status` = 'active' AND u.`id` != ?
               AND NOT EXISTS (
                   SELECT 1 FROM `class_supervisors` cs 
                   WHERE cs.`class_id` = ? AND cs.`supervisor_id` = u.`id` AND cs.`status` = 'active'
               )
             ORDER BY u.`name` ASC",
            [$supervisorId, $classId]
        ) : [];

        View::render('supervisor/classes/show', [
            'class' => $class,
            'isPrimarySupervisor' => $isPrimarySupervisor,
            'students' => $students,
            'groups' => $groups,
            'soloStudents' => $soloStudents,
            'invitation' => $invitation,
            'supervisorInvitation' => $supervisorInvitation,
            'classSupervisors' => $classSupervisors,
            'removalHistory' => $removalHistory,
            'availableSupervisors' => $availableSupervisors,
            'pendingEnrollmentCount' => $pendingEnrollmentCount,
            'pendingEnrollments' => $pendingEnrollments,
            'user' => Auth::user(),
        ]);
    }

    /**
     * Edit class form.
     */
    public function edit(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $classId = (int)$id;
        $supervisorId = Auth::id();

        $class = ClassService::getClassDetail($classId, $supervisorId);
        if (!$class) {
            Session::flash('error', 'Class not found or access denied.');
            Response::redirect('/supervisor/classes');
        }

        $scopes = AdminService::getSupervisorScopes($supervisorId);
        $departments = \App\Services\DepartmentService::getActive();

        View::render('supervisor/classes/edit', [
            'class' => $class,
            'scopes' => $scopes,
            'departments' => $departments,
            'user' => Auth::user(),
            'old' => Session::flash('_old_input') ?? [],
        ]);
    }

    /**
     * Update class.
     */
    public function update(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $classId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/classes/{$classId}/edit");
        }

        $data = [
            'name' => trim($req->input('name', '')),
            'department_id' => (int)$req->input('department_id', 0),
            'cohort_id' => (int)$req->input('cohort_id', 0),
            'academic_program' => trim($req->input('academic_program', '')),
            'semester' => trim($req->input('semester', '')),
            'academic_session' => trim($req->input('academic_session', '')),
            'section' => trim($req->input('section', 'Morning')),
            'default_duration_weeks' => (int)$req->input('default_duration_weeks', 8),
            'reporting_start_date' => $req->input('reporting_start_date') ?: null,
            'status' => in_array($req->input('status'), ['active', 'archived']) ? $req->input('status') : 'active',
        ];

        $result = ClassService::updateClass($classId, $supervisorId, $data);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Session::flashOldInput($req->all());
            if (!empty($result['errors'])) {
                Session::flashErrors($result['errors']);
            }
            Response::redirect("/supervisor/classes/{$classId}/edit");
            return;
        }

        Session::flash('success', $result['message']);
        Response::redirect("/supervisor/classes/{$classId}");
    }

    /**
     * Archive class.
     */
    public function archive(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $classId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/classes/{$classId}");
        }

        $result = ClassService::archiveClass($classId, $supervisorId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/supervisor/classes/{$classId}");
    }

    /**
     * Regenerate class invitation link (supports 'student' and 'supervisor' types).
     */
    public function regenerateInvitation(Request $req, string $id): void
    {
        $this->requireSupervisor($req);
        $classId = (int)$id;
        $supervisorId = (int)Auth::id();
        $redirectUrl = "/supervisor/classes/{$classId}";

        $this->verifyClassActionCsrf($req, $redirectUrl);

        $type = in_array($req->input('invitation_type'), ['student', 'supervisor'], true) ? $req->input('invitation_type') : 'student';
        if ($type === 'supervisor') {
            $supervisorId = $this->requirePrimarySupervisorForClass(
                $req,
                $classId,
                'Unauthorized: Only the Primary Supervisor of this class can generate or manage Co-Supervisor invitation links.',
                $redirectUrl
            );
        }

        $days = (int)$req->input('expires_in_days', 0);
        $expiresAt = $days > 0 ? gmdate('Y-m-d H:i:s', time() + ($days * 86400)) : null;

        $result = InvitationService::generateInvitation($classId, $supervisorId, $expiresAt, $type);

        $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
        $this->respondClassActionResult($req, !empty($result['success']), (string)$result['message'], $redirectUrl, $status);
    }

    /**
     * Deactivate class invitation link.
     */
    public function deactivateInvitation(Request $req, string $id): void
    {
        $this->requireSupervisor($req);
        $classId = (int)$id;
        $supervisorId = (int)Auth::id();
        $redirectUrl = "/supervisor/classes/{$classId}";

        $this->verifyClassActionCsrf($req, $redirectUrl);

        $invitationId = (int)$req->input('invitation_id', 0);
        if ($invitationId > 0) {
            $targetInvite = Database::fetchOne(
                "SELECT `class_id`, `invitation_type` FROM `class_invitations` WHERE `id` = ?",
                [$invitationId]
            );
            if ($targetInvite && ($targetInvite['invitation_type'] ?? 'student') === 'supervisor') {
                $supervisorId = $this->requirePrimarySupervisorForClass(
                    $req,
                    (int)$targetInvite['class_id'],
                    'Unauthorized: Only the Primary Supervisor of this class can deactivate Co-Supervisor invitation links.',
                    $redirectUrl
                );
            }
        }

        $result = InvitationService::deactivateInvitation($invitationId, $supervisorId, $classId);

        $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
        $this->respondClassActionResult($req, !empty($result['success']), (string)$result['message'], $redirectUrl, $status);
    }

    /**
     * Remove a co-supervisor from an academic class (Primary supervisor only).
     */
    public function removeCoSupervisor(Request $req, string $id): void
    {
        $classId = (int)$id;
        $redirectUrl = "/supervisor/classes/{$classId}";

        $this->requireSupervisor($req);
        $this->verifyClassActionCsrf($req, $redirectUrl);
        $supervisorId = $this->requirePrimarySupervisorForClass(
            $req,
            $classId,
            'Unauthorized: Only the Primary Supervisor of this class can remove Co-Supervisors.',
            $redirectUrl
        );

        $coSupervisorId = (int)$req->input('co_supervisor_id', 0);
        $reason = trim((string)$req->input('reason', ''));

        if (empty($reason)) {
            $this->respondClassActionResult($req, false, 'A mandatory reason for removal must be provided.', $redirectUrl, 422);
            return;
        }

        $result = ClassService::removeCoSupervisor($classId, $coSupervisorId, $supervisorId, $reason);

        $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
        $this->respondClassActionResult($req, !empty($result['success']), (string)$result['message'], $redirectUrl, $status);
    }

    /**
     * Assign an existing approved supervisor directly as co-supervisor to this class.
     */
    public function assignExistingSupervisor(Request $req, string $id): void
    {
        $classId = (int)$id;
        $redirectUrl = "/supervisor/classes/{$classId}";

        $this->requireSupervisor($req);
        $this->verifyClassActionCsrf($req, $redirectUrl);
        $supervisorId = $this->requirePrimarySupervisorForClass(
            $req,
            $classId,
            'Unauthorized: Only the Primary Supervisor can assign Co-Supervisors to this class.',
            $redirectUrl
        );

        $class = ClassService::getClassDetail($classId, $supervisorId);
        if (!$class) {
            $this->respondClassActionResult($req, false, 'Class not found or access denied.', '/supervisor/classes', 404);
            return;
        }

        $targetSupervisorId = (int)$req->input('supervisor_id', 0);
        if ($targetSupervisorId <= 0) {
            // Optional fallback: look up by email or staff_code
            $searchIdentifier = trim((string)$req->input('supervisor_identifier', ''));
            if (!empty($searchIdentifier)) {
                $foundUser = Database::fetchOne(
                    "SELECT u.`id` FROM `users` u 
                     LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id` 
                     WHERE (u.`email` = ? OR sp.`staff_code` = ?) AND u.`role` = 'supervisor' AND u.`status` = 'active'",
                    [$searchIdentifier, $searchIdentifier]
                );
                if ($foundUser) {
                    $targetSupervisorId = (int)$foundUser['id'];
                }
            }
        }

        if ($targetSupervisorId <= 0) {
            $this->respondClassActionResult($req, false, 'Please select or provide a valid approved supervisor.', $redirectUrl, 422);
            return;
        }

        $result = ClassService::addCoSupervisor($classId, $targetSupervisorId, $supervisorId);

        $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
        $this->respondClassActionResult($req, !empty($result['success']), (string)$result['message'], $redirectUrl, $status);
    }

    /**
     * Primary Supervisor invites a Co-Supervisor to an authorized FYP class via email.
     * Route: POST /supervisor/classes/{id}/co-supervisors/invite
     */
    public function inviteCoSupervisor(Request $req, string $id): void
    {
        $classId = (int)$id;
        $redirectUrl = "/supervisor/classes/{$classId}";

        $this->requireSupervisor($req);
        $this->verifyClassActionCsrf($req, $redirectUrl);
        $primarySupervisorId = $this->requirePrimarySupervisorForClass(
            $req,
            $classId,
            'Unauthorized: Only the designated Primary Supervisor can invite Co-Supervisors to this class.',
            $redirectUrl
        );

        $email = trim((string)$req->input('email', ''));
        $message = trim((string)$req->input('message', ''));

        $result = SupervisorManagementService::inviteCoSupervisor($classId, $email, $primarySupervisorId, $message);

        $status = !empty($result['success']) ? 200 : (str_starts_with((string)($result['message'] ?? ''), 'Unauthorized') ? 403 : 422);
        $this->respondClassActionResult($req, !empty($result['success']), (string)$result['message'], $redirectUrl, $status);
    }

    /**
     * Supervisor approves a pending student enrollment for this class.
     */
    public function approveEnrollment(Request $req, string $classId, string $id): void
    {
        $this->requireSupervisor();
        $classIdInt = (int)$classId;
        $enrollmentId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect($req->input('redirect', "/supervisor/classes/{$classIdInt}"));
        }

        $class = ClassService::getClassDetail($classIdInt, $supervisorId);
        if (!$class) {
            Session::flash('error', 'Class not found or access denied.');
            Response::redirect('/supervisor/classes');
        }

        // Verify Student Management: Add Students Permission for Co-Supervisors
        if (!\App\Services\CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classIdInt, 'can_add_students')) {
            Session::flash('error', 'Unauthorized: You do not have permission to accept student enrollments for this class.');
            Response::redirect($req->input('redirect', "/supervisor/classes/{$classIdInt}"));
            return;
        }

        $result = EnrollmentService::approveEnrollment($enrollmentId, $supervisorId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        $redirect = $req->input('redirect', $req->query('redirect', "/supervisor/classes/{$classIdInt}"));
        Response::redirect($redirect);
    }

    /**
     * Supervisor rejects a pending student enrollment for this class.
     */
    public function rejectEnrollment(Request $req, string $classId, string $id): void
    {
        $this->requireSupervisor();
        $classIdInt = (int)$classId;
        $enrollmentId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect($req->input('redirect', "/supervisor/classes/{$classIdInt}"));
        }

        $class = ClassService::getClassDetail($classIdInt, $supervisorId);
        if (!$class) {
            Session::flash('error', 'Class not found or access denied.');
            Response::redirect('/supervisor/classes');
        }

        // Verify Student Management: Remove Students Permission for Co-Supervisors
        if (!\App\Services\CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classIdInt, 'can_remove_students')) {
            Session::flash('error', 'Unauthorized: You do not have permission to reject or remove student enrollments from this class.');
            Response::redirect($req->input('redirect', "/supervisor/classes/{$classIdInt}"));
            return;
        }

        $reason = trim($req->input('reason', 'Class enrollment rejected by supervisor.'));
        $result = EnrollmentService::rejectEnrollment($enrollmentId, $supervisorId, $reason);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        $redirect = $req->input('redirect', $req->query('redirect', "/supervisor/classes/{$classIdInt}"));
        Response::redirect($redirect);
    }

    /**
     * Primary Supervisor updates individual permissions for a Co-Supervisor on this class.
     * Route: POST /supervisor/classes/{id}/co-supervisors/{co_id}/permissions
     */
    public function updateCoSupervisorPermissions(Request $req, string $classId, string $coSupervisorId): void
    {
        $classIdInt = (int)$classId;
        $coSupervisorIdInt = (int)$coSupervisorId;
        $redirectUrl = "/supervisor/classes/{$classIdInt}";

        $this->requireSupervisor($req);
        $this->verifyClassActionCsrf($req, $redirectUrl);
        $primarySupervisorId = $this->requirePrimarySupervisorForClass(
            $req,
            $classIdInt,
            'Unauthorized: Only the Primary Supervisor of this class can configure Co-Supervisor permissions.',
            $redirectUrl
        );

        try {
            $post = $req->post();
            $submitted = is_array($post['permissions'] ?? null)
                ? $post['permissions']
                : (!empty($req->json()['permissions']) && is_array($req->json()['permissions']) ? $req->json()['permissions'] : $post);
            \App\Services\CoSupervisorPermissionService::setPermissions(
                $primarySupervisorId,
                $coSupervisorIdInt,
                $classIdInt,
                $submitted
            );
            $this->respondClassActionResult($req, true, 'Co-Supervisor permissions updated successfully.', $redirectUrl, 200);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $status = str_starts_with($msg, 'Unauthorized') ? 403 : 422;
            $this->respondClassActionResult($req, false, $msg, $redirectUrl, $status);
        }
    }
}

