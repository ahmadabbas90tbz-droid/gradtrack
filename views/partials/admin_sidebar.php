<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user() ?? [];
$userId = (int)($user['id'] ?? 0);

$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = function_exists('gt_current_path')
    ? gt_current_path()
    : (parse_url($reqUri, PHP_URL_PATH) ?? '/');

// Determine active navigation states for individual pages
$isDashboardActive = ($currentPath === '/admin/dashboard' || $currentPath === '/admin' || $currentPath === '/dashboard');

// User Management Subpages
$isStudentsActive = ($currentPath === '/admin/students' && !str_contains($reqUri, 'suspended') && !str_contains($reqUri, 'pending_admin_approval')) || (str_contains($currentPath, '/admin/students/') && !str_contains($reqUri, 'suspended'));
$isSupervisorsActive = ($currentPath === '/admin/supervisors' && !str_contains($reqUri, 'suspended') && !str_contains($reqUri, 'pending_admin_approval')) || (str_contains($currentPath, '/admin/supervisors/') && !str_contains($reqUri, 'suspended'));
$isSupervisorApprovalsActive = ($currentPath === '/admin/supervisors' && str_contains($reqUri, 'pending_admin_approval'));
$isSuspendedAccountsActive = (str_contains($reqUri, 'suspended'));
$isPasswordResetsActive = str_contains($currentPath, '/admin/password-resets');

// Academic Management Subpages
$isClassesActive = str_contains($currentPath, '/admin/classes');
$isEnrollmentsActive = str_contains($currentPath, '/admin/enrollments');
$isBroadcastsActive = str_contains($currentPath, '/admin/broadcasts');

// Reports & Analytics Subpages
$isAnalyticsActive = str_contains($currentPath, '/admin/analytics');
$isReportsActive = (str_contains($currentPath, '/reports') || str_contains($currentPath, '/admin/reports'));

// Approvals & Requests Subpages
$isSkillsActive = str_contains($currentPath, '/admin/skills');
$isApprovalsHubActive = str_contains($currentPath, '/admin/approvals');

// System Management Subpages
$isSettingsActive = str_contains($currentPath, '/admin/settings');
$isAuditLogsActive = str_contains($currentPath, '/admin/audit-logs');

// Accordion Parents Auto-Expansion Logic:
// Active group automatically expands when one of its child routes is open.
// When on Dashboard, dropdowns start collapsed by default.
$isUserManagementActive = !$isDashboardActive && ($isStudentsActive || $isSupervisorsActive || $isSupervisorApprovalsActive || $isSuspendedAccountsActive || $isPasswordResetsActive || str_contains($currentPath, '/admin/users'));
$isAcademicManagementActive = !$isDashboardActive && ($isClassesActive || $isEnrollmentsActive || $isBroadcastsActive || str_contains($currentPath, '/admin/academics'));
$isReportsAnalyticsActive = !$isDashboardActive && ($isAnalyticsActive || $isReportsActive);
$isApprovalsRequestsActive = !$isDashboardActive && ($isSkillsActive || $isApprovalsHubActive);
$isSystemManagementActive = !$isDashboardActive && ($isSettingsActive || $isAuditLogsActive);

// Safe dynamic badge counts
$pendingResetsCount = 0;
$pendingEnrollmentsCount = 0;
$pendingSupervisorsCount = 0;
$pendingSkillsCount = 0;
$pendingRecsCount = 0;

if ($userId > 0) {
    try {
        $pendingResetsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'");
    } catch (\Throwable $e) {}

    try {
        $pendingEnrollmentsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `class_enrollments` WHERE `status` = 'pending'");
    } catch (\Throwable $e) {}

    try {
        $pendingSupervisorsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `users` WHERE `role` = 'supervisor' AND `status` = 'pending_admin_approval'");
    } catch (\Throwable $e) {}

    try {
        $pendingSkillsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `custom_skill_requests` WHERE `status` = 'pending'");
        $pendingRecsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `skill_recommendations` WHERE `status` = 'pending'");
    } catch (\Throwable $e) {}
}

$userBadgeTotal = $pendingResetsCount + $pendingSupervisorsCount;
$academicBadgeTotal = $pendingEnrollmentsCount;
$approvalsBadgeTotal = $pendingSkillsCount + $pendingRecsCount + $pendingSupervisorsCount + $pendingEnrollmentsCount + $pendingResetsCount;

$websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
$userInitial = strtoupper(substr($user['name'] ?? 'A', 0, 1));
$adminName = htmlspecialchars($user['name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8');
?>

<!-- Sidebar Backdrop for Tablet Drawer (768px - 991px) -->
<div class="gt-sidebar-backdrop" id="gtAdminSidebarBackdrop"></div>

<!-- Desktop & Laptop Permanent Navy Admin Sidebar -->
<aside class="gt-admin-sidebar" id="gtAdminSidebar" aria-label="Admin Navigation">
    <!-- Brand / Logo Area -->
    <?php
    $brandHref = $baseUrl . '/admin/dashboard';
    $brandTitle = 'GradTrack Admin Dashboard';
    $closeBtnId = 'gtAdminSidebarCloseBtn';
    require __DIR__ . '/sidebar_brand.php';
    ?>

    <!-- Portal Role Badge Tag -->
    <div class="gt-sidebar-portal-tag">
        <span class="gt-portal-pill gt-portal-pill-admin">
            <i class="bi bi-shield-lock"></i>
            <span>Admin Portal</span>
        </span>
    </div>

    <!-- Navigation Menu Items (Direct Link + 5 Collapsible Accordion Groups) -->
    <div class="gt-sidebar-menu-wrapper flex-grow-1">
        <ul class="gt-sidebar-menu list-unstyled mb-0">
            <!-- 1. DASHBOARD — DIRECT LINK -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
                   class="gt-sidebar-link <?php echo $isDashboardActive ? 'active' : ''; ?>"
                   id="navAdminDashboard">
                    <span class="gt-nav-text">Dashboard</span>
                </a>
            </li>

            <!-- 2. ACCORDION 1 — USER MANAGEMENT -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="admin-users">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isUserManagementActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleAdminUsers" 
                        aria-expanded="<?php echo $isUserManagementActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuAdminUsers">
                    <span class="gt-nav-text">User Management</span>
                    <?php if ($userBadgeTotal > 0): ?>
                        <span class="gt-sidebar-badge bg-warning text-dark me-2" id="sidebarUserBadge"><?php echo $userBadgeTotal > 99 ? '99+' : $userBadgeTotal; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isUserManagementActive ? 'show' : ''; ?>" 
                    id="menuAdminUsers" 
                    aria-labelledby="toggleAdminUsers">
                    <!-- Students Directory -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isStudentsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Students Directory</span>
                        </a>
                    </li>

                    <!-- Faculty Supervisors -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isSupervisorsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Faculty Supervisors</span>
                        </a>
                    </li>

                    <!-- Supervisor Approvals -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isSupervisorApprovalsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Supervisor Approvals</span>
                            <?php if ($pendingSupervisorsCount > 0): ?>
                                <span class="gt-sidebar-badge bg-danger text-white ms-auto"><?php echo $pendingSupervisorsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Suspended Accounts -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=suspended', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isSuspendedAccountsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Suspended Accounts</span>
                        </a>
                    </li>

                    <!-- Password Reset Assistance -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isPasswordResetsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Password Resets</span>
                            <?php if ($pendingResetsCount > 0): ?>
                                <span class="gt-sidebar-badge bg-warning text-dark ms-auto"><?php echo $pendingResetsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 3. ACCORDION 2 — ACADEMIC MANAGEMENT -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="admin-academics">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isAcademicManagementActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleAdminAcademics" 
                        aria-expanded="<?php echo $isAcademicManagementActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuAdminAcademics">
                    <span class="gt-nav-text">Academic Management</span>
                    <?php if ($academicBadgeTotal > 0): ?>
                        <span class="gt-sidebar-badge bg-primary text-white me-2" id="sidebarAcademicBadge"><?php echo $academicBadgeTotal > 99 ? '99+' : $academicBadgeTotal; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isAcademicManagementActive ? 'show' : ''; ?>" 
                    id="menuAdminAcademics" 
                    aria-labelledby="toggleAdminAcademics">
                    <!-- Academic Classes -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isClassesActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Academic Classes</span>
                        </a>
                    </li>

                    <!-- Class Enrollments -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isEnrollmentsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Class Enrollments</span>
                            <?php if ($pendingEnrollmentsCount > 0): ?>
                                <span class="gt-sidebar-badge bg-primary text-white ms-auto"><?php echo $pendingEnrollmentsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Institutional Broadcasts -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isBroadcastsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Supervisor Broadcasts</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 4. ACCORDION 3 — REPORTS & ANALYTICS -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="admin-reports">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isReportsAnalyticsActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleAdminReports" 
                        aria-expanded="<?php echo $isReportsAnalyticsActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuAdminReports">
                    <span class="gt-nav-text">Reports &amp; Analytics</span>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isReportsAnalyticsActive ? 'show' : ''; ?>" 
                    id="menuAdminReports" 
                    aria-labelledby="toggleAdminReports">
                    <!-- Full Analytics -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/analytics', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isAnalyticsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Analytics</span>
                        </a>
                    </li>

                    <!-- University Reports -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/reports', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isReportsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Reports</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 5. ACCORDION 4 — APPROVALS & REQUESTS -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="admin-approvals">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isApprovalsRequestsActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleAdminApprovals" 
                        aria-expanded="<?php echo $isApprovalsRequestsActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuAdminApprovals">
                    <span class="gt-nav-text">Approvals &amp; Requests</span>
                    <?php if ($approvalsBadgeTotal > 0): ?>
                        <span class="gt-sidebar-badge bg-danger text-white me-2" id="sidebarApprovalsBadge"><?php echo $approvalsBadgeTotal > 99 ? '99+' : $approvalsBadgeTotal; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isApprovalsRequestsActive ? 'show' : ''; ?>" 
                    id="menuAdminApprovals" 
                    aria-labelledby="toggleAdminApprovals">
                    <!-- Central Approvals Hub -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/approvals', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isApprovalsHubActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Approvals Overview</span>
                        </a>
                    </li>

                    <!-- Skills Management & Student Requests -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/skills', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isSkillsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Skill Requests &amp; Recs</span>
                            <?php if (($pendingSkillsCount + $pendingRecCount) > 0): ?>
                                <span class="gt-sidebar-badge bg-danger text-white ms-auto"><?php echo ($pendingSkillsCount + $pendingRecCount); ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Supervisor Accreditations -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-subnav-text">Faculty Accreditations</span>
                        </a>
                    </li>

                    <!-- Class Enrollments -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments?status=pending', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-subnav-text">Class Admissions</span>
                        </a>
                    </li>

                    <!-- Password Resets -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets?status=pending', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-subnav-text">Password Resets</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 6. ACCORDION 5 — SYSTEM MANAGEMENT -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="admin-system">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isSystemManagementActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleAdminSystem" 
                        aria-expanded="<?php echo $isSystemManagementActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuAdminSystem">
                    <span class="gt-nav-text">System Management</span>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isSystemManagementActive ? 'show' : ''; ?>" 
                    id="menuAdminSystem" 
                    aria-labelledby="toggleAdminSystem">
                    <!-- System Settings -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/settings', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isSettingsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">University Settings</span>
                        </a>
                    </li>

                    <!-- Website Branding -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/settings#website-branding', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-subnav-text">Website Branding</span>
                        </a>
                    </li>

                    <!-- Mail Configuration -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/settings#mail-settings', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-subnav-text">Mail Configuration</span>
                        </a>
                    </li>

                    <!-- Department Management -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/settings#department-management', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink">
                            <span class="gt-subnav-text">Departments</span>
                        </a>
                    </li>

                    <!-- Audit Logs -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/audit-logs', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isAuditLogsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">System Audit Logs</span>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
    </div>

    <!-- Admin Sidebar Sign Out -->
    <div class="gt-sidebar-footer">
        <form action="<?php echo htmlspecialchars($baseUrl . '/logout', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="m-0 p-0">
            <?php echo Csrf::field(); ?>
            <button type="submit" class="gt-sidebar-signout-btn" title="Sign out of your account">
                <i class="bi bi-box-arrow-right gt-nav-icon"></i>
                <span class="gt-nav-text">Sign Out</span>
            </button>
        </form>
    </div>

    <?php require __DIR__ . '/sidebar_wave.php'; ?>
</aside>

<!-- Admin Sidebar Accordion JavaScript Interaction Handler -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.getElementById('gtAdminSidebar');
    var backdrop = document.getElementById('gtAdminSidebarBackdrop');
    var toggleBtn = document.getElementById('gtAdminSidebarToggle');
    var closeBtn = document.getElementById('gtAdminSidebarCloseBtn');

    // Drawer toggle on tablet/small laptop
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            if (backdrop) backdrop.classList.toggle('show');
            document.body.style.overflow = sidebar.classList.contains('show') ? 'hidden' : '';
        });
    }

    if (closeBtn && sidebar) {
        closeBtn.addEventListener('click', function () {
            sidebar.classList.remove('show');
            if (backdrop) backdrop.classList.remove('show');
            document.body.style.overflow = '';
        });
    }

    if (backdrop && sidebar) {
        backdrop.addEventListener('click', function () {
            sidebar.classList.remove('show');
            backdrop.classList.remove('show');
            document.body.style.overflow = '';
        });
    }

    // Accordion Dropdowns Handler
    var dropdownToggles = document.querySelectorAll('.gt-admin-sidebar .gt-sidebar-dropdown-toggle');

    dropdownToggles.forEach(function (toggle) {
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            var targetId = toggle.getAttribute('aria-controls');
            var targetMenu = document.getElementById(targetId);
            var isExpanded = toggle.getAttribute('aria-expanded') === 'true';

            // Suppress transient scrollbar calculation during transition
            var menuWrapper = document.querySelector('.gt-admin-sidebar .gt-sidebar-menu-wrapper');
            if (menuWrapper) {
                menuWrapper.classList.add('is-animating');
                clearTimeout(menuWrapper._animTimer);
                menuWrapper._animTimer = setTimeout(function () {
                    menuWrapper.classList.remove('is-animating');
                }, 260);
            }

            // Accordion behavior: collapse other open dropdowns
            dropdownToggles.forEach(function (otherToggle) {
                if (otherToggle !== toggle) {
                    otherToggle.setAttribute('aria-expanded', 'false');
                    otherToggle.classList.remove('expanded');
                    var otherId = otherToggle.getAttribute('aria-controls');
                    var otherMenu = document.getElementById(otherId);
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

    // Close mobile/tablet drawer on anchor link clicks
    document.querySelectorAll('.gt-admin-sidebar a[href*="#"]').forEach(function (anchor) {
        anchor.addEventListener('click', function () {
            if (window.innerWidth < 992) {
                if (sidebar) sidebar.classList.remove('show');
                if (backdrop) backdrop.classList.remove('show');
                document.body.style.overflow = '';
            }
        });
    });
});
</script>

