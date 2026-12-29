<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$group = $details['group'] ?? $group ?? [];
$leader = $details['leader'] ?? $leader ?? null;
$weeklyTask = $details['weekly_task'] ?? $thesis_task ?? [];
$submission = $details['submission'] ?? $submission ?? null;
$currentVersion = $details['current_version'] ?? $current_version ?? null;
$versions = $details['versions'] ?? $versions ?? [];
$eligibility = $details['eligibility'] ?? $eligibility ?? [];
$progress = $details['progress'] ?? $progress ?? 0;

$groupName = $group['group_name'] ?? $group['title'] ?? $group['group_code'] ?? 'FYP Group';
$projectTitle = $group['project_title'] ?? $group['title'] ?? $group['group_code'] ?? 'Untitled Project';

$subStatus = $submission['status'] ?? 'not_submitted';
$isPendingReview = ($subStatus === 'pending_review' && $currentVersion !== null);
$isApproved = ($subStatus === 'approved');
$isRejected = ($subStatus === 'rejected');

$statusBadge = 'bg-secondary';
$statusLabel = 'Not Submitted';
if ($subStatus === 'pending_review') {
    $statusBadge = 'bg-warning text-dark';
    $statusLabel = 'Pending Review';
} elseif ($subStatus === 'rejected') {
    $statusBadge = 'bg-danger text-white';
    $statusLabel = 'Revision Required';
} elseif ($subStatus === 'approved') {
    $statusBadge = 'bg-success text-white';
    $statusLabel = 'Approved & Completed';
}

$groupId = (int)($group['id'] ?? 0);
?>

