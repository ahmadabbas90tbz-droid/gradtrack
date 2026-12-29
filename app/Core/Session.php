<?php

namespace App\Core;

class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        // In CLI environment, start session directly without HTTP cookie calls
        if (php_sapi_name() === 'cli') {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            self::$started = true;
            return;
        }

        $lifetime = 7200; // 2 hours
        $isProduction = (class_exists(Config::class) && Config::get('app.env') === 'production');
        $forceSecure = (class_exists(Config::class) && (bool)Config::get('session.secure', false));
        $detectedHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        $isSecureCookie = $isProduction || $forceSecure || $detectedHttps;

        if (!headers_sent()) {
            session_set_cookie_params([
                'lifetime' => $lifetime,
                'path' => '/',
                'domain' => '',
                'secure' => $isSecureCookie,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        self::$started = true;

        // Inactivity timeout
        if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > $lifetime)) {
            self::destroy();
            @session_start();
        }
        $_SESSION['LAST_ACTIVITY'] = time();
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        if (!isset($_SESSION)) {
            return $default;
        }
        return $_SESSION[$key] ?? $default;
    }

    public static function has(string $key): bool
    {
        self::start();
        if (!isset($_SESSION)) {
            return false;
        }
        return isset($_SESSION[$key]);
    }

    public static function remove(string $key): void
    {
        self::start();
        if (isset($_SESSION[$key])) {
            unset($_SESSION[$key]);
        }
    }

    public static function regenerate(): void
    {
        self::start();
        if (session_status() === PHP_SESSION_ACTIVE && php_sapi_name() !== 'cli' && !headers_sent()) {
            @session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get("session.use_cookies") && php_sapi_name() !== 'cli' && !headers_sent()) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params["path"],
                    $params["domain"],
                    $params["secure"],
                    $params["httponly"]
                );
            }
            @session_destroy();
        }
        self::$started = false;
    }

    public static function flash(string $key, mixed $message = null): mixed
    {
        self::start();
        if (func_num_args() === 1) {
            return self::getFlash($key);
        }
        $_SESSION['_flash'][$key] = $message;
        return $message;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        self::start();
        if (isset($_SESSION['_flash'][$key])) {
            $msg = $_SESSION['_flash'][$key];
            unset($_SESSION['_flash'][$key]);
            return $msg;
        }
        return $default;
    }

    public static function flashOldInput(array $data): void
    {
        $sensitiveKeys = ['password', 'confirm_password', 'password_confirmation', 'current_password', 'old_password', 'new_password'];
        foreach ($sensitiveKeys as $secKey) {
            unset($data[$secKey]);
        }
        self::flash('_old_input', $data);
    }

    public static function flashErrors(array $errors): void
    {
        self::flash('_form_errors', $errors);
    }

    public static function verifyCsrfToken(?string $token = null): bool
    {
        if (empty($token)) {
            $token = $_POST['csrf_token'] ?? $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        }
        return Csrf::validate($token);
    }
}


