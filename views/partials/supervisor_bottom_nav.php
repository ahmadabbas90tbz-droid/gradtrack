<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user() ?? [];
$userId = (int)($user['id'] ?? 0);

$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = function_exists('gt_current_path')
    ? gt_current_path()
    : (parse_url($reqUri, PHP_URL_PATH) ?? '/');

$isHome = in_array($currentPath, ['/supervisor/dashboard', '/supervisor', '/dashboard'], true);
$isAcademics = ($currentPath === '/supervisor/academics' || str_starts_with($currentPath, '/supervisor/classes') || str_starts_with($currentPath, '/supervisor/students'));
$isProjects = ($currentPath === '/supervisor/projects' || str_starts_with($currentPath, '/supervisor/proposals') || str_starts_with($currentPath, '/supervisor/tasks') || str_starts_with($currentPath, '/supervisor/thesis-reviews') || str_starts_with($currentPath, '/supervisor/groups') || str_starts_with($currentPath, '/supervisor/solo') || str_starts_with($currentPath, '/supervisor/group-changes') || str_starts_with($currentPath, '/supervisor/plans'));
$isComm = ($currentPath === '/supervisor/communication' || str_starts_with($currentPath, '/supervisor/messages') || str_starts_with($currentPath, '/supervisor/broadcasts') || str_starts_with($currentPath, '/supervisor/meetings'));
$isCoSup = str_starts_with($currentPath, '/supervisor/co-supervisors');

$unreadMessagesCount = 0;
$pendingAcademicsCount = 0;
$pendingProjectsCount = 0;

if ($userId > 0) {
    try {
        $counts = \App\Services\ChatService::getUserUnreadCounts($userId, 'supervisor');
        $unreadMessagesCount = (int)($counts['supervisor_messages'] ?? 0);
    } catch (\Throwable $e) {}

    try {
        $pendingAcademicsCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `class_enrollments` ce
             JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE ce.`status` = 'pending' AND (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId]
        );
    } catch (\Throwable $e) {}

    try {
        $pCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `proposals` p
             JOIN `fyp_groups` g ON p.`group_id` = g.`id`
             JOIN `fyp_classes` fc ON g.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE p.`status` = 'pending_review' AND (g.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId, $userId]
        );
        $tCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `thesis_submissions` ts
             JOIN `fyp_groups` fg ON fg.`id` = ts.`group_id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE ts.`status` = 'pending_review' AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
            [$userId, $userId, $userId]
        );
        $pendingProjectsCount = $pCount + $tCount;
    } catch (\Throwable $e) {}
}
?>
<!-- Mobile Bottom Navigation Bar for Supervisors (Screens < 768px, 5-Tab Layout) -->
<nav class="gt-supervisor-bottom-nav d-md-none" aria-label="Supervisor Mobile Quick Navigation">
    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isHome ? 'active' : ''; ?>">
        <i class="bi bi-house-door-fill"></i>
        <span>Home</span>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/academics', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isAcademics ? 'active' : ''; ?>">
        <i class="bi bi-mortarboard-fill"></i>
        <span>Academics</span>
        <?php if ($pendingAcademicsCount > 0): ?>
            <span class="gt-bottom-badge bg-warning text-dark"><?php echo $pendingAcademicsCount > 9 ? '9+' : $pendingAcademicsCount; ?></span>
        <?php endif; ?>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/projects', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isProjects ? 'active' : ''; ?>">
        <i class="bi bi-file-earmark-check-fill"></i>
        <span>Projects</span>
        <?php if ($pendingProjectsCount > 0): ?>
            <span class="gt-bottom-badge bg-danger text-white"><?php echo $pendingProjectsCount > 9 ? '9+' : $pendingProjectsCount; ?></span>
        <?php endif; ?>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/communication', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isComm ? 'active' : ''; ?>">
        <i class="bi bi-chat-dots-fill"></i>
        <span>Comm.</span>
        <?php if ($unreadMessagesCount > 0): ?>
            <span class="gt-bottom-badge bg-primary text-white"><?php echo $unreadMessagesCount > 9 ? '9+' : $unreadMessagesCount; ?></span>
        <?php endif; ?>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/co-supervisors', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isCoSup ? 'active' : ''; ?>">
        <i class="bi bi-person-badge-fill"></i>
        <span>Co-Sup.</span>
    </a>
</nav>
