<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<style>
/* Scoped responsive fixes for Supervisor FYP Group Messages page only */
.gt-sup-msg-page,
.gt-sup-msg-page * {
    box-sizing: border-box;
}
.gt-sup-msg-content {
    min-width: 0;
    flex: 1 1 auto;
}
.gt-sup-msg-badge {
    max-width: 100%;
    white-space: normal;
    text-align: left;
    overflow-wrap: anywhere;
    line-height: 1.3;
}
.gt-sup-msg-title,
.gt-sup-msg-meta {
    overflow-wrap: anywhere;
    word-break: break-word;
}
.gt-sup-msg-preview {
    max-width: 100%;
    overflow-wrap: anywhere;
    word-break: break-word;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.45;
}
@media (max-width: 767.98px) {
    .gt-sup-msg-page {
        padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px)) !important;
    }
    .gt-sup-msg-card {
        height: auto !important;
        padding: 14px !important;
    }
    .gt-sup-msg-icon {
        width: 40px !important;
        height: 40px !important;
        font-size: 1rem !important;
    }
    .gt-sup-msg-actions {
        width: 100%;
        padding-top: 8px;
        border-top: 1px solid #f1f5f9;
    }
    .gt-sup-msg-open-btn {
        width: 100%;
        justify-content: center;
    }
}
@media (min-width: 768px) {
    .gt-sup-msg-preview {
        max-width: 580px;
    }
}
</style>

