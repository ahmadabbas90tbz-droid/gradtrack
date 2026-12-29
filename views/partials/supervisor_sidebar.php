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
$sectionParam = strtolower(trim((string)($_GET['section'] ?? '')));

// Determine active navigation states for individual pages using normalized routes
$isDashboardActive = in_array($currentPath, ['/supervisor/dashboard', '/supervisor', '/dashboard'], true);
$isAcademicHubActive = ($currentPath === '/supervisor/academics');
$isClassesActive = str_starts_with($currentPath, '/supervisor/classes');
$isStudentsActive = str_starts_with($currentPath, '/supervisor/students');
$isAnalyticsActive = str_starts_with($currentPath, '/supervisor/analytics');
$isTasksActive = (str_starts_with($currentPath, '/supervisor/tasks') ||
                  (str_starts_with($currentPath, '/supervisor/groups') && (str_contains($currentPath, '/tasks') || str_contains($currentPath, '/reschedule') || str_contains($currentPath, '/planning'))) ||
                  str_starts_with($currentPath, '/supervisor/solo') ||
                  str_starts_with($currentPath, '/supervisor/group-changes') ||
                  str_starts_with($currentPath, '/supervisor/plans'));
$isProjectsHubActive = ($currentPath === '/supervisor/projects');
$isProposalsActive = str_starts_with($currentPath, '/supervisor/proposals');
$isThesisActive = str_starts_with($currentPath, '/supervisor/thesis-reviews');
$isCommHubActive = ($currentPath === '/supervisor/communication');
$isMessagesActive = str_starts_with($currentPath, '/supervisor/messages');
$isBroadcastsActive = str_starts_with($currentPath, '/supervisor/broadcasts');
$isMeetingsActive = str_starts_with($currentPath, '/supervisor/meetings');
$isCoSupRoute = ($currentPath === '/supervisor/co-supervisors' || str_starts_with($currentPath, '/supervisor/co-supervisors/'));
$isCoSupervisorsActive = ($isCoSupRoute && $sectionParam !== 'permissions');
$isPermissionsActive = ($isCoSupRoute && $sectionParam === 'permissions');

// Safe dynamic badge counts for supervisor oversight
$supUnreadMessages = 0;
$pendingRequestsCount = 0;
$pendingProposalsCount = 0;
$pendingThesisCount = 0;

if ($userId > 0) {
    try {
        $supCounts = \App\Services\ChatService::getUserUnreadCounts($userId, 'supervisor');
        $supUnreadMessages = (int)($supCounts['supervisor_messages'] ?? 0);
    } catch (\Throwable $e) {}

    try {
        $pendingRequestsCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE ce.`status` = 'pending' AND (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId]
        );
    } catch (\Throwable $e) {}

    try {
        $pendingProposalsCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `proposals` p
             JOIN `fyp_groups` g ON p.`group_id` = g.`id`
             JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE p.`status` = 'pending_review' AND (g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId, $userId]
        );
    } catch (\Throwable $e) {}

    try {
        $pendingThesisCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `thesis_submissions` ts
             JOIN `fyp_groups` fg ON fg.`id` = ts.`group_id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE ts.`status` = 'pending_review' AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId, $userId]
        );
    } catch (\Throwable $e) {}
}

$websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
$supervisorRoleSummary = ['label' => 'Supervisor Portal', 'is_co_supervisor_only' => false];
if ($userId > 0) {
    try {
        if (method_exists(\App\Services\ClassService::class, 'getSupervisorRoleSummary')) {
            $supervisorRoleSummary = \App\Services\ClassService::getSupervisorRoleSummary($userId);
        } else {
            $sbPrimaryCnt = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ?", [$userId]);
            $sbCoCnt = (int)Database::fetchColumn(
                "SELECT COUNT(DISTINCT cs.`class_id`) FROM `class_supervisors` cs JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id` WHERE cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active' AND fc.`primary_supervisor_id` != ?",
                [$userId, $userId]
            );
            $sbLabel = ($sbPrimaryCnt > 0 && $sbCoCnt > 0) ? 'Primary & Co-Supervisor' : ($sbPrimaryCnt > 0 ? 'Primary Supervisor' : ($sbCoCnt > 0 ? 'Co-Supervisor' : 'Faculty Supervisor'));
            $supervisorRoleSummary = [
                'primary_count' => $sbPrimaryCnt,
                'co_supervisor_count' => $sbCoCnt,
                'label' => $sbLabel,
                'is_co_supervisor_only' => ($sbPrimaryCnt === 0 && $sbCoCnt > 0),
            ];
        }
    } catch (\Throwable $e) {}
}
$supervisorPortalLabel = $supervisorRoleSummary['label'] ?? 'Supervisor Portal';
$isCoSupervisorOnly = !empty($supervisorRoleSummary['is_co_supervisor_only']);

