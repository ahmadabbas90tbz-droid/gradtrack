<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Session;

class NavigationService
{
    private const TRAIL_MAX_ENTRIES = 40;

    /**
     * Get the current user's role-specific dashboard URL.
     */
    public static function getRoleDashboardUrl(?string $role = null): string
    {
        $baseUrl = rtrim(Config::get('app.url'), '/');
        $effectiveRole = $role ?? Auth::role();

        return match ($effectiveRole) {
            'admin' => $baseUrl . '/admin/dashboard',
            'supervisor' => $baseUrl . '/supervisor/dashboard',
            'student' => $baseUrl . '/student/dashboard',
            default => $baseUrl . '/dashboard',
        };
    }

    /**
     * Determine if a given candidate URL is a safe internal application path for the given role.
     */
    public static function isSafeInternalUrl(string $url, ?string $expectedRole = null): bool
    {
        $url = trim($url);
        if (
            $url === '' ||
            str_starts_with($url, '//') ||
            str_starts_with($url, '\\\\') ||
            str_contains($url, '@') ||
            preg_match('/[\r\n\0]/', $url)
        ) {
            return false;
        }

        $baseUrl = rtrim(Config::get('app.url'), '/');
        $baseHost = parse_url($baseUrl, PHP_URL_HOST);
        $basePort = parse_url($baseUrl, PHP_URL_PORT);
        $baseScheme = parse_url($baseUrl, PHP_URL_SCHEME);
        $basePath = rtrim((string)(parse_url($baseUrl, PHP_URL_PATH) ?? ''), '/');

        $parsed = parse_url($url);
        if ($parsed === false) {
            return false;
        }

        if (!empty($parsed['scheme'])) {
            $scheme = strtolower($parsed['scheme']);
            if (!in_array($scheme, ['http', 'https'], true) || empty($parsed['host'])) {
                return false;
            }
        }

        // If host is specified, ensure it strictly matches the application base URL and subpath
        if (!empty($parsed['host'])) {
            if (strtolower($parsed['host']) !== strtolower((string)$baseHost)) {
                return false;
            }
            if (!empty($basePort) && !empty($parsed['port']) && (int)$parsed['port'] !== (int)$basePort) {
                return false;
            }
            if (empty($basePort) && !empty($parsed['port'])) {
                $defaultPort = strtolower((string)($parsed['scheme'] ?? $baseScheme ?? 'http')) === 'https' ? 443 : 80;
                if ((int)$parsed['port'] !== $defaultPort) {
                    return false;
                }
            }
            if (!empty($baseScheme) && !empty($parsed['scheme']) && strtolower($parsed['scheme']) !== strtolower((string)$baseScheme)) {
                return false;
            }

            $rawPath = $parsed['path'] ?? '';
            if ($basePath !== '' && $rawPath !== $basePath && !str_starts_with($rawPath, $basePath . '/')) {
                return false;
            }
        }

        $path = $parsed['path'] ?? '';
        if ($path === '' && empty($parsed['host'])) {
            return false;
        }

        $appPath = $path;
        if ($basePath !== '' && ($appPath === $basePath || str_starts_with($appPath, $basePath . '/'))) {
            $appPath = substr($appPath, strlen($basePath));
        }
        $normalizedAppPath = '/' . ltrim($appPath, '/');

        // Deny authentication, destructive, binary/export, or mutation endpoints
        $forbiddenFragments = [
            '/logout',
            '/login',
            '/register',
            '/verify-email',
            '/resend-verification',
            '/forgot-password',
            '/reset-password',
            '/setup-account',
            '/delete',
            '/archive',
            '/unarchive',
            '/restore',
            '/suspend',
            '/reactivate',
            '/transfer-class',
            '/offboard',
            '/remove',
            '/api/',
            '/export/',
            '/download',
            '/preview',
            '/print',
            '/approve',
            '/reject',
            '/toggle',
            '/store',
            '/update',
            '/generate',
            '/assign',
            '/revoke',
            '/invite',
            '/regenerate',
            '/deactivate',
            '/read-all',
            '/mark-complete',
            '/submit-completion',
            '/review-completion',
            '/process-outbox',
            '/retry-email',
            '/cancel-email',
            '/cleanup',
            '/cron/',
            '/branding/logo',
            '/test-email',
            '/bulk-review',
            '/reset-plan',
            '/upload',
            '/messages/send',
        ];

        foreach ($forbiddenFragments as $forbidden) {
            if (str_contains($normalizedAppPath, $forbidden)) {
                return false;
            }
        }

        if (preg_match('#/(permissions|review|rename|rename-request|request-change|deadline|reopen|custom|recommend)$#', $normalizedAppPath)) {
            return false;
        }

        // Validate role prefix access boundaries (match leading route prefix only so e.g. /student/supervisor/messages is allowed for students)
        $role = $expectedRole ?? Auth::role();
        $isAdminPath = $normalizedAppPath === '/admin' || str_starts_with($normalizedAppPath, '/admin/');
        $isSupervisorPath = $normalizedAppPath === '/supervisor' || str_starts_with($normalizedAppPath, '/supervisor/');
        $isStudentPath = $normalizedAppPath === '/student' || str_starts_with($normalizedAppPath, '/student/');

        if ($role === 'student') {
            if ($isAdminPath || $isSupervisorPath) {
                return false;
            }
            if ($isStudentPath && !self::isStudentPathAuthorized($normalizedAppPath, Auth::id())) {
                return false;
            }
        } elseif ($role === 'supervisor') {
            if ($isAdminPath || $isStudentPath) {
                return false;
            }
            if ($isSupervisorPath && !self::isSupervisorPathAuthorized($normalizedAppPath, Auth::id())) {
                return false;
            }
        } elseif ($role === 'admin') {
            if ($isSupervisorPath || $isStudentPath) {
                return false;
            }
            if ($isAdminPath && !self::isAdminPathAuthorized($normalizedAppPath, Auth::id())) {
                return false;
            }
        } elseif ($isAdminPath || $isSupervisorPath || $isStudentPath) {
            return false;
        }

        return true;
    }

