<?php

namespace App\Services;

use App\Core\Database;

class ClassService
{
    /**
     * Generate a unique, professional class code (e.g., CS-2023-M-7B2F).
     */
    public static function generateClassCode(string $deptCode, string $cohortYear, string $section): string
    {
        $deptClean = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($deptCode));
        $yearClean = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($cohortYear));
        if (strlen($yearClean) > 4) {
            $yearClean = substr($yearClean, 0, 4);
        }
        $secClean = strtoupper(substr(trim($section), 0, 1));
        if (empty($secClean)) {
            $secClean = 'A';
        }

        $prefix = "{$deptClean}-{$yearClean}-{$secClean}";

        for ($i = 0; $i < 10; $i++) {
            $suffix = strtoupper(bin2hex(random_bytes(2)));
            $code = "{$prefix}-{$suffix}";
            $existing = Database::fetchOne("SELECT `id` FROM `fyp_classes` WHERE `class_code` = ?", [$code]);
            if (!$existing) {
                return $code;
            }
        }

        return "{$prefix}-" . strtoupper(uniqid());
    }

    /**
     * Create a new FYP academic class.
     * Enforces that the supervisor is authorized by Admin for the given cohort.
     */
    public static function createClass(int $supervisorId, array $data): array
    {
        $name = trim($data['name'] ?? '');
        $cohortId = (int)($data['cohort_id'] ?? 0);
        $academicProgram = trim($data['academic_program'] ?? '');
        $semester = trim($data['semester'] ?? '');
        $academicSession = trim($data['academic_session'] ?? '');
        $section = trim($data['section'] ?? 'Morning');

        $errors = [];

        if (empty($name) || strlen($name) > 150) {
            $errors['name'] = 'Class Name is required and must not exceed 150 characters.';
        }

        if ($cohortId <= 0) {
            $errors['cohort_id'] = 'Please select a valid academic batch / cohort.';
        }

        if (empty($academicProgram) || strlen($academicProgram) > 100) {
            $errors['academic_program'] = 'Academic Program is required (e.g., BS Computer Science).';
        }

        if (empty($semester) || strlen($semester) > 50) {
            $errors['semester'] = 'Semester is required (e.g., 7th Semester).';
        }

        if (empty($academicSession) || strlen($academicSession) > 50) {
            $errors['academic_session'] = 'Academic Session is required (e.g., 2023-2027 or Fall 2026).';
        }

        if (empty($section) || strlen($section) > 50) {
            $errors['section'] = 'Section is required (e.g., Morning, Evening, Section A).';
        }

        if (!empty($errors)) {
            return ['success' => false, 'message' => reset($errors), 'errors' => $errors];
        }

        // Validate cohort and get department_id
        $cohort = Database::fetchOne(
            "SELECT c.`id`, c.`department_id`, c.`label`, c.`academic_year`, d.`code` AS `dept_code`
             FROM `cohorts` c
             JOIN `departments` d ON c.`department_id` = d.`id`
             WHERE c.`id` = ? AND c.`is_active` = 1",
            [$cohortId]
        );

        if (!$cohort) {
            $msg = 'Selected cohort does not exist or is inactive.';
            return ['success' => false, 'message' => $msg, 'errors' => ['cohort_id' => $msg]];
        }

        $departmentId = (int)$cohort['department_id'];

        // Enforce Admin-Authorized Academic Scope
        // A supervisor can only create classes within cohorts granted by Admin in supervisor_cohorts
        $hasScope = Database::fetchOne(
            "SELECT 1 FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?",
            [$supervisorId, $cohortId]
        );

        if (!$hasScope) {
            $msg = 'You are not authorized by the Admin to manage classes for this cohort. Please contact the FYP Coordinator to grant academic scope.';
            return [
                'success' => false,
                'message' => $msg,
                'errors' => ['cohort_id' => $msg]
            ];
        }

        // Check for duplicate class identity in the same department and academic session
        $duplicate = Database::fetchOne(
            "SELECT `id` FROM `fyp_classes` 
             WHERE `department_id` = ? AND `academic_session` = ? AND `section` = ? AND `name` = ?",
            [$departmentId, $academicSession, $section, $name]
        );

        if ($duplicate) {
            $msg = "A class named '{$name}' already exists for section '{$section}' in academic session '{$academicSession}'.";
            return [
                'success' => false,
                'message' => $msg,
                'errors' => ['name' => $msg]
            ];
        }

        $classCode = self::generateClassCode($cohort['dept_code'], $cohort['academic_year'], $section);

        $defaultDurationWeeks = !empty($data['default_duration_weeks']) ? max(1, (int)$data['default_duration_weeks']) : 8;
        $reportingStartDate = !empty($data['reporting_start_date']) ? $data['reporting_start_date'] : null;

        Database::beginTransaction();

        try {
            Database::execute(
                "INSERT INTO `fyp_classes` 
                 (`class_code`, `name`, `department_id`, `cohort_id`, `academic_program`, `semester`, `academic_session`, `section`, `default_duration_weeks`, `reporting_start_date`, `primary_supervisor_id`, `status`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
                [
                    $classCode,
                    $name,
                    $departmentId,
                    $cohortId,
                    $academicProgram,
                    $semester,
                    $academicSession,
                    $section,
                    $defaultDurationWeeks,
                    $reportingStartDate,
                    $supervisorId
                ]
            );

            $classId = (int)Database::lastInsertId();

            // Link supervisor as primary in class_supervisors
            Database::execute(
                "INSERT INTO `class_supervisors` (`class_id`, `supervisor_id`, `role`, `added_by`, `created_at`)
                 VALUES (?, ?, 'primary', ?, UTC_TIMESTAMP())",
                [$classId, $supervisorId, $supervisorId]
            );

            // Automatically generate the initial active student invitation token for this class
            $invitationResult = InvitationService::generateInvitation($classId, $supervisorId, null, 'student');

            // Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_CREATED', 'fyp_classes', ?, ?, ?)",
                [
                    $supervisorId,
                    $classId,
                    json_encode([
                        'class_code' => $classCode,
                        'name' => $name,
                        'department_id' => $departmentId,
                        'cohort_id' => $cohortId,
                        'section' => $section,
                        'academic_session' => $academicSession
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'class_id' => $classId,
                'class_code' => $classCode,
                'invitation_token' => $invitationResult['token'] ?? null,
                'message' => "Class '{$name}' created successfully with code {$classCode}."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Class Error] " . $e->getMessage());
            return ['success' => false, 'errors' => ['general' => 'Failed to create academic class: ' . $e->getMessage()]];
        }
    }

    /**
     * Get classes belonging to a supervisor (as primary or co-supervisor).
     */
    public static function getSupervisorClasses(int $supervisorId, array $filters = []): array
    {
        $sql = "
            SELECT 
                fc.*,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                COALESCE(cs.`role`, 'primary') AS `user_class_role`,
                cs.`status` AS `user_assignment_status`,
                u_prim.`name` AS `primary_supervisor_name`,
                u_prim.`email` AS `primary_supervisor_email`,
                (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'approved') AS `enrolled_students_count`,
                (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'pending') AS `pending_enrollments_count`,
                (SELECT COUNT(*) FROM `fyp_groups` fg WHERE fg.`class_id` = fc.`id`) AS `groups_count`,
                (SELECT ci.`token` FROM `class_invitations` ci WHERE ci.`class_id` = fc.`id` AND ci.`invitation_type` = 'student' AND ci.`is_active` = 1 ORDER BY ci.`created_at` DESC LIMIT 1) AS `active_invitation_token`,
                (SELECT ci.`token` FROM `class_invitations` ci WHERE ci.`class_id` = fc.`id` AND ci.`invitation_type` = 'supervisor' AND ci.`is_active` = 1 ORDER BY ci.`created_at` DESC LIMIT 1) AS `active_supervisor_invitation_token`
            FROM `fyp_classes` fc
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
            LEFT JOIN `users` u_prim ON fc.`primary_supervisor_id` = u_prim.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
        ";

        $params = [$supervisorId, $supervisorId];

        if (!empty($filters['status']) && in_array($filters['status'], ['active', 'archived'], true)) {
            $sql .= " AND fc.`status` = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['cohort_id'])) {
            $sql .= " AND fc.`cohort_id` = ?";
            $params[] = (int)$filters['cohort_id'];
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $sql .= " AND (fc.`name` LIKE ? OR fc.`class_code` LIKE ? OR fc.`academic_program` LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= " ORDER BY fc.`created_at` DESC";

        $classes = Database::fetchAll($sql, $params);

        // PART 2: Attach active assigned Co-Supervisors and role context for each class
        foreach ($classes as &$cls) {
            $cid = (int)$cls['id'];
            $cls['is_primary'] = ((int)$cls['primary_supervisor_id'] === $supervisorId);
            $cls['co_supervisors'] = Database::fetchAll(
                "SELECT cs.`supervisor_id`, u.`name`, u.`email`, cs.`role`, cs.`status`, cs.`created_at`, sp.`staff_code`
                 FROM `class_supervisors` cs
                 JOIN `users` u ON cs.`supervisor_id` = u.`id`
                 LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE cs.`class_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` IN ('active', 'suspended')
                   AND cs.`supervisor_id` != ?
                 ORDER BY u.`name` ASC",
                [$cid, (int)($cls['primary_supervisor_id'] ?? 0)]
            );
        }
        unset($cls);

        return $classes;
    }

    /**
     * Get detailed class record.
     * Enforces object-level authorization: Supervisor can view their own class (primary or co-supervisor), Admin can view any.
     */
    public static function getClassDetail(int $classId, ?int $supervisorId = null): ?array
    {
        $sql = "
            SELECT 
                fc.*,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                u.`name` AS `supervisor_name`, u.`email` AS `supervisor_email`,
                sp.`staff_code` AS `supervisor_staff_code`,
                (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'approved') AS `enrolled_students_count`,
                (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'pending') AS `pending_enrollments_count`,
                (SELECT COUNT(*) FROM `fyp_groups` fg WHERE fg.`class_id` = fc.`id`) AS `groups_count`,
                (SELECT ci.`token` FROM `class_invitations` ci WHERE ci.`class_id` = fc.`id` AND ci.`invitation_type` = 'student' AND ci.`is_active` = 1 ORDER BY ci.`created_at` DESC LIMIT 1) AS `active_invitation_token`,
                (SELECT ci.`token` FROM `class_invitations` ci WHERE ci.`class_id` = fc.`id` AND ci.`invitation_type` = 'supervisor' AND ci.`is_active` = 1 ORDER BY ci.`created_at` DESC LIMIT 1) AS `active_supervisor_invitation_token`
            FROM `fyp_classes` fc
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
            JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
            LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            WHERE fc.`id` = ?
        ";

        $params = [$classId];

        if ($supervisorId !== null) {
            $sql .= " AND (fc.`primary_supervisor_id` = ? OR EXISTS (SELECT 1 FROM `class_supervisors` cs WHERE cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'))";
            $params[] = $supervisorId;
            $params[] = $supervisorId;
        }

        return Database::fetchOne($sql, $params);
    }

    /**
     * Update class metadata.
     */
    public static function updateClass(int $classId, int $supervisorId, array $data): array
    {
        $class = self::getClassDetail($classId, $supervisorId);
        if (!$class) {
            return ['success' => false, 'message' => 'Class not found or access denied.'];
        }

        $name = trim($data['name'] ?? '');
        $academicProgram = trim($data['academic_program'] ?? '');
        $semester = trim($data['semester'] ?? '');
        $academicSession = trim($data['academic_session'] ?? '');
        $section = trim($data['section'] ?? '');

        if (empty($name) || empty($academicProgram) || empty($semester) || empty($academicSession) || empty($section)) {
            return ['success' => false, 'message' => 'All class fields are required.'];
        }

        // Check duplicate identity if name/session/section changed
        $duplicate = Database::fetchOne(
            "SELECT `id` FROM `fyp_classes` 
             WHERE `department_id` = ? AND `academic_session` = ? AND `section` = ? AND `name` = ? AND `id` != ?",
            [$class['department_id'], $academicSession, $section, $name, $classId]
        );

        if ($duplicate) {
            return ['success' => false, 'message' => 'Another class already exists with this name, session, and section.'];
        }

        $defaultDurationWeeks = !empty($data['default_duration_weeks']) ? max(1, (int)$data['default_duration_weeks']) : 8;
        $reportingStartDate = !empty($data['reporting_start_date']) ? $data['reporting_start_date'] : null;

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `fyp_classes` 
                 SET `name` = ?, `academic_program` = ?, `semester` = ?, `academic_session` = ?, `section` = ?,
                     `default_duration_weeks` = ?, `reporting_start_date` = ?
                 WHERE `id` = ?",
                [$name, $academicProgram, $semester, $academicSession, $section, $defaultDurationWeeks, $reportingStartDate, $classId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_UPDATED', 'fyp_classes', ?, ?, ?)",
                [
                    $supervisorId,
                    $classId,
                    json_encode(['name' => $name, 'academic_program' => $academicProgram, 'semester' => $semester]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => 'Class details updated successfully.'];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Class Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update class details.'];
        }
    }

    /**
     * Archive an academic class (preserves historical groups, tasks, and proposals).
     */
    public static function archiveClass(int $classId, int $supervisorId): array
    {
        $class = self::getClassDetail($classId, $supervisorId);
        if (!$class) {
            return ['success' => false, 'message' => 'Class not found or access denied.'];
        }

        Database::beginTransaction();

        try {
            Database::execute("UPDATE `fyp_classes` SET `status` = 'archived' WHERE `id` = ?", [$classId]);

            // Deactivate active invitations
            Database::execute(
                "UPDATE `class_invitations` SET `is_active` = 0, `revoked_at` = UTC_TIMESTAMP() WHERE `class_id` = ? AND `is_active` = 1",
                [$classId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_ARCHIVED', 'fyp_classes', ?, '{\"status\":\"archived\"}', ?)",
                [$supervisorId, $classId, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']
            );

            Database::commit();

            return ['success' => true, 'message' => "Class '{$class['name']}' has been archived successfully."];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Class Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to archive class.'];
        }
    }

    /**
     * Institution-wide class list for Admin.
     */
    public static function getAdminClasses(array $filters = []): array
    {
        $sql = "
            SELECT 
                fc.*,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                u.`name` AS `supervisor_name`, u.`email` AS `supervisor_email`,
                (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'approved') AS `enrolled_students_count`,
                (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'pending') AS `pending_enrollments_count`,
                (SELECT COUNT(*) FROM `fyp_groups` fg WHERE fg.`class_id` = fc.`id`) AS `groups_count`
            FROM `fyp_classes` fc
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
            JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
            WHERE 1=1
        ";

        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], ['active', 'archived'], true)) {
            $sql .= " AND fc.`status` = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['department_id'])) {
            $sql .= " AND fc.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }

        if (!empty($filters['cohort_id'])) {
            $sql .= " AND fc.`cohort_id` = ?";
            $params[] = (int)$filters['cohort_id'];
        }

        if (!empty($filters['supervisor_id'])) {
            $sql .= " AND fc.`primary_supervisor_id` = ?";
            $params[] = (int)$filters['supervisor_id'];
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $sql .= " AND (fc.`name` LIKE ? OR fc.`class_code` LIKE ? OR u.`name` LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= " ORDER BY fc.`created_at` DESC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Check if a user is the authoritative active Primary Supervisor of a given class.
     */
    public static function isPrimarySupervisorOfClass(int $supervisorId, int $classId): bool
    {
        if ($supervisorId <= 0 || $classId <= 0) {
            return false;
        }

        $row = Database::fetchOne(
            "SELECT fc.`id`
             FROM `fyp_classes` fc
             JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
             WHERE fc.`id` = ? AND fc.`primary_supervisor_id` = ? AND u.`role` = 'supervisor' AND u.`status` = 'active'",
            [$classId, $supervisorId]
        );
        return !empty($row);
    }

    /**
     * Resolve a supervisor's effective role in a specific class ('primary', 'co_supervisor', or null).
     */
    public static function getSupervisorClassRole(int $supervisorId, int $classId): ?string
    {
        if (self::isPrimarySupervisorOfClass($supervisorId, $classId)) {
            return 'primary';
        }

        if ($supervisorId <= 0 || $classId <= 0) {
            return null;
        }

        $coRow = Database::fetchOne(
            "SELECT cs.`id`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ? AND cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor'
               AND cs.`status` = 'active' AND u.`role` = 'supervisor' AND u.`status` = 'active'",
            [$classId, $supervisorId]
        );

        return !empty($coRow) ? 'co_supervisor' : null;
    }

    /**
     * Summarize a supervisor's class-based ownership vs co-supervision roles across classes.
     */
    public static function getSupervisorRoleSummary(int $supervisorId): array
    {
        if ($supervisorId <= 0) {
            return [
                'primary_count' => 0,
                'co_supervisor_count' => 0,
                'label' => 'Faculty Supervisor',
                'is_primary_only' => false,
                'is_co_supervisor_only' => false,
                'is_mixed' => false,
            ];
        }

        $primaryCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ?",
            [$supervisorId]
        );

        $coSupervisorCount = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT cs.`class_id`)
             FROM `class_supervisors` cs
             JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
             WHERE cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
               AND fc.`primary_supervisor_id` != ?",
            [$supervisorId, $supervisorId]
        );

        if ($primaryCount > 0 && $coSupervisorCount > 0) {
            $label = 'Primary & Co-Supervisor';
        } elseif ($primaryCount > 0) {
            $label = 'Primary Supervisor';
        } elseif ($coSupervisorCount > 0) {
            $label = 'Co-Supervisor';
        } else {
            $label = 'Faculty Supervisor';
        }

        return [
            'primary_count' => $primaryCount,
            'co_supervisor_count' => $coSupervisorCount,
            'label' => $label,
            'is_primary_only' => ($primaryCount > 0 && $coSupervisorCount === 0),
            'is_co_supervisor_only' => ($primaryCount === 0 && $coSupervisorCount > 0),
            'is_mixed' => ($primaryCount > 0 && $coSupervisorCount > 0),
        ];
    }

    /**
     * Check if a user is an authorized supervisor for a given class (primary or active co-supervisor).
     */
    public static function isSupervisorOfClass(int $classId, int $supervisorId): bool
    {
        $row = Database::fetchOne(
            "SELECT fc.`id` 
             FROM `fyp_classes` fc 
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE fc.`id` = ? AND (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$supervisorId, $classId, $supervisorId]
        );
        return !empty($row);
    }

    /**
     * Get all supervisors associated with a class (primary and co-supervisors).
     */
    public static function getClassSupervisors(int $classId): array
    {
        return Database::fetchAll(
            "SELECT cs.*, u.`name`, u.`email`, u.`status` AS `user_status`, sp.`staff_code`, d.`name` AS `department_name`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE cs.`class_id` = ?
             ORDER BY FIELD(cs.`role`, 'primary', 'co_supervisor'), cs.`created_at` ASC",
            [$classId]
        );
    }

    /**
     * Add or assign a co-supervisor to an academic class.
     */
    public static function addCoSupervisor(int $classId, int $supervisorId, ?int $addedBy = null, bool $viaInvitation = false): array
    {
        $class = Database::fetchOne("SELECT `id`, `name`, `status`, `cohort_id`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ?", [$classId]);
        if (!$class) {
            return ['success' => false, 'message' => 'Class not found.'];
        }
        if ($class['status'] !== 'active') {
            return ['success' => false, 'message' => 'Cannot add co-supervisors to an archived class.'];
        }

        // Enforce actor authorization: only the class Primary Supervisor or an active Admin may assign Co-Supervisors
        $actorId = (int)($addedBy ?? 0);
        if ($actorId <= 0) {
            return ['success' => false, 'message' => 'Unauthorized: Only the Primary Supervisor of this class or an Administrator can assign Co-Supervisors.'];
        }
        $isAuthorizedActor = self::isPrimarySupervisorOfClass($actorId, $classId);
        if (!$isAuthorizedActor) {
            $adminActor = Database::fetchOne(
                "SELECT `id` FROM `users` WHERE `id` = ? AND `role` = 'admin' AND `status` = 'active'",
                [$actorId]
            );
            $isAuthorizedActor = !empty($adminActor);
        }
        if (!$isAuthorizedActor) {
            return ['success' => false, 'message' => 'Unauthorized: Only the Primary Supervisor of this class can assign Co-Supervisors.'];
        }

        if ((int)$class['primary_supervisor_id'] === $supervisorId) {
            return ['success' => false, 'message' => 'This supervisor is the primary supervisor of this class.'];
        }

        $supervisor = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$supervisorId]);
        if (!$supervisor || $supervisor['role'] !== 'supervisor' || $supervisor['status'] !== 'active') {
            return ['success' => false, 'message' => 'Only approved active supervisors can be assigned as a co-supervisor.'];
        }

        // Check if already assigned
        $existing = Database::fetchOne(
            "SELECT `id`, `role`, `status` FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ?",
            [$classId, $supervisorId]
        );

        if ($existing) {
            if ($existing['status'] === 'active') {
                return [
                    'success' => false,
                    'already_associated' => true,
                    'message' => "Supervisor {$supervisor['name']} is already an active Co-Supervisor of this class."
                ];
            }
            if ($existing['status'] === 'suspended') {
                return [
                    'success' => false,
                    'message' => $viaInvitation
                        ? 'Your Co-Supervisor access for this class is currently suspended. Please contact the Primary Supervisor.'
                        : "Supervisor {$supervisor['name']} has had their class access suspended. Please reactivate them from the supervisors table."
                ];
            }
            if ($viaInvitation && $existing['status'] === 'revoked') {
                return [
                    'success' => false,
                    'message' => 'Your previous Co-Supervisor assignment for this class was revoked. Please contact the Primary Supervisor.'
                ];
            }
        }

        Database::beginTransaction();
        try {
            if ($existing) {
                // Reactivate / activate pending or revoked assignment when directly triggered by Primary Supervisor/Admin
                Database::execute(
                    "UPDATE `class_supervisors` 
                     SET `status` = 'active', `role` = 'co_supervisor', `added_by` = COALESCE(?, `added_by`),
                         `suspended_by` = NULL, `suspended_at` = NULL, `suspension_reason` = NULL,
                         `revoked_by` = NULL, `revoked_at` = NULL, `revocation_reason` = NULL, `updated_at` = UTC_TIMESTAMP() 
                     WHERE `id` = ?",
                    [$actorId, (int)$existing['id']]
                );
            } else {
                Database::execute(
                    "INSERT INTO `class_supervisors` (`class_id`, `supervisor_id`, `role`, `status`, `added_by`, `created_at`)
                     VALUES (?, ?, 'co_supervisor', 'active', ?, UTC_TIMESTAMP())",
                    [$classId, $supervisorId, $addedBy]
                );
            }

            // Ensure cohort scope exists for this supervisor so they can view cohort if required
            $hasCohort = Database::fetchOne(
                "SELECT 1 FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?",
                [$supervisorId, (int)$class['cohort_id']]
            );
            if (!$hasCohort) {
                Database::execute(
                    "INSERT INTO `supervisor_cohorts` (`supervisor_id`, `cohort_id`, `granted_by`, `created_at`)
                     VALUES (?, ?, ?, UTC_TIMESTAMP())",
                    [$supervisorId, (int)$class['cohort_id'], $addedBy]
                );
            }

            // Send notification to the newly assigned supervisor
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'co_supervisor_assigned', 'Assigned as Co-Supervisor', ?)",
                [$supervisorId, "You have been assigned as Co-Supervisor for '{$class['name']}'."]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CO_SUPERVISOR_ASSIGNED', 'fyp_classes', ?, ?, ?)",
                [
                    $addedBy ?? $supervisorId,
                    $classId,
                    json_encode(['class_id' => $classId, 'supervisor_id' => $supervisorId, 'role' => 'co_supervisor']),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Successfully associated {$supervisor['name']} as Co-Supervisor with '{$class['name']}'."
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Co-Supervisor Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to associate with class: ' . $e->getMessage()];
        }
    }

    /**
    /**
     * Remove / revoke a co-supervisor from an academic class.
     * Delegates to unified SupervisorTransferService::removeCoSupervisorAssignment.
     *
     * @param int $classId
     * @param int $supervisorId
     * @param int $removedBy
     * @param string $reason
     * @return array
     */
    public static function removeCoSupervisor(int $classId, int $supervisorId, int $removedBy, string $reason = ''): array
    {
        return SupervisorTransferService::removeCoSupervisorAssignment(
            $classId,
            $supervisorId,
            $removedBy,
            'primary_supervisor',
            $reason
        );
    }
}
