<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

class InvitationService
{
    /**
     * Generate a new unpredictable cryptographically secure invitation token for a class.
     * Supports both 'student' enrollment and 'supervisor' co-supervisor invitations.
     * Deactivates any previous active invitation of the specified type for this class.
     */
    public static function generateInvitation(int $classId, int $supervisorId, ?string $expiresAt = null, string $type = 'student'): array
    {
        $type = in_array($type, ['student', 'supervisor'], true) ? $type : 'student';

        // Enforce authorization
        $class = Database::fetchOne(
            "SELECT `id`, `class_code`, `status`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ?",
            [$classId]
        );

        if (!$class) {
            return ['success' => false, 'message' => 'Class not found.'];
        }

        if ($type === 'supervisor') {
            if (!ClassService::isPrimarySupervisorOfClass($supervisorId, $classId)) {
                return ['success' => false, 'message' => 'Unauthorized: Only the Primary Supervisor of this class can generate or manage Co-Supervisor invitation links.'];
            }
        } elseif (!ClassService::isSupervisorOfClass($classId, $supervisorId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only an assigned supervisor can manage invitations for this class.'];
        }

        if ($class['status'] !== 'active') {
            return ['success' => false, 'message' => 'Cannot create invitations for an archived class.'];
        }

        // Generate token: URL-safe, unpredictable, e.g. BSIT-X7K2-9F1A or BSIT-SUP-9F1A
        $cleanPrefix = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(substr($class['class_code'], 0, 8)));
        $typePrefix = ($type === 'supervisor') ? '-SUP-' : '-';
        $token = $cleanPrefix . $typePrefix . strtoupper(bin2hex(random_bytes(4)));

        Database::beginTransaction();

        try {
            // Revoke any previous active invitations of this specific type for this class
            Database::execute(
                "UPDATE `class_invitations` SET `is_active` = 0, `revoked_at` = UTC_TIMESTAMP() 
                 WHERE `class_id` = ? AND `invitation_type` = ? AND `is_active` = 1",
                [$classId, $type]
            );

            // Insert new invitation
            Database::execute(
                "INSERT INTO `class_invitations` (`class_id`, `token`, `created_by`, `invitation_type`, `is_active`, `expires_at`)
                 VALUES (?, ?, ?, ?, 1, ?)",
                [$classId, $token, $supervisorId, $type, $expiresAt]
            );

            $invitationId = (int)Database::lastInsertId();

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'INVITATION_GENERATED', 'class_invitations', ?, ?, ?)",
                [
                    $supervisorId,
                    $invitationId,
                    json_encode(['class_id' => $classId, 'token' => $token, 'type' => $type]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            $baseUrl = rtrim(Config::get('app.url'), '/');
            $joinUrl = "{$baseUrl}/join/{$token}";

            $label = ($type === 'supervisor') ? 'Co-Supervisor invitation' : 'Class invitation';
            return [
                'success' => true,
                'invitation_id' => $invitationId,
                'token' => $token,
                'join_url' => $joinUrl,
                'invitation_type' => $type,
                'message' => "New {$label} link generated successfully."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Invitation Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to generate invitation: ' . $e->getMessage()];
        }
    }

    /**
     * Resolve invitation token and validate expiration and active state.
     */
    public static function getInvitationByToken(string $token): ?array
    {
        $token = trim($token);
        if (empty($token)) {
            return null;
        }

        $sql = "
            SELECT 
                ci.*,
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`,
                fc.`semester`, fc.`academic_session`, fc.`section`, fc.`status` AS `class_status`,
                fc.`department_id` AS `class_department_id`, fc.`cohort_id`, fc.`primary_supervisor_id`,
                u.`name` AS `supervisor_name`, u.`name` AS `creator_name`, u.`email` AS `supervisor_email`,
                COALESCE(sp.`department_id`, fc.`department_id`) AS `department_id`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`
            FROM `class_invitations` ci
            JOIN `fyp_classes` fc ON ci.`class_id` = fc.`id`
            LEFT JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
            LEFT JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
            LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `departments` d ON d.`id` = COALESCE(sp.`department_id`, fc.`department_id`)
            WHERE ci.`token` = ?
        ";

        $invitation = Database::fetchOne($sql, [$token]);
        if (!$invitation) {
            // Fallback query matching creator user if primary supervisor is not directly linked
            $sqlFallback = "
                SELECT 
                    ci.*,
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`,
                    fc.`semester`, fc.`academic_session`, fc.`section`, fc.`status` AS `class_status`,
                    fc.`department_id` AS `class_department_id`, fc.`cohort_id`, fc.`primary_supervisor_id`,
                    u.`name` AS `supervisor_name`, u.`name` AS `creator_name`, u.`email` AS `supervisor_email`,
                    COALESCE(sp.`department_id`, fc.`department_id`) AS `department_id`,
                    d.`name` AS `department_name`, d.`code` AS `department_code`,
                    c.`label` AS `cohort_label`, c.`academic_year`
                FROM `class_invitations` ci
                JOIN `fyp_classes` fc ON ci.`class_id` = fc.`id`
                LEFT JOIN `cohorts` c ON fc.`cohort_id` = c.`id`
                LEFT JOIN `users` u ON ci.`created_by` = u.`id`
                LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                LEFT JOIN `departments` d ON d.`id` = COALESCE(sp.`department_id`, fc.`department_id`)
                WHERE ci.`token` = ?
            ";
            $invitation = Database::fetchOne($sqlFallback, [$token]);
        }
        if (!$invitation) {
            return null;
        }

        // Resolve Primary Supervisor and their Department with certainty
        $primarySupervisorId = (int)($invitation['primary_supervisor_id'] ?? 0);
        if ($primarySupervisorId <= 0) {
            $primarySupervisorId = (int)($invitation['created_by'] ?? 0);
        }
        $invitation['primary_supervisor_id'] = $primarySupervisorId;

        if ($primarySupervisorId > 0) {
            $supUser = Database::fetchOne(
                "SELECT u.`id`, u.`name`, u.`email`, sp.`department_id`, d.`name` AS `department_name`, d.`code` AS `department_code`
                 FROM `users` u
                 LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                 LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
                 WHERE u.`id` = ?",
                [$primarySupervisorId]
            );
            if ($supUser) {
                if (empty($invitation['supervisor_name'])) {
                    $invitation['supervisor_name'] = $supUser['name'];
                }
                if (empty($invitation['supervisor_email'])) {
                    $invitation['supervisor_email'] = $supUser['email'];
                }
                if (!empty($supUser['department_id']) && !empty($supUser['department_name'])) {
                    $invitation['department_id'] = (int)$supUser['department_id'];
                    $invitation['department_name'] = $supUser['department_name'];
                    $invitation['department_code'] = $supUser['department_code'] ?? '';
                }
            }
        }

        // Defensive resolution for department metadata if not already attached, fall back to class department
        if (empty($invitation['department_id']) && !empty($invitation['class_department_id'])) {
            $classDept = Database::fetchOne(
                "SELECT `id`, `name`, `code` FROM `departments` WHERE `id` = ?",
                [(int)$invitation['class_department_id']]
            );
            if ($classDept) {
                $invitation['department_id'] = (int)$classDept['id'];
                $invitation['department_name'] = $classDept['name'];
                $invitation['department_code'] = $classDept['code'] ?? '';
            }
        }

        // Final defensive resolution for department metadata if department_name is still empty
        if (!empty($invitation['department_id']) && empty($invitation['department_name'])) {
            $deptRow = Database::fetchOne("SELECT `name`, `code` FROM `departments` WHERE `id` = ?", [(int)$invitation['department_id']]);
            if ($deptRow) {
                $invitation['department_name'] = $deptRow['name'];
                $invitation['department_code'] = $deptRow['code'] ?? '';
            }
        }

        // Validity checks
        if ((int)$invitation['is_active'] !== 1) {
            $invitation['is_valid'] = false;
            $invitation['invalid_reason'] = 'This invitation link has been revoked or deactivated by the supervisor.';
            return $invitation;
        }

        if ($invitation['class_status'] !== 'active') {
            $invitation['is_valid'] = false;
            $invitation['invalid_reason'] = 'The academic class associated with this invitation has been archived.';
            return $invitation;
        }

        if (!empty($invitation['expires_at'])) {
            $expiresTime = strtotime($invitation['expires_at'] . ' UTC');
            if ($expiresTime < time()) {
                $invitation['is_valid'] = false;
                $invitation['invalid_reason'] = 'This invitation link has expired.';
                return $invitation;
            }
        }

        // For co-supervisor invitations, verify Primary Supervisor ownership/validity & department metadata
        if (($invitation['invitation_type'] ?? '') === 'supervisor') {
            $currentPrimaryId = (int)($invitation['primary_supervisor_id'] ?? 0);
            if ($currentPrimaryId <= 0 || !ClassService::isPrimarySupervisorOfClass($currentPrimaryId, (int)$invitation['class_id'])) {
                $invitation['is_valid'] = false;
                $invitation['invalid_reason'] = 'This Co-Supervisor invitation link is no longer valid because the class does not have an active Primary Supervisor.';
                return $invitation;
            }

            $creatorId = (int)($invitation['created_by'] ?? 0);
            if ($creatorId > 0 && $creatorId !== $currentPrimaryId) {
                $adminCreator = Database::fetchOne(
                    "SELECT `id` FROM `users` WHERE `id` = ? AND `role` = 'admin' AND `status` = 'active'",
                    [$creatorId]
                );
                if (!$adminCreator) {
                    $invitation['is_valid'] = false;
                    $invitation['invalid_reason'] = 'This Co-Supervisor invitation link is no longer valid because it was not issued by the current Primary Supervisor.';
                    return $invitation;
                }
            }

            if (empty($invitation['department_id']) || empty($invitation['department_name'])) {
                $invitation['is_valid'] = false;
                $invitation['invalid_reason'] = 'Could not reliably identify the Primary Supervisor\'s academic department for this invitation. Please contact the administrator.';
                return $invitation;
            }
        }

        $invitation['is_valid'] = true;
        return $invitation;
    }

    /**
     * Deactivate / revoke an invitation token.
     */
    public static function deactivateInvitation(int $invitationId, int $supervisorId, ?int $expectedClassId = null): array
    {
        $invitation = Database::fetchOne(
            "SELECT ci.*, fc.`primary_supervisor_id` 
             FROM `class_invitations` ci 
             JOIN `fyp_classes` fc ON ci.`class_id` = fc.`id` 
             WHERE ci.`id` = ?",
            [$invitationId]
        );

        if (!$invitation) {
            return ['success' => false, 'message' => 'Invitation not found.'];
        }

        if ($expectedClassId !== null && (int)$invitation['class_id'] !== $expectedClassId) {
            return ['success' => false, 'message' => 'Unauthorized: Invitation does not belong to the specified class.'];
        }

        if (($invitation['invitation_type'] ?? 'student') === 'supervisor') {
            if (!ClassService::isPrimarySupervisorOfClass($supervisorId, (int)$invitation['class_id'])) {
                return ['success' => false, 'message' => 'Unauthorized: Only the Primary Supervisor of this class can deactivate Co-Supervisor invitation links.'];
            }
        } elseif (!ClassService::isSupervisorOfClass((int)$invitation['class_id'], $supervisorId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only an assigned supervisor can revoke class invitations.'];
        }

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `class_invitations` SET `is_active` = 0, `revoked_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$invitationId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'INVITATION_REVOKED', 'class_invitations', ?, '{\"is_active\":0}', ?)",
                [$supervisorId, $invitationId, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']
            );

            Database::commit();

            return ['success' => true, 'message' => 'Invitation link has been deactivated.'];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Invitation Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to deactivate invitation.'];
        }
    }

    /**
     * Get current active invitation for a class by type ('student' or 'supervisor').
     */
    public static function getActiveInvitation(int $classId, string $type = 'student'): ?array
    {
        $type = in_array($type, ['student', 'supervisor'], true) ? $type : 'student';
        $invitation = Database::fetchOne(
            "SELECT * FROM `class_invitations` WHERE `class_id` = ? AND `invitation_type` = ? AND `is_active` = 1 ORDER BY `id` DESC LIMIT 1",
            [$classId, $type]
        );
        if ($invitation) {
            $baseUrl = rtrim(Config::get('app.url'), '/');
            $invitation['join_url'] = "{$baseUrl}/join/{$invitation['token']}";
        }
        return $invitation;
    }

    /**
     * Get active supervisor invitation link for co-supervisor onboarding.
     */
    public static function getActiveSupervisorInvitation(int $classId): ?array
    {
        return self::getActiveInvitation($classId, 'supervisor');
    }
}
