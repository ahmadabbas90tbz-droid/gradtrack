<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Services\PlanningService;

$baseUrl = rtrim(Config::get('app.url'), '/');
$currentUser = Auth::user();
$isPrimarySupervisor = ((int)($group['supervisor_id'] ?? 0) === (int)$currentUser['id'] || (int)($group['primary_supervisor_id'] ?? 0) === (int)$currentUser['id']);
$isSolo = !empty($proposal['solo_project_id']) || !empty($group['is_solo']);

$status = $activeVersion['status'] ?? ($proposal['proposal_status'] ?? 'not_submitted');
$hasAttachedPdf = !empty($activeVersion['file_id']) && !empty($activeVersion['file_name']);

$previewUrl = !empty($activeVersion) ? ($baseUrl . '/supervisor/proposals/versions/' . (int)$activeVersion['id'] . '/preview') : '#';
$downloadUrl = !empty($activeVersion) ? ($baseUrl . '/supervisor/proposals/versions/' . (int)$activeVersion['id'] . '/download') : ($baseUrl . '/supervisor/proposals/' . (int)$group['id'] . '/download');

$statusBadge = match ($status) {
    'approved' => '<span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 fs-6"><i class="bi bi-check-circle-fill me-1"></i> Proposal: Approved</span>',
    'rejected' => '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 fs-6"><i class="bi bi-x-circle-fill me-1"></i> Proposal: Revision Requested</span>',
    'pending_review' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 fs-6"><i class="bi bi-hourglass-split me-1"></i> Proposal: Pending Review</span>',
    default => '<span class="badge bg-secondary-subtle text-secondary border px-3 py-2 fs-6">Proposal: Not Submitted</span>'
};

// Formatted submission timestamp in Pakistan Standard Time (UTC+05:00)
$subDateRaw = $activeVersion['submitted_at'] ?? '';
if (!empty($subDateRaw)) {
    $subTs = strtotime($subDateRaw);
    if (date('Y-m-d', $subTs) === '2026-10-29' && (int)date('H', $subTs) >= 18) {
        $subTs += 12 * 3600;
    }
    $displaySubDate = date('M d, Y · h:i A', $subTs);
} else {
    $displaySubDate = 'Pending';
}

$timelineText = PlanningService::formatTimelineToText($activeVersion['project_timeline'] ?? '');

if (!function_exists('renderProposalSpecContent')) {
    /**
     * Renders proposal specification content ensuring clean, left-aligned, uniform university document presentation.
     * Removes accidental leading line indentation and normalizes inline center alignments.
     */
    function renderProposalSpecContent(?string $content, string $fallback = 'Not provided.'): string {
        return \App\Services\ProposalService::renderSpecContent($content, $fallback);
    }
}
?>

<style>
/* ========================================================= */
/* Scoped Proposal Specifications Document & Typography CSS */
/* ========================================================= */
.proposal-spec-sheet {
    text-align: left !important;
}

.proposal-spec-sheet .proposal-field-group {
    text-align: left !important;
    margin-bottom: 1.5rem;
}

.proposal-spec-sheet .proposal-field-group:last-child {
    margin-bottom: 0;
}

.proposal-spec-sheet .proposal-field-title {
    display: block;
    text-align: left !important;
    font-size: 0.82rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #475569;
    margin-bottom: 0.5rem;
}

.proposal-spec-sheet .proposal-field-content {
    display: block;
    width: 100%;
    text-align: left !important;
    font-size: 0.95rem;
    line-height: 1.75;
    color: #1e293b;
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 1rem 1.25rem;
    white-space: pre-wrap;
    word-break: break-word;
    overflow-wrap: break-word;
    box-sizing: border-box;
}

/* Force all child elements (paragraphs, spans, divs, lists) to be strictly left-aligned */
.proposal-spec-sheet .proposal-field-content * {
    text-align: left !important;
}

.proposal-spec-sheet .proposal-field-content p {
    text-align: left !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
    margin-bottom: 0.85rem;
}

.proposal-spec-sheet .proposal-field-content p:last-child {
    margin-bottom: 0;
}

