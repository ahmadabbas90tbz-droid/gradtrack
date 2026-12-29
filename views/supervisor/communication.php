<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$unread = (int)($unreadMessagesCount ?? 0);
$totalConversations = count($conversations ?? []);
$totalBroadcasts = count($broadcasts ?? []);
$totalClasses = count($classes ?? []);
?>

<!-- Header Navigation & Title -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/supervisor/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">Communication Hub</h1>
            <p class="text-secondary small mb-0">Direct chat channels with Group Leaders/Solo Students and class broadcast announcements.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-calendar-plus-fill me-1"></i> Schedule Meeting
            </a>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-megaphone-fill me-1"></i> New Broadcast
            </a>
        </div>
    </div>
</div>

<!-- 1. Communication Summary KPI Cards (2-Column Grid on Mobile) -->
<div class="row g-2 g-md-3 mb-4">
    <!-- Card 1: Unread Messages -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Unread Messages</span>
                    <span class="gt-stat-icon gt-stat-icon-blue">
                        <i class="bi bi-chat-dots-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $unread > 0 ? 'text-primary' : ''; ?>"><?php echo number_format($unread); ?></div>
                <div class="gt-stat-meta <?php echo $unread > 0 ? 'text-primary fw-semibold' : 'text-secondary'; ?> text-truncate">
                    <?php echo $unread > 0 ? 'New Messages &rarr;' : 'All Read &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Active Conversations -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Conversations</span>
                    <span class="gt-stat-icon gt-stat-icon-teal">
                        <i class="bi bi-people-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalConversations); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Assigned Groups &rarr;</div>
            </div>
        </a>
    </div>

    <!-- Card 3: Announcements -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Broadcasts</span>
                    <span class="gt-stat-icon gt-stat-icon-indigo">
                        <i class="bi bi-megaphone-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalBroadcasts); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Dispatched Notices &rarr;</div>
            </div>
        </a>
    </div>

    <!-- Card 4: Covered Classes -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Classes</span>
                    <span class="gt-stat-icon gt-stat-icon-amber">
                        <i class="bi bi-collection-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalClasses); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Class Audiences &rarr;</div>
            </div>
        </a>
    </div>
</div>

<!-- 2. Communication Modules Grid -->
<div class="mb-4">
    <h5 class="fw-bold text-dark mb-3">Communication Channels</h5>
    <div class="row g-2 g-md-3">
        <!-- Direct Messages -->
        <div class="col-12 col-md-4">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-blue">
                    <i class="bi bi-chat-dots-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Direct Messages</div>
                    <div class="gt-qa-desc text-truncate">1-on-1 chat channels with Group Leaders &amp; Solo Students</div>
                </div>
                <?php if ($unread > 0): ?>
                    <span class="badge bg-primary text-white me-1"><?php echo $unread; ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- Broadcast Announcements -->
        <div class="col-12 col-md-4">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-indigo">
                    <i class="bi bi-megaphone-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Announcements &amp; Broadcasts</div>
                    <div class="gt-qa-desc text-truncate">Publish notices to Leaders, Members &amp; Solo Students</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- FYP Meetings -->
        <div class="col-12 col-md-4">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-teal">
                    <i class="bi bi-camera-video-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">FYP Meetings</div>
                    <div class="gt-qa-desc text-truncate">Schedule Zoom / Meet / Physical sessions &amp; history</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>
    </div>
</div>

