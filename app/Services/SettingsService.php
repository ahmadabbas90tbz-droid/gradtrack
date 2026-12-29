<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use PDO;

class SettingsService
{
    private static array $defaultSettings = [
        'university_name' => 'National University of Technology & Sciences',
        'university_short_name' => 'NUTS',
        'university_logo' => '/assets/img/logo.png',
        'university_contact_email' => 'fyp-office@university.edu.pk',
        'university_contact_phone' => '+92 51 9260000',
        'academic_year_display' => '2025-2026',
        'default_academic_session' => 'Fall 2025',
        'weekly_cycle_start' => 'Tuesday 00:00:00',
        'weekly_cycle_end' => 'Monday 23:59:59',
        'saturday_reminder_time_pkt' => '18:00:00',
        'monday_deadline_time_pkt' => '23:59:59',
        'system_timezone' => 'Asia/Karachi',
        'group_size_min' => '2',
        'group_size_max' => '4',
        'proposal_max_size_mb' => '10',
        'evidence_max_size_mb' => '15',
        'mail_mailer' => 'smtp',
        'mail_host' => 'smtp.gmail.com',
        'mail_port' => '587',
        'mail_username' => '',
        'mail_password' => '',
        'mail_encryption' => 'tls',
        'mail_from_address' => 'notifications@gradtrack.edu.pk',
        'mail_from_name' => 'GradTrack FYP System',
        'mail_api_key' => '',
        'cron_token' => '',
        'chat_retention_enabled' => '0',
        'chat_retention_group_days' => 'never',
        'chat_retention_supervisor_days' => 'never',
        'chat_retention_last_run_at' => '',
        'chat_retention_last_run_status' => '',
        'chat_retention_last_run_summary' => '',
        'website_logo' => '',
    ];

    /**
     * Get all university system settings merged with defaults.
     */
    public static function getAllSettings(): array
    {
        $rows = Database::fetchAll("SELECT `setting_key`, `setting_value`, `description`, `updated_at` FROM `app_settings`");
        $settings = self::$defaultSettings;

        // Populate baseline mail settings from current config if available
        $mailConfig = Config::get('mail');
        if (!empty($mailConfig)) {
            $settings['mail_mailer'] = $mailConfig['mailer'] ?? 'smtp';
            $settings['mail_host'] = $mailConfig['host'] ?? 'smtp.gmail.com';
            $settings['mail_port'] = (string)($mailConfig['port'] ?? 587);
            $settings['mail_username'] = $mailConfig['username'] ?? '';
            $settings['mail_password'] = $mailConfig['password'] ?? '';
            $settings['mail_encryption'] = $mailConfig['encryption'] ?? 'tls';
            $settings['mail_from_address'] = $mailConfig['from']['address'] ?? 'notifications@gradtrack.edu.pk';
            $settings['mail_from_name'] = $mailConfig['from']['name'] ?? 'GradTrack FYP System';
            $settings['mail_api_key'] = $mailConfig['api_key'] ?? '';
            $settings['cron_token'] = $mailConfig['cron_token'] ?? '';
        }

        foreach ($rows as $r) {
            $key = $r['setting_key'];
            $val = $r['setting_value'];
            // Unquote JSON string values if enclosed
            if (is_string($val) && strlen($val) >= 2 && $val[0] === '"' && $val[-1] === '"') {
                $decoded = json_decode($val, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $val = $decoded;
                }
            }
            $settings[$key] = $val;
        }

        // Ensure a valid cron_token always exists
        if (empty($settings['cron_token'])) {
            $settings['cron_token'] = EmailQueueService::ensureCronToken();
        }

        return $settings;
    }

