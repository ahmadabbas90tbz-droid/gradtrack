<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Services\EmailQueueService;
use RuntimeException;
use Throwable;

/**
 * SupervisorTransferService
 *
 * Implements Supervisor Class Transfer, Offboarding, and Academic Data Preservation.
 *
 * Key Architectural Rules:
 * 1. Active classes MUST be transferred to an authorized active supervisor before offboarding.
 * 2. Completed classes remain historically associated with the original supervisor.
 * 3. Removing/offboarding a supervisor NEVER deletes students, classes, projects, proposals,
 *    submissions, tasks, progress reports, grades, or historical audit logs.
 * 4. Students do NOT get suspended when a supervisor is offboarded.
 * 5. Class invitation links are refreshed so the new supervisor owns future student enrollments.
 */
class SupervisorTransferService
{
    /**
     * Get a comprehensive academic summary of a supervisor's responsibilities:
     * active classes, completed classes, student groups, co-supervisor assignments,
     * and offboarding readiness.
     *
     * @param int $supervisorId
     * @return array
     */
    public static function getSupervisorAcademicSummary(int $supervisorId): array
    {
        $supervisor = Database::fetchOne(
            "SELECT u.`id`, u.`name`, u.`email`, u.`status`, u.`created_at`,
                    sp.`staff_code`, sp.`department_id`,
                    d.`name` AS `department_name`, d.`code` AS `department_code`
             FROM `users` u
             LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE u.`id` = ? AND u.`role` = 'supervisor'",
            [$supervisorId]
        );

        if (!$supervisor) {
            return [
                'success' => false,
                'message' => 'Supervisor account not found.'
            ];
        }

        // 1. Fetch all classes where this supervisor is Primary Supervisor
        $primaryClassesRaw = Database::fetchAll(
            "SELECT fc.`id`, fc.`name`, fc.`class_code`, fc.`academic_program`, fc.`semester`,
                    fc.`academic_session`, fc.`section`, fc.`status` AS `class_status`,
                    fc.`department_id`, fc.`cohort_id`, fc.`created_at`,
                    d.`name` AS `department_name`, d.`code` AS `department_code`,
                    c.`label` AS `cohort_label`, c.`academic_year`
             FROM `fyp_classes` fc
             LEFT JOIN `departments` d ON fc.`department_id` = d.`id`
             LEFT JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
             WHERE fc.`primary_supervisor_id` = ?
             ORDER BY fc.`created_at` DESC",
            [$supervisorId]
        );

        $primaryClasses = [];
        $activeClassesCount = 0;
        $completedClassesCount = 0;
        $totalOngoingProjects = 0;
        $totalCompletedProjects = 0;
        $totalEnrolledStudents = 0;
        $totalGroupsCount = 0;

        foreach ($primaryClassesRaw as $cl) {
            $classId = (int)$cl['id'];

            // Enrolled approved students in this class
            $enrolledCount = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `class_enrollments` WHERE `class_id` = ? AND `status` = 'approved'",
                [$classId]
            );

            // Group metrics
            $groups = Database::fetchAll(
                "SELECT `id`, `group_code`, `title`, `status` FROM `fyp_groups` WHERE `class_id` = ?",
                [$classId]
            );
            $totalClassGroups = count($groups);

            $ongoingGroupsCount = 0;
            $completedGroupsCount = 0;

            foreach ($groups as $g) {
                // Check if documentation is unapproved or pending review/revision
                $thesisStatus = Database::fetchColumn(
                    "SELECT `status` FROM `thesis_submissions` WHERE `group_id` = ?",
                    [(int)$g['id']]
                );

                $isGroupCompleted = in_array($g['status'], ['completed', 'archived'], true);
                // If a documentation exists but is not approved, or if project is active with unapproved documentation, it is ongoing
                if ($thesisStatus && $thesisStatus !== 'approved') {
                    $isGroupCompleted = false;
                }

                if ($isGroupCompleted) {
                    $completedGroupsCount++;
                } else {
                    $ongoingGroupsCount++;
                }
            }

            // Co-Supervisors on this class
            $coSupervisors = Database::fetchAll(
                "SELECT cs.`id` AS `assignment_id`, cs.`supervisor_id`, cs.`role`, cs.`status` AS `assignment_status`,
                        u.`name` AS `supervisor_name`, u.`email` AS `supervisor_email`, sp.`staff_code`
                 FROM `class_supervisors` cs
                 JOIN `users` u ON cs.`supervisor_id` = u.`id`
                 LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE cs.`class_id` = ? AND cs.`supervisor_id` != ? AND cs.`status` = 'active'",
                [$classId, $supervisorId]
            );

            // A class is an "Active Responsibility" if:
            // - The class status is 'active' AND (it has ongoing groups OR it has enrolled students OR total groups == 0)
            // It is considered "Completed" if:
            // - Class status is 'archived' OR (totalClassGroups > 0 AND ongoingGroupsCount === 0)
            $isCompleted = ($cl['class_status'] === 'archived') || ($totalClassGroups > 0 && $ongoingGroupsCount === 0);
            $isActiveResponsibility = !$isCompleted;

            if ($isActiveResponsibility) {
                $activeClassesCount++;
            } else {
                $completedClassesCount++;
            }

            $totalOngoingProjects += $ongoingGroupsCount;
            $totalCompletedProjects += $completedGroupsCount;
            $totalEnrolledStudents += $enrolledCount;
            $totalGroupsCount += $totalClassGroups;

            $cl['enrolled_count'] = $enrolledCount;
            $cl['total_groups'] = $totalClassGroups;
            $cl['ongoing_groups'] = $ongoingGroupsCount;
            $cl['completed_groups'] = $completedGroupsCount;
            $cl['is_completed'] = $isCompleted;
            $cl['is_active_responsibility'] = $isActiveResponsibility;
            $cl['co_supervisors'] = $coSupervisors;

            $primaryClasses[] = $cl;
        }

        // 2. Fetch classes where this supervisor is an active Co-Supervisor
        $coSupervisorClasses = Database::fetchAll(
            "SELECT cs.`id` AS `assignment_id`, cs.`class_id`, cs.`role`, cs.`status` AS `assignment_status`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_session`, fc.`primary_supervisor_id`,
                    p.`name` AS `primary_supervisor_name`, p.`email` AS `primary_supervisor_email`
             FROM `class_supervisors` cs
             JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
             JOIN `users` p ON fc.`primary_supervisor_id` = p.`id`
             WHERE cs.`supervisor_id` = ? AND cs.`status` = 'active'",
            [$supervisorId]
        );

