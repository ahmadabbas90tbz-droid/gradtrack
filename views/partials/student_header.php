<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user() ?? [];
$userId = (int)($user['id'] ?? 0);

$unreadNotifs = 0;
if ($userId > 0) {
    try {
        $unreadNotifs = (int)\App\Core\Database::fetchColumn(
            "SELECT COUNT(*) FROM `notifications` WHERE `user_id` = ? AND `read_at` IS NULL",
            [$userId]
        );
    } catch (\Throwable $e) {}
}

$userInitial = strtoupper(substr($user['name'] ?? 'S', 0, 1));
$studentName = htmlspecialchars($user['name'] ?? 'Student', ENT_QUOTES, 'UTF-8');
$websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();

// Dynamic Page Title Resolution
$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = parse_url($reqUri, PHP_URL_PATH) ?? '';

if ($currentPath === '/student/dashboard' || $currentPath === '/student' || $currentPath === '/dashboard') {
    $pageHeading = 'Dashboard Overview';
} elseif (str_contains($currentPath, '/student/proposal')) {
    $pageHeading = 'My Proposal';
} elseif (str_contains($currentPath, '/student/group') && !str_contains($currentPath, '/student/group/chat')) {
    $pageHeading = 'Project Details';
} elseif (str_contains($currentPath, '/student/project')) {
    $pageHeading = 'My FYP Project';
} elseif (str_contains($currentPath, '/student/progress')) {
    $pageHeading = 'Project Progress & Analytics';
} elseif (str_contains($currentPath, '/student/submissions')) {
    $pageHeading = 'Project Submissions';
} elseif (str_contains($currentPath, '/student/profile')) {
    $pageHeading = 'My Profile & Account';
} elseif (str_contains($currentPath, '/student/group/chat')) {
    $pageHeading = 'Group Chat';
} elseif (str_contains($currentPath, '/student/supervisor/messages')) {
    $pageHeading = 'Contact Supervisor';
} elseif (str_contains($currentPath, '/student/chat') || str_contains($currentPath, '/student/messages')) {
    $pageHeading = 'Communication';
} elseif (str_contains($currentPath, '/student/broadcasts') || str_contains($currentPath, '/student/announcements')) {
    $pageHeading = 'Announcements';
} elseif (str_contains($currentPath, '/student/meetings')) {
    $pageHeading = 'Meetings';
} elseif (str_contains($currentPath, '/student/tasks')) {
    $pageHeading = 'Project Tasks & Milestones';
} elseif (str_contains($currentPath, '/student/thesis')) {
    $pageHeading = 'Final Documentation Submissions';
} elseif (str_contains($currentPath, '/notifications')) {
    $pageHeading = 'Notifications';
} elseif (!empty($title)) {
    $pageHeading = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
} else {
    $pageHeading = 'Student Portal';
}
$commActiveTab = '';
if (str_contains($currentPath, '/student/meetings')) {
    $commActiveTab = 'meetings';
} elseif (str_contains($currentPath, '/student/broadcasts') || str_contains($currentPath, '/student/announcements')) {
    $commActiveTab = 'announcements';
} elseif (str_contains($currentPath, '/student/supervisor/messages')) {
    $commActiveTab = 'supervisor_chat';
} elseif (str_contains($currentPath, '/student/group/chat')) {
    $commActiveTab = 'group_chat';
}
$isCommSubPage = ($commActiveTab !== '');

// Determine whether to show Back button in Desktop/Tablet topbar (all pages except Dashboard home)
$normalizedTopPath = '/' . ltrim($currentPath, '/');
$isStudentDashboardHome = in_array($normalizedTopPath, ['/student/dashboard', '/student', '/dashboard', '/'], true)
    || preg_match('#/(?:gradtrack(?:-[a-z0-9_-]+)?/)?(?:public/)?student(?:/dashboard)?/?$#i', $currentPath);
$showHeaderBackBtn = !$isStudentDashboardHome;

