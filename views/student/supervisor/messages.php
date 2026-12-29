<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$currentUserId = (int)$user['id'];
$convId = (int)$conversation['id'];
$groupId = (int)$group['id'];
$isSolo = !empty($is_solo) || !empty($group['is_solo']);
if (!$isSolo) {
    try {
        $memCount = (int)\App\Core\Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [$groupId]
        );
        $isSolo = ($memCount <= 1);
    } catch (\Throwable $e) {}
}
$supervisorList = $supervisor_list ?? [];
$primarySupKey = !empty($supervisorList[0]['key']) ? (string)$supervisorList[0]['key'] : ('primary_' . (int)($supervisor['id'] ?? 0));
$activeSupervisorKey = ''; // Start with no chat auto-selected
$primarySupervisorName = (string)($supervisor['name'] ?? 'Supervisor');
?>

<style>
/* Scoped mobile layout fix ONLY for Student "Contact Supervisor" chat page */
@media (max-width: 767.98px) {
    html.gt-stu-chat-lock,
    body.gt-stu-chat-lock {
        overflow: hidden !important;
        overscroll-behavior: none;
    }
    body.gt-stu-chat-lock .gt-student-content-canvas {
        padding-top: 0 !important;
        padding-bottom: 0 !important;
        padding-left: 8px !important;
        padding-right: 8px !important;
        overflow: hidden !important;
    }
    .gt-stu-sup-chat-page {
        position: fixed;
        top: 54px;
        left: 0;
        right: 0;
        bottom: var(--gt-chat-bottom, calc(64px + env(safe-area-inset-bottom, 0px)));
        height: var(--gt-chat-height, auto);
        display: flex;
        flex-direction: column;
        padding: 8px 8px 6px !important;
        margin: 0 !important;
        background: #f1f5f9;
        z-index: 1020;
        overflow: hidden;
        box-sizing: border-box;
    }
    .gt-stu-sup-chat-page > .col-12 {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
        height: 100%;
        padding: 0 !important;
        width: 100%;
    }
    .gt-stu-sup-chat-head {
        flex: 0 0 auto;
        margin-bottom: 6px !important;
    }
    .gt-stu-sup-chat-page .chat-window-card {
        flex: 1 1 auto !important;
        min-height: 0 !important;
        height: auto !important;
        max-height: 100% !important;
        margin-bottom: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        border-radius: 12px !important;
        overflow: hidden !important;
    }
    .gt-stu-sup-chat-page .chat-messages-container {
        flex: 1 1 auto !important;
        min-height: 0 !important;
        overflow-y: auto !important;
        -webkit-overflow-scrolling: touch;
        padding: 12px !important;
    }
    .gt-stu-sup-chat-page #emptyChatState {
        padding: 20px 16px !important;
        margin: auto 0 !important;
    }
    .gt-stu-sup-chat-page .chat-footer {
        flex: 0 0 auto !important;
        padding: 8px 10px !important;
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
    }
    .gt-stu-sup-chat-page #chatTextInput {
        min-height: 40px;
        max-height: 108px;
        line-height: 1.35;
        padding: 8px 11px;
        overflow-y: auto;
    }
    .gt-stu-sup-chat-page #btnTriggerFile,
    .gt-stu-sup-chat-page #btnSendChat {
        height: 40px;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .gt-stu-sup-chat-page .gt-chat-helper-line {
        margin-top: 4px !important;
        font-size: 0.68rem !important;
        line-height: 1.25;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
}
</style>

