<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Services\AdminCleanupService;
use App\Services\EmailQueueService;

class AdminService
{
    /**
     * Get system-wide KPI metrics for Admin Dashboard.
     */
    public static function getDashboardMetrics(): array
    {
        $metrics = [
            'pending_approval' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'student' AND `status` = 'pending_admin_approval'"),
            'pending_supervisor_approval' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` IN ('pending_admin_approval', 'pending_email_verification')"),
            'pending_email' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'student' AND `status` = 'pending_email_verification'"),
            'active_students' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'student' AND `status` = 'active'"),
            'rejected_students' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'student' AND `status` = 'rejected'"),
            'suspended_students' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'student' AND `status` = 'suspended'"),
            'total_students' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'student'"),
            'active_supervisors' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` = 'active'"),
            'rejected_supervisors' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` = 'rejected'"),
            'suspended_supervisors' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` = 'suspended'"),
            'total_supervisors' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor'"),
            'outbox_queued' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `email_outbox` WHERE `status` = 'queued'"),
            'outbox_failed' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `email_outbox` WHERE `status` = 'failed'"),
        ];

        return $metrics;
    }

    /**
     * Fetch filtered student list.
     */
    public static function getStudents(array $filters = []): array
    {
        $sql = "
            SELECT 
                u.`id`, u.`name`, u.`username`, u.`email`, u.`status`, u.`email_verified_at`, u.`created_at`,
                sp.`roll_no`, sp.`verification_note`, sp.`verified_at`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`
            FROM `users` u
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
            LEFT JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
            WHERE u.`role` = 'student'
        ";

        $params = [];

        $status = strtolower(trim((string)($filters['status'] ?? 'active')));
        if ($status === 'pending' || $status === 'pending_admin_approval') {
            $sql .= " AND u.`status` = 'pending_admin_approval'";
        } elseif ($status === 'pending_all') {
            $sql .= " AND u.`status` IN ('pending_admin_approval', 'pending_email_verification')";
        } elseif ($status !== 'all' && !empty($status)) {
            $sql .= " AND u.`status` = ?";
            $params[] = $status;
        }

        if (!empty($filters['department_id'])) {
            $sql .= " AND sp.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }

        if (!empty($filters['cohort_id'])) {
            $sql .= " AND sp.`cohort_id` = ?";
            $params[] = (int)$filters['cohort_id'];
        }

        if (!empty($filters['search'])) {
            $rawSearch = trim((string)$filters['search']);
            $fullWildcard = '%' . $rawSearch . '%';
            $terms = array_filter(preg_split('/\s+/', $rawSearch));

            if (count($terms) > 1) {
                $sql .= " AND (";
                $sql .= "(u.`name` LIKE ? OR u.`username` LIKE ? OR u.`email` LIKE ? OR sp.`roll_no` LIKE ? OR d.`name` LIKE ? OR d.`code` LIKE ? OR c.`label` LIKE ? OR c.`academic_year` LIKE ?)";
                for ($i = 0; $i < 8; $i++) {
                    $params[] = $fullWildcard;
                }

                $sql .= " OR (";
                $termClauses = [];
                foreach ($terms as $t) {
                    $tWild = '%' . $t . '%';
                    $termClauses[] = "(u.`name` LIKE ? OR u.`username` LIKE ? OR u.`email` LIKE ? OR sp.`roll_no` LIKE ? OR d.`name` LIKE ? OR d.`code` LIKE ? OR c.`label` LIKE ?)";
                    for ($j = 0; $j < 7; $j++) {
                        $params[] = $tWild;
                    }
                }
                $sql .= implode(' AND ', $termClauses) . ")";
                $sql .= ")";
            } else {
                $sql .= " AND (u.`name` LIKE ? OR u.`username` LIKE ? OR u.`email` LIKE ? OR sp.`roll_no` LIKE ? OR d.`name` LIKE ? OR d.`code` LIKE ? OR c.`label` LIKE ? OR c.`academic_year` LIKE ?)";
                for ($i = 0; $i < 8; $i++) {
                    $params[] = $fullWildcard;
                }
            }
        }

        $sql .= " ORDER BY u.`created_at` DESC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Get aggregate student count broken down by account status.
     */
    public static function getStudentStatusCounts(): array
    {
        $rows = Database::fetchAll("SELECT `status`, COUNT(*) AS `cnt` FROM `users` WHERE `role` = 'student' GROUP BY `status`");
        $counts = [
            'all' => 0,
            'active' => 0,
            'pending_admin_approval' => 0,
            'pending_email_verification' => 0,
            'suspended' => 0,
            'rejected' => 0,
        ];
        foreach ($rows as $r) {
            $st = (string)$r['status'];
            $c = (int)$r['cnt'];
            $counts[$st] = $c;
            $counts['all'] += $c;
        }
        return $counts;
    }

    /**
     * Fetch complete student details including recorded technical skills.
     */
    public static function getStudentDetail(int $userId): ?array
    {
        $sql = "
            SELECT 
                u.`id`, u.`name`, u.`email`, u.`status`, u.`email_verified_at`, u.`created_at`, u.`updated_at`,
                sp.`roll_no`, sp.`verification_note`, sp.`verified_by`, sp.`verified_at`,
                d.`id` AS `department_id`, d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`id` AS `cohort_id`, c.`label` AS `cohort_label`, c.`academic_year`,
                verifier.`name` AS `verifier_name`
            FROM `users` u
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `departments` d ON sp.`department_id` = d.`id`
            JOIN `cohorts` c ON sp.`cohort_id` = c.`id`
            LEFT JOIN `users` verifier ON sp.`verified_by` = verifier.`id`
            WHERE u.`id` = ? AND u.`role` = 'student'
        ";

        $student = Database::fetchOne($sql, [$userId]);
        if (!$student) {
            return null;
        }

        // Fetch skills
        $skillsSql = "
            SELECT s.`id`, s.`name`, s.`category`, ss.`proficiency`, ss.`updated_at`
            FROM `student_skills` ss
            JOIN `skills` s ON ss.`skill_id` = s.`id`
            WHERE ss.`student_id` = ?
            ORDER BY s.`category` ASC, s.`name` ASC
        ";
        $student['skills'] = Database::fetchAll($skillsSql, [$userId]);

        // Fetch student's current enrollment and class
        $student['enrollment'] = Database::fetchOne(
            "SELECT ce.`id`, ce.`class_id`, ce.`status` AS `enrollment_status`, ce.`created_at` AS `enrollment_date`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`primary_supervisor_id`,
                    sup.`name` AS `supervisor_name`, sup.`status` AS `supervisor_status`
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             JOIN `users` sup ON fc.`primary_supervisor_id` = sup.`id`
             WHERE ce.`student_id` = ?
             ORDER BY ce.`created_at` DESC LIMIT 1",
            [$userId]
        );

        // Fetch active suspension if any
        $student['active_suspension'] = Database::fetchOne(
            "SELECT us.*, u.`name` AS `suspended_by_name`
             FROM `user_suspensions` us
             JOIN `users` u ON us.`suspended_by` = u.`id`
             WHERE us.`user_id` = ? AND us.`status` = 'active'
             ORDER BY us.`id` DESC LIMIT 1",
            [$userId]
        );

        // Fetch complete suspension history
        $student['suspension_history'] = Database::fetchAll(
            "SELECT us.*, actor.`name` AS `actor_name`, reactivator.`name` AS `reactivator_name`
             FROM `user_suspensions` us
             JOIN `users` actor ON us.`suspended_by` = actor.`id`
             LEFT JOIN `users` reactivator ON us.`reactivated_by` = reactivator.`id`
             WHERE us.`user_id` = ?
             ORDER BY us.`id` DESC",
            [$userId]
        );

        return $student;
    }

    /**
     * Approve student account.
     */
    public static function approveStudent(int $studentId, int $adminId): array
    {
        $student = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'",
            [$studentId]
        );

        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        if ($student['status'] === 'active') {
            return ['success' => false, 'message' => 'Student account is already active.'];
        }

        Database::beginTransaction();

        try {
            // Update user status
            Database::execute(
                "UPDATE `users` SET `status` = 'active', `email_verified_at` = COALESCE(`email_verified_at`, UTC_TIMESTAMP()) WHERE `id` = ?",
                [$studentId]
            );

            // Update verification record
            Database::execute(
                "UPDATE `student_profiles` SET `verified_by` = ?, `verified_at` = UTC_TIMESTAMP(), `verification_note` = NULL WHERE `user_id` = ?",
                [$adminId, $studentId]
            );

            // Add notification
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'account_approved', 'Account Approved', 'Your GradTrack student account has been approved by the Admin. You may now participate in FYP activities.')",
                [$studentId]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_APPROVED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $studentId,
                    json_encode(['previous_status' => $student['status'], 'new_status' => 'active']),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // Enqueue student approval notification email
            $appUrl = rtrim(Config::get('app.url'), '/');
            $loginLink = "{$appUrl}/login";

            $subject = "GradTrack — Student Account Approved";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                    <h2 style='color: #1a56db; margin-bottom: 15px;'>Student Account Approved</h2>
                    <p>Hello " . htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') . ",</p>
                    <p>Your student enrollment and registration on <strong>GradTrack</strong> have been verified and approved by the Administrator.</p>
                    <p>You can now sign in to access your FYP dashboard, track tasks, and collaborate with your project team.</p>
                    <p style='text-align: center; margin: 25px 0;'>
                        <a href='" . htmlspecialchars($loginLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Sign In to Student Portal</a>
                    </p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                </div>
            ";
            $bodyPlain = "Hello {$student['name']},\n\nYour student registration on GradTrack has been approved by the Administrator.\nYou can now sign in at:\n{$loginLink}";

            EmailQueueService::enqueue(
                'student_account_approved',
                $studentId,
                $student['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "student-approved:{$studentId}:" . time()
            );

            Database::commit();

            // Attempt immediate email dispatch
            $emailStatusMsg = '';
            try {
                $emailResult = EmailQueueService::processQueue(5);
                if (!empty($emailResult['sent']) && $emailResult['sent'] > 0) {
                    $emailStatusMsg = " An approval notification email was sent to {$student['email']}.";
                } elseif (!empty($emailResult['failed']) && $emailResult['failed'] > 0) {
                    $err = implode('; ', $emailResult['errors']);
                    $emailStatusMsg = " (Notice: Email dispatch encountered an issue: {$err}. It remains in the outbox to retry).";
                }
            } catch (\Throwable $e) {
                Logger::error("[GradTrack Admin] Immediate student email dispatch error: " . $e->getMessage());
                $emailStatusMsg = " (Notice: Email dispatch error: " . $e->getMessage() . ")";
            }

            return ['success' => true, 'message' => "Student account for {$student['name']} has been approved successfully.{$emailStatusMsg}"];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Admin Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to approve student account.'];
        }
    }

    /**
     * Reject student account with mandatory written feedback reason.
     */
    public static function rejectStudent(int $studentId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A valid written rejection reason is required.'];
        }

        $student = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'",
            [$studentId]
        );

        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `users` SET `status` = 'rejected' WHERE `id` = ?",
                [$studentId]
            );

            Database::execute(
                "UPDATE `student_profiles` SET `verified_by` = ?, `verified_at` = UTC_TIMESTAMP(), `verification_note` = ? WHERE `user_id` = ?",
                [$adminId, $reason, $studentId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_REJECTED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $studentId,
                    json_encode(['previous_status' => $student['status'], 'new_status' => 'rejected', 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // Enqueue student rejection email
            $subject = "GradTrack — Student Registration Update";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                    <h2 style='color: #dc2626; margin-bottom: 15px;'>Student Registration Notice</h2>
                    <p>Hello " . htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') . ",</p>
                    <p>Your student registration on GradTrack was reviewed and not approved by the Administrator.</p>
                    <div style='background-color: #fef2f2; border-left: 4px solid #dc2626; padding: 12px 15px; margin: 15px 0;'>
                        <strong>Administrator Feedback:</strong><br>
                        " . nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) . "
                    </div>
                    <p style='font-size: 0.9em; color: #64748b;'>If you believe this was an error, please contact your Academic Department or FYP Coordinator.</p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                </div>
            ";
            $bodyPlain = "Hello {$student['name']},\n\nYour student registration on GradTrack was not approved.\n\nAdministrator Feedback:\n{$reason}";

            EmailQueueService::enqueue(
                'student_account_rejected',
                $studentId,
                $student['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "student-rejected:{$studentId}:" . time()
            );

            Database::commit();

            // Attempt immediate email dispatch
            $emailStatusMsg = '';
            try {
                $emailResult = EmailQueueService::processQueue(5);
                if (!empty($emailResult['sent']) && $emailResult['sent'] > 0) {
                    $emailStatusMsg = " Rejection notification email was sent to {$student['email']}.";
                } elseif (!empty($emailResult['failed']) && $emailResult['failed'] > 0) {
                    $err = implode('; ', $emailResult['errors']);
                    $emailStatusMsg = " (Notice: Email dispatch encountered an issue: {$err}. It remains in the outbox to retry).";
                }
            } catch (\Throwable $e) {
                Logger::error("[GradTrack Admin] Immediate student rejection email dispatch error: " . $e->getMessage());
                $emailStatusMsg = " (Notice: Email dispatch error: " . $e->getMessage() . ")";
            }

            return ['success' => true, 'message' => "Student registration for {$student['name']} has been rejected.{$emailStatusMsg}"];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Admin Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reject student account.'];
        }
    }

    /**
     * Suspend or reactivate student account via centralized SuspensionService.
     */
    public static function toggleStudentStatus(int $studentId, int $adminId, string $targetStatus, ?string $reason = null): array
    {
        if ($targetStatus === 'suspended') {
            return SuspensionService::suspendStudentByAdmin($studentId, $adminId, $reason ?? 'Administrative Suspension');
        } elseif ($targetStatus === 'active') {
            return SuspensionService::reactivateStudentByAdmin($studentId, $adminId, $reason);
        }
        return ['success' => false, 'message' => 'Invalid target account status.'];
    }

    /**
     * Fetch filtered supervisor list.
     */
    public static function getSupervisors(array $filters = []): array
    {
        $sql = "
            SELECT 
                u.`id`, u.`name`, u.`username`, u.`email`, u.`status`, u.`email_verified_at`, u.`created_at`,
                sp.`staff_code`, sp.`verification_note`, sp.`verified_at`,
                d.`name` AS `department_name`, d.`code` AS `department_code`
            FROM `users` u
            LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
            WHERE u.`role` = 'supervisor'
        ";

        $params = [];

        $status = strtolower(trim((string)($filters['status'] ?? 'active')));
        if ($status === 'pending_admin_approval') {
            $sql .= " AND u.`status` = 'pending_admin_approval'";
        } elseif ($status === 'pending' || $status === 'pending_all') {
            $sql .= " AND u.`status` IN ('pending_admin_approval', 'pending_email_verification')";
        } elseif ($status !== 'all' && !empty($status)) {
            $sql .= " AND u.`status` = ?";
            $params[] = $status;
        }

        if (!empty($filters['department_id'])) {
            $sql .= " AND sp.`department_id` = ?";
            $params[] = (int)$filters['department_id'];
        }

        if (!empty($filters['search'])) {
            $rawSearch = trim((string)$filters['search']);
            $fullWildcard = '%' . $rawSearch . '%';
            $terms = array_filter(preg_split('/\s+/', $rawSearch));

            if (count($terms) > 1) {
                $sql .= " AND (";
                $sql .= "(u.`name` LIKE ? OR u.`username` LIKE ? OR u.`email` LIKE ? OR sp.`staff_code` LIKE ? OR d.`name` LIKE ? OR d.`code` LIKE ?)";
                for ($i = 0; $i < 6; $i++) {
                    $params[] = $fullWildcard;
                }

                $sql .= " OR (";
                $termClauses = [];
                foreach ($terms as $t) {
                    $tWild = '%' . $t . '%';
                    $termClauses[] = "(u.`name` LIKE ? OR u.`username` LIKE ? OR u.`email` LIKE ? OR sp.`staff_code` LIKE ? OR d.`name` LIKE ? OR d.`code` LIKE ?)";
                    for ($j = 0; $j < 6; $j++) {
                        $params[] = $tWild;
                    }
                }
                $sql .= implode(' AND ', $termClauses) . ")";
                $sql .= ")";
            } else {
                $sql .= " AND (u.`name` LIKE ? OR u.`username` LIKE ? OR u.`email` LIKE ? OR sp.`staff_code` LIKE ? OR d.`name` LIKE ? OR d.`code` LIKE ?)";
                for ($i = 0; $i < 6; $i++) {
                    $params[] = $fullWildcard;
                }
            }
        }

        $sql .= " ORDER BY u.`created_at` DESC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Get aggregate supervisor count broken down by account status.
     */
    public static function getSupervisorStatusCounts(): array
    {
        $rows = Database::fetchAll("SELECT `status`, COUNT(*) AS `cnt` FROM `users` WHERE `role` = 'supervisor' GROUP BY `status`");
        $counts = [
            'all' => 0,
            'active' => 0,
            'pending_admin_approval' => 0,
            'pending_email_verification' => 0,
            'suspended' => 0,
            'rejected' => 0,
            'offboarded' => 0,
        ];
        foreach ($rows as $r) {
            $st = (string)$r['status'];
            $c = (int)$r['cnt'];
            $counts[$st] = $c;
            $counts['all'] += $c;
        }
        return $counts;
    }

    /**
     * Fetch complete supervisor details including audit history.
     */
    public static function getSupervisorDetail(int $userId): ?array
    {
        $sql = "
            SELECT 
                u.`id`, u.`name`, u.`email`, u.`status`, u.`email_verified_at`, u.`created_at`, u.`updated_at`,
                sp.`staff_code`, sp.`verification_note`, sp.`verified_by`, sp.`verified_at`,
                d.`id` AS `department_id`, d.`name` AS `department_name`, d.`code` AS `department_code`,
                verifier.`name` AS `verifier_name`
            FROM `users` u
            JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `departments` d ON sp.`department_id` = d.`id`
            LEFT JOIN `users` verifier ON sp.`verified_by` = verifier.`id`
            WHERE u.`id` = ? AND u.`role` = 'supervisor'
        ";

        $supervisor = Database::fetchOne($sql, [$userId]);
        if (!$supervisor) {
            return null;
        }

        // Fetch recent audit logs for this supervisor
        $auditSql = "
            SELECT `action`, `change_summary_json`, `created_at`, `ip_address`
            FROM `audit_logs`
            WHERE `subject_type` = 'users' AND `subject_id` = ?
            ORDER BY `created_at` DESC
            LIMIT 15
        ";
        $supervisor['audit_logs'] = Database::fetchAll($auditSql, [$userId]);
        $supervisor['scopes'] = self::getSupervisorScopes($userId);

        // Fetch assigned classes
        $supervisor['classes'] = Database::fetchAll(
            "SELECT fc.`id`, fc.`name`, fc.`class_code`, fc.`academic_program`, fc.`semester`, fc.`academic_session`, fc.`section`, fc.`status`,
                    COALESCE(cs.`role`, 'primary') AS `role_in_class`,
                    (SELECT COUNT(*) FROM `class_enrollments` ce WHERE ce.`class_id` = fc.`id` AND ce.`status` = 'approved') AS `enrolled_count`
             FROM `fyp_classes` fc
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
             ORDER BY fc.`created_at` DESC",
            [$userId, $userId]
        );
        $supervisor['total_classes'] = count($supervisor['classes']);

        // Fetch total linked students
        $supervisor['total_linked_students'] = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT ce.`student_id`)
             FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId]
        );

        // Fetch total FYP groups
        $supervisor['total_groups'] = (int)Database::fetchColumn(
            "SELECT COUNT(DISTINCT fg.`id`)
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ?
             WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId]
        );

        // Fetch latest active suspension if supervisor is suspended
        $supervisor['active_suspension'] = Database::fetchOne(
            "SELECT us.*, u.`name` AS `suspended_by_name`
             FROM `user_suspensions` us
             JOIN `users` u ON us.`suspended_by` = u.`id`
             WHERE us.`user_id` = ? AND us.`status` = 'active'
             ORDER BY us.`id` DESC LIMIT 1",
            [$userId]
        );

        return $supervisor;
    }

    /**
     * Approve supervisor account.
     */
    public static function approveSupervisor(int $supervisorId, int $adminId): array
    {
        $supervisor = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'",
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
            // Update user status
            Database::execute(
                "UPDATE `users` SET `status` = 'active', `email_verified_at` = COALESCE(`email_verified_at`, UTC_TIMESTAMP()) WHERE `id` = ?",
                [$supervisorId]
            );

            // Update verification record
            Database::execute(
                "UPDATE `supervisor_profiles` SET `verified_by` = ?, `verified_at` = UTC_TIMESTAMP(), `verification_note` = NULL WHERE `user_id` = ?",
                [$adminId, $supervisorId]
            );

            // Activate any pending class co-supervisor assignments
            Database::execute(
                "UPDATE `class_supervisors` 
                 SET `status` = 'active', `updated_at` = UTC_TIMESTAMP() 
                 WHERE `supervisor_id` = ? AND `status` = 'pending_approval'",
                [$supervisorId]
            );

            // Ensure cohort scope exists in supervisor_cohorts for any assigned classes
            $assignedClasses = Database::fetchAll(
                "SELECT c.`cohort_id`, cs.`class_id`, cs.`added_by`, c.`name` AS `class_name`
                 FROM `class_supervisors` cs 
                 JOIN `fyp_classes` c ON cs.`class_id` = c.`id` 
                 WHERE cs.`supervisor_id` = ? AND cs.`status` = 'active'",
                [$supervisorId]
            );
            foreach ($assignedClasses as $ac) {
                if (!empty($ac['cohort_id'])) {
                    $hasCohort = Database::fetchOne(
                        "SELECT 1 FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?",
                        [$supervisorId, (int)$ac['cohort_id']]
                    );
                    if (!$hasCohort) {
                        Database::execute(
                            "INSERT INTO `supervisor_cohorts` (`supervisor_id`, `cohort_id`, `granted_by`, `created_at`)
                             VALUES (?, ?, ?, UTC_TIMESTAMP())",
                            [$supervisorId, (int)$ac['cohort_id'], $ac['added_by'] ?? $adminId]
                        );
                    }
                }
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'co_supervisor_activated', 'Co-Supervisor Access Activated', ?)",
                    [$supervisorId, "You have been granted active Co-Supervisor access to class '{$ac['class_name']}'."]
                );
            }

            // Add notification
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'account_approved', 'Faculty Account Approved', 'Your GradTrack Supervisor faculty credentials have been verified and approved by the Admin. You may now access the Supervisor Dashboard.')",
                [$supervisorId]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_APPROVED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode(['previous_status' => $supervisor['status'], 'new_status' => 'active']),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // Enqueue supervisor approval notification email
            $appUrl = rtrim(Config::get('app.url'), '/');
            $loginLink = "{$appUrl}/login";

            $subject = "GradTrack — Faculty Supervisor Account Approved";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                    <h2 style='color: #1a56db; margin-bottom: 15px;'>Faculty Account Approved</h2>
                    <p>Dear " . htmlspecialchars($supervisor['name'], ENT_QUOTES, 'UTF-8') . ",</p>
                    <p>Your faculty credentials and supervisor registration on <strong>GradTrack</strong> have been verified and approved by the Administrator.</p>
                    <p>You can now sign in to your faculty dashboard to create classes, invite students, and oversee FYP project teams.</p>
                    <p style='text-align: center; margin: 25px 0;'>
                        <a href='" . htmlspecialchars($loginLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Sign In to Supervisor Portal</a>
                    </p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                </div>
            ";
            $bodyPlain = "Dear {$supervisor['name']},\n\nYour faculty supervisor account on GradTrack has been approved by the Administrator.\nYou can now sign in at:\n{$loginLink}";

            EmailQueueService::enqueue(
                'supervisor_account_approved',
                $supervisorId,
                $supervisor['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "supervisor-approved:{$supervisorId}:" . time()
            );

            Database::commit();

            // Attempt immediate email dispatch
            $emailStatusMsg = '';
            try {
                $emailResult = EmailQueueService::processQueue(5);
                if (!empty($emailResult['sent']) && $emailResult['sent'] > 0) {
                    $emailStatusMsg = " An approval notification email was sent to {$supervisor['email']}.";
                } elseif (!empty($emailResult['failed']) && $emailResult['failed'] > 0) {
                    $err = implode('; ', $emailResult['errors']);
                    $emailStatusMsg = " (Notice: Email dispatch encountered an issue: {$err}. It remains in the outbox to retry).";
                }
            } catch (\Throwable $e) {
                Logger::error("[GradTrack Admin] Immediate supervisor email dispatch error: " . $e->getMessage());
                $emailStatusMsg = " (Notice: Email dispatch error: " . $e->getMessage() . ")";
            }

            return ['success' => true, 'message' => "Supervisor account for {$supervisor['name']} has been approved successfully.{$emailStatusMsg}"];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Admin Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to approve supervisor account.'];
        }
    }

    /**
     * Reject supervisor account with mandatory written feedback reason.
     */
    public static function rejectSupervisor(int $supervisorId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'A valid written rejection reason is required.'];
        }

        $supervisor = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'",
            [$supervisorId]
        );

        if (!$supervisor) {
            return ['success' => false, 'message' => 'Supervisor account not found.'];
        }

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `users` SET `status` = 'rejected' WHERE `id` = ?",
                [$supervisorId]
            );

            Database::execute(
                "UPDATE `supervisor_profiles` SET `verified_by` = ?, `verified_at` = UTC_TIMESTAMP(), `verification_note` = ? WHERE `user_id` = ?",
                [$adminId, $reason, $supervisorId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_REJECTED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode(['previous_status' => $supervisor['status'], 'new_status' => 'rejected', 'reason' => $reason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // Enqueue supervisor rejection email
            $subject = "GradTrack — Faculty Registration Update";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                    <h2 style='color: #dc2626; margin-bottom: 15px;'>Supervisor Registration Notice</h2>
                    <p>Dear " . htmlspecialchars($supervisor['name'], ENT_QUOTES, 'UTF-8') . ",</p>
                    <p>Your application for a Faculty Supervisor account on GradTrack has been reviewed by the Administrator and was not approved at this time.</p>
                    <div style='background-color: #fef2f2; border-left: 4px solid #dc2626; padding: 12px 15px; margin: 15px 0;'>
                        <strong>Administrator Feedback:</strong><br>
                        " . nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) . "
                    </div>
                    <p style='font-size: 0.9em; color: #64748b;'>If you believe this was in error, please contact the FYP Administration Office or your Department Coordinator.</p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                </div>
            ";
            $bodyPlain = "Dear {$supervisor['name']},\n\nYour supervisor registration on GradTrack was not approved.\n\nAdministrator Feedback:\n{$reason}\n\nIf you have questions, please contact the FYP Administration Office.";

            EmailQueueService::enqueue(
                'supervisor_account_rejected',
                $supervisorId,
                $supervisor['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "supervisor-rejected:{$supervisorId}:" . time()
            );

            Database::commit();

            // Attempt immediate email dispatch
            $emailStatusMsg = '';
            try {
                $emailResult = EmailQueueService::processQueue(5);
                if (!empty($emailResult['sent']) && $emailResult['sent'] > 0) {
                    $emailStatusMsg = " Rejection notification email was sent to {$supervisor['email']}.";
                } elseif (!empty($emailResult['failed']) && $emailResult['failed'] > 0) {
                    $err = implode('; ', $emailResult['errors']);
                    $emailStatusMsg = " (Notice: Email dispatch encountered an issue: {$err}. It remains in the outbox to retry).";
                }
            } catch (\Throwable $e) {
                Logger::error("[GradTrack Admin] Immediate supervisor rejection email dispatch error: " . $e->getMessage());
                $emailStatusMsg = " (Notice: Email dispatch error: " . $e->getMessage() . ")";
            }

            return ['success' => true, 'message' => "Supervisor registration for {$supervisor['name']} has been rejected.{$emailStatusMsg}"];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Admin Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reject supervisor account.'];
        }
    }

    /**
     * Suspend or reactivate supervisor account via centralized SuspensionService.
     */
    public static function toggleSupervisorStatus(int $supervisorId, int $adminId, string $targetStatus, ?string $reason = null): array
    {
        if ($targetStatus === 'suspended') {
            return SuspensionService::suspendSupervisorByAdmin($supervisorId, $adminId, $reason ?? 'Administrative Suspension');
        } elseif ($targetStatus === 'active') {
            return SuspensionService::reactivateSupervisorByAdmin($supervisorId, $adminId, $reason);
        }
        return ['success' => false, 'message' => 'Invalid target account status.'];
    }

    /**
     * Fetch academic scopes assigned to a supervisor.
     */
    public static function getSupervisorScopes(int $supervisorId): array
    {
        $sql = "
            SELECT 
                sc.`cohort_id`, c.`department_id`, sc.`granted_by`, sc.`created_at`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                u.`name` AS `granted_by_name`
            FROM `supervisor_cohorts` sc
            JOIN `cohorts` c ON sc.`cohort_id` = c.`id`
            JOIN `departments` d ON c.`department_id` = d.`id`
            LEFT JOIN `users` u ON sc.`granted_by` = u.`id`
            WHERE sc.`supervisor_id` = ?
            ORDER BY c.`academic_year` DESC, c.`label` ASC
        ";
        return Database::fetchAll($sql, [$supervisorId]);
    }

    /**
     * Assign an academic cohort scope to a supervisor.
     */
    public static function assignSupervisorScope(int $supervisorId, int $cohortId, int $adminId): array
    {
        $supervisor = Database::fetchOne("SELECT id, name FROM users WHERE id = ? AND role = 'supervisor'", [$supervisorId]);
        if (!$supervisor) {
            return ['success' => false, 'message' => 'Supervisor not found.'];
        }

        $cohort = Database::fetchOne("SELECT id, label FROM cohorts WHERE id = ?", [$cohortId]);
        if (!$cohort) {
            return ['success' => false, 'message' => 'Cohort not found.'];
        }

        $exists = Database::fetchOne("SELECT 1 FROM supervisor_cohorts WHERE supervisor_id = ? AND cohort_id = ?", [$supervisorId, $cohortId]);
        if ($exists) {
            return ['success' => false, 'message' => 'This academic cohort scope is already assigned to this supervisor.'];
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "INSERT INTO `supervisor_cohorts` (`supervisor_id`, `cohort_id`, `granted_by`, `created_at`) VALUES (?, ?, ?, UTC_TIMESTAMP())",
                [$supervisorId, $cohortId, $adminId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_SCOPE_ASSIGNED', 'supervisor_cohorts', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode(['cohort_id' => $cohortId, 'cohort_label' => $cohort['label']]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();
            return ['success' => true, 'message' => "Academic scope '{$cohort['label']}' successfully assigned to {$supervisor['name']}."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Admin Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to assign academic scope.'];
        }
    }

    /**
     * Revoke an academic cohort scope from a supervisor.
     */
    public static function revokeSupervisorScope(int $supervisorId, int $cohortId, int $adminId): array
    {
        $scope = Database::fetchOne(
            "SELECT sc.supervisor_id, c.label AS cohort_label, u.name AS supervisor_name 
             FROM supervisor_cohorts sc 
             JOIN cohorts c ON sc.cohort_id = c.id 
             JOIN users u ON sc.supervisor_id = u.id 
             WHERE sc.supervisor_id = ? AND sc.cohort_id = ?",
            [$supervisorId, $cohortId]
        );

        if (!$scope) {
            return ['success' => false, 'message' => 'Assigned scope not found.'];
        }

        Database::beginTransaction();
        try {
            Database::execute("DELETE FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?", [$supervisorId, $cohortId]);

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_SCOPE_REVOKED', 'supervisor_cohorts', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode(['cohort_id' => $cohortId, 'cohort_label' => $scope['cohort_label']]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();
            return ['success' => true, 'message' => "Academic scope '{$scope['cohort_label']}' revoked from {$scope['supervisor_name']}."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Admin Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to revoke academic scope.'];
        }
    }

    /**
     * Inspect supervisor deletion impact and check for shared dependencies.
     */
    public static function getSupervisorDeletionImpact(int $supervisorId): array
    {
        $supervisor = Database::fetchOne("SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'", [$supervisorId]);
        if (!$supervisor) {
            return ['success' => false, 'message' => 'Supervisor account not found.'];
        }

        $isSuspended = ($supervisor['status'] === 'suspended');
        $classes = Database::fetchAll("SELECT `id`, `name`, `class_code` FROM `fyp_classes` WHERE `primary_supervisor_id` = ?", [$supervisorId]);
        $classIds = array_column($classes, 'id');

        $assignedGroups = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_groups` WHERE `supervisor_id` = ? AND `status` != 'archived'", [$supervisorId]);
        $primaryClasses = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ? AND `status` = 'active'", [$supervisorId]);

        $canDelete = $isSuspended && ($assignedGroups === 0) && ($primaryClasses === 0);
        $blockedReason = null;
        if (!$isSuspended) {
            $blockedReason = 'Please suspend this supervisor before permanent deletion.';
        } elseif ($assignedGroups > 0) {
            $blockedReason = "Supervisor is assigned to {$assignedGroups} active group(s). Please reassign groups first.";
        } elseif ($primaryClasses > 0) {
            $blockedReason = "Supervisor is Primary Supervisor of {$primaryClasses} active class(es). Please reassign classes first.";
        }

        return [
            'success' => true,
            'supervisor' => $supervisor,
            'can_delete' => $canDelete,
            'blocked_reason' => $blockedReason,
            'classes_count' => count($classes),
            'assigned_groups_count' => $assignedGroups,
            'primary_classes_count' => $primaryClasses,
        ];
    }

