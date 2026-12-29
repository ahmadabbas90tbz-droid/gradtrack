<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

// Autoload PHPMailer classes if not already present
if (!class_exists(PHPMailer::class)) {
    $vendorDir = dirname(__DIR__) . '/Vendor/PHPMailer';
    require_once "{$vendorDir}/Exception.php";
    require_once "{$vendorDir}/PHPMailer.php";
    require_once "{$vendorDir}/SMTP.php";
}

class EmailQueueService
{
    /**
     * Enqueue an email into the database outbox.
     * Prevents duplicates via unique idempotency_key.
     */
    public static function enqueue(
        string $eventType,
        int $recipientUserId,
        string $recipientEmail,
        string $subject,
        string $bodyHtml,
        string $bodyPlain,
        string $idempotencyKey = ''
    ): ?int {
        // Auto-generate idempotency key if not explicitly passed
        if (empty($idempotencyKey)) {
            $idempotencyKey = "{$eventType}:{$recipientUserId}:" . microtime(true) . ':' . bin2hex(random_bytes(6));
        }
        // 1. Check if job with this idempotency key already exists
        $existing = Database::fetchOne(
            "SELECT `id`, `status` FROM `email_outbox` WHERE `idempotency_key` = ?",
            [$idempotencyKey]
        );

        if ($existing) {
            return (int)$existing['id'];
        }

        $sql = "INSERT INTO `email_outbox` 
            (`event_type`, `recipient_user_id`, `recipient_email`, `subject`, `body_html`, `body_plain`, `idempotency_key`, `status`, `next_attempt_at`, `created_at`)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'queued', UTC_TIMESTAMP(), UTC_TIMESTAMP())";

