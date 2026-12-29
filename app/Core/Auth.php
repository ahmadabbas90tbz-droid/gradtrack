<?php

namespace App\Core;

class Auth
{
    private const SESSION_KEY = 'auth_user';

    public static function check(): bool
    {
        Session::start();
        $user = Session::get(self::SESSION_KEY);
        return is_array($user) && ($user['status'] ?? null) === 'active';
    }

    public static function user(): ?array
    {
        Session::start();
        return Session::get(self::SESSION_KEY);
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int)$user['id'] : null;
    }

    public static function role(): ?string
    {
        $user = self::user();
        return $user['role'] ?? null;
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    public static function isSupervisor(): bool
    {
        return self::role() === 'supervisor';
    }

    public static function isStudent(): bool
    {
        return self::role() === 'student';
    }

    public static function login(array $user, bool $remember = false): void
    {
        Session::start();
        Session::regenerate();

        if ($remember && !headers_sent()) {
            $lifetime = 30 * 86400; // 30 days
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                session_id(),
                time() + $lifetime,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        Session::set(self::SESSION_KEY, [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'username' => $user['username'] ?? null,
            'email' => $user['email'],
            'role' => $user['role'],
            'status' => $user['status'],
            'session_salt' => $user['session_salt'] ?? null,
        ]);
        // Refresh CSRF token on login
        Csrf::token();
    }

    public static function logout(): void
    {
        Session::remove(self::SESSION_KEY);
        Session::destroy();
    }
}
