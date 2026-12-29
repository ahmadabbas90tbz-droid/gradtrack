<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$tasks = $tasks ?? [];
$weeklyReports = $weeklyReports ?? [];
$isSolo = !empty($isSolo);
$isLeader = !empty($isLeader);
?>

<div class="gt-mobile-page-container pb-4">
    <!-- Mobile Header Back Row -->
    <div class="d-flex align-items-center gap-2 mb-3">
        <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/student/project'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-light border rounded-circle p-2 d-inline-flex align-items-center justify-content-center text-dark gt-smart-back-btn" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/student/project', ENT_QUOTES, 'UTF-8'); ?>" style="width: 36px; height: 36px;" aria-label="Back to My Project">
            <i class="bi bi-arrow-left"></i>
        </a>
        <h1 class="h5 fw-bold text-dark mb-0">Submissions</h1>
    </div>

    <!-- Page Title & Description -->
    <div class="mb-3">
        <h2 class="h4 fw-bold text-dark mb-1">Submissions</h2>
        <p class="text-secondary small mb-0">Upload and manage your task submissions.</p>
    </div>

    <!-- Primary Action: + New Submission Button -->
    <div class="mb-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary w-100 py-2 fw-semibold d-flex align-items-center justify-content-center gap-2 shadow-sm rounded-3">
            <i class="bi bi-plus-lg"></i>
            <span>+ New Submission</span>
        </a>
    </div>

    <!-- Submissions List (Matching Reference Screen 5) -->
    <div class="d-flex flex-column gap-2 mb-4">
        <?php if (empty($tasks)): ?>
            <div class="gt-mobile-card p-4 text-center bg-white">
                <i class="bi bi-inbox text-secondary fs-1 mb-2 d-block"></i>
                <div class="fw-semibold text-dark">No task submissions recorded</div>
                <div class="small text-secondary mt-1">Once tasks are planned and submitted, milestones will appear here.</div>
            </div>
        <?php else: ?>
            <?php foreach ($tasks as $t): ?>
                <?php
                $status = $t['status'] ?? 'pending';
                $compStatus = $t['completion_status'] ?? ($status === 'completed' ? 'approved' : 'not_submitted');
                $isApproved = ($compStatus === 'approved' || $status === 'completed');
                $isUnderReview = ($compStatus === 'pending_review');
                $isRejected = ($compStatus === 'rejected');
                $isNotSubmitted = (!$isApproved && !$isUnderReview && !$isRejected);

                $statusLabel = 'Not Submitted';
                $badgeClass = 'bg-light text-secondary border';
                if ($isApproved) {
                    $statusLabel = 'Approved';
                    $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                } elseif ($isUnderReview) {
                    $statusLabel = 'Under Review';
                    $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                } elseif ($isRejected) {
                    $statusLabel = 'Rejected';
                    $badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                }

                $dateStr = !empty($t['completed_at']) 
                    ? date('M d, Y', strtotime($t['completed_at'])) 
                    : (!empty($t['due_date']) ? date('M d, Y', strtotime($t['due_date'])) : 'Week ' . (int)($t['week_number'] ?? 1));
                ?>
                <div class="gt-mobile-card p-3 bg-white d-flex align-items-center justify-content-between" data-bs-toggle="modal" data-bs-target="#subModal_<?php echo (int)$t['id']; ?>" style="cursor: pointer;">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <div class="gt-mobile-icon-box bg-light-blue text-primary flex-shrink-0">
                            <i class="bi bi-file-earmark-text fs-4"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="fw-bold text-dark text-truncate mb-0" style="max-width: 170px;">
                                <?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div class="small text-secondary">
                                <?php echo htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    </div>
                    <div>
                        <span class="badge <?php echo $badgeClass; ?> px-2 py-1 fw-semibold small">
                            <?php echo $statusLabel; ?>
                        </span>
                    </div>
                </div>

                <!-- Submission Detail Modal -->
                <div class="modal fade" id="subModal_<?php echo (int)$t['id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content border-0 shadow">
                            <div class="modal-header border-bottom py-3">
                                <h6 class="modal-title fw-bold text-dark">
                                    <i class="bi bi-file-earmark-text me-1 text-primary"></i> <?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>
                                </h6>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-3">
                                <div class="mb-3">
                                    <div class="small text-secondary">Description</div>
                                    <div class="text-dark small mt-1"><?php echo htmlspecialchars($t['description'] ?? 'No description provided.', ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                                <div class="d-flex justify-content-between py-2 border-top border-bottom small">
                                    <span class="text-secondary">Status:</span>
                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo $statusLabel; ?></span>
                                </div>
                                <div class="d-flex justify-content-between py-2 border-bottom small">
                                    <span class="text-secondary">Assigned Week:</span>
                                    <span class="fw-semibold text-dark">Week <?php echo (int)($t['week_number'] ?? 1); ?></span>
                                </div>

                                <?php if (!empty($t['leader_feedback'])): ?>
                                    <div class="alert alert-warning border mt-3 mb-0 small">
                                        <i class="bi bi-chat-quote-fill me-1"></i> <strong>Reviewer Feedback:</strong><br>
                                        <?php echo htmlspecialchars($t['leader_feedback'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($t['completion_evidence'])): ?>
                                    <div class="mt-3">
                                        <div class="small text-secondary mb-1">Attached Evidence:</div>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/evidence/' . (int)$t['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary w-100 text-truncate">
                                            <i class="bi bi-download me-1"></i> Download Submitted Evidence
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="modal-footer border-0 pt-0">
                                <?php if (!$isApproved): ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm w-100">
                                        <i class="bi bi-list-check me-1" aria-hidden="true"></i>Go to Task Completion &rarr;
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

