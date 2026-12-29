<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user();
?>
<nav class="navbar navbar-expand-xl navbar-gt sticky-top">
    <div class="container-fluid px-3 px-xl-4">
        <?php
        $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
        ?>
        <!-- Brand Logo -->
        <a class="navbar-brand navbar-brand-gt me-2 me-xl-3 text-nowrap d-flex align-items-center" id="mainNavbarBrand" href="<?php echo htmlspecialchars($baseUrl . '/', ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($websiteLogoUrl): ?>
                <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" class="brand-logo-img" style="height: 38px; max-height: 38px; width: auto; max-width: 220px; object-fit: contain; display: block;">
            <?php else: ?>
                <span class="brand-icon">G</span>
                <span>GradTrack</span>
            <?php endif; ?>
        </a>

        <!-- Right Side Utility Controls (Accessible on Mobile, Tablet & Desktop) -->
        <div class="d-flex align-items-center gap-2 order-2 order-xl-3 ms-auto ms-xl-0">
            <?php if (Auth::check()): ?>
                <?php
                $unreadNotifs = 0;
                try {
                    $unreadNotifs = (int)\App\Core\Database::fetchColumn(
                        "SELECT COUNT(*) FROM `notifications` WHERE `user_id` = ? AND `read_at` IS NULL",
                        [(int)$user['id']]
                    );
                } catch (\Throwable $e) {}
                ?>
                <!-- Notification Bell -->
                <a class="nav-icon-btn position-relative" href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" title="Notifications" id="navNotificationsLink" aria-label="Notifications">
                    <i class="bi bi-bell fs-5"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="navNotificationsBadge" style="font-size: 0.65rem; <?php echo $unreadNotifs > 0 ? '' : 'display:none;'; ?>">
                        <?php echo $unreadNotifs > 99 ? '99+' : $unreadNotifs; ?>
                    </span>
                </a>

                <!-- Profile Dropdown (Icon Only, No Name Beside Icon) -->
                <div class="dropdown user-dropdown-container">
                    <button class="user-avatar-btn dropdown-toggle-no-caret" type="button" id="userNavDropdown" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false" title="Account Menu" aria-label="User profile menu">
                        <span class="user-avatar-circle">
                            <i class="bi bi-person-fill"></i>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border user-profile-dropdown" aria-labelledby="userNavDropdown" style="min-width: 230px;">
                        <li class="dropdown-header py-2 px-3 bg-light rounded-top">
                            <div class="fw-bold text-dark text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($user['name'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($user['name'] ?? 'User', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <?php if (!empty($user['email'])): ?>
                                <div class="small text-muted text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            <?php endif; ?>
                            <div class="mt-1">
                                <span class="badge badge-role-<?php echo htmlspecialchars($user['role'] ?? 'user', ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars(ucfirst($user['role'] ?? 'User'), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2 px-3" href="<?php echo htmlspecialchars($baseUrl . '/change-password', ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="bi bi-shield-lock text-primary fs-5"></i>
                                <span>Change Password</span>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/logout', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline w-100 m-0 p-0">
                                <?php echo Csrf::field(); ?>
                                <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2 px-3 text-danger border-0 bg-transparent w-100 text-start">
                                    <i class="bi bi-box-arrow-right fs-5"></i>
                                    <span>Sign Out</span>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Hamburger Button (Mobile / Tablet < 1200px) -->
            <button class="navbar-toggler p-2 border-0 shadow-none d-xl-none" type="button" data-bs-toggle="collapse" data-bs-target="#gtNavbarCollapse" aria-controls="gtNavbarCollapse" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
        </div>

        <!-- Collapsible Navigation Links -->
        <div class="collapse navbar-collapse order-3 order-xl-2" id="gtNavbarCollapse">
            <ul class="navbar-nav me-auto mb-2 mb-xl-0 align-items-xl-center">
                <?php if (Auth::check()): ?>
                    <?php if (Auth::isAdmin()): ?>
                        <!-- Admin Navigation -->
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>">Students</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>">Supervisors</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>">Classes</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>">Enrollments</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/reports', ENT_QUOTES, 'UTF-8'); ?>">Reports</a>
                        </li>

                        <?php
                        $pendingResetsCount = 0;
                        $pendingSkillsCount = 0;
                        try {
                            $pendingResetsCount = (int)\App\Core\Database::fetchColumn("SELECT COUNT(*) FROM `admin_password_reset_requests` WHERE `status` = 'pending'");
                        } catch (\Throwable $e) {}
                        try {
                            \App\Services\SkillService::ensureTablesExist();
                            $pendingSkillsCount = (int)\App\Core\Database::fetchColumn("SELECT COUNT(*) FROM `custom_skill_requests` WHERE `status` = 'pending'");
                        } catch (\Throwable $e) {}
                        $totalAdminAlerts = $pendingResetsCount + $pendingSkillsCount;
                        ?>

                        <!-- Admin More Dropdown -->
                        <li class="nav-item dropdown">
                            <a class="nav-link fw-semibold text-nowrap dropdown-toggle d-flex align-items-center" href="#" id="adminMoreDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <span>More</span>
                                <span class="badge rounded-pill bg-warning text-dark ms-1" id="navAdminMoreBadge" style="font-size: 0.65rem; <?php echo $totalAdminAlerts > 0 ? '' : 'display:none;'; ?>"><?php echo $totalAdminAlerts; ?></span>
                            </a>
                            <ul class="dropdown-menu shadow-sm" aria-labelledby="adminMoreDropdown">
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/admin/analytics', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-graph-up text-primary"></i>
                                        <span>Analytics</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/admin/audit-logs', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-journal-text text-secondary"></i>
                                        <span>Audit Logs</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/admin/broadcasts', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-megaphone text-success"></i>
                                        <span>Broadcasts</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center justify-content-between gap-2" href="<?php echo htmlspecialchars($baseUrl . '/admin/skills', ENT_QUOTES, 'UTF-8'); ?>">
                                        <span class="d-flex align-items-center gap-2">
                                            <i class="bi bi-code-slash text-info"></i>
                                            <span>Skills Management</span>
                                        </span>
                                        <span class="badge rounded-pill bg-danger ms-2" style="font-size: 0.68rem; <?php echo $pendingSkillsCount > 0 ? '' : 'display:none;'; ?>"><?php echo $pendingSkillsCount; ?></span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center justify-content-between gap-2" href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>">
                                        <span class="d-flex align-items-center gap-2">
                                            <i class="bi bi-key text-warning"></i>
                                            <span>Reset Requests</span>
                                        </span>
                                        <span class="badge rounded-pill bg-warning text-dark ms-2" id="navPendingResetsBadge" style="font-size: 0.68rem; <?php echo $pendingResetsCount > 0 ? '' : 'display:none;'; ?>"><?php echo $pendingResetsCount; ?></span>
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/admin/settings', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-gear text-dark"></i>
                                        <span>Settings</span>
                                    </a>
                                </li>

                            </ul>
                        </li>

                    <?php elseif (Auth::isSupervisor()): ?>
                        <!-- Supervisor & Co-Supervisor Navigation -->
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/dashboard', ENT_QUOTES, 'UTF-8'); ?>">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>">My Classes</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>">Students</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>">Proposals</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>">Group Progress &amp; Tasks</a>
                        </li>

                        <?php
                        $pendingThesisReviewCount = 0;
                        try {
                            $pendingThesisReviewCount = (int)\App\Core\Database::fetchColumn(
                                "SELECT COUNT(*) FROM `thesis_submissions` ts
                                 JOIN `fyp_groups` fg ON fg.id = ts.group_id
                                 WHERE (fg.supervisor_id = ? OR fg.id IN (
                                     SELECT group_id FROM group_supervisors WHERE supervisor_id = ? AND status = 'active'
                                 )) AND ts.status = 'pending_review'",
                                [(int)$user['id'], (int)$user['id']]
                            );
                        } catch (\Throwable $e) {}
                        ?>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap position-relative" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>">
                                Documentation Reviews
                                <span class="badge rounded-pill bg-warning text-dark ms-1" id="navThesisReviewsBadge" style="font-size: 0.68rem; <?php echo $pendingThesisReviewCount > 0 ? '' : 'display:none;'; ?>"><?php echo $pendingThesisReviewCount; ?></span>
                            </a>
                        </li>

                        <?php
                        $supUnreadCount = 0;
                        try {
                            $supCounts = \App\Services\ChatService::getUserUnreadCounts((int)$user['id'], 'supervisor');
                            $supUnreadCount = (int)($supCounts['supervisor_messages'] ?? 0);
                        } catch (\Throwable $e) {}
                        $supPendingGroupChanges = 0;
                        try {
                            $supPendingGroupChanges = \App\Services\GroupService::getSupervisorPendingGroupChangesCount((int)$user['id']);
                        } catch (\Throwable $e) {}
                        ?>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap position-relative" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>">
                                Messages
                                <span class="badge rounded-pill bg-danger ms-1" id="navSupervisorMessagesBadge" style="font-size: 0.68rem; <?php echo $supUnreadCount > 0 ? '' : 'display:none;'; ?>"><?php echo $supUnreadCount > 99 ? '99+' : $supUnreadCount; ?></span>
                            </a>
                        </li>

                        <!-- Supervisor More Dropdown -->
                        <li class="nav-item dropdown">
                            <a class="nav-link fw-semibold text-nowrap dropdown-toggle position-relative" href="#" id="supervisorMoreDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <span>More</span>
                                <?php if ($supPendingGroupChanges > 0): ?>
                                    <span class="badge rounded-pill bg-danger ms-1" style="font-size: 0.68rem;"><?php echo $supPendingGroupChanges > 99 ? '99+' : $supPendingGroupChanges; ?></span>
                                <?php endif; ?>
                            </a>
                            <ul class="dropdown-menu shadow-sm" aria-labelledby="supervisorMoreDropdown">
                                <li>
                                    <a class="dropdown-item d-flex align-items-center justify-content-between gap-2" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes', ENT_QUOTES, 'UTF-8'); ?>">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="bi bi-people-fill text-primary"></i>
                                            <span>Group Changes</span>
                                        </div>
                                        <?php if ($supPendingGroupChanges > 0): ?>
                                            <span class="badge bg-danger rounded-pill"><?php echo $supPendingGroupChanges; ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-megaphone text-success"></i>
                                        <span>Broadcasts</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/supervisor/analytics', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-graph-up text-info"></i>
                                        <span>Analytics</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/reports', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-file-earmark-bar-graph text-secondary"></i>
                                        <span>Reports</span>
                                    </a>
                                </li>
                            </ul>
                        </li>

                    <?php else: ?>
                        <!-- Student Navigation -->
                        <?php
                        $isStudentLeader = false;
                        $hasActiveGroup = false;
                        $isSoloGroup = false;
                        $leaderGroupId = 0;
                        $studentUnreadChat = 0;
                        $studentUnreadSup = 0;
                        $studentUnreadBroadcasts = 0;
                        try {
                            $stGroup = \App\Services\ChatService::resolveStudentGroup((int)$user['id']);
                            if ($stGroup) {
                                $hasActiveGroup = true;
                                $leaderGroupId = (int)($stGroup['id'] ?? ($stGroup['group_id'] ?? 0));
                                $memberCount = (int)\App\Core\Database::fetchColumn(
                                    "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                                    [$leaderGroupId]
                                );
                                $isSoloGroup = ($memberCount <= 1);
                                $isStudentLeader = !empty($stGroup['is_leader']) || $isSoloGroup;
                                $stCounts = \App\Services\ChatService::getUserUnreadCounts((int)$user['id'], 'student');
                                $studentUnreadChat = $isSoloGroup ? 0 : (int)($stCounts['group_chat'] ?? 0);
                                $studentUnreadSup = (int)($stCounts['supervisor_messages'] ?? 0);
                            }
                            $studentUnreadBroadcasts = \App\Services\BroadcastService::getStudentUnreadBroadcastsCount((int)$user['id']);
                        } catch (\Throwable $e) {}
                        ?>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>">Dashboard</a>
                        </li>

                        <?php if ($hasActiveGroup && !$isSoloGroup): ?>
                            <li class="nav-item">
                                <a class="nav-link fw-semibold text-nowrap position-relative" href="<?php echo htmlspecialchars($baseUrl . '/student/group/chat', ENT_QUOTES, 'UTF-8'); ?>">
                                    Group Chat
                                    <span class="badge rounded-pill bg-danger ms-1" id="navStudentGroupChatBadge" style="font-size: 0.68rem; <?php echo $studentUnreadChat > 0 ? '' : 'display:none;'; ?>"><?php echo $studentUnreadChat > 99 ? '99+' : $studentUnreadChat; ?></span>
                                </a>
                            </li>
                        <?php endif; ?>

                        <?php if ($isStudentLeader): ?>
                            <li class="nav-item">
                                <a class="nav-link fw-semibold text-nowrap position-relative" href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>">
                                    Contact Supervisor
                                    <span class="badge rounded-pill bg-danger ms-1" id="navStudentSupervisorBadge" style="font-size: 0.68rem; <?php echo $studentUnreadSup > 0 ? '' : 'display:none;'; ?>"><?php echo $studentUnreadSup > 99 ? '99+' : $studentUnreadSup; ?></span>
                                </a>
                            </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap position-relative" href="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts', ENT_QUOTES, 'UTF-8'); ?>">
                                Announcements
                                <span class="badge rounded-pill bg-danger ms-1" id="navStudentBroadcastsBadge" style="font-size: 0.68rem; <?php echo $studentUnreadBroadcasts > 0 ? '' : 'display:none;'; ?>"><?php echo $studentUnreadBroadcasts > 99 ? '99+' : $studentUnreadBroadcasts; ?></span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap position-relative" href="<?php echo htmlspecialchars($baseUrl . '/student/meetings', ENT_QUOTES, 'UTF-8'); ?>">
                                Meetings
                            </a>
                        </li>

                        <li class="nav-item">
                            <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>">My Assigned Tasks</a>
                        </li>

                        <?php if ($hasActiveGroup): ?>
                            <li class="nav-item">
                                <a class="nav-link fw-semibold text-nowrap" href="<?php echo htmlspecialchars($baseUrl . '/student/thesis', ENT_QUOTES, 'UTF-8'); ?>">
                                    Final Documentation
                                </a>
                            </li>
                        <?php endif; ?>

                        <?php
                        $navPendingReports = 0;
                        if ($leaderGroupId > 0) {
                            try {
                                $navPendingReports = (int)\App\Core\Database::fetchColumn(
                                    "SELECT COUNT(*) FROM `weekly_progress_reports` WHERE `group_id` = ? AND `status` = 'submitted'",
                                    [$leaderGroupId]
                                );
                            } catch (\Throwable $e) {}
                        }
                        ?>

                        <!-- Student More Dropdown -->
                        <li class="nav-item dropdown">
                            <a class="nav-link fw-semibold text-nowrap dropdown-toggle d-flex align-items-center" href="#" id="studentMoreDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <span>More</span>
                                <?php if ($navPendingReports > 0): ?>
                                    <span class="badge rounded-pill bg-danger ms-1" id="navStudentMoreBadge" style="font-size: 0.65rem;"><?php echo $navPendingReports > 99 ? '99+' : $navPendingReports; ?></span>
                                <?php endif; ?>
                            </a>
                            <ul class="dropdown-menu shadow-sm" aria-labelledby="studentMoreDropdown">
                                <?php if ($isStudentLeader): ?>
                                    <li>
                                        <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-kanban text-primary"></i>
                                            <span>Manage Project Tasks</span>
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item d-flex align-items-center justify-content-between gap-2" href="<?php echo htmlspecialchars($baseUrl . '/student/reports/inbox', ENT_QUOTES, 'UTF-8'); ?>">
                                            <span class="d-flex align-items-center gap-2">
                                                <i class="bi bi-inbox text-danger"></i>
                                                <span>Reports Inbox</span>
                                            </span>
                                            <?php if ($navPendingReports > 0): ?>
                                                <span class="badge rounded-pill bg-danger ms-2" style="font-size: 0.68rem;"><?php echo $navPendingReports > 99 ? '99+' : $navPendingReports; ?></span>
                                            <?php endif; ?>
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider my-1"></li>
                                <?php endif; ?>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-calendar-check text-success"></i>
                                        <span>Weekly Progress</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($baseUrl . '/student/progress', ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-graph-up text-info"></i>
                                        <span>My Analytics</span>
                                    </a>
                                </li>
                            </ul>
                        </li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