        $coSupervisorAssignmentsCount = count($coSupervisorClasses);

        // 3. Evaluate Offboarding Readiness
        $canOffboard = true;
        $blockingReasons = [];

        if ($activeClassesCount > 0) {
            $canOffboard = false;
            $blockingReasons[] = "Supervisor offboarding cannot be completed because this Supervisor has {$activeClassesCount} active FYP class(es). Please transfer all ongoing classes to another authorized Supervisor before proceeding.";
        }

        if ($coSupervisorAssignmentsCount > 0) {
            $canOffboard = false;
            $blockingReasons[] = "This Supervisor is currently assigned as an active Co-Supervisor on {$coSupervisorAssignmentsCount} class(es). Please revoke or reassign these co-supervisor assignments before offboarding.";
        }

        return [
            'success' => true,
            'supervisor' => $supervisor,
            'primary_classes' => $primaryClasses,
            'co_supervisor_classes' => $coSupervisorClasses,
            'metrics' => [
                'total_assigned_classes' => count($primaryClasses),
                'active_classes_count' => $activeClassesCount,
                'completed_classes_count' => $completedClassesCount,
                'total_students' => $totalEnrolledStudents,
                'total_fyp_groups' => $totalGroupsCount,
                'active_projects_count' => $totalOngoingProjects,
                'completed_projects_count' => $totalCompletedProjects,
                'co_supervisor_assignments_count' => $coSupervisorAssignmentsCount,
            ],
            'offboarding_readiness' => [
                'can_offboard' => $canOffboard,
                'blocking_reasons' => $blockingReasons,
            ],
        ];
    }

    /**
     * Get eligible replacement supervisors for a specific class.
     * Highlights existing Co-Supervisors of the class for direct promotion to Primary.
     *
     * @param int $classId
     * @param int $currentSupervisorId
     * @return array
     */
    public static function getEligibleTransferSupervisors(int $classId, int $currentSupervisorId): array
    {
        // Fetch class department and cohort
        $class = Database::fetchOne(
            "SELECT `id`, `name`, `department_id`, `cohort_id` FROM `fyp_classes` WHERE `id` = ?",
            [$classId]
        );

        if (!$class) {
            return [];
        }

        // Fetch all active, approved supervisors excluding current supervisor
        $supervisors = Database::fetchAll(
            "SELECT u.`id`, u.`name`, u.`email`, u.`status`,
                    sp.`staff_code`, sp.`department_id`,
                    d.`name` AS `department_name`, d.`code` AS `department_code`,
                    (SELECT COUNT(*) FROM `fyp_classes` fc WHERE fc.`primary_supervisor_id` = u.`id` AND fc.`status` = 'active') AS `active_classes_count`,
                    (SELECT COUNT(*) FROM `class_supervisors` cs WHERE cs.`class_id` = ? AND cs.`supervisor_id` = u.`id` AND cs.`status` = 'active') AS `is_co_supervisor`
             FROM `users` u
             JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE u.`role` = 'supervisor' AND u.`status` = 'active' AND u.`id` != ?
             ORDER BY `is_co_supervisor` DESC, u.`name` ASC",
            [$classId, $currentSupervisorId]
        );

        return array_map(function ($s) {
            $s['is_co_supervisor'] = ((int)$s['is_co_supervisor']) > 0;
            return $s;
        }, $supervisors);
    }

    /**
     * Transfer an academic class to a new Primary Supervisor.
     *
     * Preserves:
     * - Student Accounts & Profiles
     * - Enrollments
     * - Groups & Memberships
     * - Proposals, Versions, Reviews, Approvals
     * - Tasks, Submissions, Grades, Progress Reports
     * - Chat history & Audit logs
     *
     * Updates:
     * - fyp_classes.primary_supervisor_id
     * - fyp_groups.supervisor_id (for ongoing groups)
     * - Promotes co-supervisor if applicable
     * - Refreshes student invitation tokens
     * - Notifies new supervisor & enrolled students
     * - Records transfer history & audit log
     *
     * @param int $classId
     * @param int $newSupervisorId
     * @param int $adminId
     * @param string $reason
     * @param string $effectiveDate
     * @param string|null $notes
     * @return array
     */
    public static function transferClass(
        int $classId,
        int $newSupervisorId,
        int $adminId,
        string $reason,
        string $effectiveDate,
        ?string $notes = null
    ): array {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A transfer reason is required (e.g., Supervisor Resignation, Retirement, Reallocation).'];
        }

        $effectiveDate = trim($effectiveDate);
        if (empty($effectiveDate)) {
            $effectiveDate = date('Y-m-d');
        }

        // 1. Fetch class details
        $class = Database::fetchOne(
            "SELECT fc.`id`, fc.`name`, fc.`class_code`, fc.`primary_supervisor_id`,
                    fc.`department_id`, fc.`cohort_id`, fc.`academic_session`, fc.`semester`,
                    old_sup.`name` AS `old_supervisor_name`, old_sup.`email` AS `old_supervisor_email`
             FROM `fyp_classes` fc
             JOIN `users` old_sup ON fc.`primary_supervisor_id` = old_sup.`id`
             WHERE fc.`id` = ?",
            [$classId]
        );

        if (!$class) {
            return ['success' => false, 'message' => 'Class record not found.'];
        }

        $oldSupervisorId = (int)$class['primary_supervisor_id'];

        if ($oldSupervisorId === $newSupervisorId) {
            return ['success' => false, 'message' => 'The selected new Supervisor is already the Primary Supervisor of this class.'];
        }

        // 2. Validate new supervisor
        $newSupervisor = Database::fetchOne(
            "SELECT u.`id`, u.`name`, u.`email`, u.`status`, sp.`staff_code`
             FROM `users` u
             JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             WHERE u.`id` = ? AND u.`role` = 'supervisor'",
            [$newSupervisorId]
        );

        if (!$newSupervisor) {
            return ['success' => false, 'message' => 'New supervisor record was not found.'];
        }

        if ($newSupervisor['status'] !== 'active') {
            return [
                'success' => false,
                'message' => "The selected replacement supervisor ({$newSupervisor['name']}) is {$newSupervisor['status']}. Only active supervisors can receive class transfers."
            ];
        }

        // Check if new supervisor was already a Co-Supervisor on this class
        $existingCoSup = Database::fetchOne(
            "SELECT `id`, `role` FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ?",
            [$classId, $newSupervisorId]
        );
        $isCoSupervisorPromotion = !empty($existingCoSup);

        // Fetch affected counts for transfer audit
        $enrolledStudents = Database::fetchAll(
            "SELECT ce.`student_id`, u.`name`, u.`email`
             FROM `class_enrollments` ce
             JOIN `users` u ON ce.`student_id` = u.`id`
             WHERE ce.`class_id` = ? AND ce.`status` = 'approved'",
            [$classId]
        );
        $enrolledStudentsCount = count($enrolledStudents);

        $activeGroups = Database::fetchAll(
            "SELECT `id`, `group_code`, `title` FROM `fyp_groups` WHERE `class_id` = ? AND `status` NOT IN ('completed', 'archived')",
            [$classId]
        );
        $activeGroupsCount = count($activeGroups);

        Database::beginTransaction();
        try {
            // 3. Ensure new supervisor has authorization for this cohort in supervisor_cohorts
            $hasCohortScope = (bool)Database::fetchColumn(
                "SELECT 1 FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?",
                [$newSupervisorId, (int)$class['cohort_id']]
            );
            if (!$hasCohortScope) {
                Database::execute(
                    "INSERT INTO `supervisor_cohorts` (`supervisor_id`, `cohort_id`, `granted_by`, `created_at`)
                     VALUES (?, ?, ?, UTC_TIMESTAMP())",
                    [$newSupervisorId, (int)$class['cohort_id'], $adminId]
                );
            }

            // 4. Update primary supervisor on the class
            Database::execute(
                "UPDATE `fyp_classes` SET `primary_supervisor_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$newSupervisorId, $classId]
            );

            // 5. Update supervisor_id on active/ongoing groups in this class
            // Historical completed groups remain associated with their original supervisor
            if (!empty($activeGroups)) {
                $groupClause = implode(',', array_map(fn($g) => (int)$g['id'], $activeGroups));
                Database::execute(
                    "UPDATE `fyp_groups` SET `supervisor_id` = ?, `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` IN ({$groupClause})",
                    [$newSupervisorId]
                );
            }

            // 6. Handle Co-Supervisor records for this class
            if ($isCoSupervisorPromotion) {
                // If the new primary supervisor was previously listed as co-supervisor, clean up the junction row
                Database::execute(
                    "DELETE FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ?",
                    [$classId, $newSupervisorId]
                );
            }

            // Ensure old supervisor is not left as co-supervisor on this class
            Database::execute(
                "DELETE FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ?",
                [$classId, $oldSupervisorId]
            );

            // 7. Refresh Class Invitation Links
            // Deactivate old active invitation tokens
            Database::execute(
                "UPDATE `class_invitations` SET `is_active` = 0, `revoked_at` = UTC_TIMESTAMP()
                 WHERE `class_id` = ? AND `is_active` = 1",
                [$classId]
            );

            // Generate fresh authorized class invitation link under the new supervisor
            $newInvitationToken = bin2hex(random_bytes(32));
            Database::execute(
                "INSERT INTO `class_invitations` (`class_id`, `token`, `created_by`, `invitation_type`, `is_active`, `created_at`)
                 VALUES (?, ?, ?, 'student', 1, UTC_TIMESTAMP())",
                [$classId, $newInvitationToken, $newSupervisorId]
            );

            // 8. Record transfer history in supervisor_class_transfers
            Database::execute(
                "INSERT INTO `supervisor_class_transfers`
                 (`class_id`, `previous_supervisor_id`, `new_supervisor_id`, `transferred_by_admin_id`,
                  `transfer_reason`, `effective_date`, `transfer_notes`,
                  `previous_role`, `new_role`, `transferred_groups_count`, `transferred_students_count`, `created_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'primary', 'primary', ?, ?, UTC_TIMESTAMP())",
                [
                    $classId,
                    $oldSupervisorId,
                    $newSupervisorId,
                    $adminId,
                    $reason,
                    $effectiveDate,
                    $notes,
                    $activeGroupsCount,
                    $enrolledStudentsCount,
                ]
            );
            $transferId = (int)Database::lastInsertId();

            // 9. Record system audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CLASS_SUPERVISOR_TRANSFERRED', 'fyp_classes', ?, ?, ?)",
                [
                    $adminId,
                    $classId,
                    json_encode([
                        'class_id' => $classId,
                        'class_name' => $class['name'],
                        'previous_supervisor_id' => $oldSupervisorId,
                        'previous_supervisor_name' => $class['old_supervisor_name'],
                        'new_supervisor_id' => $newSupervisorId,
                        'new_supervisor_name' => $newSupervisor['name'],
                        'is_co_supervisor_promotion' => $isCoSupervisorPromotion,
                        'reason' => $reason,
                        'effective_date' => $effectiveDate,
                        'active_groups_count' => $activeGroupsCount,
                        'enrolled_students_count' => $enrolledStudentsCount,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // 10. Post-Commit Asynchronous Notifications
            self::dispatchTransferNotifications(
                $class,
                $newSupervisor,
                $reason,
                $effectiveDate,
                $newInvitationToken,
                $activeGroupsCount,
                $enrolledStudents
            );

            return [
                'success' => true,
                'message' => "Class '{$class['name']}' successfully transferred to {$newSupervisor['name']}. All student records and project histories remain preserved.",
                'transfer_id' => $transferId,
                'is_co_supervisor_promotion' => $isCoSupervisorPromotion,
            ];
        } catch (Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[SupervisorTransferService] Class transfer failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Database error during class transfer: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Revoke or remove a departing supervisor from a co-supervisor assignment on another class.
     * Remove / revoke a co-supervisor assignment from an academic class.
     * Supports both Admin and Primary Supervisor authorization.
     *
     * Academic Policy:
     * - Co-supervisor is NEVER permanently deleted from the database.
     * - Only the selected class assignment is revoked (status = 'revoked').
     * - Any other class assignments and independent roles remain 100% active.
     * - Historical proposals, documentation approvals, task reviews, grades, and chat logs are preserved.
     * - Ongoing groups in this class where supervisor_id was the co-supervisor are reassigned to Primary Supervisor.
     * - Full audit history is logged into co_supervisor_removal_history and audit_logs.
     * - Email and in-app notifications are dispatched via EmailQueueService and notifications.
     *
     * @param int $classId
     * @param int $coSupervisorId
     * @param int $removedByUserId
     * @param string $removerRole 'admin' or 'primary_supervisor'
     * @param string $reason Mandatory written explanation
     * @return array
     */
    public static function removeCoSupervisorAssignment(
        int $classId,
        int $coSupervisorId,
        int $removedByUserId,
        string $removerRole = 'admin',
        string $reason = ''
    ): array {
        $reason = trim($reason);
        if (empty($reason) || strlen($reason) < 3) {
            return [
                'success' => false,
                'message' => 'A valid written reason for removal is mandatory (minimum 3 characters). Whitespace-only reasons are not accepted.'
            ];
        }

        if ($classId <= 0 || $coSupervisorId <= 0 || $removedByUserId <= 0) {
            return ['success' => false, 'message' => 'Invalid parameters provided for co-supervisor removal.'];
        }

        // 1. Fetch class details
        $class = Database::fetchOne(
            "SELECT fc.*, u.`name` AS `primary_supervisor_name`, u.`email` AS `primary_supervisor_email`
             FROM `fyp_classes` fc
             JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
             WHERE fc.`id` = ?",
            [$classId]
        );
        if (!$class) {
            return ['success' => false, 'message' => 'Academic class not found.'];
        }

        // 2. Fetch remover user details
        $remover = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?",
            [$removedByUserId]
        );
        if (!$remover) {
            return ['success' => false, 'message' => 'Requesting user account not found.'];
        }

        // 3. Authorization check
        $normalizedRole = ($removerRole === 'admin' || $remover['role'] === 'admin') ? 'admin' : 'primary_supervisor';

        if ($normalizedRole === 'primary_supervisor') {
            if (!ClassService::isPrimarySupervisorOfClass($removedByUserId, $classId)) {
                return [
                    'success' => false,
                    'message' => 'Unauthorized: Only the assigned Primary Supervisor or an Administrator can remove a Co-Supervisor from this class.'
                ];
            }
        } elseif ($normalizedRole === 'admin') {
            if ($remover['role'] !== 'admin' || ($remover['status'] ?? '') !== 'active') {
                return [
                    'success' => false,
                    'message' => 'Unauthorized: Administrator privileges are required to perform institutional co-supervisor removal.'
                ];
            }
        }

        // 4. Cannot remove Primary Supervisor
        if ((int)$class['primary_supervisor_id'] === $coSupervisorId) {
            return [
                'success' => false,
                'message' => 'Cannot remove the Primary Supervisor from the class. Use class transfer to reassign the Primary Supervisor.'
            ];
        }

        // 5. Fetch co-supervisor assignment record
        $assignment = Database::fetchOne(
            "SELECT cs.*, u.`name` AS `co_supervisor_name`, u.`email` AS `co_supervisor_email`, u.`status` AS `user_status`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ? AND cs.`supervisor_id` = ?",
            [$classId, $coSupervisorId]
        );

        if (!$assignment) {
            return ['success' => false, 'message' => 'Co-supervisor assignment not found for this class.'];
        }

        if ($assignment['role'] === 'primary') {
            return [
                'success' => false,
                'message' => 'The selected faculty member is listed with primary supervisor status on this class and cannot be removed as a co-supervisor.'
            ];
        }

        if ($assignment['status'] === 'revoked') {
            return [
                'success' => false,
                'message' => 'This Co-Supervisor assignment has already been revoked from this class.'
            ];
        }

        $previousStatus = $assignment['status'];

        Database::beginTransaction();
        try {
            // A. Update assignment in class_supervisors to 'revoked'
            Database::execute(
                "UPDATE `class_supervisors`
                 SET `status` = 'revoked',
                     `revoked_by` = ?,
                     `revoked_at` = UTC_TIMESTAMP(),
                     `revocation_reason` = ?,
                     `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ? AND `status` != 'revoked'",
                [$removedByUserId, $reason, (int)$assignment['id']]
            );

            // B. Reassign any active/ongoing groups in this class where supervisor_id was the co-supervisor
            // to the Primary Supervisor to prevent unauthorized access via fg.supervisor_id
            Database::execute(
                "UPDATE `fyp_groups`
                 SET `supervisor_id` = ?, `updated_at` = UTC_TIMESTAMP()
                 WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` NOT IN ('completed', 'archived')",
                [(int)$class['primary_supervisor_id'], $classId, $coSupervisorId]
            );

            // C. Insert permanent audit record in co_supervisor_removal_history
            Database::execute(
                "INSERT INTO `co_supervisor_removal_history`
                 (`class_id`, `co_supervisor_id`, `removed_by_user_id`, `removed_by_role`, `removal_reason`, `previous_status`, `new_status`, `removed_at`)
                 VALUES (?, ?, ?, ?, ?, ?, 'revoked', UTC_TIMESTAMP())",
                [
                    $classId,
                    $coSupervisorId,
                    $removedByUserId,
                    $normalizedRole,
                    $reason,
                    $previousStatus
                ]
            );

            // D. Insert into audit_logs
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'CO_SUPERVISOR_REVOKED', 'class_supervisors', ?, ?, ?)",
                [
                    $removedByUserId,
                    (int)$assignment['id'],
                    json_encode([
                        'class_id' => $classId,
                        'class_code' => $class['class_code'],
                        'class_name' => $class['name'],
                        'co_supervisor_id' => $coSupervisorId,
                        'co_supervisor_name' => $assignment['co_supervisor_name'],
                        'co_supervisor_email' => $assignment['co_supervisor_email'],
                        'removed_by_user_id' => $removedByUserId,
                        'removed_by_name' => $remover['name'],
                        'removed_by_role' => $normalizedRole,
                        'removal_reason' => $reason,
                        'previous_status' => $previousStatus,
                        'new_status' => 'revoked',
                        'primary_supervisor_id' => (int)$class['primary_supervisor_id'],
                    ], JSON_UNESCAPED_SLASHES),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // E. Dispatch Notifications & Emails
            self::dispatchCoSupervisorRemovalNotifications(
                $class,
                $assignment,
                $remover,
                $normalizedRole,
                $reason
            );

            return [
                'success' => true,
                'message' => "Co-Supervisor {$assignment['co_supervisor_name']} has been successfully removed from '{$class['name']}'."
            ];
        } catch (Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[SupervisorTransferService] Error removing co-supervisor: " . $e->getMessage());
            return ['success' => false, 'message' => 'Error removing co-supervisor assignment: ' . $e->getMessage()];
        }
    }

    /**
     * Dispatch email and in-app notifications upon Co-Supervisor removal.
     */
    private static function dispatchCoSupervisorRemovalNotifications(
        array $class,
        array $assignment,
        array $remover,
        string $removerRole,
        string $reason
    ): void {
        $className = $class['name'];
        $classCode = $class['class_code'];
        $academicSession = $class['academic_session'] ?? 'Current Session';
        $coSupervisorId = (int)$assignment['supervisor_id'];
        $coSupervisorName = $assignment['co_supervisor_name'];
        $coSupervisorEmail = $assignment['co_supervisor_email'];
        $primarySupervisorId = (int)$class['primary_supervisor_id'];
        $primarySupervisorName = $class['primary_supervisor_name'];
        $primarySupervisorEmail = $class['primary_supervisor_email'];
        $removerName = $remover['name'];
        $removerTitle = ($removerRole === 'admin') ? 'University Administration' : 'Primary Supervisor ' . $removerName;
        $effectiveDate = date('M d, Y');

        // 1. In-App Notification to Removed Co-Supervisor
        try {
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                 VALUES (?, 'co_supervisor_revoked', ?, ?, ?, UTC_TIMESTAMP())",
                [
                    $coSupervisorId,
                    "Class Assignment Revoked: {$className}",
                    "Your assignment as Co-Supervisor for '{$className}' ({$classCode}) has been revoked by {$removerTitle} effective {$effectiveDate}. Reason: {$reason}. Your faculty account, historical reviews, student records, projects, and assignments to other classes remain completely active and unchanged.",
                    (int)$class['id']
                ]
            );
        } catch (Throwable $e) {
            Logger::error("[SupervisorTransferService] Co-supervisor in-app notification error: " . $e->getMessage());
        }

        // 2. Email Notification to Removed Co-Supervisor
        $supSubject = "GradTrack — Notice: Co-Supervisor Assignment Revoked for {$className}";
        $supHtml = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 24px;'>
                    <h2 style='color: #1a56db; margin: 0;'>GradTrack</h2>
                    <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Academic Faculty Notification</p>
                </div>
                <p>Dear <strong>" . htmlspecialchars($coSupervisorName, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>This is an official academic notice informing you that your assignment as <strong>Co-Supervisor</strong> has been revoked for the following class:</p>
                <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin: 20px 0;'>
                    <p style='margin: 0 0 8px 0;'><strong>Class Name:</strong> " . htmlspecialchars($className, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($classCode, ENT_QUOTES, 'UTF-8') . "</code>)</p>
                    <p style='margin: 0 0 8px 0;'><strong>Academic Session:</strong> " . htmlspecialchars($academicSession, ENT_QUOTES, 'UTF-8') . "</p>
                    <p style='margin: 0 0 8px 0;'><strong>Primary Supervisor:</strong> " . htmlspecialchars($primarySupervisorName, ENT_QUOTES, 'UTF-8') . "</p>
                    <p style='margin: 0 0 8px 0;'><strong>Action Performed By:</strong> " . htmlspecialchars($removerTitle, ENT_QUOTES, 'UTF-8') . "</p>
                    <p style='margin: 0 0 8px 0;'><strong>Effective Date:</strong> " . htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') . "</p>
                    <p style='margin: 0;'><strong>Reason for Removal:</strong> " . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . "</p>
                </div>
                <div style='background-color: #ecfdf5; border-left: 4px solid #10b981; padding: 14px; margin: 20px 0; border-radius: 4px;'>
                    <strong style='color: #065f46;'>Academic Record & Account Reassurance:</strong>
                    <p style='color: #047857; margin: 6px 0 0; font-size: 0.92rem;'>
                        Your faculty account remains fully active. All your historical reviews, student assessments, feedback, and approvals for this class are permanently preserved. Assignments to other classes are completely unaffected.
                    </p>
                </div>
                <p style='font-size: 0.88rem; color: #64748b;'>If you have questions regarding this change, please contact your department chair or university academic administration.</p>
            </div>
        ";
        $supPlain = "Dear {$coSupervisorName},\n\nYour assignment as Co-Supervisor for {$className} ({$classCode}) has been revoked by {$removerTitle} effective {$effectiveDate}.\n\nReason: {$reason}\n\nReassurance: Your faculty account, historical reviews, student records, and assignments to other classes remain active and unchanged.\n\nGradTrack FYP System";

        try {
            EmailQueueService::enqueue(
                'co_supervisor_removed',
                $coSupervisorId,
                $coSupervisorEmail,
                $supSubject,
                $supHtml,
                $supPlain,
                "cs-revoked-{$class['id']}-{$coSupervisorId}-" . time()
            );
        } catch (Throwable $e) {
            Logger::error("[SupervisorTransferService] Failed to queue removal email to co-supervisor: " . $e->getMessage());
        }

        // 3. Primary Supervisor Notification (when Admin performs removal)
        if ($removerRole === 'admin') {
            try {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'co_supervisor_removed_by_admin', ?, ?, ?, UTC_TIMESTAMP())",
                    [
                        $primarySupervisorId,
                        "Co-Supervisor Removed: {$className}",
                        "University Administrator {$removerName} has removed Co-Supervisor {$coSupervisorName} from your class '{$className}' effective {$effectiveDate}. Reason: {$reason}.",
                        (int)$class['id']
                    ]
                );
            } catch (Throwable $e) {
                Logger::error("[SupervisorTransferService] Primary supervisor in-app notification error: " . $e->getMessage());
            }

            $psSubject = "GradTrack — Administrative Notice: Co-Supervisor Removed from {$className}";
            $psHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <div style='text-align: center; margin-bottom: 24px;'>
                        <h2 style='color: #1a56db; margin: 0;'>GradTrack</h2>
                        <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Primary Supervisor Academic Notice</p>
                    </div>
                    <p>Dear <strong>" . htmlspecialchars($primarySupervisorName, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>University Administrator <strong>" . htmlspecialchars($removerName, ENT_QUOTES, 'UTF-8') . "</strong> has removed a Co-Supervisor from your FYP class:</p>
                    <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin: 20px 0;'>
                        <p style='margin: 0 0 8px 0;'><strong>Removed Co-Supervisor:</strong> " . htmlspecialchars($coSupervisorName, ENT_QUOTES, 'UTF-8') . "</p>
                        <p style='margin: 0 0 8px 0;'><strong>Class:</strong> " . htmlspecialchars($className, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($classCode, ENT_QUOTES, 'UTF-8') . "</code>)</p>
                        <p style='margin: 0 0 8px 0;'><strong>Effective Date:</strong> " . htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') . "</p>
                        <p style='margin: 0;'><strong>Reason:</strong> " . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . "</p>
                    </div>
                    <p style='font-size: 0.9rem; color: #64748b;'>All past academic contributions, proposal approvals, and task submissions remain securely preserved.</p>
                </div>
            ";
            $psPlain = "Dear {$primarySupervisorName},\n\nAdministrator {$removerName} has removed Co-Supervisor {$coSupervisorName} from your class {$className}.\n\nReason: {$reason}\nEffective Date: {$effectiveDate}\n\nGradTrack FYP System";

            try {
                EmailQueueService::enqueue(
                    'primary_sup_co_sup_removed',
                    $primarySupervisorId,
                    $primarySupervisorEmail,
                    $psSubject,
                    $psHtml,
                    $psPlain,
                    "ps-notify-cs-revoked-{$class['id']}-{$coSupervisorId}-" . time()
                );
            } catch (Throwable $e) {
                Logger::error("[SupervisorTransferService] Failed to queue email to primary supervisor: " . $e->getMessage());
            }
        }

        // 4. Admin In-App Notifications (when Primary Supervisor performs removal)
        if ($removerRole === 'primary_supervisor') {
            try {
                $admins = Database::fetchAll("SELECT `id` FROM `users` WHERE `role` = 'admin' AND `status` = 'active'");
                foreach ($admins as $adm) {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                         VALUES (?, 'co_supervisor_removed_by_primary', ?, ?, ?, UTC_TIMESTAMP())",
                        [
                            (int)$adm['id'],
                            "Co-Supervisor Removed: {$className}",
                            "Primary Supervisor {$removerName} has removed Co-Supervisor {$coSupervisorName} from class '{$className}' ({$classCode}). Reason: {$reason}.",
                            (int)$class['id']
                        ]
                    );
                }
            } catch (Throwable $e) {
                Logger::error("[SupervisorTransferService] Admin notification error: " . $e->getMessage());
            }
        }
    }

    /**
     * Get historical co-supervisor removal records for audit and transparency.
     *
     * @param int|null $classId Optional class filter
     * @param int|null $coSupervisorId Optional supervisor filter
     * @return array
     */
    public static function getCoSupervisorRemovalHistory(?int $classId = null, ?int $coSupervisorId = null): array
    {
        $sql = "
            SELECT csrh.*,
                   fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_session`,
                   co_sup.`name` AS `co_supervisor_name`, co_sup.`email` AS `co_supervisor_email`,
                   rem_u.`name` AS `remover_name`, rem_u.`email` AS `remover_email`,
                   prim_u.`name` AS `primary_supervisor_name`, prim_u.`email` AS `primary_supervisor_email`
            FROM `co_supervisor_removal_history` csrh
            JOIN `fyp_classes` fc ON csrh.`class_id` = fc.`id`
            JOIN `users` co_sup ON csrh.`co_supervisor_id` = co_sup.`id`
            JOIN `users` rem_u ON csrh.`removed_by_user_id` = rem_u.`id`
            LEFT JOIN `users` prim_u ON fc.`primary_supervisor_id` = prim_u.`id`
            WHERE 1=1
        ";
        $params = [];

        if ($classId !== null && $classId > 0) {
            $sql .= " AND csrh.`class_id` = ?";
            $params[] = $classId;
        }

        if ($coSupervisorId !== null && $coSupervisorId > 0) {
            $sql .= " AND (csrh.`co_supervisor_id` = ? OR csrh.`removed_by_user_id` = ?)";
            $params[] = $coSupervisorId;
            $params[] = $coSupervisorId;
        }

        $sql .= " ORDER BY csrh.`removed_at` DESC";

        try {
            return Database::fetchAll($sql, $params);
        } catch (Throwable $e) {
            Logger::error("[SupervisorTransferService] Error fetching removal history: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Offboard a Supervisor who is permanently leaving the university.
     *
     * Rules:
     * - All active FYP classes MUST have been transferred.
     * - All co-supervisor assignments MUST have been removed.
     * - Completed classes remain historically preserved and linked to this supervisor.
     * - Supervisor status is updated to 'offboarded'.
     * - Active sessions are terminated (session_salt changed).
     * - Enrolled students remain active through their replacement supervisor.
     * - Permanent deletion remains disabled.
     *
     * @param int $supervisorId
     * @param int $adminId
     * @param string $reason
     * @param string|null $notes
     * @return array
     */
    public static function offboardSupervisor(int $supervisorId, int $adminId, string $reason, ?string $notes = null): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A mandatory offboarding reason is required (e.g. Resignation, Retirement, Institutional Transfer).'];
        }

        // Check offboarding readiness
        $summary = self::getSupervisorAcademicSummary($supervisorId);
        if (!$summary['success']) {
            return $summary;
        }

        if (!$summary['offboarding_readiness']['can_offboard']) {
            $msg = implode(' ', $summary['offboarding_readiness']['blocking_reasons']);
            return ['success' => false, 'message' => $msg];
        }

        $supervisor = $summary['supervisor'];
        $completedClassesCount = (int)$summary['metrics']['completed_classes_count'];
        $completedProjectsCount = (int)$summary['metrics']['completed_projects_count'];

        // Count past transferred classes where this supervisor was previous_supervisor
        $transferredClassesCount = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT `class_id`) FROM `supervisor_class_transfers` WHERE `previous_supervisor_id` = ?",
            [$supervisorId]
        );

        Database::beginTransaction();
        try {
            // 1. Update user account status to 'offboarded' and rotate session salt to terminate active sessions
            $newSalt = bin2hex(random_bytes(16));
            Database::execute(
                "UPDATE `users` SET `status` = 'offboarded', `session_salt` = ?, `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$newSalt, $supervisorId]
            );

            // 2. Insert into supervisor_offboarding_history
            Database::execute(
                "INSERT INTO `supervisor_offboarding_history`
                 (`supervisor_id`, `offboarded_by_admin_id`, `reason`, `notes`,
                  `completed_classes_count`, `transferred_classes_count`, `completed_projects_count`, `offboarded_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                [
                    $supervisorId,
                    $adminId,
                    $reason,
                    $notes,
                    $completedClassesCount,
                    $transferredClassesCount,
                    $completedProjectsCount,
                ]
            );
            $historyId = (int)Database::lastInsertId();

            // 3. Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_OFFBOARDED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode([
                        'supervisor_name' => $supervisor['name'],
                        'supervisor_email' => $supervisor['email'],
                        'staff_code' => $supervisor['staff_code'],
                        'reason' => $reason,
                        'completed_classes_count' => $completedClassesCount,
                        'transferred_classes_count' => $transferredClassesCount,
                        'completed_projects_count' => $completedProjectsCount,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Supervisor {$supervisor['name']} has been successfully offboarded. Historical academic records ({$completedClassesCount} completed classes, {$completedProjectsCount} completed projects) are securely preserved.",
                'history_id' => $historyId,
            ];
        } catch (Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[SupervisorTransferService] Offboarding failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Database error during supervisor offboarding: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get class transfer history records.
     *
     * @param int $supervisorId Filter by supervisor (as either previous or new supervisor)
     * @param int $classId Filter by specific class
     * @return array
     */
    public static function getTransferHistory(int $supervisorId = 0, int $classId = 0): array
    {
        $sql = "
            SELECT sct.*,
                   fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_session`,
                   prev_sup.`name` AS `previous_supervisor_name`, prev_sup.`email` AS `previous_supervisor_email`,
                   new_sup.`name` AS `new_supervisor_name`, new_sup.`email` AS `new_supervisor_email`,
                   admin.`name` AS `admin_name`
            FROM `supervisor_class_transfers` sct
            JOIN `fyp_classes` fc ON sct.`class_id` = fc.`id`
            JOIN `users` prev_sup ON sct.`previous_supervisor_id` = prev_sup.`id`
            JOIN `users` new_sup ON sct.`new_supervisor_id` = new_sup.`id`
            JOIN `users` admin ON sct.`transferred_by_admin_id` = admin.`id`
            WHERE 1=1
        ";
        $params = [];

        if ($supervisorId > 0) {
            $sql .= " AND (sct.`previous_supervisor_id` = ? OR sct.`new_supervisor_id` = ?)";
            $params[] = $supervisorId;
            $params[] = $supervisorId;
        }

        if ($classId > 0) {
            $sql .= " AND sct.`class_id` = ?";
            $params[] = $classId;
        }

        $sql .= " ORDER BY sct.`created_at` DESC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Get offboarding history for a specific supervisor.
     *
     * @param int $supervisorId
     * @return array|null
     */
    public static function getOffboardingHistory(int $supervisorId): ?array
    {
        return Database::fetchOne(
            "SELECT soh.*, admin.`name` AS `admin_name`, admin.`email` AS `admin_email`
             FROM `supervisor_offboarding_history` soh
             JOIN `users` admin ON soh.`offboarded_by_admin_id` = admin.`id`
             WHERE soh.`supervisor_id` = ?
             ORDER BY soh.`offboarded_at` DESC LIMIT 1",
            [$supervisorId]
        );
    }

    /**
     * Send email and in-app notifications to the new supervisor and all affected students.
     */
    private static function dispatchTransferNotifications(
        array $class,
        array $newSupervisor,
        string $reason,
        string $effectiveDate,
        string $newInvitationToken,
        int $activeGroupsCount,
        array $enrolledStudents
    ): void {
        $baseUrl = rtrim((string)Config::get('app.url', 'http://localhost/gradtrack-localhost/public'), '/');
        $className = $class['name'];
        $classSession = $class['academic_session'] ?? '';
        $oldSupName = $class['old_supervisor_name'];
        $newSupName = $newSupervisor['name'];
        $newSupId = (int)$newSupervisor['id'];
        $classDashboardUrl = $baseUrl . '/supervisor/classes/' . $class['id'];
        $invitationUrl = $baseUrl . '/register?invitation_token=' . urlencode($newInvitationToken);
        $studentsCount = count($enrolledStudents);

        // 1. Notify New Supervisor
        // In-app notification
        try {
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                 VALUES (?, 'class_transfer_assigned', ?, ?, ?, UTC_TIMESTAMP())",
                [
                    $newSupId,
                    "New Class Assignment: {$className}",
                    "You have been assigned as Primary Supervisor for {$className} (transferred from {$oldSupName}) effective {$effectiveDate}. Total {$studentsCount} student(s) and {$activeGroupsCount} active FYP group(s).",
                    (int)$class['id']
                ]
            );
        } catch (Throwable $e) {
            Logger::error("[SupervisorTransferService] Failed to insert new supervisor in-app notification: " . $e->getMessage());
        }

        // Email to New Supervisor
        $supSubject = "GradTrack — FYP Class Transferred to You: {$className}";
        $supHtml = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 24px;'>
                    <h2 style='color: #1a56db; margin: 0;'>GradTrack</h2>
                    <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Academic Class Transfer Notice</p>
                </div>
                <p>Dear <strong>" . htmlspecialchars($newSupName, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>The University FYP Administration has assigned you as the <strong>Primary Supervisor</strong> for the following academic class:</p>
                <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin: 20px 0;'>
                    <table style='width: 100%; font-size: 0.95rem; border-collapse: collapse;'>
                        <tr><td style='color: #64748b; padding: 6px 0; width: 40%;'>Class Name:</td><td><strong>" . htmlspecialchars($className, ENT_QUOTES, 'UTF-8') . "</strong></td></tr>
                        <tr><td style='color: #64748b; padding: 6px 0;'>Academic Session:</td><td>" . htmlspecialchars($classSession, ENT_QUOTES, 'UTF-8') . "</td></tr>
                        <tr><td style='color: #64748b; padding: 6px 0;'>Previous Supervisor:</td><td>" . htmlspecialchars($oldSupName, ENT_QUOTES, 'UTF-8') . "</td></tr>
                        <tr><td style='color: #64748b; padding: 6px 0;'>Enrolled Students:</td><td>" . $studentsCount . " students</td></tr>
                        <tr><td style='color: #64748b; padding: 6px 0;'>Active FYP Groups:</td><td>" . $activeGroupsCount . " groups</td></tr>
                        <tr><td style='color: #64748b; padding: 6px 0;'>Effective Date:</td><td>" . htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') . "</td></tr>
                        <tr><td style='color: #64748b; padding: 6px 0;'>Transfer Reason:</td><td>" . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . "</td></tr>
                    </table>
                </div>
                <p>All student proposals, task assignments, progress submissions, and evaluation histories have been preserved and are now accessible under your supervisor workspace.</p>
                <div style='margin: 24px 0; text-align: center;'>
                    <a href='" . htmlspecialchars($classDashboardUrl, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: bold; display: inline-block;'>Access Class Workspace</a>
                </div>
                <div style='background-color: #eff6ff; border-left: 4px solid #3b82f6; padding: 12px; margin-top: 20px; font-size: 0.88rem; color: #1e40af;'>
                    <strong>New Student Enrollment Link:</strong><br>
                    Previous invitation links bound to the former supervisor have been safely rotated. Future students can join using:
                    <div style='word-break: break-all; margin-top: 6px; font-family: monospace;'>" . htmlspecialchars($invitationUrl, ENT_QUOTES, 'UTF-8') . "</div>
                </div>
            </div>
        ";
        $supPlain = "Dear {$newSupName},\n\nThe University FYP Administration has assigned you as Primary Supervisor for {$className} (transferred from {$oldSupName}) effective {$effectiveDate}.\nTotal Students: {$studentsCount}\nActive Groups: {$activeGroupsCount}\nReason: {$reason}\n\nAccess Class: {$classDashboardUrl}\nNew Student Invite Link: {$invitationUrl}\n";

        try {
            EmailQueueService::enqueue(
                'supervisor_class_transferred',
                $newSupId,
                $newSupervisor['email'],
                $supSubject,
                $supHtml,
                $supPlain,
                "class-transfer-sup-{$class['id']}-" . time()
            );
        } catch (Throwable $e) {
            Logger::error("[SupervisorTransferService] Failed to queue email to new supervisor: " . $e->getMessage());
        }

        // 2. Notify Enrolled Students
        $studentSubject = "GradTrack — Academic Notice: New Supervisor Assigned for {$className}";

        foreach ($enrolledStudents as $stu) {
            $stuId = (int)$stu['student_id'];
            $stuName = $stu['name'];
            $stuEmail = $stu['email'];

            // In-app notification
            try {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'class_supervisor_updated', ?, ?, ?, UTC_TIMESTAMP())",
                    [
                        $stuId,
                        "Supervisor Update: {$className}",
                        "Your FYP class has been assigned to a new Supervisor: {$newSupName} (effective {$effectiveDate}). Your project, group membership, completed tasks, submissions, and academic records remain unchanged.",
                        (int)$class['id']
                    ]
                );
            } catch (Throwable $e) {
                Logger::error("[SupervisorTransferService] Student in-app notification error: " . $e->getMessage());
            }

            // Email notification
            $stuHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <div style='text-align: center; margin-bottom: 24px;'>
                        <h2 style='color: #1a56db; margin: 0;'>GradTrack</h2>
                        <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Academic Notification</p>
                    </div>
                    <p>Dear <strong>" . htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>This is an official academic notice to inform you that your Final Year Project class <strong>" . htmlspecialchars($className, ENT_QUOTES, 'UTF-8') . "</strong> has been assigned to a new Primary Supervisor:</p>
                    <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin: 20px 0;'>
                        <p style='margin: 0 0 8px 0;'><strong>New Primary Supervisor:</strong> <span style='color: #1a56db; font-weight: bold;'>" . htmlspecialchars($newSupName, ENT_QUOTES, 'UTF-8') . "</span></p>
                        <p style='margin: 0 0 8px 0;'><strong>Former Supervisor:</strong> " . htmlspecialchars($oldSupName, ENT_QUOTES, 'UTF-8') . "</p>
                        <p style='margin: 0;'><strong>Effective Date:</strong> " . htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') . "</p>
                    </div>
                    <div style='background-color: #ecfdf5; border-left: 4px solid #10b981; padding: 14px; margin: 20px 0; border-radius: 4px;'>
                        <strong style='color: #065f46;'>Important Reassurance:</strong>
                        <p style='color: #047857; margin: 6px 0 0; font-size: 0.92rem;'>
                            Your student account, project proposal, group membership, weekly tasks, submissions, grades, and academic records remain <strong>100% active and unchanged</strong>. You do not need to re-register or resubmit any work.
                        </p>
                    </div>
                    <p style='font-size: 0.9rem; color: #64748b;'>You can continue your regular project activities by logging into your GradTrack student dashboard.</p>
                </div>
            ";
            $stuPlain = "Dear {$stuName},\n\nYour FYP class {$className} has been assigned to a new Primary Supervisor: {$newSupName} (effective {$effectiveDate}).\n\nImportant Reassurance: Your project, group membership, completed tasks, submissions, and academic records remain 100% unchanged. You do not need to register again.\n";

            try {
                EmailQueueService::enqueue(
                    'student_supervisor_transferred',
                    $stuId,
                    $stuEmail,
                    $studentSubject,
                    $stuHtml,
                    $stuPlain,
                    "class-transfer-stu-{$class['id']}-{$stuId}-" . time()
                );
            } catch (Throwable $e) {
                Logger::error("[SupervisorTransferService] Failed to queue email to student {$stuId}: " . $e->getMessage());
            }
        }
    }
}
