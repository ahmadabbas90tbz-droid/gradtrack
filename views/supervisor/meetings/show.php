<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$mId = (int)$meeting['id'];
$status = (string)$meeting['status'];
$notes = $meeting['notes'] ?? [];
$participants = $meeting['participants'] ?? [];
$history = $meeting['history'] ?? [];
$canModify = !empty($meeting['can_modify']);
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-11">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/meetings'); ?>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <span class="badge bg-<?php echo $status === 'cancelled' ? 'danger' : ($status === 'completed' ? 'success' : 'primary'); ?>-subtle text-<?php echo $status === 'cancelled' ? 'danger' : ($status === 'completed' ? 'success' : 'primary'); ?> border">
                        <?php echo htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span class="badge bg-light text-dark border"><?php echo htmlspecialchars(ucfirst((string)$meeting['meeting_type']) . ' Meeting', ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if (!empty($meeting['department_name'])): ?>
                        <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($meeting['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis border"><?php echo htmlspecialchars($meeting['classes_display'] ?? ($meeting['class_name'] . ' (' . $meeting['class_code'] . ')'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if ((int)($meeting['reschedule_count'] ?? 0) > 0): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border">Rescheduled &times;<?php echo (int)$meeting['reschedule_count']; ?></span>
                    <?php endif; ?>
                </div>
                <h3 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($meeting['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                <div class="small text-muted">
                    Scheduled by <strong><?php echo htmlspecialchars($meeting['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull; Created <?php echo date('M d, Y h:i A', strtotime($meeting['created_at'])); ?> (PKT)
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($meeting['broadcast_id'])): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/' . (int)$meeting['broadcast_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm">
                        <i class="bi bi-megaphone me-1"></i> Linked Announcement
                    </a>
                <?php endif; ?>

                <?php if ($canModify && $status === 'scheduled'): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId . '/edit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm">
                        <i class="bi bi-pencil-square me-1"></i> Reschedule / Edit
                    </a>
                    <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId . '/complete', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Mark this meeting as completed?">
                        <?php echo Csrf::field(); ?>
                        <button type="submit" class="btn btn-outline-success btn-sm">
                            <i class="bi bi-check2-circle me-1"></i> Mark Completed
                        </button>
                    </form>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#cancelMeetingModal">
                        <i class="bi bi-x-circle me-1"></i> Cancel Meeting
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($status === 'cancelled'): ?>
            <div class="alert alert-danger border-0 shadow-sm mb-4">
                <strong><i class="bi bi-x-octagon-fill me-1"></i> Meeting Cancelled</strong>
                <?php if (!empty($meeting['cancelled_at'])): ?>
                    on <?php echo date('M d, Y h:i A', strtotime($meeting['cancelled_at'])); ?> (PKT)
                <?php endif; ?>
                <?php if (!empty($meeting['cancellation_reason'])): ?>
                    <div class="mt-1 small">Reason: <?php echo nl2br(htmlspecialchars($meeting['cancellation_reason'], ENT_QUOTES, 'UTF-8')); ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="row g-4 mb-4">
            <!-- Core Info Card -->
            <div class="col-lg-7">
                <div class="gt-card bg-white border rounded-3 shadow-sm p-4 h-100">
                    <h5 class="fw-bold text-dark mb-3"><i class="bi bi-info-circle-fill text-primary me-2"></i>Schedule &amp; Venue Information</h5>
                    <table class="table table-sm table-borderless mb-3">
                        <tr>
                            <th class="text-secondary" style="width: 34%;">Date:</th>
                            <td class="fw-semibold text-dark"><?php echo htmlspecialchars($meeting['day_date_formatted'], ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                        <tr>
                            <th class="text-secondary">Time:</th>
                            <td class="fw-semibold text-dark">
                                <?php echo htmlspecialchars($meeting['start_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php if (!empty($meeting['end_time_formatted'])): ?>
                                    &ndash; <?php echo htmlspecialchars($meeting['end_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php elseif (!empty($meeting['duration_minutes'])): ?>
                                    (<?php echo (int)$meeting['duration_minutes']; ?> minutes)
                                <?php endif; ?>
                                <span class="badge bg-light text-secondary border ms-1"><?php echo htmlspecialchars($meeting['timezone_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                        </tr>
                        <?php if (!empty($meeting['department_name'])): ?>
                            <tr>
                                <th class="text-secondary">Department:</th>
                                <td class="fw-semibold text-dark"><?php echo htmlspecialchars($meeting['department_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr>
                            <th class="text-secondary">Classes:</th>
                            <td class="text-dark"><?php echo htmlspecialchars($meeting['classes_display'] ?? ($meeting['class_name'] ?? 'Class'), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                        <tr>
                            <th class="text-secondary">Targets:</th>
                            <td><?php echo htmlspecialchars($meeting['target_summary'], ENT_QUOTES, 'UTF-8'); ?></td>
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
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <a href="<?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm">
                                            <i class="bi bi-box-arrow-up-right me-1"></i> Join Meeting
                                        </a>
                                        <button type="button" class="btn btn-outline-secondary btn-sm gt-copy-link-btn" data-copy-url="<?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-clipboard me-1"></i> Copy Link
                                        </button>
                                    </div>
                                    <div class="small text-muted mt-1 text-break font-monospace"><?php echo htmlspecialchars($meeting['meeting_url'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </table>

                    <?php if (!empty($meeting['agenda'])): ?>
                        <div class="mb-3">
                            <div class="fw-bold small text-uppercase text-secondary mb-1">Meeting Agenda</div>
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
            </div>

            <!-- Audit History Timeline -->
            <div class="col-lg-5">
                <div class="gt-card bg-white border rounded-3 shadow-sm p-4 h-100">
                    <h5 class="fw-bold text-dark mb-3"><i class="bi bi-clock-history text-primary me-2"></i>Meeting History</h5>
                    <?php if (empty($history)): ?>
                        <div class="text-muted small">No history logged yet.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3" style="max-height: 360px; overflow-y: auto;">
                            <?php foreach ($history as $h): ?>
                                <div class="border-start border-3 border-primary ps-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="badge bg-light text-dark border text-uppercase" style="font-size: 0.68rem;">
                                            <?php echo htmlspecialchars(str_replace('_', ' ', (string)$h['event_type']), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <small class="text-muted"><?php echo date('M d, Y h:i A', strtotime($h['created_at'])); ?></small>
                                    </div>
                                    <div class="small text-dark mt-1"><?php echo htmlspecialchars($h['summary'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if (!empty($h['actor_name'])): ?>
                                        <div class="small text-muted">By <?php echo htmlspecialchars($h['actor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Participant Roster -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header py-3 px-4 bg-light border-bottom d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark"><i class="bi bi-people-fill text-primary me-2"></i>Direct Student Participants (<?php echo count($participants); ?>)</span>
                <span class="small text-muted">Group Leaders, Group Members &amp; Solo Students notified directly</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-secondary">
                        <tr>
                            <th class="ps-4">Student</th>
                            <th>Role</th>
                            <th>Group / Project</th>
                            <th>Email</th>
                            <th>Notified At</th>
                            <th>Reminder</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($participants as $p): ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($p['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($p['roll_no'] ?: 'N/A', ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($p['role_label'] ?? 'Student', ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?php echo htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted text-truncate" style="max-width: 220px;"><?php echo htmlspecialchars($p['group_title'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td class="small text-secondary"><?php echo htmlspecialchars($p['student_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="small text-muted"><?php echo !empty($p['notified_at']) ? date('M d, h:i A', strtotime($p['notified_at'])) : 'Pending'; ?></td>
                                <td class="small text-muted"><?php echo !empty($p['reminder_sent_at']) ? date('M d, h:i A', strtotime($p['reminder_sent_at'])) : 'Scheduled'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Optional Follow-Up Notes & Private Supervisor Notes -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden">
            <div class="gt-card-header py-3 px-4 bg-light border-bottom d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark"><i class="bi bi-journal-text text-primary me-2"></i>Meeting Notes &amp; Follow-Up Actions</span>
                <span class="badge bg-warning-subtle text-warning-emphasis border">Private notes remain hidden from students</span>
            </div>
            <?php if ($canModify): ?>
                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId . '/notes', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="p-4">
                    <?php echo Csrf::field(); ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">Discussion Summary (Visible to targeted students)</label>
                            <textarea name="discussion_summary" rows="3" class="form-control" placeholder="Key points discussed during the meeting..."><?php echo htmlspecialchars((string)($notes['discussion_summary'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">Progress Observations (Visible to targeted students)</label>
                            <textarea name="progress_observations" rows="3" class="form-control" placeholder="Current milestone status & observations..."><?php echo htmlspecialchars((string)($notes['progress_observations'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">Next Steps / Deliverables (Visible to targeted students)</label>
                            <textarea name="next_steps" rows="3" class="form-control" placeholder="Action items for upcoming week..."><?php echo htmlspecialchars((string)($notes['next_steps'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-dark">Follow-Up Instructions (Visible to targeted students)</label>
                            <textarea name="followup_instructions" rows="3" class="form-control" placeholder="Submission expectations before next check-in..."><?php echo htmlspecialchars((string)($notes['followup_instructions'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                    </div>

                    <div class="mb-3 p-3 rounded-3 bg-warning-subtle bg-opacity-50 border border-warning-subtle">
                        <label class="form-label fw-bold small text-dark">
                            <i class="bi bi-lock-fill text-warning me-1"></i> Private Supervisor Notes (Internal Only — Never Exposed to Students)
                        </label>
                        <textarea name="private_notes" rows="3" class="form-control" placeholder="Internal faculty remarks not visible to students..."><?php echo htmlspecialchars((string)($notes['private_notes'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="notify_participants" id="notifyNotesCb" value="1">
                            <label class="form-check-label small" for="notifyNotesCb">Notify targeted participants in-app that follow-up notes were posted</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                            <i class="bi bi-save me-1"></i> Save Meeting Notes
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <div class="p-4 text-muted small">Only authorized supervisors who manage this class meeting may add or update notes.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($canModify && $status === 'scheduled'): ?>
<div class="modal fade" id="cancelMeetingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId . '/cancel', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
            <?php echo Csrf::field(); ?>
            <div class="modal-header bg-light border-bottom">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-x-circle me-2"></i>Cancel Scheduled Meeting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary">Cancelling this meeting preserves meeting history, updates the linked announcement, and notifies and emails all participants.</p>
                <label for="cancellation_reason" class="form-label fw-bold small text-dark">Cancellation Reason (Optional)</label>
                <textarea name="cancellation_reason" id="cancellation_reason" rows="3" class="form-control" placeholder="e.g. Faculty schedule conflict — will reschedule soon."></textarea>
            </div>
            <div class="modal-footer bg-light border-top">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Keep Meeting</button>
                <button type="submit" class="btn btn-danger btn-sm fw-bold"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i>Confirm Cancellation</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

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
