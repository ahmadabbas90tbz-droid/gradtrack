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
?>

<div class="row justify-content-center py-2">
    <div class="col-12 col-xl-11">
        <!-- Header Navigation -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <?php echo smart_back_button($baseUrl . '/supervisor/messages'); ?>
            </div>
            <div>
                <span class="badge bg-light text-secondary border px-3 py-2 small">
                    <i class="bi bi-shield-check text-success me-1"></i> Authorized Supervision Channel
                </span>
            </div>
        </div>

        <!-- Main Chat Window Card -->
        <div class="chat-window-card">
            <!-- Header -->
            <div class="chat-header">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-inline-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: #e0f2fe; color: #0284c7; border-radius: 12px; font-weight: 700; font-size: 1.25rem;">
                            <i class="bi bi-chat-dots-fill"></i>
                        </div>
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-primary font-monospace"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($isSolo): ?>
                                    <span class="badge bg-primary text-white border font-monospace" style="font-size: 0.72rem;">
                                        <i class="bi bi-person-fill text-white me-1"></i>Solo Student: <?php echo htmlspecialchars($leader['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark border font-monospace" style="font-size: 0.72rem;">
                                        <i class="bi bi-star-fill text-dark me-1"></i>Leader: <?php echo htmlspecialchars($leader['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($leader['username'])): ?>
                                    <span class="small font-monospace text-muted">@<?php echo htmlspecialchars($leader['username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </div>
                            <h5 class="fw-bold text-dark mb-0">
                                <?php echo htmlspecialchars($group['project_title'] ?? $group['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                            </h5>
                            <div class="small text-muted">
                                <?php echo htmlspecialchars($group['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?>
                                <?php if (!empty($leader['roll_no'])): ?>
                                    · <?php echo $isSolo ? 'Student Roll:' : 'Leader Roll:'; ?> <span class="font-monospace text-dark"><?php echo htmlspecialchars($leader['roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                                · Email: <span class="text-dark"><?php echo htmlspecialchars($leader['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="text-md-end">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $groupId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3">
                            <i class="bi bi-folder2-open me-1"></i> <?php echo $isSolo ? 'Project Profile' : 'Group Profile'; ?>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Messages Scrollable Body -->
            <div class="chat-messages-container" id="chatMessagesContainer">
                <!-- Lazy Load Older Messages Button -->
                <div id="loadEarlierContainer" class="text-center py-1 <?php echo !empty($has_more) ? '' : 'd-none'; ?>">
                    <button type="button" class="btn btn-sm btn-outline-secondary px-3 rounded-pill" id="btnLoadEarlier">
                        <i class="bi bi-clock-history me-1"></i> Load earlier messages
                    </button>
                </div>

                <!-- Empty State -->
                <div id="emptyChatState" class="text-center py-5 my-auto <?php echo empty($messages) ? '' : 'd-none'; ?>">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light text-primary rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-chat-left-text fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">No Messages Yet</h6>
                    <p class="text-muted small mb-0">Send an initial message to the Group Leader to begin discussion on this project.</p>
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
                                    <?php if ($isSolo): ?>
                                        <span class="badge bg-primary text-white border px-1 py-0" style="font-size: 0.68rem;">Solo Student</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark border px-1 py-0" style="font-size: 0.68rem;">Group Leader</span>
                                    <?php endif; ?>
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
                        <div class="flex-grow-1 position-relative">
                            <textarea id="chatTextInput" name="body" class="form-control" rows="1" placeholder="Type a response or guidance to the group leader... (Press Enter to send, Shift+Enter for new line)" style="resize: none; max-height: 120px; font-size: 0.92rem;"></textarea>
                        </div>

                        <!-- Send Button -->
                        <button type="submit" class="btn btn-primary px-3 px-md-4 d-flex align-items-center gap-1" id="btnSendChat">
                            <i class="bi bi-send-fill"></i>
                            <span class="d-none d-sm-inline">Send</span>
                        </button>
                    </div>

                    <!-- Helper Notice -->
                    <div class="d-flex justify-content-between align-items-center mt-2 small text-muted" style="font-size: 0.72rem;">
                        <span><i class="bi bi-paperclip"></i> Max 5 files per message · Up to <?php echo htmlspecialchars($max_file_size_formatted, ENT_QUOTES, 'UTF-8'); ?> per file (JPG, PNG, WEBP, PDF, DOCX, TXT, ZIP)</span>
                    </div>
                </form>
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

        const isSoloProject = <?php echo $isSolo ? 'true' : 'false'; ?>;
        const roleBadgeHtml = isSoloProject
            ? '<span class="badge bg-primary text-white border px-1 py-0" style="font-size: 0.68rem;">Solo Student</span>'
            : '<span class="badge bg-warning text-dark border px-1 py-0" style="font-size: 0.68rem;">Group Leader</span>';
        const senderHeader = !isMe ? `
            <div class="chat-sender-header">
                ${roleBadgeHtml}
                <span>${escapeHtml(msg.sender_name)}</span>
                <span class="sender-username">${escapeHtml(msg.sender_username)}</span>
                ${msg.sender_roll_no ? `<span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.68rem;">${escapeHtml(msg.sender_roll_no)}</span>` : ''}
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
            btnLoadEarlier.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Loading...';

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
                btnLoadEarlier.innerHTML = '<i class="bi bi-clock-history me-1"></i> Load earlier messages';
            }
        });
    }

    setInterval(pollNewMessages, 3500);
});
</script>
