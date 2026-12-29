<?php

namespace App\Core;

class View
{
    private static array $currentOld = [];
    private static array $currentErrors = [];

    /**
     * Render a view file with optional data and layout.
     */
    public static function render(string $viewPath, array $data = [], ?string $layout = 'layouts/app'): void
    {
        $baseDir = dirname(__DIR__, 2) . '/views';
        $fullPath = "{$baseDir}/{$viewPath}.php";

        if (!file_exists($fullPath)) {
            Response::error("View template [{$viewPath}] not found.", 500);
        }

        // Automatically resolve old input and errors if not explicitly provided
        if (!isset($data['old']) || empty($data['old'])) {
            $data['old'] = Session::getFlash('_old_input', Session::get('_old_input', [])) ?: [];
            Session::remove('_old_input');
        }
        if (!isset($data['errors']) || empty($data['errors'])) {
            $data['errors'] = Session::getFlash('_form_errors', Session::getFlash('_errors', Session::get('_form_errors', Session::get('_errors', [])))) ?: [];
            Session::remove('_form_errors');
            Session::remove('_errors');
        }

        // Guarantee sensitive password keys are NEVER repopulated
        $sensitiveKeys = ['password', 'confirm_password', 'password_confirmation', 'current_password', 'old_password', 'new_password'];
        foreach ($sensitiveKeys as $secKey) {
            unset($data['old'][$secKey]);
        }

        self::$currentOld = is_array($data['old']) ? $data['old'] : [];
        self::$currentErrors = is_array($data['errors']) ? $data['errors'] : [];

        // Execute view in an isolated closure so template loop variables (e.g. $status) never leak into layout alerts
        $renderResult = (static function (string $__viewFile, array $__viewData): array {
            extract($__viewData, EXTR_SKIP);
            ob_start();
            require $__viewFile;
            $__content = (string)ob_get_clean();

            return [
                'content' => $__content,
                'hideNavbar' => $hideNavbar ?? null,
                'hideHeader' => $hideHeader ?? null,
                'hideFooter' => $hideFooter ?? null,
                'isFormOnly' => $isFormOnly ?? null,
            ];
        })($fullPath, $data);

        $content = $renderResult['content'];
        foreach (['hideNavbar', 'hideHeader', 'hideFooter', 'isFormOnly'] as $layoutFlag) {
            if ($renderResult[$layoutFlag] !== null) {
                $data[$layoutFlag] = $renderResult[$layoutFlag];
            }
        }

        if ($layout !== null) {
            $layoutPath = "{$baseDir}/{$layout}.php";
            if (file_exists($layoutPath)) {
                (static function (string $__layoutFile, array $__layoutData, string $content): void {
                    extract($__layoutData, EXTR_SKIP);
                    require $__layoutFile;
                })($layoutPath, $data, $content);
                return;
            }
        }

        echo $content;
    }

    /**
     * Retrieve an old input value or fallback to default.
     */
    public static function old(string $key, mixed $default = ''): mixed
    {
        if (array_key_exists($key, self::$currentOld) && self::$currentOld[$key] !== null) {
            return self::$currentOld[$key];
        }
        return $default;
    }

    /**
     * Retrieve a field error message if present.
     */
    public static function error(string $key): ?string
    {
        return self::$currentErrors[$key] ?? null;
    }

    /**
     * Check if a field has an error.
     */
    public static function hasError(string $key): bool
    {
        return isset(self::$currentErrors[$key]);
    }

    /**
     * Safe HTML escaping shortcut.
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}

// Load global view helper functions (old, form_error, has_error)
require_once __DIR__ . '/helpers.php';