        try {
            Database::execute($sql, [
                $eventType,
                $recipientUserId,
                $recipientEmail,
                $subject,
                $bodyHtml,
                $bodyPlain,
                $idempotencyKey
            ]);
            $insertedId = (int)Database::lastInsertId();

            // 2. Opportunistic in-request delivery: If not currently inside an outer active DB transaction,
            // attempt immediate dispatch of this email so it doesn't sit queued if cron is delayed.
            try {
                if (!Database::getConnection()->inTransaction()) {
                    self::processSingleJob($insertedId);
                }
            } catch (\Throwable $ignored) {
                // Kept in outbox for background worker / retry
            }

            return $insertedId;
        } catch (\PDOException $e) {
            // Handle race-condition collision on unique idempotency_key
            if ($e->getCode() === '23000') {
                $row = Database::fetchOne("SELECT `id` FROM `email_outbox` WHERE `idempotency_key` = ?", [$idempotencyKey]);
                return $row ? (int)$row['id'] : null;
            }
            throw $e;
        }
    }

    /**
     * Process pending queued emails from outbox.
     */
    public static function processQueue(int $limit = 20): array
    {
        // 1. Recover stale processing jobs (jobs stuck in processing for > 10 mins due to worker crash)
        self::recoverStaleJobs(10);

        // 2. Fetch eligible queued jobs ordered by id ASC
        $sql = "SELECT `id`, `event_type`, `recipient_user_id`, `recipient_email`, `subject`, 
                       `body_html`, `body_plain`, `idempotency_key`, `attempt_count`, `max_attempts`
                FROM `email_outbox` 
                WHERE `status` = 'queued' 
                  AND `next_attempt_at` <= UTC_TIMESTAMP()
                  AND `attempt_count` < `max_attempts`
                ORDER BY `id` ASC 
                LIMIT {$limit}";

        $jobs = Database::fetchAll($sql);
        $results = [
            'processed' => 0,
            'sent' => 0,
            'failed' => 0,
            'errors' => []
        ];

        if (empty($jobs)) {
            return $results;
        }

        $mailConfig = self::loadMailConfig();

        foreach ($jobs as $job) {
            $jobId = (int)$job['id'];

            // 3. Atomic claim: Mark job as 'processing' ONLY if still 'queued'.
            // This prevents race conditions and duplicate sends across concurrent workers.
            $claimed = Database::execute(
                "UPDATE `email_outbox` 
                 SET `status` = 'processing', `processing_at` = UTC_TIMESTAMP() 
                 WHERE `id` = ? AND `status` = 'queued'",
                [$jobId]
            );

            if ($claimed === 0) {
                // Claimed by another concurrent process, skip
                continue;
            }

            $results['processed']++;

            try {
                // 4. Attempt delivery through configured transport
                $transportUsed = self::sendViaTransport($job, $mailConfig);

                // 5. Record successful delivery
                Database::beginTransaction();
                Database::execute(
                    "UPDATE `email_outbox` 
                     SET `status` = 'sent', 
                         `sent_at` = UTC_TIMESTAMP(), 
                         `last_attempt_at` = UTC_TIMESTAMP(), 
                         `last_error` = NULL, 
                         `transport_used` = ? 
                     WHERE `id` = ?",
                    [$transportUsed, $jobId]
                );
                Database::execute(
                    "INSERT INTO `email_attempts` (`outbox_id`, `attempted_at`, `result`, `error_message`) 
                     VALUES (?, UTC_TIMESTAMP(), 'success', NULL)",
                    [$jobId]
                );
                Database::commit();

                Logger::info("Email dispatched successfully to {$job['recipient_email']} [Event: {$job['event_type']}, Job #{$jobId}, Transport: {$transportUsed}]");
                $results['sent']++;

            } catch (\Throwable $e) {
                if (Database::getConnection()->inTransaction()) {
                    Database::rollBack();
                }

                $attemptCount = (int)$job['attempt_count'] + 1;
                $maxAttempts = (int)$job['max_attempts'];
                $isPermanent = $attemptCount >= $maxAttempts;
                $newStatus = $isPermanent ? 'failed' : 'queued';

                // Controlled exponential backoff: 2 min, 6 min, 18 min, 54 min
                $backoffSeconds = pow(3, min($attemptCount, 4)) * 40;
                $safeError = self::sanitizeErrorMessage($e->getMessage(), [
                    $mailConfig['password'] ?? '',
                    $mailConfig['api_key'] ?? ''
                ]);
                $transportAttempted = $mailConfig['mailer'] ?? 'smtp';

                Database::beginTransaction();
                Database::execute(
                    "UPDATE `email_outbox` 
                     SET `status` = ?, 
                         `attempt_count` = ?, 
                         `next_attempt_at` = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND), 
                         `last_attempt_at` = UTC_TIMESTAMP(), 
                         `last_error` = ?, 
                         `transport_used` = ? 
                     WHERE `id` = ?",
                    [$newStatus, $attemptCount, $backoffSeconds, $safeError, $transportAttempted, $jobId]
                );
                Database::execute(
                    "INSERT INTO `email_attempts` (`outbox_id`, `attempted_at`, `result`, `error_message`) 
                     VALUES (?, UTC_TIMESTAMP(), ?, ?)",
                    [$jobId, $isPermanent ? 'permanent_error' : 'transient_error', $safeError]
                );
                Database::commit();

                Logger::error("Email dispatch failed for Job #{$jobId} ({$job['event_type']}) to {$job['recipient_email']}: {$safeError}", [
                    'job_id' => $jobId,
                    'recipient' => $job['recipient_email'],
                    'attempt' => $attemptCount,
                    'error' => $safeError
                ]);

                $results['failed']++;
                $results['errors'][] = "Job #{$jobId} ({$job['recipient_email']}): {$safeError}";
            }
        }

        return $results;
    }

    /**
     * Process a single queued email by ID immediately (used for opportunistic in-request sends).
     */
    public static function processSingleJob(int $jobId): bool
    {
        $job = Database::fetchOne(
            "SELECT `id`, `event_type`, `recipient_user_id`, `recipient_email`, `subject`, 
                    `body_html`, `body_plain`, `idempotency_key`, `attempt_count`, `max_attempts`
             FROM `email_outbox` 
             WHERE `id` = ? AND `status` = 'queued'",
            [$jobId]
        );

        if (!$job) {
            return false;
        }

        $mailConfig = self::loadMailConfig();
        $claimed = Database::execute(
            "UPDATE `email_outbox` 
             SET `status` = 'processing', `processing_at` = UTC_TIMESTAMP() 
             WHERE `id` = ? AND `status` = 'queued'",
            [$jobId]
        );

        if ($claimed === 0) {
            return false;
        }

        try {
            $transportUsed = self::sendViaTransport($job, $mailConfig);

            Database::beginTransaction();
            Database::execute(
                "UPDATE `email_outbox` 
                 SET `status` = 'sent', `sent_at` = UTC_TIMESTAMP(), `last_attempt_at` = UTC_TIMESTAMP(), `last_error` = NULL, `transport_used` = ? 
                 WHERE `id` = ?",
                [$transportUsed, $jobId]
            );
            Database::execute(
                "INSERT INTO `email_attempts` (`outbox_id`, `attempted_at`, `result`, `error_message`) 
                 VALUES (?, UTC_TIMESTAMP(), 'success', NULL)",
                [$jobId]
            );
            Database::commit();
            return true;
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }

            $attemptCount = (int)$job['attempt_count'] + 1;
            $maxAttempts = (int)$job['max_attempts'];
            $isPermanent = $attemptCount >= $maxAttempts;
            $newStatus = $isPermanent ? 'failed' : 'queued';
            $backoffSeconds = pow(3, min($attemptCount, 4)) * 40;
            $safeError = self::sanitizeErrorMessage($e->getMessage(), [
                $mailConfig['password'] ?? '',
                $mailConfig['api_key'] ?? ''
            ]);

            Database::beginTransaction();
            Database::execute(
                "UPDATE `email_outbox` 
                 SET `status` = ?, `attempt_count` = ?, `next_attempt_at` = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND), `last_attempt_at` = UTC_TIMESTAMP(), `last_error` = ?, `transport_used` = ? 
                 WHERE `id` = ?",
                [$newStatus, $attemptCount, $backoffSeconds, $safeError, $mailConfig['mailer'] ?? 'smtp', $jobId]
            );
            Database::execute(
                "INSERT INTO `email_attempts` (`outbox_id`, `attempted_at`, `result`, `error_message`) 
                 VALUES (?, UTC_TIMESTAMP(), ?, ?)",
                [$jobId, $isPermanent ? 'permanent_error' : 'transient_error', $safeError]
            );
            Database::commit();
            return false;
        }
    }

    /**
     * Dispatch an email using the selected transport.
     * Supports:
     * - 'smtp': PHPMailer SMTP with strict TLS/SSL verification
     * - 'mail' / 'native': PHP mail() via PHPMailer or native mailer
     * - 'brevo_api': Brevo / Sendinblue REST API over HTTPS (Port 443)
     * - 'resend_api': Resend REST API over HTTPS (Port 443)
     */
    private static function sendViaTransport(array $job, array $mailConfig): string
    {
        $mailer = strtolower($mailConfig['mailer'] ?? 'smtp');

        if ($mailer === 'brevo' || $mailer === 'brevo_api') {
            return self::sendViaBrevoApi($job, $mailConfig);
        }

        if ($mailer === 'resend' || $mailer === 'resend_api') {
            return self::sendViaResendApi($job, $mailConfig);
        }

        // If configured as SMTP, attempt PHPMailer SMTP first.
        // If the hosting environment blocks outgoing TCP sockets on ports 25, 465, or 587,
        // resiliently fall back to Brevo HTTPS API (port 443) if an API key is present,
        // or PHP native mail() if available on the server.
        if ($mailer === 'smtp') {
            try {
                return self::sendViaPhpMailer($job, $mailConfig);
            } catch (\Throwable $smtpErr) {
                Logger::warning("[EmailQueueService] SMTP send attempt failed: " . $smtpErr->getMessage() . ". Checking resilient fallback.");

                // Fallback 1: Brevo HTTPS REST API (Port 443)
                if (!empty($mailConfig['api_key'])) {
                    try {
                        return self::sendViaBrevoApi($job, $mailConfig);
                    } catch (\Throwable $brevoErr) {
                        Logger::warning("[EmailQueueService] Brevo HTTPS fallback failed: " . $brevoErr->getMessage());
                    }
                }

                // Fallback 2: PHP native mail()
                if (function_exists('mail')) {
                    try {
                        $nativeConfig = $mailConfig;
                        $nativeConfig['mailer'] = 'mail';
                        return self::sendViaPhpMailer($job, $nativeConfig);
                    } catch (\Throwable $mailErr) {
                        Logger::warning("[EmailQueueService] Native mail() fallback failed: " . $mailErr->getMessage());
                    }
                }

                throw $smtpErr;
            }
        }

        // Default: PHPMailer (native mail or custom)
        return self::sendViaPhpMailer($job, $mailConfig);
    }

    /**
     * Send email via PHPMailer (SMTP or PHP mail()).
     */
    private static function sendViaPhpMailer(array $job, array $mailConfig): string
    {
        $mail = new PHPMailer(true);
        $isSmtp = ($mailConfig['mailer'] ?? 'smtp') === 'smtp';

        if ($isSmtp) {
            $mail->isSMTP();
            $mail->Host = $mailConfig['host'] ?? 'smtp.gmail.com';
            $mail->Port = (int)($mailConfig['port'] ?? 587);
            $mail->SMTPAuth = !empty($mailConfig['username']);
            if ($mail->SMTPAuth) {
                $mail->Username = $mailConfig['username'];
                $mail->Password = $mailConfig['password'] ?? '';
            }

            $enc = strtolower((string)($mailConfig['encryption'] ?? ''));
            if ($enc === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($enc === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }

            // Standard connection timeout: 10 seconds
            $mail->Timeout = 10;
            // Preserves strict TLS verification as mandated by project requirements
        } else {
            $mail->isMail();
        }

        $fromAddress = $mailConfig['from']['address'] ?? '';
        if (empty($fromAddress) && !empty($mailConfig['username'])) {
            $fromAddress = $mailConfig['username'];
        }
        $fromName = $mailConfig['from']['name'] ?? 'GradTrack FYP System';

        $mail->setFrom($fromAddress, $fromName);
        $mail->addAddress($job['recipient_email']);
        $mail->isHTML(true);
        $mail->Subject = $job['subject'];
        $mail->Body = $job['body_html'];
        $mail->AltBody = $job['body_plain'];
        $mail->CharSet = 'UTF-8';

        $mail->send();

        return $isSmtp ? 'smtp' : 'mail';
    }

    /**
     * Send email via Brevo (Sendinblue) HTTPS REST API (Port 443).
     * Bypasses hosting-level SMTP socket blocks on ports 25, 465, and 587.
     */
    private static function sendViaBrevoApi(array $job, array $mailConfig): string
    {
        $apiKey = $mailConfig['api_key'] ?? '';
        if (empty($apiKey)) {
            throw new \RuntimeException("Brevo API key is not configured. Set MAIL_API_KEY in .env or System Settings.");
        }

        $fromAddress = $mailConfig['from']['address'] ?? $mailConfig['username'] ?? 'notifications@gradtrack.edu.pk';
        $fromName = $mailConfig['from']['name'] ?? 'GradTrack FYP System';

        $payload = [
            'sender' => [
                'name' => $fromName,
                'email' => $fromAddress
            ],
            'to' => [
                ['email' => $job['recipient_email']]
            ],
            'subject' => $job['subject'],
            'htmlContent' => $job['body_html'],
            'textContent' => $job['body_plain']
        ];

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'accept: application/json',
                'api-key: ' . $apiKey,
                'content-type: application/json'
            ],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new \RuntimeException("Brevo API network error: " . $curlError);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $data = json_decode((string)$response, true);
            $msg = $data['message'] ?? "HTTP error {$httpCode}";
            throw new \RuntimeException("Brevo API delivery error: {$msg}");
        }

        return 'brevo_api';
    }

    /**
     * Send email via Resend HTTPS REST API (Port 443).
     */
    private static function sendViaResendApi(array $job, array $mailConfig): string
    {
        $apiKey = $mailConfig['api_key'] ?? '';
        if (empty($apiKey)) {
            throw new \RuntimeException("Resend API key is not configured. Set MAIL_API_KEY in .env or System Settings.");
        }

        $fromAddress = $mailConfig['from']['address'] ?? 'onboarding@resend.dev';
        $fromName = $mailConfig['from']['name'] ?? 'GradTrack';

        $payload = [
            'from' => "{$fromName} <{$fromAddress}>",
            'to' => [$job['recipient_email']],
            'subject' => $job['subject'],
            'html' => $job['body_html'],
            'text' => $job['body_plain']
        ];

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json'
            ],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new \RuntimeException("Resend API network error: " . $curlError);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $data = json_decode((string)$response, true);
            $msg = $data['message'] ?? "HTTP error {$httpCode}";
            throw new \RuntimeException("Resend API delivery error: {$msg}");
        }

        return 'resend_api';
    }

    /**
     * Safely sanitize error messages to prevent leakage of credentials or sensitive tokens into logs/database.
     */
    public static function sanitizeErrorMessage(string $error, array $secrets = []): string
    {
        $sanitized = $error;

        // Strip known secrets
        foreach ($secrets as $secret) {
            if (!empty($secret) && is_string($secret) && strlen($secret) > 3) {
                $sanitized = str_ireplace($secret, '***REDACTED***', $sanitized);
            }
        }

        // Strip token parameters from error strings
        $sanitized = preg_replace('/(token|password|key|auth|secret)=([a-zA-Z0-9_\-\.]+)/i', '$1=***REDACTED***', $sanitized);
        $sanitized = preg_replace('/Bearer\s+[a-zA-Z0-9_\-\.]+/i', 'Bearer ***REDACTED***', $sanitized);

        // Normalize and truncate to 500 characters
        $sanitized = trim(preg_replace('/\s+/', ' ', $sanitized));
        return substr($sanitized, 0, 500);
    }

    /**
     * Recover stale processing jobs older than specified minutes.
     */
    public static function recoverStaleJobs(int $olderThanMinutes = 10): int
    {
        return Database::executeUpdate(
            "UPDATE `email_outbox` 
             SET `status` = 'queued', `processing_at` = NULL 
             WHERE `status` = 'processing' 
               AND `processing_at` IS NOT NULL 
               AND `processing_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)",
            [$olderThanMinutes]
        );
    }

    /**
     * Retry a specific failed or queued email by ID.
     */
    public static function retryEmail(int $id): bool
    {
        $affected = Database::execute(
            "UPDATE `email_outbox` 
             SET `status` = 'queued', 
                 `next_attempt_at` = UTC_TIMESTAMP(), 
                 `last_error` = NULL 
             WHERE `id` = ? AND `status` IN ('failed', 'queued')",
            [$id]
        );
        return $affected > 0;
    }

    /**
     * Retry all failed emails in the outbox.
     */
    public static function retryAllFailed(): int
    {
        return Database::execute(
            "UPDATE `email_outbox` 
             SET `status` = 'queued', 
                 `next_attempt_at` = UTC_TIMESTAMP(), 
                 `attempt_count` = 0, 
                 `last_error` = NULL 
             WHERE `status` = 'failed'"
        );
    }

    /**
     * Cancel a queued or processing email in the outbox.
     */
    public static function cancelEmail(int $id): bool
    {
        $affected = Database::execute(
            "UPDATE `email_outbox` 
             SET `status` = 'failed', 
                 `last_error` = 'Cancelled by administrator' 
             WHERE `id` = ? AND `status` IN ('queued', 'processing')",
            [$id]
        );
        return $affected > 0;
    }

    /**
     * Bounded lightweight queue pump for routine authenticated requests.
     * Drains at most $limit pending jobs bounded by $maxSeconds so that emails
     * are not stranded when external Web Cron is delayed or unconfigured.
     */
    public static function pumpQueue(int $limit = 1, int $maxSeconds = 2): int
    {
        $startTime = microtime(true);
        $processed = 0;

        $jobs = Database::fetchAll(
            "SELECT `id` FROM `email_outbox`
             WHERE `status` = 'queued'
               AND `next_attempt_at` <= UTC_TIMESTAMP()
               AND `attempt_count` < `max_attempts`
             ORDER BY `id` ASC
             LIMIT {$limit}"
        );

        foreach ($jobs as $j) {
            if ((microtime(true) - $startTime) >= $maxSeconds) {
                break;
            }
            try {
                if (self::processSingleJob((int)$j['id'])) {
                    $processed++;
                }
            } catch (\Throwable $e) {
                // Ignore individual job failure and continue
            }
        }

        return $processed;
    }

    /**
     * Retrieve queue summary statistics for the Admin view.
     */
    public static function getOutboxStats(): array
    {
        $rows = Database::fetchAll(
            "SELECT `status`, COUNT(*) as cnt FROM `email_outbox` GROUP BY `status`"
        );

        $stats = [
            'total' => 0,
            'queued_count' => 0,
            'processing_count' => 0,
            'sent_count' => 0,
            'failed_count' => 0
        ];

        foreach ($rows as $r) {
            $cnt = (int)$r['cnt'];
            $stats['total'] += $cnt;
            if ($r['status'] === 'queued') $stats['queued_count'] = $cnt;
            elseif ($r['status'] === 'processing') $stats['processing_count'] = $cnt;
            elseif ($r['status'] === 'sent') $stats['sent_count'] = $cnt;
            elseif ($r['status'] === 'failed') $stats['failed_count'] = $cnt;
        }

        return $stats;
    }

    /**
     * Fetch recent outbox entries with sanitization (never exposes email bodies or tokens).
     */
    public static function getRecentEmails(int $limit = 50, ?string $statusFilter = null, ?string $search = null): array
    {
        $params = [];
        $whereClauses = [];

        if (!empty($statusFilter) && in_array($statusFilter, ['queued', 'processing', 'sent', 'failed'], true)) {
            $whereClauses[] = "`status` = ?";
            $params[] = $statusFilter;
        }

        if (!empty($search)) {
            $whereClauses[] = "(`recipient_email` LIKE ? OR `subject` LIKE ? OR `event_type` LIKE ?)";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

        return Database::fetchAll(
            "SELECT `id`, `event_type`, `recipient_email`, `subject`, `status`, 
                    `attempt_count`, `max_attempts`, `next_attempt_at`, `sent_at`, 
                    `last_attempt_at`, `last_error`, `transport_used`, `created_at`
             FROM `email_outbox` 
             {$whereSql}
             ORDER BY `id` DESC 
             LIMIT {$limit}",
            $params
        );
    }

    /**
     * Perform live network diagnostics on outgoing mail connectivity.
     * Identifies if hosting provider blocks outbound SMTP ports 25, 465, or 587.
     */
    public static function diagnoseNetwork(): array
    {
        $mailConfig = self::loadMailConfig();
        $host = $mailConfig['host'] ?? 'smtp.gmail.com';
        $port = (int)($mailConfig['port'] ?? 587);
        $mailer = $mailConfig['mailer'] ?? 'smtp';

        $diagnostics = [
            'mailer' => $mailer,
            'host' => $host,
            'port' => $port,
            'dns_resolved' => false,
            'dns_ip' => null,
            'smtp_socket_connected' => false,
            'smtp_socket_error' => null,
            'https_api_accessible' => false,
            'https_api_error' => null,
            'native_mail_available' => function_exists('mail'),
            'recommendation' => ''
        ];

        // 1. Test DNS resolution
        $dnsIp = @gethostbyname($host);
        if ($dnsIp !== $host) {
            $diagnostics['dns_resolved'] = true;
            $diagnostics['dns_ip'] = $dnsIp;
        }

        // 2. Test outgoing TCP socket to configured SMTP port (5-second timeout)
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($host, $port, $errno, $errstr, 5);
        if ($fp) {
            $diagnostics['smtp_socket_connected'] = true;
            fclose($fp);
        } else {
            $diagnostics['smtp_socket_error'] = !empty($errstr) ? "Socket error {$errno}: {$errstr}" : "Connection timed out on port {$port}";
        }

        // 3. Test outbound HTTPS API connectivity to Brevo (Port 443)
        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (!$curlErr && $httpCode > 0) {
            $diagnostics['https_api_accessible'] = true;
        } else {
            $diagnostics['https_api_error'] = $curlErr ?: "HTTP status {$httpCode}";
        }

        // Formulate actionable hosting diagnosis
        if (!$diagnostics['smtp_socket_connected']) {
            if ($diagnostics['https_api_accessible']) {
                $diagnostics['recommendation'] = "ALC Free Hosting is blocking outgoing SMTP ports ({$port}). Because HTTPS (Port 443) is working, switch Outgoing Mailer to 'Brevo HTTPS REST API' to guarantee 100% reliable email delivery.";
            } elseif ($diagnostics['native_mail_available']) {
                $diagnostics['recommendation'] = "ALC Free Hosting is blocking outgoing SMTP sockets ({$port}). Try switching Mailer to 'PHP Native mail()' which routes through the local server.";
            } else {
                $diagnostics['recommendation'] = "Outbound sockets appear restricted on your hosting environment. Contact hosting support to unblock port 587 or use an external HTTPS webhook.";
            }
        } else {
            $diagnostics['recommendation'] = "Network socket connected to {$host}:{$port} successfully! Standard SMTP delivery is supported by your hosting environment.";
        }

        return $diagnostics;
    }

    /**
     * Ensure a secure cron token exists in app_settings or environment.
     */
    public static function ensureCronToken(): string
    {
        $existing = Database::fetchOne("SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = 'cron_token'");
        if (!empty($existing['setting_value'])) {
            return (string)$existing['setting_value'];
        }

        $envToken = $_ENV['CRON_TOKEN'] ?? $_SERVER['CRON_TOKEN'] ?? getenv('CRON_TOKEN');
        if (!empty($envToken)) {
            return (string)$envToken;
        }

        // Generate a 32-character hexadecimal token
        $newToken = bin2hex(random_bytes(16));
        Database::execute(
            "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `description`, `updated_at`)
             VALUES ('cron_token', ?, 'Secret authorization token for web-based cron execution', UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)",
            [$newToken]
        );

        return $newToken;
    }

    /**
     * Fresh load of mail configuration from config/mail.php.
     */
    private static function loadMailConfig(): array
    {
        $configPath = (defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2)) . '/config/mail.php';
        if (file_exists($configPath)) {
            return require $configPath;
        }
        return Config::get('mail') ?: [];
    }
}
