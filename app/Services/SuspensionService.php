<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Config;

class SuspensionService
{
    /**
     * Check effective system access dynamically for any user.
     * Evaluates:
     * 1. Global account status in `users` (Active vs Suspended vs Pending).
     * 2. Any active supervisor-issued suspensions in `user_suspensions`.
     * 3. Inherited suspension: When a student's Primary Supervisor is suspended,
     *    the student automatically loses login and session access.
     */
    /**
     * Check if a specific user account is currently suspended.
     */
    public static function isUserSuspended(int $userId): bool
    {
        $access = self::checkEffectiveAccess($userId);
        return empty($access['allowed']);
    }

    /**
     * Check effective system access dynamically for any user.
     * Evaluates:
     * 1. Global account status in `users` (Active vs Suspended vs Pending).
     * 2. Any active supervisor-issued suspensions in `user_suspensions`.
     * 3. Inherited suspension: When a student's Primary Supervisor is suspended,
     *    the student automatically loses login and session access.
     */
    public static function checkEffectiveAccess(int $userId): array
    {
        $user = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?",
            [$userId]
        );

        if (!$user) {
            return [
                'allowed' => false,
                'type' => 'not_found',
                'message' => 'User account not found.'
            ];
        }

        // 1. Direct Admin Global or Inherited Suspension on User
        if ($user['status'] === 'suspended') {
            $suspension = Database::fetchOne(
                "SELECT `suspension_type`, `suspension_reason`, `suspended_at` 
                 FROM `user_suspensions` 
                 WHERE `user_id` = ? AND `status` = 'active' 
                 ORDER BY `id` DESC LIMIT 1",
                [$userId]
            );
            $reason = $suspension['suspension_reason'] ?? 'Account suspended by the FYP Administration.';
            $type = $suspension['suspension_type'] ?? 'admin_global';
            $message = ($type === 'supervisor_inherited')
                ? "Your account access is temporarily suspended because your assigned Primary Supervisor is currently suspended. Please contact the University FYP Administration."
                : "Your account has been suspended by the Administrator. Reason: {$reason}";

            return [
                'allowed' => false,
                'type' => $type,
                'reason' => $reason,
                'message' => $message
            ];
        }

        // Offboarded Faculty (Departed University - Preserved Records)
        if ($user['status'] === 'offboarded') {
            return [
                'allowed' => false,
                'type' => 'offboarded',
                'message' => 'This account has been officially offboarded. Access to active university systems has concluded, while all historical academic records remain preserved under institutional policy.'
            ];
        }

        // Account pending approval or inactive
        if ($user['status'] !== 'active') {
            return [
                'allowed' => false,
                'type' => 'inactive',
                'message' => 'Your account is currently inactive or pending administrative approval.'
            ];
        }

        // 2. Supervisor accounts have no supervisor above them
        if ($user['role'] === 'supervisor' || $user['role'] === 'admin') {
            return [
                'allowed' => true,
                'user' => $user
            ];
        }

        // 3. For Students: Check Supervisor-issued individual suspension
        $studentSuspension = Database::fetchOne(
            "SELECT us.`suspension_reason`, us.`suspended_at`, u.`name` AS `supervisor_name`
             FROM `user_suspensions` us
             JOIN `users` u ON us.`suspended_by` = u.`id`
             WHERE us.`user_id` = ? AND us.`suspension_type` = 'supervisor_student' AND us.`status` = 'active'
             ORDER BY us.`id` DESC LIMIT 1",
            [$userId]
        );

        if ($studentSuspension) {
            $supName = $studentSuspension['supervisor_name'];
            $reason = $studentSuspension['suspension_reason'];
            return [
                'allowed' => false,
                'type' => 'supervisor_suspended',
                'reason' => $reason,
                'supervisor_name' => $supName,
                'message' => "Your account access has been suspended by your Supervisor ({$supName}). Reason: {$reason}"
            ];
        }

        // 4. Inherited Suspension: Check if student's Primary Supervisor is suspended
        $enrolledClasses = Database::fetchAll(
            "SELECT 
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`primary_supervisor_id`,
                sup.`name` AS `supervisor_name`, sup.`status` AS `supervisor_status`
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             JOIN `users` sup ON fc.`primary_supervisor_id` = sup.`id`
             WHERE ce.`student_id` = ? AND ce.`status` = 'approved' AND fc.`status` = 'active'",
            [$userId]
        );

        if (!empty($enrolledClasses)) {
            $hasActiveSupervisor = false;
            $suspendedSupervisorName = null;

            foreach ($enrolledClasses as $cl) {
                if ($cl['supervisor_status'] === 'active') {
                    $hasActiveSupervisor = true;
                } elseif ($cl['supervisor_status'] === 'suspended') {
                    $suspendedSupervisorName = $cl['supervisor_name'];
                }
            }

            // If the student's assigned supervisor is suspended and no active supervisor class exists
            if (!$hasActiveSupervisor && $suspendedSupervisorName !== null) {
                return [
                    'allowed' => false,
                    'type' => 'inherited_supervisor_suspended',
                    'supervisor_name' => $suspendedSupervisorName,
                    'message' => "Your account access is temporarily suspended because your assigned Supervisor is currently suspended. Please contact your University FYP Administrator."
                ];
            }
        }