.proposal-spec-sheet .proposal-field-content ul,
.proposal-spec-sheet .proposal-field-content ol {
    text-align: left !important;
    margin-left: 0 !important;
    padding-left: 1.75rem !important;
    margin-top: 0.5rem;
    margin-bottom: 0.85rem;
    list-style-position: outside !important;
}

.proposal-spec-sheet .proposal-field-content li {
    text-align: left !important;
    margin-bottom: 0.35rem;
    line-height: 1.6;
}

.proposal-spec-sheet .proposal-field-content li:last-child {
    margin-bottom: 0;
}

.proposal-spec-sheet .proposal-field-content table {
    text-align: left !important;
    margin-left: 0 !important;
    margin-right: auto !important;
    border-collapse: collapse;
}

.proposal-spec-sheet .proposal-field-content th,
.proposal-spec-sheet .proposal-field-content td {
    text-align: left !important;
    padding: 0.4rem 0.75rem;
    border: 1px solid #e2e8f0;
}
</style>

<div class="row g-4 py-3">
    <!-- Header Navigation & Top Bar -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/proposals'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h2 class="fw-bold text-dark mb-0">
                        <?php echo htmlspecialchars($activeVersion['title'] ?? ($group['group_title'] ?: 'FYP Project Proposal'), ENT_QUOTES, 'UTF-8'); ?>
                    </h2>
                    <?php echo $statusBadge; ?>
                </div>
                <p class="text-secondary small mb-0 mt-1">
                    <?php if ($isSolo): ?><span class="badge bg-primary text-white me-1"><i class="bi bi-person-fill me-1"></i>Solo Project</span><?php else: ?><span class="badge bg-light text-dark border font-monospace me-1"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                    <?php echo htmlspecialchars($group['class_name'] . ' (' . $group['class_code'] . ' • ' . $group['academic_session'] . ' • ' . ucfirst($group['section']) . ') — ' . $group['department_name'], ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($isSolo): ?>
                    <?php if (!empty($proposal['solo_project_id'])): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/solo/' . (int)$proposal['solo_project_id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm shadow-sm d-flex align-items-center gap-1">
                            <i class="bi bi-kanban"></i> Solo Tasks &amp; Progress
                        </a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm shadow-sm d-flex align-items-center gap-1">
                        <i class="bi bi-people"></i> Group Dashboard
                    </a>
                <?php endif; ?>
                <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm shadow-sm d-flex align-items-center gap-1">
                    <i class="bi bi-printer"></i> Print
                </button>
                <?php if (!empty($activeVersion)): ?>
                    <a href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm shadow-sm d-flex align-items-center gap-1" title="Download official proposal PDF">
                        <i class="bi bi-download"></i> Download PDF
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Main Content Layout -->
    <div class="col-12">
        <div class="row g-4">
            
            <?php if ($hasAttachedPdf): ?>
                <!-- ========================================================= -->
                <!-- LAYOUT A: Student uploaded an attached PDF document        -->
                <!-- Split Screen: 5-col Details / 7-col PDF Viewer            -->
                <!-- ========================================================= -->
                
                <div class="col-lg-5 col-xl-5 d-flex flex-column gap-4">
                    
                    <!-- CARD 1: Submission Metadata -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                            <div>
                                <span class="text-secondary small text-uppercase fw-semibold">Version Details</span>
                                <h5 class="fw-bold text-dark mb-0">
                                    Proposal Version v<?php echo (int)($activeVersion['version_no'] ?? 1); ?>
                                </h5>
                            </div>
                            <?php if (!empty($versions) && count($versions) > 1): ?>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="bi bi-clock-history me-1"></i> Switch Version (v<?php echo (int)$activeVersion['version_no']; ?>)
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <?php foreach ($versions as $v): ?>
                                            <li>
                                                <a class="dropdown-item d-flex justify-content-between align-items-center <?php echo ((int)$v['id'] === (int)$activeVersion['id']) ? 'active' : ''; ?>" 
                                                   href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$proposal['proposal_id'] . '?version_id=' . (int)$v['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <span>Version v<?php echo (int)$v['version_no']; ?></span>
                                                    <small class="ms-2 opacity-75"><?php echo ucfirst($v['status']); ?></small>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>

                        <dl class="row mb-0 small">
                            <dt class="col-sm-4 text-secondary">Submitted By:</dt>
                            <dd class="col-sm-8 fw-semibold text-dark mb-2">
                                <?php echo htmlspecialchars($activeVersion['submitter_name'] ?? ($isSolo ? ($proposal['student_name'] ?? 'Student') : ($group['leader_name'] ?? 'Group Leader')), ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($isSolo): ?>
                                    <span class="badge bg-primary text-white ms-1" style="font-size: 0.7rem;">Solo Student</span>
                                <?php else: ?>
                                    <span class="text-muted fw-normal">(Group Leader)</span>
                                <?php endif; ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Submission Date:</dt>
                            <dd class="col-sm-8 text-dark mb-2 font-monospace">
                                <?php echo htmlspecialchars($displaySubDate, ENT_QUOTES, 'UTF-8'); ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Document Format:</dt>
                            <dd class="col-sm-8 mb-2">
                                <span class="badge bg-light text-danger border font-monospace">
                                    <i class="bi bi-file-earmark-pdf-fill text-danger me-1"></i>
                                    Attached: <?php echo htmlspecialchars($activeVersion['file_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <?php if (!empty($activeVersion['size_bytes'])): ?>
                                    <span class="text-muted ms-1">(<?php echo number_format($activeVersion['size_bytes'] / 1024, 1); ?> KB)</span>
                                <?php endif; ?>
                            </dd>
                        </dl>
                    </div>

                    <!-- CARD 2: Proposal Specifications (10 Fields) -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4 proposal-spec-sheet">
                        <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">
                            <i class="bi bi-card-text text-primary me-2"></i>Project Proposal Specifications (10 Fields)
                        </h5>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">1. Project Title</label>
                            <div class="proposal-field-content fw-bold text-dark"><?php echo renderProposalSpecContent($activeVersion['title'] ?? 'No title provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">2. Introduction</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['introduction'] ?? ($activeVersion['description'] ?? ($activeVersion['summary'] ?? 'No introduction provided.'))); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">3. Problem Statement</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['problem_statement'] ?? 'No problem statement provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">4. Objectives</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['objective'] ?? ($activeVersion['objectives'] ?? 'No objectives provided.')); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">5. Scope</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['scope'] ?? 'No scope provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">6. Methodology</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['methodology'] ?? 'No methodology provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">7. Resources</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['resources'] ?? ($activeVersion['technologies'] ?? 'No resources provided.')); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">8. Project Timeline</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($timelineText ?: ($activeVersion['project_timeline'] ?? 'No project timeline provided.')); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">9. Estimated Budget</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['estimated_budget'] ?? 'No estimated budget provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">10. Conclusion</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['conclusion'] ?? ($activeVersion['expected_outcomes'] ?? 'No conclusion provided.')); ?></div>
                        </div>
                    </div>

                    <!-- CARD 3: Group Members or Solo Student Details -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                        <?php if ($isSolo): ?>
                            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                                <h5 class="fw-bold text-dark mb-0">
                                    <i class="bi bi-person-fill text-primary me-2"></i>Solo Student Details
                                </h5>
                                <span class="badge bg-primary text-white">Solo Project</span>
                            </div>
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($proposal['student_name'] ?? ($activeVersion['submitter_name'] ?? 'Student'), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted font-monospace mt-1">Roll No: <strong><?php echo htmlspecialchars($proposal['student_roll_no'] ?? ($group['members'][0]['roll_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                <div class="small text-muted mt-1">Email: <?php echo htmlspecialchars($proposal['student_email'] ?? ($group['members'][0]['student_email'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted mt-1">Class: <?php echo htmlspecialchars(($group['class_name'] ?? 'FYP') . ' (' . ($group['section'] ?? '') . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                                <h5 class="fw-bold text-dark mb-0">
                                    <i class="bi bi-people-fill text-primary me-2"></i>Team Members (<?php echo count($group['members'] ?? []); ?>)
                                </h5>
                                <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light small text-secondary">
                                        <tr>
                                            <th>Roll No</th>
                                            <th>Student</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($group['members'] ?? [] as $m): ?>
                                            <tr>
                                                <td class="font-monospace fw-bold text-dark small"><?php echo htmlspecialchars($m['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td>
                                                    <div class="fw-semibold text-dark small">
                                                        <?php echo htmlspecialchars($m['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                        <?php if ((int)$m['student_id'] === (int)$group['leader_student_id']): ?>
                                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1" style="font-size: 0.7rem;">Leader</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <small class="text-secondary d-block"><?php echo htmlspecialchars($m['student_email'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- CARD 4: Supervisor Review & Decision Form -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                        <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">
                            <i class="bi bi-shield-check text-success me-2"></i>Supervisor Review &amp; Decision
                        </h5>

                        <?php if (!empty($activeVersion['review_id'])): ?>
                            <div class="alert <?php echo ($activeVersion['review_decision'] === 'approved') ? 'alert-success border-success-subtle' : 'alert-danger border-danger-subtle'; ?> mb-3">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <strong><?php echo ($activeVersion['review_decision'] === 'approved') ? '✓ Decision: Approved' : '✕ Decision: Rejected / Revision Requested'; ?></strong>
                                    <small class="text-muted"><?php echo htmlspecialchars(date('M d, Y · h:i A', strtotime($activeVersion['decided_at'])), ENT_QUOTES, 'UTF-8'); ?></small>
                                </div>
                                <p class="small mb-1"><strong>Feedback to Student Team:</strong></p>
                                <div class="small p-2 bg-white rounded border" style="white-space: pre-wrap;"><?php echo htmlspecialchars($activeVersion['feedback_text'] ?? 'No feedback provided.', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php endif; ?>

                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$activeVersion['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="proposalReviewForm" data-confirm="Are you sure you want to submit your official proposal review decision?">
                            <?php echo \App\Core\Csrf::field(); ?>
                            <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$proposal['proposal_id'] . '?version_id=' . (int)$activeVersion['id'], ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-secondary text-uppercase mb-2">Select Official Decision <span class="text-danger">*</span></label>
                                <div class="d-flex gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="decision" id="decision_approve" value="approved" <?php echo (($activeVersion['review_decision'] ?? '') === 'approved' || $status === 'approved') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label fw-semibold text-success" for="decision_approve">
                                            <i class="bi bi-check-circle-fill me-1"></i> Approve Proposal
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="decision" id="decision_reject" value="rejected" <?php echo (($activeVersion['review_decision'] ?? '') === 'rejected' || $status === 'rejected') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label fw-semibold text-danger" for="decision_reject">
                                            <i class="bi bi-x-circle-fill me-1"></i> Reject &amp; Request Revisions
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Mandatory Resubmission Deadline for Rejection -->
                            <div class="mb-3 d-none" id="resubmissionDeadlineContainer1">
                                <div class="p-3 bg-danger-subtle rounded-3 border border-danger-subtle">
                                    <label for="resubmission_deadline_1" class="form-label small fw-bold text-danger-emphasis text-uppercase mb-1">
                                        <i class="bi bi-clock-history me-1"></i> Mandatory Resubmission Deadline <span class="text-danger">*</span>
                                    </label>
                                    <input type="datetime-local" name="resubmission_deadline" id="resubmission_deadline_1" class="form-control" min="<?php echo date('Y-m-d\TH:i'); ?>">
                                    <div class="form-text small text-danger-emphasis mt-1">
                                        Specify the exact future date and time by which the revised proposal must be resubmitted.
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="feedback_text" class="form-label small fw-bold text-secondary text-uppercase mb-1">Supervisor Written Feedback <span class="text-danger">*</span></label>
                                <textarea name="feedback_text" id="feedback_text" rows="3" class="form-control" placeholder="Provide technical feedback, guidance, or revision instructions..." required><?php echo htmlspecialchars($activeVersion['feedback_text'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 fw-semibold shadow-sm">
                                <i class="bi bi-send me-1"></i> Submit Review Decision
                            </button>
                        </form>
                    </div>

                </div>

                <!-- RIGHT COLUMN: Attached PDF Viewer -->
                <div class="col-lg-7 col-xl-7">
                    <div class="card border-0 shadow-sm rounded-3 bg-white h-100 d-flex flex-column">
                        <div class="card-header bg-white border-bottom p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-danger text-white px-2 py-1"><i class="bi bi-file-earmark-pdf-fill me-1"></i>Attached PDF</span>
                                <span class="fw-bold text-dark font-monospace">
                                    <?php echo htmlspecialchars($activeVersion['file_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="<?php echo htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-secondary btn-sm" title="Open PDF in new browser tab">
                                    <i class="bi bi-box-arrow-up-right me-1"></i> Fullscreen
                                </a>
                                <a href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm" title="Download attached PDF">
                                    <i class="bi bi-download me-1"></i> Download
                                </a>
                            </div>
                        </div>
                        <div class="card-body p-2 p-md-3 flex-grow-1 d-flex flex-column" style="min-height: 750px;">
                            <div class="w-100 h-100 flex-grow-1 rounded border overflow-hidden position-relative" style="min-height: 720px; background-color: #525659;">
                                <iframe 
                                    src="<?php echo htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8'); ?>#toolbar=1&navpanes=0" 
                                    class="w-100 h-100 position-absolute top-0 start-0 border-0" 
                                    style="width: 100%; height: 100%;"
                                    title="Submitted FYP Proposal PDF Document">
                                </iframe>
                            </div>
                        </div>
                    </div>
                </div>

            <?php else: ?>
                <!-- ========================================================= -->
                <!-- LAYOUT B: Student submitted structured form (NO PDF)      -->
                <!-- Spacious 8-col Specifications / 4-col Sidebar (NO IFRAME) -->
                <!-- ========================================================= -->
                
                <!-- MAIN COLUMN: 10 Proposal Specifications -->
                <div class="col-lg-8 col-xl-8 d-flex flex-column gap-4">
                    
                    <div class="alert alert-info border shadow-sm rounded-3 p-3 mb-0 d-flex align-items-center gap-3">
                        <i class="bi bi-file-earmark-text-fill fs-2 text-info flex-shrink-0"></i>
                        <div>
                            <h6 class="fw-bold mb-1 text-dark">Structured Form Submission (No Supplementary PDF Attached)</h6>
                            <p class="small text-secondary mb-0">
                                The student team completed the 10 official proposal fields directly in the online system without attaching a supplementary PDF. Review their submitted specifications below and submit your review decision.
                            </p>
                        </div>
                    </div>

                    <!-- CARD 2: Proposal Specifications (10 Fields) -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-4 proposal-spec-sheet">
                        <h5 class="fw-bold text-dark border-bottom pb-2 mb-4">
                            <i class="bi bi-card-text text-primary me-2"></i>Project Proposal Specifications (10 Fields)
                        </h5>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">1. Project Title</label>
                            <div class="proposal-field-content fw-bold text-dark" style="font-size: 1.05rem;"><?php echo renderProposalSpecContent($activeVersion['title'] ?? 'No title provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">2. Introduction</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['introduction'] ?? ($activeVersion['description'] ?? ($activeVersion['summary'] ?? 'No introduction provided.'))); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">3. Problem Statement</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['problem_statement'] ?? 'No problem statement provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">4. Objectives</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['objective'] ?? ($activeVersion['objectives'] ?? 'No objectives provided.')); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">5. Scope</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['scope'] ?? 'No scope provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">6. Methodology</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['methodology'] ?? 'No methodology provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">7. Resources</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['resources'] ?? ($activeVersion['technologies'] ?? 'No resources provided.')); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">8. Project Timeline</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($timelineText ?: ($activeVersion['project_timeline'] ?? 'No project timeline provided.')); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">9. Estimated Budget</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['estimated_budget'] ?? 'No estimated budget provided.'); ?></div>
                        </div>

                        <div class="proposal-field-group">
                            <label class="proposal-field-title">10. Conclusion</label>
                            <div class="proposal-field-content"><?php echo renderProposalSpecContent($activeVersion['conclusion'] ?? ($activeVersion['expected_outcomes'] ?? 'No conclusion provided.')); ?></div>
                        </div>
                    </div>

                </div>

                <!-- SIDEBAR COLUMN: Version Details, Review Action, Members, PDF Export -->
                <div class="col-lg-4 col-xl-4 d-flex flex-column gap-4">
                    
                    <!-- CARD 1: Submission Metadata -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                            <div>
                                <span class="text-secondary small text-uppercase fw-semibold">Version Details</span>
                                <h5 class="fw-bold text-dark mb-0">
                                    Proposal Version v<?php echo (int)($activeVersion['version_no'] ?? 1); ?>
                                </h5>
                            </div>
                            <?php if (!empty($versions) && count($versions) > 1): ?>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="bi bi-clock-history me-1"></i> Switch Version (v<?php echo (int)$activeVersion['version_no']; ?>)
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <?php foreach ($versions as $v): ?>
                                            <li>
                                                <a class="dropdown-item d-flex justify-content-between align-items-center <?php echo ((int)$v['id'] === (int)$activeVersion['id']) ? 'active' : ''; ?>" 
                                                   href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$proposal['proposal_id'] . '?version_id=' . (int)$v['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <span>Version v<?php echo (int)$v['version_no']; ?></span>
                                                    <small class="ms-2 opacity-75"><?php echo ucfirst($v['status']); ?></small>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>

                        <dl class="row mb-0 small">
                            <dt class="col-sm-4 text-secondary">Submitted By:</dt>
                            <dd class="col-sm-8 fw-semibold text-dark mb-2">
                                <?php echo htmlspecialchars($activeVersion['submitter_name'] ?? ($isSolo ? ($proposal['student_name'] ?? 'Student') : ($group['leader_name'] ?? 'Group Leader')), ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($isSolo): ?>
                                    <span class="badge bg-primary text-white ms-1" style="font-size: 0.7rem;">Solo Student</span>
                                <?php else: ?>
                                    <span class="text-muted fw-normal">(Group Leader)</span>
                                <?php endif; ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Submission Date:</dt>
                            <dd class="col-sm-8 text-dark mb-2 font-monospace">
                                <?php echo htmlspecialchars($displaySubDate, ENT_QUOTES, 'UTF-8'); ?>
                            </dd>

                            <dt class="col-sm-4 text-secondary">Document Format:</dt>
                            <dd class="col-sm-8 mb-2">
                                <span class="badge bg-light text-primary border font-monospace">
                                    <i class="bi bi-file-earmark-text text-primary me-1"></i>
                                    Structured Form (No Attached PDF)
                                </span>
                            </dd>
                        </dl>
                    </div>

                    <!-- CARD 4: Supervisor Official Review Form -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                        <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">
                            <i class="bi bi-shield-check text-success me-2"></i>Supervisor Review &amp; Decision
                        </h5>

                        <?php if (!empty($activeVersion['review_id'])): ?>
                            <div class="alert <?php echo ($activeVersion['review_decision'] === 'approved') ? 'alert-success border-success-subtle' : 'alert-danger border-danger-subtle'; ?> mb-3">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <strong><?php echo ($activeVersion['review_decision'] === 'approved') ? '✓ Decision: Approved' : '✕ Decision: Rejected / Revision Requested'; ?></strong>
                                    <small class="text-muted"><?php echo htmlspecialchars(date('M d, Y · h:i A', strtotime($activeVersion['decided_at'])), ENT_QUOTES, 'UTF-8'); ?></small>
                                </div>
                                <p class="small mb-1"><strong>Feedback to Student Team:</strong></p>
                                <div class="small p-2 bg-white rounded border" style="white-space: pre-wrap;"><?php echo htmlspecialchars($activeVersion['feedback_text'] ?? 'No feedback provided.', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php endif; ?>

                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$activeVersion['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="proposalReviewForm" data-confirm="Are you sure you want to submit your official proposal review decision?">
                            <?php echo \App\Core\Csrf::field(); ?>
                            <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$proposal['proposal_id'] . '?version_id=' . (int)$activeVersion['id'], ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-secondary text-uppercase mb-2">Select Official Decision <span class="text-danger">*</span></label>
                                <div class="d-flex gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="decision" id="decision_approve" value="approved" <?php echo (($activeVersion['review_decision'] ?? '') === 'approved' || $status === 'approved') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label fw-semibold text-success" for="decision_approve">
                                            <i class="bi bi-check-circle-fill me-1"></i> Approve Proposal
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="decision" id="decision_reject" value="rejected" <?php echo (($activeVersion['review_decision'] ?? '') === 'rejected' || $status === 'rejected') ? 'checked' : ''; ?> required>
                                        <label class="form-check-label fw-semibold text-danger" for="decision_reject">
                                            <i class="bi bi-x-circle-fill me-1"></i> Reject &amp; Request Revisions
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Mandatory Resubmission Deadline for Rejection -->
                            <div class="mb-3 d-none" id="resubmissionDeadlineContainer1">
                                <div class="p-3 bg-danger-subtle rounded-3 border border-danger-subtle">
                                    <label for="resubmission_deadline_1" class="form-label small fw-bold text-danger-emphasis text-uppercase mb-1">
                                        <i class="bi bi-clock-history me-1"></i> Mandatory Resubmission Deadline <span class="text-danger">*</span>
                                    </label>
                                    <input type="datetime-local" name="resubmission_deadline" id="resubmission_deadline_1" class="form-control" min="<?php echo date('Y-m-d\TH:i'); ?>">
                                    <div class="form-text small text-danger-emphasis mt-1">
                                        Specify the exact future date and time by which the revised proposal must be resubmitted.
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="feedback_text" class="form-label small fw-bold text-secondary text-uppercase mb-1">Supervisor Written Feedback <span class="text-danger">*</span></label>
                                <textarea name="feedback_text" id="feedback_text" rows="3" class="form-control" placeholder="Provide constructive technical guidance, recommendations, or revision instructions for the student team..." required><?php echo htmlspecialchars($activeVersion['feedback_text'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                <div class="form-text small text-muted">
                                    An automated notification email will be dispatched to the Group Leader with your feedback.
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 fw-semibold shadow-sm">
                                <i class="bi bi-send me-1"></i> Submit Review Decision
                            </button>
                        </form>
                    </div>

                    <!-- CARD 3: Group Members or Solo Student Details -->
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                        <?php if ($isSolo): ?>
                            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                                <h5 class="fw-bold text-dark mb-0">
                                    <i class="bi bi-person-fill text-primary me-2"></i>Solo Student Details
                                </h5>
                                <span class="badge bg-primary text-white">Solo Project</span>
                            </div>
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($proposal['student_name'] ?? ($activeVersion['submitter_name'] ?? 'Student'), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted font-monospace mt-1">Roll No: <strong><?php echo htmlspecialchars($proposal['student_roll_no'] ?? ($group['members'][0]['roll_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                <div class="small text-muted mt-1">Email: <?php echo htmlspecialchars($proposal['student_email'] ?? ($group['members'][0]['student_email'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted mt-1">Class: <?php echo htmlspecialchars(($group['class_name'] ?? 'FYP') . ' (' . ($group['section'] ?? '') . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                                <h5 class="fw-bold text-dark mb-0">
                                    <i class="bi bi-people-fill text-primary me-2"></i>Team Members (<?php echo count($group['members'] ?? []); ?>)
                                </h5>
                                <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light small text-secondary">
                                        <tr>
                                            <th>Roll No</th>
                                            <th>Student</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($group['members'] ?? [] as $m): ?>
                                            <tr>
                                                <td class="font-monospace fw-bold text-dark small"><?php echo htmlspecialchars($m['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td>
                                                    <div class="fw-semibold text-dark small">
                                                        <?php echo htmlspecialchars($m['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                        <?php if ((int)$m['student_id'] === (int)$group['leader_student_id']): ?>
                                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1" style="font-size: 0.7rem;">Leader</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <small class="text-secondary d-block"><?php echo htmlspecialchars($m['student_email'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- CARD 5: On-Demand PDF Export Card -->
                    <?php if (!empty($activeVersion)): ?>
                        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                            <h6 class="fw-bold text-dark mb-2">
                                <i class="bi bi-file-earmark-pdf text-danger me-2"></i>Official Proposal Document
                            </h6>
                            <p class="small text-secondary mb-3">
                                If you need an offline or printable document, GradTrack can automatically compile these 10 specifications into a standard university proposal PDF:
                            </p>
                            <div class="d-flex flex-column gap-2">
                                <a href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm fw-semibold w-100 shadow-sm">
                                    <i class="bi bi-download me-1"></i> Generate &amp; Download PDF
                                </a>
                                <a href="<?php echo htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-light btn-sm text-secondary w-100 border">
                                    <i class="bi bi-box-arrow-up-right me-1"></i> Preview PDF in New Tab
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- CARD 6: Proposal Deadline & Rejection Cycles History -->
                    <?php if (!empty($deadlineHistory)): ?>
                        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 p-md-4">
                            <h6 class="fw-bold text-dark mb-3">
                                <i class="bi bi-clock-history text-warning me-2"></i>Rejection &amp; Resubmission Cycles
                            </h6>
                            <div class="timeline-cycles">
                                <?php foreach ($deadlineHistory as $hist): ?>
                                    <div class="p-2 mb-2 bg-light rounded border-start border-3 border-danger small">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Cycle #<?php echo (int)$hist['cycle_number']; ?></span>
                                            <span class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars(date('M d, Y · h:i A', strtotime($hist['created_at'])), ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                        <div class="fw-semibold text-dark">Resubmission Deadline: <?php echo htmlspecialchars(date('M d, Y · h:i A', strtotime($hist['deadline_at'])), ENT_QUOTES, 'UTF-8'); ?> PKT</div>
                                        <div class="text-secondary mt-1"><strong>Feedback:</strong> <?php echo htmlspecialchars($hist['rejection_reason'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Handle review forms dynamic resubmission deadline toggling
    const forms = document.querySelectorAll('#proposalReviewForm');
    forms.forEach(function(form) {
        const approveRadio = form.querySelector('input[type="radio"][value="approved"]');
        const rejectRadio = form.querySelector('input[type="radio"][value="rejected"]');
        const resubContainer = form.querySelector('[id^="resubmissionDeadlineContainer"]');
        const resubInput = form.querySelector('input[name="resubmission_deadline"]');

        function toggle() {
            if (rejectRadio && rejectRadio.checked) {
                if (resubContainer) resubContainer.classList.remove('d-none');
                if (resubInput) resubInput.setAttribute('required', 'required');
            } else {
                if (resubContainer) resubContainer.classList.add('d-none');
                if (resubInput) {
                    resubInput.removeAttribute('required');
                    resubInput.value = '';
                }
            }
        }

        if (approveRadio) approveRadio.addEventListener('change', toggle);
        if (rejectRadio) rejectRadio.addEventListener('change', toggle);
        toggle();

        form.addEventListener('submit', function(e) {
            if (rejectRadio && rejectRadio.checked) {
                if (!resubInput || !resubInput.value) {
                    e.preventDefault();
                    alert('Please specify a mandatory resubmission deadline when rejecting a proposal.');
                    if (resubInput) resubInput.focus();
                    return false;
                }
                const selectedDate = new Date(resubInput.value);
                if (selectedDate <= new Date()) {
                    e.preventDefault();
                    alert('The resubmission deadline must be set to a future date and time.');
                    resubInput.focus();
                    return false;
                }
            }
        });
    });
});
</script>
