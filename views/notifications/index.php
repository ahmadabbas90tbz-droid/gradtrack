<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3 justify-content-center">
    <div class="col-lg-10 col-xl-9">
        <!-- Header Navigation -->
        <?php if (in_array($user['role'] ?? '', ['student', 'supervisor', 'admin'], true)): ?>
            <div class="mb-2">
                <?php echo smart_back_button($baseUrl . '/' . $user['role'] . '/dashboard'); ?>
            </div>
        <?php else: ?>
            <?php echo breadcrumb_bar([
                ['label' => 'Dashboard', 'url' => $baseUrl . '/' . $user['role'] . '/dashboard'],
                ['label' => 'Notifications'],
            ], $baseUrl . '/' . $user['role'] . '/dashboard', ['wrapper_class' => 'mb-2']); ?>
        <?php endif; ?>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
            <div>
                <h2 class="fw-bold text-dark mb-1">
                    <i class="bi bi-bell-fill text-primary me-2"></i>Notifications Inbox
                </h2>
                <p class="text-secondary small mb-0">System alerts, weekly task reminders, deadline updates, and review decisions.</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if ($unreadCount > 0): ?>
                    <form action="<?php echo htmlspecialchars($baseUrl . '/notifications/read-all', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-ajax="true" data-action="mark-all-read">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" class="btn btn-outline-secondary btn-sm px-3 shadow-sm">
                            <i class="bi bi-check2-all me-1"></i> Mark All as Read
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filter Tabs -->
        <ul class="nav nav-pills mb-4 gap-2 bg-light p-2 rounded-3 border">
            <li class="nav-item">
                <a class="nav-link btn-sm <?php echo ($selectedFilter === 'all') ? 'active bg-primary' : 'text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/notifications?filter=all', ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="bi bi-bell me-1" aria-hidden="true"></i>All Notifications (<?php echo count($notifications); ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link btn-sm <?php echo ($selectedFilter === 'unread') ? 'active bg-primary' : 'text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/notifications?filter=unread', ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="bi bi-envelope-exclamation me-1" aria-hidden="true"></i>Unread Only
                    <span class="badge bg-danger ms-1" id="notificationsUnreadCountBadge" style="<?php echo $unreadCount > 0 ? '' : 'display:none;'; ?>"><?php echo $unreadCount; ?></span>
                </a>
            </li>
        </ul>

        <!-- Notifications List -->
        <?php if (empty($notifications)): ?>
            <div class="card border-0 shadow-sm rounded-3 p-5 text-center bg-white">
                <div class="text-secondary mb-3">
                    <i class="bi bi-bell-slash fs-1 text-muted"></i>
                </div>
                <h5 class="fw-bold text-dark mb-1">No notifications found</h5>
                <p class="text-secondary small mb-0">You're all caught up! No alerts or reminders matching your filter.</p>
            </div>
        <?php else: ?>
            <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
                <div class="list-group list-group-flush" id="notificationsListContainer">
                    <?php foreach ($notifications as $n): ?>
                        <?php
                        $isUnread = empty($n['read_at']);
                        $iconClass = 'bi-info-circle text-primary';
                        $bgClass = $isUnread ? 'bg-primary-subtle bg-opacity-25' : '';
                        $actionLink = null;
                        $actionLabel = 'Open';

                        if ($n['type'] === 'weekly_reminder') {
                            $iconClass = 'bi-calendar-event text-warning';
                        } elseif (str_starts_with((string)$n['type'], 'meeting_')) {
                            $iconClass = $n['type'] === 'meeting_cancelled' ? 'bi-calendar-x-fill text-danger' : 'bi-camera-video-fill text-info';
                            if (!empty($n['source_id']) && \App\Core\Auth::isStudent()) {
                                $actionLink = $baseUrl . '/student/meetings/' . (int)$n['source_id'];
                                $actionLabel = 'View Meeting';
                            } elseif (!empty($n['source_id']) && \App\Core\Auth::isSupervisor()) {
                                $actionLink = $baseUrl . '/supervisor/meetings/' . (int)$n['source_id'];
                                $actionLabel = 'View Meeting';
                            }
                        } elseif ($n['type'] === 'supervisor_broadcast') {
                            $iconClass = 'bi-megaphone-fill text-warning';
                            if (\App\Core\Auth::isStudent()) {
                                $actionLink = $baseUrl . '/student/broadcasts';
                                $actionLabel = 'Open Announcements';
                            } elseif (!empty($n['source_id']) && \App\Core\Auth::isSupervisor()) {
                                $actionLink = $baseUrl . '/supervisor/broadcasts/' . (int)$n['source_id'];
                                $actionLabel = 'Open Announcement';
                            }
                        } elseif (str_contains($n['type'], 'overdue')) {
                            $iconClass = 'bi-exclamation-triangle-fill text-danger';
                        } elseif ($n['type'] === 'task_assigned') {
                            $iconClass = 'bi-clipboard-check text-info';
                        } elseif (str_contains($n['type'], 'approved')) {
                            $iconClass = 'bi-check-circle-fill text-success';
                        } elseif (str_contains($n['type'], 'changes')) {
                            $iconClass = 'bi-arrow-repeat text-warning';
                        }
                        ?>
                        <div class="list-group-item p-3 d-flex gap-3 align-items-start <?php echo $bgClass; ?>" id="notif-item-<?php echo (int)$n['id']; ?>">
                            <div class="fs-4 pt-1">
                                <i class="bi <?php echo $iconClass; ?>"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <h6 class="fw-bold text-dark mb-0">
                                        <?php echo htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if ($isUnread): ?>
                                            <span class="badge bg-danger ms-1 small notif-new-badge">New</span>
                                        <?php endif; ?>
                                    </h6>
                                    <small class="text-secondary">
                                        <?php echo date('M d, Y h:i A', strtotime($n['created_at'])); ?>
                                    </small>
                                </div>
                                <p class="text-secondary small mb-2">
                                    <?php echo nl2br(htmlspecialchars($n['body'], ENT_QUOTES, 'UTF-8')); ?>
                                </p>
                                <div class="d-flex gap-2 align-items-center notif-action-container">
                                    <?php if (!empty($actionLink)): ?>
                                        <a href="<?php echo htmlspecialchars($actionLink, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-xs btn-outline-primary py-0 px-2 small">
                                            <i class="bi bi-arrow-up-right me-1" aria-hidden="true"></i><?php echo htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8'); ?> &rarr;
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($isUnread): ?>
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/notifications/' . (int)$n['id'] . '/read', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-ajax="true" data-action="mark-read" data-id="<?php echo (int)$n['id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-sm btn-link p-0 text-decoration-none small text-primary">
                                                <i class="bi bi-check2"></i> Mark as read
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border small">Read <?php echo date('M d, h:i A', strtotime($n['read_at'])); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
