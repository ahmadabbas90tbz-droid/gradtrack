<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3">
    <!-- Header Navigation & Title -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/student/tasks/manage'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">Team Weekly Progress Reports</h2>
                <p class="text-secondary small mb-0">
                    Group Leader Inbox &mdash; Review member submissions, download evidence attachments, provide guidance, and request revisions.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                    <i class="bi bi-pencil-square me-1"></i> Submit My Weekly Progress
                </a>
            </div>
        </div>
    </div>

    <!-- Mandatory Rule Notice Alert -->
    <div class="col-12">
        <div class="alert alert-info border-0 shadow-sm rounded-3 p-3">
            <div class="d-flex align-items-start gap-3">
                <i class="bi bi-info-circle-fill fs-4 text-primary"></i>
                <div class="small">
                    <strong>Important Reporting Rule:</strong>
                    Reviewing or approving a weekly progress report does <u>NOT</u> automatically mark its linked tasks as complete. A student may work on a task over multiple weeks. To mark a task complete once deliverables are verified, use the explicit <strong>"Mark as Complete"</strong> action on the <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="fw-bold text-decoration-underline">Task Management Dashboard</a>.
                </div>
            </div>
        </div>
    </div>

    <!-- Reports Table -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="fw-bold text-dark mb-0">
                    <i class="bi bi-inbox-fill me-1 text-primary"></i> All Submitted Progress Reports (<?php echo count($reports); ?>)
                </h6>
                <?php echo gt_table_columns_btn('student_leader_reports'); ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($reports)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-clipboard2-check fs-1 text-muted"></i>
                        <h5 class="fw-bold text-dark mt-3">No Member Reports Submitted Yet</h5>
                        <p class="text-secondary small max-w-md mx-auto">
                            When group members submit their weekly reports and evidence attachments, they will appear here for your review and feedback.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" data-gt-table="student_leader_reports">
                            <thead class="table-light text-secondary small text-uppercase">
                                <tr>
                                    <th data-gt-col="student_contributor">Student Contributor</th>
                                    <th data-gt-col="week">Week</th>
                                    <th data-gt-col="work_summary">Work Summary</th>
                                    <th data-gt-col="related_tasks">Related Task(s)</th>
                                    <th data-gt-col="submitted_on">Submitted On</th>
                                    <th data-gt-col="evidence">Evidence</th>
                                    <th data-gt-col="status">Status</th>
                                    <th data-gt-col="actions" class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $r): ?>
                                    <tr>
                                        <td data-gt-col="student_contributor">
                                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($r['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small">
                                                <?php if (!empty($r['student_username'])): ?>
                                                    <span class="font-monospace text-primary fw-semibold">@<?php echo htmlspecialchars($r['student_username'], ENT_QUOTES, 'UTF-8'); ?></span> &bull;
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars($r['student_roll_no'] ?? $r['student_email'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <?php if (!empty($r['is_leader_report'])): ?>
                                                <span class="badge bg-warning text-dark border py-0 px-2 mt-1" style="font-size: 0.7rem;">
                                                    <i class="bi bi-star-fill text-dark me-1"></i>Leader's Self-Report
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="week">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold">
                                                Week <?php echo (int)$r['week_number']; ?>
                                            </span>
                                            <div class="text-muted" style="font-size: 0.7rem;">
                                                <?php echo htmlspecialchars(date('M d', strtotime($r['period_start_date']))); ?> &ndash; <?php echo htmlspecialchars(date('M d', strtotime($r['period_end_date']))); ?>
                                            </div>
                                        </td>
                                        <td data-gt-col="work_summary">
                                            <div class="fw-semibold text-dark text-truncate" style="max-width: 240px;" title="<?php echo htmlspecialchars($r['work_completed']); ?>">
                                                <?php echo htmlspecialchars($r['work_completed']); ?>
                                            </div>
                                            <div class="text-secondary small text-truncate" style="max-width: 240px;" title="<?php echo htmlspecialchars($r['detailed_description']); ?>">
                                                <?php echo htmlspecialchars($r['detailed_description']); ?>
                                            </div>
                                        </td>
                                        <td data-gt-col="related_tasks">
                                            <?php if (!empty($r['tasks'])): ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($r['tasks'] as $tsk): ?>
                                                        <span class="badge bg-light text-dark border" style="font-size: 0.72rem;">
                                                            <?php echo htmlspecialchars($tsk['title']); ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small fst-italic">Independent Work</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="submitted_on" class="small">
                                            <div><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($r['submitted_at']))); ?></div>
                                            <?php if (!empty($r['is_late'])): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-0 px-1" style="font-size: 0.65rem;">
                                                    Late Submission
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle py-0 px-1" style="font-size: 0.65rem;">
                                                    On-Time
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="evidence">
                                            <?php if (!empty($r['attachments'])): ?>
                                                <div class="dropdown">
                                                    <button class="btn btn-outline-secondary btn-xs py-0 px-2 dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                        <i class="bi bi-paperclip me-1"></i> <?php echo count($r['attachments']); ?> file(s)
                                                    </button>
                                                    <ul class="dropdown-menu shadow-sm">
                                                        <?php foreach ($r['attachments'] as $att): ?>
                                                            <li>
                                                                <a class="dropdown-item small" href="<?php echo htmlspecialchars($baseUrl . '/student/reports/evidence/' . (int)$att['file_id'] . '/download'); ?>">
                                                                    <i class="bi bi-download me-1 text-primary"></i> <?php echo htmlspecialchars($att['original_name']); ?>
                                                                </a>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="status">
                                            <?php if ($r['status'] === 'reviewed'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle me-1"></i> Reviewed
                                                </span>
                                            <?php elseif ($r['status'] === 'changes_requested'): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="bi bi-exclamation-circle me-1"></i> Changes Requested
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                    <i class="bi bi-clock me-1"></i> Submitted
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="actions" class="text-end">
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-outline-primary btn-sm gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#reviewReportModal<?php echo (int)$r['id']; ?>" title="<?php echo empty($r['is_leader_report']) ? 'Review &amp; Feedback' : 'View Report'; ?>" aria-label="<?php echo empty($r['is_leader_report']) ? 'Review &amp; Feedback' : 'View Report'; ?>">
                                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Modal: Review / Inspect Report -->
                                    <div class="modal fade" id="reviewReportModal<?php echo (int)$r['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold text-dark">
                                                        Week <?php echo (int)$r['week_number']; ?> Report &mdash; <?php echo htmlspecialchars($r['student_name']); ?>
                                                    </h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <h6 class="fw-bold text-dark">Work Completed</h6>
                                                        <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['work_completed'])); ?></p>
                                                    </div>
                                                    <div class="mb-3">
                                                        <h6 class="fw-bold text-dark">Detailed Description &amp; Technical Methodologies</h6>
                                                        <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['detailed_description'])); ?></p>
                                                    </div>
                                                    <?php if (!empty($r['challenges_faced'])): ?>
                                                        <div class="mb-3">
                                                            <h6 class="fw-bold text-dark">Problems / Challenges Encountered</h6>
                                                            <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['challenges_faced'])); ?></p>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($r['next_week_plan'])): ?>
                                                        <div class="mb-3">
                                                            <h6 class="fw-bold text-dark">Planned Work for Next Week</h6>
                                                            <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['next_week_plan'])); ?></p>
                                                        </div>
                                                    <?php endif; ?>

                                                    <!-- Evidence Attachments List -->
                                                    <?php if (!empty($r['attachments'])): ?>
                                                        <div class="mb-3">
                                                            <h6 class="fw-bold text-dark"><i class="bi bi-paperclip me-1 text-primary"></i> Supporting Evidence</h6>
                                                            <div class="d-flex flex-wrap gap-2">
                                                                <?php foreach ($r['attachments'] as $att): ?>
                                                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/evidence/' . (int)$att['file_id'] . '/download'); ?>" class="btn btn-sm btn-outline-secondary">
                                                                        <i class="bi bi-download me-1 text-primary"></i> <?php echo htmlspecialchars($att['original_name']); ?> (<?php echo round($att['size_bytes'] / 1024, 1); ?> KB)
                                                                    </a>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <!-- Review Form (Only for member reports, not leader's own) -->
                                                    <?php if (empty($r['is_leader_report'])): ?>
                                                        <hr class="my-3">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/reports/' . (int)$r['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" data-confirm="Are you sure you want to submit your review decision for this weekly report?">
                                                            <h6 class="fw-bold text-dark mb-2"><i class="bi bi-chat-left-dots me-1 text-primary"></i> Group Leader Feedback &amp; Decision</h6>
                                                            <div class="mb-3">
                                                                <textarea class="form-control" name="feedback" rows="3" placeholder="Provide constructive feedback, next steps, or specific corrections requested..."><?php echo htmlspecialchars($r['leader_feedback'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                                            </div>
                                                            <div class="d-flex justify-content-end gap-2">
                                                                <button type="submit" name="action" value="changes_requested" class="btn btn-warning btn-sm fw-semibold text-dark">
                                                                    <i class="bi bi-exclamation-circle me-1"></i> Request Changes
                                                                </button>
                                                                <button type="submit" name="action" value="reviewed" class="btn btn-success btn-sm px-3 fw-semibold">
                                                                    <i class="bi bi-check2-circle me-1"></i> Mark as Reviewed
                                                                </button>
                                                            </div>
                                                        </form>
                                                    <?php else: ?>
                                                        <div class="alert alert-light border small text-muted mt-3 mb-0">
                                                            <i class="bi bi-shield-check me-1 text-primary"></i> This is your own progress report. It is visible to your Supervisor for academic oversight.
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