    /**
     * Get single setting value with fallback.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::getAllSettings();
        return $all[$key] ?? $default;
    }

    /**
     * Save settings updated by Admin with CSRF and audit logging.
     */
    public static function updateSettings(array $data, int $adminUserId, string $ipAddress): array
    {
        $allowedKeys = [
            'university_name',
            'university_short_name',
            'university_logo',
            'university_contact_email',
            'university_contact_phone',
            'academic_year_display',
            'default_academic_session',
            'group_size_min',
            'group_size_max',
            'proposal_max_size_mb',
            'evidence_max_size_mb',
        ];

        $errors = [];
        $updates = [];

        // Validation
        if (isset($data['university_name']) && trim($data['university_name']) === '') {
            $errors['university_name'] = 'University Name cannot be empty.';
        }
        if (isset($data['university_contact_email']) && !filter_var($data['university_contact_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['university_contact_email'] = 'A valid university contact email address is required.';
        }
        if (isset($data['group_size_min']) && (int)$data['group_size_min'] < 1) {
            $errors['group_size_min'] = 'Minimum group size must be at least 1.';
        }
        if (isset($data['group_size_max']) && (int)$data['group_size_max'] < (int)($data['group_size_min'] ?? 1)) {
            $errors['group_size_max'] = 'Maximum group size cannot be less than minimum group size.';
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $now = date('Y-m-d H:i:s');
        foreach ($allowedKeys as $k) {
            if (isset($data[$k])) {
                $val = trim((string)$data[$k]);
                Database::execute(
                    "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`, `updated_at`)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_by` = VALUES(`updated_by`), `updated_at` = VALUES(`updated_at`)",
                    [$k, $val, $adminUserId, $now]
                );
                $updates[$k] = $val;
            }
        }

        // Audit Log
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`, `created_at`)
             VALUES (?, 'update_settings', 'app_settings', NULL, ?, ?, ?)",
            [
                $adminUserId,
                json_encode(['updated_keys' => array_keys($updates)]),
                $ipAddress,
                $now
            ]
        );

        return ['success' => true, 'updated' => $updates];
    }

    /**
     * Update SMTP/API mail server settings, synchronize .env file, and persist to app_settings.
     */
    public static function updateMailSettings(array $data, int $adminUserId, string $ipAddress): array
    {
        $mailer = strtolower(trim($data['mail_mailer'] ?? 'smtp'));
        $host = trim($data['mail_host'] ?? 'smtp.gmail.com');
        $port = (int)($data['mail_port'] ?? 587);
        $username = trim($data['mail_username'] ?? '');
        $password = trim($data['mail_password'] ?? '');
        $encryption = trim($data['mail_encryption'] ?? 'tls');
        $fromAddress = trim($data['mail_from_address'] ?? '');
        $fromName = trim($data['mail_from_name'] ?? 'GradTrack FYP System');
        $apiKey = trim($data['mail_api_key'] ?? '');

        // If password was submitted blank, retain existing saved password from DB or env
        if ($password === '') {
            $existingDb = Database::fetchOne("SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = 'mail_password'");
            $existingPw = $existingDb['setting_value'] ?? '';
            if (empty($existingPw)) {
                $existingPw = $_ENV['MAIL_PASSWORD'] ?? $_SERVER['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD') ?: '';
            }
            $password = (string)$existingPw;
        }

        // If API key was submitted blank, retain existing saved API key from DB or env
        if ($apiKey === '') {
            $existingKeyDb = Database::fetchOne("SELECT `setting_value` FROM `app_settings` WHERE `setting_key` = 'mail_api_key'");
            $existingKey = $existingKeyDb['setting_value'] ?? '';
            if (empty($existingKey)) {
                $existingKey = $_ENV['MAIL_API_KEY'] ?? $_SERVER['MAIL_API_KEY'] ?? getenv('MAIL_API_KEY') ?: '';
            }
            $apiKey = (string)$existingKey;
        }

        $errors = [];
        if ($mailer === 'smtp') {
            if (empty($host)) {
                $errors['mail_host'] = 'Mail Server Host is required for SMTP (e.g. smtp.gmail.com).';
            }
            if ($port < 1 || $port > 65535) {
                $errors['mail_port'] = 'Valid Port number is required for SMTP (e.g. 587, 465).';
            }
        } elseif (in_array($mailer, ['brevo_api', 'resend_api'], true)) {
            if (empty($apiKey)) {
                $errors['mail_api_key'] = 'API Key is required for ' . ($mailer === 'brevo_api' ? 'Brevo' : 'Resend') . ' HTTPS REST API.';
            }
        }

        if (!empty($fromAddress) && !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $errors['mail_from_address'] = 'From Email Address must be a valid email format.';
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        if (empty($fromAddress) && !empty($username) && filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $fromAddress = $username;
        }

        $mailSettings = [
            'mail_mailer' => $mailer,
            'mail_host' => $host,
            'mail_port' => (string)$port,
            'mail_username' => $username,
            'mail_password' => $password,
            'mail_encryption' => $encryption,
            'mail_from_address' => $fromAddress,
            'mail_from_name' => $fromName,
            'mail_api_key' => $apiKey,
        ];

        // 1. Save in app_settings table
        $now = date('Y-m-d H:i:s');
        foreach ($mailSettings as $k => $val) {
            Database::execute(
                "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`, `updated_at`)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_by` = VALUES(`updated_by`), `updated_at` = VALUES(`updated_at`)",
                [$k, $val, $adminUserId, $now]
            );
        }

        // 2. Synchronize .env file on disk
        $envKeyMap = [
            'MAIL_MAILER' => $mailer,
            'MAIL_HOST' => $host,
            'MAIL_PORT' => (string)$port,
            'MAIL_USERNAME' => $username,
            'MAIL_PASSWORD' => $password,
            'MAIL_ENCRYPTION' => $encryption,
            'MAIL_FROM_ADDRESS' => $fromAddress,
            'MAIL_FROM_NAME' => $fromName,
            'MAIL_API_KEY' => $apiKey,
        ];

        $envUpdated = self::updateEnvFile($envKeyMap);

        // 3. Record Audit Log (strip password and API key from audit log)
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`, `created_at`)
             VALUES (?, 'update_mail_settings', 'app_settings', NULL, ?, ?, ?)",
            [
                $adminUserId,
                json_encode(['mailer' => $mailer, 'host' => $host, 'port' => $port, 'username' => $username, 'env_synced' => $envUpdated]),
                $ipAddress,
                $now
            ]
        );

        return [
            'success' => true,
            'env_synced' => $envUpdated,
            'message' => $envUpdated 
                ? 'Outgoing Mail settings updated and synchronized to .env successfully! Email sending is active.'
                : 'Outgoing Mail settings saved in database and active! (Note: .env file was not directly writable by server, but database settings take effect immediately).'
        ];
    }

