<?php

namespace App\Services;

use App\Core\Database;

class EnrollmentService
{
    /**
     * Submit class enrollment request for an already registered and approved student.
     */
    public static function requestEnrollmentByInvitation(string $token, int $studentId, ?string $requestNote = null): array
    {
        $invitation = InvitationService::getInvitationByToken($token);
        if (!$invitation || empty($invitation['is_valid'])) {
            $reason = $invitation['invalid_reason'] ?? 'Invalid or non-existent invitation link.';
            return ['success' => false, 'message' => $reason];
        }

        $student = Database::fetchOne(
            "SELECT u.`id`, u.`name`, u.`email`, u.`status`, sp.`roll_no`, sp.`department_id`, sp.`cohort_id`
             FROM `users` u
             JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE u.`id` = ? AND u.`role` = 'student'",
            [$studentId]
        );

        if (!$student) {
            return ['success' => false, 'message' => 'Student record not found.'];
        }

        if ($student['status'] !== 'active') {
            return [
                'success' => false,
                'message' => 'Only verified and active student accounts can request class enrollment. Current account status: ' . $student['status']
            ];
        }

        $classId = (int)$invitation['class_id'];

        // Check if student already requested or is enrolled in this class
        $existingEnrollment = Database::fetchOne(
            "SELECT * FROM `class_enrollments` WHERE `class_id` = ? AND `student_id` = ?",
            [$classId, $studentId]
        );

        if ($existingEnrollment) {
            if ($existingEnrollment['status'] === 'approved') {
                return ['success' => false, 'message' => "You are already actively enrolled in {$invitation['class_name']}."];
            }
            if ($existingEnrollment['status'] === 'pending') {
                return ['success' => false, 'message' => "Your enrollment request for {$invitation['class_name']} is already pending Admin review."];
            }
        }

        Database::beginTransaction();

        try {
            if ($existingEnrollment) {
                // Re-apply if previously rejected
                Database::execute(
                    "UPDATE `class_enrollments` 
                     SET `invitation_id` = ?, `status` = 'pending', `request_note` = ?, `admin_note` = NULL, `reviewed_by` = NULL, `reviewed_at` = NULL, `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$invitation['id'], $requestNote, $existingEnrollment['id']]
                );
                $enrollmentId = (int)$existingEnrollment['id'];
            } else {
                Database::execute(
                    "INSERT INTO `class_enrollments` (`class_id`, `student_id`, `invitation_id`, `status`, `request_note`)
                     VALUES (?, ?, ?, 'pending', ?)",
                    [$classId, $studentId, $invitation['id'], $requestNote]
                );
                $enrollmentId = (int)Database::lastInsertId();
            }

            // Student in-app notification
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'enrollment_submitted', 'Class Enrollment Request Submitted', ?)",
                [
                    $studentId,
                    "Your enrollment request for class {$invitation['class_name']} ({$invitation['class_code']}) has been submitted and is awaiting Admin review."
                ]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_ENROLLMENT_REQUESTED', 'class_enrollments', ?, ?, ?)",
                [
                    $studentId,
                    $enrollmentId,
                    json_encode([
                        'class_id' => $classId,
                        'student_id' => $studentId,
                        'invitation_token' => $token,
                        'status' => 'pending'
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'enrollment_id' => $enrollmentId,
                'message' => "Your enrollment request for {$invitation['class_name']} has been submitted successfully for Admin review."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Enrollment Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to submit enrollment request: ' . $e->getMessage()];
        }
    }

    /**
     * Register a new student via an invitation link and link initial class enrollment.
     */
    public static function registerStudentWithInvitation(string $token, array $data): array
    {
        $invitation = InvitationService::getInvitationByToken($token);
        if (!$invitation || empty($invitation['is_valid'])) {
            return ['success' => false, 'errors' => ['general' => $invitation['invalid_reason'] ?? 'Invalid invitation link.']];
        }

        // Force department and cohort to match class invitation
        $data['department_id'] = $invitation['department_id'];
        $data['cohort_id'] = $invitation['cohort_id'];

        // Register student using AuthService
        $regResult = AuthService::registerStudent($data);
        if (!$regResult['success']) {
            return $regResult;
        }

        $studentUserId = (int)$regResult['user_id'];
        $classId = (int)$invitation['class_id'];

        // Link pending class enrollment
        try {
            Database::execute(
                "INSERT INTO `class_enrollments` (`class_id`, `student_id`, `invitation_id`, `status`, `request_note`)
                 VALUES (?, ?, ?, 'pending', 'Enrolled via class invitation link upon registration')",
                [$classId, $studentUserId, $invitation['id']]
            );

            $enrollmentId = (int)Database::lastInsertId();

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_ENROLLMENT_LINKED_ON_REGISTRATION', 'class_enrollments', ?, ?, ?)",
                [
                    $studentUserId,
                    $enrollmentId,
                    json_encode(['class_id' => $classId, 'invitation_token' => $token]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            return [
                'success' => true,
                'user_id' => $studentUserId,
                'email' => $regResult['email'],
                'raw_token' => $regResult['raw_token'],
                'enrollment_id' => $enrollmentId,
                'class_name' => $invitation['class_name']
            ];

        } catch (\Throwable $e) {
            error_log("[GradTrack Enrollment Link Error] " . $e->getMessage());
            return $regResult;
        }
    }

    /**
     * Get class enrollments with filtering options for Admin and Supervisor.
     */
    public static function getEnrollments(array $filters = []): array
    {
        $sql = "
            SELECT 
                ce.*,
                u.`name` AS `student_name`, u.`email` AS `student_email`, u.`status` AS `user_account_status`,
                sp.`roll_no`,
                fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`semester`, fc.`section`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                sup.`name` AS `supervisor_name`,
                reviewer.`name` AS `reviewer_name`
            FROM `class_enrollments` ce
            JOIN `users` u ON ce.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
            JOIN `users` sup ON fc.`primary_supervisor_id` = sup.`id`
            LEFT JOIN `users` reviewer ON ce.`reviewed_by` = reviewer.`id`
            WHERE 1=1
        ";

        $params = [];

        if (!empty($filters['class_id'])) {
            $sql .= " AND ce.`class_id` = ?";
            $params[] = (int)$filters['class_id'];
        }

        if (!empty($filters['supervisor_id'])) {
            $sql .= " AND fc.`primary_supervisor_id` = ?";
            $params[] = (int)$filters['supervisor_id'];
        }

        if (!empty($filters['student_id'])) {
            $sql .= " AND ce.`student_id` = ?";
            $params[] = (int)$filters['student_id'];
        }

        $status = $filters['status'] ?? 'pending';
        if ($status !== 'all' && !empty($status)) {
            $sql .= " AND ce.`status` = ?";
            $params[] = $status;
        }

        if (!empty($filters['department_id'])) {
            $sql .= " AND fc.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }

        if (!empty($filters['cohort_id'])) {
            $sql .= " AND fc.`cohort_id` = ?";
            $params[] = (int)$filters['cohort_id'];
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $sql .= " AND (u.`name` LIKE ? OR u.`email` LIKE ? OR sp.`roll_no` LIKE ? OR fc.`class_code` LIKE ? OR fc.`name` LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $sql .= " ORDER BY ce.`created_at` DESC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Get detailed enrollment record.
     */
    public static function getEnrollmentDetail(int $enrollmentId): ?array
    {
        $sql = "
            SELECT 
                ce.*,
                u.`name` AS `student_name`, u.`email` AS `student_email`, u.`status` AS `user_account_status`,
                sp.`roll_no`,
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`,
                fc.`semester`, fc.`academic_session`, fc.`section`, fc.`primary_supervisor_id`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                reviewer.`name` AS `reviewer_name`
            FROM `class_enrollments` ce
            JOIN `users` u ON ce.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
            JOIN `users` sup ON fc.`primary_supervisor_id` = sup.`id`
            LEFT JOIN `users` reviewer ON ce.`reviewed_by` = reviewer.`id`
            WHERE ce.`id` = ?
        ";

        return Database::fetchOne($sql, [$enrollmentId]);
    }

    /**
     * Admin approves student class enrollment.
     */
    public static function approveEnrollment(int $enrollmentId, int $adminId): array
    {
        $enrollment = self::getEnrollmentDetail($enrollmentId);
        if (!$enrollment) {
            return ['success' => false, 'message' => 'Enrollment record not found.'];
        }

        if ($enrollment['status'] === 'approved') {
            return ['success' => false, 'message' => 'This enrollment request is already approved.'];
        }

        Database::beginTransaction();

        try {
            // If student account is not yet active (e.g. pending_admin_approval or pending_email_verification), activate it upon enrollment approval
            $userStatus = Database::fetchColumn("SELECT `status` FROM `users` WHERE `id` = ?", [$enrollment['student_id']]);
            if ($userStatus !== 'active') {
                Database::execute(
                    "UPDATE `users` SET `status` = 'active', `email_verified_at` = COALESCE(`email_verified_at`, UTC_TIMESTAMP()) WHERE `id` = ?",
                    [$enrollment['student_id']]
                );
                Database::execute(
                    "UPDATE `student_profiles` SET `verified_by` = ?, `verified_at` = UTC_TIMESTAMP() WHERE `user_id` = ?",
                    [$adminId, $enrollment['student_id']]
                );
            }

            Database::execute(
                "UPDATE `class_enrollments` 
                 SET `status` = 'approved', `enrolled_at` = UTC_TIMESTAMP(), `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `admin_note` = NULL 
                 WHERE `id` = ?",
                [$adminId, $enrollmentId]
            );

            // In-app notification to student
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'enrollment_approved', 'Class Enrollment Approved', ?)",
                [
                    $enrollment['student_id'],
                    "Your enrollment request for {$enrollment['class_name']} ({$enrollment['class_code']}) has been approved by the Admin. You are now an active member of this FYP class."
                ]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_ENROLLMENT_APPROVED', 'class_enrollments', ?, ?, ?)",
                [
                    $adminId,
                    $enrollmentId,
                    json_encode(['class_id' => $enrollment['class_id'], 'student_id' => $enrollment['student_id'], 'status' => 'approved']),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Enrollment for student {$enrollment['student_name']} in {$enrollment['class_name']} approved successfully."];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Enrollment Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to approve enrollment: ' . $e->getMessage()];
        }
    }

    /**
     * Admin rejects student class enrollment with mandatory written reason.
     */
    public static function rejectEnrollment(int $enrollmentId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A valid written rejection reason is required.'];
        }

        $enrollment = self::getEnrollmentDetail($enrollmentId);
        if (!$enrollment) {
            return ['success' => false, 'message' => 'Enrollment record not found.'];
        }

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `class_enrollments` 
                 SET `status` = 'rejected', `admin_note` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP() 
                 WHERE `id` = ?",
                [$reason, $adminId, $enrollmentId]
            );

            // In-app notification to student
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'enrollment_rejected', 'Class Enrollment Request Rejected', ?)",
                [
                    $enrollment['student_id'],
                    "Your enrollment request for {$enrollment['class_name']} ({$enrollment['class_code']}) was not approved. Reason: {$reason}"
                ]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_ENROLLMENT_REJECTED', 'class_enrollments', ?, ?, ?)",
                [
                    $adminId,
                    $enrollmentId,
                    json_encode(['class_id' => $enrollment['class_id'], 'student_id' => $enrollment['student_id'], 'status' => 'rejected', 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Enrollment request for {$enrollment['student_name']} has been rejected."];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Enrollment Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reject enrollment: ' . $e->getMessage()];
        }
    }

    /**
     * Get list of approved enrolled students in a class along with their technical skills.
     * Selects user account status and suspension metadata to ensure suspended students
     * remain visible to Supervisors while facilitating FYP group assignment restrictions.
     */
    public static function getClassEnrolledStudents(int $classId, string $status = 'approved'): array
    {
        $sql = "
            SELECT 
                ce.`id` AS `enrollment_id`, ce.`status` AS `enrollment_status`, ce.`enrolled_at`,
                u.`id` AS `student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                u.`status` AS `user_status`,
                (CASE WHEN u.`status` = 'suspended' OR us.`id` IS NOT NULL THEN 1 ELSE 0 END) AS `is_suspended`,
                us.`suspension_reason`,
                sp.`roll_no`,
                c.`label` AS `cohort_label`,
                (SELECT fg.`id` FROM `fyp_groups` fg JOIN `group_members` gm ON fg.`id` = gm.`group_id` WHERE gm.`student_id` = u.`id` AND gm.`is_active` = 1 ORDER BY (fg.`class_id` = ce.`class_id`) DESC, gm.`id` DESC LIMIT 1) AS `active_group_id`,
                (SELECT fg.`group_code` FROM `fyp_groups` fg JOIN `group_members` gm ON fg.`id` = gm.`group_id` WHERE gm.`student_id` = u.`id` AND gm.`is_active` = 1 ORDER BY (fg.`class_id` = ce.`class_id`) DESC, gm.`id` DESC LIMIT 1) AS `active_group_code`,
                (SELECT fg.`title` FROM `fyp_groups` fg JOIN `group_members` gm ON fg.`id` = gm.`group_id` WHERE gm.`student_id` = u.`id` AND gm.`is_active` = 1 ORDER BY (fg.`class_id` = ce.`class_id`) DESC, gm.`id` DESC LIMIT 1) AS `active_group_title`,
                (SELECT sp.`id` FROM `solo_projects` sp WHERE sp.`student_id` = u.`id` AND sp.`class_id` = ce.`class_id` LIMIT 1) AS `solo_project_id`
            FROM `class_enrollments` ce
            JOIN `users` u ON ce.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
            LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
            WHERE ce.`class_id` = ? AND ce.`status` = ?
            ORDER BY sp.`roll_no` ASC
        ";

        $students = Database::fetchAll($sql, [$classId, $status]);

        // Attach skills for each student
        foreach ($students as &$stu) {
            $skillsSql = "
                SELECT s.`name`, s.`category`, ss.`proficiency`
                FROM `student_skills` ss
                JOIN `skills` s ON ss.`skill_id` = s.`id`
                WHERE ss.`student_id` = ?
                ORDER BY s.`category` ASC, s.`name` ASC
            ";
            $stu['skills'] = Database::fetchAll($skillsSql, [(int)$stu['student_id']]);
        }

        return $students;
    }
}
