<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Session;

class AuthService
{
    /**
     * Validate student username format, length, and reserved names.
     */
    public static function validateUsername(string $username): ?string
    {
        $username = trim($username);
        if (empty($username)) {
            return 'Username is required.';
        }

        if (strlen($username) < 4 || strlen($username) > 20) {
            return 'Username must be between 4 and 20 characters long.';
        }

        // Must start with a letter, followed by letters, numbers, or underscores, no spaces
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{3,19}$/', $username)) {
            return 'Username must start with a letter and contain only letters, numbers, and underscores (no spaces).';
        }

        $reserved = ['admin', 'administrator', 'supervisor', 'system', 'root', 'gradtrack', 'coordinator'];
        if (in_array(strtolower($username), $reserved, true)) {
            return 'This username is reserved and cannot be registered.';
        }

        return null;
    }

    /**
     * Check if a username is available (case-insensitive) and not reserved.
     */
    public static function isUsernameAvailable(string $username, ?int $excludeUserId = null): bool
    {
        if (self::validateUsername($username) !== null) {
            return false;
        }

        $sql = "SELECT `id` FROM `users` WHERE LOWER(`username`) = LOWER(?)";
        $params = [trim($username)];

        if ($excludeUserId !== null) {
            $sql .= " AND `id` != ?";
            $params[] = $excludeUserId;
        }

        $existing = Database::fetchOne($sql, $params);
        return empty($existing);
    }

    /**
     * Self-register a new student account.
     */
    public static function registerStudent(array $data): array
    {
        $name = trim($data['name'] ?? '');
        $username = trim($data['username'] ?? '');
        $rollNo = strtoupper(trim($data['roll_no'] ?? ''));
        $email = strtolower(trim($data['email'] ?? ''));
        $departmentId = (int)($data['department_id'] ?? 0);
        $cohortId = (int)($data['cohort_id'] ?? 0);
        $password = $data['password'] ?? '';
        $confirmPassword = $data['confirm_password'] ?? '';
        $skills = $data['skills'] ?? []; // Array of ['skill_id' => ..., 'proficiency' => ...]

        // Validation
        $errors = [];

        if (empty($name) || strlen($name) > 150) {
            $errors['name'] = 'Full Name is required and must not exceed 150 characters.';
        }

        $usernameErr = self::validateUsername($username);
        if ($usernameErr !== null) {
            $errors['username'] = $usernameErr;
        } elseif (!self::isUsernameAvailable($username)) {
            $errors['username'] = 'This username is already taken. Please choose another username.';
        }

        if (empty($rollNo) || strlen($rollNo) > 50) {
            $errors['roll_no'] = 'University Roll Number is required.';
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'A valid registered email address is required.';
        }

        if ($departmentId <= 0) {
            $errors['department_id'] = 'Please select a valid academic department.';
        }

        if ($cohortId <= 0) {
            $errors['cohort_id'] = 'Please select your academic batch / cohort.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters long.';
        }

        if ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Password confirmation does not match.';
        }

        if (empty($skills) || !is_array($skills)) {
            $errors['skills'] = 'Please select at least one programming language or technical skill.';
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        // Check department & cohort validity
        $cohort = Database::fetchOne(
            "SELECT `id` FROM `cohorts` WHERE `id` = ? AND `department_id` = ? AND `is_active` = 1",
            [$cohortId, $departmentId]
        );
        if (!$cohort) {
            return ['success' => false, 'errors' => ['cohort_id' => 'Selected cohort does not belong to the chosen department or is inactive.']];
        }

        // Check unique email in users table
        $existingEmail = Database::fetchOne("SELECT `id` FROM `users` WHERE `email` = ?", [$email]);
        if ($existingEmail) {
            return ['success' => false, 'errors' => ['email' => 'This email address is already registered in GradTrack.']];
        }

        // Check unique roll number in student_profiles
        $existingRoll = Database::fetchOne("SELECT `user_id` FROM `student_profiles` WHERE `roll_no` = ?", [$rollNo]);
        if ($existingRoll) {
            return ['success' => false, 'errors' => ['roll_no' => 'This University Roll Number is already registered.']];
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        Database::beginTransaction();

        try {
            // 1. Create User
            Database::execute(
                "INSERT INTO `users` (`name`, `username`, `email`, `password_hash`, `role`, `status`)
                 VALUES (?, ?, ?, ?, 'student', 'pending_email_verification')",
                [$name, $username, $email, $passwordHash]
            );
            $userId = (int)Database::lastInsertId();

            // 2. Create Student Profile
            Database::execute(
                "INSERT INTO `student_profiles` (`user_id`, `roll_no`, `department_id`, `cohort_id`)
                 VALUES (?, ?, ?, ?)",
                [$userId, $rollNo, $departmentId, $cohortId]
            );

            // 3. Attach Selected Skills
            $validProficiencies = ['beginner', 'intermediate', 'advanced'];
            $insertedSkills = 0;

            foreach ($skills as $item) {
                $skillId = (int)($item['skill_id'] ?? 0);
                $proficiency = strtolower(trim($item['proficiency'] ?? 'beginner'));

                if ($skillId > 0 && in_array($proficiency, $validProficiencies, true)) {
                    Database::execute(
                        "INSERT INTO `student_skills` (`student_id`, `skill_id`, `proficiency`)
                         VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE `proficiency` = VALUES(`proficiency`)",
                        [$userId, $skillId, $proficiency]
                    );
                    $insertedSkills++;
                }
            }

            if ($insertedSkills === 0) {
                Database::rollBack();
                return ['success' => false, 'errors' => ['skills' => 'Please select at least one valid technical skill and proficiency level.']];
            }

            // 4. Generate Single-Use Email Verification Token
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            Database::execute(
                "INSERT INTO `email_verification_tokens` (`user_id`, `token_hash`, `expires_at`)
                 VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))",
                [$userId, $tokenHash]
            );

            // 5. Record Audit Log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'STUDENT_REGISTERED', 'users', ?, ?, ?)",
                [
                    $userId,
                    $userId,
                    json_encode(['email' => $email, 'roll_no' => $rollNo, 'department_id' => $departmentId, 'cohort_id' => $cohortId]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Auth Error] " . $e->getMessage());
            return ['success' => false, 'errors' => ['general' => 'Registration failed due to a system error. Please try again.']];
        }

        // 6. Enqueue Verification Email AFTER successful commit so outer transaction is never disrupted
        try {
            $appUrl = rtrim(Config::get('app.url'), '/');
            $verifyLink = "{$appUrl}/verify-email?token={$rawToken}";

            $subject = "GradTrack — Verify Your Student Email Address";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                    <h2 style='color: #0284c7; margin-bottom: 15px;'>Welcome to GradTrack, " . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "!</h2>
                    <p>Thank you for registering for the Final Year Project Management System.</p>
                    <p><strong>Roll Number:</strong> " . htmlspecialchars($rollNo, ENT_QUOTES, 'UTF-8') . "</p>
                    <p>To verify that you own this registered email address, please click the button below:</p>
                    <p style='text-align: center; margin: 25px 0;'>
                        <a href='" . htmlspecialchars($verifyLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #0284c7; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Verify Email Address</a>
                    </p>
                    <p style='font-size: 0.9em; color: #64748b;'>This link is valid for 24 hours. If you did not create an account on GradTrack, you can safely ignore this email.</p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                </div>
            ";
            $bodyPlain = "Hello {$name},\n\nThank you for registering on GradTrack FYP System.\nRoll Number: {$rollNo}\n\nPlease verify your email by opening this link:\n{$verifyLink}\n\nThis verification link expires in 24 hours.";

            EmailQueueService::enqueue(
                'student_email_verification',
                $userId,
                $email,
                $subject,
                $bodyHtml,
                $bodyPlain,
                "email-verify:{$userId}:{$tokenHash}"
            );
        } catch (\Throwable $mailEx) {
            error_log("[GradTrack Mail Warning] Failed to enqueue student verification email: " . $mailEx->getMessage());
        }

        return [
            'success' => true,
            'user_id' => $userId,
            'email' => $email,
            'raw_token' => $rawToken // Useful for automated testing / CLI
        ];
    }

    /**
     * Verify single-use email verification token.
     */
    public static function verifyEmailToken(string $rawToken): array
    {
        if (empty($rawToken)) {
            return ['success' => false, 'message' => 'Verification token is missing.'];
        }

        $tokenHash = hash('sha256', $rawToken);

        $tokenRecord = Database::fetchOne(
            "SELECT * FROM `email_verification_tokens` WHERE `token_hash` = ?",
            [$tokenHash]
        );

        if (!$tokenRecord) {
            return ['success' => false, 'message' => 'Invalid or unrecognized email verification token.'];
        }

        if (!empty($tokenRecord['used_at'])) {
            return ['success' => false, 'message' => 'This email verification token has already been used.'];
        }

        // Check expiration in UTC
        $expiresAt = strtotime($tokenRecord['expires_at'] . ' UTC');
        if ($expiresAt < time()) {
            return ['success' => false, 'message' => 'This verification token has expired. Please request a new verification email.'];
        }

        $userId = (int)$tokenRecord['user_id'];
        $user = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$userId]);

        if (!$user) {
            return ['success' => false, 'message' => 'Associated user account was not found.'];
        }

        Database::beginTransaction();

        try {
            // Mark token used
            Database::execute(
                "UPDATE `email_verification_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [(int)$tokenRecord['id']]
            );

            // If student, status becomes active (enrollment approval is handled by Supervisor)
            // If supervisor, status becomes pending_admin_approval (Admin verifies supervisor credentials)
            $newStatus = ($user['role'] === 'supervisor') ? 'pending_admin_approval' : 'active';
            Database::execute(
                "UPDATE `users` SET `status` = ?, `email_verified_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$newStatus, $userId]
            );

            // Record audit log
            $auditAction = ($user['role'] === 'supervisor') ? 'SUPERVISOR_EMAIL_VERIFIED' : 'STUDENT_EMAIL_VERIFIED';
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, ?, 'users', ?, ?, ?)",
                [
                    $userId,
                    $auditAction,
                    $userId,
                    json_encode(['email' => $user['email'], 'role' => $user['role'], 'previous_status' => $user['status'], 'new_status' => $newStatus]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            $successMsg = ($user['role'] === 'supervisor')
                ? 'Your email has been successfully verified! Your supervisor account is now pending Admin faculty credential verification.'
                : 'Your email has been successfully verified! You may now sign in and join your supervisor\'s FYP class.';

            return [
                'success' => true,
                'message' => $successMsg,
                'user' => $user
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Auth Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while verifying your email. Please try again.'];
        }
    }

    /**
     * Resend verification email.
     */
    public static function resendVerificationEmail(string $email): array
    {
        $email = strtolower(trim($email));
        $user = Database::fetchOne("SELECT `id`, `name`, `status` FROM `users` WHERE `email` = ?", [$email]);

        if (!$user) {
            // Security: Avoid account enumeration
            return ['success' => true, 'message' => 'If an unverified account exists for this email, a new verification link has been sent.'];
        }

        if ($user['status'] !== 'pending_email_verification') {
            return ['success' => false, 'message' => 'This email address has already been verified or does not require verification.'];
        }

        $userId = (int)$user['id'];

        // Rate limit: Check if a token was issued in the last 2 minutes
        $recentToken = Database::fetchOne(
            "SELECT `id` FROM `email_verification_tokens` WHERE `user_id` = ? AND `created_at` > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 MINUTE)",
            [$userId]
        );
        if ($recentToken) {
            return ['success' => false, 'message' => 'A verification email was recently sent. Please wait 2 minutes before requesting another.'];
        }

        // Invalidate old tokens
        Database::execute(
            "UPDATE `email_verification_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `used_at` IS NULL",
            [$userId]
        );

        // Generate new token
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        Database::execute(
            "INSERT INTO `email_verification_tokens` (`user_id`, `token_hash`, `expires_at`)
             VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))",
            [$userId, $tokenHash]
        );

        $appUrl = rtrim(Config::get('app.url'), '/');
        $verifyLink = "{$appUrl}/verify-email?token={$rawToken}";
        $subject = "GradTrack — New Email Verification Link";
        $bodyHtml = "<p>Hello " . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . ",</p><p>Here is your new email verification link:</p><p><a href='{$verifyLink}'>{$verifyLink}</a></p>";
        $bodyPlain = "Hello {$user['name']},\n\nHere is your new email verification link:\n{$verifyLink}";

        EmailQueueService::enqueue(
            'student_email_verification',
            $userId,
            $email,
            $subject,
            $bodyHtml,
            $bodyPlain,
            "email-verify:{$userId}:{$tokenHash}"
        );

        return ['success' => true, 'message' => 'A new email verification link has been sent to your registered email address.'];
    }

    /**
     * Authenticate user with credentials and rate limiting.
     */
    public static function login(string $email, string $password, string $ipAddress, bool $remember = false): array
    {
        $loginInput = trim($email);

        // 1. Rate Limiting Check (Max 5 failed attempts in 15 mins per IP/loginInput)
        Session::start();
        $rateLimitKey = 'login_attempts_' . md5($ipAddress . '_' . strtolower($loginInput));
        $attemptsData = Session::get($rateLimitKey, ['count' => 0, 'last_attempt' => time()]);

        if ($attemptsData['count'] >= 5 && (time() - $attemptsData['last_attempt'] < 900)) {
            $remainingMinutes = ceil((900 - (time() - $attemptsData['last_attempt'])) / 60);
            return [
                'success' => false,
                'status' => 'rate_limited',
                'message' => "Too many failed login attempts. Please try again in {$remainingMinutes} minute(s)."
            ];
        }

        // 2. Fetch User Record by email or username (with resilient fallback if session_salt is not yet migrated)
        try {
            $user = Database::fetchOne(
                "SELECT `id`, `name`, `username`, `email`, `password_hash`, `role`, `status`, `session_salt` 
                 FROM `users` 
                 WHERE LOWER(`email`) = LOWER(?) OR LOWER(`username`) = LOWER(?)",
                [$loginInput, $loginInput]
            );
        } catch (\Throwable $e) {
            $user = Database::fetchOne(
                "SELECT `id`, `name`, `username`, `email`, `password_hash`, `role`, `status` 
                 FROM `users` 
                 WHERE LOWER(`email`) = LOWER(?) OR LOWER(`username`) = LOWER(?)",
                [$loginInput, $loginInput]
            );
            if ($user) {
                $user['session_salt'] = null;
            }
        }

        if (!$user || !password_verify($password, $user['password_hash'])) {
            // Increment failed counter
            $attemptsData['count']++;
            $attemptsData['last_attempt'] = time();
            Session::set($rateLimitKey, $attemptsData);

            return [
                'success' => false,
                'status' => 'invalid_credentials',
                'message' => 'Invalid email address or password.'
            ];
        }

        // Reset rate limiter on successful password match
        Session::remove($rateLimitKey);

        // 3. Status checks
        if ($user['status'] === 'pending_email_verification') {
            return [
                'success' => false,
                'status' => 'pending_email_verification',
                'message' => 'Please verify your email address before signing in. Check your inbox for the verification link.',
                'user' => $user
            ];
        }

        if ($user['status'] === 'pending_admin_approval') {
            if ($user['role'] === 'student') {
                // Under updated workflow, student approval is handled directly by the Supervisor via class enrollment
                Database::execute("UPDATE `users` SET `status` = 'active' WHERE `id` = ?", [(int)$user['id']]);
                $user['status'] = 'active';
            } else {
                return [
                    'success' => false,
                    'status' => 'pending_admin_approval',
                    'message' => 'Your email has been verified, but your supervisor account is awaiting faculty credential verification by the University Admin.',
                    'user' => $user
                ];
            }
        }

        if ($user['status'] === 'rejected') {
            // Fetch rejection note based on role
            if ($user['role'] === 'supervisor') {
                $profile = Database::fetchOne("SELECT `verification_note` FROM `supervisor_profiles` WHERE `user_id` = ?", [(int)$user['id']]);
            } else {
                $profile = Database::fetchOne("SELECT `verification_note` FROM `student_profiles` WHERE `user_id` = ?", [(int)$user['id']]);
            }
            $reason = $profile['verification_note'] ?? 'Account registration rejected by Admin.';
            return [
                'success' => false,
                'status' => 'rejected',
                'message' => 'Your account registration was rejected.',
                'reason' => $reason,
                'user' => $user
            ];
        }

        // 3.5 Dynamic Effective Suspension & Access Verification (Direct, Inherited, and Offboarded)
        $effective = SuspensionService::checkEffectiveAccess((int)$user['id']);
        if (!$effective['allowed']) {
            return [
                'success' => false,
                'status' => ($effective['type'] === 'offboarded') ? 'offboarded' : 'suspended',
                'message' => $effective['message'],
                'user' => $user
            ];
        }

        if ($user['status'] !== 'active') {
            return [
                'success' => false,
                'status' => 'inactive',
                'message' => 'Your account is currently inactive.',
                'user' => $user
            ];
        }

        // 4. Authenticate & Log Session
        Auth::login($user, $remember);

        // Log successful login in audit_logs
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
             VALUES (?, 'USER_LOGIN', 'users', ?, ?, ?)",
            [
                (int)$user['id'],
                (int)$user['id'],
                json_encode(['role' => $user['role'], 'name' => $user['name']]),
                $ipAddress
            ]
        );

        return [
            'success' => true,
            'status' => 'active',
            'user' => $user
        ];
    }

    /**
     * Request a password reset link.
     */
    public static function forgotPassword(string $email): array
    {
        $email = strtolower(trim($email));
        $user = Database::fetchOne("SELECT `id`, `name`, `status` FROM `users` WHERE `email` = ?", [$email]);

        // Security: always return success to avoid account enumeration
        if (!$user || $user['status'] !== 'active') {
            return [
                'success' => true,
                'message' => 'If an active account exists for that email, a password reset link has been queued.'
            ];
        }

        $userId = (int)$user['id'];

        // Invalidate old tokens
        Database::execute(
            "UPDATE `password_reset_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `used_at` IS NULL",
            [$userId]
        );

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        Database::execute(
            "INSERT INTO `password_reset_tokens` (`user_id`, `token_hash`, `expires_at`)
             VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR))",
            [$userId, $tokenHash]
        );

        $appUrl = rtrim(Config::get('app.url'), '/');
        $resetLink = "{$appUrl}/reset-password?token={$rawToken}";

        $subject = "GradTrack — Password Reset Request";
        $bodyHtml = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                <h3 style='color: #0284c7;'>GradTrack Password Reset</h3>
                <p>Hello " . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . ",</p>
                <p>We received a request to reset your password. Click the button below to choose a new password:</p>
                <p style='text-align: center; margin: 25px 0;'>
                    <a href='" . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #0284c7; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold;'>Reset Password</a>
                </p>
                <p style='font-size: 0.9em; color: #64748b;'>This link is valid for 1 hour. If you did not request a password reset, you can safely ignore this email.</p>
            </div>
        ";
        $bodyPlain = "Hello {$user['name']},\n\nWe received a request to reset your GradTrack password. Open this link:\n{$resetLink}\n\nThis link is valid for 1 hour.";

        EmailQueueService::enqueue(
            'password_reset',
            $userId,
            $email,
            $subject,
            $bodyHtml,
            $bodyPlain,
            "pwd-reset:{$userId}:{$tokenHash}"
        );

        return [
            'success' => true,
            'message' => 'If an active account exists for that email, a password reset link has been queued.',
            'raw_token' => $rawToken // Useful for automated test verification
        ];
    }

    /**
     * Reset password using single-use reset token.
     */
    public static function resetPassword(string $rawToken, string $newPassword, string $confirmPassword): array
    {
        if (empty($rawToken)) {
            return ['success' => false, 'message' => 'Password reset token is missing.'];
        }

        if (strlen($newPassword) < 8) {
            return ['success' => false, 'message' => 'New password must be at least 8 characters long.'];
        }

        if ($newPassword !== $confirmPassword) {
            return ['success' => false, 'message' => 'Password confirmation does not match.'];
        }

        $tokenHash = hash('sha256', $rawToken);

        $record = Database::fetchOne(
            "SELECT * FROM `password_reset_tokens` WHERE `token_hash` = ?",
            [$tokenHash]
        );

        if (!$record) {
            return ['success' => false, 'message' => 'Invalid password reset token.'];
        }

        if (!empty($record['used_at'])) {
            return ['success' => false, 'message' => 'This password reset link has already been used.'];
        }

        // Check expiration in UTC
        $expiresAt = strtotime($record['expires_at'] . ' UTC');
        if ($expiresAt < time()) {
            return ['success' => false, 'message' => 'This password reset link has expired. Please request a new one.'];
        }

        $userId = (int)$record['user_id'];
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        Database::beginTransaction();

        try {
            // Mark token used
            Database::execute(
                "UPDATE `password_reset_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [(int)$record['id']]
            );

            // Update user password
            Database::execute(
                "UPDATE `users` SET `password_hash` = ? WHERE `id` = ?",
                [$newHash, $userId]
            );

            // Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PASSWORD_RESET_COMPLETED', 'users', ?, '{\"status\":\"password_updated\"}', ?)",
                [$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']
            );

            Database::commit();

            return ['success' => true, 'message' => 'Your password has been successfully reset. You may now log in with your new password.'];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Auth Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reset password. Please try again.'];
        }
    }

    /**
     * Self-register a new faculty supervisor account.
     */
    public static function registerSupervisor(array $data): array
    {
        $name = trim($data['name'] ?? '');
        $staffCode = strtoupper(trim($data['staff_code'] ?? ''));
        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';
        $confirmPassword = $data['confirm_password'] ?? '';
        $invitationToken = trim((string)($data['invitation_token'] ?? ''));

        $errors = [];

        if (empty($name) || strlen($name) > 150) {
            $errors['name'] = 'Full Name is required and must not exceed 150 characters.';
        }

        if (empty($staffCode) || strlen($staffCode) > 50) {
            $errors['staff_code'] = 'Staff / Faculty Employee ID is required.';
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'A valid university email address is required.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters long.';
        }

        if ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Password confirmation does not match.';
        }

        // Department assignment & validation
        $invitation = null;
        $departmentId = 0;

        if (!empty($invitationToken)) {
            // 1. Validate the invitation token using the existing invitation system
            $invitation = InvitationService::getInvitationByToken($invitationToken);
            if (!$invitation || empty($invitation['is_valid']) || ($invitation['invitation_type'] ?? '') !== 'supervisor') {
                return [
                    'success' => false,
                    'errors' => [
                        'general' => $invitation['invalid_reason'] ?? 'Invalid or expired co-supervisor invitation link. Registration cannot proceed.'
                    ]
                ];
            }

            // 2. Identify the Primary Supervisor who generated or owns the invitation
            $primarySupervisorId = (int)($invitation['primary_supervisor_id'] ?? 0);
            if ($primarySupervisorId <= 0) {
                $primarySupervisorId = (int)($invitation['created_by'] ?? 0);
            }

            // 3. Retrieve their actual department from the database
            $primarySupervisorProfile = null;
            if ($primarySupervisorId > 0) {
                $primarySupervisorProfile = Database::fetchOne(
                    "SELECT sp.`department_id`, d.`id`, d.`name`, d.`code`
                     FROM `users` u
                     LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                     LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
                     WHERE u.`id` = ?",
                    [$primarySupervisorId]
                );
            }

            $assignedDepartmentId = 0;
            if (!empty($primarySupervisorProfile['department_id']) && !empty($primarySupervisorProfile['id'])) {
                $assignedDepartmentId = (int)$primarySupervisorProfile['department_id'];
            } elseif (!empty($invitation['department_id'])) {
                $assignedDepartmentId = (int)$invitation['department_id'];
            } elseif (!empty($invitation['class_department_id'])) {
                $assignedDepartmentId = (int)$invitation['class_department_id'];
            }

            // If Primary Supervisor or their department cannot be identified reliably, prevent registration
            if ($assignedDepartmentId <= 0) {
                return [
                    'success' => false,
                    'errors' => [
                        'general' => 'Could not reliably identify the Primary Supervisor\'s academic department for this invitation. Please contact the administrator.'
                    ]
                ];
            }

            // 4. Automatically assign that department; ignore any manually manipulated department value sent through browser
            $departmentId = $assignedDepartmentId;
        } else {
            // Normal supervisor registration: rely on validated user selection
            $departmentId = (int)($data['department_id'] ?? 0);
            if ($departmentId <= 0) {
                $errors['department_id'] = 'Please select a valid academic department.';
            }
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        // Validate department existence in departments table
        $dept = Database::fetchOne("SELECT `id`, `name`, `code` FROM `departments` WHERE `id` = ?", [$departmentId]);
        if (!$dept) {
            return ['success' => false, 'errors' => ['department_id' => 'Selected academic department is invalid.']];
        }

        // Check email uniqueness across all users
        $existingEmail = Database::fetchOne("SELECT `id` FROM `users` WHERE `email` = ?", [$email]);
        if ($existingEmail) {
            return ['success' => false, 'errors' => ['email' => 'This email address is already registered in GradTrack.']];
        }

        // Check staff code uniqueness in supervisor_profiles
        $existingStaff = Database::fetchOne("SELECT `user_id` FROM `supervisor_profiles` WHERE `staff_code` = ?", [$staffCode]);
        if ($existingStaff) {
            return ['success' => false, 'errors' => ['staff_code' => 'This Staff / Employee ID is already registered.']];
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        Database::beginTransaction();

        try {
            // 1. Create User as supervisor (enters pending_admin_approval so request appears immediately on Admin Dashboard)
            Database::execute(
                "INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `status`)
                 VALUES (?, ?, ?, 'supervisor', 'pending_admin_approval')",
                [$name, $email, $passwordHash]
            );
            $userId = (int)Database::lastInsertId();

            // 2. Create Supervisor Profile
            Database::execute(
                "INSERT INTO `supervisor_profiles` (`user_id`, `staff_code`, `department_id`)
                 VALUES (?, ?, ?)",
                [$userId, $staffCode, $departmentId]
            );

            // 2b. Associate pending class if registering via class-linked co-supervisor invitation
            if ($invitation) {
                Database::execute(
                    "INSERT INTO `class_supervisors` (`class_id`, `supervisor_id`, `role`, `status`, `added_by`, `created_at`)
                     VALUES (?, ?, 'co_supervisor', 'pending_approval', ?, UTC_TIMESTAMP())",
                    [(int)$invitation['class_id'], $userId, (int)$invitation['created_by']]
                );
            }

            // 3. Generate Single-Use Email Verification Token
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            Database::execute(
                "INSERT INTO `email_verification_tokens` (`user_id`, `token_hash`, `expires_at`)
                 VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))",
                [$userId, $tokenHash]
            );

            // 4. Record Audit Log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'SUPERVISOR_REGISTERED', 'users', ?, ?, ?)",
                [
                    $userId,
                    $userId,
                    json_encode([
                        'email' => $email,
                        'staff_code' => $staffCode,
                        'department_id' => $departmentId,
                        'department_assigned_from' => $invitation ? 'primary_supervisor_invitation' : 'user_selected',
                        'pending_class_id' => $invitation ? (int)$invitation['class_id'] : null,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Auth Error] " . $e->getMessage());
            return ['success' => false, 'errors' => ['general' => 'Supervisor registration failed due to a system error. Please try again.']];
        }

        // 5. Enqueue Verification Email AFTER successful commit so outer transaction is never disrupted
        try {
            $appUrl = rtrim(Config::get('app.url'), '/');
            $verifyLink = "{$appUrl}/verify-email?token={$rawToken}";

            $subject = "GradTrack — Verify Your Faculty Supervisor Email";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                    <h2 style='color: #5b21b6; margin-bottom: 15px;'>Faculty Supervisor Registration</h2>
                    <p>Dear " . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ",</p>
                    <p>Thank you for registering as an FYP Supervisor on GradTrack.</p>
                    <p><strong>Staff / Faculty ID:</strong> " . htmlspecialchars($staffCode, ENT_QUOTES, 'UTF-8') . "<br>
                    <strong>Department:</strong> " . htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8') . "</p>
                    <p>Please click the button below to verify your email address:</p>
                    <p style='text-align: center; margin: 25px 0;'>
                        <a href='" . htmlspecialchars($verifyLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #5b21b6; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Verify Faculty Email</a>
                    </p>
                    <p style='font-size: 0.9em; color: #64748b;'>Once verified, your faculty credentials will be submitted for Admin approval. This link is valid for 24 hours.</p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                </div>
            ";
            $bodyPlain = "Dear {$name},\n\nThank you for registering as an FYP Supervisor on GradTrack.\nStaff ID: {$staffCode}\nDepartment: {$dept['name']}\n\nPlease verify your email by opening this link:\n{$verifyLink}\n\nThis verification link expires in 24 hours.";

            EmailQueueService::enqueue(
                'supervisor_email_verification',
                $userId,
                $email,
                $subject,
                $bodyHtml,
                $bodyPlain,
                "email-verify:{$userId}:{$tokenHash}"
            );
        } catch (\Throwable $mailEx) {
            error_log("[GradTrack Mail Warning] Failed to enqueue supervisor verification email: " . $mailEx->getMessage());
        }

        return [
            'success' => true,
            'user_id' => $userId,
            'email' => $email,
            'raw_token' => $rawToken
        ];
    }
}