        return [
            'allowed' => true,
            'user' => $user
        ];
    }

    /**
     * Admin can suspend any Supervisor account.
     */
    public static function suspendSupervisorByAdmin(int $supervisorId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A mandatory written suspension reason is required.'];
        }

        $supervisor = Database::fetchOne(
            "SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'",
            [$supervisorId]
        );

        if (!$supervisor) {
            return ['success' => false, 'message' => 'Supervisor account not found.'];
        }

        if ($supervisor['status'] === 'suspended') {
            return ['success' => false, 'message' => 'Supervisor account is already suspended.'];
        }

        Database::beginTransaction();
        try {
            // 1. Mark supervisor user suspended
            Database::execute("UPDATE `users` SET `status` = 'suspended' WHERE `id` = ?", [$supervisorId]);

            // 2. Insert into user_suspensions history
            Database::execute(
                "INSERT INTO `user_suspensions` 
                 (`user_id`, `role`, `suspension_type`, `suspended_by`, `suspension_reason`, `suspended_at`, `status`)
                 VALUES (?, 'supervisor', 'admin_global', ?, ?, UTC_TIMESTAMP(), 'active')",
                [$supervisorId, $adminId, $reason]
            );

            // 3. Automatically suspend access for all students enrolled in this supervisor's primary classes
            $enrolledStudents = Database::fetchAll(
                "SELECT DISTINCT ce.`student_id`, u.`name`, u.`status`
                 FROM `class_enrollments` ce
                 JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
                 JOIN `users` u ON ce.`student_id` = u.`id`
                 WHERE fc.`primary_supervisor_id` = ? AND ce.`status` = 'approved'",
                [$supervisorId]
            );

            $autoSuspendedStudents = 0;
            foreach ($enrolledStudents as $stu) {
                $stuId = (int)$stu['student_id'];

                // Check if student has another active supervisor
                $otherActiveSupCount = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `class_enrollments` ce2
                     JOIN `fyp_classes` fc2 ON ce2.`class_id` = fc2.`id`
                     JOIN `users` sup2 ON fc2.`primary_supervisor_id` = sup2.`id`
                     WHERE ce2.`student_id` = ? AND ce2.`status` = 'approved' 
                       AND fc2.`primary_supervisor_id` != ? AND sup2.`status` = 'active'",
                    [$stuId, $supervisorId]
                );

                // If no other active supervisor, apply inherited suspension
                if ($otherActiveSupCount === 0) {
                    // Check if already independently suspended by Admin
                    $hasAdminSuspension = Database::fetchOne(
                        "SELECT `id` FROM `user_suspensions` 
                         WHERE `user_id` = ? AND `suspension_type` = 'admin_global' AND `status` = 'active'",
                        [$stuId]
                    );

                    if (!$hasAdminSuspension) {
                        Database::execute("UPDATE `users` SET `status` = 'suspended' WHERE `id` = ?", [$stuId]);

                        Database::execute(
                            "INSERT INTO `user_suspensions` 
                             (`user_id`, `role`, `suspension_type`, `suspended_by`, `suspension_reason`, `suspended_at`, `status`)
                             VALUES (?, 'student', 'supervisor_inherited', ?, ?, UTC_TIMESTAMP(), 'active')",
                            [
                                $stuId,
                                $adminId,
                                "Inherited suspension: Primary Supervisor ('{$supervisor['name']}') was suspended by Admin. Reason: {$reason}"
                            ]
                        );
                        $autoSuspendedStudents++;
                    }
                }
            }

            // 4. Log audit event
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_SUSPENDED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode([
                        'supervisor_name' => $supervisor['name'],
                        'reason' => $reason,
                        'previous_status' => $supervisor['status'],
                        'new_status' => 'suspended',
                        'auto_suspended_students_count' => $autoSuspendedStudents
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Supervisor account for {$supervisor['name']} has been suspended. {$autoSuspendedStudents} affiliated student(s) automatically suspended."
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[SuspensionService Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to suspend supervisor: ' . $e->getMessage()];
        }
    }

    /**
     * Admin can reactivate a suspended Supervisor account.
     */
    public static function reactivateSupervisorByAdmin(int $supervisorId, int $adminId, ?string $reason = null): array
    {
        $supervisor = Database::fetchOne(
            "SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'",
            [$supervisorId]
        );

        if (!$supervisor) {
            return ['success' => false, 'message' => 'Supervisor account not found.'];
        }

        if ($supervisor['status'] === 'active') {
            return ['success' => false, 'message' => 'Supervisor account is already active.'];
        }

        Database::beginTransaction();
        try {
            // 1. Restore supervisor user status to active
            Database::execute("UPDATE `users` SET `status` = 'active' WHERE `id` = ?", [$supervisorId]);

            // 2. Mark active suspension records as revoked
            Database::execute(
                "UPDATE `user_suspensions` 
                 SET `status` = 'revoked', `reactivated_by` = ?, `reactivated_at` = UTC_TIMESTAMP(), `reactivation_reason` = ?
                 WHERE `user_id` = ? AND `status` = 'active'",
                [$adminId, $reason, $supervisorId]
            );

            // 3. Automatically restore access for students with supervisor_inherited suspension from this supervisor
            $inheritedStudents = Database::fetchAll(
                "SELECT DISTINCT ce.`student_id`, u.`name`
                 FROM `class_enrollments` ce
                 JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
                 JOIN `users` u ON ce.`student_id` = u.`id`
                 JOIN `user_suspensions` us ON us.`user_id` = u.`id`
                 WHERE fc.`primary_supervisor_id` = ? 
                   AND ce.`status` = 'approved'
                   AND us.`suspension_type` = 'supervisor_inherited'
                   AND us.`status` = 'active'",
                [$supervisorId]
            );

            $autoReactivatedStudents = 0;
            foreach ($inheritedStudents as $stu) {
                $stuId = (int)$stu['student_id'];

                // Check if this student also has an independent admin_global suspension
                $hasAdminGlobal = Database::fetchOne(
                    "SELECT `id` FROM `user_suspensions` 
                     WHERE `user_id` = ? AND `suspension_type` = 'admin_global' AND `status` = 'active'",
                    [$stuId]
                );

                if (!$hasAdminGlobal) {
                    // Revoke the inherited suspension record
                    Database::execute(
                        "UPDATE `user_suspensions` 
                         SET `status` = 'revoked', `reactivated_by` = ?, `reactivated_at` = UTC_TIMESTAMP(), `reactivation_reason` = ?
                         WHERE `user_id` = ? AND `suspension_type` = 'supervisor_inherited' AND `status` = 'active'",
                        [$adminId, "Automatically restored upon Primary Supervisor ('{$supervisor['name']}') reactivation.", $stuId]
                    );

                    // Restore student to active
                    Database::execute("UPDATE `users` SET `status` = 'active' WHERE `id` = ?", [$stuId]);
                    $autoReactivatedStudents++;
                }
            }

            // 4. Log audit event
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_REACTIVATED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode([
                        'supervisor_name' => $supervisor['name'],
                        'reactivated_by' => $adminId,
                        'reason' => $reason,
                        'auto_reactivated_students_count' => $autoReactivatedStudents
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Supervisor account for {$supervisor['name']} has been reactivated. {$autoReactivatedStudents} eligible affiliated student(s) had access restored."
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[SuspensionService Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reactivate supervisor: ' . $e->getMessage()];
        }
    }

    /**
     * Admin can suspend any Student account directly.
     */
    public static function suspendStudentByAdmin(int $studentId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A mandatory written suspension reason is required.'];
        }

        $student = Database::fetchOne(
            "SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'",
            [$studentId]
        );

        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        Database::beginTransaction();
        try {
            Database::execute("UPDATE `users` SET `status` = 'suspended' WHERE `id` = ?", [$studentId]);

            Database::execute(
                "INSERT INTO `user_suspensions` 
                 (`user_id`, `role`, `suspension_type`, `suspended_by`, `suspension_reason`, `suspended_at`, `status`)
                 VALUES (?, 'student', 'admin_global', ?, ?, UTC_TIMESTAMP(), 'active')",
                [$studentId, $adminId, $reason]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_SUSPENDED_BY_ADMIN', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $studentId,
                    json_encode(['student_name' => $student['name'], 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Student {$student['name']} has been suspended by Admin."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to suspend student: ' . $e->getMessage()];
        }
    }

    /**
     * Admin can reactivate any Student account.
     */
    public static function reactivateStudentByAdmin(int $studentId, int $adminId, ?string $reason = null): array
    {
        $student = Database::fetchOne(
            "SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'",
            [$studentId]
        );

        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        Database::beginTransaction();
        try {
            Database::execute("UPDATE `users` SET `status` = 'active' WHERE `id` = ?", [$studentId]);

            // Revoke all active suspension records for this student (admin & supervisor issued)
            Database::execute(
                "UPDATE `user_suspensions` 
                 SET `status` = 'revoked', `reactivated_by` = ?, `reactivated_at` = UTC_TIMESTAMP(), `reactivation_reason` = ?
                 WHERE `user_id` = ? AND `status` = 'active'",
                [$adminId, $reason, $studentId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_REACTIVATED_BY_ADMIN', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $studentId,
                    json_encode(['student_name' => $student['name'], 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Student {$student['name']} account has been reactivated by Admin."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to reactivate student: ' . $e->getMessage()];
        }
    }

        /**
     * Primary Supervisor suspends an eligible student belonging to their authorized classes.
     */
    public static function suspendStudentBySupervisor(int $studentId, int $supervisorId, string $reason, ?int $classId = null): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            $reason = 'Suspended by Primary Supervisor.';
        }

        // Verify student belongs to this supervisor's classes or supervised groups
        $authorized = Database::fetchOne(
            "SELECT ce.`student_id`
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             WHERE ce.`student_id` = ? AND fc.`primary_supervisor_id` = ? AND ce.`status` = 'approved'",
            [$studentId, $supervisorId]
        );

        if (!$authorized) {
            $grpAuthorized = Database::fetchOne(
                "SELECT gm.`student_id`
                 FROM `group_members` gm
                 JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
                 WHERE gm.`student_id` = ? AND fg.`supervisor_id` = ? AND gm.`is_active` = 1",
                [$studentId, $supervisorId]
            );
            if (!$grpAuthorized) {
                return ['success' => false, 'message' => 'You do not have permission to manage this account. Student is outside your authorized academic scope.'];
            }
        }

        $student = Database::fetchOne("SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'", [$studentId]);
        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        Database::beginTransaction();
        try {
            Database::execute("UPDATE `users` SET `status` = 'suspended' WHERE `id` = ?", [$studentId]);

            Database::execute(
                "INSERT INTO `user_suspensions` 
                 (`user_id`, `role`, `suspension_type`, `suspended_by`, `suspension_reason`, `suspended_at`, `status`)
                 VALUES (?, 'student', 'supervisor', ?, ?, UTC_TIMESTAMP(), 'active')",
                [$studentId, $supervisorId, $reason]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_SUSPENDED_BY_SUPERVISOR', 'users', ?, ?, ?)",
                [
                    $supervisorId,
                    $studentId,
                    json_encode(['student_name' => $student['name'], 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Student '{$student['name']}' has been suspended."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to suspend student: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor reactivates an authorized student.
     */
    public static function reactivateStudentBySupervisor(int $studentId, int $supervisorId, ?string $reason = null): array
    {
        // Verify student belongs to this supervisor's classes or supervised groups
        $authorized = Database::fetchOne(
            "SELECT ce.`student_id`
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             WHERE ce.`student_id` = ? AND fc.`primary_supervisor_id` = ? AND ce.`status` = 'approved'",
            [$studentId, $supervisorId]
        );

        if (!$authorized) {
            $grpAuthorized = Database::fetchOne(
                "SELECT gm.`student_id`
                 FROM `group_members` gm
                 JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
                 WHERE gm.`student_id` = ? AND fg.`supervisor_id` = ? AND gm.`is_active` = 1",
                [$studentId, $supervisorId]
            );
            if (!$grpAuthorized) {
                return ['success' => false, 'message' => 'You do not have permission to manage this account. Student is outside your authorized academic scope.'];
            }
        }

        $student = Database::fetchOne("SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'", [$studentId]);
        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        Database::beginTransaction();
        try {
            Database::execute("UPDATE `users` SET `status` = 'active' WHERE `id` = ?", [$studentId]);

            Database::execute(
                "UPDATE `user_suspensions` 
                 SET `status` = 'revoked', `reactivated_by` = ?, `reactivated_at` = UTC_TIMESTAMP(), `reactivation_reason` = ?
                 WHERE `user_id` = ? AND `status` = 'active'",
                [$supervisorId, $reason ?: 'Reactivated by Primary Supervisor.', $studentId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_REACTIVATED_BY_SUPERVISOR', 'users', ?, ?, ?)",
                [
                    $supervisorId,
                    $studentId,
                    json_encode(['student_name' => $student['name'], 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Student '{$student['name']}' account has been reactivated."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to reactivate student: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor permanently deletes an authorized suspended, rejected, or offboarded student.
     */
    public static function deleteStudentBySupervisor(int $studentId, int $supervisorId, string $confirmation): array
    {
        $confirmation = trim($confirmation);
        if ($confirmation !== 'DELETE' && $confirmation !== 'DELETE PERMANENTLY') {
            return ['success' => false, 'message' => "Please type DELETE to confirm permanent deletion."];
        }

        // Verify supervisor
        $supervisor = Database::fetchOne("SELECT `id`, `role` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'", [$supervisorId]);
        if (!$supervisor) {
            return ['success' => false, 'message' => 'You do not have permission to manage this account.'];
        }

        // Check if caller is Primary Supervisor for this student's class or group
        $isPrimary = Database::fetchOne(
            "SELECT fc.`id` FROM `fyp_classes` fc
             JOIN `class_enrollments` ce ON ce.`class_id` = fc.`id`
             WHERE ce.`student_id` = ? AND fc.`primary_supervisor_id` = ?
             UNION
             SELECT fg.`id` FROM `fyp_groups` fg
             JOIN `group_members` gm ON gm.`group_id` = fg.`id`
             WHERE gm.`student_id` = ? AND fg.`supervisor_id` = ?",
            [$studentId, $supervisorId, $studentId, $supervisorId]
        );

        if (!$isPrimary) {
            // Check if caller is assigned as a co-supervisor
            $isCoSup = Database::fetchOne(
                "SELECT cs.`id` FROM `class_supervisors` cs
                 JOIN `class_enrollments` ce ON ce.`class_id` = cs.`class_id`
                 WHERE ce.`student_id` = ? AND cs.`supervisor_id` = ?",
                [$studentId, $supervisorId]
            );
            if ($isCoSup) {
                return ['success' => false, 'message' => 'Co-Supervisors cannot delete student accounts. Only the Primary Supervisor or an Administrator can permanently remove a student.'];
            }
            return ['success' => false, 'message' => 'You do not have permission to manage this account. Student belongs outside your authorized academic scope.'];
        }

        // Cross-supervisor conflict check: is student enrolled in another primary supervisor's active class?
        $crossClassCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             WHERE ce.`student_id` = ? AND ce.`status` = 'approved' AND fc.`primary_supervisor_id` != ?",
            [$studentId, $supervisorId]
        );
        if ($crossClassCount > 0) {
            return ['success' => false, 'message' => 'This account has active assignments that must be resolved before deletion. Student is enrolled in classes under another Supervisor.'];
        }

        // Cross-supervisor conflict check: is student in a group supervised by another supervisor?
        $crossGroupCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             WHERE gm.`student_id` = ? AND fg.`supervisor_id` IS NOT NULL AND fg.`supervisor_id` != ? AND gm.`is_active` = 1",
            [$studentId, $supervisorId]
        );
        if ($crossGroupCount > 0) {
            return ['success' => false, 'message' => 'This account has active assignments that must be resolved before deletion. Student belongs to an FYP group supervised by another Supervisor.'];
        }

        $student = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$studentId]);
        if (!$student || $student['role'] !== 'student') {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        $removableStatuses = ['suspended', 'rejected', 'offboarded'];
        if (!in_array($student['status'], $removableStatuses, true)) {
            return ['success' => false, 'message' => 'Active students cannot be deleted. The student account must be Suspended, Rejected, or Offboarded before permanent removal.'];
        }

        Database::beginTransaction();
        try {
            AdminService::purgeStudentData($studentId);

            Database::execute("DELETE FROM `users` WHERE `id` = ? AND `role` = 'student'", [$studentId]);

            $verifyCheck = Database::fetchOne("SELECT `id` FROM `users` WHERE `id` = ?", [$studentId]);
            if ($verifyCheck) {
                throw new \Exception("Deletion verification failed: Student record could not be removed from database.");
            }

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_PERMANENTLY_DELETED_BY_SUPERVISOR', 'users', ?, ?, ?)",
                [
                    $supervisorId,
                    $studentId,
                    json_encode(['name' => $student['name'], 'email' => $student['email'], 'deleted_by' => 'supervisor', 'supervisor_id' => $supervisorId]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => 'The account has been permanently deleted.'];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[SuspensionService::deleteStudentBySupervisor] Error deleting student {$studentId}: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return ['success' => false, 'message' => 'The account could not be deleted: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor permanently deletes an authorized suspended Co-Supervisor.
     */
    public static function deleteSecondarySupervisorByPrimary(int $classId, int $secondarySupervisorId, int $primarySupervisorId, string $confirmation): array
    {
        $confirmation = trim($confirmation);
        if ($confirmation !== 'DELETE' && $confirmation !== 'DELETE PERMANENTLY') {
            return ['success' => false, 'message' => "Please type DELETE to confirm permanent deletion."];
        }

        // Verify active Primary Supervisor ownership of the class
        $class = Database::fetchOne("SELECT `id`, `name`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ?", [$classId]);
        if (!$class || !ClassService::isPrimarySupervisorOfClass($primarySupervisorId, $classId)) {
            return ['success' => false, 'message' => 'You do not have permission to manage this account. Class access denied.'];
        }

        // Verify target is assigned as co-supervisor on this class
        $assignment = Database::fetchOne("SELECT `id`, `status` FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ?", [$classId, $secondarySupervisorId]);
        if (!$assignment) {
            return ['success' => false, 'message' => 'Co-Supervisor assignment not found for this class.'];
        }

        $target = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$secondarySupervisorId]);
        if (!$target || $target['role'] !== 'supervisor') {
            return ['success' => false, 'message' => 'Supervisor account not found.'];
        }

        // Restriction: Cannot delete another Primary Supervisor
        $isPrimaryElsewhere = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ?", [$secondarySupervisorId]);
        if ($isPrimaryElsewhere > 0) {
            return ['success' => false, 'message' => 'Cannot delete: This faculty member is a Primary Supervisor of their own academic classes. Only an Administrator can manage Primary Supervisor accounts.'];
        }

        // Restriction: Cannot delete a Co-Supervisor shared across other primary supervisors' classes
        $sharedCoSup = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `class_supervisors` cs
             JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
             WHERE cs.`supervisor_id` = ? AND fc.`primary_supervisor_id` != ? AND cs.`status` = 'active'",
            [$secondarySupervisorId, $primarySupervisorId]
        );
        if ($sharedCoSup > 0) {
            return ['success' => false, 'message' => 'Cannot permanently delete: This Co-Supervisor is actively assigned to classes under another Primary Supervisor. You may remove them from your class instead.'];
        }

        // Must be suspended (either globally or at the class level)
        $removableStatuses = ['suspended', 'rejected', 'offboarded'];
        $isEligible = in_array($target['status'], $removableStatuses, true) 
                   || in_array($assignment['status'] ?? '', $removableStatuses, true)
                   || ($assignment['status'] ?? '') === 'revoked';
        if (!$isEligible) {
            return ['success' => false, 'message' => 'Active co-supervisors cannot be deleted. The account or assignment must be Suspended, Rejected, Revoked, or Offboarded before permanent removal.'];
        }

        // Active groups check - only block if assigned to groups in other primary supervisors' classes
        $otherClassGroups = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`supervisor_id` = ? AND fc.`primary_supervisor_id` != ? AND fg.`status` != 'archived'",
            [$secondarySupervisorId, $primarySupervisorId]
        );
        if ($otherClassGroups > 0) {
            return ['success' => false, 'message' => "This account is assigned to {$otherClassGroups} active group(s) under another Primary Supervisor. Those groups must be reassigned first."];
        }

        Database::beginTransaction();
        try {
            // Reassign any groups and solo projects under this primary supervisor's classes to the primary supervisor
            Database::execute(
                "UPDATE `fyp_groups` fg
                 JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                 SET fg.`supervisor_id` = ?
                 WHERE fg.`supervisor_id` = ? AND fc.`primary_supervisor_id` = ?",
                [$primarySupervisorId, $secondarySupervisorId, $primarySupervisorId]
            );

            Database::execute(
                "UPDATE `solo_projects` sp
                 JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                 SET sp.`supervisor_id` = ?
                 WHERE sp.`supervisor_id` = ? AND fc.`primary_supervisor_id` = ?",
                [$primarySupervisorId, $secondarySupervisorId, $primarySupervisorId]
            );

            AdminService::purgeSupervisorData($secondarySupervisorId, $primarySupervisorId);

            Database::execute("DELETE FROM `users` WHERE `id` = ? AND `role` = 'supervisor'", [$secondarySupervisorId]);

            $verifyCheck = Database::fetchOne("SELECT `id` FROM `users` WHERE `id` = ?", [$secondarySupervisorId]);
            if ($verifyCheck) {
                throw new \Exception("Deletion verification failed: The Co-Supervisor record was not deleted from MySQL.");
            }

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CO_SUPERVISOR_PERMANENTLY_DELETED_BY_PRIMARY', 'users', ?, ?, ?)",
                [
                    $primarySupervisorId,
                    $secondarySupervisorId,
                    json_encode(['name' => $target['name'], 'email' => $target['email'], 'deleted_by' => 'primary_supervisor', 'class_id' => $classId]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Co-Supervisor '{$target['name']}' has been permanently deleted from MySQL."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[SuspensionService::deleteSecondarySupervisorByPrimary] Failed: " . $e->getMessage());
            return ['success' => false, 'message' => 'The account could not be deleted: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor can suspend a Secondary (Co) Supervisor's class-level access.
     */
    public static function suspendSecondarySupervisor(int $classId, int $secondarySupervisorId, int $primarySupervisorId, string $reason): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A mandatory written suspension reason is required.'];
        }

        $class = Database::fetchOne("SELECT `id`, `name`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ?", [$classId]);
        if (!$class) {
            return ['success' => false, 'message' => 'Academic class not found.'];
        }

        // Only authorized active Primary Supervisor of this class can suspend secondary supervisor
        if (!ClassService::isPrimarySupervisorOfClass($primarySupervisorId, $classId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only the Primary Supervisor of this class can suspend secondary supervisor access.'];
        }

        // Cannot suspend self
        if ($secondarySupervisorId === $primarySupervisorId) {
            return ['success' => false, 'message' => 'Cannot suspend the Primary Supervisor.'];
        }

        // Check if secondary supervisor is assigned
        $cs = Database::fetchOne(
            "SELECT `id`, `role`, `status` FROM `class_supervisors` 
             WHERE `class_id` = ? AND `supervisor_id` = ? AND `role` = 'co_supervisor'",
            [$classId, $secondarySupervisorId]
        );

        if (!$cs) {
            return ['success' => false, 'message' => 'The selected faculty member is not assigned as a Co-Supervisor on this class.'];
        }

        if ($cs['status'] === 'suspended') {
            return ['success' => false, 'message' => 'This Co-Supervisor is already suspended for this class.'];
        }

        $targetUser = Database::fetchOne("SELECT `id`, `name` FROM `users` WHERE `id` = ?", [$secondarySupervisorId]);

        Database::beginTransaction();
        try {
            // 1. Update class_supervisors table
            Database::execute(
                "UPDATE `class_supervisors` 
                 SET `status` = 'suspended', `suspended_by` = ?, `suspended_at` = UTC_TIMESTAMP(), `suspension_reason` = ?
                 WHERE `id` = ?",
                [$primarySupervisorId, $reason, (int)$cs['id']]
            );

            // 2. Insert into user_suspensions
            Database::execute(
                "INSERT INTO `user_suspensions` 
                 (`user_id`, `role`, `suspension_type`, `class_id`, `suspended_by`, `suspension_reason`, `suspended_at`, `status`)
                 VALUES (?, 'supervisor', 'primary_to_secondary_class', ?, ?, ?, UTC_TIMESTAMP(), 'active')",
                [$secondarySupervisorId, $classId, $primarySupervisorId, $reason]
            );

            // 3. Update users table status to 'suspended' if no other active classes exist
            $otherActive = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `class_supervisors` 
                 WHERE `supervisor_id` = ? AND `id` != ? AND `status` = 'active'",
                [$secondarySupervisorId, (int)$cs['id']]
            );
            $isPrimary = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `fyp_classes` 
                 WHERE `primary_supervisor_id` = ? AND `status` = 'active'",
                [$secondarySupervisorId]
            );
            if ($otherActive === 0 && $isPrimary === 0) {
                Database::execute("UPDATE `users` SET `status` = 'suspended' WHERE `id` = ?", [$secondarySupervisorId]);
            }

            // 4. Log audit event
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SECONDARY_SUPERVISOR_SUSPENDED', 'fyp_classes', ?, ?, ?)",
                [
                    $primarySupervisorId,
                    $classId,
                    json_encode([
                        'secondary_supervisor_id' => $secondarySupervisorId,
                        'secondary_supervisor_name' => $targetUser['name'] ?? 'Faculty',
                        'class_name' => $class['name'],
                        'reason' => $reason
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Secondary Supervisor {$targetUser['name']} has been suspended from class '{$class['name']}'. Their other class assignments remain unaffected."
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to suspend Secondary Supervisor: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor can reactivate a previously suspended Secondary Supervisor on their class.
     */
    public static function reactivateSecondarySupervisor(int $classId, int $secondarySupervisorId, int $primarySupervisorId): array
    {
        $class = Database::fetchOne("SELECT `id`, `name`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ?", [$classId]);
        if (!$class) {
            return ['success' => false, 'message' => 'Academic class not found.'];
        }

        if (!ClassService::isPrimarySupervisorOfClass($primarySupervisorId, $classId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only the Primary Supervisor of this class can restore access.'];
        }

        $cs = Database::fetchOne(
            "SELECT `id`, `status` FROM `class_supervisors` 
             WHERE `class_id` = ? AND `supervisor_id` = ? AND `role` = 'co_supervisor'",
            [$classId, $secondarySupervisorId]
        );

        if (!$cs) {
            return ['success' => false, 'message' => 'Co-supervisor assignment not found.'];
        }

        $targetUser = Database::fetchOne("SELECT `id`, `name` FROM `users` WHERE `id` = ?", [$secondarySupervisorId]);

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `class_supervisors` 
                 SET `status` = 'active', `suspended_by` = NULL, `suspended_at` = NULL, `suspension_reason` = NULL
                 WHERE `id` = ?",
                [(int)$cs['id']]
            );

            Database::execute(
                "UPDATE `user_suspensions` 
                 SET `status` = 'revoked', `reactivated_by` = ?, `reactivated_at` = UTC_TIMESTAMP()
                 WHERE `user_id` = ? AND `class_id` = ? AND `suspension_type` = 'primary_to_secondary_class' AND `status` = 'active'",
                [$primarySupervisorId, $secondarySupervisorId, $classId]
            );

            // 3. If user's account was suspended, restore it to active
            Database::execute("UPDATE `users` SET `status` = 'active' WHERE `id` = ? AND `status` = 'suspended'", [$secondarySupervisorId]);

            // 4. Log audit event
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SECONDARY_SUPERVISOR_REACTIVATED', 'fyp_classes', ?, ?, ?)",
                [
                    $primarySupervisorId,
                    $classId,
                    json_encode([
                        'secondary_supervisor_id' => $secondarySupervisorId,
                        'secondary_supervisor_name' => $targetUser['name'] ?? 'Faculty',
                        'class_name' => $class['name']
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Secondary Supervisor {$targetUser['name']} has been reactivated for class '{$class['name']}'."
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to reactivate Secondary Supervisor: ' . $e->getMessage()];
        }
    }

    /**
     * Query all students enrolled or associated with a supervisor's classes.
     * Supports search by name, roll no; filtering by class, group, and account status; with pagination.
     */
    public static function getSupervisorStudents(int $supervisorId, array $filters = []): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = max(10, min(100, (int)($filters['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $sql = "
            SELECT 
                u.`id` AS `student_id`,
                u.`name` AS `student_name`,
                u.`email` AS `student_email`,
                u.`status` AS `user_account_status`,
                u.`created_at` AS `registered_at`,
                sp.`roll_no`,
                d.`name` AS `department_name`,
                fc.`id` AS `class_id`,
                fc.`name` AS `class_name`,
                fc.`class_code`,
                ce.`id` AS `enrollment_id`,
                ce.`status` AS `enrollment_status`,
                ce.`created_at` AS `enrollment_date`,
                fg.`id` AS `group_id`,
                fg.`title` AS `group_name`,
                fg.`group_code`,
                CASE WHEN fg.`id` IS NOT NULL AND fg.`leader_student_id` = u.`id` AND fg.`is_solo` = 0 THEN 1 ELSE 0 END AS `is_group_leader`,
                CASE 
                    WHEN fg.`id` IS NOT NULL AND (fg.`is_solo` = 1 OR (SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = fg.`id` AND gm2.`is_active` = 1) = 1) THEN 1
                    WHEN EXISTS (SELECT 1 FROM `solo_projects` sp_chk WHERE sp_chk.`student_id` = u.`id`) THEN 1
                    ELSE 0 
                END AS `is_solo`,
                us.`id` AS `active_suspension_id`,
                us.`suspension_type`,
                us.`suspension_reason`,
                us.`suspended_at`,
                us_actor.`name` AS `suspended_by_name`,
                CASE 
                    WHEN u.`status` = 'suspended' THEN 'suspended_admin'
                    WHEN us.`id` IS NOT NULL THEN 'suspended_supervisor'
                    WHEN ce.`status` = 'pending' THEN 'pending_enrollment'
                    ELSE 'active'
                END AS `effective_status`
            FROM `class_enrollments` ce
            JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            JOIN `users` u ON ce.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
            LEFT JOIN `group_members` gm ON gm.`student_id` = u.`id` AND gm.`is_active` = 1
            LEFT JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id` AND fg.`class_id` = fc.`id`
            LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
            LEFT JOIN `users` us_actor ON us.`suspended_by` = us_actor.`id`
            WHERE (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))
        ";

        $params = [$supervisorId, $supervisorId];

        if (!empty($filters['class_id'])) {
            $sql .= " AND fc.`id` = ?";
            $params[] = (int)$filters['class_id'];
        }

        if (!empty($filters['group_id'])) {
            if ($filters['group_id'] === 'solo') {
                $sql .= " AND gm.`group_id` IS NULL";
            } else {
                $sql .= " AND fg.`id` = ?";
                $params[] = (int)$filters['group_id'];
            }
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $st = $filters['status'];
            if ($st === 'active') {
                $sql .= " AND u.`status` = 'active' AND us.`id` IS NULL AND ce.`status` = 'approved'";
            } elseif ($st === 'suspended') {
                $sql .= " AND (u.`status` = 'suspended' OR us.`id` IS NOT NULL)";
            } elseif ($st === 'pending') {
                $sql .= " AND ce.`status` = 'pending'";
            }
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $sql .= " AND (u.`name` LIKE ? OR sp.`roll_no` LIKE ? OR u.`email` LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        // Group by student_id to avoid duplicates if a student has multiple class records
        $sql .= " GROUP BY u.`id`, fc.`id` ORDER BY ce.`created_at` DESC";

        // Total count
        $countSql = "SELECT COUNT(*) FROM ({$sql}) AS total_subquery";
        $total = (int)Database::fetchColumn($countSql, $params);

        // Append pagination
        $sql .= " LIMIT {$perPage} OFFSET {$offset}";
        $items = Database::fetchAll($sql, $params);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int)ceil($total / $perPage),
        ];
    }

    /**
     * Compute summary statistics for supervisor's student management dashboard.
     */
    public static function getSupervisorStudentsStats(int $supervisorId): array
    {
        $baseWhere = "
            FROM `class_enrollments` ce
            JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            JOIN `users` u ON ce.`student_id` = u.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
            WHERE (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))
        ";
        $params = [$supervisorId, $supervisorId];

        $totalLinked = (int)Database::fetchColumn("SELECT COUNT(DISTINCT u.`id`) {$baseWhere}", $params);
        $activeStudents = (int)Database::fetchColumn("SELECT COUNT(DISTINCT u.`id`) {$baseWhere} AND ce.`status` = 'approved' AND u.`status` = 'active' AND NOT EXISTS (SELECT 1 FROM `user_suspensions` us WHERE us.`user_id` = u.`id` AND us.`status` = 'active')", $params);
        $pendingEnrollments = (int)Database::fetchColumn("SELECT COUNT(DISTINCT ce.`id`) {$baseWhere} AND ce.`status` = 'pending'", $params);
        $suspendedStudents = (int)Database::fetchColumn("SELECT COUNT(DISTINCT u.`id`) {$baseWhere} AND (u.`status` = 'suspended' OR EXISTS (SELECT 1 FROM `user_suspensions` us WHERE us.`user_id` = u.`id` AND us.`status` = 'active'))", $params);

        $totalClasses = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT fc.`id`) 
             FROM `fyp_classes` fc 
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE fc.`status` = 'active' AND (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))",
            [$supervisorId, $supervisorId]
        );

        $totalGroups = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT fg.`id`) 
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))",
            [$supervisorId, $supervisorId]
        );

        $totalSoloStudents = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT u.`id`) {$baseWhere}
             AND NOT EXISTS (
                 SELECT 1 FROM `group_members` gm WHERE gm.`student_id` = u.`id` AND gm.`is_active` = 1
             )",
            $params
        );

        return [
            'total_linked_students' => $totalLinked,
            'active_students' => $activeStudents,
            'pending_enrollments' => $pendingEnrollments,
            'suspended_students' => $suspendedStudents,
            'total_classes' => $totalClasses,
            'total_fyp_groups' => $totalGroups,
            'total_solo_students' => $totalSoloStudents,
        ];
    }

    /**
     * Query all Secondary Supervisors associated with classes where $supervisorId is Primary Supervisor.
     */
    public static function getSecondarySupervisorsForPrimary(int $primarySupervisorId): array
    {
        $sql = "
            SELECT 
                cs.`id` AS `assignment_id`,
                cs.`class_id`,
                cs.`supervisor_id`,
                cs.`status` AS `assignment_status`,
                cs.`created_at` AS `assigned_at`,
                cs.`suspended_at`,
                cs.`suspension_reason`,
                u.`name` AS `secondary_supervisor_name`,
                u.`email` AS `secondary_supervisor_email`,
                u.`status` AS `user_status`,
                sp.`staff_code`,
                d.`name` AS `department_name`,
                fc.`name` AS `class_name`,
                fc.`class_code`,
                primary_user.`name` AS `primary_supervisor_name`
            FROM `class_supervisors` cs
            JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
            JOIN `users` u ON cs.`supervisor_id` = u.`id`
            LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
            JOIN `users` primary_user ON fc.`primary_supervisor_id` = primary_user.`id`
            WHERE fc.`primary_supervisor_id` = ? AND cs.`role` = 'co_supervisor'
            ORDER BY fc.`name` ASC, cs.`created_at` DESC
        ";

        return Database::fetchAll($sql, [$primarySupervisorId]);
    }

    /**
     * Fetch complete student details within a supervisor's scope.
     */
    public static function getStudentDetailsForSupervisor(int $studentId, int $supervisorId): ?array
    {
        $sql = "
            SELECT 
                u.`id`, u.`name`, u.`email`, u.`status` AS `account_status`, u.`created_at` AS `registered_at`,
                sp.`roll_no`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`primary_supervisor_id`,
                ce.`id` AS `enrollment_id`, ce.`status` AS `enrollment_status`, ce.`created_at` AS `enrolled_at`,
                ce.`request_note`, ce.`admin_note`,
                fg.`id` AS `group_id`, fg.`title` AS `group_name`, fg.`group_code`,
                CASE WHEN fg.`leader_student_id` = u.`id` THEN 1 ELSE 0 END AS `is_group_leader`,
                us.`id` AS `active_suspension_id`,
                us.`suspension_type`,
                us.`suspension_reason`,
                us.`suspended_at`,
                us_actor.`name` AS `suspended_by_name`
            FROM `class_enrollments` ce
            JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            JOIN `users` u ON ce.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `departments` d ON sp.`department_id` = d.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
            LEFT JOIN `group_members` gm ON gm.`student_id` = u.`id` AND gm.`is_active` = 1
            LEFT JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id` AND fg.`class_id` = fc.`id`
            LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
            LEFT JOIN `users` us_actor ON us.`suspended_by` = us_actor.`id`
            WHERE u.`id` = ? AND (fc.`primary_supervisor_id` = ? OR (cs.`supervisor_id` IS NOT NULL AND cs.`status` = 'active'))
            LIMIT 1
        ";

        $student = Database::fetchOne($sql, [$supervisorId, $studentId, $supervisorId]);
        if (!$student) {
            return null;
        }

        // Skills
        $skillsSql = "
            SELECT s.`name`, s.`category`, ss.`proficiency`
            FROM `student_skills` ss
            JOIN `skills` s ON ss.`skill_id` = s.`id`
            WHERE ss.`student_id` = ?
            ORDER BY s.`category` ASC, s.`name` ASC
        ";
        $student['skills'] = Database::fetchAll($skillsSql, [$studentId]);

        // Suspension History
        $student['suspension_history'] = Database::fetchAll(
            "SELECT us.*, actor.`name` AS `actor_name`
             FROM `user_suspensions` us
             JOIN `users` actor ON us.`suspended_by` = actor.`id`
             WHERE us.`user_id` = ?
             ORDER BY us.`id` DESC",
            [$studentId]
        );

        return $student;
    }

    /**
     * Query students linked to a specific supervisor for the Admin Supervisor Details page.
     * Includes filters (class, department, enrollment status, account status, search) and pagination.
     */
    public static function getAdminSupervisorLinkedStudents(int $supervisorId, array $filters = []): array
    {
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = max(10, min(100, (int)($filters['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $sql = "
            SELECT 
                u.`id` AS `student_id`,
                u.`name` AS `student_name`,
                u.`email` AS `student_email`,
                u.`status` AS `user_account_status`,
                sp.`roll_no`,
                d.`id` AS `department_id`,
                d.`name` AS `department_name`,
                fc.`id` AS `class_id`,
                fc.`name` AS `class_name`,
                fc.`class_code`,
                ce.`id` AS `enrollment_id`,
                ce.`status` AS `enrollment_status`,
                ce.`created_at` AS `enrollment_date`,
                fg.`id` AS `group_id`,
                fg.`title` AS `group_name`,
                fg.`group_code`,
                CASE WHEN fg.`id` IS NOT NULL AND fg.`leader_student_id` = u.`id` AND fg.`is_solo` = 0 THEN 1 ELSE 0 END AS `is_group_leader`,
                CASE 
                    WHEN fg.`id` IS NOT NULL AND (fg.`is_solo` = 1 OR (SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = fg.`id` AND gm2.`is_active` = 1) = 1) THEN 1
                    WHEN EXISTS (SELECT 1 FROM `solo_projects` sp_chk WHERE sp_chk.`student_id` = u.`id`) THEN 1
                    ELSE 0 
                END AS `is_solo`,
                us.`id` AS `active_suspension_id`,
                us.`suspension_type`,
                us.`suspension_reason`,
                us.`suspended_at`,
                CASE 
                    WHEN u.`status` = 'suspended' THEN 'suspended_admin'
                    WHEN us.`id` IS NOT NULL THEN 'suspended_supervisor'
                    ELSE u.`status`
                END AS `effective_account_status`
            FROM `class_enrollments` ce
            JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            JOIN `users` u ON ce.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
            LEFT JOIN `group_members` gm ON gm.`student_id` = u.`id` AND gm.`is_active` = 1
            LEFT JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id` AND fg.`class_id` = fc.`id`
            LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
            WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
        ";

        $params = [$supervisorId, $supervisorId];

        if (!empty($filters['class_id'])) {
            $sql .= " AND fc.`id` = ?";
            $params[] = (int)$filters['class_id'];
        }

        if (!empty($filters['department_id'])) {
            $sql .= " AND d.`id` = ?";
            $params[] = (int)$filters['department_id'];
        }

        if (!empty($filters['enrollment_status']) && in_array($filters['enrollment_status'], ['approved', 'pending', 'rejected'], true)) {
            $sql .= " AND ce.`status` = ?";
            $params[] = $filters['enrollment_status'];
        }

        if (!empty($filters['account_status'])) {
            $acc = $filters['account_status'];
            if ($acc === 'active') {
                $sql .= " AND u.`status` = 'active' AND us.`id` IS NULL";
            } elseif ($acc === 'suspended') {
                $sql .= " AND (u.`status` = 'suspended' OR us.`id` IS NOT NULL)";
            } elseif ($acc === 'pending_admin_approval') {
                $sql .= " AND u.`status` = 'pending_admin_approval'";
            }
        }

        if (!empty($filters['search'])) {
            $rawSearch = trim((string)$filters['search']);
            $fullWildcard = '%' . $rawSearch . '%';
            $sql .= " AND (u.`name` LIKE ? OR u.`username` LIKE ? OR sp.`roll_no` LIKE ? OR u.`email` LIKE ? OR fc.`name` LIKE ? OR fc.`class_code` LIKE ? OR fg.`title` LIKE ? OR fg.`group_code` LIKE ?)";
            for ($i = 0; $i < 8; $i++) {
                $params[] = $fullWildcard;
            }
        }

        $sql .= " GROUP BY u.`id`, fc.`id` ORDER BY ce.`created_at` DESC";

        $countSql = "SELECT COUNT(*) FROM ({$sql}) AS total_subquery";
        $total = (int)Database::fetchColumn($countSql, $params);

        $sql .= " LIMIT {$perPage} OFFSET {$offset}";
        $items = Database::fetchAll($sql, $params);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int)ceil($total / $perPage),
        ];
    }
}
