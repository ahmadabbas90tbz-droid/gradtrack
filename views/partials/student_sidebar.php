<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user() ?? [];
$userId = (int)($user['id'] ?? 0);

$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$rawPath = parse_url($reqUri, PHP_URL_PATH) ?? '/';
$basePath = rtrim((string)(parse_url($baseUrl, PHP_URL_PATH) ?? ''), '/');

// Normalize request path relative to app base subpath (mirrors App\Core\Request)
$currentPath = $rawPath;
if ($basePath !== '' && (strcasecmp($currentPath, $basePath) === 0 || stripos($currentPath, $basePath . '/') === 0)) {
    $currentPath = substr($currentPath, strlen($basePath));
}
if (preg_match('#^/gradtrack(?:-[a-z0-9_-]+)?(?:/public)?(/.*)?$#i', $currentPath, $m)) {
    $currentPath = $m[1] ?? '/';
}
if (preg_match('#^/public(?:/(.*))?$#i', $currentPath, $m)) {
    $currentPath = '/' . ($m[1] ?? '');
}
$currentPath = '/' . ltrim($currentPath, '/');
if (strlen($currentPath) > 1) {
    $currentPath = rtrim($currentPath, '/');
}

// Mobile drawer route flags (computed on normalized path)
$isDashboardActive = in_array($currentPath, ['/student/dashboard', '/student', '/dashboard'], true);
$isProjectActive = str_starts_with($currentPath, '/student/project') || $currentPath === '/student/more' || str_starts_with($currentPath, '/student/group') && !$isGroupChatActive;
$isGroupChatActive = str_starts_with($currentPath, '/student/group/chat');
$isSupervisorActive = str_starts_with($currentPath, '/student/supervisor/messages');
$isMessagesActive = (str_starts_with($currentPath, '/student/messages') || $isGroupChatActive || $isSupervisorActive);
$isBroadcastsActive = str_starts_with($currentPath, '/student/broadcasts');
$isMyTasksActive = ($currentPath === '/student/tasks');
$isSubmissionsActive = str_starts_with($currentPath, '/student/submissions');
$isManageTasksActive = str_starts_with($currentPath, '/student/tasks/manage');
$isReportsInboxActive = str_starts_with($currentPath, '/student/reports/inbox');
$isWeeklyProgressActive = (str_starts_with($currentPath, '/student/reports') && !$isReportsInboxActive);
$isThesisActive = str_starts_with($currentPath, '/student/thesis');
$isAnalyticsActive = str_starts_with($currentPath, '/student/progress') || $currentPath === '/reports' || str_starts_with($currentPath, '/reports/view');
$isProposalsActive = str_starts_with($currentPath, '/student/proposal');
$isProfileActive = str_starts_with($currentPath, '/student/profile') || str_starts_with($currentPath, '/change-password');
$isMyProjectGroupActive = ($isProjectActive || $isMyTasksActive || $isSubmissionsActive || $isWeeklyProgressActive || $isReportsInboxActive);

// Resolve student group & unread states safely
$isLeader = false;
$hasGroup = false;
$isSolo = false;
$canManage = false;
$groupId = 0;
$studentUnreadChat = 0;
$studentUnreadSup = 0;
$studentUnreadBroadcasts = 0;
$pendingReportsCount = 0;