    /**
     * Resolve cached student subtype capabilities for navigation authorization and stack scoping.
     *
     * @return array{is_solo: bool, has_group: bool, is_leader: bool, can_manage: bool, scope: string}
     */
    private static function resolveStudentCapabilities(?int $userId): array
    {
        static $cache = [];

        $uid = (int)($userId ?? 0);
        if ($uid <= 0) {
            return [
                'is_solo' => false,
                'has_group' => false,
                'is_leader' => false,
                'can_manage' => false,
                'scope' => 'guest',
            ];
        }

        if (isset($cache[$uid])) {
            return $cache[$uid];
        }

        $group = null;
        $isSolo = false;

        try {
            if (class_exists(\App\Services\ChatService::class)) {
                $group = \App\Services\ChatService::resolveStudentGroup($uid);
            }
            $isSolo = !empty($group['is_solo']) || (
                class_exists(\App\Services\SoloProjectService::class)
                && \App\Services\SoloProjectService::isSoloStudent($uid)
            );
        } catch (\Throwable $e) {
            $group = null;
            $isSolo = false;
        }

        $groupId = (int)($group['id'] ?? $group['group_id'] ?? 0);
        $hasGroup = $group !== null && !$isSolo;
        $isLeader = !$isSolo && !empty($group['is_leader']);
        $canManage = $isSolo || $isLeader;

        if ($isSolo) {
            $scope = 'solo_' . $groupId;
        } elseif ($isLeader) {
            $scope = 'leader_' . $groupId;
        } elseif ($hasGroup) {
            $scope = 'member_' . $groupId;
        } else {
            $scope = 'nogroup';
        }

        $cache[$uid] = [
            'is_solo' => $isSolo,
            'has_group' => $hasGroup,
            'is_leader' => $isLeader,
            'can_manage' => $canManage,
            'scope' => $scope,
        ];

        return $cache[$uid];
    }

