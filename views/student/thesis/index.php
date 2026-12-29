<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$status = $submission['status'] ?? 'not_submitted';
$isLeader = !empty($is_leader);
$isEligible = !empty($eligibility['eligible']);
$pendingReview = ($status === 'pending_review');
?>

<div class="row g-4">
    <!-- Top Header Banner -->
    <div class="col-12">
        <div class="gt-card p-4 p-md-5 bg-white border shadow-sm">
            <div class="mb-3">
                <?php echo smart_back_button($baseUrl . '/student/project'); ?>
            </div>
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <h2 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2 flex-wrap">
                        <span>Final Documentation Submission</span>
                        <?php if ($status === 'approved'): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle fs-6 px-3 py-1">Documentation Approved · Project Completed</span>
                        <?php elseif ($status === 'pending_review'): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6 px-3 py-1">Pending Supervisor Review</span>
                        <?php elseif ($status === 'revision_required'): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle fs-6 px-3 py-1">Revision Required</span>
                        <?php else: ?>
                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-6 px-3 py-1">Not Submitted</span>
                        <?php endif; ?>
                    </h2>
                    <p class="text-muted small mb-0">
                        Project: <strong class="text-dark"><?php echo htmlspecialchars($group['project_title'] ?: $group['group_code'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        · Group: <strong class="text-dark"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        · Class: <strong class="text-dark"><?php echo htmlspecialchars($group['class_name'] . ' (' . $group['academic_session'] . ')', ENT_QUOTES, 'UTF-8'); ?></strong>
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <?php if ($current_version): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis/preview/' . (int)$current_version['id'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-primary btn-sm px-3 shadow-sm">
                            <i class="bi bi-eye me-1"></i> View Latest PDF
                        </a>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis/download/' . (int)$current_version['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                            <i class="bi bi-download me-1"></i> Download (v<?php echo (int)$current_version['version_no']; ?>)
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Eligibility & Academic Status Banner -->
    <div class="col-12">
        <?php if ($status === 'approved'): ?>
            <div class="alert alert-success border-success-subtle shadow-sm p-4 d-flex align-items-start gap-3">
                <i class="bi bi-check-circle-fill text-success fs-2 flex-shrink-0 mt-1"></i>
                <div>
                    <h5 class="alert-heading fw-bold mb-1">Final Documentation Officially Approved!</h5>
                    <p class="mb-2 text-dark">
                        Congratulations to all team members! Your Final Year Project documentation (Version <?php echo (int)($current_version['version_no'] ?? 1); ?>) has been approved by your Supervisor
                        <strong><?php echo htmlspecialchars($submission['approver_name'] ?? $group['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php if (!empty($submission['final_approved_at'])): ?>
                            on <?php echo date('F d, Y · h:i A', strtotime($submission['final_approved_at'])); ?> PKT.
                        <?php endif; ?>
                    </p>
                    <div class="small text-muted">
                        All mandatory project deliverables are complete. The overall FYP status has been updated to <strong>Completed (100%)</strong>.
                    </div>
                </div>
            </div>
        <?php elseif (!$isEligible): ?>
            <div class="alert alert-warning border-warning-subtle shadow-sm p-4 d-flex align-items-start gap-3">
                <i class="bi bi-exclamation-triangle-fill text-warning fs-2 flex-shrink-0 mt-1"></i>
                <div class="flex-grow-1">
                    <h5 class="alert-heading fw-bold mb-1">Development Tasks Must Be Completed First</h5>
                    <p class="mb-2 text-dark">
                        <strong>Final Documentation Submission will become available after all required project development tasks have been completed.</strong>
                    </p>
                    <p class="small text-muted mb-2">
                        You currently have <strong><?php echo (int)$eligibility['unfinished_count']; ?> unfinished task(s)</strong> awaiting development completion or supervisor review.
                        Earlier documentation documentation may be prepared concurrently, but official final documentation submission unlocks only once all core deliverables are approved.
                    </p>
                    <?php if (!empty($eligibility['unapproved_tasks'])): ?>
                        <div class="bg-white border rounded p-2 mt-2">
                            <span class="small fw-semibold text-secondary d-block mb-1">Remaining Weekly Plan Tasks:</span>
                            <ul class="mb-0 small text-secondary ps-3">
                                <?php foreach ($eligibility['unapproved_tasks'] as $ut): ?>
                                    <li>
                                        <strong>Week <?php echo (int)$ut['week_number']; ?>:</strong>
                                        <?php echo htmlspecialchars($ut['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        <span class="badge bg-secondary-subtle text-secondary ms-1"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $ut['state'])), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-success border-success-subtle shadow-sm p-4 d-flex align-items-start gap-3">
                <i class="bi bi-patch-check-fill text-success fs-2 flex-shrink-0 mt-1"></i>
                <div>
                    <h5 class="alert-heading fw-bold mb-1">Project Development Deliverables Complete!</h5>
                    <p class="mb-0 text-dark">
                        <strong>Your project development tasks are complete. The Group Leader can now submit the Final Documentation for Supervisor review.</strong>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Supervisor Feedback (If Revision Required) -->
    <?php if ($status === 'revision_required' && $current_version && !empty($current_version['feedback_text'])): ?>
        <div class="col-12">
            <div class="card border-danger shadow-sm">
                <div class="card-header bg-danger text-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-pencil-square"></i> Supervisor Feedback &amp; Required Revisions (Version <?php echo (int)$current_version['version_no']; ?>)
                    </h5>
                    <span class="badge bg-white text-danger fw-bold">Action Required</span>
                </div>
                <div class="card-body p-4 bg-danger-subtle bg-opacity-25">
                    <div class="d-flex align-items-center gap-2 text-muted small mb-2">
                        <i class="bi bi-person-badge"></i> Reviewed by: <strong class="text-dark"><?php echo htmlspecialchars($current_version['reviewer_name'] ?? 'Faculty Supervisor', ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php if (!empty($current_version['reviewed_at'])): ?>
                            · Date: <strong class="text-dark"><?php echo date('M d, Y · h:i A', strtotime($current_version['reviewed_at'])); ?> PKT</strong>
                        <?php endif; ?>
                    </div>
                    <div class="bg-white p-3 rounded border border-danger-subtle text-dark" style="white-space: pre-wrap; font-size: 0.95rem; line-height: 1.6;"><?php echo htmlspecialchars($current_version['feedback_text'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="mt-3 text-secondary small">
                        <i class="bi bi-info-circle me-1"></i> Address the supervisor's feedback in your documentation file and submit the revised PDF below. Each submission creates a new version while preserving past feedback.
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Left Column: Details & Upload Form -->
    <div class="col-lg-7">
        <!-- Submission / Resubmission Card -->
        <div class="gt-card p-4 bg-white border shadow-sm mb-4">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-pdf-fill text-danger"></i>
                    <?php if ($status === 'revision_required'): ?>
                        Submit Revised Documentation (Version <?php echo (int)($current_version['version_no'] ?? 1) + 1; ?>)
                    <?php else: ?>
                        Submit Official Final Documentation
                    <?php endif; ?>
                </h5>
                <span class="badge bg-light text-secondary border">Max Size: <?php echo (int)$max_file_size_mb; ?> MB (PDF Only)</span>
            </div>

            <?php if ($status === 'approved'): ?>
                <div class="text-center py-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-success text-white rounded-circle mb-3" style="width: 60px; height: 60px; font-size: 1.8rem;">
                        <i class="bi bi-check-lg"></i>
                    </div>
                    <h5 class="fw-bold text-success mb-1">Documentation Approved</h5>
                    <p class="text-muted small mb-3">The final documentation has been approved by your supervisor. Further submissions are locked.</p>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis/download/' . (int)$current_version['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-success btn-sm px-4">
                        <i class="bi bi-download me-1"></i> Download Approved Document (v<?php echo (int)$current_version['version_no']; ?>)
                    </a>
                </div>
            <?php elseif ($pendingReview): ?>
                <div class="text-center py-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-warning text-dark rounded-circle mb-3" style="width: 60px; height: 60px; font-size: 1.8rem;">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-1">Awaiting Supervisor Review</h5>
                    <p class="text-muted small mb-3">
                        Version <?php echo (int)($current_version['version_no'] ?? 1); ?> was submitted on
                        <strong><?php echo date('M d, Y · h:i A', strtotime($current_version['submitted_at'])); ?> PKT</strong>.
                        You will be notified by email as soon as your supervisor records an evaluation decision.
                    </p>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis/preview/' . (int)$current_version['id'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-secondary btn-sm px-4">
                        <i class="bi bi-file-earmark-text me-1"></i> View Submitted Version
                    </a>
                </div>
            <?php elseif (!$isLeader): ?>
                <div class="alert alert-secondary border p-3 d-flex align-items-start gap-2 mb-0">
                    <i class="bi bi-info-circle-fill text-primary fs-5 mt-1 flex-shrink-0"></i>
                    <div class="small">
                        <strong>Group Leader Responsibility:</strong>
                        Only your designated Group Leader (<strong><?php echo htmlspecialchars($group['leader_name'], ENT_QUOTES, 'UTF-8'); ?></strong>)
                        is authorized to submit the official Final Documentation PDF. As a group member, you can review feedback, inspect version history, and download approved documentation copies.
                    </div>
                </div>
            <?php elseif (!$isEligible): ?>
                <div class="alert alert-light border p-4 text-center">
                    <i class="bi bi-lock-fill text-muted fs-1 d-block mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">Submission Form Locked</h6>
                    <p class="text-muted small mb-0">
                        Please finish and obtain supervisor approval on all required project development tasks before uploading the final thesis.
                    </p>
                </div>
            <?php else: ?>
                <!-- Submission Form (Group Leader Only + Eligible) -->
                <form action="<?php echo htmlspecialchars($baseUrl . '/student/thesis/submit', ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="mb-3">
                        <label for="thesis_title" class="form-label fw-semibold text-dark small">Documentation Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="thesis_title" name="title"
                               value="<?php echo htmlspecialchars($current_version['title'] ?? ($group['project_title'] ?: "Final Documentation — {$group['group_code']}"), ENT_QUOTES, 'UTF-8'); ?>"
                               required maxlength="255">
                        <div class="form-text small">Enter the formal institutional title as printed on the documentation title page.</div>
                    </div>

                    <div class="mb-3">
                        <label for="thesis_pdf" class="form-label fw-semibold text-dark small">Documentation PDF Document <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="thesis_pdf" name="thesis_pdf" accept="application/pdf,.pdf" required>
                        <div class="form-text small text-muted">
                            Only official PDF documents are accepted. Maximum allowed file size: <strong><?php echo (int)$max_file_size_mb; ?> MB</strong>.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="student_notes" class="form-label fw-semibold text-dark small">Submission Notes / Summary for Supervisor (Optional)</label>
                        <textarea class="form-control form-control-sm" id="student_notes" name="student_notes" rows="3"
                                  placeholder="<?php echo $status === 'revision_required' ? 'Summarize the revisions and corrections made in this version...' : 'Optional message or notes for your supervisor...'; ?>"></textarea>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary py-2 fw-semibold shadow-sm" data-confirm="Confirm final documentation submission? Your supervisor will be notified immediately.">
                            <i class="bi bi-cloud-arrow-up-fill me-1"></i>
                            <?php echo $status === 'revision_required' ? 'Submit Revised Documentation (Version ' . ((int)($current_version['version_no'] ?? 1) + 1) . ')' : 'Submit Final Documentation for Review'; ?>
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <!-- Academic Schedule & Planning Card -->
        <div class="gt-card p-4 bg-white border shadow-sm">
            <h6 class="fw-bold text-dark text-uppercase small tracking-wider mb-3">Project Schedule Information</h6>
            <div class="row g-3 small">
                <div class="col-sm-6">
                    <div class="p-2 border rounded bg-light">
                        <span class="text-muted d-block">Assigned Final Week:</span>
                        <strong class="text-dark">Week <?php echo (int)($thesis_task['week_number'] ?? $group['duration_weeks'] ?? 8); ?> of <?php echo (int)($group['duration_weeks'] ?? 8); ?></strong>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 border rounded bg-light">
                        <span class="text-muted d-block">Submission Deadline:</span>
                        <strong class="text-dark">
                            <?php if (!empty($thesis_task['due_at'])): ?>
                                <?php echo date('M d, Y · h:i A', strtotime($thesis_task['due_at'])); ?> PKT
                            <?php else: ?>
                                Final Project Week
                            <?php endif; ?>
                        </strong>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 border rounded bg-light">
                        <span class="text-muted d-block">Primary Supervisor:</span>
                        <strong class="text-dark"><?php echo htmlspecialchars($group['supervisor_name'] ?? 'Assigned Faculty', ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 border rounded bg-light">
                        <span class="text-muted d-block">Group Leader:</span>
                        <strong class="text-dark"><?php echo htmlspecialchars($group['leader_name'] ?? 'Assigned Student', ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Version History & Past Feedback -->
    <div class="col-lg-5">
        <div class="gt-card p-4 bg-white border shadow-sm h-100">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-secondary"></i> Documentation Version History
                </h5>
                <span class="badge bg-secondary-subtle text-secondary"><?php echo count($versions); ?> Version(s)</span>
            </div>

            <?php if (empty($versions)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-folder-x fs-1 d-block mb-2 text-secondary"></i>
                    <p class="mb-0 small">No documentation versions have been submitted yet.</p>
                </div>
            <?php else: ?>
                <div class="timeline-container">
                    <?php foreach ($versions as $idx => $v): ?>
                        <div class="border rounded p-3 mb-3 <?php echo ($idx === 0) ? 'border-primary bg-light bg-opacity-25' : 'bg-white'; ?>">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge <?php echo ($v['status'] === 'approved') ? 'bg-success' : (($v['status'] === 'revision_required') ? 'bg-danger' : 'bg-warning text-dark'); ?> rounded-pill">
                                    Version <?php echo (int)$v['version_no']; ?> · <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $v['status'])), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <small class="text-muted"><?php echo date('M d, Y', strtotime($v['submitted_at'])); ?></small>
                            </div>

                            <h6 class="fw-bold text-dark mt-2 mb-1" style="font-size: 0.95rem;">
                                <?php echo htmlspecialchars($v['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </h6>

                            <div class="small text-muted mb-2">
                                File: <span class="font-monospace text-dark"><?php echo htmlspecialchars($v['file_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                (<?php echo round($v['size_bytes'] / (1024 * 1024), 2); ?> MB)
                            </div>

                            <?php if (!empty($v['student_notes'])): ?>
                                <div class="p-2 rounded bg-white border small mb-2 text-secondary">
                                    <strong>Submitter Note:</strong> <?php echo htmlspecialchars($v['student_notes'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($v['feedback_text'])): ?>
                                <div class="p-2 rounded <?php echo ($v['status'] === 'approved') ? 'bg-success-subtle border-success-subtle' : 'bg-danger-subtle border-danger-subtle'; ?> border small mb-2 text-dark">
                                    <strong>Supervisor Feedback:</strong> <?php echo htmlspecialchars($v['feedback_text'], ENT_QUOTES, 'UTF-8'); ?>
                                    <div class="text-muted mt-1" style="font-size: 0.75rem;">
                                        By <?php echo htmlspecialchars($v['reviewer_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if (!empty($v['reviewed_at'])): ?> · <?php echo date('M d, Y · h:i A', strtotime($v['reviewed_at'])); ?> PKT<?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="d-flex gap-2 mt-2">
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis/preview/' . (int)$v['id'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-secondary btn-sm flex-fill" style="font-size: 0.78rem;">
                                    <i class="bi bi-eye me-1"></i> Preview
                                </a>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis/download/' . (int)$v['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm flex-fill" style="font-size: 0.78rem;">
                                    <i class="bi bi-download me-1"></i> Download
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
