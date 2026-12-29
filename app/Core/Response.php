<?php

namespace App\Core;

class Response
{
    public static function json(mixed $data, int $status = 200, array $headers = []): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
            foreach ($headers as $key => $value) {
                header("{$key}: {$value}");
            }
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function redirect(string $url, int $status = 302): void
    {
        http_response_code($status);
        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
            $appUrl = (string)(Config::get('app.url') ?: getenv('APP_URL') ?: '');
            $basePath = !empty($appUrl) ? (parse_url($appUrl, PHP_URL_PATH) ?? '') : '';
            if ($basePath !== '' && !str_starts_with($url, $basePath)) {
                $url = rtrim($basePath, '/') . '/' . ltrim($url, '/');
            }
        }
        if (!headers_sent()) {
            header("Location: {$url}");
        }
        exit;
    }

    public static function error(string $message, int $status = 400, ?string $debugDetails = null): void
    {
        http_response_code($status);
        if (class_exists(Request::class) && (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'))) {
            self::json(['error' => $message, 'status' => $status], $status);
        }

        $root = defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2);
        $statusView = $root . "/views/errors/{$status}.php";
        $generalView = $root . "/views/errors/error.php";
        $showDebug = Config::get('app.debug', false);

        if (file_exists($statusView)) {
            require $statusView;
        } elseif (file_exists($generalView)) {
            $heading = "HTTP {$status} Error";
            require $generalView;
        } else {
            echo "<!DOCTYPE html><html><head><title>Error {$status}</title></head><body><h1>Error {$status}</h1><p>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</p></body></html>";
        }
        exit;
    }
}