<div class="row g-4 py-3">
    <!-- Header Navigation & Action Buttons -->
    <div class="col-12">
        <?php if (($user['role'] ?? '') === 'admin'): ?>
            <?php echo breadcrumb_bar([
                ['label' => 'Dashboard', 'url' => $baseUrl . '/admin/dashboard'],
                ['label' => 'Documentation Reviews', 'url' => $baseUrl . '/supervisor/thesis-reviews'],
                ['label' => (string)$groupName],
            ], $baseUrl . '/supervisor/thesis-reviews', ['wrapper_class' => 'mb-2']); ?>
        <?php else: ?>
            <div class="mb-2">
                <?php echo smart_back_button($baseUrl . '/supervisor/thesis-reviews'); ?>
            </div>
        <?php endif; ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-1">
                    <?php echo htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                <div class="d-flex flex-wrap align-items-center gap-2 text-muted small">
                    <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($groupName, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span>&bull;</span>
                    <span>Class: <strong class="text-dark"><?php echo htmlspecialchars($group['class_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></strong></span>
                    <span>&bull;</span>
                    <span>Scheduled Week: <strong class="text-dark">Week <?php echo (int)($weeklyTask['week_number'] ?? $group['duration_weeks'] ?? 1); ?></strong></span>
                    <span>&bull;</span>
                    <span>Status: <span class="badge <?php echo $statusBadge; ?>"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span></span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($currentVersion && !empty($currentVersion['id'])): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/download/' . (int)$currentVersion['id'], ENT_QUOTES, 'UTF-8'); ?>" 
                       class="btn btn-outline-primary btn-sm px-3 shadow-sm">
                        <i class="bi bi-download me-1"></i> Download PDF
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Alert / Banner based on Status -->
    <?php if ($isApproved): ?>
        <div class="col-12">
            <div class="alert alert-success border-success-subtle shadow-sm rounded-3 d-flex align-items-center gap-3 mb-0" role="alert">
                <i class="bi bi-check-circle-fill fs-3 text-success"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold">Final Documentation Officially Approved & Project Completed</div>
                    <div class="small">
                        Approved by <strong><?php echo htmlspecialchars($submission['supervisor_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?></strong> 
                        on <?php echo date('F j, Y \a\t h:i A', strtotime($submission['final_approved_at'])); ?>.
                        The mandatory Final Documentation task has been verified and marked complete.
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($isPendingReview): ?>
        <div class="col-12">
            <div class="alert alert-warning border-warning-subtle shadow-sm rounded-3 d-flex align-items-center gap-3 mb-0" role="alert">
                <i class="bi bi-hourglass-split fs-3 text-warning"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold">Awaiting Your Academic Evaluation</div>
                    <div class="small">
                        Submitted by Group Leader <strong><?php echo htmlspecialchars($leader['name'] ?? 'Group Leader', ENT_QUOTES, 'UTF-8'); ?></strong> 
                        on <?php echo date('F j, Y \a\t h:i A', strtotime($currentVersion['submitted_at'])); ?>.
                        Please inspect the documentation PDF below and provide an official approval or a revision decision with written feedback.
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($isRejected): ?>
        <div class="col-12">
            <div class="alert alert-danger border-danger-subtle shadow-sm rounded-3 d-flex align-items-center gap-3 mb-0" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-3 text-danger"></i>
                <div class="flex-grow-1">
                    <div class="fw-bold">Revision Required — Awaiting Student Resubmission</div>
                    <div class="small">
                        Reviewed by <strong><?php echo htmlspecialchars($currentVersion['reviewer_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?></strong> 
                        on <?php echo date('F j, Y \a\t h:i A', strtotime($currentVersion['reviewed_at'])); ?>.
                        The group leader has been notified of the required changes.
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Left Column: Details & Actions | Right Column: PDF Preview -->
    <div class="col-12 col-lg-5">
        <div class="d-flex flex-column gap-3">
            <!-- Review Decision Action Box (Only if Pending Review) -->
            <?php if ($isPendingReview): ?>
                <div class="card border-0 shadow-sm rounded-3 border-top border-4 border-primary">
                    <div class="card-body p-4">
                        <h5 class="fw-bold text-dark mb-1">Supervisor Decision</h5>
                        <p class="text-secondary small mb-3">Authorize this official final documentation submission or request required revisions.</p>

                        <div class="d-grid gap-2">
                            <!-- Approve Form -->
                            <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/review', ENT_QUOTES, 'UTF-8'); ?>" data-confirm="Are you sure you want to APPROVE this final documentation? This will mark the documentation task complete and complete the overall FYP project.">
                                <input type="hidden" name="csrf_token" value="<?php echo Csrf::generate(); ?>">
                                <input type="hidden" name="thesis_submission_id" value="<?php echo (int)($submission['id'] ?? 0); ?>">
                                <input type="hidden" name="thesis_version_id" value="<?php echo (int)($currentVersion['id'] ?? 0); ?>">
                                <input type="hidden" name="decision" value="approve">
                                
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Optional Commendation / Remarks</label>
                                    <textarea name="feedback_text" class="form-control form-control-sm" rows="2" placeholder="Congratulations on completing the Final Year Project..."></textarea>
                                </div>

                                <button type="submit" class="btn btn-success w-100 py-2 shadow-sm fw-semibold">
                                    <i class="bi bi-check-circle-fill me-1"></i> Approve Final Documentation
                                </button>
                            </form>

                            <hr class="my-2">

                            <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/review', ENT_QUOTES, 'UTF-8'); ?>" data-confirm="Are you sure you want to reject this documentation submission and request revisions?">
                                <input type="hidden" name="csrf_token" value="<?php echo Csrf::generate(); ?>">
                                <input type="hidden" name="thesis_submission_id" value="<?php echo (int)($submission['id'] ?? 0); ?>">
                                <input type="hidden" name="thesis_version_id" value="<?php echo (int)($currentVersion['id'] ?? 0); ?>">
                                <input type="hidden" name="decision" value="reject">
                                <input type="hidden" name="feedback_text" value="Thesis rejected and revisions requested by supervisor.">
                                <button type="submit" class="btn btn-outline-danger w-100 py-2 shadow-sm fw-semibold">
                                    <i class="bi bi-x-circle-fill me-1"></i> Reject / Request Revisions
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Development Progress Summary Card -->
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-3 border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0 text-dark">Development Tasks Summary</h6>
                        <span class="badge <?php echo !empty($eligibility['is_eligible']) ? 'bg-success' : 'bg-warning text-dark'; ?>">
                            <?php echo !empty($eligibility['is_eligible']) ? 'Development Complete' : 'Incomplete'; ?>
                        </span>
                    </div>
                </div>
                <div class="card-body p-3 pt-0">
                    <div class="d-flex justify-content-between align-items-center mb-1 small">
                        <span class="text-secondary">Approved Development Tasks</span>
                        <span class="fw-bold text-dark"><?php echo (int)($eligibility['completed_tasks'] ?? 0); ?> / <?php echo (int)($eligibility['total_required'] ?? 0); ?></span>
                    </div>
                    <div class="progress mb-2" style="height: 8px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo (int)$progress; ?>%;" aria-valuenow="<?php echo (int)$progress; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <div class="d-flex justify-content-between text-muted" style="font-size: 0.75rem;">
                        <span>Project Progress</span>
                        <span><?php echo (int)$progress; ?>%</span>
                    </div>

                    <?php if (!empty($eligibility['pending_review_count'])): ?>
                        <div class="mt-2 p-2 bg-light rounded text-warning small">
                            <i class="bi bi-exclamation-circle me-1"></i> <?php echo (int)$eligibility['pending_review_count']; ?> regular task(s) currently awaiting supervisor review.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Group & Leader Info -->
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-3 border-0">
                    <h6 class="fw-bold mb-0 text-dark">FYP Project Metadata</h6>
                </div>
                <div class="card-body p-3 pt-0 small">
                    <dl class="row mb-0">
                        <dt class="col-sm-4 text-muted">Project Title</dt>
                        <dd class="col-sm-8 text-dark fw-semibold"><?php echo htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8'); ?></dd>

                        <dt class="col-sm-4 text-muted">Group Name</dt>
                        <dd class="col-sm-8 text-dark"><?php echo htmlspecialchars($groupName, ENT_QUOTES, 'UTF-8'); ?></dd>

                        <dt class="col-sm-4 text-muted">Academic Class</dt>
                        <dd class="col-sm-8 text-dark"><?php echo htmlspecialchars($group['class_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></dd>

                        <dt class="col-sm-4 text-muted">Group Leader</dt>
                        <dd class="col-sm-8 text-dark">
                            <strong><?php echo htmlspecialchars($leader['name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8'); ?></strong>
                            <?php if (!empty($leader['email'])): ?>
                                <span class="text-muted d-block" style="font-size: 0.75rem;"><?php echo htmlspecialchars($leader['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </dd>

                        <dt class="col-sm-4 text-muted">Final Week</dt>
                        <dd class="col-sm-8 text-dark">Week <?php echo (int)($weeklyTask['week_number'] ?? $group['duration_weeks'] ?? 1); ?></dd>

                        <dt class="col-sm-4 text-muted">Documentation Task</dt>
                        <dd class="col-sm-8 text-dark">Final Documentation Submission (Mandatory)</dd>
                    </dl>
                </div>
            </div>

            <!-- Version History & Audit Trail -->
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-3 border-0">
                    <h6 class="fw-bold mb-0 text-dark">Submission History & Feedback</h6>
                </div>
                <div class="card-body p-3 pt-0">
                    <?php if (empty($versions)): ?>
                        <div class="text-center py-3 text-muted small">
                            <i class="bi bi-clock-history d-block mb-1"></i>
                            No submissions recorded yet.
                        </div>
                    <?php else: ?>
                        <div class="timeline-v ps-2 border-start">
                            <?php foreach ($versions as $ver): 
                                $isVerApproved = ($ver['status'] === 'approved');
                                $isVerRejected = ($ver['status'] === 'rejected');
                                $isVerPending = ($ver['status'] === 'pending_review');
                            ?>
                                <div class="mb-3 ps-3 position-relative">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge <?php echo $isVerApproved ? 'bg-success' : ($isVerRejected ? 'bg-danger' : 'bg-warning text-dark'); ?>">
                                            v<?php echo (int)$ver['version_no']; ?> &bull; <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $ver['status'])), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <span class="text-muted small" style="font-size: 0.75rem;">
                                            <?php echo date('M j, Y h:i A', strtotime($ver['submitted_at'])); ?>
                                        </span>
                                    </div>
                                    <div class="small fw-semibold text-dark"><?php echo htmlspecialchars($ver['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    
                                    <?php if (!empty($ver['student_notes'])): ?>
                                        <div class="small text-secondary mt-1 fst-italic">
                                            &ldquo;<?php echo nl2br(htmlspecialchars($ver['student_notes'], ENT_QUOTES, 'UTF-8')); ?>&rdquo;
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($ver['feedback_text'])): ?>
                                        <div class="mt-2 p-2 rounded small <?php echo $isVerRejected ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-success-subtle text-success border border-success-subtle'; ?>">
                                            <div class="fw-bold" style="font-size: 0.75rem;">
                                                <i class="bi bi-chat-quote-fill me-1"></i> Review by <?php echo htmlspecialchars($ver['reviewer_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?>
                                                (<?php echo !empty($ver['reviewed_at']) ? date('M j, Y', strtotime($ver['reviewed_at'])) : ''; ?>):
                                            </div>
                                            <div class="mt-1"><?php echo nl2br(htmlspecialchars($ver['feedback_text'], ENT_QUOTES, 'UTF-8')); ?></div>
                                        </div>
                                    <?php endif; ?>

                                    <div class="mt-2 d-flex gap-2">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/download/' . (int)$ver['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.75rem;">
                                            <i class="bi bi-download"></i> Download v<?php echo (int)$ver['version_no']; ?>
                                        </a>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/preview/' . (int)$ver['id'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.75rem;">
                                            <i class="bi bi-box-arrow-up-right"></i> Open PDF
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: In-Browser PDF Preview -->
    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white py-3 border-0">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">
                            <i class="bi bi-file-earmark-pdf-fill text-danger me-1"></i>
                            Official Documentation File 
                            <?php if ($currentVersion): ?>
                                <span class="badge bg-dark ms-1">v<?php echo (int)$currentVersion['version_no']; ?></span>
                            <?php endif; ?>
                        </h6>
                        <?php if ($currentVersion): ?>
                            <small class="text-muted">
                                Submitted <?php echo date('M j, Y h:i A', strtotime($currentVersion['submitted_at'])); ?> &bull; 
                                <?php echo htmlspecialchars($currentVersion['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </small>
                        <?php endif; ?>
                    </div>
                    <?php if ($currentVersion): ?>
                        <div class="d-flex gap-2">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/preview/' . (int)$currentVersion['id'], ENT_QUOTES, 'UTF-8'); ?>" 
                               target="_blank" 
                               class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-fullscreen me-1"></i> Fullscreen
                            </a>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/download/' . (int)$currentVersion['id'], ENT_QUOTES, 'UTF-8'); ?>" 
                               class="btn btn-primary btn-sm">
                                <i class="bi bi-download me-1"></i> Download
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-0 d-flex flex-column" style="min-height: 700px;">
                <?php if ($currentVersion && !empty($currentVersion['id'])): ?>
                    <iframe src="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . $groupId . '/preview/' . (int)$currentVersion['id'], ENT_QUOTES, 'UTF-8'); ?>" 
                            class="w-100 border-0 flex-grow-1 rounded-bottom" 
                            style="min-height: 700px;" 
                            title="Final Documentation PDF Viewer">
                    </iframe>
                <?php else: ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center p-5 flex-grow-1 text-muted">
                        <i class="bi bi-file-earmark-x fs-1 text-secondary opacity-50 mb-3"></i>
                        <h5 class="fw-bold text-dark">No Documentation PDF Available</h5>
                        <p class="small text-muted mb-0" style="max-width: 400px;">
                            The Group Leader has not uploaded the official Final Documentation PDF yet.
                            Once submitted, the PDF document will be rendered directly in this viewer for your review.
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