// Dropdown expansion logic:
// Active group automatically expands when one of its child routes or hub page is open.
// When on Dashboard, dropdowns start collapsed by default.
$isAcademicActive = !$isDashboardActive && ($isAcademicHubActive || $isClassesActive || $isStudentsActive || $isTasksActive || $isAnalyticsActive);
$isProjectReviewsActive = !$isDashboardActive && ($isProjectsHubActive || $isProposalsActive || $isThesisActive);
$isCommunicationActive = !$isDashboardActive && ($isCommHubActive || $isMessagesActive || $isBroadcastsActive || $isMeetingsActive);
$isCoSupervisorActive = !$isDashboardActive && ($isCoSupervisorsActive || $isPermissionsActive);

$academicBadgeTotal = $pendingRequestsCount;
$projectBadgeTotal = $pendingProposalsCount + $pendingThesisCount;
$commBadgeTotal = $supUnreadMessages;
?>
<!-- Sidebar Backdrop for Mobile/Tablet Drawer -->
<div class="gt-sidebar-backdrop" id="gtSidebarBackdrop"></div>

<!-- Desktop & Mobile Supervisor Navigation Sidebar -->
<aside class="gt-supervisor-sidebar" id="gtSupervisorSidebar" aria-label="Supervisor Navigation">
    <!-- Brand / Logo Area -->
    <?php
    $brandHref = $baseUrl . '/supervisor/dashboard';
    $brandTitle = 'GradTrack Supervisor Portal';
    $closeBtnId = 'gtSidebarCloseBtn';
    require __DIR__ . '/sidebar_brand.php';
    ?>

    <!-- Portal Role Pill -->
    <div class="gt-sidebar-portal-tag">
        <span class="gt-portal-pill <?php echo $isCoSupervisorOnly ? 'gt-portal-pill-cosup' : 'gt-portal-pill-supervisor'; ?>">
            <i class="bi bi-person-workspace"></i>
            <span><?php echo htmlspecialchars($supervisorPortalLabel, ENT_QUOTES, 'UTF-8'); ?></span>
        </span>
    </div>

    <!-- Navigation Menu Items (Direct Link + 4 Collapsible Dropdowns) -->
    <div class="gt-sidebar-menu-wrapper">
        <ul class="gt-sidebar-menu list-unstyled mb-0">
            <!-- 1. DASHBOARD — DIRECT LINK -->
            <li class="gt-sidebar-item">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
                   class="gt-sidebar-link <?php echo $isDashboardActive ? 'active' : ''; ?>"
                   id="navSupervisorDashboard">
                    <span class="gt-nav-text">Dashboard</span>
                </a>
            </li>

            <!-- 2. DROPDOWN 1 — ACADEMIC MANAGEMENT -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="academic-management">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isAcademicActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleAcademicManagement" 
                        aria-expanded="<?php echo $isAcademicActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuAcademicManagement">
                    <span class="gt-nav-text">Academic Management</span>
                    <?php if ($academicBadgeTotal > 0): ?>
                        <span class="gt-sidebar-badge bg-warning text-dark me-2" id="sidebarAcademicBadge"><?php echo $academicBadgeTotal > 99 ? '99+' : $academicBadgeTotal; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isAcademicActive ? 'show' : ''; ?>" 
                    id="menuAcademicManagement" 
                    aria-labelledby="toggleAcademicManagement">
                    <!-- My Classes -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isClassesActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">My Classes</span>
                        </a>
                    </li>

                    <!-- Students -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isStudentsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Students</span>
                            <?php if ($pendingRequestsCount > 0): ?>
                                <span class="gt-sidebar-badge bg-warning text-dark ms-auto" id="sidebarStudentsBadge"><?php echo $pendingRequestsCount > 99 ? '99+' : $pendingRequestsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- My Analytics -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/analytics', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isAnalyticsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">My Analytics</span>
                        </a>
                    </li>

                    <!-- Group Progress & Tasks -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isTasksActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Group Progress &amp; Tasks</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 3. DROPDOWN 2 — PROJECT & REVIEWS -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="project-reviews">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isProjectReviewsActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleProjectReviews" 
                        aria-expanded="<?php echo $isProjectReviewsActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuProjectReviews">
                    <span class="gt-nav-text">Project &amp; Reviews</span>
                    <?php if ($projectBadgeTotal > 0): ?>
                        <span class="gt-sidebar-badge bg-danger text-white me-2" id="sidebarProjectReviewsBadge"><?php echo $projectBadgeTotal > 99 ? '99+' : $projectBadgeTotal; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isProjectReviewsActive ? 'show' : ''; ?>" 
                    id="menuProjectReviews" 
                    aria-labelledby="toggleProjectReviews">
                    <!-- Proposals -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isProposalsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Proposals</span>
                            <?php if ($pendingProposalsCount > 0): ?>
                                <span class="gt-sidebar-badge bg-warning text-dark ms-auto" id="sidebarProposalsBadge"><?php echo $pendingProposalsCount > 99 ? '99+' : $pendingProposalsCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Documentation Reviews -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isThesisActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Documentation Reviews</span>
                            <?php if ($pendingThesisCount > 0): ?>
                                <span class="gt-sidebar-badge bg-danger text-white ms-auto" id="sidebarThesisBadge"><?php echo $pendingThesisCount > 99 ? '99+' : $pendingThesisCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 4. DROPDOWN 3 — COMMUNICATION -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="communication">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isCommunicationActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleCommunication" 
                        aria-expanded="<?php echo $isCommunicationActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuCommunication">
                    <span class="gt-nav-text">Communication</span>
                    <?php if ($commBadgeTotal > 0): ?>
                        <span class="gt-sidebar-badge bg-primary text-white me-2" id="sidebarCommBadge"><?php echo $commBadgeTotal > 99 ? '99+' : $commBadgeTotal; ?></span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isCommunicationActive ? 'show' : ''; ?>" 
                    id="menuCommunication" 
                    aria-labelledby="toggleCommunication">
                    <!-- Messages -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isMessagesActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Messages</span>
                            <?php if ($supUnreadMessages > 0): ?>
                                <span class="gt-sidebar-badge bg-primary text-white ms-auto" id="sidebarMessagesBadge"><?php echo $supUnreadMessages > 99 ? '99+' : $supUnreadMessages; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Announcements -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isBroadcastsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Announcements</span>
                        </a>
                    </li>

                    <!-- Meetings -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isMeetingsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Meetings</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 5. DROPDOWN 4 — CO-SUPERVISOR MANAGEMENT -->
            <li class="gt-sidebar-item gt-sidebar-dropdown" data-dropdown="co-supervisor-management">
                <button type="button" 
                        class="gt-sidebar-dropdown-toggle <?php echo $isCoSupervisorActive ? 'expanded active-parent' : ''; ?>" 
                        id="toggleCoSupervisorManagement" 
                        aria-expanded="<?php echo $isCoSupervisorActive ? 'true' : 'false'; ?>" 
                        aria-controls="menuCoSupervisorManagement">
                    <span class="gt-nav-text">Co-Supervisor Management</span>
                    <i class="bi bi-chevron-down gt-dropdown-chevron"></i>
                </button>
                <ul class="gt-sidebar-submenu list-unstyled mb-0 <?php echo $isCoSupervisorActive ? 'show' : ''; ?>" 
                    id="menuCoSupervisorManagement" 
                    aria-labelledby="toggleCoSupervisorManagement">
                    <!-- My Co-Supervisors -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/co-supervisors', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isCoSupervisorsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">My Co-Supervisors</span>
                        </a>
                    </li>

                    <!-- Access Permissions -->
                    <li class="gt-sidebar-subitem">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/co-supervisors?section=permissions#co-supervisor-permissions', ENT_QUOTES, 'UTF-8'); ?>" 
                           class="gt-sidebar-sublink <?php echo $isPermissionsActive ? 'active' : ''; ?>">
                            <span class="gt-subnav-text">Access Permissions</span>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
    </div>

    <!-- Supervisor Sidebar Sign Out -->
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

<!-- Accessible Accordion Interaction Script with Flicker-Free Guard -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    var dropdownToggles = document.querySelectorAll('.gt-supervisor-sidebar .gt-sidebar-dropdown-toggle');
    dropdownToggles.forEach(function (toggle) {
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            var isExpanded = toggle.getAttribute('aria-expanded') === 'true';
            var targetId = toggle.getAttribute('aria-controls');
            var targetMenu = document.getElementById(targetId);

            // Temporarily suppress transient scrollbar calculation during the 260ms transition window
            var menuWrapper = document.querySelector('.gt-supervisor-sidebar .gt-sidebar-menu-wrapper');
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

    // Close mobile drawer on anchor link clicks
    document.querySelectorAll('.gt-supervisor-sidebar a[href*="#"]').forEach(function (anchor) {
        anchor.addEventListener('click', function () {
            if (window.innerWidth < 992) {
                var sidebar = document.getElementById('gtSupervisorSidebar');
                var backdrop = document.getElementById('gtSidebarBackdrop');
                if (sidebar) sidebar.classList.remove('show');
                if (backdrop) backdrop.classList.remove('show');
                document.body.style.overflow = '';
            }
        });
    });
});
</script>

