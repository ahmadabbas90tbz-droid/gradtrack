<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Services\EmailQueueService;

class SupervisorManagementService
{
    /**
     * Admin creates a supervisor account directly via email.
     * Generates a single-use onboarding setup link and dispatches the welcome email.
     */
    public static function createSupervisorByAdmin(array $data, int $adminId): array
    {
        $email = strtolower(trim($data['email'] ?? ''));
        $name = trim($data['name'] ?? '');
        $departmentId = (int)($data['department_id'] ?? 0);
        $staffCode = strtoupper(trim($data['staff_code'] ?? ''));

        // 1. Validate Email
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'A valid university email address is required.'];
        }

        // 2. Prevent Duplicate Accounts
        $existingUser = Database::fetchOne("SELECT `id`, `name`, `role`, `status` FROM `users` WHERE LOWER(`email`) = LOWER(?)", [$email]);
        if ($existingUser) {
            $roleLabel = ucfirst($existingUser['role']);
            $statusLabel = str_replace('_', ' ', $existingUser['status']);
            return [
                'success' => false,
                'message' => "An account with email '{$email}' already exists in GradTrack (Role: {$roleLabel}, Status: {$statusLabel}). Duplicate accounts cannot be created."
            ];
        }

        // 3. Validate Name
        if (empty($name) || strlen($name) > 150) {
            return ['success' => false, 'message' => 'Full Name is required and must not exceed 150 characters.'];
        }

        // 4. Validate Department
        $dept = Database::fetchOne("SELECT `id`, `name`, `code` FROM `departments` WHERE `id` = ?", [$departmentId]);
        if (!$dept) {
            return ['success' => false, 'message' => 'Please select a valid academic department.'];
        }

        // 5. Staff Code handling (Generate unique staff code if omitted)
        if (empty($staffCode)) {
            $prefix = !empty($dept['code']) ? $dept['code'] . '-SUP' : 'SUP';
            do {
                $staffCode = $prefix . '-' . random_int(1000, 9999);
                $exists = Database::fetchOne("SELECT 1 FROM `supervisor_profiles` WHERE `staff_code` = ?", [$staffCode]);
            } while ($exists);
        } else {
            $exists = Database::fetchOne("SELECT 1 FROM `supervisor_profiles` WHERE `staff_code` = ?", [$staffCode]);
            if ($exists) {
                return ['success' => false, 'message' => "Staff / Faculty ID '{$staffCode}' is already registered to another supervisor."];
            }
        }

        // 6. Generate cryptographically secure initial password hash (unusable until user sets password)
        $unusableSecret = bin2hex(random_bytes(32));
        $initialPasswordHash = password_hash($unusableSecret, PASSWORD_BCRYPT, ['cost' => 12]);

        Database::beginTransaction();
        try {
            // Create user with pending_email_verification status and admin creator reference
            Database::execute(
                "INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `status`, `created_by`, `created_at`)
                 VALUES (?, ?, ?, 'supervisor', 'pending_email_verification', ?, UTC_TIMESTAMP())",
                [$name, $email, $initialPasswordHash, $adminId]
            );
            $supervisorId = (int)Database::lastInsertId();

            // Create supervisor profile with Admin pre-approval metadata
            Database::execute(
                "INSERT INTO `supervisor_profiles` (`user_id`, `staff_code`, `department_id`, `verification_note`, `verified_by`, `verified_at`, `created_at`)
                 VALUES (?, ?, ?, 'Account created directly by University Administrator', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                [$supervisorId, $staffCode, $departmentId, $adminId]
            );

            // Generate single-use password setup token valid for 72 hours
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            Database::execute(
                "INSERT INTO `password_reset_tokens` (`user_id`, `token_hash`, `expires_at`, `created_at`)
                 VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 72 HOUR), UTC_TIMESTAMP())",
                [$supervisorId, $tokenHash]
            );

            // Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_CREATED_BY_ADMIN', 'users', ?, ?, ?)",
                [
                    $adminId,
                    $supervisorId,
                    json_encode([
                        'email' => $email,
                        'name' => $name,
                        'department' => $dept['name'],
                        'staff_code' => $staffCode,
                        'created_by_admin' => $adminId,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[GradTrack Admin Supervisor Creation Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Database error while creating supervisor account: ' . $e->getMessage()];
        }

        // 7. Enqueue Welcome Email via Phase 1 EmailQueueService
        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $setupLink = "{$baseUrl}/setup-account?token={$rawToken}";
        $loginLink = "{$baseUrl}/login";

        $subject = "Welcome to GradTrack — Supervisor Account Created";
        $bodyHtml = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management</span>
                </div>
                <div style='background-color: #eff6ff; border-left: 4px solid #1a56db; padding: 14px 16px; border-radius: 6px; margin-bottom: 20px;'>
                    <h3 style='margin: 0 0 4px 0; color: #1e40af; font-size: 1.1rem;'>Faculty Supervisor Account Created</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #1e3a8a;'>
                        The university FYP administration has created an authorized faculty supervisor account for you.
                    </p>
                </div>
                <p>Hello <strong>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>Your institutional supervisor profile has been successfully set up with the following details:</p>
                <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Registered Email:</td>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'>" . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Academic Department:</td>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'>" . htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Staff / Faculty ID:</td>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0; font-family: monospace;'>" . htmlspecialchars($staffCode, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Authorized Role:</td>
                        <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'><strong style='color: #1a56db;'>Faculty Supervisor</strong></td>
                    </tr>
                </table>
                <p>To activate your account and securely create your password, please click the setup button below:</p>
                <div style='text-align: center; margin: 25px 0;'>
                    <a href='" . htmlspecialchars($setupLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; padding: 13px 28px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(26, 86, 219, 0.2);'>Set Up Account Password</a>
                </div>
                <p style='font-size: 0.85rem; color: #64748b;'>
                    This setup link is cryptographically secured, single-use, and valid for 72 hours. Once your password is set, you can sign in directly through the GradTrack common login page (<a href='" . htmlspecialchars($loginLink, ENT_QUOTES, 'UTF-8') . "' style='color: #1a56db;'>" . htmlspecialchars($loginLink, ENT_QUOTES, 'UTF-8') . "</a>).
                </p>
                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP Management System &middot; Official University Academic Administration Portal
                </p>
            </div>
        ";
        $bodyPlain = "Welcome to GradTrack!\n\nThe university administrator has created your Faculty Supervisor account.\n\nRegistered Email: {$email}\nDepartment: {$dept['name']}\nStaff ID: {$staffCode}\n\nPlease complete your account setup and create your password using this secure link:\n{$setupLink}\n\n(Link is valid for 72 hours. Once set, you can log in at: {$loginLink})";

        $queueSuccess = false;
        try {
            $queueSuccess = EmailQueueService::enqueue(
                'supervisor_admin_created',
                $supervisorId,
                $email,
                $subject,
                $bodyHtml,
                $bodyPlain,
                "admin-created-sup:{$supervisorId}:" . time()
            );
        } catch (\Throwable $qe) {
            Logger::error("[GradTrack Mail Queue Error] Failed to enqueue supervisor welcome email: " . $qe->getMessage());
        }

        $emailStatusNote = $queueSuccess 
            ? "Welcome onboarding email has been queued in the notification outbox."
            : "Account created, but email queuing encountered a warning. It will be retried automatically.";

        return [
            'success' => true,
            'message' => "Supervisor account for {$name} ({$email}) was created successfully. {$emailStatusNote}",
            'supervisor_id' => $supervisorId,
            'email' => $email,
            'setup_token' => $rawToken
        ];
    }

    /**
     * Primary Supervisor invites a Co-Supervisor to an authorized FYP class.
     * Supports both existing approved supervisors and new invited faculty members.
     */
    public static function inviteCoSupervisor(int $classId, string $email, int $primarySupervisorId, ?string $optionalMessage = null): array
    {
        $email = strtolower(trim($email));
        $optionalMessage = trim($optionalMessage ?? '');

        // 1. Verify class existence and primary supervisor authorization
        $class = Database::fetchOne(
            "SELECT fc.*, d.`name` AS `department_name`, d.`code` AS `department_code`,
                    u.`name` AS `primary_supervisor_name`, u.`email` AS `primary_supervisor_email`
             FROM `fyp_classes` fc
             JOIN `departments` d ON fc.`department_id` = d.`id`
             JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
             WHERE fc.`id` = ?",
            [$classId]
        );

        if (!$class) {
            return ['success' => false, 'message' => 'Class not found.'];
        }

        if ($class['status'] !== 'active') {
            return ['success' => false, 'message' => 'Cannot add Co-Supervisors to an archived class.'];
        }

        if (!ClassService::isPrimarySupervisorOfClass($primarySupervisorId, $classId) || (int)$class['primary_supervisor_id'] !== $primarySupervisorId) {
            return ['success' => false, 'message' => 'Unauthorized: Only the designated Primary Supervisor can invite Co-Supervisors to this class.'];
        }

        // 2. Validate email format
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Please provide a valid email address for the Co-Supervisor.'];
        }

        // Prevent inviting the primary supervisor themselves
        if (strtolower($class['primary_supervisor_email']) === $email) {
            return ['success' => false, 'message' => 'You are already the Primary Supervisor of this class.'];
        }

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $loginLink = "{$baseUrl}/login";

        // 3. Check if user already exists
        $existingUser = Database::fetchOne("SELECT * FROM `users` WHERE LOWER(`email`) = LOWER(?)", [$email]);

        if ($existingUser) {
            // Case A: User exists
            if ($existingUser['role'] !== 'supervisor') {
                $roleName = ucfirst($existingUser['role']);
                return [
                    'success' => false,
                    'message' => "The email '{$email}' is already registered as a {$roleName} account. Only faculty supervisors can be assigned as Co-Supervisors."
                ];
            }

            $coSupervisorId = (int)$existingUser['id'];

            // Check existing assignment in class_supervisors
            $existingAssignment = Database::fetchOne(
                "SELECT * FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ?",
                [$classId, $coSupervisorId]
            );

            if ($existingAssignment) {
                if ($existingAssignment['status'] === 'active') {
                    return [
                        'success' => false,
                        'message' => "Supervisor {$existingUser['name']} is already an active Co-Supervisor for this class."
                    ];
                }
                if ($existingAssignment['status'] === 'suspended') {
                    return [
                        'success' => false,
                        'message' => "Supervisor {$existingUser['name']} has had their class access suspended. Please reactivate them from the supervisors table."
                    ];
                }
            }

            Database::beginTransaction();
            try {
                // If supervisor is already approved globally by Admin, assignment is active; otherwise pending_approval
                $assignmentStatus = ($existingUser['status'] === 'active') ? 'active' : 'pending_approval';

                if ($existingAssignment) {
                    Database::execute(
                        "UPDATE `class_supervisors` 
                         SET `status` = ?, `role` = 'co_supervisor', `notes` = ?, `invited_at` = UTC_TIMESTAMP(), `added_by` = ?,
                             `revoked_by` = NULL, `revoked_at` = NULL, `revocation_reason` = NULL, `updated_at` = UTC_TIMESTAMP()
                         WHERE `id` = ?",
                        [$assignmentStatus, $optionalMessage, $primarySupervisorId, (int)$existingAssignment['id']]
                    );
                } else {
                    Database::execute(
                        "INSERT INTO `class_supervisors` (`class_id`, `supervisor_id`, `role`, `status`, `notes`, `invited_at`, `added_by`, `created_at`)
                         VALUES (?, ?, 'co_supervisor', ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP())",
                        [$classId, $coSupervisorId, $assignmentStatus, $optionalMessage, $primarySupervisorId]
                    );
                }

                // Ensure cohort scope exists for this supervisor if class cohort is set
                if (!empty($class['cohort_id'])) {
                    $hasScope = Database::fetchOne(
                        "SELECT 1 FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?",
                        [$coSupervisorId, (int)$class['cohort_id']]
                    );
                    if (!$hasScope) {
                        Database::execute(
                            "INSERT INTO `supervisor_cohorts` (`supervisor_id`, `cohort_id`, `granted_by`, `created_at`)
                             VALUES (?, ?, ?, UTC_TIMESTAMP())",
                            [$coSupervisorId, (int)$class['cohort_id'], $primarySupervisorId]
                        );
                    }
                }

                // In-app notification
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'co_supervisor_assigned', 'Assigned as Co-Supervisor', ?)",
                    [$coSupervisorId, "{$class['primary_supervisor_name']} has assigned you as Co-Supervisor for class '{$class['name']}'."]
                );

                // Audit log
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'CO_SUPERVISOR_ASSIGNED_EXISTING', 'fyp_classes', ?, ?, ?)",
                    [
                        $primarySupervisorId,
                        $classId,
                        json_encode([
                            'class_id' => $classId,
                            'supervisor_id' => $coSupervisorId,
                            'email' => $email,
                            'status' => $assignmentStatus,
                            'message' => $optionalMessage
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );

                Database::commit();
            } catch (\Throwable $e) {
                if (Database::getConnection()->inTransaction()) {
                    Database::rollBack();
                }
                Logger::error("[GradTrack Co-Supervisor Error] " . $e->getMessage());
                return ['success' => false, 'message' => 'Failed to link supervisor to class: ' . $e->getMessage()];
            }

            // Enqueue Notification Email for existing supervisor (NO credentials changed)
            $subject = "GradTrack — Co-Supervisor Invitation";
            $messageSection = !empty($optionalMessage) ? "
                <div style='background-color: #f8fafc; border-left: 4px solid #1a56db; padding: 12px 16px; margin: 18px 0; border-radius: 4px;'>
                    <strong>Message from " . htmlspecialchars($class['primary_supervisor_name'], ENT_QUOTES, 'UTF-8') . ":</strong><br>
                    <p style='margin: 6px 0 0 0; font-style: italic; color: #334155;'>" . nl2br(htmlspecialchars($optionalMessage, ENT_QUOTES, 'UTF-8')) . "</p>
                </div>
            " : "";

            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <h2 style='color: #1a56db; margin: 0 0 10px 0;'>GradTrack — Co-Supervisor Invitation</h2>
                    <p>Hello <strong>" . htmlspecialchars($existingUser['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>
                        <strong>" . htmlspecialchars($class['primary_supervisor_name'], ENT_QUOTES, 'UTF-8') . "</strong> has invited you to serve as <strong>Co-Supervisor</strong> for an FYP class.
                    </p>
                    <table style='width: 100%; border-collapse: collapse; margin: 18px 0; font-size: 0.92rem;'>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Class Name:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'><strong>" . htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8') . "</strong> (" . htmlspecialchars($class['class_code'], ENT_QUOTES, 'UTF-8') . ")</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Academic Department:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'>" . htmlspecialchars($class['department_name'], ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Primary Supervisor:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'>" . htmlspecialchars($class['primary_supervisor_name'], ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Role:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'><strong style='color: #1a56db;'>Co-Supervisor</strong></td>
                        </tr>
                    </table>
                    {$messageSection}
                    <p>You can access this class, review proposal submissions, and collaborate on FYP groups by logging into your existing GradTrack account:</p>
                    <div style='text-align: center; margin: 25px 0;'>
                        <a href='" . htmlspecialchars($loginLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; padding: 12px 26px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;'>Sign In to GradTrack</a>
                    </div>
                    <p style='font-size: 0.85rem; color: #64748b;'>
                        Your existing account credentials remain unchanged.
                    </p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8rem; color: #94a3b8; text-align: center;'>GradTrack FYP Management System</p>
                </div>
            ";
            $bodyPlain = "Hello {$existingUser['name']},\n\n{$class['primary_supervisor_name']} has invited you as Co-Supervisor for FYP class: {$class['name']} ({$class['class_code']}).\nDepartment: {$class['department_name']}\n\nYou can access the class by signing in at: {$loginLink}\n\nYour existing credentials remain unchanged.";

            EmailQueueService::enqueue(
                'co_supervisor_invited',
                $coSupervisorId,
                $email,
                $subject,
                $bodyHtml,
                $bodyPlain,
                "co-sup-invite-existing:{$classId}:{$coSupervisorId}:" . time()
            );

            return [
                'success' => true,
                'is_new_user' => false,
                'message' => "Co-Supervisor assignment email sent to {$existingUser['name']} ({$email}). The supervisor has been linked to class '{$class['name']}'."
            ];

        } else {
            // Case B: User does NOT exist -> Create pending supervisor onboarding record
            $defaultName = ucwords(str_replace(['.', '_', '-'], ' ', explode('@', $email)[0]));
            if (empty($defaultName)) {
                $defaultName = "Faculty Supervisor";
            }

            // Generate unique staff code
            $deptPrefix = !empty($class['department_code']) ? $class['department_code'] . '-SUP' : 'SUP';
            do {
                $staffCode = $deptPrefix . '-' . random_int(1000, 9999);
                $exists = Database::fetchOne("SELECT 1 FROM `supervisor_profiles` WHERE `staff_code` = ?", [$staffCode]);
            } while ($exists);

            $unusableSecret = bin2hex(random_bytes(32));
            $initialHash = password_hash($unusableSecret, PASSWORD_BCRYPT, ['cost' => 12]);

            Database::beginTransaction();
            try {
                // Create pending user (requires email verification & admin approval)
                Database::execute(
                    "INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `status`, `created_by`, `created_at`)
                     VALUES (?, ?, ?, 'supervisor', 'pending_admin_approval', ?, UTC_TIMESTAMP())",
                    [$defaultName, $email, $initialHash, $primarySupervisorId]
                );
                $newSupervisorId = (int)Database::lastInsertId();

                // Create profile
                Database::execute(
                    "INSERT INTO `supervisor_profiles` (`user_id`, `staff_code`, `department_id`, `verification_note`, `created_at`)
                     VALUES (?, ?, ?, ?, UTC_TIMESTAMP())",
                    [
                        $newSupervisorId,
                        $staffCode,
                        (int)$class['department_id'],
                        "Invited as Co-Supervisor for class '{$class['name']}' by Primary Supervisor {$class['primary_supervisor_name']}"
                    ]
                );

                // Create class_supervisors record with pending_approval status
                Database::execute(
                    "INSERT INTO `class_supervisors` (`class_id`, `supervisor_id`, `role`, `status`, `notes`, `invited_at`, `added_by`, `created_at`)
                     VALUES (?, ?, 'co_supervisor', 'pending_approval', ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP())",
                    [$classId, $newSupervisorId, $optionalMessage, $primarySupervisorId]
                );

                // Generate setup token (valid for 72 hours)
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                Database::execute(
                    "INSERT INTO `password_reset_tokens` (`user_id`, `token_hash`, `expires_at`, `created_at`)
                     VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 72 HOUR), UTC_TIMESTAMP())",
                    [$newSupervisorId, $tokenHash]
                );

                // Notify all active Admins of new Co-Supervisor invitation awaiting verification
                $admins = Database::fetchAll("SELECT `id` FROM `users` WHERE `role` = 'admin' AND `status` = 'active'");
                foreach ($admins as $adm) {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'supervisor_onboarding_pending', 'New Co-Supervisor Onboarding', ?)",
                        [
                            (int)$adm['id'],
                            "{$class['primary_supervisor_name']} has invited a new faculty supervisor ({$email}) for class '{$class['name']}'."
                        ]
                    );
                }

                // Audit log
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'CO_SUPERVISOR_INVITED_NEW', 'fyp_classes', ?, ?, ?)",
                    [
                        $primarySupervisorId,
                        $classId,
                        json_encode([
                            'class_id' => $classId,
                            'new_supervisor_id' => $newSupervisorId,
                            'email' => $email,
                            'staff_code' => $staffCode,
                            'message' => $optionalMessage
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );

                Database::commit();
            } catch (\Throwable $e) {
                if (Database::getConnection()->inTransaction()) {
                    Database::rollBack();
                }
                Logger::error("[GradTrack Co-Supervisor Error] " . $e->getMessage());
                return ['success' => false, 'message' => 'Failed to create Co-Supervisor invitation: ' . $e->getMessage()];
            }

            // Enqueue Co-Supervisor Invitation Email with secure onboarding setup link
            $setupLink = "{$baseUrl}/setup-account?token={$rawToken}";
            $subject = "GradTrack — Co-Supervisor Invitation";

            $messageSection = !empty($optionalMessage) ? "
                <div style='background-color: #f8fafc; border-left: 4px solid #1a56db; padding: 12px 16px; margin: 18px 0; border-radius: 4px;'>
                    <strong>Message from " . htmlspecialchars($class['primary_supervisor_name'], ENT_QUOTES, 'UTF-8') . ":</strong><br>
                    <p style='margin: 6px 0 0 0; font-style: italic; color: #334155;'>" . nl2br(htmlspecialchars($optionalMessage, ENT_QUOTES, 'UTF-8')) . "</p>
                </div>
            " : "";

            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <h2 style='color: #1a56db; margin: 0 0 10px 0;'>GradTrack — Co-Supervisor Invitation</h2>
                    <p>Hello,</p>
                    <p>
                        <strong>" . htmlspecialchars($class['primary_supervisor_name'], ENT_QUOTES, 'UTF-8') . "</strong> has invited you to join the faculty teaching team as <strong>Co-Supervisor</strong> for an FYP class.
                    </p>
                    <table style='width: 100%; border-collapse: collapse; margin: 18px 0; font-size: 0.92rem;'>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Assigned Class:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'><strong>" . htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8') . "</strong> (" . htmlspecialchars($class['class_code'], ENT_QUOTES, 'UTF-8') . ")</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Academic Department:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'>" . htmlspecialchars($class['department_name'], ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Primary Supervisor:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'>" . htmlspecialchars($class['primary_supervisor_name'], ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Designated Role:</td>
                            <td style='padding: 8px 12px; border: 1px solid #e2e8f0;'><strong style='color: #1a56db;'>Co-Supervisor</strong></td>
                        </tr>
                    </table>
                    {$messageSection}
                    <p>Please click the button below to set up your account password and verify your email address:</p>
                    <div style='text-align: center; margin: 25px 0;'>
                        <a href='" . htmlspecialchars($setupLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; padding: 13px 28px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;'>Complete Account Setup</a>
                    </div>
                    <p style='font-size: 0.85rem; color: #64748b;'>
                        This single-use invitation link is valid for 72 hours. To maintain university institutional governance, full dashboard and class access will be activated once your faculty credentials are confirmed by the FYP Administration.
                    </p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8rem; color: #94a3b8; text-align: center;'>GradTrack FYP Management System</p>
                </div>
            ";
            $bodyPlain = "Hello,\n\n{$class['primary_supervisor_name']} has invited you as Co-Supervisor for FYP class: {$class['name']} ({$class['class_code']}).\nDepartment: {$class['department_name']}\n\nPlease complete your account setup and create your password using this secure link:\n{$setupLink}\n\n(This invitation link is valid for 72 hours).";

            EmailQueueService::enqueue(
                'co_supervisor_invited',
                $newSupervisorId,
                $email,
                $subject,
                $bodyHtml,
                $bodyPlain,
                "co-sup-invite-new:{$classId}:{$newSupervisorId}:" . time()
            );

            return [
                'success' => true,
                'is_new_user' => true,
                'message' => "Co-Supervisor invitation dispatched to {$email}. A pending onboarding account has been generated awaiting the faculty member's setup and administrative verification."
            ];
        }
    }

    /**
     * Retrieve user and profile information for account setup display.
     */
    public static function getAccountSetupInfo(string $rawToken): ?array
    {
        if (empty($rawToken)) {
            return null;
        }

        $tokenHash = hash('sha256', $rawToken);
        $record = Database::fetchOne(
            "SELECT prt.*, u.`name`, u.`email`, u.`role`, u.`status`, u.`email_verified_at`,
                    sp.`staff_code`, sp.`department_id`, sp.`verified_by`,
                    d.`name` AS `department_name`
             FROM `password_reset_tokens` prt
             JOIN `users` u ON prt.`user_id` = u.`id`
             LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE prt.`token_hash` = ? AND prt.`used_at` IS NULL AND prt.`expires_at` > UTC_TIMESTAMP()",
            [$tokenHash]
        );

        return $record ?: null;
    }

    /**
     * Process onboarding password setup, email verification, and status activation.
     */
    public static function setupAccountPassword(string $rawToken, string $password, string $confirmPassword, ?string $updatedName = null): array
    {
        $info = self::getAccountSetupInfo($rawToken);
        if (!$info) {
            return [
                'success' => false,
                'message' => 'This account setup link is invalid, expired, or has already been used. Please contact the administrator.'
            ];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters long.'];
        }

        if ($password !== $confirmPassword) {
            return ['success' => false, 'message' => 'Password and confirmation password do not match.'];
        }

        $userId = (int)$info['user_id'];
        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $newSalt = bin2hex(random_bytes(16));

        // Name update if provided
        $nameToSet = $info['name'];
        if (!empty($updatedName)) {
            $trimmedName = trim($updatedName);
            if (strlen($trimmedName) >= 3 && strlen($trimmedName) <= 150) {
                $nameToSet = $trimmedName;
            }
        }

        // Determine activation status:
        // If Admin created and pre-verified the account (verified_by is not null), status becomes 'active'.
        // If invited by primary supervisor without admin pre-approval, status remains 'pending_admin_approval'.
        $isAdminPreApproved = !empty($info['verified_by']);
        $newStatus = $isAdminPreApproved ? 'active' : 'pending_admin_approval';

        Database::beginTransaction();
        try {
            // 1. Invalidate token
            Database::execute(
                "UPDATE `password_reset_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [(int)$info['id']]
            );

            // 2. Update user credentials, name, email verification, and status
            Database::execute(
                "UPDATE `users` 
                 SET `name` = ?, `password_hash` = ?, `session_salt` = ?, `password_changed_at` = UTC_TIMESTAMP(),
                     `email_verified_at` = UTC_TIMESTAMP(), `status` = ?, `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$nameToSet, $newHash, $newSalt, $newStatus, $userId]
            );

            // 3. If Admin pre-approved, activate any pending class_supervisors assignments
            if ($isAdminPreApproved) {
                Database::execute(
                    "UPDATE `class_supervisors` 
                     SET `status` = 'active', `updated_at` = UTC_TIMESTAMP() 
                     WHERE `supervisor_id` = ? AND `status` = 'pending_approval'",
                    [$userId]
                );

                // Ensure supervisor_cohorts scope for assigned classes
                $assignedClasses = Database::fetchAll(
                    "SELECT cs.`class_id`, cs.`added_by`, fc.`cohort_id` 
                     FROM `class_supervisors` cs
                     JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
                     WHERE cs.`supervisor_id` = ? AND cs.`status` = 'active'",
                    [$userId]
                );
                foreach ($assignedClasses as $ac) {
                    if (!empty($ac['cohort_id'])) {
                        $hasScope = Database::fetchOne(
                            "SELECT 1 FROM `supervisor_cohorts` WHERE `supervisor_id` = ? AND `cohort_id` = ?",
                            [$userId, (int)$ac['cohort_id']]
                        );
                        if (!$hasScope) {
                            Database::execute(
                                "INSERT INTO `supervisor_cohorts` (`supervisor_id`, `cohort_id`, `granted_by`, `created_at`)
                                 VALUES (?, ?, ?, UTC_TIMESTAMP())",
                                [$userId, (int)$ac['cohort_id'], $ac['added_by'] ?? $userId]
                            );
                        }
                    }
                }
            }

            // 4. Audit Log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_ACCOUNT_SETUP_COMPLETED', 'users', ?, ?, ?)",
                [
                    $userId,
                    $userId,
                    json_encode([
                        'email' => $info['email'],
                        'status' => $newStatus,
                        'admin_pre_approved' => $isAdminPreApproved,
                        'email_verified' => true
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[GradTrack Account Setup Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to complete account setup: ' . $e->getMessage()];
        }

        // 5. Enqueue security confirmation email
        $subject = "GradTrack — Account Setup Completed";
        $bodyHtml = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <h3 style='color: #16a34a; margin: 0 0 10px 0;'>Account Setup Completed Successfully</h3>
                <p>Hello <strong>" . htmlspecialchars($nameToSet, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>Your password has been successfully established and your registered email address has been verified.</p>
                <p>You can now sign in to your GradTrack dashboard using your email address and your new password.</p>
                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center;'>GradTrack FYP Management System</p>
            </div>
        ";
        $bodyPlain = "Hello {$nameToSet},\n\nYour GradTrack account setup is complete and your password has been set.\nYou can now log in to the portal.";

        EmailQueueService::enqueue(
            'supervisor_account_setup',
            $userId,
            $info['email'],
            $subject,
            $bodyHtml,
            $bodyPlain,
            "sup-setup-complete:{$userId}:" . time()
        );

        $successMsg = $isAdminPreApproved
            ? "Your account setup is complete! Your faculty supervisor account is active and you can now sign in."
            : "Your account setup is complete! Your email has been verified. Once university administrators verify your faculty profile, full access will be enabled.";

        return [
            'success' => true,
            'message' => $successMsg,
            'is_active' => $isAdminPreApproved
        ];
    }
}