if ($userId > 0) {
    try {
        $stGroup = \App\Services\ChatService::resolveStudentGroup($userId);
        if ($stGroup) {
            $hasGroup = true;
            $groupId = (int)($stGroup['id'] ?? ($stGroup['group_id'] ?? 0));
            $activeMemberCount = (int)\App\Core\Database::fetchColumn(
                "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $isSolo = !empty($stGroup['is_solo']) || ($activeMemberCount === 1);
            $isLeader = !$isSolo && !empty($stGroup['is_leader']);
            $canManage = ($isLeader || $isSolo);
            $stCounts = \App\Services\ChatService::getUserUnreadCounts($userId, 'student');
            $studentUnreadChat = (int)($stCounts['group_chat'] ?? 0);
            $studentUnreadSup = (int)($stCounts['supervisor_messages'] ?? 0);
        }
        $studentUnreadBroadcasts = \App\Services\BroadcastService::getStudentUnreadBroadcastsCount($userId);
        if ($groupId > 0 && $isLeader) {
            $pendingReportsCount = (int)\App\Core\Database::fetchColumn(
                "SELECT COUNT(*) FROM `weekly_progress_reports` WHERE `group_id` = ? AND `status` = 'submitted'",
                [$groupId]
            );
        }
    } catch (\Throwable $e) {}
}

$websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();

// Centralized explicit route-to-sidebar mapping for Desktop/Laptop navigation.
// Specific routes appear before broader prefixes so sibling items never double-highlight.
$desktopRouteMap = [
    ['exact' => '/student/dashboard', 'parent' => 'dashboard', 'item' => 'dashboard', 'allowed' => true],
    ['exact' => '/student', 'parent' => 'dashboard', 'item' => 'dashboard', 'allowed' => true],
    ['exact' => '/dashboard', 'parent' => 'dashboard', 'item' => 'dashboard', 'allowed' => true],

    // Communication
    ['pattern' => '#^/student/group/chat(?:/|$)#', 'parent' => 'communication', 'item' => 'group-chat', 'allowed' => ($hasGroup && !$isSolo)],
    ['pattern' => '#^/student/broadcasts(?:/|$)#', 'parent' => 'communication', 'item' => 'announcements', 'allowed' => true],
    ['pattern' => '#^/student/meetings(?:/|$)#', 'parent' => 'communication', 'item' => 'meetings', 'allowed' => true],
    ['pattern' => '#^/student/supervisor/messages(?:/|$)#', 'parent' => 'communication', 'item' => 'contact-supervisor', 'allowed' => $canManage],
    ['pattern' => '#^/student/messages(?:/|$)#', 'parent' => 'communication', 'item' => null, 'allowed' => true],

    // Project & Tasks
    ['pattern' => '#^/student/tasks/manage(?:/|$)#', 'parent' => 'project-tasks', 'item' => 'manage-tasks', 'allowed' => $canManage],
    ['pattern' => '#^/student/tasks(?:/(?!manage(?:/|$)).*)?$#', 'parent' => 'project-tasks', 'item' => 'my-tasks', 'allowed' => true],
    ['pattern' => '#^/student/submissions(?:/|$)#', 'parent' => 'project-tasks', 'item' => null, 'allowed' => true],
    ['pattern' => '#^/student/reports/inbox(?:/|$)#', 'parent' => 'reports-analytics', 'item' => 'reports-inbox', 'allowed' => $isLeader],
    ['pattern' => '#^/student/reports(?:/(?!inbox(?:/|$)).*)?$#', 'parent' => 'project-tasks', 'item' => 'weekly-progress', 'allowed' => true],
    ['pattern' => '#^/student/proposals?(?:/|$)#', 'parent' => 'project-tasks', 'item' => 'proposals', 'allowed' => true],
    ['pattern' => '#^/student/(?:project|more|group(?!/chat))(?:/|$)#', 'parent' => 'project-tasks', 'item' => 'my-group', 'allowed' => true],
    ['pattern' => '#^/supervisor/groups/\d+(?:/.*)?$#', 'parent' => 'project-tasks', 'item' => 'my-group', 'allowed' => $hasGroup],

    // Reports & Analytics
    ['pattern' => '#^/student/progress(?:/|$)#', 'parent' => 'reports-analytics', 'item' => 'analytics', 'allowed' => true],
    ['pattern' => '#^/reports(?:/view)?$#', 'parent' => 'reports-analytics', 'item' => 'analytics', 'allowed' => true],
    ['pattern' => '#^/student/thesis(?:/|$)#', 'parent' => 'reports-analytics', 'item' => 'thesis', 'allowed' => true],
];

$activeDesktopParent = null;
$activeDesktopItem = null;
foreach ($desktopRouteMap as $rule) {
    $matched = isset($rule['exact'])
        ? ($currentPath === $rule['exact'])
        : ((bool)preg_match($rule['pattern'], $currentPath));

    if ($matched) {
        $activeDesktopParent = $rule['parent'];
        $activeDesktopItem = !empty($rule['allowed']) ? $rule['item'] : null;
        break;
    }
}

$isCommunicationActive = ($activeDesktopParent === 'communication');
$isProjectTasksActive = ($activeDesktopParent === 'project-tasks');
$isReportsAnalyticsActive = ($activeDesktopParent === 'reports-analytics');

$communicationUnreadTotal = ($hasGroup && !$isSolo ? $studentUnreadChat : 0) + $studentUnreadBroadcasts + ($canManage ? $studentUnreadSup : 0);
?>
<!-- Sidebar Backdrop for Mobile/Tablet Drawer -->
<div class="gt-sidebar-backdrop" id="gtSidebarBackdrop"></div>

<!-- Desktop & Mobile Student Navigation Sidebar -->
<script>
(function(){try{if(window.innerWidth>=992&&window.localStorage&&localStorage.getItem('gt_student_sidebar_collapsed')==='1'){document.body.classList.add('gt-student-sidebar-collapsed');}}catch(e){}})();
</script>
<aside class="gt-student-sidebar" id="gtStudentSidebar" aria-label="Student Navigation">
    <!-- Brand / Logo Area -->
    <?php
    $brandHref = $baseUrl . '/student/dashboard';
    $brandTitle = 'GradTrack Student Dashboard';
    $closeBtnId = 'gtSidebarCloseBtn';
    $desktopCollapseBtnId = 'gtStudentDesktopSidebarCollapse';
    require __DIR__ . '/sidebar_brand.php';
    ?>
<script>
(function(){
    var KEY = 'gt_student_sidebar_collapsed';
    document.addEventListener('click', function(e){
        var collapseBtn = e.target.closest('#gtStudentDesktopSidebarCollapse');
        var expandBtn = e.target.closest('#gtStudentDesktopSidebarExpand');
        if (!collapseBtn && !expandBtn) return;
        var isCollapsed = document.body.classList.toggle('gt-student-sidebar-collapsed');
        if (collapseBtn) isCollapsed = true;
        if (expandBtn) isCollapsed = false;
        document.body.classList.toggle('gt-student-sidebar-collapsed', isCollapsed);
        try { if (window.localStorage) localStorage.setItem(KEY, isCollapsed ? '1' : '0'); } catch(err) {}
    });
})();
</script>

    <!-- Navigation Menu Items: Desktop Fixed Sidebar Menu -->
    <div class="gt-sidebar-menu-wrapper gt-desktop-menu d-none d-lg-block"
         data-server-parent="<?php echo htmlspecialchars((string)($activeDesktopParent ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
        <ul class="gt-sidebar-menu list-unstyled mb-0">
            <!-- 1. DASHBOARD — DIRECT LINK -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
                   class="gt-sidebar-link <?php echo ($activeDesktopParent === 'dashboard') ? 'active' : ''; ?>"
                   id="navStudentDashboard">
                    <span class="gt-nav-text">Dashboard</span>
                </a>
            </li>

            <!-- 2. COMMUNICATION — DIRECT LINK -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>"
                   class="gt-sidebar-link <?php echo $isCommunicationActive ? 'active' : ''; ?>"
                   id="navStudentCommunication">
                    <span class="gt-nav-text">Communication</span>
                    <?php if ($communicationUnreadTotal > 0): ?>
                        <span class="gt-sidebar-badge ms-auto" id="sidebarCommBadge"><?php echo $communicationUnreadTotal > 99 ? '99+' : $communicationUnreadTotal; ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- 3. DROPDOWN 2 — PROJECT & TASKS -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="project-tasks">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isProjectTasksActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleProjectTasks" 
                        aria-expanded="<?php echo $isProjectTasksActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuProjectTasks">
                    <span class="gt-nav-text">Project Management</span>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isProjectTasksActive ? 'show' : ''; ?>" 
                    id="menuProjectTasks" 
                    aria-labelledby="toggleProjectTasks">
                    <!-- My Group (Group students only — hidden for Solo Members) -->
                    <?php if (!$isSolo): ?>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/group', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'my-group') ? 'active' : ''; ?>"
                            id="navStudentMyGroup">
                            <span class="gt-subnav-text">My Group</span>
                        </a>
                    </li>
                    <?php endif; ?>

                    <!-- Tasks: Merged into one "My Tasks" link for Solo Students; separate for Group Leaders -->
                    <?php if ($isSolo): ?>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'manage-tasks' || $activeDesktopItem === 'my-tasks') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">My Tasks</span>
                        </a>
                    </li>
                    <?php else: ?>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'my-tasks') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">My Assigned Tasks</span>
                        </a>
                    </li>
                    <?php if ($canManage): ?>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'manage-tasks') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Manage Project Tasks</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php endif; ?>

                    <!-- Weekly Progress -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'weekly-progress') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Weekly Progress</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 4. DROPDOWN 3 — REPORTS & ANALYTICS -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="reports-analytics">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isReportsAnalyticsActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleReportsAnalytics" 
                        aria-expanded="<?php echo $isReportsAnalyticsActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuReportsAnalytics">
                    <span class="gt-nav-text">Reports &amp; Analytics</span>
                    <?php if ($pendingReportsCount > 0): ?>
                        <span class="gt-sidebar-badge bg-danger text-white me-2" id="sidebarReportsHeaderBadge"><?php echo $pendingReportsCount > 99 ? '99+' : $pendingReportsCount; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isReportsAnalyticsActive ? 'show' : ''; ?>" 
                    id="menuReportsAnalytics" 
                    aria-labelledby="toggleReportsAnalytics">
                    <!-- Reports Inbox (Group Leaders Only) -->
                    <?php if ($isLeader): ?>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/inbox', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'reports-inbox') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Reports Inbox</span>
                            <?php if ($pendingReportsCount > 0): ?>
                                <span class="gt-sidebar-badge bg-danger text-white ms-auto" id="sidebarReportsInboxBadge"><?php echo $pendingReportsCount > 99 ? '99+' : $pendingReportsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <?php endif; ?>

                    <!-- My Analytics -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/progress', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'analytics') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">My Analytics</span>
                        </a>
                    </li>

                    <!-- Final Documentation -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis', ENT_QUOTES, 'UTF-8'); ?>" 
                            class="gt-sidebar-sublink <?php echo ($activeDesktopItem === 'thesis') ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Final Documentation</span>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
    </div>

    <!-- Mobile Drawer Menu (Screen 1 Reference Standard: Dashboard | My Project Dropdown | Messages | Profile | More) -->
    <div class="gt-sidebar-menu-wrapper gt-mobile-drawer-menu d-lg-none">
        <ul class="gt-sidebar-menu list-unstyled mb-0">
            <!-- 1. DASHBOARD -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
                   class="gt-sidebar-link <?php echo $isDashboardActive ? 'active' : ''; ?>">
                    <span class="gt-nav-text">Dashboard</span>
                </a>
            </li>

            <!-- 2. MY PROJECT DROPDOWN (Screen 1 Reference) -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="mob-project">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isMyProjectGroupActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleMobProject" 
                        aria-expanded="<?php echo $isMyProjectGroupActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuMobProject">
                    <span class="gt-nav-text">My Project</span>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isMyProjectGroupActive ? 'show' : ''; ?>" 
                    id="menuMobProject" 
                    aria-labelledby="toggleMobProject">
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/project', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isProjectActive ? 'active' : ''; ?>">
                            <span class="gt-bullet-dot me-2">&bull;</span>
                            <span class="gt-subnav-text">My Project</span>
                        </a>
                    </li>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . ($isSolo ? '/student/tasks/manage' : '/student/tasks'), ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo ($isMyTasksActive || ($isSolo && $isManageTasksActive)) ? 'active' : ''; ?>">
                            <span class="gt-bullet-dot me-2">&bull;</span>
                            <span class="gt-subnav-text"><?php echo $isSolo ? 'My Tasks' : 'Tasks'; ?></span>
                        </a>
                    </li>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/submissions', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isSubmissionsActive ? 'active' : ''; ?>">
                            <span class="gt-bullet-dot me-2">&bull;</span>
                            <span class="gt-subnav-text">Submissions</span>
                        </a>
                    </li>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isWeeklyProgressActive ? 'active' : ''; ?>">
                            <span class="gt-bullet-dot me-2">&bull;</span>
                            <span class="gt-subnav-text">Project Reports &amp; Analytics</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 3. MESSAGES -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>" 
                   class="gt-sidebar-link <?php echo $isMessagesActive ? 'active' : ''; ?>">
                    <span class="gt-nav-text">Messages</span>
                    <?php if ($communicationUnreadTotal > 0): ?>
                        <span class="gt-sidebar-badge ms-auto"><?php echo $communicationUnreadTotal > 99 ? '99+' : $communicationUnreadTotal; ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- 4. PROFILE -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/profile', ENT_QUOTES, 'UTF-8'); ?>" 
                   class="gt-sidebar-link <?php echo $isProfileActive ? 'active' : ''; ?>">
                    <span class="gt-nav-text">Profile</span>
                </a>
            </li>

            <!-- 5. MORE ACADEMIC MODULES -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="mob-more">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo ($isProposalsActive || $isBroadcastsActive || $isThesisActive) ? 'expanded' : ''; ?>" 
                        id="toggleMobMore" 
                        aria-expanded="<?php echo ($isProposalsActive || $isBroadcastsActive || $isThesisActive) ? 'true' : 'false'; ?>" 
                        aria-controls="menuMobMore">
                    <span class="gt-nav-text">More Features</span>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo ($isBroadcastsActive || $isThesisActive) ? 'show' : ''; ?>" 
                    id="menuMobMore" 
                    aria-labelledby="toggleMobMore">
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-bullet-dot me-2">&bull;</span>
                            <span class="gt-subnav-text">Supervisor Announcements</span>
                        </a>
                    </li>
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-bullet-dot me-2">&bull;</span>
                            <span class="gt-subnav-text">Final Documentation</span>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
    </div>

    <!-- Desktop Sidebar Footer -->
    <div class="gt-sidebar-footer d-none d-lg-block">
        <form action="<?php echo htmlspecialchars($baseUrl . '/logout', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="m-0 p-0">
            <?php echo Csrf::field(); ?>
            <button type="submit" class="gt-sidebar-signout-btn" title="Sign out of your account">
                <i class="bi bi-box-arrow-right gt-nav-icon"></i>
                <span class="gt-nav-text">Sign Out</span>
            </button>
        </form>
    </div>

    <!-- Mobile Drawer Footer (Red Outline Sign Out Card matching Screen 1 Reference) -->
    <div class="gt-sidebar-footer d-lg-none p-3">
        <form action="<?php echo htmlspecialchars($baseUrl . '/logout', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="m-0 p-0">
            <?php echo Csrf::field(); ?>
            <button type="submit" class="btn btn-outline-danger w-100 py-2 d-flex align-items-center justify-content-center gap-2 rounded-3 fw-semibold text-danger" style="border-color: #ef4444; background: rgba(239, 68, 68, 0.05);">
                <i class="bi bi-box-arrow-right"></i>
                <span>Sign Out</span>
            </button>
        </form>
    </div>

    <?php require __DIR__ . '/sidebar_wave.php'; ?>
