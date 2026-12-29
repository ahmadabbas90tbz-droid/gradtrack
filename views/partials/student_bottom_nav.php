<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = Auth::user() ?? [];
$userId = (int)($user['id'] ?? 0);

$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = parse_url($reqUri, PHP_URL_PATH) ?? '';

$isHome = ($currentPath === '/student/dashboard' || $currentPath === '/student' || $currentPath === '/dashboard');
$isMessages = (
    str_contains($currentPath, '/student/messages') || 
    str_contains($currentPath, '/student/group/chat') || 
    str_contains($currentPath, '/student/supervisor/messages') || 
    str_contains($currentPath, '/student/broadcasts') ||
    str_contains($currentPath, '/student/meetings')
);
$isProfile = (
    str_contains($currentPath, '/student/profile') || 
    str_contains($currentPath, '/change-password') || 
    str_contains($currentPath, '/student/skills') || 
    str_contains($reqUri, '#student-profile')
);
$isProject = (!$isHome && !$isMessages && !$isProfile && (
    str_contains($currentPath, '/student/project') || 
    str_contains($currentPath, '/student/more') || 
    str_contains($currentPath, '/student/tasks') || 
    str_contains($currentPath, '/student/submissions') || 
    str_contains($currentPath, '/student/reports') || 
    str_contains($currentPath, '/student/thesis') || 
    str_contains($currentPath, '/student/proposal') || 
    str_contains($currentPath, '/student/group') || 
    str_contains($currentPath, '/student/progress') || 
    str_contains($currentPath, '/student/timeline')
));

$unreadChatCount = 0;
if ($userId > 0) {
    try {
        $stCounts = \App\Services\ChatService::getUserUnreadCounts($userId, 'student');
        $unreadChatCount = (int)($stCounts['group_chat'] ?? 0) + (int)($stCounts['supervisor_messages'] ?? 0);
    } catch (\Throwable $e) {}
}
?>
<!-- Mobile Bottom Navigation Bar (4 Tabs: Home | My Project | Messages | Profile) -->
<nav class="gt-student-bottom-nav d-md-none" aria-label="Mobile Bottom Navigation">
    <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isHome ? 'active' : ''; ?>">
        <i class="bi <?php echo $isHome ? 'bi-house-door-fill' : 'bi-house-door'; ?>"></i>
        <span>Home</span>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/student/project', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isProject ? 'active' : ''; ?>">
        <i class="bi <?php echo $isProject ? 'bi-folder-fill' : 'bi-folder'; ?>"></i>
        <span>My Project</span>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isMessages ? 'active' : ''; ?>">
        <i class="bi <?php echo $isMessages ? 'bi-chat-dots-fill' : 'bi-chat-dots'; ?>"></i>
        <span>Messages</span>
        <?php if ($unreadChatCount > 0): ?>
            <span class="gt-bottom-badge"><?php echo $unreadChatCount > 99 ? '99+' : $unreadChatCount; ?></span>
        <?php endif; ?>
    </a>
    <a href="<?php echo htmlspecialchars($baseUrl . '/student/profile', ENT_QUOTES, 'UTF-8'); ?>" 
       class="gt-bottom-nav-item <?php echo $isProfile ? 'active' : ''; ?>">
        <i class="bi <?php echo $isProfile ? 'bi-person-fill' : 'bi-person'; ?>"></i>
        <span>Profile</span>
    </a>
</nav>
