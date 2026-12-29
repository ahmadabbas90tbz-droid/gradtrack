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
$userInitial = strtoupper(substr($user['name'] ?? 'A', 0, 1));
$adminName = htmlspecialchars($user['name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8');
?>
<!-- Admin Mobile Blue GradTrack Header (< 768px Viewports, Zero Hamburger Button) -->
<header class="gt-admin-mobile-header d-flex d-md-none align-items-center justify-content-between">
    <!-- Header Left: GradTrack Logo & Brand Name (Zero Left Gap, No Hamburger) -->
    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-brand d-inline-flex align-items-center text-decoration-none" title="GradTrack Admin Dashboard">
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

        <!-- Compact Circular Admin Avatar Dropdown -->
        <div class="dropdown">
            <button class="gt-mobile-header-avatar-btn dropdown-toggle-no-caret" type="button" id="gtAdminMobileUserDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo $adminName; ?>" aria-label="Admin account menu">
                <span class="gt-mobile-avatar-circle">
                    <?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2 gt-header-dropdown-menu" aria-labelledby="gtAdminMobileUserDropdown" style="min-width: 240px;">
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