    /**
     * Permanently delete a suspended supervisor and safely unassign dependencies.
     */
        public static function purgeSupervisorData(int $supervisorId, int $adminId): void
    {
        // 1. Proposal & Task reviews
        try {
            Database::execute("DELETE FROM `proposal_reviews` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `task_reviews` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        // 2. Class assignments and cohorts
        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `class_supervisors` SET `added_by` = ? WHERE `added_by` = ?", [$adminId, $supervisorId]);
            }
            Database::execute("DELETE FROM `class_supervisors` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `supervisor_cohorts` SET `granted_by` = ? WHERE `granted_by` = ?", [$adminId, $supervisorId]);
            }
            Database::execute("DELETE FROM `supervisor_cohorts` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `class_invitations` SET `created_by` = ? WHERE `created_by` = ?", [$adminId, $supervisorId]);
            }
            Database::execute("DELETE FROM `class_invitations` WHERE `created_by` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        // 3. Broadcasts, meetings, and reminders
        try {
            Database::execute("DELETE FROM `meeting_classes` WHERE `meeting_id` IN (SELECT `id` FROM `supervisor_meetings` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `meeting_participants` WHERE `meeting_id` IN (SELECT `id` FROM `supervisor_meetings` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `meeting_targets` WHERE `meeting_id` IN (SELECT `id` FROM `supervisor_meetings` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `meeting_history` WHERE `meeting_id` IN (SELECT `id` FROM `supervisor_meetings` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `meeting_notes` WHERE `meeting_id` IN (SELECT `id` FROM `supervisor_meetings` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `supervisor_meetings` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `supervisor_broadcast_recipients` WHERE `broadcast_id` IN (SELECT `id` FROM `supervisor_broadcasts` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `supervisor_broadcasts` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `proposal_resubmission_deadlines` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `supervisor_proposal_deadlines` WHERE `supervisor_id` = ? OR `created_by` = ?", [$supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `proposal_deadline_history` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `proposal_deadline_reminders` WHERE `supervisor_id` = ? OR `recipient_id` = ?", [$supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        // 4. Project planning and rescheduling
        try {
            Database::execute("DELETE FROM `project_planned_tasks` WHERE `plan_id` IN (SELECT `id` FROM `project_plans` WHERE `supervisor_id` = ?)", [$supervisorId]);
            Database::execute("DELETE FROM `project_plans` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `project_rescheduling_history` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        // 5. Co-supervisor removals & offboarding history
        try {
            Database::execute("DELETE FROM `co_supervisor_removal_history` WHERE `co_supervisor_id` = ? OR `removed_by_user_id` = ?", [$supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `supervisor_offboarding_history` WHERE `supervisor_id` = ? OR `offboarded_by_admin_id` = ?", [$supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `supervisor_class_transfers` WHERE `supervisor_id` = ? OR `previous_supervisor_id` = ? OR `new_supervisor_id` = ? OR `transferred_by_admin_id` = ?", [$supervisorId, $supervisorId, $supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        // 6. Weekly tasks
        try {
            Database::execute("DELETE FROM `weekly_tasks` WHERE `supervisor_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        // 7. Classes, Groups, Files and Tasks reassignment
        try {
            Database::execute("UPDATE `fyp_classes` SET `primary_supervisor_id` = ? WHERE `primary_supervisor_id` = ?", [$adminId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("UPDATE `fyp_groups` SET `supervisor_id` = ? WHERE `supervisor_id` = ?", [$adminId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("UPDATE `solo_projects` SET `supervisor_id` = ? WHERE `supervisor_id` = ?", [$adminId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `stored_files` SET `uploaded_by` = ? WHERE `uploaded_by` = ?", [$adminId, $supervisorId]);
            }
        } catch (\Throwable $e) {}
        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `group_tasks` SET `created_by` = ? WHERE `created_by` = ?", [$adminId, $supervisorId]);
            }
        } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `completed_by` = NULL WHERE `completed_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `completion_submitted_by` = NULL WHERE `completion_submitted_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `leader_reviewed_by` = NULL WHERE `leader_reviewed_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `transferred_by` = NULL WHERE `transferred_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `reviewed_by` = NULL WHERE `reviewed_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `task_activity_history` WHERE `performed_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `group_rename_history` SET `changed_by` = ? WHERE `changed_by` = ?", [$adminId, $supervisorId]);
            }
        } catch (\Throwable $e) {}
        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `proposal_versions` SET `submitted_by` = ? WHERE `submitted_by` = ?", [$adminId, $supervisorId]);
            }
        } catch (\Throwable $e) {}
        try {
            if ($adminId > 0) {
                Database::execute("UPDATE `thesis_versions` SET `submitted_by` = ? WHERE `submitted_by` = ?", [$adminId, $supervisorId]);
            }
            Database::execute("UPDATE `thesis_versions` SET `reviewed_by` = NULL WHERE `reviewed_by` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `class_enrollments` SET `reviewed_by` = NULL WHERE `reviewed_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `student_profiles` SET `verified_by` = NULL WHERE `verified_by` = ?", [$supervisorId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `admin_deletion_logs` SET `admin_user_id` = ? WHERE `admin_user_id` = ?", [$adminId, $supervisorId]); } catch (\Throwable $e) {}

        // 8. Profiles, suspensions, tokens, and audit logs
        try {
            Database::execute("DELETE FROM `supervisor_profiles` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `user_suspensions` WHERE `user_id` = ? OR `suspended_by` = ? OR `reactivated_by` = ?", [$supervisorId, $supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `notifications` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `admin_password_reset_requests` WHERE `user_id` = ? OR `reviewed_by` = ?", [$supervisorId, $supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `email_verification_tokens` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `password_reset_tokens` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `password_reset_otps` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `login_tokens` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("DELETE FROM `remember_tokens` WHERE `user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}

        try {
            Database::execute("UPDATE `audit_logs` SET `actor_user_id` = NULL WHERE `actor_user_id` = ?", [$supervisorId]);
        } catch (\Throwable $e) {}
    }

    public static function deleteSupervisorPermanently(int $supervisorId, int $adminId, string $confirmation): array
    {
        $confirmation = trim($confirmation);
        if ($confirmation !== 'DELETE' && $confirmation !== 'DELETE PERMANENTLY') {
            return ['success' => false, 'message' => "Please type DELETE to confirm permanent deletion."];
        }

        $admin = Database::fetchOne("SELECT `id`, `role` FROM `users` WHERE `id` = ? AND `role` = 'admin'", [$adminId]);
        if (!$admin) {
            return ['success' => false, 'message' => 'You do not have permission to manage this account.'];
        }

        $supervisor = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$supervisorId]);
        if (!$supervisor || $supervisor['role'] !== 'supervisor') {
            return ['success' => false, 'message' => 'Supervisor account not found.'];
        }

        $removableStatuses = ['suspended', 'rejected', 'offboarded'];
        if (!in_array($supervisor['status'], $removableStatuses, true)) {
            return ['success' => false, 'message' => 'Active supervisors cannot be deleted. The supervisor account must be Suspended, Rejected, or Offboarded before permanent removal.'];
        }

        // Active dependencies check
        $assignedGroups = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_groups` WHERE `supervisor_id` = ? AND `status` != 'archived'", [$supervisorId]);
        if ($assignedGroups > 0) {
            return ['success' => false, 'message' => "This account has active assignments that must be resolved before deletion. Assigned to {$assignedGroups} active group(s)."];
        }

        $primaryClasses = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ? AND `status` = 'active'", [$supervisorId]);
        if ($primaryClasses > 0) {
            return ['success' => false, 'message' => "This account has active assignments that must be resolved before deletion. Primary Supervisor of {$primaryClasses} active class(es)."];
        }

        Database::beginTransaction();
        try {
            self::purgeSupervisorData($supervisorId, $adminId);

            Database::execute("DELETE FROM `users` WHERE `id` = ? AND `role` = 'supervisor'", [$supervisorId]);

            $verifyCheck = Database::fetchOne("SELECT `id` FROM `users` WHERE `id` = ?", [$supervisorId]);
            if ($verifyCheck) {
                throw new \Exception("Deletion verification failed: The supervisor record was not deleted from MySQL.");
            }

            try {
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'SUPERVISOR_PERMANENTLY_DELETED', 'users', ?, ?, ?)",
                    [
                        $adminId,
                        $supervisorId,
                        json_encode(['name' => $supervisor['name'], 'email' => $supervisor['email'], 'actor' => 'admin']),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );
            } catch (\Throwable $ignoreAudit) {}

            Database::commit();

            return ['success' => true, 'message' => "Supervisor '{$supervisor['name']}' has been permanently deleted from MySQL."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[AdminService::deleteSupervisorPermanently] Failed: " . $e->getMessage());
            return ['success' => false, 'message' => 'The account could not be deleted: ' . $e->getMessage()];
        }
    }

    /**
     * Inspect student deletion impact and group roles.
     */
    public static function getStudentDeletionImpact(int $studentId): array
    {
        $student = Database::fetchOne("SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'", [$studentId]);
        if (!$student) {
            return ['success' => false, 'message' => 'Student account not found.'];
        }

        $isSuspended = ($student['status'] === 'suspended');
        $memberships = Database::fetchAll(
            "SELECT gm.`group_id`, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`, fg.`group_code`, fg.`leader_student_id`,
                    (SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = gm.`group_id` AND gm2.`is_active` = 1) AS `member_count`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1",
            [$studentId]
        );

        $isLeader = false;
        foreach ($memberships as $m) {
            if ((int)$m['leader_student_id'] === $studentId) {
                $isLeader = true;
            }
        }

        $canDelete = $isSuspended;
        $blockedReason = !$isSuspended ? 'Please suspend this student before permanent deletion.' : null;

        return [
            'success' => true,
            'student' => $student,
            'can_delete' => $canDelete,
            'blocked_reason' => $blockedReason,
            'memberships' => $memberships,
            'is_leader' => $isLeader,
        ];
    }

    /**
     * Permanently delete a suspended student and all personal records.
     */
    public static function deleteStudentPermanently(int $studentId, int $adminId, string $confirmation): array
    {
        $confirmation = trim($confirmation);
        if ($confirmation !== 'DELETE' && $confirmation !== 'DELETE PERMANENTLY') {
            return ['success' => false, 'message' => "Please type DELETE to confirm permanent deletion."];
        }

        $admin = Database::fetchOne("SELECT `id`, `role` FROM `users` WHERE `id` = ? AND `role` = 'admin'", [$adminId]);
        if (!$admin) {
            return ['success' => false, 'message' => 'You do not have permission to manage this account.'];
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
            self::purgeStudentData($studentId);

            Database::execute("DELETE FROM `users` WHERE `id` = ? AND `role` = 'student'", [$studentId]);

            $verifyCheck = Database::fetchOne("SELECT `id` FROM `users` WHERE `id` = ?", [$studentId]);
            if ($verifyCheck) {
                throw new \Exception("Deletion verification failed: The student record was not deleted from MySQL.");
            }

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_PERMANENTLY_DELETED', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $studentId,
                    json_encode(['name' => $student['name'], 'email' => $student['email'], 'actor' => 'admin']),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => 'The account has been permanently deleted.'];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[AdminService::deleteStudentPermanently] Error deleting student {$studentId}: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return ['success' => false, 'message' => 'The account could not be deleted: ' . $e->getMessage()];
        }
    }

    /**
     * Purge all student personal records, handling group leadership reassignments.
     */
    public static function purgeStudentData(int $studentId): void
    {
        // 1. Group leadership reassignments
        $ledGroups = Database::fetchAll("SELECT `id` FROM `fyp_groups` WHERE `leader_student_id` = ?", [$studentId]);
        foreach ($ledGroups as $lg) {
            $gId = (int)$lg['id'];
            $nextMember = Database::fetchOne(
                "SELECT `student_id` FROM `group_members` 
                 WHERE `group_id` = ? AND `student_id` != ? AND `is_active` = 1 
                 ORDER BY `joined_at` ASC LIMIT 1",
                [$gId, $studentId]
            );
            if ($nextMember) {
                Database::execute("UPDATE `fyp_groups` SET `leader_student_id` = ? WHERE `id` = ?", [(int)$nextMember['student_id'], $gId]);
            } else {
                // Sole member in group: delete group cleanly
                self::purgeGroupData($gId);
            }
        }
        try { Database::execute("UPDATE `fyp_groups` SET `leader_student_id` = NULL WHERE `leader_student_id` = ?", [$studentId]); } catch (\Throwable $e) {}

        // 2. Memberships & change requests
        $affectedGroups = Database::fetchAll("SELECT DISTINCT `group_id` FROM `group_members` WHERE `student_id` = ?", [$studentId]);
        Database::execute("DELETE FROM `group_members` WHERE `student_id` = ?", [$studentId]);
        foreach ($affectedGroups as $ag) {
            GroupService::recalculateGroupClassification((int)$ag['group_id']);
        }
        try { Database::execute("DELETE FROM `group_member_change_requests` WHERE `student_id` = ? OR `requested_by` = ? OR `reviewed_by` = ?", [$studentId, $studentId, $studentId]); } catch (\Throwable $e) {}

        // 3. Group rename requests & history
        try { Database::execute("DELETE FROM `group_rename_requests` WHERE `requested_by` = ? OR `reviewed_by` = ?", [$studentId, $studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_rename_history` SET `changed_by` = NULL WHERE `changed_by` = ?", [$studentId]); } catch (\Throwable $e) {}

        // 4. Solo projects and associated solo proposals/tasks
        try {
            $soloProjs = Database::fetchAll("SELECT `id` FROM `solo_projects` WHERE `student_id` = ?", [$studentId]);
            if (!empty($soloProjs)) {
                $spIds = array_column($soloProjs, 'id');
                $spIn = implode(',', array_map('intval', $spIds));

                // Clean solo proposals
                $soloProps = Database::fetchAll("SELECT `id` FROM `proposals` WHERE `solo_project_id` IN ({$spIn})");
                if (!empty($soloProps)) {
                    $sprIds = array_column($soloProps, 'id');
                    $sprIn = implode(',', array_map('intval', $sprIds));
                    try { Database::execute("DELETE FROM `proposal_change_requests` WHERE `proposal_id` IN ({$sprIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE pv FROM `proposal_versions` pv WHERE pv.`proposal_id` IN ({$sprIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `proposals` WHERE `id` IN ({$sprIn})"); } catch (\Throwable $e) {}
                }

                // Clean solo tasks
                try { Database::execute("DELETE FROM `group_tasks` WHERE `solo_project_id` IN ({$spIn})"); } catch (\Throwable $e) {}
                Database::execute("DELETE FROM `solo_projects` WHERE `id` IN ({$spIn})");
            }
        } catch (\Throwable $e) {}

        // Fallback admin for non-nullable references (stored_files, proposal_versions, thesis_versions)
        $fallbackAdminId = (int)Database::fetchColumn("SELECT `id` FROM `users` WHERE `role` = 'admin' ORDER BY `id` ASC LIMIT 1");

        // 5. Proposal versions & proposals submitted by student
        try {
            if ($fallbackAdminId > 0) {
                Database::execute("UPDATE `proposal_versions` SET `submitted_by` = ? WHERE `submitted_by` = ?", [$fallbackAdminId, $studentId]);
            }
        } catch (\Throwable $e) {}

        // 6. Documentation submissions & versions submitted by student
        try {
            if ($fallbackAdminId > 0) {
                Database::execute("UPDATE `thesis_versions` SET `submitted_by` = ? WHERE `submitted_by` = ?", [$fallbackAdminId, $studentId]);
            }
            Database::execute("UPDATE `thesis_submissions` SET `final_approved_by` = NULL WHERE `final_approved_by` = ?", [$studentId]);
        } catch (\Throwable $e) {}

        // 7. Stored files uploaded by student
        try {
            if ($fallbackAdminId > 0) {
                Database::execute("UPDATE `stored_files` SET `uploaded_by` = ? WHERE `uploaded_by` = ?", [$fallbackAdminId, $studentId]);
            }
        } catch (\Throwable $e) {}

        // 8. Task assignments, submissions & activities
        try { Database::execute("UPDATE `weekly_tasks` SET `assignee_student_id` = NULL WHERE `assignee_student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `group_task_assignees` WHERE `student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `created_by` = NULL WHERE `created_by` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `completed_by` = NULL WHERE `completed_by` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `completion_submitted_by` = NULL WHERE `completion_submitted_by` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `leader_reviewed_by` = NULL WHERE `leader_reviewed_by` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `transferred_by` = NULL WHERE `transferred_by` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `group_tasks` SET `reviewed_by` = NULL WHERE `reviewed_by` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `project_planned_tasks` SET `assigned_student_id` = NULL WHERE `assigned_student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `task_activity_history` WHERE `performed_by` = ?", [$studentId]); } catch (\Throwable $e) {}

        try {
            $submissions = Database::fetchAll("SELECT `id` FROM `task_submissions` WHERE `student_id` = ?", [$studentId]);
            if (!empty($submissions)) {
                $subIds = array_column($submissions, 'id');
                $sIn = implode(',', array_map('intval', $subIds));
                try { Database::execute("DELETE FROM `task_reviews` WHERE `task_submission_id` IN ({$sIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `task_submissions` WHERE `id` IN ({$sIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 9. Progress reports & attachments
        try {
            $reports = Database::fetchAll("SELECT `id` FROM `weekly_progress_reports` WHERE `student_id` = ?", [$studentId]);
            if (!empty($reports)) {
                $rIds = array_column($reports, 'id');
                $rIn = implode(',', array_map('intval', $rIds));
                try { Database::execute("DELETE FROM `weekly_report_attachments` WHERE `report_id` IN ({$rIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `weekly_report_task_links` WHERE `report_id` IN ({$rIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `weekly_progress_reports` WHERE `id` IN ({$rIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 10. Chat messages & attachments sent by student
        try {
            try { Database::execute("DELETE ca FROM `chat_attachments` ca JOIN `chat_messages` cm ON ca.`message_id` = cm.`id` WHERE cm.`sender_user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `chat_read_states` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `chat_delivery_states` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `chat_message_receipts` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `chat_messages` WHERE `sender_user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        } catch (\Throwable $e) {}

        // 11. Profiles, enrollments, skills, suspensions, tokens, audit logs
        try { Database::execute("DELETE FROM `class_enrollments` WHERE `student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `student_skills` WHERE `student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `student_profiles` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `user_suspensions` WHERE `user_id` = ? OR `suspended_by` = ?", [$studentId, $studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `notifications` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `email_verification_tokens` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `password_reset_tokens` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `password_reset_otps` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `login_tokens` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `remember_tokens` WHERE `user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `email_outbox` WHERE `recipient_user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `admin_password_reset_requests` WHERE `user_id` = ? OR `reviewed_by` = ?", [$studentId, $studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `recommendation_snapshots` WHERE `student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `meeting_participants` WHERE `student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `supervisor_broadcast_recipients` WHERE `student_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `proposal_deadline_reminders` WHERE `recipient_id` = ?", [$studentId]); } catch (\Throwable $e) {}
        try { Database::execute("UPDATE `audit_logs` SET `actor_user_id` = NULL WHERE `actor_user_id` = ?", [$studentId]); } catch (\Throwable $e) {}
    }

    /**
     * Purge group data when a sole member is deleted.
     */
    public static function purgeGroupData(int $groupId): void
    {
        // 1. Chats
        try {
            $chats = Database::fetchAll("SELECT `id` FROM `chat_conversations` WHERE `group_id` = ?", [$groupId]);
            if (!empty($chats)) {
                $chIds = array_column($chats, 'id');
                $chIn = implode(',', array_map('intval', $chIds));
                try { Database::execute("DELETE ca FROM `chat_attachments` ca JOIN `chat_messages` cm ON ca.`message_id` = cm.`id` WHERE cm.`conversation_id` IN ({$chIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `chat_read_states` WHERE `conversation_id` IN ({$chIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `chat_messages` WHERE `conversation_id` IN ({$chIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `chat_conversations` WHERE `id` IN ({$chIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 2. Reports
        try {
            $reports = Database::fetchAll("SELECT `id` FROM `weekly_progress_reports` WHERE `group_id` = ?", [$groupId]);
            if (!empty($reports)) {
                $rIds = array_column($reports, 'id');
                $rIn = implode(',', array_map('intval', $rIds));
                try { Database::execute("DELETE FROM `weekly_report_attachments` WHERE `report_id` IN ({$rIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `weekly_report_task_links` WHERE `report_id` IN ({$rIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `weekly_progress_reports` WHERE `id` IN ({$rIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 3. Tasks & Submissions
        try {
            $tasks = Database::fetchAll("SELECT `id` FROM `weekly_tasks` WHERE `group_id` = ?", [$groupId]);
            $gTasks = Database::fetchAll("SELECT `id` FROM `group_tasks` WHERE `group_id` = ?", [$groupId]);
            $allT = array_unique(array_merge(array_column($tasks, 'id'), array_column($gTasks, 'id')));
            if (!empty($allT)) {
                $tIn = implode(',', array_map('intval', $allT));
                $subs = Database::fetchAll("SELECT `id` FROM `task_submissions` WHERE `task_id` IN ({$tIn})");
                if (!empty($subs)) {
                    $sIds = array_column($subs, 'id');
                    $sIn = implode(',', array_map('intval', $sIds));
                    try { Database::execute("DELETE FROM `task_reviews` WHERE `task_submission_id` IN ({$sIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `task_submissions` WHERE `id` IN ({$sIn})"); } catch (\Throwable $e) {}
                }
                try { Database::execute("DELETE FROM `task_activity_history` WHERE `task_id` IN ({$tIn}) OR `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `task_required_skills` WHERE `task_id` IN ({$tIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `group_task_assignees` WHERE `task_id` IN ({$tIn})"); } catch (\Throwable $e) {}
            }
            try { Database::execute("DELETE FROM `weekly_tasks` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `group_tasks` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        } catch (\Throwable $e) {}

        // 4. Proposals
        try {
            $proposals = Database::fetchAll("SELECT `id` FROM `proposals` WHERE `group_id` = ?", [$groupId]);
            if (!empty($proposals)) {
                $prIds = array_column($proposals, 'id');
                $prIn = implode(',', array_map('intval', $prIds));
                try { Database::execute("DELETE FROM `proposal_change_requests` WHERE `proposal_id` IN ({$prIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE pv FROM `proposal_versions` pv WHERE pv.`proposal_id` IN ({$prIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `proposals` WHERE `id` IN ({$prIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 5. Plans
        try {
            $plans = Database::fetchAll("SELECT `id` FROM `project_plans` WHERE `group_id` = ?", [$groupId]);
            if (!empty($plans)) {
                $pIds = array_column($plans, 'id');
                $pIn = implode(',', array_map('intval', $pIds));
                $mods = Database::fetchAll("SELECT `id` FROM `project_modules` WHERE `plan_id` IN ({$pIn})");
                if (!empty($mods)) {
                    $mIds = array_column($mods, 'id');
                    $mIn = implode(',', array_map('intval', $mIds));
                    try { Database::execute("DELETE FROM `project_planned_tasks` WHERE `module_id` IN ({$mIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `project_module_dependencies` WHERE `module_id` IN ({$mIn}) OR `prerequisite_module_id` IN ({$mIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `project_modules` WHERE `id` IN ({$mIn})"); } catch (\Throwable $e) {}
                }
                try { Database::execute("DELETE FROM `project_rescheduling_history` WHERE `plan_id` IN ({$pIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `project_plans` WHERE `id` IN ({$pIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 6. Documentation
        try {
            $thesis = Database::fetchAll("SELECT `id` FROM `thesis_submissions` WHERE `group_id` = ?", [$groupId]);
            if (!empty($thesis)) {
                $thIds = array_column($thesis, 'id');
                $thIn = implode(',', array_map('intval', $thIds));
                try { Database::execute("DELETE FROM `thesis_versions` WHERE `thesis_submission_id` IN ({$thIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `thesis_submissions` WHERE `id` IN ({$thIn})"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        // 7. Group metadata, meetings, & members
        try { Database::execute("DELETE FROM `meeting_participants` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `meeting_targets` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `group_rename_requests` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `group_rename_history` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `group_member_change_requests` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `group_members` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
        try { Database::execute("DELETE FROM `fyp_groups` WHERE `id` = ?", [$groupId]); } catch (\Throwable $e) {}
    }

    /**
     * Safely delete an uploaded file from disk.
     */
    public static function safeDeleteFile(?string $path): void
    {
        if (empty($path)) return;
        $fullPath = GRADTRACK_ROOT . '/' . ltrim($path, '/\\');
        if (file_exists($fullPath) && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