    /**
     * Enforce Student role subtype and project-stage rules on candidate Student navigation URLs.
     */
    private static function isStudentPathAuthorized(string $normalizedAppPath, ?int $userId): bool
    {
        static $proposalAllowedCache = [];

        $caps = self::resolveStudentCapabilities($userId);

        if ($normalizedAppPath === '/student/supervisor/messages') {
            return $caps['can_manage'];
        }

        if ($normalizedAppPath === '/student/broadcasts' || $normalizedAppPath === '/student/meetings') {
            return true;
        }

        if (preg_match('#^/student/meetings/(\d+)$#', $normalizedAppPath, $m)) {
            return class_exists(\App\Services\MeetingService::class)
                && (\App\Services\MeetingService::getMeetingDetailForStudent((int)$m[1], (int)($userId ?? 0)) !== null);
        }

        if ($normalizedAppPath === '/student/group/chat') {
            return $caps['has_group'] && !$caps['is_solo'];
        }

        if ($normalizedAppPath === '/student/tasks/manage') {
            return $caps['can_manage'];
        }

        if ($normalizedAppPath === '/student/reports/inbox') {
            return $caps['is_leader'];
        }

        if ($normalizedAppPath === '/student/proposals/change-request') {
            if (!$caps['can_manage']) {
                return false;
            }
            $uid = (int)($userId ?? 0);
            if ($uid <= 0) {
                return false;
            }
            if (!array_key_exists($uid, $proposalAllowedCache)) {
                $allowed = false;
                try {
                    if (class_exists(\App\Services\ProposalService::class)) {
                        $proposalData = \App\Services\ProposalService::getStudentProposalData($uid);
                        $allowed = !empty($proposalData)
                            && (!empty($proposalData['is_leader']) || !empty($proposalData['is_solo']))
                            && !empty($proposalData['proposal'])
                            && (($proposalData['proposal']['status'] ?? '') === 'approved')
                            && empty($proposalData['pending_change_request']);
                    }
                } catch (\Throwable $e) {
                    $allowed = false;
                }
                $proposalAllowedCache[$uid] = $allowed;
            }
            return $proposalAllowedCache[$uid];
        }

        return true;
    }

