<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$status = (string)$meeting['status'];
$notes = $meeting['notes'] ?? null;
$history = $meeting['history'] ?? [];
$canContactSupervisor = !empty($can_contact_supervisor);
$isSolo = !empty($is_solo);
$hasVisibleNotes = !empty($notes) && (
    !empty($notes['discussion_summary']) ||
    !empty($notes['progress_observations']) ||
    !empty($notes['next_steps']) ||
    !empty($notes['followup_instructions'])
);
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-10">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/student/meetings'); ?>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <span class="badge bg-<?php echo $status === 'cancelled' ? 'danger' : ($status === 'completed' ? 'success' : 'primary'); ?>-subtle text-<?php echo $status === 'cancelled' ? 'danger' : ($status === 'completed' ? 'success' : 'primary'); ?> border">
                        <?php echo htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><?php echo htmlspecialchars(ucfirst((string)$meeting['meeting_type']) . ' Meeting', ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if (!empty($meeting['department_name'])): ?>
                        <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($meeting['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                    <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($meeting['classes_display'] ?? ($meeting['class_name'] . ' (' . $meeting['class_code'] . ')'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($meeting['project_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <h3 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($meeting['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                <div class="small text-muted">
                    Supervisor: <strong><?php echo htmlspecialchars($meeting['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull;
                    Updated <?php echo date('M d, Y h:i A', strtotime($meeting['updated_at'])); ?> (PKT)
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <?php if ($status !== 'cancelled' && !empty($meeting['has_safe_url'])): ?>
                    <a href="<?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm fw-bold">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Join Meeting
                    </a>
                    <button type="button" class="btn btn-outline-secondary btn-sm gt-copy-link-btn gt-icon-util-btn" data-copy-url="<?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" title="Copy Meeting Link" aria-label="Copy Meeting Link">
                        <i class="bi bi-clipboard" aria-hidden="true"></i>
                    </button>
                <?php endif; ?>
                <?php if ($canContactSupervisor): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm">
                        <i class="bi bi-chat-left-text me-1"></i> Contact Supervisor
                    </a>
                <?php elseif (!$isSolo): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/group/chat', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-chat-dots me-1"></i> Group Chat
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($status === 'cancelled'): ?>
            <div class="alert alert-danger border-0 shadow-sm mb-4">
                <strong><i class="bi bi-x-octagon-fill me-1"></i> This meeting has been cancelled.</strong>
                <?php if (!empty($meeting['cancellation_reason'])): ?>
                    <div class="small mt-1">Reason: <?php echo nl2br(htmlspecialchars($meeting['cancellation_reason'], ENT_QUOTES, 'UTF-8')); ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="gt-card bg-white border rounded-3 shadow-sm p-4 mb-4">
            <h5 class="fw-bold text-dark mb-3"><i class="bi bi-calendar-event-fill text-primary me-2"></i>Meeting Details</h5>
            <table class="table table-sm table-borderless mb-3">
                <tr>
                    <th class="text-secondary" style="width: 32%;">Date:</th>
                    <td class="fw-semibold text-dark"><?php echo htmlspecialchars($meeting['day_date_formatted'], ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
                <tr>
                    <th class="text-secondary">Time &amp; Timezone:</th>
                    <td class="fw-semibold text-dark">
                        <?php echo htmlspecialchars($meeting['start_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php if (!empty($meeting['end_time_formatted'])): ?>
                            &ndash; <?php echo htmlspecialchars($meeting['end_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php elseif (!empty($meeting['duration_minutes'])): ?>
                            (<?php echo (int)$meeting['duration_minutes']; ?> mins)
                        <?php endif; ?>
                        <span class="badge bg-light text-secondary border ms-1"><?php echo htmlspecialchars($meeting['timezone_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
                <tr>
                    <th class="text-secondary">Meeting Type:</th>
                    <td><?php echo htmlspecialchars(ucfirst((string)$meeting['meeting_type']), ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
                <?php if (!empty($meeting['department_name'])): ?>
                    <tr>
                        <th class="text-secondary">Department:</th>
                        <td><?php echo htmlspecialchars($meeting['department_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <th class="text-secondary">Academic Classes:</th>
                    <td><?php echo htmlspecialchars($meeting['classes_display'] ?? ($meeting['class_name'] ?? 'Class'), ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
                <?php if (!empty($meeting['physical_venue'])): ?>
                    <tr>
                        <th class="text-secondary">Physical Venue:</th>
                        <td class="fw-semibold"><?php echo htmlspecialchars($meeting['physical_venue'], ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                <?php endif; ?>
                <?php if ($status !== 'cancelled' && !empty($meeting['has_safe_url'])): ?>
                    <tr>
                        <th class="text-secondary">External Link:</th>
                        <td>
                            <a href="<?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="text-break fw-semibold">
                                <?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        </td>
                    </tr>
                <?php endif; ?>
            </table>

            <?php if (!empty($meeting['agenda'])): ?>
                <div class="mb-3">
                    <div class="fw-bold small text-uppercase text-secondary mb-1">Agenda</div>
                    <div class="p-3 bg-light rounded border small" style="white-space: pre-line;"><?php echo htmlspecialchars($meeting['agenda'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($meeting['instructions'])): ?>
                <div>
                    <div class="fw-bold small text-uppercase text-secondary mb-1">Additional Instructions</div>
                    <div class="p-3 bg-light rounded border small" style="white-space: pre-line;"><?php echo htmlspecialchars($meeting['instructions'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($hasVisibleNotes): ?>
            <div class="gt-card bg-white border rounded-3 shadow-sm p-4 mb-4">
                <h5 class="fw-bold text-dark mb-3"><i class="bi bi-journal-check text-success me-2"></i>Meeting Notes &amp; Follow-Up</h5>
                <?php if (!empty($notes['discussion_summary'])): ?>
                    <div class="mb-3">
                        <strong class="small text-secondary text-uppercase">Discussion Summary</strong>
                        <div class="p-3 bg-light rounded border small mt-1" style="white-space: pre-line;"><?php echo htmlspecialchars($notes['discussion_summary'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($notes['progress_observations'])): ?>
                    <div class="mb-3">
                        <strong class="small text-secondary text-uppercase">Progress Observations</strong>
                        <div class="p-3 bg-light rounded border small mt-1" style="white-space: pre-line;"><?php echo htmlspecialchars($notes['progress_observations'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($notes['next_steps'])): ?>
                    <div class="mb-3">
                        <strong class="small text-secondary text-uppercase">Next Steps</strong>
                        <div class="p-3 bg-light rounded border small mt-1" style="white-space: pre-line;"><?php echo htmlspecialchars($notes['next_steps'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($notes['followup_instructions'])): ?>
                    <div>
                        <strong class="small text-secondary text-uppercase">Follow-Up Instructions</strong>
                        <div class="p-3 bg-light rounded border small mt-1" style="white-space: pre-line;"><?php echo htmlspecialchars($notes['followup_instructions'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($history)): ?>
            <div class="gt-card bg-white border rounded-3 shadow-sm p-4">
                <h6 class="fw-bold text-dark mb-3"><i class="bi bi-clock-history text-primary me-2"></i>Schedule History</h6>
                <div class="d-flex flex-column gap-2 small">
                    <?php foreach ($history as $h): ?>
                        <div class="d-flex justify-content-between align-items-center border-bottom pb-2">
                            <span><?php echo htmlspecialchars($h['summary'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="text-muted text-nowrap ms-2"><?php echo date('M d, Y h:i A', strtotime($h['created_at'])); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.gt-copy-link-btn');
    if (!btn) return;
    const url = btn.getAttribute('data-copy-url') || '';
    if (!url) return;
    navigator.clipboard.writeText(url).then(function() {
        if (window.showGradTrackToast) window.showGradTrackToast('Meeting link copied to clipboard.', 'success');
    }).catch(function() {
        if (window.showGradTrackToast) window.showGradTrackToast('Copy failed.', 'warning');
    });
});
</script>