    /**
     * Safely update key-value pairs in the .env file while preserving comments and structure.
     */
    public static function updateEnvFile(array $keyValues): bool
    {
        $envPath = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT . '/.env' : dirname(__DIR__, 2) . '/.env';
        
        // Runtime update
        foreach ($keyValues as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = (string)$v;
            $_SERVER[$k] = (string)$v;
        }

        if (!file_exists($envPath) || !is_writable($envPath)) {
            return false;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES);
        $updatedKeys = [];

        foreach ($lines as $i => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                if (array_key_exists($key, $keyValues)) {
                    $newVal = (string)$keyValues[$key];
                    if (str_contains($newVal, ' ') || str_contains($newVal, '#') || str_contains($newVal, '"')) {
                        $newVal = '"' . addcslashes($newVal, '"') . '"';
                    }
                    $lines[$i] = "{$key}={$newVal}";
                    $updatedKeys[$key] = true;
                }
            }
        }

        // Add any missing keys
        foreach ($keyValues as $k => $v) {
            if (!isset($updatedKeys[$k])) {
                $newVal = (string)$v;
                if (str_contains($newVal, ' ') || str_contains($newVal, '#') || str_contains($newVal, '"')) {
                    $newVal = '"' . addcslashes($newVal, '"') . '"';
                }
                $lines[] = "{$k}={$newVal}";
            }
        }

