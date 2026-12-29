<?php

declare(strict_types=1);

namespace App\Core;

class Logger
{
    private static ?string $logPath = null;
    private static int $maxSizeBytes = 10485760; // 10 MB

    public static function getLogPath(): string
    {
        if (self::$logPath === null) {
            $root = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2);
            $dir = $root . '/storage/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            self::$logPath = $dir . '/app.log';
        }
        return self::$logPath;
    }

    public static function log(string $level, string $message, array $context = []): void
    {
        $logFile = self::getLogPath();

        // Rotate if log exceeds max size
        if (file_exists($logFile) && filesize($logFile) > self::$maxSizeBytes) {
            @rename($logFile, dirname($logFile) . '/app-' . date('Y-m-d-His') . '.log');
        }

        $timestamp = gmdate('Y-m-d H:i:s') . ' UTC';
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
        $userId = 'guest';

        if (class_exists(Session::class) && Session::has('user_id')) {
            $userId = 'user#' . Session::get('user_id');
        }

        $sanitizedContext = self::sanitizeContext($context);
        $contextStr = !empty($sanitizedContext) ? ' | Context: ' . json_encode($sanitizedContext, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';

        $entry = sprintf(
            "[%s] [%s] [%s] [%s] %s%s\n",
            $timestamp,
            strtoupper($level),
            $ip,
            $userId,
            $message,
            $contextStr
        );

        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('ERROR', $message, $context);
    }

    public static function security(string $message, array $context = []): void
    {
        self::log('SECURITY', $message, $context);
    }

    public static function exception(\Throwable $e, array $extraContext = []): void
    {
        $context = array_merge([
            'exception' => get_class($e),
            'code' => $e->getCode(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 10),
        ], $extraContext);

        self::log('EXCEPTION', $e->getMessage(), $context);
    }

    private static function sanitizeContext(array $data): array
    {
        $sensitiveKeys = ['password', 'password_hash', 'confirm_password', 'token', 'secret', 'smtp_password', 'auth_token'];
        $clean = [];

        foreach ($data as $key => $value) {
            $kLower = strtolower((string)$key);
            $isSensitive = false;
            foreach ($sensitiveKeys as $pattern) {
                if (str_contains($kLower, $pattern)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$key] = '********';
            } elseif (is_array($value)) {
                $clean[$key] = self::sanitizeContext($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
