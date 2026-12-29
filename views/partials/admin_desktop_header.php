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

$userInitial = strtoupper(substr($user['name'] ?? 'A', 0, 1));
$adminName = htmlspecialchars($user['name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8');

// Dynamic Page Title Resolution
$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = parse_url($reqUri, PHP_URL_PATH) ?? '';

if ($currentPath === '/admin/dashboard' || $currentPath === '/admin' || $currentPath === '/dashboard') {
    $pageHeading = 'Institutional Administration Dashboard';
} elseif (str_contains($currentPath, '/admin/students/') && !str_contains($currentPath, '/admin/students?')) {
    $pageHeading = 'Student Verification & Profile Details';
} elseif (str_contains($currentPath, '/admin/students')) {
    $pageHeading = 'Students Directory & Academic Rosters';
} elseif (str_contains($currentPath, '/admin/supervisors/') && !str_contains($currentPath, '/admin/supervisors?')) {
    $pageHeading = 'Supervisor Accreditation & Profile';
} elseif (str_contains($currentPath, '/admin/supervisors')) {
    $pageHeading = 'Faculty Supervisors Management';
} elseif (str_contains($currentPath, '/admin/classes')) {
    $pageHeading = 'Institution Academic Classes';
} elseif (str_contains($currentPath, '/admin/enrollments')) {
    $pageHeading = 'Class Enrollment Requests';
} elseif (str_contains($currentPath, '/admin/group-changes')) {
    $pageHeading = 'FYP Group Membership Modifications';
} elseif (str_contains($currentPath, '/admin/password-resets')) {
    $pageHeading = 'Administrative Password Assistance';
} elseif (str_contains($currentPath, '/admin/skills')) {
    $pageHeading = 'Technical Skills & Catalog Oversight';
} elseif (str_contains($currentPath, '/admin/broadcasts/') && !str_contains($currentPath, '/admin/broadcasts?')) {
    $pageHeading = 'Broadcast Delivery & Read Audit';
} elseif (str_contains($currentPath, '/admin/broadcasts')) {
    $pageHeading = 'Institutional Supervisor Broadcasts';
} elseif (str_contains($currentPath, '/admin/analytics')) {
    $pageHeading = 'Institutional Intelligence & Analytics';
} elseif (str_contains($currentPath, '/reports') || str_contains($currentPath, '/admin/reports')) {
    $pageHeading = 'University Reports & Performance Export';
} elseif (str_contains($currentPath, '/admin/audit-logs')) {
    $pageHeading = 'Security & System Audit Logs';
} elseif (str_contains($currentPath, '/admin/settings')) {
    $pageHeading = 'University System Settings';
} elseif (str_contains($currentPath, '/admin/users')) {
    $pageHeading = 'User Management Hub';
} elseif (str_contains($currentPath, '/admin/academics')) {
    $pageHeading = 'Academic Operations Hub';
} elseif (str_contains($currentPath, '/admin/approvals')) {
    $pageHeading = 'Approvals & Verification Hub';
} elseif (!empty($title)) {
    $pageHeading = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
} else {
    $pageHeading = 'Admin Portal';
}
?>

<!-- Desktop & Laptop Topbar (Hidden on Mobile < 768px Viewports) -->
<header class="gt-admin-topbar d-none d-md-flex align-items-center justify-content-between">
    <!-- Left Area: Tablet Sidebar Toggle & Dynamic Page Title -->
    <div class="d-flex align-items-center gap-3">
        <!-- Tablet Sidebar Toggle Button (768px - 991px) -->
        <button type="button" class="gt-mobile-toggle-btn d-lg-none" id="gtAdminSidebarToggle" aria-label="Toggle Navigation Menu">
            <i class="bi bi-list fs-4"></i>
        </button>

        <!-- Dynamic Header Title matching Student & Supervisor Design -->
        <h1 class="h4 fw-bold text-dark mb-0 gt-header-title"><?php echo $pageHeading; ?></h1>
    </div>

    <!-- Right Area: Notifications & Admin Profile Pill Dropdown -->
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

        <!-- Admin Profile Pill Dropdown -->
        <div class="dropdown">
            <button class="gt-topbar-profile-pill dropdown-toggle-no-caret" type="button" id="gtAdminHeaderUserDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo $adminName; ?>" aria-label="Admin profile menu">
                <span class="gt-user-avatar-circle" style="background: #0f172a;">
                    <?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <span class="d-none d-sm-flex flex-column text-start lh-sm me-1">
                    <span class="gt-user-name text-truncate" style="max-width: 160px;"><?php echo $adminName; ?></span>
                    <span class="gt-user-role text-danger fw-semibold">System Administrator</span>
                </span>
                <i class="bi bi-chevron-down gt-user-chevron ms-1"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2 gt-header-dropdown-menu" aria-labelledby="gtAdminHeaderUserDropdown" style="min-width: 250px;">
                <li class="px-3 py-2 border-bottom bg-light rounded-top">
                    <div class="fw-bold text-dark text-truncate" title="<?php echo $adminName; ?>">
                        <?php echo $adminName; ?>
                    </div>
                    <?php if (!empty($user['email'])): ?>
                        <div class="small text-muted text-truncate" title="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-1">
                        <span class="badge bg-danger text-white">System Administrator</span>
                    </div>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3 mt-1" href="<?php echo htmlspecialchars($baseUrl . '/admin/settings', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-gear text-primary fs-6"></i>
                        <span>System Settings</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3" href="<?php echo htmlspecialchars($baseUrl . '/admin/audit-logs', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-journal-text text-secondary fs-6"></i>
                        <span>Audit Logs</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3" href="<?php echo htmlspecialchars($baseUrl . '/change-password', ENT_QUOTES, 'UTF-8'); ?>">
                        <i class="bi bi-shield-lock text-primary fs-6"></i>
                        <span>Change Password</span>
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