</aside>

<!-- Accessible Accordion Interaction & Hash-Section Sync Script -->
<script>
(function () {
    function syncDashboardHashNav(explicitHash, suppressTransition) {
        var desktopMenu = document.querySelector('#gtStudentSidebar .gt-desktop-menu');
        if (!desktopMenu || desktopMenu.getAttribute('data-server-parent') !== 'dashboard') {
            return;
        }

        var currentHash = typeof explicitHash === 'string' ? explicitHash : window.location.hash;
        var dashboardLink = document.getElementById('navStudentDashboard');
        var projectToggle = document.getElementById('toggleProjectTasks');
        var projectMenu = document.getElementById('menuProjectTasks');
        var hashTargetLink = null;

        desktopMenu.querySelectorAll('.gt-sidebar-sublink[data-hash-target]').forEach(function (link) {
            link.classList.remove('active');
            if (currentHash && link.getAttribute('data-hash-target') === currentHash) {
                hashTargetLink = link;
            }
        });

        if (hashTargetLink) {
            if (dashboardLink) {
                dashboardLink.classList.remove('active');
            }
            desktopMenu.querySelectorAll('.gt-sidebar-dropdown-toggle').forEach(function (otherToggle) {
                if (otherToggle !== projectToggle) {
                    otherToggle.setAttribute('aria-expanded', 'false');
                    otherToggle.classList.remove('expanded', 'active-parent');
                    var otherId = otherToggle.getAttribute('aria-controls');
                    var otherMenu = otherId ? document.getElementById(otherId) : null;
                    if (otherMenu) {
                        otherMenu.classList.remove('show');
                    }
                }
            });
            if (projectToggle) {
                projectToggle.classList.add('expanded', 'active-parent');
                projectToggle.setAttribute('aria-expanded', 'true');
            }
            if (projectMenu) {
                if (suppressTransition) {
                    projectMenu.style.transition = 'none';
                }
                projectMenu.classList.add('show');
                if (suppressTransition) {
                    void projectMenu.offsetHeight;
                    projectMenu.style.transition = '';
                }
            }
            hashTargetLink.classList.add('active');
        } else {
            if (dashboardLink) {
                dashboardLink.classList.add('active');
            }
            if (projectToggle) {
                projectToggle.classList.remove('expanded', 'active-parent');
                projectToggle.setAttribute('aria-expanded', 'false');
            }
            if (projectMenu) {
                projectMenu.classList.remove('show');
            }
        }
    }

    // Run synchronously before first paint when landing directly on /student/dashboard#...
    syncDashboardHashNav(null, true);

    document.addEventListener('DOMContentLoaded', function () {
        window.addEventListener('hashchange', function () {
            syncDashboardHashNav(null, false);
        });

        document.querySelectorAll('#gtStudentSidebar .gt-desktop-menu .gt-sidebar-sublink[data-hash-target]').forEach(function (link) {
            link.addEventListener('click', function () {
                var targetHash = link.getAttribute('data-hash-target');
                if (targetHash) {
                    syncDashboardHashNav(targetHash, false);
                }
            });
        });

        var dropdownToggles = document.querySelectorAll('#gtStudentSidebar .gt-sidebar-dropdown-toggle');
        dropdownToggles.forEach(function (toggle) {
            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                var isExpanded = toggle.getAttribute('aria-expanded') === 'true';
                var targetId = toggle.getAttribute('aria-controls');
                var targetMenu = targetId ? document.getElementById(targetId) : null;

                // Temporarily suppress transient scrollbar calculation during the 260ms transition window
                var menuWrapper = toggle.closest('.gt-sidebar-menu-wrapper');
                if (menuWrapper) {
                    menuWrapper.classList.add('is-animating');
                    clearTimeout(menuWrapper._animTimer);
                    menuWrapper._animTimer = setTimeout(function () {
                        menuWrapper.classList.remove('is-animating');
                    }, 260);
                }

                // Accordion behavior: collapse sibling open dropdowns within the active menu while keeping active-parent
                var siblingToggles = menuWrapper
                    ? menuWrapper.querySelectorAll('.gt-sidebar-dropdown-toggle')
                    : dropdownToggles;
                siblingToggles.forEach(function (otherToggle) {
                    if (otherToggle !== toggle) {
                        otherToggle.setAttribute('aria-expanded', 'false');
                        otherToggle.classList.remove('expanded');
                        var otherId = otherToggle.getAttribute('aria-controls');
                        var otherMenu = otherId ? document.getElementById(otherId) : null;
                        if (otherMenu) {
                            otherMenu.classList.remove('show');
                        }
                    }
                });

                // Toggle target dropdown
                if (isExpanded) {
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.classList.remove('expanded');
                    if (targetMenu) {
                        targetMenu.classList.remove('show');
                    }
                } else {
                    toggle.setAttribute('aria-expanded', 'true');
                    toggle.classList.add('expanded');
                    if (targetMenu) {
                        targetMenu.classList.add('show');
                    }
                }
            });
        });

        // Close mobile drawer on anchor link clicks
        document.querySelectorAll('#gtStudentSidebar a[href*="#"]').forEach(function (anchor) {
            anchor.addEventListener('click', function () {
                if (window.innerWidth < 992) {
                    var sidebar = document.getElementById('gtStudentSidebar');
                    var backdrop = document.getElementById('gtSidebarBackdrop');
                    if (sidebar) sidebar.classList.remove('show');
                    if (backdrop) backdrop.classList.remove('show');
                }
            });
        });
    });
})();
</script>