<!-- 3. Active Chat Conversations Preview -->
<div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0">Active Conversations</h5>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="small text-primary fw-semibold text-decoration-none">
            View All Messages &rarr;
        </a>
    </div>

    <?php if (empty($conversations)): ?>
        <div class="card border-0 shadow-sm rounded-3 p-4 text-center bg-white">
            <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3 mx-auto" style="width: 56px; height: 56px;">
                <i class="bi bi-chat-square-text fs-3"></i>
            </div>
            <h6 class="fw-bold text-dark mb-1">No Active Conversations</h6>
            <p class="text-secondary small mb-0">Direct message threads with assigned Group Leaders will appear here.</p>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white">
            <div class="list-group list-group-flush">
                <?php foreach (array_slice($conversations, 0, 5) as $c): ?>
                    <?php
                        $convGroupId = (int)$c['group_id'];
                        $convUrl = $baseUrl . '/supervisor/messages/' . $convGroupId;
                        $cUnread = (int)$c['unread_count'];
                        $isSolo = !empty($c['is_solo']);
                        $initial = strtoupper(substr($c['leader_name'] ?? 'S', 0, 1));
                    ?>
                    <a href="<?php echo htmlspecialchars($convUrl, ENT_QUOTES, 'UTF-8'); ?>" class="list-group-item list-group-item-action p-3 d-flex align-items-center justify-content-between text-decoration-none">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <div class="d-inline-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-circle fw-bold flex-shrink-0" style="width: 42px; height: 42px; font-size: 1rem;">
                                <?php echo htmlspecialchars($initial, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div class="min-w-0">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fw-bold text-dark text-truncate"><?php echo htmlspecialchars(!empty($c['project_title']) ? $c['project_title'] : ($c['group_code'] ?? 'FYP Group'), ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="badge bg-light text-secondary border font-monospace small"><?php echo htmlspecialchars($c['group_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <div class="small text-secondary text-truncate">
                                    <?php echo $isSolo ? 'Solo Student' : 'Leader'; ?>: <?php echo htmlspecialchars($c['leader_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                            <?php if ($cUnread > 0): ?>
                                <span class="badge bg-primary text-white rounded-pill px-2"><?php echo $cUnread; ?></span>
                            <?php endif; ?>
                            <i class="bi bi-chevron-right text-muted small"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- 4. Recent Broadcast Announcements -->
<div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0">Recent Announcements</h5>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="small text-primary fw-semibold text-decoration-none">
            View All Broadcasts &rarr;
        </a>
    </div>

    <?php if (empty($broadcasts)): ?>
        <div class="card border-0 shadow-sm rounded-3 p-4 text-center bg-white">
            <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3 mx-auto" style="width: 56px; height: 56px;">
                <i class="bi bi-megaphone fs-3"></i>
            </div>
            <h6 class="fw-bold text-dark mb-1">No Announcements Published Yet</h6>
            <p class="text-secondary small mb-3">You haven't dispatched any broadcast announcements to your classes yet.</p>
            <div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-megaphone-fill me-1"></i> Create First Announcement
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white">
            <div class="list-group list-group-flush">
                <?php foreach (array_slice($broadcasts, 0, 5) as $b): ?>
                    <?php
                        $bId = (int)$b['id'];
                        $bUrl = $baseUrl . '/supervisor/broadcasts/' . $bId;
                        $timeAgo = date('M d, Y', strtotime($b['created_at']));
                    ?>
                    <a href="<?php echo htmlspecialchars($bUrl, ENT_QUOTES, 'UTF-8'); ?>" class="list-group-item list-group-item-action p-3 d-flex align-items-center justify-content-between text-decoration-none">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <div class="d-inline-flex align-items-center justify-content-center bg-indigo-subtle text-indigo rounded-circle flex-shrink-0" style="width: 40px; height: 40px;">
                                <i class="bi bi-megaphone-fill"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="fw-bold text-dark text-truncate"><?php echo htmlspecialchars($b['subject'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-secondary text-truncate">
                                    <span class="badge bg-light text-dark border font-monospace small"><?php echo htmlspecialchars($b['class_code'] ?? 'All Classes', ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="ms-1">&bull; <?php echo $timeAgo; ?></span>
                                    <span class="ms-1">&bull; <?php echo (int)($b['total_recipients'] ?? 0); ?> Recipients</span>
                                </div>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right text-muted small flex-shrink-0 ms-2"></i>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