    /**
     * Enforce Primary Supervisor and Co-Supervisor resource/permission checks on candidate Supervisor URLs.
     */
    private static function isSupervisorPathAuthorized(string $normalizedAppPath, ?int $userId): bool
    {
        static $cache = [];

        $uid = (int)($userId ?? 0);
        if ($uid <= 0) {
            return false;
        }

        $cacheKey = $uid . '|' . $normalizedAppPath;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $allowed = true;

        try {
            if ($normalizedAppPath === '/supervisor/broadcasts/create') {
                $allowed = class_exists(\App\Services\BroadcastService::class)
                    && \App\Services\BroadcastService::isPrimarySupervisor($uid);
            } elseif (preg_match('#^/supervisor/broadcasts/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\BroadcastService::class)
                    && (\App\Services\BroadcastService::getBroadcastDetailForSupervisor((int)$m[1], $uid) !== null);
            } elseif ($normalizedAppPath === '/supervisor/meetings/create') {
                $allowed = class_exists(\App\Services\MeetingService::class)
                    && \App\Services\MeetingService::canScheduleMeetings($uid);
            } elseif (preg_match('#^/supervisor/meetings/(\d+)(?:/edit)?$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\MeetingService::class)
                    && (\App\Services\MeetingService::getMeetingDetailForSupervisor((int)$m[1], $uid) !== null);
            } elseif (preg_match('#^/supervisor/classes/(\d+)(?:/edit|/groups/create)?$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\ClassService::class)
                    && (\App\Services\ClassService::getClassDetail((int)$m[1], $uid) !== null);
            } elseif (preg_match('#^/supervisor/students/(\d+)$#', $normalizedAppPath, $m)) {
                $student = class_exists(\App\Services\SuspensionService::class)
                    ? \App\Services\SuspensionService::getStudentDetailsForSupervisor((int)$m[1], $uid)
                    : null;
                if (!$student) {
                    $allowed = false;
                } else {
                    $classId = (int)($student['class_id'] ?? 0);
                    $isPrimary = ((int)($student['primary_supervisor_id'] ?? 0) === $uid);
                    $allowed = $isPrimary || (
                        class_exists(\App\Services\CoSupervisorPermissionService::class)
                        && \App\Services\CoSupervisorPermissionService::isPermissionGranted($uid, $classId, 'can_view_student_profiles')
                    );
                }
            } elseif (preg_match('#^/supervisor/groups/(\d+)(?:/tasks|/reschedule|/planning)?$#', $normalizedAppPath, $m)) {
                $allowed = (bool)\App\Core\Database::fetchColumn(
                    "SELECT 1
                     FROM `fyp_groups` fg
                     JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                     LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                     WHERE fg.`id` = ?
                       AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                     LIMIT 1",
                    [$uid, (int)$m[1], $uid, $uid]
                );
            } elseif (preg_match('#^/supervisor/solo/(\d+)/tasks$#', $normalizedAppPath, $m)) {
                $allowed = (bool)\App\Core\Database::fetchColumn(
                    "SELECT 1
                     FROM `solo_projects` sp
                     JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                     LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                     WHERE sp.`id` = ?
                       AND (sp.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                     LIMIT 1",
                    [$uid, (int)$m[1], $uid, $uid]
                );
            } elseif (preg_match('#^/supervisor/proposals/change-requests/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\ProposalService::class)
                    && !empty(\App\Services\ProposalService::getChangeRequestDetail($uid, (int)$m[1]));
            } elseif (preg_match('#^/supervisor/proposals/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\ProposalService::class)
                    && !empty(\App\Services\ProposalService::getProposalDetail((int)$m[1], $uid));
            } elseif (preg_match('#^/supervisor/thesis-reviews/(\d+)$#', $normalizedAppPath, $m)) {
                $data = class_exists(\App\Services\ThesisService::class)
                    ? \App\Services\ThesisService::getThesisDetails((int)$m[1], $uid, 'supervisor')
                    : null;
                $allowed = !empty($data) && !empty($data['is_supervisor']);
            } elseif (preg_match('#^/supervisor/messages/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = (bool)\App\Core\Database::fetchColumn(
                    "SELECT 1
                     FROM `fyp_groups` fg
                     JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                     WHERE fg.`id` = ?
                       AND fg.`status` != 'archived'
                       AND COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) = ?
                     LIMIT 1",
                    [(int)$m[1], $uid]
                );
            } elseif (preg_match('#^/supervisor/plans/(\d+)(?:/reschedule)?$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\PlanningService::class)
                    && !empty(\App\Services\PlanningService::getPlanDetails((int)$m[1], $uid));
            }
        } catch (\Throwable $e) {
            $allowed = false;
        }

        $cache[$cacheKey] = $allowed;
        return $allowed;
    }

    /**
     * Enforce Admin resource existence and POST-only action endpoint filtering on candidate Admin URLs.
     */
    private static function isAdminPathAuthorized(string $normalizedAppPath, ?int $userId): bool
    {
        static $cache = [];

        $uid = (int)($userId ?? 0);
        if ($uid <= 0) {
            return false;
        }

        if (preg_match('#^/admin/(supervisors/create|departments(?:/\d+/(?:update|toggle-status|delete))?|skills/add|settings/(?:mail|logo(?:/restore)?|chat-retention(?:/(?:preview|cleanup))?))$#', $normalizedAppPath)) {
            return false;
        }

        if (array_key_exists($normalizedAppPath, $cache)) {
            return $cache[$normalizedAppPath];
        }

        $allowed = true;

        try {
            if (preg_match('#^/admin/students/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = (bool)\App\Core\Database::fetchColumn(
                    "SELECT 1 FROM `users` WHERE `id` = ? AND `role` = 'student' LIMIT 1",
                    [(int)$m[1]]
                );
            } elseif (preg_match('#^/admin/supervisors/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = (bool)\App\Core\Database::fetchColumn(
                    "SELECT 1 FROM `users` WHERE `id` = ? AND `role` = 'supervisor' LIMIT 1",
                    [(int)$m[1]]
                );
            } elseif (preg_match('#^/admin/groups/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = (bool)\App\Core\Database::fetchColumn(
                    "SELECT 1 FROM `fyp_groups` WHERE `id` = ? LIMIT 1",
                    [(int)$m[1]]
                );
            } elseif (preg_match('#^/admin/broadcasts/(\d+)$#', $normalizedAppPath, $m)) {
                $allowed = class_exists(\App\Services\BroadcastService::class)
                    && (\App\Services\BroadcastService::getBroadcastDetailForAdmin((int)$m[1]) !== null);
            }
        } catch (\Throwable $e) {
            $allowed = false;
        }

        $cache[$normalizedAppPath] = $allowed;
        return $allowed;
    }

    /**
     * Resolve the smart back URL using an ordered, role-scoped navigation stack:
     * 1. Explicit safe query parameter (`from` or `return_url`)
     * 2. Ordered per-session navigation stack from safe internal `HTTP_REFERER`
     *    (preserves query filters, unwinds one step at a time, prevents A <-> B loops)
     * 3. Logical authorized parent route fallback passed by the view
     * 4. Authorized role dashboard fallback
     */
    public static function getBackUrl(string $defaultParentUrl, ?string $explicitFrom = null): string
    {
        static $sessionSynced = [];

        $baseUrl = rtrim(Config::get('app.url'), '/');
        $currentUri = $_SERVER['REQUEST_URI'] ?? '';
        $currentPath = self::normalizePath($currentUri);
        $currentFullUrl = self::normalizeUrl($currentUri !== '' ? $currentUri : $baseUrl, $baseUrl);
        $role = Auth::role();
        $userId = (int)(Auth::id() ?? 0);

        // Resolve logical parent URL early as a safe fallback
        $safeParentUrl = null;
        if (!empty($defaultParentUrl) && self::isSafeInternalUrl($defaultParentUrl, $role)) {
            $normalizedParent = self::normalizeUrl($defaultParentUrl, $baseUrl);
            if (self::normalizePath($normalizedParent) !== $currentPath) {
                $safeParentUrl = $normalizedParent;
            }
        }

        // 1. Check explicit parameter or GET 'from' / 'return_url'
        $candidate = $explicitFrom ?? ($_GET['from'] ?? ($_GET['return_url'] ?? null));
        if (!empty($candidate) && is_string($candidate)) {
            $candidate = trim($candidate);
            if (self::isSafeInternalUrl($candidate, $role)) {
                $normalizedCandidate = self::normalizeUrl($candidate, $baseUrl);
                if (self::normalizePath($normalizedCandidate) !== $currentPath) {
                    return $normalizedCandidate;
                }
            }
        }

        // Ensure session storage is active when running in a web request
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            Session::start();
        }
        $sessionActive = session_status() === PHP_SESSION_ACTIVE;

        $scopeSuffix = ($role === 'student')
            ? ('_' . self::resolveStudentCapabilities($userId)['scope'])
            : '';
        $stackKey = '_gt_nav_stack_' . $userId . '_' . (string)($role ?? 'guest') . $scopeSuffix;
        $syncKey = $stackKey . '|' . $currentUri;

        $stack = ($sessionActive && is_array($_SESSION[$stackKey] ?? null))
            ? array_values(array_filter($_SESSION[$stackKey], 'is_string'))
            : [];

        // Synchronize stack once per HTTP request so multiple header/mobile back links stay consistent
        if (!isset($sessionSynced[$syncKey])) {
            $sessionSynced[$syncKey] = true;

            $referer = $_SERVER['HTTP_REFERER'] ?? '';
            $hasSafeReferer = !empty($referer) && is_string($referer) && self::isSafeInternalUrl(trim($referer), $role);

            if ($hasSafeReferer) {
                $normalizedReferer = self::normalizeUrl(trim($referer), $baseUrl);
                $refPath = self::normalizePath($normalizedReferer);

                if ($refPath === $currentPath) {
                    // Reload, POST-redirect-GET, or in-page filter/tab switch: preserve parent below top
                    $count = count($stack);
                    if ($count > 0 && self::normalizePath($stack[$count - 1]) === $currentPath) {
                        $stack[$count - 1] = $currentFullUrl;
                    } else {
                        $stack = $safeParentUrl !== null ? [$safeParentUrl, $currentFullUrl] : [$currentFullUrl];
                    }
                } else {
                    $count = count($stack);
                    $topMatchesRef = $count > 0 && self::normalizePath($stack[$count - 1]) === $refPath;
                    $prevMatchesCurrent = $count >= 2 && self::normalizePath($stack[$count - 2]) === $currentPath;
                    $isChildToParent = $currentPath !== '/' && str_starts_with($refPath, $currentPath . '/');

                    if ($topMatchesRef && $prevMatchesCurrent) {
                        // Returning one step UP via Back (or parent link): pop the child
                        array_pop($stack);
                        $stack[count($stack) - 1] = $currentFullUrl;
                        if (count($stack) < 2 && $safeParentUrl !== null) {
                            $stack = [$safeParentUrl, $currentFullUrl];
                        }
                    } elseif ($isChildToParent && !$topMatchesRef) {
                        // Returning from a deeper URL prefix without prior stack tracking: avoid pushing child as parent
                        $stack = $safeParentUrl !== null ? [$safeParentUrl, $currentFullUrl] : [$currentFullUrl];
                    } else {
                        // Look for an earlier ancestor match in the stack to slice cleanly (no duplicate cycles)
                        $matchedIndex = null;
                        for ($i = $count - 1; $i >= 0; $i--) {
                            if (self::normalizePath($stack[$i]) === $refPath) {
                                $matchedIndex = $i;
                                break;
                            }
                        }

                        if ($matchedIndex !== null) {
                            $stack = array_slice($stack, 0, $matchedIndex + 1);
                            $stack[$matchedIndex] = $normalizedReferer;
                            $stack[] = $currentFullUrl;
                        } else {
                            // Fresh forward chain starting at safe referer (e.g. from root page without a Back button)
                            $stack = [$normalizedReferer, $currentFullUrl];
                        }
                    }
                }
            } else {
                // Direct open / bookmark / email / notification link / external referer: seed logical parent
                $stack = $safeParentUrl !== null ? [$safeParentUrl, $currentFullUrl] : [$currentFullUrl];
            }

            if (count($stack) > self::TRAIL_MAX_ENTRIES) {
                $stack = array_slice($stack, -self::TRAIL_MAX_ENTRIES);
            }

            if ($sessionActive) {
                $_SESSION[$stackKey] = $stack;
            }
        }

        // 2. Walk backward below top of stack for nearest authorized target != currentPath
        for ($idx = count($stack) - 2; $idx >= 0; $idx--) {
            $target = $stack[$idx];
            if (self::isSafeInternalUrl($target, $role) && self::normalizePath($target) !== $currentPath) {
                return self::normalizeUrl($target, $baseUrl);
            }
        }

        // 3. Logical parent route fallback
        if ($safeParentUrl !== null) {
            return $safeParentUrl;
        }

        // 4. Role Dashboard fallback
        return self::getRoleDashboardUrl($role);
    }

    /**
     * Normalize URL path for reliable comparison across full and relative URLs.
     */
    private static function normalizePath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $trimmed = rtrim($path, '/');
        return $trimmed === '' ? '/' : $trimmed;
    }

    /**
     * Normalize URL to be absolute with application baseUrl.
     */
    public static function normalizeUrl(string $url, string $baseUrl): string
    {
        $url = trim($url);
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        if (str_starts_with($url, '/')) {
            // Check if $baseUrl already contains a subpath e.g. /gradtrack-localhost/public
            $basePath = parse_url($baseUrl, PHP_URL_PATH);
            if (!empty($basePath) && $basePath !== '/' && str_starts_with($url, $basePath)) {
                $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?? 'http';
                $host = parse_url($baseUrl, PHP_URL_HOST) ?? 'localhost';
                $port = parse_url($baseUrl, PHP_URL_PORT);
                $hostStr = $host . ($port ? ':' . $port : '');
                return "{$scheme}://{$hostStr}{$url}";
            }
            return $baseUrl . $url;
        }

        return $baseUrl . '/' . $url;
    }
}

