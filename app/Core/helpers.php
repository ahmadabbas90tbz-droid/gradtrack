<?php

declare(strict_types=1);

// Global convenience helpers for views and controllers

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return \App\Core\View::old($key, $default);
    }
}

if (!function_exists('form_error')) {
    function form_error(string $key): ?string
    {
        return \App\Core\View::error($key);
    }
}

if (!function_exists('has_error')) {
    function has_error(string $key): bool
    {
        return \App\Core\View::hasError($key);
    }
}

if (!function_exists('smart_back_url')) {
    /**
     * Resolve a contextual, safe internal back URL with logical fallback.
     */
    function smart_back_url(string $fallbackUrl, ?string $explicitFrom = null): string
    {
        return \App\Services\NavigationService::getBackUrl($fallbackUrl, $explicitFrom);
    }
}

if (!function_exists('smart_back_button')) {
    /**
     * Render a consistent, accessible Smart Back button link.
     *
     * @param string $fallbackUrl Logical parent URL when no contextual previous page exists
     * @param array<string, mixed> $options Optional keys: label, explicit_from, class, aria_label, icon_class
     */
    function smart_back_button(string $fallbackUrl, array $options = []): string
    {
        $explicitFrom = isset($options['explicit_from']) && is_string($options['explicit_from'])
            ? $options['explicit_from']
            : null;
        $targetUrl = smart_back_url($fallbackUrl, $explicitFrom);

        $label = isset($options['label']) && is_string($options['label']) && trim($options['label']) !== ''
            ? trim($options['label'])
            : 'Back';
        $ariaLabel = isset($options['aria_label']) && is_string($options['aria_label']) && trim($options['aria_label']) !== ''
            ? trim($options['aria_label'])
            : 'Go back to the previous page';
        $iconClass = isset($options['icon_class']) && is_string($options['icon_class']) && trim($options['icon_class']) !== ''
            ? trim($options['icon_class'])
            : 'bi-arrow-left';
        $extraClass = isset($options['class']) && is_string($options['class'])
            ? trim($options['class'])
            : '';

        $classes = trim('btn gt-breadcrumb-back-btn gt-smart-back-btn ' . $extraClass);

        return sprintf(
            '<a href="%s" class="%s" title="%s" aria-label="%s" data-fallback-url="%s"><i class="bi %s" aria-hidden="true"></i><span>%s</span></a>',
            htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($classes, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($label, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($ariaLabel, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        );
    }
}

if (!function_exists('breadcrumb_bar')) {
    /**
     * Render a standardized responsive breadcrumb bar paired with a Smart Back button.
     *
     * @param array<int, array{label:string, url?:string|null}> $items
     * @param string $fallbackUrl
     * @param array<string, mixed> $options Optional keys: wrapper_class, breadcrumb_class, back_label, explicit_from, back_class, aria_label, extra_actions_html
     */
    function breadcrumb_bar(array $items, string $fallbackUrl, array $options = []): string
    {
        $rootPath = defined('BASE_PATH') ? rtrim((string)BASE_PATH, '/\\') : dirname(__DIR__, 2);
        $partialPath = $rootPath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'breadcrumb_bar.php';
        if (!is_file($partialPath)) {
            return '';
        }

        ob_start();
        $breadcrumbItems = $items;
        $backFallbackUrl = $fallbackUrl;
        $breadcrumbOptions = $options;
        include $partialPath;
        return (string)ob_get_clean();
    }
}

if (!function_exists('gt_current_path')) {
    /**
     * Resolve the normalized application route path relative to any configured subpath
     * (mirrors App\Core\Request path normalization).
     */
    function gt_current_path(): string
    {
        $reqUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($reqUri, PHP_URL_PATH) ?? '/');

        if (class_exists(\App\Core\Config::class)) {
            $baseUrl = rtrim((string)\App\Core\Config::get('app.url', ''), '/');
            $basePath = rtrim((string)(parse_url($baseUrl, PHP_URL_PATH) ?? ''), '/');
            if ($basePath !== '' && (strcasecmp($path, $basePath) === 0 || stripos($path, $basePath . '/') === 0)) {
                $path = substr($path, strlen($basePath));
            }
        }

        $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if ($scriptDir !== '/' && $scriptDir !== '\\' && $scriptDir !== '.' && $scriptDir !== '') {
            if (strcasecmp($path, $scriptDir) === 0 || stripos($path, $scriptDir . '/') === 0) {
                $path = substr($path, strlen($scriptDir));
            }
        }

        if (preg_match('#^/gradtrack(?:-[a-z0-9_-]+)?(?:/public)?(/.*)?$#i', $path, $matches)) {
            $path = $matches[1] ?? '/';
        }

        if (preg_match('#^/public(?:/(.*))?$#i', $path, $matches)) {
            $path = '/' . ($matches[1] ?? '');
        }

        $normalized = '/' . ltrim($path, '/');
        if (strlen($normalized) > 1 && str_ends_with($normalized, '/')) {
            $normalized = rtrim($normalized, '/');
        }

        return $normalized;
    }
}

if (!function_exists('gt_table_columns_btn')) {
    /**
     * Render the reusable "Manage Columns" button and table column configuration JSON.
     *
     * @param array<int, array<string, mixed>> $dynamicColumns Optional dynamic column definitions
     * @param array<string, mixed> $options Optional keys: button_class, context, compact
     */
    function gt_table_columns_btn(string $tableId, array $dynamicColumns = [], array $options = []): string
    {
        return \App\Services\TableColumnService::button($tableId, $dynamicColumns, $options);
    }
}

if (!function_exists('gt_dashboard_customize_btn')) {
    /**
     * Render the reusable "Customize Dashboard" action button and authorized widget catalog JSON.
     *
     * @param string $dashboardId 'supervisor_dashboard'|'admin_dashboard'|'student_dashboard'
     * @param array<string, mixed> $context Contextual permission / capability flags
     * @param array<string, mixed> $options Optional keys: button_class, label
     */
    function gt_dashboard_customize_btn(string $dashboardId, array $context = [], array $options = []): string
    {
        return \App\Services\DashboardWidgetService::button($dashboardId, $context, $options);
    }
}

if (!function_exists('gt_dashboard_edit_toolbar')) {
    /**
     * Render the responsive Edit Mode banner and action bar for customizable dashboards.
     */
    function gt_dashboard_edit_toolbar(string $dashboardId, string $portalTitle = 'Dashboard'): string
    {
        return \App\Services\DashboardWidgetService::editToolbar($dashboardId, $portalTitle);
    }
}