<div class="row justify-content-center py-3 gt-sup-msg-page">
    <div class="col-12 col-xl-11">
        <!-- Top Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/communication'); ?>
        </div>
        <div class="mb-3 mb-md-4">
            <h3 class="fw-bold text-dark mb-0">FYP Group Messages</h3>
            <p class="text-secondary small mb-0">Direct project communication channels with your designated Group Leaders.</p>
        </div>

        <!-- Conversations Directory Card -->
        <div class="gt-card bg-white border rounded-3 shadow-sm">
            <div class="gt-card-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 py-3 px-3 px-md-4">
                <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                    <i class="bi bi-chat-dots-fill text-primary fs-5 flex-shrink-0"></i>
                    <span class="fw-bold text-dark">Authorized Group Leader Conversations</span>
                    <span class="badge bg-light text-secondary border"><?php echo count($conversations); ?> Groups</span>
                </div>
                <div class="small text-muted flex-shrink-0">
                    <i class="bi bi-shield-lock-fill text-success me-1"></i> Scoped to Assigned Groups Only
                </div>
            </div>

            <?php if (empty($conversations)): ?>
                <div class="text-center py-5 px-3">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-chat-square-quote fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">No FYP Groups Assigned Yet</h6>
                    <p class="text-muted small mb-0">Once you are assigned as Primary Faculty Supervisor for FYP groups, direct messaging with their Group Leaders will appear here.</p>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($conversations as $c): ?>
                        <?php
                            $groupId = (int)$c['group_id'];
                            $convUrl = $baseUrl . '/supervisor/messages/' . $groupId;
                            $unread = (int)$c['unread_count'];
                            $lastText = is_array($c['last_message']) ? ($c['last_message']['body'] ?? $c['last_message']['message'] ?? '') : (string)($c['last_message'] ?? '');
                            $lastTime = $c['last_message_at'] ?? (is_array($c['last_message']) ? ($c['last_message']['created_at'] ?? null) : null);
                        ?>
                        <div class="list-group-item p-3 p-md-4 list-group-item-action transition-all gt-sup-msg-card">
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-3">
                                <div class="d-flex align-items-start gap-2 gap-md-3 min-w-0 flex-grow-1">
                                    <div class="d-inline-flex align-items-center justify-content-center flex-shrink-0 gt-sup-msg-icon" style="width: 46px; height: 46px; background: <?php echo $unread > 0 ? '#e0f2fe' : '#f1f5f9'; ?>; color: <?php echo $unread > 0 ? '#0284c7' : '#64748b'; ?>; border-radius: 12px; font-weight: 700; font-size: 1.15rem;">
                                        <i class="bi <?php echo $unread > 0 ? 'bi-chat-dots-fill' : 'bi-chat-dots'; ?>"></i>
                                    </div>
                                    <div class="gt-sup-msg-content">
                                        <div class="d-flex align-items-center gap-1 gap-sm-2 mb-2 flex-wrap">
                                            <span class="badge bg-primary font-monospace gt-sup-msg-badge"><?php echo htmlspecialchars($c['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="badge bg-light text-muted border gt-sup-msg-badge"><?php echo htmlspecialchars($c['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php if (!empty($c['is_solo'])): ?>
                                                <span class="badge bg-info text-white gt-sup-msg-badge"><i class="bi bi-person-fill me-1"></i>Solo Project</span>
                                            <?php endif; ?>
                                            <?php if ($unread > 0): ?>
                                                <span class="badge bg-danger rounded-pill px-2 gt-sup-msg-badge">
                                                    <?php echo $unread; ?> New Message<?php echo $unread > 1 ? 's' : ''; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <h5 class="fw-bold text-dark mb-1 gt-sup-msg-title" style="font-size: 1.05rem;">
                                            <a href="<?php echo htmlspecialchars($convUrl, ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark">
                                                <?php echo htmlspecialchars($c['project_title'] ?? $c['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        </h5>

                                        <div class="small text-muted mb-2 gt-sup-msg-meta">
                                            <?php if (!empty($c['is_solo'])): ?>
                                                <span class="d-inline-block me-1">Solo Student: <strong class="text-dark"><?php echo htmlspecialchars($c['leader_name'] ?? 'Solo Student', ENT_QUOTES, 'UTF-8'); ?></strong></span>
                                                <?php if (!empty($c['leader_username'])): ?>
                                                    <span class="font-monospace text-primary d-inline-block me-1">@<?php echo htmlspecialchars($c['leader_username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($c['leader_roll_no'])): ?>
                                                    <span class="d-inline-block">Student Roll: <span class="font-monospace text-secondary"><?php echo htmlspecialchars($c['leader_roll_no'], ENT_QUOTES, 'UTF-8'); ?></span></span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="d-inline-block me-1">Group Leader: <strong class="text-dark"><?php echo htmlspecialchars($c['leader_name'] ?? 'Assigned Leader', ENT_QUOTES, 'UTF-8'); ?></strong></span>
                                                <?php if (!empty($c['leader_username'])): ?>
                                                    <span class="font-monospace text-primary d-inline-block me-1">@<?php echo htmlspecialchars($c['leader_username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($c['leader_roll_no'])): ?>
                                                    <span class="d-inline-block">Roll: <span class="font-monospace text-secondary"><?php echo htmlspecialchars($c['leader_roll_no'], ENT_QUOTES, 'UTF-8'); ?></span></span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Last Message Snippet (wraps cleanly inside card) -->
                                        <div class="small <?php echo $unread > 0 ? 'text-dark fw-semibold' : 'text-secondary'; ?> gt-sup-msg-preview">
                                            <?php if (!empty($lastText)): ?>
                                                <i class="bi bi-arrow-return-right me-1 text-muted"></i>
                                                <?php echo htmlspecialchars($lastText, ENT_QUOTES, 'UTF-8'); ?>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">No messages exchanged yet. Click to initiate communication.</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex flex-column align-items-stretch align-items-md-end justify-content-between gap-2 flex-shrink-0 gt-sup-msg-actions">
                                    <?php if (!empty($lastTime)): ?>
                                        <span class="small text-muted font-monospace" style="font-size: 0.78rem;">
                                            <i class="bi bi-clock me-1"></i><?php echo htmlspecialchars($lastTime, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="small text-muted font-monospace d-none d-md-inline" style="font-size: 0.78rem;">—</span>
                                    <?php endif; ?>

                                    <a href="<?php echo htmlspecialchars($convUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn <?php echo $unread > 0 ? 'btn-primary' : 'btn-outline-primary'; ?> btn-sm px-3 shadow-sm d-inline-flex align-items-center gap-1 gt-sup-msg-open-btn">
                                        <i class="bi bi-chat-left-text"></i> Open Conversation
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
