<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$isCurrentLeader = !empty($is_current_leader);
$isLeader = !empty($is_leader) || $isCurrentLeader;
$isSolo = !empty($is_solo);
$canContactSupervisor = isset($can_contact_supervisor) ? !empty($can_contact_supervisor) : ($isLeader || $isSolo);

$isSafeHttpsUrl = static function (?string $url): bool {
    $url = trim((string)$url);
    if ($url === '' || strlen($url) > 500) {
        return false;
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($url);
    return isset($parts['scheme']) && strtolower((string)$parts['scheme']) === 'https' && !empty($parts['host']);
};

$totalCount = count($announcements);
$unreadCount = 0;
foreach ($announcements as $a) {
    if ($a['status'] !== 'read') {
        $unreadCount++;
    }
}
$unreadBroadcasts = (int)($unreadBroadcasts ?? $unreadCount);
?>

<!-- =========================================================================
     1. Desktop & Laptop Layout (>= 768px)
     ========================================================================= -->
<div class="d-none d-md-block gt-comm-desktop-wrap">
    <div class="row justify-content-center py-3 gt-comm-shell">
        <div class="col-12 col-xl-10 gt-comm-col">
            <!-- Announcements Directory Card (Desktop) -->
            <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4 gt-comm-scroll-card">
                <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-2 px-3 bg-white border-bottom gap-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>"
                           class="btn btn-sm btn-light border rounded-circle d-inline-flex align-items-center justify-content-center text-dark flex-shrink-0"
                           style="width: 34px; height: 34px;"
                           title="Back to Communication"
                           aria-label="Back to Communication">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i>
                        </a>
                        <h5 class="fw-bold text-dark mb-0 text-truncate">Announcements</h5>
                        <span class="small text-muted d-none d-lg-inline ms-1">
                            <i class="bi bi-megaphone text-warning me-1" aria-hidden="true"></i>Read-only
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-1" role="group" aria-label="Filter announcements">
                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-semibold gt-ann-filter-btn active" data-ann-filter="all">
                            All<?php if ($totalCount > 0): ?> <span class="badge bg-white text-primary rounded-pill ms-1"><?php echo $totalCount; ?></span><?php endif; ?>
                        </button>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary gt-ann-filter-btn" data-ann-filter="unread">
                            Unread<?php if ($unreadCount > 0): ?> <span class="badge bg-warning text-dark rounded-pill ms-1"><?php echo $unreadCount; ?></span><?php endif; ?>
                        </button>
                    </div>
                </div>

                <div class="gt-comm-scroll-body">
                <?php if (empty($announcements)): ?>
                    <div class="text-center py-5">
                        <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3" style="width: 64px; height: 64px;">
                            <i class="bi bi-megaphone fs-2"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">No Announcements Received Yet</h6>
                        <p class="text-muted small mb-0">When your FYP Supervisor publishes normal or meeting announcements for your class or project, they will appear here in chronological order.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($announcements as $ann): ?>
                            <?php
                            $isRead = ($ann['status'] === 'read');
                            $broadcastId = (int)$ann['broadcast_id'];
                            $itemBg = $isRead ? 'bg-white' : 'bg-warning-subtle bg-opacity-25';
                            $isMeetingNotice = (($ann['announcement_type'] ?? 'normal') === 'meeting' && !empty($ann['meeting_id']));
                            $meetingId = (int)($ann['meeting_id'] ?? 0);
                            $meetingStatus = (string)($ann['meeting_status'] ?? 'scheduled');
                            $meetingUrl = (string)($ann['meeting_url'] ?? '');
                            $canJoinMeeting = $isMeetingNotice && $meetingStatus !== 'cancelled' && $isSafeHttpsUrl($meetingUrl);
                            ?>
                            <div class="list-group-item p-4 border-bottom <?php echo $itemBg; ?>" id="announcement-item-<?php echo $broadcastId; ?>">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                            <?php if (!$isRead): ?>
                                                <span class="badge bg-warning text-dark border border-warning-subtle px-2 py-1 unread-pill" id="unread-pill-<?php echo $broadcastId; ?>">
                                                    <i class="bi bi-envelope-fill me-1"></i> New Announcement
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border px-2 py-1">
                                                    <i class="bi bi-check2-all text-primary me-1"></i> Read
                                                </span>
                                            <?php endif; ?>

                                            <?php if ($isMeetingNotice): ?>
                                                <?php
                                                $mBadge = $meetingStatus === 'cancelled'
                                                    ? 'bg-danger-subtle text-danger border-danger-subtle'
                                                    : ($meetingStatus === 'completed' ? 'bg-success-subtle text-success border-success-subtle' : 'bg-info-subtle text-info-emphasis border-info-subtle');
                                                ?>
                                                <span class="badge <?php echo $mBadge; ?> border">
                                                    <i class="bi bi-camera-video me-1"></i> Meeting (<?php echo htmlspecialchars(ucfirst($meetingStatus), ENT_QUOTES, 'UTF-8'); ?>)
                                                </span>
                                            <?php endif; ?>

                                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                                                <i class="bi bi-mortarboard me-1"></i> <?php echo htmlspecialchars($ann['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>

                                            <span class="badge bg-light text-dark border font-monospace">
                                                <?php echo htmlspecialchars($ann['group_code'] ?? 'Project', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>

                                        <h5 class="fw-bold text-dark mb-1">
                                            <?php echo htmlspecialchars($ann['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h5>

                                        <div class="small text-muted">
                                            From: <strong><?php echo htmlspecialchars($ann['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull;
                                            Published: <span><?php echo date('M d, Y · h:i A', strtotime($ann['created_at'])); ?> (PKT)</span>
                                            <?php if (!empty($ann['read_at'])): ?>
                                                &bull; <span class="text-success"><i class="bi bi-eye"></i> Opened on <?php echo date('M d, h:i A', strtotime($ann['read_at'])); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <?php if ($canJoinMeeting): ?>
                                            <a href="<?php echo htmlspecialchars($meetingUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm px-3">
                                                <i class="bi bi-box-arrow-up-right me-1"></i> Join Meeting
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($isMeetingNotice && $meetingId > 0): ?>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings/' . $meetingId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm px-3">
                                                <i class="bi bi-calendar-event me-1"></i> Meeting Details
                                            </a>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-outline-primary btn-sm gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#announcementModal<?php echo $broadcastId; ?>" onclick="markReadQuick(<?php echo $broadcastId; ?>)" title="View Announcement" aria-label="View Announcement">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </button>
                                        <?php if (!$isRead): ?>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts/' . $broadcastId . '/read', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" id="markReadForm<?php echo $broadcastId; ?>">
                                                <?php echo Csrf::field(); ?>
                                                <button type="submit" class="btn btn-light btn-sm text-secondary border gt-icon-util-btn" title="Mark as Read" aria-label="Mark as Read">
                                                    <i class="bi bi-check2" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Preview snippet -->
                                <div class="text-secondary small mt-2" style="white-space: pre-line; line-height: 1.6; max-height: 75px; overflow: hidden; position: relative;">
                                    <?php echo htmlspecialchars(mb_substr($ann['message'], 0, 220) . (mb_strlen($ann['message']) > 220 ? '...' : ''), ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     2. Mobile Layout (< 768px)
     ========================================================================= -->
<div class="d-md-none gt-mobile-page-container pb-5">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/student/messages'); ?>
    </div>
    <!-- Unified Role-Aware Communication Tabs (Mobile) -->
    <?php
    $activeTab = 'announcements';
    require dirname(__DIR__, 2) . '/partials/student_communication_tabs.php';
    ?>
    <!-- Announcements Hero Card -->
    <div class="gt-messages-hero-card mb-3 p-3 p-sm-4 bg-white rounded-4 border shadow-sm">
        <div class="d-flex align-items-center justify-content-between gap-3">
            <div class="min-w-0 flex-grow-1">
                <h1 class="h4 fw-bold text-dark mb-1">Announcements</h1>
                <p class="text-secondary small mb-0 lh-sm">Official announcements and meeting updates from your supervisor.</p>
            </div>
            <div class="flex-shrink-0 text-end">
                <svg class="gt-hero-megaphone-svg" width="68" height="68" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <defs>
                        <linearGradient id="hornGrad" x1="20" y1="30" x2="75" y2="70" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#3b82f6"/>
                            <stop offset="100%" stop-color="#1d4ed8"/>
                        </linearGradient>
                        <linearGradient id="hornRimGrad" x1="60" y1="20" x2="80" y2="65" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#2563eb"/>
                            <stop offset="100%" stop-color="#1e40af"/>
                        </linearGradient>
                        <linearGradient id="handleGrad" x1="25" y1="55" x2="40" y2="80" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#1e3a8a"/>
                            <stop offset="100%" stop-color="#0f172a"/>
                        </linearGradient>
                        <linearGradient id="accentGrad" x1="30" y1="35" x2="70" y2="55" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#fbbf24"/>
                            <stop offset="100%" stop-color="#f59e0b"/>
                        </linearGradient>
                        <filter id="softMegaShadow" x="12" y="72" width="76" height="24" filterUnits="userSpaceOnUse">
                            <feGaussianBlur stdDeviation="3" result="blur"/>
                            <feComponentTransfer><feFuncA type="linear" slope="0.18"/></feComponentTransfer>
                        </filter>
                    </defs>
                    <ellipse cx="48" cy="83" rx="32" ry="6" fill="#1e293b" filter="url(#softMegaShadow)"/>
                    <path d="M32 58 L38 78 C38 80 43 80 44 77 L40 56 Z" fill="url(#handleGrad)"/>
                    <rect x="18" y="42" width="10" height="18" rx="4" fill="#1e3a8a"/>
                    <ellipse cx="23" cy="51" rx="2" ry="5" fill="#93c5fd"/>
                    <path d="M28 44 L68 28 C70 27 72 29 72 32 L72 70 C72 73 70 75 68 74 L28 58 Z" fill="url(#hornGrad)"/>
                    <path d="M46 37 L50 35 L50 67 L46 65 Z" fill="url(#accentGrad)"/>
                    <ellipse cx="71" cy="51" rx="6" ry="21" fill="url(#hornRimGrad)"/>
                    <ellipse cx="72" cy="51" rx="3.5" ry="17" fill="#1e3a8a"/>
                    <path d="M81 40 Q86 51 81 62" stroke="url(#accentGrad)" stroke-width="3" stroke-linecap="round" fill="none"/>
                    <path d="M88 33 Q96 51 88 69" stroke="#3b82f6" stroke-width="2.5" stroke-linecap="round" fill="none"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- Reusable Role-Aware Communication Tabs -->
    <?php
    $activeTab = 'announcements';
    require dirname(__DIR__, 2) . '/partials/student_communication_tabs.php';
    ?>

    <!-- Compact One-Way Announcement Notice -->
    <div class="gt-oneway-notice-card mb-3 p-2 px-3 rounded-3 d-flex align-items-center gap-2">
        <i class="bi bi-info-circle-fill text-primary fs-6 flex-shrink-0"></i>
        <div class="small text-secondary lh-sm flex-grow-1" style="font-size: 0.78rem;">
            <strong class="text-dark">One-Way Announcements:</strong> These notices are read-only.
            <?php if ($canContactSupervisor): ?>
                To ask a question, <a href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="text-primary text-decoration-none fw-semibold">contact your supervisor directly</a>.
            <?php else: ?>
                To discuss with your team leader, open <a href="<?php echo htmlspecialchars($baseUrl . '/student/group/chat', ENT_QUOTES, 'UTF-8'); ?>" class="text-primary text-decoration-none fw-semibold">Group Chat</a>.
            <?php endif; ?>
        </div>
    </div>

    <!-- Section Heading -->
    <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="fw-bold text-dark fs-6">Latest Announcements</span>
        <?php if ($unreadCount > 0): ?>
            <span class="badge bg-danger rounded-pill" style="font-size: 0.72rem;"><?php echo $unreadCount; ?> New</span>
        <?php else: ?>
            <span class="small text-muted" style="font-size: 0.75rem;"><?php echo $totalCount; ?> Total</span>
        <?php endif; ?>
    </div>

    <!-- Mobile Announcements Cards List -->
    <div class="d-flex flex-column gap-2 mb-4">
        <?php if (empty($announcements)): ?>
            <div class="gt-mobile-card p-4 text-center bg-white rounded-4 border shadow-sm">
                <i class="bi bi-megaphone text-secondary fs-1 mb-2 d-block opacity-75"></i>
                <div class="fw-semibold text-dark">No announcements available yet</div>
                <div class="small text-secondary mt-1">Official updates and meeting notices from your supervisor will appear here.</div>
            </div>
        <?php else: ?>
            <?php foreach ($announcements as $ann): ?>
                <?php
                $isRead = ($ann['status'] === 'read');
                $broadcastId = (int)$ann['broadcast_id'];
                $cardBorder = !$isRead ? 'border-primary' : 'border';
                $isMeetingNotice = (($ann['announcement_type'] ?? 'normal') === 'meeting' && !empty($ann['meeting_id']));
                $meetingId = (int)($ann['meeting_id'] ?? 0);
                $meetingStatus = (string)($ann['meeting_status'] ?? 'scheduled');
                $meetingUrl = (string)($ann['meeting_url'] ?? '');
                $canJoinMeeting = $isMeetingNotice && $meetingStatus !== 'cancelled' && $isSafeHttpsUrl($meetingUrl);
                ?>
                <div class="gt-announcement-card bg-white rounded-3 <?php echo $cardBorder; ?> shadow-sm p-3 position-relative" id="mobile-ann-<?php echo $broadcastId; ?>">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <?php if (!$isRead): ?>
                                <span class="badge bg-primary text-white rounded-pill px-2 py-1" style="font-size: 0.7rem;" id="mobile-unread-pill-<?php echo $broadcastId; ?>">
                                    <i class="bi bi-envelope-fill me-1"></i> New
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border rounded-pill px-2 py-1" style="font-size: 0.7rem;">
                                    <i class="bi bi-check2-all text-primary me-1"></i> Read
                                </span>
                            <?php endif; ?>
                            <?php if ($isMeetingNotice): ?>
                                <span class="badge bg-info-subtle text-info-emphasis rounded-pill px-2 py-1" style="font-size: 0.7rem;">
                                    <i class="bi bi-camera-video me-1"></i> Meeting
                                </span>
                            <?php endif; ?>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill px-2 py-1" style="font-size: 0.7rem;">
                                <?php echo htmlspecialchars($ann['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <span class="text-muted small" style="font-size: 0.72rem;">
                            <?php echo date('M d, Y', strtotime($ann['created_at'])); ?>
                        </span>
                    </div>

                    <h6 class="fw-bold text-dark mb-1 lh-sm" style="font-size: 0.95rem;">
                        <?php echo htmlspecialchars($ann['subject'], ENT_QUOTES, 'UTF-8'); ?>
                    </h6>

                    <div class="small text-muted mb-2" style="font-size: 0.75rem;">
                        <i class="bi bi-person me-1"></i> <?php echo htmlspecialchars($ann['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>

                    <p class="text-secondary small mb-3 lh-base" style="font-size: 0.82rem;">
                        <?php echo htmlspecialchars(mb_substr($ann['message'], 0, 140) . (mb_strlen($ann['message']) > 140 ? '...' : ''), ENT_QUOTES, 'UTF-8'); ?>
                    </p>

                    <div class="d-flex align-items-center justify-content-between pt-2 border-top flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <button type="button" class="btn btn-outline-primary btn-sm rounded-circle gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#announcementModal<?php echo $broadcastId; ?>" onclick="markReadQuick(<?php echo $broadcastId; ?>)" title="View Announcement" aria-label="View Announcement">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                            <?php if ($canJoinMeeting): ?>
                                <a href="<?php echo htmlspecialchars($meetingUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm rounded-pill px-3 py-1 fw-semibold" style="font-size: 0.78rem;">
                                    <i class="bi bi-box-arrow-up-right"></i> Join
                                </a>
                            <?php endif; ?>
                            <?php if ($isMeetingNotice && $meetingId > 0): ?>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings/' . $meetingId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm rounded-pill px-3 py-1 fw-semibold" style="font-size: 0.78rem;">
                                    <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Meeting
                                </a>
                            <?php endif; ?>
                        </div>

                        <?php if (!$isRead): ?>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts/' . $broadcastId . '/read', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline m-0" id="mobileMarkReadForm<?php echo $broadcastId; ?>">
                                <?php echo Csrf::field(); ?>
                                <button type="submit" class="btn btn-light btn-sm text-secondary border rounded-circle gt-icon-util-btn" title="Mark as Read" aria-label="Mark as Read">
                                    <i class="bi bi-check2" aria-hidden="true"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- =========================================================================
     3. Shared Read Modals (Accessible by Both Desktop and Mobile Views)
     ========================================================================= -->
<?php foreach ($announcements as $ann): ?>
    <?php
    $broadcastId = (int)$ann['broadcast_id'];
    $isMeetingNotice = (($ann['announcement_type'] ?? 'normal') === 'meeting' && !empty($ann['meeting_id']));
    $meetingId = (int)($ann['meeting_id'] ?? 0);
    $meetingStatus = (string)($ann['meeting_status'] ?? 'scheduled');
    $meetingUrl = (string)($ann['meeting_url'] ?? '');
    $canJoinMeeting = $isMeetingNotice && $meetingStatus !== 'cancelled' && $isSafeHttpsUrl($meetingUrl);
    ?>
    <div class="modal fade" id="announcementModal<?php echo $broadcastId; ?>" tabindex="-1" aria-labelledby="modalLabel<?php echo $broadcastId; ?>" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-light border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi <?php echo $isMeetingNotice ? 'bi-camera-video-fill text-info' : 'bi-megaphone-fill text-warning'; ?> fs-4"></i>
                        <div>
                            <h5 class="modal-title fw-bold text-dark mb-0" id="modalLabel<?php echo $broadcastId; ?>">
                                <?php echo htmlspecialchars($ann['subject'], ENT_QUOTES, 'UTF-8'); ?>
                            </h5>
                            <div class="small text-muted">
                                Supervisor: <strong><?php echo htmlspecialchars($ann['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull; <?php echo htmlspecialchars($ann['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="d-flex justify-content-between align-items-center small text-muted mb-3 pb-2 border-bottom flex-wrap gap-2">
                        <span><i class="bi bi-calendar-event me-1"></i> Published: <?php echo date('F d, Y · h:i A', strtotime($ann['created_at'])); ?> (PKT)</span>
                        <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($ann['group_code'] ?? 'Project', ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>

                    <div class="p-3 bg-light rounded-3 border text-dark" style="white-space: pre-line; line-height: 1.7; font-size: 1rem;">
                        <?php echo htmlspecialchars($ann['message'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>

                    <?php if ($isMeetingNotice && $meetingId > 0): ?>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings/' . $meetingId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-calendar-event me-1"></i> Open Full Meeting Page
                            </a>
                            <?php if ($canJoinMeeting): ?>
                                <a href="<?php echo htmlspecialchars($meetingUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm">
                                    <i class="bi bi-box-arrow-up-right me-1"></i> Join Meeting
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- One-way communication reminder inside modal -->
                    <div class="alert alert-secondary border-0 mt-4 mb-0 small text-center text-muted">
                        <i class="bi bi-shield-lock me-1"></i>
                        <strong>Replies are disabled for supervisor announcements.</strong>
                        <?php if ($canContactSupervisor): ?>
                            If you need to discuss this announcement with your supervisor, please use the private
                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="text-primary fw-semibold">Contact Supervisor</a> channel.
                        <?php else: ?>
                            Please coordinate any follow-up questions with your Group Leader via
                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/group/chat', ENT_QUOTES, 'UTF-8'); ?>" class="text-primary fw-semibold">Group Chat</a>.
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top">
                    <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script>
const csrfTokenVal = <?php echo json_encode(Csrf::token()); ?>;
const appBase = <?php echo json_encode($baseUrl); ?>;

async function markReadQuick(broadcastId) {
    try {
        const formData = new FormData();
        formData.append('_csrf_token', csrfTokenVal);

        const res = await fetch(`${appBase}/student/broadcasts/${broadcastId}/read`, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            const pill = document.getElementById(`unread-pill-${broadcastId}`);
            if (pill) {
                pill.className = 'badge bg-light text-secondary border px-2 py-1';
                pill.innerHTML = '<i class="bi bi-check2-all text-primary me-1"></i> Read';
            }
            const item = document.getElementById(`announcement-item-${broadcastId}`);
            if (item) {
                item.classList.remove('bg-warning-subtle', 'bg-opacity-25');
                item.classList.add('bg-white');
            }
            const form = document.getElementById(`markReadForm${broadcastId}`);
            if (form) form.remove();

            const mobPill = document.getElementById(`mobile-unread-pill-${broadcastId}`);
            if (mobPill) {
                mobPill.className = 'badge bg-light text-secondary border rounded-pill px-2 py-1';
                mobPill.innerHTML = '<i class="bi bi-check2-all text-primary me-1"></i> Read';
            }
            const mobCard = document.getElementById(`mobile-ann-${broadcastId}`);
            if (mobCard) {
                mobCard.classList.remove('border-primary');
                mobCard.classList.add('border');
            }
            const mobForm = document.getElementById(`mobileMarkReadForm${broadcastId}`);
            if (mobForm) mobForm.remove();
        }
    } catch (e) {}
}
</script>

<script>
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.gt-ann-filter-btn');
    if (!btn) return;
    const mode = btn.getAttribute('data-ann-filter') || 'all';
    document.querySelectorAll('.gt-ann-filter-btn').forEach(function (b) {
        const active = (b === btn);
        b.classList.toggle('active', active);
        b.classList.toggle('btn-primary', active);
        b.classList.toggle('btn-light', !active);
        b.classList.toggle('border', !active);
        b.classList.toggle('text-secondary', !active);
    });
    document.querySelectorAll('.gt-comm-scroll-body [id^="announcement-item-"]').forEach(function (item) {
        if (mode === 'unread') {
            const isUnread = !!item.querySelector('.unread-pill');
            item.classList.toggle('d-none', !isUnread);
        } else {
            item.classList.remove('d-none');
        }
    });
});
</script>