$headerBackFallback = $baseUrl . '/student/dashboard';
if ($isCommSubPage) {
    $headerBackFallback = preg_match('#/student/meetings/\d+#', $currentPath)
        ? $baseUrl . '/student/meetings'
        : $baseUrl . '/student/messages';
} elseif (str_contains($currentPath, '/student/reports/inbox')) {
    $headerBackFallback = $baseUrl . '/student/tasks/manage';
} elseif (str_contains($currentPath, '/student/reports/submit')) {
    $headerBackFallback = $baseUrl . '/student/reports';
} elseif (str_contains($currentPath, '/student/tasks/manage')) {
    $headerBackFallback = $baseUrl . '/student/tasks';
} elseif (
    str_contains($currentPath, '/student/tasks')
    || str_contains($currentPath, '/student/reports')
    || str_contains($currentPath, '/student/progress')
    || str_contains($currentPath, '/student/thesis')
    || str_contains($currentPath, '/student/proposal/change')
) {
    $headerBackFallback = $baseUrl . '/student/project';
}
?>
<!-- Desktop Topbar (Hidden on Mobile < 768px & Communication Sub-Pages) -->
<?php if (!$isCommSubPage): ?>
<header class="gt-student-topbar d-none d-md-flex align-items-center justify-content-between">
    <!-- Left Area: Hamburger (for tablet viewports < 992px) & Dynamic Title -->
    <div class="d-flex align-items-center gap-3">
        <!-- Tablet Sidebar Toggle Button -->
        <button type="button" class="gt-mobile-toggle-btn d-lg-none" id="gtMobileSidebarToggle" aria-label="Toggle Navigation Menu">
            <i class="bi bi-list fs-4"></i>
        </button>

        <!-- Desktop Sidebar Expand Button (shown only when sidebar is hidden) -->
        <button type="button"
                class="gt-sidebar-expand-btn d-none"
                id="gtStudentDesktopSidebarExpand"
                title="Show Sidebar"
                aria-label="Show Sidebar">
            <i class="bi bi-layout-sidebar" aria-hidden="true"></i>
        </button>

        <?php if ($showHeaderBackBtn): ?>
            <?php echo smart_back_button($headerBackFallback); ?>
        <?php endif; ?>

        <!-- Dynamic Header Title matching Supervisor & Admin Design -->
        <h1 class="h4 fw-bold text-dark mb-0 gt-header-title"><?php echo $pageHeading; ?></h1>
    </div>

    <!-- Right Area: Communication Tabs (Communication sub-pages) OR Notifications & Profile Pill -->
    <?php if ($isCommSubPage): ?>
        <div class="d-flex align-items-center min-w-0">
            <?php
            $activeTab = $commActiveTab;
            $isSolo = !empty($isSolo);
            $isLeader = !empty($isLeader);
            $canContactSupervisor = ($isSolo || $isLeader);
            $unreadBroadcasts = (int)($studentUnreadBroadcasts ?? $unreadBroadcasts ?? 0);
            $supChatUnread = (int)($studentUnreadSup ?? 0);
            $groupChatUnread = (int)($studentUnreadChat ?? 0);
            $commTabsExtraClass = 'mb-0';
            require dirname(__DIR__) . '/partials/student_communication_tabs.php';
            ?>
        </div>
    <?php else: ?>
    <div class="d-flex align-items-center gap-2 gap-sm-3">
        <!-- Notification Bell Icon in Rounded Container -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" 
           class="gt-topbar-notif-btn" 
           title="Notifications" 
           aria-label="View Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadNotifs > 0): ?>
                <span class="gt-notif-badge-dot"></span>
            <?php endif; ?>
        </a>

        <!-- Student Profile Pill Dropdown matching Admin Design -->
        <div class="dropdown">
            <button class="gt-topbar-profile-pill dropdown-toggle-no-caret" type="button" id="gtStudentHeaderUserDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo $studentName; ?>" aria-label="Student profile menu">
                <span class="gt-user-avatar-circle" style="background: #0f172a;">
                    <?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <span class="d-none d-sm-flex flex-column text-start lh-sm me-1">
                    <span class="gt-user-name text-truncate" style="max-width: 160px;"><?php echo $studentName; ?></span>
                    <span class="gt-user-role text-primary fw-semibold">Student</span>
                </span>
                <i class="bi bi-chevron-down gt-user-chevron ms-1"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2 gt-header-dropdown-menu" aria-labelledby="gtStudentHeaderUserDropdown" style="min-width: 240px;">
                <li class="px-3 py-2 border-bottom bg-light rounded-top">
                    <div class="fw-bold text-dark text-truncate" title="<?php echo $studentName; ?>">
                        <?php echo $studentName; ?>
                    </div>
                    <?php if (!empty($user['email'])): ?>
                        <div class="small text-muted text-truncate" title="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-1">
                        <span class="badge badge-role-student">Student</span>
                    </div>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3 mt-1" href="<?php echo htmlspecialchars($baseUrl . '/student/profile', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-person text-primary fs-6"></i>
                        <span>My Profile</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3" href="<?php echo htmlspecialchars($baseUrl . '/change-password', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-shield-lock text-primary fs-6"></i>
                        <span>Change Password</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3" href="<?php echo htmlspecialchars($baseUrl . '/forgot-password', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-key text-primary fs-6"></i>
                        <span>Forgot Password</span>
                    </a>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <form action="<?php echo htmlspecialchars($baseUrl . '/logout', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="m-0 p-0">
                        <?php echo Csrf::field(); ?>
                        <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2 px-3 text-danger border-0 bg-transparent w-100 text-start">
                            <i class="bi bi-box-arrow-right fs-6"></i>
                            <span>Sign Out</span>
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
    <?php endif; ?>
</header>
<?php endif; ?>

<!-- Mobile Consistent Blue GradTrack Header (< 768px Viewports) -->
<header class="gt-student-mobile-header d-flex d-md-none align-items-center justify-content-between">
    <!-- Header Left: GradTrack Logo & Brand Name (Zero Left Gap, No Hamburger) -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-brand d-inline-flex align-items-center text-decoration-none" title="GradTrack Dashboard">
        <?php if (!empty($websiteLogoUrl)): ?>
            <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="GradTrack Logo" style="height: 32px; width: auto; max-width: 110px; object-fit: contain;">
        <?php else: ?>
            <span class="gt-mobile-brand-icon">G</span>
            <span class="gt-mobile-brand-text">GradTrack</span>
        <?php endif; ?>
    </a>

    <!-- Header Right: Notification Bell Only (Profile is in Bottom Navigation) -->
    <div class="d-flex align-items-center">
        <a href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" 
           class="gt-mobile-header-notif-btn" 
           title="Notifications" 
           aria-label="View Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadNotifs > 0): ?>
                <span class="gt-mobile-notif-dot"></span>
            <?php endif; ?>
        </a>
    </div>
</header>
