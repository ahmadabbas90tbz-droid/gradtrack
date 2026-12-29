<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$isSolo = !empty($isSolo);
$isLeader = !empty($isLeader);
$canContactSupervisor = !empty($canContactSupervisor);
$unreadCounts = $unreadCounts ?? ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];
$unreadBroadcasts = (int)($unreadBroadcasts ?? 0);

$groupChatUnread = (int)($unreadCounts['group_chat'] ?? 0);
$supChatUnread = (int)($unreadCounts['supervisor_messages'] ?? 0);

// Dynamic role badge from actual project/account state
if ($isSolo) {
    $roleBadgeLabel = 'Solo Member';
} elseif ($isLeader) {
    $roleBadgeLabel = 'Group Leader';
} else {
    $roleBadgeLabel = 'Group Member';
}

// Build role-authorized card list (server-side permission flags already verified by ChatController)
$cards = [
    [
        'id' => 'meetings',
        'title' => 'Meetings',
        'description' => 'Schedules and joining links.',
        'href' => $baseUrl . '/student/meetings',
        'icon' => 'bi-calendar3',
        'tone' => 'blue',
        'action' => 'View meetings',
        'unread' => 0,
        'badge_id' => '',
        'available' => true,
        'unavailable_text' => '',
    ],
    [
        'id' => 'announcements',
        'title' => 'Announcements',
        'description' => 'Updates and notices.',
        'href' => $baseUrl . '/student/broadcasts',
        'icon' => 'bi-megaphone',
        'tone' => 'amber',
        'action' => 'View announcements',
        'unread' => $unreadBroadcasts,
        'badge_id' => 'commCardBroadcastsBadge',
        'available' => true,
        'unavailable_text' => '',
    ],
];

if ($isSolo || $isLeader) {
    $cards[] = [
        'id' => 'supervisor_chat',
        'title' => 'Contact Supervisor',
        'description' => 'Private conversations.',
        'href' => $baseUrl . '/student/supervisor/messages',
        'icon' => 'bi-chat-dots',
        'tone' => 'green',
        'action' => 'Open chat',
        'unread' => $supChatUnread,
        'badge_id' => 'commCardSupBadge',
        'available' => $canContactSupervisor,
        'unavailable_text' => 'Supervisor assignment pending.',
    ];
}

if (!$isSolo) {
    $cards[] = [
        'id' => 'group_chat',
        'title' => 'Group Chat',
        'description' => 'Team project discussions.',
        'href' => $baseUrl . '/student/group/chat',
        'icon' => 'bi-people',
        'tone' => 'indigo',
        'action' => 'Open group chat',
        'unread' => $groupChatUnread,
        'badge_id' => 'commCardGroupBadge',
        'available' => true,
        'unavailable_text' => '',
    ];
}

// Grid layout: 3 cards = 1 balanced row (col-lg-4); 4 cards = 2x2 balanced grid (col-md-6)
$colClass = (count($cards) === 4) ? 'col-12 col-md-6' : 'col-12 col-md-6 col-lg-4';
?>

<section class="gt-comm-hub" aria-labelledby="gtCommHubHeading">
    <!-- Deep Navy Communication Hub Hero Banner -->
    <div class="gt-comm-hero">
        <div class="gt-comm-hero-glow" aria-hidden="true"></div>
        <div class="gt-comm-hero-content">
            <div class="gt-comm-hero-kicker">
                <span class="gt-comm-hero-bar" aria-hidden="true"></span>
                <span>Student Workspace &middot; <?php echo htmlspecialchars($roleBadgeLabel, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <h2 class="gt-comm-hero-title" id="gtCommHubHeading">Communication Hub</h2>
            <p class="gt-comm-hero-subtitle mb-0">
                <?php if ($isSolo || $isLeader): ?>
                    Stay connected with your FYP supervisors.
                <?php else: ?>
                    Stay connected with your FYP group and supervisors.
                <?php endif; ?>
            </p>
        </div>
        <div class="gt-comm-hero-art d-none d-sm-flex" aria-hidden="true">
            <i class="bi bi-chat-dots"></i>
        </div>
    </div>

    <!-- Role-Authorized Navigation Cards -->
    <div class="row g-3 g-md-4 gt-comm-hub-grid">
        <?php foreach ($cards as $card): ?>
            <div class="<?php echo $colClass; ?>">
                <?php if (!empty($card['available'])): ?>
                    <a href="<?php echo htmlspecialchars($card['href'], ENT_QUOTES, 'UTF-8'); ?>"
                       class="gt-comm-hub-card">
                        <div class="gt-comm-hub-card-top">
                            <span class="gt-comm-hub-icon gt-comm-tone-<?php echo htmlspecialchars($card['tone'], ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true">
                                <i class="bi <?php echo htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                            </span>
                            <?php if ((int)$card['unread'] > 0): ?>
                                <span class="badge bg-primary rounded-pill gt-comm-hub-unread"<?php echo $card['badge_id'] !== '' ? ' id="' . htmlspecialchars($card['badge_id'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>
                                    <?php echo (int)$card['unread'] > 99 ? '99+' : (int)$card['unread']; ?> new
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="gt-comm-hub-card-body">
                            <h3 class="gt-comm-hub-card-title"><?php echo htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p class="gt-comm-hub-card-desc mb-0"><?php echo htmlspecialchars($card['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>

                        <div class="gt-comm-hub-card-action">
                            <span class="gt-comm-hub-action-label"><?php echo htmlspecialchars($card['action'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <i class="bi bi-arrow-right gt-comm-hub-arrow" aria-hidden="true"></i>
                        </div>
                    </a>
                <?php else: ?>
                    <div class="gt-comm-hub-card gt-comm-hub-card--disabled" aria-disabled="true">
                        <div class="gt-comm-hub-card-top">
                            <span class="gt-comm-hub-icon gt-comm-tone-<?php echo htmlspecialchars($card['tone'], ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true">
                                <i class="bi <?php echo htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                            </span>
                        </div>

                        <div class="gt-comm-hub-card-body">
                            <h3 class="gt-comm-hub-card-title"><?php echo htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p class="gt-comm-hub-card-desc mb-0"><?php echo htmlspecialchars($card['unavailable_text'], ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>

                        <div class="gt-comm-hub-card-action">
                            <span class="gt-comm-hub-action-label text-muted">Unavailable</span>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