        return file_put_contents($envPath, implode("\n", $lines) . "\n") !== false;
    }

    /**
     * Send a live test email using current credentials to verify outgoing email connection.
     */
    public static function sendTestEmail(string $recipientEmail): array
    {
        $recipientEmail = trim($recipientEmail);
        if (empty($recipientEmail) || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Please provide a valid recipient email address for testing.'];
        }

        $mailConfig = require (defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2)) . '/config/mail.php';
        $mailer = strtolower($mailConfig['mailer'] ?? 'smtp');

        $testJob = [
            'recipient_email' => $recipientEmail,
            'subject' => 'GradTrack — Outgoing Email Connection Test',
            'body_html' => "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 25px; border: 1px solid #10b981; border-radius: 8px;'>
                    <h2 style='color: #059669; margin-bottom: 12px;'>Email Connection Successful!</h2>
                    <p>Hello Administrator,</p>
                    <p>This is a live test notification from your <strong>GradTrack FYP System</strong>.</p>
                    <p>Your outgoing email server configuration is working properly! Verification emails, approval notices, and weekly task reminders will now be dispatched without issue.</p>
                    <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                    <p style='font-size: 0.85em; color: #64748b;'>Transport used: <code>" . htmlspecialchars($mailer, ENT_QUOTES, 'UTF-8') . "</code></p>
                </div>
            ",
            'body_plain' => "Hello Administrator,\n\nYour GradTrack email connection is working successfully!\nTransport: {$mailer}"
        ];

        try {
            if ($mailer === 'brevo_api' || $mailer === 'resend_api') {
                // Test via HTTPS API
                $mockJob = array_merge($testJob, [
                    'id' => 0,
                    'event_type' => 'test_email',
                    'recipient_user_id' => 0
                ]);
                $transportUsed = ($mailer === 'brevo_api') 
                    ? self::sendTestBrevo($mockJob, $mailConfig)
                    : self::sendTestResend($mockJob, $mailConfig);

                return [
                    'success' => true,
                    'message' => "Test email delivered successfully to {$recipientEmail} via {$transportUsed} HTTPS API! Your outgoing mail configuration is working perfectly."
                ];
            }

            // PHPMailer (SMTP or PHP mail)
            if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
                $vendorDir = dirname(__DIR__) . '/Vendor/PHPMailer';
                require_once "{$vendorDir}/Exception.php";
                require_once "{$vendorDir}/PHPMailer.php";
                require_once "{$vendorDir}/SMTP.php";
            }

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $isSmtp = ($mailer === 'smtp');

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
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($enc === 'tls') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mail->SMTPSecure = '';
                    $mail->SMTPAutoTLS = false;
                }

                $mail->Timeout = 10;
            } else {
                $mail->isMail();
            }

            $fromAddress = $mailConfig['from']['address'] ?? '';
            if (empty($fromAddress) && !empty($mailConfig['username'])) {
                $fromAddress = $mailConfig['username'];
            }
            $fromName = $mailConfig['from']['name'] ?? 'GradTrack FYP System';

            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($recipientEmail);
            $mail->isHTML(true);
            $mail->Subject = $testJob['subject'];
            $mail->Body = $testJob['body_html'];
            $mail->AltBody = $testJob['body_plain'];
            $mail->CharSet = 'UTF-8';

            $mail->send();

            return [
                'success' => true,
                'message' => "Test email delivered successfully to {$recipientEmail}! Your outgoing mail configuration is working perfectly."
            ];

        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Could not authenticate') && str_contains($mailConfig['host'] ?? '', 'gmail.com')) {
                $msg .= '. For Google Gmail, you must generate a 16-character "App Password" in your Google Account settings (myaccount.google.com/apppasswords) instead of your regular Gmail login password.';
            } elseif (str_contains(strtolower($msg), 'timed out') || str_contains(strtolower($msg), 'connection refused') || str_contains(strtolower($msg), 'network is unreachable')) {
                $msg .= '. NOTE: Your hosting provider (ALC Free Hosting) is blocking outgoing SMTP ports (' . (int)($mailConfig['port'] ?? 587) . '). Switch Mailer to "Brevo HTTPS REST API" (port 443) to bypass this restriction.';
            }
            return [
                'success' => false,
                'message' => 'Email Test Failed: ' . $msg
            ];
        }
    }

    private static function sendTestBrevo(array $job, array $mailConfig): string
    {
        $apiKey = $mailConfig['api_key'] ?? '';
        if (empty($apiKey)) throw new \RuntimeException("Brevo API key is missing.");
        $fromAddress = $mailConfig['from']['address'] ?? $mailConfig['username'] ?? 'notifications@gradtrack.edu.pk';
        $fromName = $mailConfig['from']['name'] ?? 'GradTrack FYP System';

        $payload = [
            'sender' => ['name' => $fromName, 'email' => $fromAddress],
            'to' => [['email' => $job['recipient_email']]],
            'subject' => $job['subject'],
            'htmlContent' => $job['body_html'],
            'textContent' => $job['body_plain']
        ];

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['accept: application/json', 'api-key: ' . $apiKey, 'content-type: application/json'],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) throw new \RuntimeException("Brevo API curl error: {$err}");
        if ($httpCode < 200 || $httpCode >= 300) {
            $data = json_decode((string)$response, true);
            throw new \RuntimeException($data['message'] ?? "HTTP {$httpCode}");
        }
        return 'Brevo';
    }

    private static function sendTestResend(array $job, array $mailConfig): string
    {
        $apiKey = $mailConfig['api_key'] ?? '';
        if (empty($apiKey)) throw new \RuntimeException("Resend API key is missing.");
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
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json'],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) throw new \RuntimeException("Resend API curl error: {$err}");
        if ($httpCode < 200 || $httpCode >= 300) {
            $data = json_decode((string)$response, true);
            throw new \RuntimeException($data['message'] ?? "HTTP {$httpCode}");
        }
        return 'Resend';
    }

    public const LOGO_ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];
    public const LOGO_ALLOWED_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];
    public const LOGO_MAX_BYTES = 2097152; // 2 MB

    /**
     * Get the absolute filesystem path to the active website logo image, or null if using default branding.
     */
    public static function getWebsiteLogoAbsolutePath(): ?string
    {
        $relative = trim((string)self::get('website_logo', ''));
        if ($relative === '') {
            $uniLogo = trim((string)self::get('university_logo', ''));
            if ($uniLogo !== '' && $uniLogo !== '/assets/img/logo.png' && $uniLogo !== 'assets/img/logo.png') {
                $relative = $uniLogo;
            } else {
                return null;
            }
        }

        // If external URL, no local path exists
        if (preg_match('#^https?://#i', $relative)) {
            return null;
        }

        $root = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2);
        $cleanRelative = str_replace('\\', '/', ltrim($relative, '/\\'));
        if (str_starts_with($cleanRelative, 'public/')) {
            $cleanRelative = substr($cleanRelative, 7);
        }

        $candidates = [
            $root . '/public/' . $cleanRelative,
            $root . '/' . $cleanRelative,
            dirname(__DIR__, 2) . '/public/' . $cleanRelative,
            dirname(__DIR__, 2) . '/' . $cleanRelative,
            $root . '/public/uploads/branding/' . basename($cleanRelative),
            $root . '/uploads/branding/' . basename($cleanRelative),
        ];

        foreach ($candidates as $candidate) {
            if (file_exists($candidate) && is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Get the publicly accessible URL for the active website logo, or null if using default branding.
     * Automatically includes file modification time versioning (?v=...) for instant cache busting.
     */
    public static function getWebsiteLogoUrl(): ?string
    {
        $relative = trim((string)self::get('website_logo', ''));
        if ($relative === '') {
            $uniLogo = trim((string)self::get('university_logo', ''));
            if ($uniLogo !== '' && $uniLogo !== '/assets/img/logo.png' && $uniLogo !== 'assets/img/logo.png') {
                $relative = $uniLogo;
            } else {
                return null;
            }
        }

        if (preg_match('#^https?://#i', $relative)) {
            return $relative;
        }

        $path = self::getWebsiteLogoAbsolutePath();
        if ($path === null) {
            return null;
        }

        $baseUrl = rtrim(Config::get('app.url'), '/');
        $v = (string)filemtime($path);

        $cleanRelative = str_replace('\\', '/', ltrim($relative, '/\\'));
        if (str_starts_with($cleanRelative, 'public/')) {
            $cleanRelative = substr($cleanRelative, 7);
        }

        // Return direct static asset URL so cloud/shared hosting anti-bot filters (e.g. aes.js) do not intercept image requests
        if ($cleanRelative !== '') {
            return $baseUrl . '/' . ltrim($cleanRelative, '/') . '?v=' . $v;
        }

        return $baseUrl . '/branding/logo?v=' . $v;
    }

    /**
     * Get the raw relative path of the active website logo as stored in settings, or null.
     */
    public static function getWebsiteLogoPath(): ?string
    {
        $val = trim((string)self::get('website_logo', ''));
        if ($val !== '') {
            return $val;
        }
        $uni = trim((string)self::get('university_logo', ''));
        if ($uni !== '' && $uni !== '/assets/img/logo.png' && $uni !== 'assets/img/logo.png') {
            return $uni;
        }
        return null;
    }

    /**
     * Ensure the public uploads/branding directory and security protections exist.
     */
    public static function ensureBrandingStorageDir(): string
    {
        $root = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2);
        $dir = $root . '/public/uploads/branding';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        // Also ensure alternate direct root uploads/branding directory exists for shared hosting compatibility
        $altDir = $root . '/uploads/branding';
        if (!is_dir($altDir)) {
            @mkdir($altDir, 0755, true);
        }

        // Write .htaccess to prevent script execution if not present (without restrictive Options directive)
        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $content = "# Prevent script execution in branding directory\n" .
                       "<FilesMatch \"(?i)\\.(php|phtml|php3|php4|php5|php7|phps|pl|py|jsp|asp|sh|cgi|exe|bat|cmd)$\">\n" .
                       "    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n" .
                       "    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n" .
                       "</FilesMatch>\n";
            @file_put_contents($htaccess, $content);
        }

        // Write empty index.html
        $indexHtml = $dir . '/index.html';
        if (!file_exists($indexHtml)) {
            @file_put_contents($indexHtml, '<!-- Directory browsing restricted -->');
        }

        return $dir;
    }

    /**
     * Automatically crop transparent margins (for PNG/WebP) or uniform borders (for JPEG)
     * using GD, ensuring uploaded logos are tightly framed without excessive empty space.
     */
    public static function autoCropLogo(string $filePath): bool
    {
        if (!extension_loaded('gd') || !file_exists($filePath) || !is_file($filePath)) {
            return false;
        }

        $imageInfo = @getimagesize($filePath);
        if (!$imageInfo) {
            return false;
        }

        $mime = $imageInfo['mime'] ?? '';
        $src = match ($mime) {
            'image/png' => @imagecreatefrompng($filePath),
            'image/jpeg' => @imagecreatefromjpeg($filePath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filePath) : false,
            default => false,
        };

        if (!$src) {
            return false;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 10 || $h < 10) {
            imagedestroy($src);
            return false;
        }

        $isAlphaFormat = ($mime === 'image/png' || $mime === 'image/webp');
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        if ($isAlphaFormat) {
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $rgba = imagecolorat($src, $x, $y);
                    $alpha = ($rgba & 0x7F000000) >> 24;
                    if ($alpha < 120) { // Opaque enough to be visually discernible
                        if ($x < $minX) $minX = $x;
                        if ($x > $maxX) $maxX = $x;
                        if ($y < $minY) $minY = $y;
                        if ($y > $maxY) $maxY = $y;
                    }
                }
            }
        } else {
            $cornerColor = imagecolorat($src, 0, 0);
            $cornerR = ($cornerColor >> 16) & 0xFF;
            $cornerG = ($cornerColor >> 8) & 0xFF;
            $cornerB = $cornerColor & 0xFF;

            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $c = imagecolorat($src, $x, $y);
                    $r = ($c >> 16) & 0xFF;
                    $g = ($c >> 8) & 0xFF;
                    $b = $c & 0xFF;
                    $diff = abs($r - $cornerR) + abs($g - $cornerG) + abs($b - $cornerB);
                    if ($diff > 25) {
                        if ($x < $minX) $minX = $x;
                        if ($x > $maxX) $maxX = $x;
                        if ($y < $minY) $minY = $y;
                        if ($y > $maxY) $maxY = $y;
                    }
                }
            }
        }

        if ($minX > $maxX || $minY > $maxY) {
            imagedestroy($src);
            return false;
        }

        $padX = max(4, (int)(($maxX - $minX + 1) * 0.02));
        $padY = max(4, (int)(($maxY - $minY + 1) * 0.02));
        $minX = max(0, $minX - $padX);
        $minY = max(0, $minY - $padY);
        $maxX = min($w - 1, $maxX + $padX);
        $maxY = min($h - 1, $maxY + $padY);

        $cropW = $maxX - $minX + 1;
        $cropH = $maxY - $minY + 1;

        if ($cropW >= (int)($w * 0.98) && $cropH >= (int)($h * 0.98)) {
            imagedestroy($src);
            return false;
        }

        $cropped = imagecreatetruecolor($cropW, $cropH);
        if ($isAlphaFormat) {
            imagealphablending($cropped, false);
            imagesavealpha($cropped, true);
            $trans = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
            imagefilledrectangle($cropped, 0, 0, $cropW, $cropH, $trans);
        }

        imagecopy($cropped, $src, 0, 0, $minX, $minY, $cropW, $cropH);
        imagedestroy($src);

        $saved = match ($mime) {
            'image/png' => imagepng($cropped, $filePath, 6),
            'image/jpeg' => imagejpeg($cropped, $filePath, 92),
            'image/webp' => function_exists('imagewebp') ? imagewebp($cropped, $filePath, 90) : false,
            default => false,
        };

        imagedestroy($cropped);
        return (bool)$saved;
    }

    /**
     * Validate and save an uploaded website logo, safely replacing any prior custom logo.
     */
    public static function saveWebsiteLogo(array $file, int $adminUserId, string $ipAddress): array
    {
        if (empty($file) || !isset($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            $msg = match ($errorCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the maximum upload size allowed by server configuration.',
                UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded. Please try again.',
                UPLOAD_ERR_NO_FILE => 'No image file was selected. Please choose a valid logo image.',
                default => 'An error occurred while uploading the logo file. Please try again.'
            };
            return ['success' => false, 'message' => $msg];
        }

        // 1. File Size Validation (Max 2MB)
        if (($file['size'] ?? 0) > self::LOGO_MAX_BYTES) {
            return ['success' => false, 'message' => 'The uploaded logo exceeds the 2 MB maximum file size limit.'];
        }

        // 2. Extension Validation
        $originalName = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::LOGO_ALLOWED_EXTENSIONS, true)) {
            return ['success' => false, 'message' => 'Invalid file format. Supported formats are PNG, JPG/JPEG, and WebP.'];
        }

        // Security: Explicitly reject SVG, XML, HTML, or executable script extensions
        if (preg_match('/\.(php|phtml|php3|php4|php5|php7|phps|exe|sh|bat|cmd|vbs|jar|svg|xml|html|htm|js)$/i', $originalName)) {
            return ['success' => false, 'message' => 'The uploaded file type contains security risks and cannot be accepted.'];
        }

        $tmpPath = (string)$file['tmp_name'];
        if (!is_uploaded_file($tmpPath) || !file_exists($tmpPath)) {
            return ['success' => false, 'message' => 'The temporary upload file is invalid or missing.'];
        }

        // 3. MIME Type Validation via finfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = finfo_file($finfo, $tmpPath) ?: '';
        finfo_close($finfo);

        if (!in_array($detectedMime, self::LOGO_ALLOWED_MIME_TYPES, true)) {
            return ['success' => false, 'message' => 'Invalid image content. The file MIME type does not match allowed image formats.'];
        }

        // 4. Image Integrity & Dimensions Validation via getimagesize
        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            return ['success' => false, 'message' => 'The uploaded file is not a valid or readable image.'];
        }

        $imageMime = $imageInfo['mime'] ?? '';
        if (!in_array($imageMime, self::LOGO_ALLOWED_MIME_TYPES, true)) {
            return ['success' => false, 'message' => 'The image format could not be verified safely.'];
        }

        // 5. Secure Random Filename Generation
        $normalizedExt = ($ext === 'jpeg') ? 'jpg' : $ext;
        $uniqueFilename = 'logo_' . bin2hex(random_bytes(10)) . '.' . $normalizedExt;

        $storageDir = self::ensureBrandingStorageDir();
        $destPath = $storageDir . '/' . $uniqueFilename;
        $relativeStoredPath = 'uploads/branding/' . $uniqueFilename;

        // 6. Safe Move File
        if (!@move_uploaded_file($tmpPath, $destPath)) {
            if (!@copy($tmpPath, $destPath)) {
                return ['success' => false, 'message' => 'Failed to save the uploaded logo to the public branding folder.'];
            }
            @unlink($tmpPath);
        }

        @chmod($destPath, 0644);

        // Auto-crop excess transparent/uniform borders using GD to ensure optimal logo sizing
        self::autoCropLogo($destPath);

        // Also copy to root uploads/branding for direct web root environments
        $root = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2);
        $altDir = $root . '/uploads/branding';
        if ($altDir !== $storageDir) {
            if (!is_dir($altDir)) {
                @mkdir($altDir, 0755, true);
            }
            if (is_dir($altDir)) {
                @copy($destPath, $altDir . '/' . $uniqueFilename);
                @chmod($altDir . '/' . $uniqueFilename, 0644);
            }
        }

        // 7. Cleanup old logo file if it was custom in uploads/branding/
        $oldRelative = trim((string)self::get('website_logo', ''));
        if ($oldRelative !== '' && $oldRelative !== $relativeStoredPath) {
            $oldFilename = basename($oldRelative);
            $oldPaths = [
                $storageDir . '/' . $oldFilename,
                $altDir . '/' . $oldFilename,
                dirname(__DIR__, 2) . '/public/uploads/branding/' . $oldFilename,
            ];
            foreach ($oldPaths as $oldP) {
                if (file_exists($oldP) && is_file($oldP)) {
                    @unlink($oldP);
                }
            }
        }

        // 8. Persist new logo setting in app_settings (safe null for foreign key integrity)
        $now = date('Y-m-d H:i:s');
        $adminIdToStore = ($adminUserId > 0) ? $adminUserId : null;

        Database::execute(
            "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`, `updated_at`)
             VALUES ('website_logo', ?, ?, ?)
             ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_by` = VALUES(`updated_by`), `updated_at` = VALUES(`updated_at`)",
            [$relativeStoredPath, $adminIdToStore, $now]
        );

        // 9. Write Audit Log
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`, `created_at`)
             VALUES (?, 'upload_website_logo', 'app_settings', NULL, ?, ?, ?)",
            [
                $adminIdToStore,
                json_encode([
                    'action' => 'upload_website_logo',
                    'filename' => $uniqueFilename,
                    'relative_path' => $relativeStoredPath,
                    'original_name' => $originalName,
                    'file_size_bytes' => $file['size'],
                    'dimensions' => "{$imageInfo[0]}x{$imageInfo[1]}",
                ]),
                $ipAddress,
                $now
            ]
        );

        return [
            'success' => true,
            'message' => 'GradTrack website logo updated successfully.',
            'logo_url' => self::getWebsiteLogoUrl(),
            'relative_path' => $relativeStoredPath
        ];
    }

    /**
     * Restore default GradTrack branding by clearing the custom website logo.
     */
    public static function restoreDefaultWebsiteLogo(int $adminUserId, string $ipAddress): array
    {
        $currentRelative = trim((string)self::get('website_logo', ''));
        $root = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2);
        $storageDir = $root . '/public/uploads/branding';
        $altDir = $root . '/uploads/branding';

        if ($currentRelative !== '') {
            $oldFilename = basename($currentRelative);
            $oldPaths = [
                $storageDir . '/' . $oldFilename,
                $altDir . '/' . $oldFilename,
                dirname(__DIR__, 2) . '/public/uploads/branding/' . $oldFilename,
            ];
            foreach ($oldPaths as $oldP) {
                if (file_exists($oldP) && is_file($oldP)) {
                    @unlink($oldP);
                }
            }
        }

        $now = date('Y-m-d H:i:s');
        $adminIdToStore = ($adminUserId > 0) ? $adminUserId : null;

        Database::execute(
            "INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_by`, `updated_at`)
             VALUES ('website_logo', '', ?, ?)
             ON DUPLICATE KEY UPDATE `setting_value` = '', `updated_by` = VALUES(`updated_by`), `updated_at` = VALUES(`updated_at`)",
            [$adminIdToStore, $now]
        );

        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`, `created_at`)
             VALUES (?, 'restore_default_logo', 'app_settings', NULL, ?, ?, ?)",
            [
                $adminIdToStore,
                json_encode(['action' => 'restore_default_branding', 'cleared_previous' => $currentRelative]),
                $ipAddress,
                $now
            ]
        );

        return [
            'success' => true,
            'message' => 'Default GradTrack logo and branding restored successfully.'
        ];
    }
}
