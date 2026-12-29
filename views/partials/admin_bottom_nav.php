<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user() ?? [];
$userId = (int)($user['id'] ?? 0);

$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = parse_url($reqUri, PHP_URL_PATH) ?? '';

$isHome = ($currentPath === '/admin/dashboard' || $currentPath === '/admin');

$isUsers = (
    str_contains($currentPath, '/admin/users') ||
    str_contains($currentPath, '/admin/students') ||
    str_contains($currentPath, '/admin/supervisors') ||
    str_contains($currentPath, '/admin/password-resets')
);

$isClasses = (
    str_contains($currentPath, '/admin/classes') ||
    str_contains($currentPath, '/admin/academics') ||
    str_contains($currentPath, '/admin/enrollments') ||
    str_contains($currentPath, '/admin/group-changes') ||
    str_contains($currentPath, '/admin/groups')
);

$isApprovals = (
    str_contains($currentPath, '/admin/approvals') ||
    str_contains($currentPath, '/admin/skills')
);

$isSettings = (
    str_contains($currentPath, '/admin/settings') ||
    str_contains($currentPath, '/admin/analytics') ||
    str_contains($currentPath, '/admin/audit-logs') ||
    str_contains($currentPath, '/admin/broadcasts') ||
    str_contains($currentPath, '/admin/reports')
);

// Mutual exclusion enforcement (Home takes precedence on exact dashboard match)
if ($isHome) {
    $isUsers = false;
    $isClasses = false;
    $isApprovals = false;
    $isSettings = false;
} elseif ($isUsers) {
    $isClasses = false;
    $isApprovals = false;
    $isSettings = false;
} elseif ($isClasses) {
    $isApprovals = false;
    $isSettings = false;
} elseif ($isApprovals) {
    $isSettings = false;
}

$pendingUsersBadge = 0;
$pendingClassesBadge = 0;
$pendingApprovalsBadge = 0;

if ($userId > 0) {
    try {
        $pendingUsersBadge = (int)Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'");
    } catch (\Throwable $e) {}

    try {
        $pendingClassesBadge = (int)Database::fetchColumn("SELECT COUNT(*) FROM `class_enrollments` WHERE `status` = 'pending'");
    } catch (\Throwable $e) {}

    try {
        $pSkills = (int)Database::fetchColumn("SELECT COUNT(*) FROM `custom_skill_requests` WHERE `status` = 'pending'");
        $pRecs = (int)Database::fetchColumn("SELECT COUNT(*) FROM `skill_recommendations` WHERE `status` = 'pending'");
        $pendingApprovalsBadge = $pSkills + $pRecs;
    } catch (\Throwable $e) {}
}
?>
<!-- Admin Mobile Five-Tab Bottom Navigation (< 768px Viewports) -->
<nav class="gt-admin-bottom-nav d-md-none" aria-label="Admin Mobile Quick Navigation">
    <!-- 1. HOME -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isHome ? 'active' : ''; ?>">
        <i class="bi <?php echo $isHome ? 'bi-house-door-fill' : 'bi-house-door'; ?>"></i>
        <span>Home</span>
    </a>

    <!-- 2. USERS -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/users', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isUsers ? 'active' : ''; ?>">
        <i class="bi <?php echo $isUsers ? 'bi-people-fill' : 'bi-people'; ?>"></i>
        <span>Users</span>
        <?php if ($pendingUsersBadge > 0): ?>
            <span class="gt-bottom-badge bg-warning text-dark"><?php echo $pendingUsersBadge > 9 ? '9+' : $pendingUsersBadge; ?></span>
        <?php endif; ?>
    </a>

    <!-- 3. CLASSES -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isClasses ? 'active' : ''; ?>">
        <i class="bi <?php echo $isClasses ? 'bi-mortarboard-fill' : 'bi-mortarboard'; ?>"></i>
        <span>Classes</span>
        <?php if ($pendingClassesBadge > 0): ?>
            <span class="gt-bottom-badge bg-primary text-white"><?php echo $pendingClassesBadge > 9 ? '9+' : $pendingClassesBadge; ?></span>
        <?php endif; ?>
    </a>

    <!-- 4. APPROVALS -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/approvals', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isApprovals ? 'active' : ''; ?>">
        <i class="bi <?php echo $isApprovals ? 'bi-clipboard-check-fill' : 'bi-clipboard-check'; ?>"></i>
        <span>Approvals</span>
        <?php if ($pendingApprovalsBadge > 0): ?>
            <span class="gt-bottom-badge bg-danger text-white"><?php echo $pendingApprovalsBadge > 9 ? '9+' : $pendingApprovalsBadge; ?></span>
        <?php endif; ?>
    </a>

    <!-- 5. SETTINGS -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/settings', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isSettings ? 'active' : ''; ?>">
        <i class="bi <?php echo $isSettings ? 'bi-gear-fill' : 'bi-gear'; ?>"></i>
        <span>Settings</span>
    </a>
</nav>

