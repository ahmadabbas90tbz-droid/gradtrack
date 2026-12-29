<?php

namespace App\Core;

class Config
{
    private static array $configs = [];
    private static bool $envLoaded = false;

    /**
     * Load environment variables from .env file.
     */
    public static function loadEnv(string $envFilePath): void
    {
        if (self::$envLoaded || !file_exists($envFilePath)) {
            return;
        }

        $lines = file($envFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);

                // Strip quotes if wrapped
                if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                    (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                    $value = substr($value, 1, -1);
                }

                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }

        self::$envLoaded = true;
    }

    /**
     * Get a configuration value using dot notation (e.g., 'app.timezone').
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $file = array_shift($segments);

        if (!isset(self::$configs[$file])) {
            $configPath = dirname(__DIR__, 2) . "/config/{$file}.php";
            if (file_exists($configPath)) {
                self::$configs[$file] = require $configPath;
            } else {
                return $default;
            }
        }

        $value = self::$configs[$file];
        foreach ($segments as $segment) {
            if (is_array($value) && array_key_exists($segment, $value)) {
                $value = $value[$segment];
            } else {
                return $default;
            }
        }

        return $value;
    }

    /**
     * Set or override a configuration value using dot notation.
     */
    public static function set(string $key, mixed $val): void
    {
        $segments = explode('.', $key);
        $file = array_shift($segments);

        if (!isset(self::$configs[$file])) {
            $configPath = dirname(__DIR__, 2) . "/config/{$file}.php";
            if (file_exists($configPath)) {
                self::$configs[$file] = require $configPath;
            } else {
                self::$configs[$file] = [];
            }
        }

        if (empty($segments)) {
            self::$configs[$file] = $val;
            return;
        }

        $ref = &self::$configs[$file];
        $last = array_pop($segments);
        foreach ($segments as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref[$last] = $val;
    }
}
