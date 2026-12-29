<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$currentUserId = (int)$user['id'];
$convId = (int)$conversation['id'];
$groupId = (int)$group['id'];
?>

<div class="row justify-content-center py-2 gt-comm-shell">
    <div class="col-12 col-xl-11 gt-comm-col">
        <!-- Mobile Focused Chat Header (Screen 8 Reference) -->
        <div class="d-flex align-items-center justify-content-between p-2 mb-2 bg-white rounded-3 border shadow-sm d-md-none">
            <div class="d-flex align-items-center gap-2">
                <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/student/messages'), ENT_QUOTES, 'UTF-8'); ?>" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-light border rounded-circle p-2 d-inline-flex align-items-center justify-content-center text-dark gt-smart-back-btn" style="width: 36px; height: 36px;" aria-label="Back to Messages">
                    <i class="bi bi-arrow-left"></i>
                </a>
                <div class="gt-chat-avatar-stacked flex-shrink-0" style="width: 38px; height: 38px; font-size: 0.95rem;">
                    <i class="bi bi-people-fill"></i>
                </div>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate lh-sm" style="max-width: 170px;">
                        FYP Group Discussion
                    </div>
                    <div class="small text-secondary" style="font-size: 0.72rem;">
                        <?php echo count($members); ?> Members
                    </div>
                </div>
            </div>
            <div>
                <button type="button" class="btn btn-sm btn-light border rounded-circle text-primary" data-bs-toggle="modal" data-bs-target="#groupInfoModal" aria-label="Conversation Info">
                    <i class="bi bi-info-circle-fill"></i>
                </button>
            </div>
        </div>

        <!-- Main Chat Window Card -->
        <div class="chat-window-card">
            <!-- Group Chat Header (Desktop & Tablet Only) -->
            <div class="chat-header d-none d-md-block">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge bg-primary text-uppercase px-2 py-1 font-monospace"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="badge bg-light text-dark border px-2 py-1">
                                <i class="bi bi-people me-1"></i> <?php echo count($members); ?> Members
                            </span>
                            <span class="badge bg-light text-muted border px-2 py-1">
                                <?php echo htmlspecialchars($group['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <h5 class="fw-bold text-dark mb-0">
                            <?php echo htmlspecialchars($group['project_title'] ?? $group['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                        </h5>
                    </div>

                    <!-- Participant Pills -->
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <span class="small text-muted me-1 d-none d-sm-inline">Participants:</span>
                        <?php foreach ($members as $m): ?>
                            <?php $isSelf = ((int)$m['id'] === $currentUserId); ?>
                            <span class="badge <?php echo $m['is_leader'] ? 'bg-warning text-dark border' : ($isSelf ? 'bg-primary-subtle text-primary border' : 'bg-light text-secondary border'); ?> px-2 py-1" style="font-size: 0.76rem;" title="<?php echo htmlspecialchars($m['name'] . ' (' . ($m['roll_no'] ?? '') . ')', ENT_QUOTES, 'UTF-8'); ?>">
                                <?php if ($m['is_leader']): ?><i class="bi bi-star-fill text-dark me-1" style="font-size: 0.65rem;"></i><?php endif; ?>
                                <?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?>
                                <span class="font-monospace ms-1 opacity-75">@<?php echo htmlspecialchars($m['username'] ?? 'user', ENT_QUOTES, 'UTF-8'); ?></span>
                            </span>
                        <?php endforeach; ?>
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
                        <i class="bi bi-chat-dots fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">Group Conversation Started</h6>
                    <p class="text-muted small mb-0">No messages yet. Send a message or share documents with your project group.</p>
                </div>

                <!-- Initial Messages Stream -->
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
                                    <span><?php echo htmlspecialchars($msg['sender_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="sender-username"><?php echo htmlspecialchars($msg['sender_username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if (!empty($msg['sender_roll_no'])): ?>
                                        <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.68rem;"><?php echo htmlspecialchars($msg['sender_roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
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
                                                <a href="<?php echo htmlspecialchars($att['preview_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" title="View Full Image">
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

                            <div class="chat-meta d-flex align-items-center justify-content-between gap-2 mt-1">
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
                                <div class="d-flex align-items-center gap-1">
                                    <?php if ($isMe): ?>
                                        <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted btn-msg-info" data-msg-id="<?php echo (int)$msg['id']; ?>" title="Message Info">
                                            <i class="bi bi-info-circle" style="font-size: 0.78rem;"></i>
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted btn-reply-msg" data-msg-id="<?php echo (int)$msg['id']; ?>" data-sender="<?php echo htmlspecialchars($msg['sender_name'], ENT_QUOTES, 'UTF-8'); ?>" data-body="<?php echo htmlspecialchars(mb_substr($msg['body'] ?? '', 0, 60), ENT_QUOTES, 'UTF-8'); ?>" title="Reply to this message">
                                        <i class="bi bi-reply-fill"></i> <span style="font-size: 0.7rem;">Reply</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Footer Message Input Area -->
            <div class="chat-footer">
                <!-- Active Reply Banner -->
                <div id="replyBanner" class="d-none mb-2 p-2 px-3 bg-light border-start border-3 border-primary rounded d-flex justify-content-between align-items-center">
                    <div class="small text-truncate">
                        <i class="bi bi-reply-fill text-primary me-1"></i>
                        Replying to <strong id="replySenderName" class="text-dark">User</strong>: 
                        <span id="replyPreviewText" class="text-muted fst-italic">...</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none p-0 ms-2" id="btnCancelReply" title="Cancel Reply" aria-label="Cancel Reply"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>

                <!-- Selected Attachments Preview Strip -->
                <div id="attachmentPreviewContainer" class="d-flex flex-wrap gap-2 mb-2 d-none"></div>

                <!-- Input Form -->
                <form id="chatSendForm" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" id="csrfToken" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="conversation_id" id="conversationId" value="<?php echo $convId; ?>">
                    <input type="hidden" name="reply_to_id" id="replyToId" value="">
                    <input type="file" id="chatFileInput" name="attachments[]" multiple class="d-none" accept=".jpg,.jpeg,.png,.webp,.pdf,.docx,.txt,.zip">

                    <div class="d-flex align-items-end gap-2">
                        <!-- Attach File Button -->
                        <button type="button" class="btn btn-light border text-secondary px-3" id="btnTriggerFile" title="Attach Files (Images, PDF, DOCX, ZIP)">
                            <i class="bi bi-paperclip fs-5"></i>
                        </button>

                        <!-- Text Input -->
                        <div class="flex-grow-1 position-relative">
                            <textarea id="chatTextInput" name="body" class="form-control" rows="1" placeholder="Type a message to your FYP group... (Press Enter to send, Shift+Enter for new line)" style="resize: none; max-height: 120px; font-size: 0.92rem;"></textarea>
                        </div>

                        <!-- Send Button -->
                        <button type="submit" class="btn btn-primary px-3 px-md-4 d-flex align-items-center gap-1" id="btnSendChat">
                            <i class="bi bi-send-fill"></i>
                            <span class="d-none d-sm-inline">Send</span>
                        </button>
                    </div>

                    <!-- Helper Limit Notice -->
                    <div class="d-flex justify-content-between align-items-center mt-2 small text-muted" style="font-size: 0.72rem;">
                        <span><i class="bi bi-paperclip"></i> Max 5 files per message (JPG, PNG, WEBP, PDF, DOCX, TXT, ZIP) · Up to <?php echo htmlspecialchars($max_file_size_formatted, ENT_QUOTES, 'UTF-8'); ?> per file</span>
                        <span id="charCountNotice" class="d-none">0 chars</span>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Message Info Modal -->
<div class="modal fade" id="messageInfoModal" tabindex="-1" aria-labelledby="messageInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header border-bottom pb-2">
                <h6 class="modal-title fw-bold" id="messageInfoModalLabel">
                    <i class="bi bi-info-circle-fill text-primary me-2"></i>Message Info
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="messageInfoModalBody">
                <div class="text-center py-4 text-muted">
                    <span class="spinner-border spinner-border-sm me-2"></span>Loading message info...
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const conversationId = <?php echo $convId; ?>;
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
    const btnLoadEarlier = document.getElementById('btnLoadEarlier');
    const loadEarlierContainer = document.getElementById('loadEarlierContainer');
    const replyBanner = document.getElementById('replyBanner');
    const replySenderName = document.getElementById('replySenderName');
    const replyPreviewText = document.getElementById('replyPreviewText');
    const replyToIdInput = document.getElementById('replyToId');
    const btnCancelReply = document.getElementById('btnCancelReply');

    let oldestMessageId = <?php echo (int)($oldest_message_id ?? 0); ?>;
    let newestMessageId = <?php echo (int)($newest_message_id ?? 0); ?>;
    let isPolling = false;
    let isSending = false;
    let selectedFiles = [];

    function setReplyContext(msgId, senderName, bodyPreview) {
        if (!replyToIdInput) return;
        replyToIdInput.value = msgId;
        if (replySenderName) replySenderName.textContent = senderName;
        if (replyPreviewText) replyPreviewText.textContent = bodyPreview || 'attachment';
        if (replyBanner) replyBanner.classList.remove('d-none');
        textInput.focus();
    }

    function clearReplyContext() {
        if (replyToIdInput) replyToIdInput.value = '';
        if (replyBanner) replyBanner.classList.add('d-none');
    }

    if (btnCancelReply) {
        btnCancelReply.addEventListener('click', clearReplyContext);
    }

    if (messagesList) {
        messagesList.addEventListener('click', function(e) {
            const btn = e.target.closest('.btn-reply-msg');
            if (btn) {
                const msgId = btn.getAttribute('data-msg-id');
                const sender = btn.getAttribute('data-sender');
                const body = btn.getAttribute('data-body');
                setReplyContext(msgId, sender, body);
            }
        });
    }

    // Scroll chat to bottom
    function scrollToBottom(smooth = false) {
        container.scrollTo({
            top: container.scrollHeight,
            behavior: smooth ? 'smooth' : 'auto'
        });
    }

    // Scroll to bottom on initial load
    scrollToBottom(false);

    // Auto-resize textarea
    textInput.addEventListener('input', function () {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });

    // Enter to send, Shift+Enter for newline
    textInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendForm.dispatchEvent(new Event('submit'));
        }
    });

    // File selection trigger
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

    // Escape HTML helper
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

    // Render single message HTML element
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
                <span>${escapeHtml(msg.sender_name)}</span>
                <span class="sender-username">${escapeHtml(msg.sender_username)}</span>
                ${msg.sender_roll_no ? `<span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.68rem;">${escapeHtml(msg.sender_roll_no)}</span>` : ''}
            </div>
        ` : '';

        const textBody = msg.body ? `<div class="chat-text">${escapeHtml(msg.body).replace(/\n/g, '<br>')}</div>` : '';

        const replyBtn = `
            <div class="d-flex align-items-center gap-1">
                ${isMe ? `
                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted btn-msg-info" data-msg-id="${msg.id}" title="Message Info">
                        <i class="bi bi-info-circle" style="font-size: 0.78rem;"></i>
                    </button>
                ` : ''}
                <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted btn-reply-msg" data-msg-id="${msg.id}" data-sender="${escapeHtml(msg.sender_name)}" data-body="${escapeHtml((msg.body || '').substring(0, 60))}" title="Reply to this message">
                    <i class="bi bi-reply-fill"></i> <span style="font-size: 0.7rem;">Reply</span>
                </button>
            </div>
        `;

        row.innerHTML = `
            <div class="chat-bubble">
                ${senderHeader}
                ${textBody}
                ${attachmentsHtml}
                <div class="chat-meta d-flex align-items-center justify-content-between gap-2 mt-1">
                    <span class="d-inline-flex align-items-center">
                        ${escapeHtml(msg.time_label || msg.time_formatted || '')}
                        ${isMe ? renderTickHtml(msg.tick_status || 'sent', msg.id) : ''}
                    </span>
                    ${replyBtn}
                </div>
            </div>
        `;
        return row;
    }

    // Submit Message Form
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
        if (replyToIdInput && replyToIdInput.value) {
            formData.append('reply_to_id', replyToIdInput.value);
        }
        selectedFiles.forEach(file => {
            formData.append('attachments[]', file);
        });

        try {
            const res = await fetch(`${baseUrl}/api/chat/send`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': tokenVal
                },
                body: formData
            });

            const data = await res.json();
            if (data.success && data.message) {
                // Clear input, reply context, and attachments
                textInput.value = '';
                textInput.style.height = 'auto';
                clearReplyContext();
                selectedFiles = [];
                renderAttachmentChips();
                if (emptyState) emptyState.classList.add('d-none');

                // Append sent message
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
            window.showGradTrackToast('An unexpected error occurred while sending your message.', 'error');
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

    // Real-Time AJAX Polling for New Messages & Ticks (pauses on hidden tabs)
    async function pollNewMessages() {
        if (document.hidden || isPolling) return;
        isPolling = true;

        try {
            const url = `${baseUrl}/api/chat/messages?conversation_id=${conversationId}&after_id=${newestMessageId}&limit=30`;
            const res = await fetch(url);
            if (!res.ok) throw new Error('Polling response not ok');
            const result = await res.json();

            if (result.success && result.data) {
                // Update ticks for sent messages
                if (result.data.tick_updates) {
                    updateMessageTicks(result.data.tick_updates);
                }

                if (result.data.messages && result.data.messages.length > 0) {
                    if (emptyState) emptyState.classList.add('d-none');

                    // Check if user is scrolled near bottom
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
                    // Mark read
                    markAsRead(newestMessageId);

                    if (isNearBottom) {
                        scrollToBottom(true);
                    }
                }
            }
        } catch (err) {
            // Silently retry on next tick
        } finally {
            isPolling = false;
        }
    }

    // Mark conversation read API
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

    // Lazy load earlier messages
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

                        // Preserve scroll position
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

    // Message Info Modal Handler
    const modalEl = document.getElementById('messageInfoModal');
    const msgInfoModal = modalEl ? new bootstrap.Modal(modalEl) : null;
    const msgInfoBody = document.getElementById('messageInfoModalBody');

    if (messagesList && modalEl) {
        messagesList.addEventListener('click', async function(e) {
            const btn = e.target.closest('.btn-msg-info');
            if (!btn) return;
            const msgId = btn.getAttribute('data-msg-id');
            if (!msgId) return;

            msgInfoBody.innerHTML = `
                <div class="text-center py-4 text-muted">
                    <span class="spinner-border spinner-border-sm me-2 text-primary"></span> Loading message info...
                </div>
            `;
            if (msgInfoModal) msgInfoModal.show();

            try {
                const res = await fetch(`${baseUrl}/api/chat/message-info?message_id=${encodeURIComponent(msgId)}`);
                const json = await res.json();
                if (!json.success || !json.data) {
                    msgInfoBody.innerHTML = `<div class="alert alert-danger py-2 mb-0 small">${escapeHtml(json.error || 'Unable to load message info.')}</div>`;
                    return;
                }

                const data = json.data;
                const msg = data.message || {};
                const readBy = data.read_by || [];
                const deliveredTo = data.delivered_to || [];
                const pending = data.pending || [];

                let html = `
                    <div class="p-2 mb-3 bg-light rounded border small">
                        <div class="fw-semibold text-truncate mb-1">${escapeHtml(msg.body || '(Attachment message)')}</div>
                        <div class="text-muted opacity-75" style="font-size: 0.72rem;">Sent: ${escapeHtml(msg.time_formatted || msg.time_label || '')}</div>
                    </div>
                `;

                // Read By Section
                html += `
                    <div class="mb-3">
                        <div class="d-flex align-items-center gap-1 text-primary fw-semibold small mb-2">
                            <i class="bi bi-check-all" style="color: #53bdeb !important; font-size: 1.2em;"></i>
                            <span>Read By (${readBy.length})</span>
                        </div>
                `;
                if (readBy.length === 0) {
                    html += `<div class="small text-muted ps-4 fst-italic">No group members have read this yet.</div>`;
                } else {
                    html += `<ul class="list-group list-group-flush small border-start border-2 border-info ms-3 ps-2">`;
                    readBy.forEach(u => {
                        html += `
                            <li class="list-group-item d-flex justify-content-between align-items-center py-1 px-1 bg-transparent">
                                <div>
                                    <span class="fw-medium text-dark">${escapeHtml(u.name)}</span>
                                    ${u.roll_number ? `<span class="badge bg-light text-secondary border font-monospace ms-1" style="font-size: 0.65rem;">${escapeHtml(u.roll_number)}</span>` : ''}
                                </div>
                                <span class="text-muted font-monospace" style="font-size: 0.72rem;">${escapeHtml(u.read_at_formatted || u.read_at)}</span>
                            </li>
                        `;
                    });
                    html += `</ul>`;
                }
                html += `</div>`;

                // Delivered To Section
                html += `
                    <div class="mb-3">
                        <div class="d-flex align-items-center gap-1 text-secondary fw-semibold small mb-2">
                            <i class="bi bi-check-all" style="color: #94a3b8 !important; font-size: 1.2em;"></i>
                            <span>Delivered To (${deliveredTo.length})</span>
                        </div>
                `;
                if (deliveredTo.length === 0) {
                    html += `<div class="small text-muted ps-4 fst-italic">No remaining members pending read.</div>`;
                } else {
                    html += `<ul class="list-group list-group-flush small border-start border-2 border-secondary ms-3 ps-2">`;
                    deliveredTo.forEach(u => {
                        html += `
                            <li class="list-group-item d-flex justify-content-between align-items-center py-1 px-1 bg-transparent">
                                <div>
                                    <span class="fw-medium text-dark">${escapeHtml(u.name)}</span>
                                    ${u.roll_number ? `<span class="badge bg-light text-secondary border font-monospace ms-1" style="font-size: 0.65rem;">${escapeHtml(u.roll_number)}</span>` : ''}
                                </div>
                                <span class="text-muted font-monospace" style="font-size: 0.72rem;">${escapeHtml(u.delivered_at_formatted || u.delivered_at)}</span>
                            </li>
                        `;
                    });
                    html += `</ul>`;
                }
                html += `</div>`;

                // Pending Section
                if (pending.length > 0) {
                    html += `
                        <div>
                            <div class="d-flex align-items-center gap-1 text-muted fw-semibold small mb-2">
                                <i class="bi bi-check" style="color: #94a3b8 !important; font-size: 1.2em;"></i>
                                <span>Not Yet Delivered (${pending.length})</span>
                            </div>
                            <ul class="list-group list-group-flush small border-start border-2 border-light ms-3 ps-2">
                    `;
                    pending.forEach(u => {
                        html += `
                            <li class="list-group-item d-flex justify-content-between align-items-center py-1 px-1 bg-transparent">
                                <div>
                                    <span class="text-muted">${escapeHtml(u.name)}</span>
                                    ${u.roll_number ? `<span class="badge bg-light text-secondary border font-monospace ms-1" style="font-size: 0.65rem;">${escapeHtml(u.roll_number)}</span>` : ''}
                                </div>
                                <span class="badge bg-light text-muted border" style="font-size: 0.65rem;">Pending</span>
                            </li>
                        `;
                    });
                    html += `</ul></div>`;
                }

                msgInfoBody.innerHTML = html;
            } catch (err) {
                msgInfoBody.innerHTML = `<div class="alert alert-danger py-2 mb-0 small">Failed to load message info.</div>`;
            }
        });
    }

    // Polling interval: every 3.5 seconds
    setInterval(pollNewMessages, 3500);
});
</script>

<!-- Mobile Group Info Modal (Screen 8 Reference) -->
<div class="modal fade" id="groupInfoModal" tabindex="-1" aria-labelledby="groupInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h6 class="modal-title fw-bold text-dark" id="groupInfoModalLabel">
                    <i class="bi bi-info-circle me-1 text-primary"></i> FYP Group Information
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <div class="small text-secondary">Group Code</div>
                    <div class="fw-bold font-monospace text-primary"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="mb-3">
                    <div class="small text-secondary">Project Title</div>
                    <div class="fw-semibold text-dark small"><?php echo htmlspecialchars($group['project_title'] ?? $group['group_code'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="mb-2">
                    <div class="small text-secondary mb-1">Participants (<?php echo count($members); ?>):</div>
                    <div class="list-group list-group-flush border-top">
                        <?php foreach ($members as $m): ?>
                            <div class="list-group-item px-0 py-2 d-flex align-items-center justify-content-between small">
                                <div>
                                    <span class="fw-semibold text-dark"><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="text-muted ms-1"><?php echo htmlspecialchars($m['roll_no'] ?? ''); ?></span>
                                </div>
                                <?php if (!empty($m['is_leader'])): ?>
                                    <span class="badge bg-primary text-white">Leader</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border">Member</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
</div>
