<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Session;
use App\Services\EmailQueueService;

class PasswordRecoveryService
{
    /**
     * Compute cryptographically hardened keyed HMAC-SHA256 for a 6-digit numeric OTP.
     * Binds OTP to user context (email and userId) with an institutional secret pepper.
     * Eliminates risk of offline dictionary / precomputed rainbow-table guessing against numeric OTPs.
     */
    public static function hashOtp(string $otp, string $email, int $userId): string
    {
        $pepper = (string)(Config::get('app.key') ?: getenv('APP_KEY') ?: 'GradTrackSecuritySecretPepperKey2026!');
        $payload = trim($otp) . ':' . strtolower(trim($email)) . ':' . $userId;
        return hash_hmac('sha256', $payload, $pepper);
    }

    /**
     * Request a 6-digit numeric OTP for password recovery.
     * Implements strict rate limiting and neutral anti-enumeration response.
     */
    public static function requestOtp(string $email, ?string $ipAddress = null): array
    {
        $email = strtolower(trim($email));
        $ip = $ipAddress ?: ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Please provide a valid registered email address.'
            ];
        }

        // Anti-Enumeration standard message
        $neutralMessage = "Your OTP is being sent to your registered email address. It normally arrives within 10 seconds, but delivery may take longer depending on the email provider.";

        // Rate limiting: Max 3 OTP requests per email in 15 mins; Max 5 per IP in 15 mins
        $recentEmailRequests = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `password_reset_otps` 
             WHERE `email` = ? AND `created_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)",
            [$email]
        );

        if ($recentEmailRequests >= 3) {
            return [
                'success' => false,
                'message' => 'Too many OTP requests for this email address. Please wait 15 minutes before trying again.'
            ];
        }

        $recentIpRequests = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `password_reset_otps` 
             WHERE `ip_address` = ? AND `created_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)",
            [$ip]
        );

        if ($recentIpRequests >= 5) {
            return [
                'success' => false,
                'message' => 'Too many requests from this network. Please wait 15 minutes before trying again.'
            ];
        }

        // Cooldown check: at least 60 seconds between resends for the same email
        $lastRequest = Database::fetchOne(
            "SELECT `created_at` FROM `password_reset_otps` 
             WHERE `email` = ? ORDER BY `id` DESC LIMIT 1",
            [$email]
        );

        if ($lastRequest && (time() - strtotime($lastRequest['created_at'] . ' UTC')) < 60) {
            $waitSeconds = 60 - (time() - strtotime($lastRequest['created_at'] . ' UTC'));
            return [
                'success' => false,
                'message' => "Please wait {$waitSeconds} second(s) before requesting another OTP."
            ];
        }

        // Check if user exists in the system (Admin, Supervisor, or Student)
        $user = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE LOWER(`email`) = ?",
            [$email]
        );

        // If no user matches or account is offboarded, return neutral message to prevent account enumeration
        if (!$user || $user['status'] === 'offboarded') {
            return [
                'success' => true,
                'message' => $neutralMessage,
                'email' => $email
            ];
        }

        $userId = (int)$user['id'];

        // Invalidate any existing unused OTPs for this email
        Database::execute(
            "UPDATE `password_reset_otps` SET `used_at` = UTC_TIMESTAMP() 
             WHERE `email` = ? AND `used_at` IS NULL",
            [$email]
        );

        // Generate cryptographically secure 6-digit numeric OTP with peppered HMAC hash
        $rawOtp = (string)random_int(100000, 999999);
        $otpHash = self::hashOtp($rawOtp, $email, $userId);

        // Insert into password_reset_otps with 10-minute validity
        Database::execute(
            "INSERT INTO `password_reset_otps` 
             (`user_id`, `email`, `otp_hash`, `expires_at`, `attempts`, `max_attempts`, `ip_address`, `created_at`)
             VALUES (?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), 0, 5, ?, UTC_TIMESTAMP())",
            [$userId, $email, $otpHash, $ip]
        );

        // Queue OTP transactional notification
        $subject = "GradTrack — Your Password Reset Verification Code";
        $bodyHtml = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 580px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 24px;'>
                    <h2 style='color: #1a56db; margin: 0; font-size: 1.6rem;'>GradTrack</h2>
                    <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Final Year Project Management System</p>
                </div>
                <h3 style='color: #0f172a; margin-top: 0;'>Password Recovery Code</h3>
                <p>Hello <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>We received a request to reset your password. Use the verification code below to verify your identity and set a new password:</p>
                <div style='text-align: center; margin: 28px 0;'>
                    <div style='display: inline-block; background-color: #f0f5ff; border: 2px dashed #1a56db; border-radius: 10px; padding: 14px 32px;'>
                        <span style='font-family: Consolas, monospace; font-size: 2rem; font-weight: bold; letter-spacing: 8px; color: #1a56db;'>{$rawOtp}</span>
                    </div>
                </div>
                <div style='background-color: #fef2f2; border-left: 4px solid #ef4444; padding: 12px 16px; border-radius: 4px; margin-bottom: 20px;'>
                    <p style='color: #991b1b; font-size: 0.88rem; margin: 0;'>
                        <strong>Security Notice:</strong> This OTP is valid for <strong>10 minutes</strong> only and can be used once. Never share this code with anyone, including university staff.
                    </p>
                </div>
                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 0;'>
                    If you did not request a password reset, you can safely ignore this email. Your account remains secure.
                </p>
            </div>
        ";

        $bodyPlain = "Hello {$user['name']},\n\nYour GradTrack password recovery verification code is:\n\n{$rawOtp}\n\nThis OTP is valid for 10 minutes only. Do not share this code with anyone.\nIf you did not make this request, please disregard this email.";

        $timestamp = time();
        EmailQueueService::enqueue(
            'password_reset_otp',
            $userId,
            $email,
            $subject,
            $bodyHtml,
            $bodyPlain,
            "pwd-otp:{$userId}:{$timestamp}"
        );

        return [
            'success' => true,
            'message' => $neutralMessage,
            'email' => $email
        ];
    }

    /**
     * Verify submitted 6-digit numeric OTP code.
     * Enforces expiration, max 5 attempts, and single-use invalidation.
     */
    public static function verifyOtp(string $email, string $otp, ?string $ipAddress = null): array
    {
        $email = strtolower(trim($email));
        $otp = trim($otp);

        if (empty($email) || !preg_match('/^[0-9]{6}$/', $otp)) {
            return [
                'success' => false,
                'message' => 'Please enter a valid 6-digit numeric verification code.'
            ];
        }

        // Fetch latest active OTP record
        $record = Database::fetchOne(
            "SELECT * FROM `password_reset_otps` 
             WHERE `email` = ? AND `used_at` IS NULL 
             ORDER BY `id` DESC LIMIT 1",
            [$email]
        );

        if (!$record) {
            return [
                'success' => false,
                'message' => 'No active password recovery request found for this email. Please request a new code.'
            ];
        }

        // Check if expired
        $expiresAt = strtotime($record['expires_at'] . ' UTC');
        if ($expiresAt < time()) {
            Database::execute("UPDATE `password_reset_otps` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?", [(int)$record['id']]);
            return [
                'success' => false,
                'message' => 'This verification code has expired (10-minute limit). Please request a new code.'
            ];
        }

        // Check remaining allowed attempts
        $attempts = (int)$record['attempts'];
        $maxAttempts = (int)$record['max_attempts'];

        if ($attempts >= $maxAttempts) {
            Database::execute("UPDATE `password_reset_otps` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?", [(int)$record['id']]);
            return [
                'success' => false,
                'message' => 'Maximum verification attempts exceeded (5 attempts). For your security, this code has been invalidated. Please request a new code.'
            ];
        }

        // Constant-time hash comparison (hardened HMAC first, with backward compatibility for legacy SHA-256)
        $computedHmac = self::hashOtp($otp, $email, (int)$record['user_id']);
        $legacyHash = hash('sha256', $otp);
        $isMatch = hash_equals((string)$record['otp_hash'], $computedHmac)
                || hash_equals((string)$record['otp_hash'], $legacyHash);

        if (!$isMatch) {
            $newAttempts = $attempts + 1;
            Database::execute(
                "UPDATE `password_reset_otps` SET `attempts` = ? WHERE `id` = ?",
                [$newAttempts, (int)$record['id']]
            );

            $remaining = max(0, $maxAttempts - $newAttempts);
            if ($remaining === 0) {
                Database::execute("UPDATE `password_reset_otps` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?", [(int)$record['id']]);
                return [
                    'success' => false,
                    'message' => 'Incorrect code. Maximum attempts reached. This code has been invalidated. Please request a new one.'
                ];
            }

            return [
                'success' => false,
                'message' => "Incorrect verification code. You have {$remaining} attempt(s) remaining."
            ];
        }

        // OTP Verified successfully! Generate a single-use verified session token (15-min lifetime)
        $verifiedToken = bin2hex(random_bytes(32));
        $verifiedTokenHash = hash('sha256', $verifiedToken);

        Database::execute(
            "UPDATE `password_reset_otps` 
             SET `verified_at` = UTC_TIMESTAMP(), `verified_token_hash` = ? 
             WHERE `id` = ?",
            [$verifiedTokenHash, (int)$record['id']]
        );

        return [
            'success' => true,
            'verified_token' => $verifiedToken,
            'user_id' => (int)$record['user_id'],
            'email' => $record['email']
        ];
    }

    /**
     * Complete password reset using verified OTP recovery session.
     */
    public static function resetPasswordWithVerifiedOtp(
        string $verifiedToken,
        string $newPassword,
        string $confirmPassword,
        ?string $ipAddress = null
    ): array {
        $ip = $ipAddress ?: ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        if (empty($verifiedToken)) {
            return [
                'success' => false,
                'message' => 'Password recovery session token is missing. Please restart the recovery process.'
            ];
        }

        if (strlen($newPassword) < 8) {
            return [
                'success' => false,
                'message' => 'New password must be at least 8 characters long.'
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'success' => false,
                'message' => 'Password confirmation does not match.'
            ];
        }

        $tokenHash = hash('sha256', $verifiedToken);

        // Locate verified OTP record (verified within the last 15 minutes and unused)
        $record = Database::fetchOne(
            "SELECT * FROM `password_reset_otps` 
             WHERE `verified_token_hash` = ? 
               AND `verified_at` IS NOT NULL 
               AND `used_at` IS NULL 
               AND `verified_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)",
            [$tokenHash]
        );

        if (!$record) {
            return [
                'success' => false,
                'message' => 'Your password reset session has expired or is invalid. Please restart the recovery process.'
            ];
        }

        $userId = (int)$record['user_id'];
        $user = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$userId]);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'Target user account not found.'
            ];
        }

        $newPasswordHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        $newSalt = bin2hex(random_bytes(16));

        Database::beginTransaction();
        try {
            // 1. Update user password hash, timestamp, and session salt (revoking other active sessions)
            Database::execute(
                "UPDATE `users` 
                 SET `password_hash` = ?, 
                     `password_changed_at` = UTC_TIMESTAMP(), 
                     `forced_password_change` = 0, 
                     `session_salt` = ? 
                 WHERE `id` = ?",
                [$newPasswordHash, $newSalt, $userId]
            );

            // 2. Invalidate the OTP record
            Database::execute(
                "UPDATE `password_reset_otps` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [(int)$record['id']]
            );

            // 3. Invalidate any legacy password_reset_tokens
            Database::execute(
                "UPDATE `password_reset_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `used_at` IS NULL",
                [$userId]
            );

            // 4. Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PASSWORD_RESET_VIA_OTP', 'users', ?, ?, ?)",
                [
                    $userId,
                    $userId,
                    json_encode(['email' => $user['email'], 'role' => $user['role'], 'recovery_method' => 'email_otp']),
                    $ip
                ]
            );

            Database::commit();

            // 5. Queue password reset completion security alert email
            $subject = "GradTrack — Security Alert: Your Password Has Been Reset";
            $nowFormatted = gmdate('Y-m-d H:i:s') . ' UTC';
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 580px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <div style='text-align: center; margin-bottom: 24px;'>
                        <h2 style='color: #1a56db; margin: 0; font-size: 1.6rem;'>GradTrack</h2>
                        <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Final Year Project Management System</p>
                    </div>
                    <h3 style='color: #0f172a; margin-top: 0;'>Password Reset Confirmation</h3>
                    <p>Hello <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>Your GradTrack account password was successfully reset using Email OTP verification on <strong>{$nowFormatted}</strong>.</p>
                    <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 0.88rem; color: #475569;'>
                            <strong>IP Address:</strong> " . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . "<br>
                            <strong>Date / Time:</strong> {$nowFormatted}
                        </p>
                    </div>
                    <div style='background-color: #fef2f2; border-left: 4px solid #ef4444; padding: 12px 16px; border-radius: 4px; margin-bottom: 20px;'>
                        <p style='color: #991b1b; font-size: 0.88rem; margin: 0;'>
                            <strong>Did not make this change?</strong> If you did not perform this password reset, your account credentials may be compromised. Please contact your University FYP Administration immediately.
                        </p>
                    </div>
                </div>
            ";
            $bodyPlain = "Hello {$user['name']},\n\nYour GradTrack password was successfully reset on {$nowFormatted}.\nIf you did not perform this action, please contact your University FYP Administration immediately.";

            EmailQueueService::enqueue(
                'password_reset_completed',
                $userId,
                $user['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "pwd-reset-comp:{$userId}:" . time()
            );

            return [
                'success' => true,
                'message' => 'Password reset successfully! You can now log in with your new password.'
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("Password reset with verified OTP failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An unexpected server error occurred while updating your password. Please try again.'
            ];
        }
    }

    /**
     * Change password for authenticated users (Admin, Supervisor, Student).
     * Enforces current password verification, new password validation, session salt update, and email alert.
     */
    public static function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword,
        ?string $ipAddress = null
    ): array {
        $ip = $ipAddress ?: ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        $user = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `role`, `status`, `password_hash` FROM `users` WHERE `id` = ?",
            [$userId]
        );

        if (!$user) {
            return ['success' => false, 'message' => 'User account not found.'];
        }

        // Verify existing password
        if (!password_verify($currentPassword, $user['password_hash'])) {
            return [
                'success' => false,
                'message' => 'The current password you entered is incorrect.'
            ];
        }

        if (strlen($newPassword) < 8) {
            return [
                'success' => false,
                'message' => 'New password must be at least 8 characters long.'
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'success' => false,
                'message' => 'New password confirmation does not match.'
            ];
        }

        if (password_verify($newPassword, $user['password_hash'])) {
            return [
                'success' => false,
                'message' => 'New password cannot be the same as your current password.'
            ];
        }

        $newPasswordHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        $newSalt = bin2hex(random_bytes(16));

        Database::beginTransaction();
        try {
            // Update password hash, timestamp, forced change flag, and new session salt
            Database::execute(
                "UPDATE `users` 
                 SET `password_hash` = ?, 
                     `password_changed_at` = UTC_TIMESTAMP(), 
                     `forced_password_change` = 0, 
                     `session_salt` = ? 
                 WHERE `id` = ?",
                [$newPasswordHash, $newSalt, $userId]
            );

            // Invalidate any open password reset tokens
            Database::execute(
                "UPDATE `password_reset_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `used_at` IS NULL",
                [$userId]
            );
            Database::execute(
                "UPDATE `password_reset_otps` SET `used_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `used_at` IS NULL",
                [$userId]
            );

            // Update active session salt in memory so current session stays active
            $currentUserSession = Session::get('auth_user');
            if (is_array($currentUserSession)) {
                $currentUserSession['session_salt'] = $newSalt;
                Session::set('auth_user', $currentUserSession);
            }

            // Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PASSWORD_CHANGED', 'users', ?, ?, ?)",
                [
                    $userId,
                    $userId,
                    json_encode(['action' => 'user_password_change', 'role' => $user['role']]),
                    $ip
                ]
            );

            Database::commit();

            // Queue security notification
            $subject = "GradTrack — Security Alert: Your Password Was Changed";
            $nowFormatted = gmdate('Y-m-d H:i:s') . ' UTC';
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 580px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <div style='text-align: center; margin-bottom: 24px;'>
                        <h2 style='color: #1a56db; margin: 0; font-size: 1.6rem;'>GradTrack</h2>
                        <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Final Year Project Management System</p>
                    </div>
                    <h3 style='color: #0f172a; margin-top: 0;'>Password Changed Successfully</h3>
                    <p>Hello <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>Your GradTrack password was successfully updated on <strong>{$nowFormatted}</strong>.</p>
                    <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 0.88rem; color: #475569;'>
                            <strong>IP Address:</strong> " . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . "<br>
                            <strong>Date / Time:</strong> {$nowFormatted}
                        </p>
                    </div>
                    <div style='background-color: #fef2f2; border-left: 4px solid #ef4444; padding: 12px 16px; border-radius: 4px; margin-bottom: 20px;'>
                        <p style='color: #991b1b; font-size: 0.88rem; margin: 0;'>
                            <strong>Did not make this change?</strong> If you did not authorize this change, please contact your University FYP Administration immediately.
                        </p>
                    </div>
                </div>
            ";
            $bodyPlain = "Hello {$user['name']},\n\nYour GradTrack password was changed on {$nowFormatted}.\nIf you did not make this change, please contact your University FYP Administration immediately.";

            EmailQueueService::enqueue(
                'password_changed',
                $userId,
                $user['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "pwd-chg:{$userId}:" . time()
            );

            return [
                'success' => true,
                'message' => 'Your password has been changed successfully. Other active sessions have been safely revoked.'
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("Password change failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An error occurred while changing your password. Please try again.'
            ];
        }
    }

    /**
     * Submit an Admin-Assisted Password Reset request.
     */
    public static function submitAdminAssistance(string $email, ?string $reason, ?string $ipAddress = null): array
    {
        $email = strtolower(trim($email));
        $reason = trim((string)$reason);
        $ip = $ipAddress ?: ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Please provide a valid registered email address.'
            ];
        }

        // Check if an unresolved request already exists for this email within the last 24 hours
        $existing = Database::fetchOne(
            "SELECT `id`, `created_at` FROM `admin_password_reset_requests` 
             WHERE `email` = ? AND `status` = 'pending' AND `created_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)",
            [$email]
        );

        if ($existing) {
            return [
                'success' => true,
                'message' => 'A password recovery assistance request for this account is already pending review by the University FYP Administration.'
            ];
        }

        $user = Database::fetchOne("SELECT `id`, `name`, `email`, `role` FROM `users` WHERE LOWER(`email`) = ?", [$email]);
        $userId = $user ? (int)$user['id'] : null;
        $role = $user ? $user['role'] : null;

        Database::beginTransaction();
        try {
            // 1. Insert into admin_password_reset_requests
            Database::execute(
                "INSERT INTO `admin_password_reset_requests` 
                 (`user_id`, `email`, `role`, `reason`, `status`, `ip_address`, `created_at`)
                 VALUES (?, ?, ?, ?, 'pending', ?, UTC_TIMESTAMP())",
                [$userId, $email, $role, $reason ?: null, $ip]
            );
            $requestId = (int)Database::lastInsertId();

            // 2. Notify all active University Administrators via in-app notifications
            $admins = Database::fetchAll("SELECT `id` FROM `users` WHERE `role` = 'admin' AND `status` = 'active'");
            $requesterDesc = $user ? "{$user['name']} (" . ucfirst((string)$user['role']) . ")" : $email;

            foreach ($admins as $adm) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `message`, `action_url`, `created_at`)
                     VALUES (?, 'password_reset_request', 'Password Reset Assistance Request', ?, '/admin/password-resets', UTC_TIMESTAMP())",
                    [
                        (int)$adm['id'],
                        "Password reset assistance requested for {$requesterDesc}."
                    ]
                );
            }

            // 3. Log audit event
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'ADMIN_PASSWORD_RESET_REQUESTED', 'admin_password_reset_requests', ?, ?, ?)",
                [
                    $userId,
                    $requestId,
                    json_encode(['email' => $email, 'role' => $role, 'reason' => $reason]),
                    $ip
                ]
            );

            Database::commit();

            // 4. If matching user, queue confirmation email
            if ($user && !empty($user['email'])) {
                $subject = "GradTrack — Password Recovery Assistance Request Received";
                $bodyHtml = "
                    <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 580px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                        <div style='text-align: center; margin-bottom: 24px;'>
                            <h2 style='color: #1a56db; margin: 0; font-size: 1.6rem;'>GradTrack</h2>
                            <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Final Year Project Management System</p>
                        </div>
                        <h3 style='color: #0f172a; margin-top: 0;'>Assistance Request Submitted</h3>
                        <p>Hello <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                        <p>We have received your request for administrative password assistance (Request #{$requestId}).</p>
                        <p>An administrator will review your account credentials. Upon verification, a single-use password setup link will be dispatched to your registered email address.</p>
                        <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; margin: 20px 0;'>
                            <p style='margin: 0; font-size: 0.88rem; color: #475569;'>
                                <strong>Request ID:</strong> #{$requestId}<br>
                                <strong>Status:</strong> Pending Administrative Review
                            </p>
                        </div>
                    </div>
                ";
                $bodyPlain = "Hello {$user['name']},\n\nYour request for password recovery assistance (Request #{$requestId}) has been received. University Administration will review your request.";

                EmailQueueService::enqueue(
                    'password_reset_request_submitted',
                    (int)$user['id'],
                    $user['email'],
                    $subject,
                    $bodyHtml,
                    $bodyPlain,
                    "pwd-req-sub:{$requestId}"
                );
            }

            return [
                'success' => true,
                'message' => 'Your password recovery request has been submitted to the University FYP Administration. An administrator will review your request and a secure password setup link will be dispatched to your registered email upon approval.'
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("Admin assistance request failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An error occurred while submitting your request. Please try again.'
            ];
        }
    }

    /**
     * Retrieve filtered list of Admin Password Reset Requests.
     */
    public static function getAdminResetRequests(array $filters = []): array
    {
        $sql = "
            SELECT r.`id`, r.`user_id`, r.`email`, r.`role`, r.`reason`, r.`status`,
                   r.`admin_notes`, r.`reviewed_by`, r.`reviewed_at`, r.`created_at`, r.`updated_at`,
                   u.`name` AS `user_name`, u.`status` AS `user_status`,
                   rev.`name` AS `reviewer_name`
            FROM `admin_password_reset_requests` r
            LEFT JOIN `users` u ON r.`user_id` = u.`id`
            LEFT JOIN `users` rev ON r.`reviewed_by` = rev.`id`
            WHERE 1=1
        ";

        $params = [];

        $status = $filters['status'] ?? 'all';
        if ($status !== 'all' && in_array($status, ['pending', 'processing', 'completed', 'rejected'], true)) {
            $sql .= " AND r.`status` = ?";
            $params[] = $status;
        }

        if (!empty($filters['role']) && in_array($filters['role'], ['admin', 'supervisor', 'student'], true)) {
            $sql .= " AND r.`role` = ?";
            $params[] = $filters['role'];
        }

        if (!empty($filters['search'])) {
            $s = '%' . trim($filters['search']) . '%';
            $sql .= " AND (r.`email` LIKE ? OR u.`name` LIKE ? OR r.`reason` LIKE ?)";
            $params[] = $s;
            $params[] = $s;
            $params[] = $s;
        }

        $sql .= " ORDER BY r.`id` DESC";

        $limit = max(1, min(100, (int)($filters['limit'] ?? 50)));
        $sql .= " LIMIT {$limit}";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Get aggregate statistics for Password Reset Requests page.
     */
    public static function getAdminResetRequestStats(): array
    {
        $rows = Database::fetchAll(
            "SELECT `status`, COUNT(*) as `cnt` FROM `admin_password_reset_requests` GROUP BY `status`"
        );

        $stats = [
            'total' => 0,
            'pending' => 0,
            'processing' => 0,
            'completed' => 0,
            'rejected' => 0
        ];

        foreach ($rows as $r) {
            $cnt = (int)$r['cnt'];
            $stats['total'] += $cnt;
            if (isset($stats[$r['status']])) {
                $stats[$r['status']] = $cnt;
            }
        }

        return $stats;
    }

    /**
     * Admin approves a password reset request.
     * Generates a single-use 48-hour password setup link sent to the user's registered email.
     * Administrator NEVER sees or generates plaintext passwords.
     */
    public static function approveAdminResetRequest(int $requestId, int $adminId, ?string $adminNotes = null): array
    {
        $request = Database::fetchOne(
            "SELECT * FROM `admin_password_reset_requests` WHERE `id` = ?",
            [$requestId]
        );

        if (!$request) {
            return ['success' => false, 'message' => 'Password reset request not found.'];
        }

        if ($request['status'] !== 'pending') {
            return [
                'success' => false,
                'message' => "Cannot approve this request because its status is already '{$request['status']}'."
            ];
        }

        // Find or verify user
        $user = null;
        if (!empty($request['user_id'])) {
            $user = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [(int)$request['user_id']]);
        }
        if (!$user) {
            $user = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE LOWER(`email`) = ?", [strtolower($request['email'])]);
        }

        if (!$user) {
            return [
                'success' => false,
                'message' => 'No active user account found matching this email address.'
            ];
        }

        $userId = (int)$user['id'];

        Database::beginTransaction();
        try {
            // Invalidate old reset tokens
            Database::execute(
                "UPDATE `password_reset_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `used_at` IS NULL",
                [$userId]
            );

            // Generate cryptographically secure single-use recovery token (48-hour validity)
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            Database::execute(
                "INSERT INTO `password_reset_tokens` (`user_id`, `token_hash`, `expires_at`, `created_at`)
                 VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 48 HOUR), UTC_TIMESTAMP())",
                [$userId, $tokenHash]
            );
            $tokenId = (int)Database::lastInsertId();

            // Update request record to completed
            Database::execute(
                "UPDATE `admin_password_reset_requests` 
                 SET `status` = 'completed', 
                     `reviewed_by` = ?, 
                     `reviewed_at` = UTC_TIMESTAMP(), 
                     `admin_notes` = ?, 
                     `reset_token_id` = ? 
                 WHERE `id` = ?",
                [$adminId, trim((string)$adminNotes) ?: 'Approved by Administrator', $tokenId, $requestId]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'ADMIN_APPROVED_PASSWORD_RESET', 'admin_password_reset_requests', ?, ?, ?)",
                [
                    $adminId,
                    $requestId,
                    json_encode([
                        'user_id' => $userId,
                        'email' => $user['email'],
                        'admin_id' => $adminId,
                        'token_id' => $tokenId
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // Queue reset link email
            $appUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
            if (empty($appUrl)) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                $appUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            }
            $resetLink = "{$appUrl}/reset-password?token={$rawToken}";

            $subject = "GradTrack — Administrator Approved: Set Your New Password";
            $bodyHtml = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 580px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                    <div style='text-align: center; margin-bottom: 24px;'>
                        <h2 style='color: #1a56db; margin: 0; font-size: 1.6rem;'>GradTrack</h2>
                        <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Final Year Project Management System</p>
                    </div>
                    <h3 style='color: #0f172a; margin-top: 0;'>Password Reset Approved</h3>
                    <p>Hello <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>Your password assistance request (Request #{$requestId}) has been reviewed and approved by the University FYP Administration.</p>
                    <p>Please click the button below to choose a new, secure password for your account:</p>
                    <div style='text-align: center; margin: 28px 0;'>
                        <a href='" . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #1a56db; color: #ffffff; padding: 14px 28px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);'>
                            Set New Password
                        </a>
                    </div>
                    <p style='font-size: 0.88rem; color: #475569;'>
                        Or copy and paste this link into your browser:<br>
                        <a href='" . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . "' style='color: #1a56db; word-break: break-all;'>" . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . "</a>
                    </p>
                    <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 16px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 0.85rem; color: #64748b;'>
                            <strong>Note:</strong> This link is single-use and will expire in <strong>48 hours</strong>.
                        </p>
                    </div>
                </div>
            ";
            $bodyPlain = "Hello {$user['name']},\n\nYour password assistance request (#{$requestId}) was approved. Open this link to set a new password:\n{$resetLink}\n\nThis single-use link expires in 48 hours.";

            EmailQueueService::enqueue(
                'admin_assisted_password_reset',
                $userId,
                $user['email'],
                $subject,
                $bodyHtml,
                $bodyPlain,
                "pwd-admin-appr:{$requestId}:" . time()
            );

            return [
                'success' => true,
                'message' => "Password reset request #{$requestId} approved successfully! A secure password setup link has been queued to {$user['email']}."
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("Approve admin reset request failed: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to approve request: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Admin rejects a password reset request.
     */
    public static function rejectAdminResetRequest(int $requestId, int $adminId, string $rejectionReason): array
    {
        $rejectionReason = trim($rejectionReason);
        if (empty($rejectionReason)) {
            return ['success' => false, 'message' => 'A mandatory rejection reason is required.'];
        }

        $request = Database::fetchOne("SELECT * FROM `admin_password_reset_requests` WHERE `id` = ?", [$requestId]);
        if (!$request) {
            return ['success' => false, 'message' => 'Password reset request not found.'];
        }

        if ($request['status'] !== 'pending') {
            return ['success' => false, 'message' => "Cannot reject this request because its status is already '{$request['status']}'."];
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `admin_password_reset_requests` 
                 SET `status` = 'rejected', 
                     `reviewed_by` = ?, 
                     `reviewed_at` = UTC_TIMESTAMP(), 
                     `admin_notes` = ? 
                 WHERE `id` = ?",
                [$adminId, $rejectionReason, $requestId]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'ADMIN_REJECTED_PASSWORD_RESET', 'admin_password_reset_requests', ?, ?, ?)",
                [
                    $adminId,
                    $requestId,
                    json_encode(['email' => $request['email'], 'reason' => $rejectionReason]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // Notify user of rejection if matching user exists
            if (!empty($request['user_id'])) {
                $user = Database::fetchOne("SELECT `id`, `name`, `email` FROM `users` WHERE `id` = ?", [(int)$request['user_id']]);
                if ($user) {
                    $subject = "GradTrack — Password Recovery Request Status Update";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 580px; margin: auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                            <div style='text-align: center; margin-bottom: 24px;'>
                                <h2 style='color: #1a56db; margin: 0; font-size: 1.6rem;'>GradTrack</h2>
                                <p style='color: #64748b; font-size: 0.88rem; margin: 4px 0 0;'>Final Year Project Management System</p>
                            </div>
                            <h3 style='color: #0f172a; margin-top: 0;'>Assistance Request Update</h3>
                            <p>Hello <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>Your request for password recovery assistance (Request #{$requestId}) was reviewed by the University FYP Administration and was not approved.</p>
                            <div style='background-color: #fef2f2; border-left: 4px solid #ef4444; padding: 12px 16px; border-radius: 4px; margin: 20px 0;'>
                                <p style='color: #991b1b; font-size: 0.88rem; margin: 0;'>
                                    <strong>Administrative Feedback:</strong> " . htmlspecialchars($rejectionReason, ENT_QUOTES, 'UTF-8') . "
                                </p>
                            </div>
                            <p style='font-size: 0.88rem; color: #64748b;'>If you believe this is an error, please contact your university department coordinator or try resetting via Email OTP.</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$user['name']},\n\nYour password recovery request (#{$requestId}) was reviewed and not approved.\nReason: {$rejectionReason}\n\nPlease contact FYP Administration or use Email OTP.";

                    EmailQueueService::enqueue(
                        'admin_rejected_password_reset',
                        (int)$user['id'],
                        $user['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "pwd-admin-rej:{$requestId}"
                    );
                }
            }

            return ['success' => true, 'message' => "Password reset request #{$requestId} has been rejected."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("Reject admin reset request failed: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reject request: ' . $e->getMessage()];
        }
    }
}
