<?php
/**
 * Shared Role-Aware Communication Tabs Partial
 * Expected variables:
 * - $baseUrl (string)
 * - $activeTab (string: 'group_chat', 'supervisor_chat', 'announcements', 'meetings')
 * - $isSolo (bool)
 * - $isLeader (bool)
 * - $unreadCounts (array, optional)
 * - $unreadBroadcasts (int, optional)
 * - $groupMemberCount (int, optional)
 */
$baseUrl = $baseUrl ?? rtrim(\App\Core\Config::get('app.url'), '/');
$activeTab = $activeTab ?? '';
$isSolo = !empty($isSolo);
$isLeader = !empty($isLeader);
$canContactSupervisor = isset($canContactSupervisor) ? !empty($canContactSupervisor) : ($isSolo || $isLeader);

$groupChatUnread = (int)($groupChatUnread ?? ($unreadCounts['group_chat'] ?? 0));
$supChatUnread = (int)($supChatUnread ?? ($unreadCounts['supervisor_messages'] ?? 0));
$unreadBroadcasts = (int)($unreadBroadcasts ?? 0);
$groupMemberCount = (int)($groupMemberCount ?? 0);

$activeClasses = 'btn btn-sm btn-primary rounded-pill px-3 py-1 fw-semibold text-white d-inline-flex align-items-center gap-1 shadow-sm flex-shrink-0 text-nowrap';
$inactiveClasses = 'btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary d-inline-flex align-items-center gap-1 flex-shrink-0 text-nowrap';
?>

<nav class="<?php echo htmlspecialchars($commTabsExtraClass ?? 'mb-3', ENT_QUOTES, 'UTF-8'); ?> gt-comm-tabs-row" aria-label="Communication Channels">
    <a href="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts', ENT_QUOTES, 'UTF-8'); ?>"
       class="<?php echo ($activeTab === 'announcements') ? $activeClasses : $inactiveClasses; ?>"
       title="Supervisor Announcements"<?php echo ($activeTab === 'announcements') ? ' aria-current="page"' : ''; ?>>
        <i class="bi bi-megaphone<?php echo ($activeTab === 'announcements') ? '-fill' : ''; ?>" aria-hidden="true"></i>
        <span>Announcements<?php if ($unreadBroadcasts > 0): ?> (<?php echo $unreadBroadcasts; ?>)<?php endif; ?></span>
    </a>

    <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings', ENT_QUOTES, 'UTF-8'); ?>"
       class="<?php echo ($activeTab === 'meetings') ? $activeClasses : $inactiveClasses; ?>"
       title="FYP Meetings"<?php echo ($activeTab === 'meetings') ? ' aria-current="page"' : ''; ?>>
        <i class="bi bi-camera-video<?php echo ($activeTab === 'meetings') ? '-fill' : ''; ?>" aria-hidden="true"></i>
        <span>Meetings</span>
    </a>

    <?php if ($canContactSupervisor): ?>
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>"
           class="<?php echo ($activeTab === 'supervisor_chat') ? $activeClasses : $inactiveClasses; ?>"
           title="Contact Supervisor"<?php echo ($activeTab === 'supervisor_chat') ? ' aria-current="page"' : ''; ?>>
            <i class="bi bi-chat-left-text<?php echo ($activeTab === 'supervisor_chat') ? '-fill' : ''; ?>" aria-hidden="true"></i>
            <span>Contact Supervisor<?php if ($supChatUnread > 0): ?> (<?php echo $supChatUnread; ?>)<?php endif; ?></span>
        </a>
    <?php endif; ?>

    <?php if (!$isSolo): ?>
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>"
           class="<?php echo ($activeTab === 'group_chat') ? $activeClasses : $inactiveClasses; ?>"
           title="Group Chat"<?php echo ($activeTab === 'group_chat') ? ' aria-current="page"' : ''; ?>>
            <i class="bi bi-chat-dots<?php echo ($activeTab === 'group_chat') ? '-fill' : ''; ?>" aria-hidden="true"></i>
            <span>Group Chat<?php if ($groupMemberCount > 0): ?> (<?php echo $groupMemberCount; ?>)<?php elseif ($groupChatUnread > 0): ?> (<?php echo $groupChatUnread; ?>)<?php endif; ?></span>
        </a>
    <?php endif; ?>
</nav>