<div class="row justify-content-center py-2 gt-stu-sup-chat-page gt-comm-shell is-list-mode" id="gtStuSupChatPage">
    <div class="col-12 col-xl-11 gt-comm-col">
        <!-- Mobile Focused Supervisor Messages Header (shown only inside an open chat on < 992px) -->
        <div class="d-flex align-items-center justify-content-between p-2 mb-2 bg-white rounded-3 border shadow-sm d-lg-none gt-stu-sup-chat-head">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-sm btn-light border rounded-circle p-2 d-inline-flex align-items-center justify-content-center text-dark flex-shrink-0" id="btnMobileBackToSupList" style="width: 36px; height: 36px;" title="Back to Supervisors" aria-label="Back to Supervisors">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                </button>
                <div class="gt-chat-avatar-stacked bg-indigo flex-shrink-0" style="width: 38px; height: 38px; font-size: 0.95rem;" id="mobSupHeadAvatar">
                    <?php echo htmlspecialchars(strtoupper(substr($primarySupervisorName ?: 'S', 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate lh-sm" style="max-width: 170px;" id="mobSupHeadName">
                        <?php echo htmlspecialchars($primarySupervisorName, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <div class="small text-secondary" style="font-size: 0.72rem;" id="mobSupHeadRole">
                        Primary Supervisor
                    </div>
                </div>
            </div>
            <div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 small" id="mobSupHeadBadge">
                    Primary
                </span>
            </div>
        </div>

        <!-- WhatsApp Web-style Two-Panel Supervisor Messaging Workspace -->
        <div class="gt-sup-wa-shell is-list-mode" id="gtSupWaShell">
            <?php require dirname(__DIR__, 2) . '/partials/student_supervisor_list.php'; ?>

            <section class="gt-sup-wa-main" aria-label="Active Supervisor Conversation">
                <!-- Default Placeholder (shown before user picks a Supervisor conversation) -->
                <div class="gt-sup-wa-placeholder" id="noChatSelectedPanel">
                    <div class="gt-sup-wa-placeholder-icon">
                        <i class="bi bi-lock-fill" aria-hidden="true"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Private &amp; Secure Chat</h5>
                    <p class="text-secondary small mb-3" style="max-width: 360px;">
                        Select a supervisor from the left panel to open your conversation.
                    </p>
                    <div class="small text-muted d-inline-flex align-items-center gap-1" style="font-size: 0.76rem;">
                        <i class="bi bi-shield-lock text-primary" aria-hidden="true"></i>
                        <span>Private chat &mdash; restricted to authorized participants only</span>
                    </div>
                </div>

                <!-- Primary Supervisor Active Chat Panel -->
                <div class="chat-window-card d-none" id="primaryChatPanel">
            <!-- Channel Header (Desktop & Tablet Only) -->
            <div class="chat-header d-none d-md-block">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-inline-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: #e0e7ff; color: #3730a3; border-radius: 12px; font-weight: 700; font-size: 1.25rem;">
                            <i class="bi bi-person-badge"></i>
                        </div>
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle text-uppercase px-2 py-0" id="activeChatRoleBadge">Primary Supervisor</span>
                                <span class="badge bg-light text-secondary border px-2 py-0 font-monospace"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <h5 class="fw-bold text-dark mb-0" id="activeChatSupName">
                                <?php echo htmlspecialchars($supervisor['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </h5>
                            <div class="small text-muted" id="activeChatSupMeta">
                                <?php echo htmlspecialchars($supervisor['email'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($supervisor['department_name'] ?? 'Faculty', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    </div>

                    <div class="text-md-end flex-shrink-0">
                        <div class="small text-muted text-nowrap">Project Title</div>
                        <div class="fw-semibold text-dark text-truncate" style="max-width: 240px;">
                            <?php echo htmlspecialchars($group['project_title'] ?? $group['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Messages Scrollable Body -->
            <div class="chat-messages-container" id="chatMessagesContainer">
                <!-- Lazy Load Older Messages Button -->
                <div id="loadEarlierContainer" class="text-center py-1 <?php echo !empty($has_more) ? '' : 'd-none'; ?>">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle gt-icon-util-btn" id="btnLoadEarlier" title="Load earlier messages" aria-label="Load earlier messages">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                    </button>
                </div>

                <!-- Empty State -->
                <div id="emptyChatState" class="text-center py-5 my-auto <?php echo empty($messages) ? '' : 'd-none'; ?>">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light text-primary rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-chat-left-text fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1" id="emptyChatTitle">No Messages Yet</h6>
                    <p class="text-muted small mb-0" id="emptyChatDesc">You can consult your supervisor regarding project questions, scope clarifications, and guidance.</p>
                </div>

                <!-- Messages Stream -->
                <div id="messagesList">
                    <?php
                    $lastDateLabel = null;
                    foreach ($messages as $msg):
                        if ($msg['date_label'] !== $lastDateLabel):
                            $lastDateLabel = $msg['date_label'];
                    ?>
                        <div class="chat-date-separator" data-date="<?php echo htmlspecialchars($msg['date_label'], ENT_QUOTES, 'UTF-8'); ?>">
                            <span><?php echo htmlspecialchars($msg['date_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php
                        $isMe = ((int)($msg['sender_user_id'] ?? $msg['sender_id'] ?? 0) === $currentUserId);
                        $rowClass = $isMe ? 'chat-outgoing' : 'chat-incoming';
                    ?>
                    <div class="chat-message-row <?php echo $rowClass; ?>" data-message-id="<?php echo (int)$msg['id']; ?>">
                        <div class="chat-bubble">
                            <?php if (!$isMe): ?>
                                <div class="chat-sender-header">
                                    <span class="badge badge-role-supervisor px-1 py-0" style="font-size: 0.68rem;">Supervisor</span>
                                    <span><?php echo htmlspecialchars($msg['sender_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="sender-username"><?php echo htmlspecialchars($msg['sender_username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($msg['body'])): ?>
                                <div class="chat-text"><?php echo nl2br(htmlspecialchars($msg['body'], ENT_QUOTES, 'UTF-8')); ?></div>
                            <?php endif; ?>

                            <?php if (!empty($msg['attachments'])): ?>
                                <div class="chat-attachments-list">
                                    <?php foreach ($msg['attachments'] as $att): ?>
                                        <?php if (!empty($att['is_image'])): ?>
                                            <div>
                                                <a href="<?php echo htmlspecialchars($att['preview_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" title="View Image">
                                                    <img src="<?php echo htmlspecialchars($att['preview_url'], ENT_QUOTES, 'UTF-8'); ?>" class="chat-attachment-img-preview" alt="<?php echo htmlspecialchars($att['original_name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                                </a>
                                                <div class="small mt-1 d-flex align-items-center gap-2">
                                                    <span class="text-truncate" style="max-width: 180px;"><?php echo htmlspecialchars($att['original_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <span class="opacity-75 font-monospace" style="font-size: 0.72rem;">(<?php echo htmlspecialchars($att['size_formatted'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                                    <a href="<?php echo htmlspecialchars($att['download_url'], ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo $isMe ? 'text-white' : 'text-primary'; ?>" title="Download"><i class="bi bi-download"></i></a>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="chat-attachment-card">
                                                <i class="bi <?php echo !empty($att['is_pdf']) ? 'bi-file-earmark-pdf-fill text-danger fs-5' : (!empty($att['is_zip']) ? 'bi-file-earmark-zip-fill text-warning fs-5' : 'bi-file-earmark-text-fill text-secondary fs-5'); ?>"></i>
                                                <div class="flex-grow-1 text-truncate">
                                                    <div class="fw-semibold text-truncate"><?php echo htmlspecialchars($att['original_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                    <div class="small opacity-75 font-monospace" style="font-size: 0.7rem;"><?php echo htmlspecialchars($att['size_formatted'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                </div>
                                                <div class="d-flex align-items-center gap-1">
                                                    <?php if (!empty($att['is_pdf'])): ?>
                                                        <a href="<?php echo htmlspecialchars($att['preview_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" title="Preview PDF">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="<?php echo htmlspecialchars($att['download_url'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm <?php echo $isMe ? 'btn-light text-primary' : 'btn-outline-primary'; ?> py-0 px-2" style="font-size: 0.72rem;" title="Download">
                                                        <i class="bi bi-download"></i>
                                                    </a>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="chat-meta">
                                <span class="d-inline-flex align-items-center">
                                    <?php echo htmlspecialchars($msg['time_label'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if ($isMe): ?>
                                        <span class="chat-tick-status ms-1" data-msg-id="<?php echo (int)$msg['id']; ?>" title="<?php echo htmlspecialchars(ucfirst($msg['tick_status'] ?? 'sent'), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if (($msg['tick_status'] ?? '') === 'seen'): ?>
                                                <i class="bi bi-check-all" style="color: #53bdeb !important; font-size: 1.15em;"></i>
                                            <?php elseif (($msg['tick_status'] ?? '') === 'delivered'): ?>
                                                <i class="bi bi-check-all" style="color: #94a3b8 !important; font-size: 1.15em;"></i>
                                            <?php else: ?>
                                                <i class="bi bi-check" style="color: #94a3b8 !important; font-size: 1.15em;"></i>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Footer Message Input Area -->
            <div class="chat-footer">
                <!-- Selected Attachments Preview Strip -->
                <div id="attachmentPreviewContainer" class="d-flex flex-wrap gap-2 mb-2 d-none"></div>

                <!-- Input Form -->
                <form id="chatSendForm" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" id="csrfToken" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="conversation_id" id="conversationId" value="<?php echo $convId; ?>">
                    <input type="file" id="chatFileInput" name="attachments[]" multiple class="d-none" accept=".jpg,.jpeg,.png,.webp,.pdf,.docx,.txt,.zip">

                    <div class="d-flex align-items-end gap-2">
                        <!-- Attach File Button -->
                        <button type="button" class="btn btn-light border text-secondary px-3" id="btnTriggerFile" title="Attach Files">
                            <i class="bi bi-paperclip fs-5"></i>
                        </button>

                        <!-- Text Input -->
                        <div class="flex-grow-1 position-relative min-w-0">
                            <textarea id="chatTextInput" name="body" class="form-control" rows="1" placeholder="Type a message..." style="resize: none; max-height: 120px; font-size: 0.92rem;"></textarea>
                        </div>

                        <!-- Send Button -->
                        <button type="submit" class="btn btn-primary px-3 px-md-4 d-flex align-items-center gap-1" id="btnSendChat">
                            <i class="bi bi-send-fill"></i>
                            <span class="d-none d-sm-inline">Send</span>
                        </button>
                    </div>

                    <!-- Helper Notice -->
                    <div class="d-flex justify-content-between align-items-center mt-2 small text-muted gt-chat-helper-line" style="font-size: 0.72rem;">
                        <span class="text-truncate"><i class="bi bi-paperclip"></i> Max 5 files · Up to <?php echo htmlspecialchars($max_file_size_formatted, ENT_QUOTES, 'UTF-8'); ?> (JPG, PNG, WEBP, PDF, DOCX, TXT, ZIP)</span>
                    </div>
                </form>
            </div>
                </div><!-- /#primaryChatPanel -->

                <!-- Co-Supervisor Restricted Info Panel (separate from Primary chat; no messages leaked) -->
                <div class="gt-sup-wa-restricted-panel d-none" id="coSupRestrictedPanel">
                    <div class="chat-header d-none d-lg-block">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <span class="gt-sup-wa-avatar gt-sup-wa-avatar--cosup" id="coSupHeadAvatar">C</span>
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                        <span class="gt-sup-role-badge gt-sup-role-cosup" id="coSupHeadRole">Co-Supervisor</span>
                                        <span class="badge bg-light text-secondary border px-2 py-0 font-monospace" id="coSupHeadGroup"></span>
                                    </div>
                                    <h5 class="fw-bold text-dark mb-0" id="coSupHeadName">Co-Supervisor</h5>
                                    <div class="small text-muted" id="coSupHeadMeta"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="gt-sup-wa-restricted-body">
                        <div class="gt-sup-wa-empty-icon mb-3">
                            <i class="bi bi-shield-lock" aria-hidden="true"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-2" id="coSupEmptyTitle">Direct Private Chat Unavailable</h6>
                        <p class="text-secondary small mb-3" style="max-width: 440px;" id="coSupEmptyReason">
                            Under the current GradTrack communication policy, direct private messaging is restricted to your assigned Primary Supervisor. Co-Supervisors cannot access this private channel.
                        </p>
                        <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnSwitchToPrimary">
                            <i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Back to Primary Supervisor
                        </button>
                    </div>
                </div>
            </section>
        </div><!-- /#gtSupWaShell -->
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    let conversationId = <?php echo $convId; ?>;
    const currentUserId = <?php echo $currentUserId; ?>;
    const maxAttachments = <?php echo (int)$max_attachments; ?>;
    const maxBytesPerFile = <?php echo (int)$effective_max_file_size; ?>;
    const baseUrl = '<?php echo $baseUrl; ?>';

    const container = document.getElementById('chatMessagesContainer');
    const messagesList = document.getElementById('messagesList');
    const emptyState = document.getElementById('emptyChatState');
    const sendForm = document.getElementById('chatSendForm');
    const textInput = document.getElementById('chatTextInput');
    const fileInput = document.getElementById('chatFileInput');
    const btnTriggerFile = document.getElementById('btnTriggerFile');
    const attachmentPreview = document.getElementById('attachmentPreviewContainer');
    const btnSend = document.getElementById('btnSendChat');
    const csrfToken = document.getElementById('csrfToken').value;
    const btnLoadEarlier = document.getElementById('btnLoadEarlier');
    const loadEarlierContainer = document.getElementById('loadEarlierContainer');

    let oldestMessageId = <?php echo (int)($oldest_message_id ?? 0); ?>;
    let newestMessageId = <?php echo (int)($newest_message_id ?? 0); ?>;
    let isPolling = false;
    let isSending = false;
    let selectedFiles = [];

    function scrollToBottom(smooth = false) {
        container.scrollTo({
            top: container.scrollHeight,
            behavior: smooth ? 'smooth' : 'auto'
        });
    }

    // Mobile-only viewport & keyboard layout binding (cleaned up on page exit)
    const chatPageEl = document.getElementById('gtStuSupChatPage');
    const mobileMq = window.matchMedia('(max-width: 767.98px)');

    function applyMobileViewportLayout() {
        if (!chatPageEl) return;
        if (!mobileMq.matches) {
            document.documentElement.classList.remove('gt-stu-chat-lock');
            document.body.classList.remove('gt-stu-chat-lock');
            chatPageEl.style.removeProperty('--gt-chat-bottom');
            chatPageEl.style.removeProperty('--gt-chat-height');
            return;
        }
        document.documentElement.classList.add('gt-stu-chat-lock');
        document.body.classList.add('gt-stu-chat-lock');

        const vv = window.visualViewport;
        const appHeaderH = 54;
        if (vv) {
            const keyboardInset = Math.max(0, window.innerHeight - vv.height - vv.offsetTop);
            const keyboardOpen = keyboardInset > 120;
            if (keyboardOpen) {
                chatPageEl.style.setProperty('--gt-chat-bottom', '0px');
                chatPageEl.style.setProperty('--gt-chat-height', Math.max(220, vv.height - appHeaderH) + 'px');
            } else {
                chatPageEl.style.setProperty('--gt-chat-bottom', 'calc(64px + env(safe-area-inset-bottom, 0px))');
                chatPageEl.style.removeProperty('--gt-chat-height');
            }
        } else {
            chatPageEl.style.setProperty('--gt-chat-bottom', 'calc(64px + env(safe-area-inset-bottom, 0px))');
            chatPageEl.style.removeProperty('--gt-chat-height');
        }
    }

    applyMobileViewportLayout();
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', applyMobileViewportLayout);
        window.visualViewport.addEventListener('scroll', applyMobileViewportLayout);
    }
    window.addEventListener('resize', applyMobileViewportLayout);
    window.addEventListener('orientationchange', applyMobileViewportLayout);
    window.addEventListener('pagehide', function () {
        document.documentElement.classList.remove('gt-stu-chat-lock');
        document.body.classList.remove('gt-stu-chat-lock');
    });

    scrollToBottom(false);

    textInput.addEventListener('input', function () {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });

    textInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendForm.dispatchEvent(new Event('submit'));
        }
    });

    btnTriggerFile.addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', function () {
        const newFiles = Array.from(this.files);
        for (const file of newFiles) {
            if (selectedFiles.length >= maxAttachments) {
                window.showGradTrackToast(`You can attach a maximum of ${maxAttachments} files per message.`, 'info');
                break;
            }
            if (file.size > maxBytesPerFile) {
                window.showGradTrackToast(`File "${file.name}" exceeds the maximum allowed size.`, 'error');
                continue;
            }
            selectedFiles.push(file);
        }
        fileInput.value = '';
        renderAttachmentChips();
    });

    function renderAttachmentChips() {
        attachmentPreview.innerHTML = '';
        if (selectedFiles.length === 0) {
            attachmentPreview.classList.add('d-none');
            return;
        }

        attachmentPreview.classList.remove('d-none');
        selectedFiles.forEach((file, index) => {
            const chip = document.createElement('div');
            chip.className = 'attachment-chip';
            chip.innerHTML = `
                <i class="bi bi-file-earmark"></i>
                <span class="text-truncate" style="max-width: 140px;">${escapeHtml(file.name)}</span>
                <button type="button" class="btn-remove" data-index="${index}" title="Remove attachment" aria-label="Remove attachment"><i class="bi bi-x-circle-fill" aria-hidden="true"></i></button>
            `;
            chip.querySelector('.btn-remove').addEventListener('click', function () {
                selectedFiles.splice(index, 1);
                renderAttachmentChips();
            });
            attachmentPreview.appendChild(chip);
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // WhatsApp-Style Tick renderer
    function renderTickHtml(tickStatus, msgId) {
        if (!tickStatus) return '';
        let icon = '';
        let title = 'Sent';
        if (tickStatus === 'seen') {
            icon = '<i class="bi bi-check-all" style="color: #53bdeb !important; font-size: 1.15em;"></i>';
            title = 'Seen / Read';
        } else if (tickStatus === 'delivered') {
            icon = '<i class="bi bi-check-all" style="color: #94a3b8 !important; font-size: 1.15em;"></i>';
            title = 'Delivered';
        } else {
            icon = '<i class="bi bi-check" style="color: #94a3b8 !important; font-size: 1.15em;"></i>';
            title = 'Sent';
        }
        return `<span class="chat-tick-status ms-1" data-msg-id="${msgId}" title="${title}">${icon}</span>`;
    }

    // Dynamic real-time tick updater
    function updateMessageTicks(tickUpdates) {
        if (!tickUpdates || typeof tickUpdates !== 'object') return;
        for (const [msgId, status] of Object.entries(tickUpdates)) {
            const tickSpan = document.querySelector(`.chat-tick-status[data-msg-id="${msgId}"]`);
            if (tickSpan) {
                let icon = '';
                let title = 'Sent';
                if (status === 'seen') {
                    icon = '<i class="bi bi-check-all" style="color: #53bdeb !important; font-size: 1.15em;"></i>';
                    title = 'Seen / Read';
                } else if (status === 'delivered') {
                    icon = '<i class="bi bi-check-all" style="color: #94a3b8 !important; font-size: 1.15em;"></i>';
                    title = 'Delivered';
                } else {
                    icon = '<i class="bi bi-check" style="color: #94a3b8 !important; font-size: 1.15em;"></i>';
                    title = 'Sent';
                }
                if (tickSpan.getAttribute('title') !== title) {
                    tickSpan.setAttribute('title', title);
                    tickSpan.innerHTML = icon;
                }
            }
        }
    }

    function createMessageNode(msg) {
        const senderId = parseInt(msg.sender_user_id || msg.sender_id || 0, 10);
        const isMe = (senderId > 0 && senderId === currentUserId) || msg.is_mine === true;
        const row = document.createElement('div');
        row.className = `chat-message-row ${isMe ? 'chat-outgoing' : 'chat-incoming'}`;
        row.setAttribute('data-message-id', msg.id);

        let attachmentsHtml = '';
        if (msg.attachments && msg.attachments.length > 0) {
            attachmentsHtml = '<div class="chat-attachments-list">';
            msg.attachments.forEach(att => {
                if (att.is_image) {
                    attachmentsHtml += `
                        <div>
                            <a href="${escapeHtml(att.preview_url)}" target="_blank" title="View Image">
                                <img src="${escapeHtml(att.preview_url)}" class="chat-attachment-img-preview" alt="${escapeHtml(att.original_name)}" loading="lazy">
                            </a>
                            <div class="small mt-1 d-flex align-items-center gap-2">
                                <span class="text-truncate" style="max-width: 180px;">${escapeHtml(att.original_name)}</span>
                                <span class="opacity-75 font-monospace" style="font-size: 0.72rem;">(${escapeHtml(att.size_formatted)})</span>
                                <a href="${escapeHtml(att.download_url)}" class="${isMe ? 'text-white' : 'text-primary'}" title="Download"><i class="bi bi-download"></i></a>
                            </div>
                        </div>
                    `;
                } else {
                    const iconClass = att.is_pdf ? 'bi-file-earmark-pdf-fill text-danger fs-5' : (att.is_zip ? 'bi-file-earmark-zip-fill text-warning fs-5' : 'bi-file-earmark-text-fill text-secondary fs-5');
                    const previewBtn = att.is_pdf ? `
                        <a href="${escapeHtml(att.preview_url)}" target="_blank" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" title="Preview PDF">
                            <i class="bi bi-eye"></i>
                        </a>
                    ` : '';

                    attachmentsHtml += `
                        <div class="chat-attachment-card">
                            <i class="bi ${iconClass}"></i>
                            <div class="flex-grow-1 text-truncate">
                                <div class="fw-semibold text-truncate">${escapeHtml(att.original_name)}</div>
                                <div class="small opacity-75 font-monospace" style="font-size: 0.7rem;">${escapeHtml(att.size_formatted)}</div>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                ${previewBtn}
                                <a href="${escapeHtml(att.download_url)}" class="btn btn-sm ${isMe ? 'btn-light text-primary' : 'btn-outline-primary'} py-0 px-2" style="font-size: 0.72rem;" title="Download">
                                    <i class="bi bi-download"></i>
                                </a>
                            </div>
                        </div>
                    `;
                }
            });
            attachmentsHtml += '</div>';
        }

        const senderHeader = !isMe ? `
            <div class="chat-sender-header">
                <span class="badge badge-role-supervisor px-1 py-0" style="font-size: 0.68rem;">Supervisor</span>
                <span>${escapeHtml(msg.sender_name)}</span>
                <span class="sender-username">${escapeHtml(msg.sender_username)}</span>
            </div>
        ` : '';

        const textBody = msg.body ? `<div class="chat-text">${escapeHtml(msg.body).replace(/\n/g, '<br>')}</div>` : '';

        row.innerHTML = `
            <div class="chat-bubble">
                ${senderHeader}
                ${textBody}
                ${attachmentsHtml}
                <div class="chat-meta">
                    <span class="d-inline-flex align-items-center">
                        ${escapeHtml(msg.time_label || msg.time_formatted || '')}
                        ${isMe ? renderTickHtml(msg.tick_status || 'sent', msg.id) : ''}
                    </span>
                </div>
            </div>
        `;
        return row;
    }

    sendForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (isSending) return;

        const body = textInput.value.trim();
        if (body === '' && selectedFiles.length === 0) {
            textInput.focus();
            return;
        }

        isSending = true;
        btnSend.disabled = true;
        btnSend.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';

        const formData = new FormData();
        const csrfTokenEl = document.getElementById('csrfToken');
        const tokenVal = csrfTokenEl ? csrfTokenEl.value : '';
        formData.append('csrf_token', tokenVal);
        formData.append('conversation_id', conversationId);
        formData.append('body', body);
        selectedFiles.forEach(file => {
            formData.append('attachments[]', file);
        });

        try {
            const res = await fetch(`${baseUrl}/api/chat/send`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': tokenVal },
                body: formData
            });

            const data = await res.json();
            if (data.success && data.message) {
                textInput.value = '';
                textInput.style.height = 'auto';
                selectedFiles = [];
                renderAttachmentChips();
                if (emptyState) emptyState.classList.add('d-none');

                const msg = data.message;
                const msgId = parseInt(msg.id, 10);
                ensureDateSeparator(msg.date_label || 'Today');
                const existingNode = messagesList.querySelector(`[data-message-id="${msgId}"]`);
                if (!existingNode) {
                    const node = createMessageNode(msg);
                    messagesList.appendChild(node);
                }

                if (msgId > newestMessageId) {
                    newestMessageId = msgId;
                }
                scrollToBottom(true);
            } else {
                window.showGradTrackToast(data.error || 'Failed to send message.', 'error');
            }
        } catch (err) {
            console.error('Send error:', err);
            window.showGradTrackToast('An unexpected error occurred.', 'error');
        } finally {
            isSending = false;
            btnSend.disabled = false;
            btnSend.innerHTML = '<i class="bi bi-send-fill"></i> <span class="d-none d-sm-inline">Send</span>';
            textInput.focus();
        }
    });

    function ensureDateSeparator(dateLabel) {
        const separators = messagesList.querySelectorAll('.chat-date-separator');
        const last = separators[separators.length - 1];
        if (!last || last.getAttribute('data-date') !== dateLabel) {
            const sep = document.createElement('div');
            sep.className = 'chat-date-separator';
            sep.setAttribute('data-date', dateLabel);
            sep.innerHTML = `<span>${escapeHtml(dateLabel)}</span>`;
            messagesList.appendChild(sep);
        }
    }

    // Acknowledge delivery API
    async function markAsDelivered(lastId) {
        if (!lastId || lastId <= 0) return;
        try {
            const formData = new FormData();
            const csrfTokenEl = document.getElementById('csrfToken');
            const tokenVal = csrfTokenEl ? csrfTokenEl.value : '';
            formData.append('csrf_token', tokenVal);
            formData.append('conversation_id', conversationId);
            formData.append('last_message_id', lastId);

            await fetch(`${baseUrl}/api/chat/delivery`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': tokenVal },
                body: formData
            });
        } catch (e) {}
    }

    async function pollNewMessages() {
        if (document.hidden || isPolling) return;
        isPolling = true;

        try {
            const url = `${baseUrl}/api/chat/messages?conversation_id=${conversationId}&after_id=${newestMessageId}&limit=30`;
            const res = await fetch(url);
            if (!res.ok) throw new Error('Polling error');
            const result = await res.json();

            if (result.success && result.data) {
                // Update ticks for sent messages
                if (result.data.tick_updates) {
                    updateMessageTicks(result.data.tick_updates);
                }

                if (result.data.messages && result.data.messages.length > 0) {
                    if (emptyState) emptyState.classList.add('d-none');
                    const isNearBottom = (container.scrollHeight - container.scrollTop - container.clientHeight) < 150;

                    let hasIncoming = false;
                    result.data.messages.forEach(msg => {
                        const msgId = parseInt(msg.id, 10);
                        if (!messagesList.querySelector(`[data-message-id="${msgId}"]`)) {
                            ensureDateSeparator(msg.date_label || 'Today');
                            const node = createMessageNode(msg);
                            messagesList.appendChild(node);
                            if (msgId > newestMessageId) {
                                newestMessageId = msgId;
                            }
                            const senderId = parseInt(msg.sender_user_id || msg.sender_id || 0, 10);
                            if (senderId > 0 && senderId !== currentUserId) {
                                hasIncoming = true;
                            }
                        }
                    });

                    if (hasIncoming) {
                        markAsDelivered(newestMessageId);
                    }
                    markAsRead(newestMessageId);
                    if (isNearBottom) {
                        scrollToBottom(true);
                    }
                }
            }
        } catch (err) {
        } finally {
            isPolling = false;
        }
    }

    async function markAsRead(lastId) {
        if (!lastId || lastId <= 0) return;
        try {
            const formData = new FormData();
            const csrfTokenEl = document.getElementById('csrfToken');
            const tokenVal = csrfTokenEl ? csrfTokenEl.value : '';
            formData.append('csrf_token', tokenVal);
            formData.append('conversation_id', conversationId);
            formData.append('last_message_id', lastId);

            await fetch(`${baseUrl}/api/chat/read`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': tokenVal },
                body: formData
            });
        } catch (e) {}
    }

    if (btnLoadEarlier) {
        btnLoadEarlier.addEventListener('click', async function () {
            btnLoadEarlier.disabled = true;
            btnLoadEarlier.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';

            try {
                const url = `${baseUrl}/api/chat/messages?conversation_id=${conversationId}&before_id=${oldestMessageId}&limit=25`;
                const res = await fetch(url);
                const result = await res.json();

                if (result.success && result.data && result.data.messages) {
                    const olderMsgs = result.data.messages;
                    if (olderMsgs.length > 0) {
                        const previousHeight = container.scrollHeight;
                        const fragment = document.createDocumentFragment();

                        let lastDate = null;
                        olderMsgs.forEach(msg => {
                            if (msg.date_label !== lastDate) {
                                lastDate = msg.date_label;
                                const sep = document.createElement('div');
                                sep.className = 'chat-date-separator';
                                sep.setAttribute('data-date', msg.date_label);
                                sep.innerHTML = `<span>${escapeHtml(msg.date_label)}</span>`;
                                fragment.appendChild(sep);
                            }
                            fragment.appendChild(createMessageNode(msg));
                        });

                        messagesList.insertBefore(fragment, messagesList.firstChild);
                        oldestMessageId = parseInt(result.data.oldest_message_id);

                        const newHeight = container.scrollHeight;
                        container.scrollTop = newHeight - previousHeight;
                    }

                    if (!result.data.has_more) {
                        loadEarlierContainer.classList.add('d-none');
                    }
                }
            } catch (err) {
                console.error('Error loading history:', err);
            } finally {
                btnLoadEarlier.disabled = false;
                btnLoadEarlier.innerHTML = '<i class="bi bi-clock-history" aria-hidden="true"></i>';
            }
        });
    }

    
    // Expose live conversation switching hook so Primary & Co-Supervisor share this exact chat panel
    window.gtSwitchSupervisorConversation = async function (newConvId, supMeta) {
        newConvId = parseInt(newConvId, 10) || 0;
        if (newConvId <= 0) return;

        // Update conversation header cleanly
        const roleEl = document.getElementById('activeChatRoleBadge');
        const nameEl = document.getElementById('activeChatSupName');
        const metaEl = document.getElementById('activeChatSupMeta');
        const emptyTitle = document.getElementById('emptyChatTitle');
        const emptyDesc = document.getElementById('emptyChatDesc');
        const isPrimary = !!(supMeta && supMeta.isPrimary);

        if (roleEl) {
            roleEl.textContent = isPrimary ? 'Primary Supervisor' : 'Co-Supervisor';
            roleEl.className = isPrimary
                ? 'badge bg-primary-subtle text-primary border border-primary-subtle text-uppercase px-2 py-0'
                : 'badge bg-secondary-subtle text-secondary border border-secondary-subtle text-uppercase px-2 py-0';
        }
        if (nameEl && supMeta && supMeta.name) nameEl.textContent = supMeta.name;
        if (metaEl && supMeta) {
            metaEl.textContent = [supMeta.email, supMeta.dept].filter(Boolean).join(' · ');
        }
        if (emptyTitle) emptyTitle.textContent = 'No Messages Yet';
        if (emptyDesc && supMeta && supMeta.name) {
            emptyDesc.textContent = 'Send a message to start a private conversation with ' + supMeta.name + '.';
        }

        // Update active conversation state (no page reload)
        if (newConvId === conversationId && messagesList.children.length > 0) {
            return;
        }
        conversationId = newConvId;
        const convInput = sendForm ? sendForm.querySelector('input[name="conversation_id"]') : null;
        if (convInput) convInput.value = String(newConvId);

        oldestMessageId = 0;
        newestMessageId = 0;
        messagesList.innerHTML = '';
        if (emptyState) emptyState.classList.add('d-none');
        if (loadEarlierContainer) loadEarlierContainer.classList.add('d-none');

        try {
            const resp = await fetch(`${baseUrl}/api/chat/messages?conversation_id=${newConvId}&limit=35`);
            const result = await resp.json();
            if (conversationId !== newConvId) return; // stale response guard
            if (result.success && result.data) {
                const msgs = result.data.messages || [];
                if (msgs.length === 0) {
                    if (emptyState) emptyState.classList.remove('d-none');
                } else {
                    let lastDate = null;
                    msgs.forEach(function (m) {
                        if (m.date_label && m.date_label !== lastDate) {
                            lastDate = m.date_label;
                            const sep = document.createElement('div');
                            sep.className = 'chat-date-separator';
                            sep.setAttribute('data-date', lastDate);
                            sep.innerHTML = `<span>${escapeHtml(lastDate)}</span>`;
                            messagesList.appendChild(sep);
                        }
                        messagesList.appendChild(createMessageNode(m));
                    });
                    oldestMessageId = parseInt(result.data.oldest_message_id || 0, 10);
                    newestMessageId = parseInt(result.data.newest_message_id || 0, 10);
                    if (result.data.has_more && loadEarlierContainer) {
                        loadEarlierContainer.classList.remove('d-none');
                    }
                    scrollToBottom();
                    if (newestMessageId > 0) {
                        markAsRead(newestMessageId);
                    }
                }
            }
        } catch (err) {
            console.error('Error switching conversation:', err);
            if (emptyState) emptyState.classList.remove('d-none');
        }
    };
    setInterval(pollNewMessages, 3500);
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pageRoot = document.getElementById('gtStuSupChatPage');
    const waShell = document.getElementById('gtSupWaShell');
    const primaryPanel = document.getElementById('primaryChatPanel');
    const coSupPanel = document.getElementById('coSupRestrictedPanel');
    const placeholderPanel = document.getElementById('noChatSelectedPanel');
    const btnMobBack = document.getElementById('btnMobileBackToSupList');
    const btnSwitchPrimary = document.getElementById('btnSwitchToPrimary');
    const supItems = Array.from(document.querySelectorAll('.gt-sup-wa-item'));
    if (!waShell || !pageRoot || supItems.length === 0) return;

    const STORAGE_KEY = 'gt_stu_active_sup_' + <?php echo (int)$currentUserId; ?> + '_' + <?php echo (int)$groupId; ?>;
    const primaryKey = <?php echo json_encode($primarySupKey); ?>;

    function setMobileMode(mode) {
        const isChat = (mode === 'chat');
        pageRoot.classList.toggle('is-chat-mode', isChat);
        pageRoot.classList.toggle('is-list-mode', !isChat);
        waShell.classList.toggle('is-chat-mode', isChat);
        waShell.classList.toggle('is-list-mode', !isChat);
    }

    function updateMobileHeader(btn) {
        const name = btn.dataset.supName || 'Supervisor';
        const role = btn.dataset.supRole || 'Supervisor';
        const isPrimary = btn.dataset.supPrimary === '1';
        const av = document.getElementById('mobSupHeadAvatar');
        const nm = document.getElementById('mobSupHeadName');
        const rl = document.getElementById('mobSupHeadRole');
        const bg = document.getElementById('mobSupHeadBadge');
        if (av) {
            av.textContent = name.trim().charAt(0).toUpperCase() || 'S';
            av.classList.toggle('bg-indigo', isPrimary);
            av.classList.toggle('bg-secondary', !isPrimary);
        }
        if (nm) nm.textContent = name;
        if (rl) rl.textContent = role;
        if (bg) {
            bg.textContent = isPrimary ? 'Primary' : 'Co-Sup';
            bg.className = isPrimary
                ? 'badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 small'
                : 'badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 small';
        }
    }

    function selectSupervisor(btn, enterChatOnMobile) {
        if (!btn) return;
        supItems.forEach(function (el) {
            const active = (el === btn);
            el.classList.toggle('active', active);
            el.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        const key = btn.dataset.supKey || primaryKey;
        const canMsg = btn.dataset.supCanMsg === '1';
        updateMobileHeader(btn);
        if (placeholderPanel) placeholderPanel.classList.add('d-none');

        if (canMsg) {
            if (primaryPanel) primaryPanel.classList.remove('d-none');
            if (coSupPanel) coSupPanel.classList.add('d-none');
            const targetConvId = parseInt(btn.dataset.supConvId || '0', 10);
            if (targetConvId > 0 && typeof window.gtSwitchSupervisorConversation === 'function') {
                window.gtSwitchSupervisorConversation(targetConvId, {
                    isPrimary: btn.dataset.supPrimary === '1',
                    name: btn.dataset.supName || 'Supervisor',
                    email: btn.dataset.supEmail || '',
                    dept: btn.dataset.supDept || 'Faculty',
                });
            }
            window.gtActiveSupervisorKey = key;
            // Clear unread badge visually for opened active primary conversation
            const unreadEl = btn.querySelector('.gt-sup-wa-unread');
            if (unreadEl) {
                unreadEl.textContent = '0';
                unreadEl.classList.add('d-none');
            }
        } else {
            if (primaryPanel) primaryPanel.classList.add('d-none');
            if (coSupPanel) coSupPanel.classList.remove('d-none');
            const name = btn.dataset.supName || 'Co-Supervisor';
            const email = btn.dataset.supEmail || '';
            const dept = btn.dataset.supDept || 'Faculty';
            const cls = btn.dataset.supClass || '';
            const grp = btn.dataset.supGroup || '';
            const reason = btn.dataset.supReason || '';

            const cAv = document.getElementById('coSupHeadAvatar');
            const cNm = document.getElementById('coSupHeadName');
            const cGrp = document.getElementById('coSupHeadGroup');
            const cMeta = document.getElementById('coSupHeadMeta');
            const cReason = document.getElementById('coSupEmptyReason');
            if (cAv) cAv.textContent = name.trim().charAt(0).toUpperCase() || 'C';
            if (cNm) cNm.textContent = name;
            if (cGrp) cGrp.textContent = grp;
            if (cMeta) cMeta.textContent = [email, dept, cls].filter(Boolean).join(' · ');
            if (cReason && reason) cReason.textContent = reason;
        }

        try {
            if (window.sessionStorage) sessionStorage.setItem(STORAGE_KEY, key);
        } catch (e) {}

        if (enterChatOnMobile && window.innerWidth < 992) {
            setMobileMode('chat');
        }
    }

    supItems.forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectSupervisor(btn, true);
        });
    });

    if (btnMobBack) {
        btnMobBack.addEventListener('click', function () {
            setMobileMode('list');
        });
    }

    if (btnSwitchPrimary) {
        btnSwitchPrimary.addEventListener('click', function () {
            const pBtn = supItems.find(function (el) { return el.dataset.supKey === primaryKey; }) || supItems[0];
            selectSupervisor(pBtn, window.innerWidth < 992);
        });
    }

    // Do NOT auto-open any conversation on initial load — show clean placeholder on desktop, list on mobile
    supItems.forEach(function (el) {
        el.classList.remove('active');
        el.setAttribute('aria-selected', 'false');
    });
    if (placeholderPanel) placeholderPanel.classList.remove('d-none');
    if (primaryPanel) primaryPanel.classList.add('d-none');
    if (coSupPanel) coSupPanel.classList.add('d-none');
    if (window.innerWidth < 992) {
        setMobileMode('list');
    }

    // WhatsApp Web-style Escape key: close active chat and return to placeholder/list without leaving the page
    function closeActiveChat() {
        supItems.forEach(function (el) {
            el.classList.remove('active');
            el.setAttribute('aria-selected', 'false');
        });
        if (primaryPanel) primaryPanel.classList.add('d-none');
        if (coSupPanel) coSupPanel.classList.add('d-none');
        if (placeholderPanel) placeholderPanel.classList.remove('d-none');
        window.gtActiveSupervisorKey = '';
        try {
            if (window.sessionStorage) sessionStorage.removeItem(STORAGE_KEY);
        } catch (e) {}
        if (window.innerWidth < 992) {
            setMobileMode('list');
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        // Let open Bootstrap modals handle Escape first
        if (document.querySelector('.modal.show')) return;
        const hasOpenChat = (primaryPanel && !primaryPanel.classList.contains('d-none')) ||
            (coSupPanel && !coSupPanel.classList.contains('d-none'));
        if (!hasOpenChat) return;
        if (document.activeElement && typeof document.activeElement.blur === 'function') {
            document.activeElement.blur();
        }
        closeActiveChat();
    });

    // Live-sync left conversation preview & timestamp with the latest message in the active chat
    const messagesListEl = document.getElementById('messagesList');
    if (messagesListEl && window.MutationObserver) {
        const observer = new MutationObserver(function () {
            const curKey = window.gtActiveSupervisorKey || primaryKey;
            const previewEl = document.querySelector('[data-sup-preview="' + curKey + '"]');
            const timeEl = document.querySelector('[data-sup-time="' + curKey + '"]');
            const rows = messagesListEl.querySelectorAll('.chat-message-row');
            if (!rows.length) return;
            const lastRow = rows[rows.length - 1];
            const isOut = lastRow.classList.contains('chat-outgoing');
            const txtEl = lastRow.querySelector('.chat-text');
            const tsEl = lastRow.querySelector('.chat-timestamp');
            if (previewEl) {
                const rawTxt = txtEl ? txtEl.textContent.trim().replace(/\s+/g, ' ') : '';
                if (rawTxt) {
                    previewEl.textContent = (isOut ? 'You: ' : '') + rawTxt;
                } else if (lastRow.querySelector('.chat-attachments-list')) {
                    previewEl.textContent = isOut ? 'You sent an attachment' : 'Sent an attachment';
                }
            }
            if (timeEl && tsEl) {
                const tm = tsEl.textContent.trim();
                if (tm) timeEl.textContent = tm;
            }
        });
        observer.observe(messagesListEl, { childList: true });
    }
});
</script>
