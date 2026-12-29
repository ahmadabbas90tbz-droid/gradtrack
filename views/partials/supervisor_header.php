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

$websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();

$userInitial = strtoupper(substr($user['name'] ?? 'S', 0, 1));
$supervisorName = htmlspecialchars($user['name'] ?? 'Faculty Supervisor', ENT_QUOTES, 'UTF-8');
$supervisorRoleSummary = ($userId > 0)
    ? \App\Services\ClassService::getSupervisorRoleSummary($userId)
    : ['label' => 'Faculty Supervisor'];
$supervisorRoleLabel = $supervisorRoleSummary['label'] ?? 'Faculty Supervisor';

// Dynamic Page Title Resolution using normalized app path
$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = function_exists('gt_current_path')
    ? gt_current_path()
    : (parse_url($reqUri, PHP_URL_PATH) ?? '/');

if (in_array($currentPath, ['/supervisor/dashboard', '/supervisor', '/dashboard'], true)) {
    $pageHeading = 'Dashboard Overview';
} elseif (str_starts_with($currentPath, '/supervisor/profile')) {
    $pageHeading = 'My Profile & Verification';
} elseif ($currentPath === '/supervisor/academics') {
    $pageHeading = 'Academic Management';
} elseif ($currentPath === '/supervisor/projects') {
    $pageHeading = 'Project & Reviews';
} elseif ($currentPath === '/supervisor/communication') {
    $pageHeading = 'Communication Hub';
} elseif (str_starts_with($currentPath, '/supervisor/co-supervisors')) {
    $pageHeading = 'Co-Supervisor Management';
} elseif (str_contains($currentPath, '/supervisor/classes/create')) {
    $pageHeading = 'Create Academic Class';
} elseif (str_contains($currentPath, '/supervisor/classes/') && str_contains($currentPath, '/edit')) {
    $pageHeading = 'Edit Academic Class';
} elseif (str_contains($currentPath, '/supervisor/classes/')) {
    $pageHeading = 'Class Details & Management';
} elseif (str_contains($currentPath, '/supervisor/classes')) {
    $pageHeading = 'My Academic Classes';
} elseif (str_contains($currentPath, '/supervisor/students/')) {
    $pageHeading = 'Student Profile & Details';
} elseif (str_contains($currentPath, '/supervisor/students')) {
    $pageHeading = 'Students & Enrollment';
} elseif (str_contains($currentPath, '/supervisor/tasks') || (str_contains($currentPath, '/supervisor/groups') && str_contains($currentPath, '/tasks'))) {
    $pageHeading = 'Group Progress & Tasks';
} elseif (str_contains($currentPath, '/supervisor/proposals/change-requests')) {
    $pageHeading = 'Proposal Change Requests';
} elseif (str_contains($currentPath, '/supervisor/proposals/')) {
    $pageHeading = 'Proposal Review & Evaluation';
} elseif (str_contains($currentPath, '/supervisor/proposals')) {
    $pageHeading = 'FYP Proposals';
} elseif (str_contains($currentPath, '/supervisor/thesis-reviews/')) {
    $pageHeading = 'Evaluate Final Documentation';
} elseif (str_contains($currentPath, '/supervisor/thesis-reviews')) {
    $pageHeading = 'Documentation Reviews';
} elseif (str_contains($currentPath, '/supervisor/messages')) {
    $pageHeading = 'Messages & Communication';
} elseif (str_contains($currentPath, '/supervisor/broadcasts/create')) {
    $pageHeading = 'Create Announcement';
} elseif (str_contains($currentPath, '/supervisor/broadcasts/')) {
    $pageHeading = 'Announcement Details';
} elseif (str_contains($currentPath, '/supervisor/broadcasts')) {
    $pageHeading = 'Announcements';
} elseif (str_contains($currentPath, '/supervisor/meetings/create')) {
    $pageHeading = 'Schedule Meeting';
} elseif (str_contains($currentPath, '/supervisor/meetings/') && str_contains($currentPath, '/edit')) {
    $pageHeading = 'Edit / Reschedule Meeting';
} elseif (str_contains($currentPath, '/supervisor/meetings/')) {
    $pageHeading = 'Meeting Details';
} elseif (str_contains($currentPath, '/supervisor/meetings')) {
    $pageHeading = 'Meetings';
} elseif (str_contains($currentPath, '/supervisor/group-changes')) {
    $pageHeading = 'Group Change Requests';
} elseif (str_contains($currentPath, '/supervisor/analytics')) {
    $pageHeading = 'Supervisor Analytics';
} elseif (!empty($title)) {
    $pageHeading = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
} else {
    $pageHeading = 'Supervisor Portal';
}
?>
<!-- Desktop Topbar (Hidden on Mobile < 768px Viewports) -->
<header class="gt-supervisor-topbar d-none d-md-flex align-items-center justify-content-between">
    <!-- Left Area: Hamburger & Dynamic Title -->
    <div class="d-flex align-items-center gap-3">
        <!-- Tablet Sidebar Toggle Button (768px - 991px) -->
        <button type="button" class="gt-mobile-toggle-btn d-lg-none" id="gtMobileSidebarToggle" aria-label="Toggle Navigation Menu">
            <i class="bi bi-list fs-4"></i>
        </button>

        <!-- Dynamic Header Title matching Student Portal styling -->
        <h1 class="h4 fw-bold text-dark mb-0 gt-header-title"><?php echo $pageHeading; ?></h1>
    </div>

    <!-- Right Area: Notifications & Supervisor Profile Dropdown -->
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

        <!-- Supervisor Profile Pill Container matching Admin Design -->
        <div class="dropdown">
            <button class="gt-topbar-profile-pill dropdown-toggle-no-caret" type="button" id="gtSupervisorHeaderUserDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo $supervisorName; ?>" aria-label="Supervisor profile menu">
                <span class="gt-user-avatar-circle" style="background: #0f172a;">
                    <?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <span class="d-none d-sm-flex flex-column text-start lh-sm me-1">
                    <span class="gt-user-name text-truncate" style="max-width: 160px;"><?php echo $supervisorName; ?></span>
                    <span class="gt-user-role text-primary fw-semibold"><?php echo $supervisorRoleLabel; ?></span>
                </span>
                <i class="bi bi-chevron-down gt-user-chevron ms-1"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2 gt-header-dropdown-menu" aria-labelledby="gtSupervisorHeaderUserDropdown" style="min-width: 240px;">
                <li class="px-3 py-2 border-bottom bg-light rounded-top">
                    <div class="fw-bold text-dark text-truncate" title="<?php echo $supervisorName; ?>">
                        <?php echo $supervisorName; ?>
                    </div>
                    <?php if (!empty($user['email'])): ?>
                        <div class="small text-muted text-truncate" title="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-1">
                        <span class="badge badge-role-supervisor"><?php echo htmlspecialchars($supervisorRoleLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3 mt-1" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/profile', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-person-badge text-primary fs-6"></i>
                        <span>My Profile &amp; Verification</span>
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
</header>

<!-- Mobile Consistent Blue GradTrack Header (< 768px Viewports, Zero Hamburger Button) -->
<header class="gt-supervisor-mobile-header d-flex d-md-none align-items-center justify-content-between">
    <!-- Header Left: GradTrack Logo & Brand Name (Zero Left Gap, No Hamburger) -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-brand d-inline-flex align-items-center text-decoration-none" title="GradTrack Supervisor Dashboard">
        <?php if (!empty($websiteLogoUrl)): ?>
            <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="GradTrack Logo" style="height: 32px; width: auto; max-width: 110px; object-fit: contain;">
        <?php else: ?>
            <span class="gt-mobile-brand-icon">G</span>
            <span class="gt-mobile-brand-text">GradTrack</span>
        <?php endif; ?>
    </a>

    <!-- Header Right: Notification Bell & Compact Circular Avatar Dropdown -->
    <div class="d-flex align-items-center gap-2">
        <!-- Notification Bell Icon in Translucent Container -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" 
           class="gt-mobile-header-notif-btn" 
           title="Notifications" 
           aria-label="View Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadNotifs > 0): ?>
                <span class="gt-mobile-notif-dot"></span>
            <?php endif; ?>
        </a>

        <!-- Compact Circular Supervisor Avatar Dropdown -->
        <div class="dropdown">
            <button class="gt-mobile-header-avatar-btn dropdown-toggle-no-caret" type="button" id="gtSupervisorMobileUserDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo $supervisorName; ?>" aria-label="Supervisor profile menu">
                <span class="gt-mobile-avatar-circle">
                    <?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2 gt-header-dropdown-menu" aria-labelledby="gtSupervisorMobileUserDropdown" style="min-width: 240px;">
                <li class="px-3 py-2 border-bottom bg-light rounded-top">
                    <div class="fw-bold text-dark text-truncate" title="<?php echo $supervisorName; ?>">
                        <?php echo $supervisorName; ?>
                    </div>
                    <?php if (!empty($user['email'])): ?>
                        <div class="small text-muted text-truncate" title="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-1">
                        <span class="badge badge-role-supervisor"><?php echo htmlspecialchars($supervisorRoleLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3 mt-1" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/profile', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-person-badge text-primary fs-6"></i>
                        <span>My Profile &amp; Verification</span>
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
</header>

