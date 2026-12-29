<?php

namespace App\Core;

class Request
{
    private string $method;
    private string $uri;
    private array $queryParams;
    private array $bodyParams;
    private ?array $jsonBody = null;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        
        // Handle method override for PUT/PATCH/DELETE
        if ($this->method === 'POST' && isset($_POST['_method'])) {
            $this->method = strtoupper($_POST['_method']);
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?? '/';

        // 1. Strip script directory if present (e.g. /GradTrack/public or /public or /subfolder)
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptDir !== '/' && $scriptDir !== '\\' && $scriptDir !== '.' && $scriptDir !== '') {
            if (stripos($path, $scriptDir) === 0) {
                $path = substr($path, strlen($scriptDir));
            }
        }

        // 2. Case-insensitively strip /gradtrack* prefix if present (e.g. /gradtrack-localhost, /GradTrack, /gradtrack-alc)
        if (preg_match('#^/gradtrack(?:-[a-z0-9_-]+)?(?:/public)?(/.*)?$#i', $path, $matches)) {
            $path = $matches[1] ?? '/';
        }

        // 3. Case-insensitively strip standalone /public prefix if present (e.g. /public/admin/supervisors/16/offboard)
        if (preg_match('#^/public(?:/(.*))?$#i', $path, $matches)) {
            $path = '/' . ($matches[1] ?? '');
        }

        $normalized = '/' . ltrim($path, '/');
        if (strlen($normalized) > 1 && str_ends_with($normalized, '/')) {
            $normalized = rtrim($normalized, '/');
        }

        $this->uri = $normalized;
        $this->queryParams = $_GET;
        $this->bodyParams = $_POST;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isGet(): bool
    {
        return $this->method === 'GET';
    }

    public function isPut(): bool
    {
        return $this->method === 'PUT';
    }

    public function isDelete(): bool
    {
        return $this->method === 'DELETE';
    }

    public function isJson(): bool
    {
        $contentType = $this->header('Content-Type') ?? '';
        return str_contains(strtolower($contentType), 'application/json');
    }

    public function isAjax(): bool
    {
        $accept = $this->header('Accept') ?? '';
        $xReq = $this->header('X-Requested-With') ?? '';
        return $this->isJson()
            || strcasecmp($xReq, 'XMLHttpRequest') === 0
            || str_contains(strtolower($accept), 'application/json');
    }

    public function uri(): string
    {
        return $this->uri;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->queryParams;
        }
        return $this->queryParams[$key] ?? $default;
    }

    public function get(?string $key = null, mixed $default = null): mixed
    {
        return $this->query($key, $default);
    }

    public function all(): array
    {
        return array_merge($this->queryParams, $this->bodyParams, $this->json());
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        $all = $this->all();
        if ($key === null) {
            return $all;
        }
        return $all[$key] ?? $default;
    }

    public function post(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->bodyParams;
        }
        return $this->bodyParams[$key] ?? $default;
    }

    public function getPostParams(?string $key = null, mixed $default = null): mixed
    {
        return $this->post($key, $default);
    }

    public function getPostParam(string $key, mixed $default = null): mixed
    {
        return $this->post($key, $default);
    }

    public function getQueryParams(?string $key = null, mixed $default = null): mixed
    {
        return $this->query($key, $default);
    }

    public function getQueryParam(string $key, mixed $default = null): mixed
    {
        return $this->query($key, $default);
    }

    public function json(): array
    {
        if ($this->jsonBody === null) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            $this->jsonBody = is_array($decoded) ? $decoded : [];
        }
        return $this->jsonBody;
    }

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    public function file(string $key): ?array
    {
        return $_FILES[$key] ?? null;
    }

    public function hasFile(string $key): bool
    {
        return isset($_FILES[$key]) && $_FILES[$key]['error'] === UPLOAD_ERR_OK;
    }

    public function header(string $key, ?string $default = null): ?string
    {
        $normalized = 'HTTP_' . strtoupper(str_replace('-', '_', $key));
        if (isset($_SERVER[$normalized])) {
            return $_SERVER[$normalized];
        }
        if (strcasecmp($key, 'Content-Type') === 0) {
            return $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? $default;
        }
        if (strcasecmp($key, 'Authorization') === 0 && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            return $_SERVER['HTTP_AUTHORIZATION'];
        }
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $k => $v) {
                    if (strcasecmp($k, $key) === 0) {
                        return (string)$v;
                    }
                }
            }
        }
        return $default;
    }
}
