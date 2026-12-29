<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$cr = $data['change_request'];
$currentVersion = $data['current_version'];
$proposedVersion = $data['proposed_version'];
$comparison = $data['comparison'];
$members = $data['members'] ?? [];

$modifiedCount = 0;
foreach ($comparison as $comp) {
    if (!empty($comp['is_modified'])) {
        $modifiedCount++;
    }
}
?>

<div class="row g-4 py-3 justify-content-center">
    <div class="col-12 col-xl-11">
        <!-- Header Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/proposals/change-requests'); ?>
        </div>
        <div class="mb-3">
            <h2 class="fw-bold text-dark mb-0">Proposal Change Request Review</h2>
            <p class="text-secondary small mb-0">
                Group: <strong><?php echo htmlspecialchars($cr['group_name'], ENT_QUOTES, 'UTF-8'); ?></strong> 
                (<?php echo htmlspecialchars($cr['group_code'], ENT_QUOTES, 'UTF-8'); ?>) &bull; 
                Class: <strong><?php echo htmlspecialchars($cr['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull; 
                Submitted by Group Leader <strong><?php echo htmlspecialchars($cr['leader_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>

        <!-- Justification Reason Banner -->
        <div class="card border-warning shadow-sm rounded-3 bg-white mb-4">
            <div class="card-header bg-warning-subtle text-dark border-bottom p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-chat-left-quote-fill me-1"></i> STUDENT JUSTIFICATION</span>
                    <h5 class="fw-bold text-dark mb-0">Reason for Requesting Changes</h5>
                </div>
                <div class="small text-secondary">
                    Submitted on <strong><?php echo htmlspecialchars(date('M d, Y · h:i A', strtotime($cr['created_at'])), ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>
            <div class="card-body p-4 bg-light-subtle">
                <div class="p-3 bg-white rounded-3 border border-warning-subtle fs-6" style="white-space: pre-wrap; line-height: 1.6;">
                    <?php echo htmlspecialchars($cr['change_reason'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div class="d-flex flex-wrap gap-3 mt-3 small text-secondary">
                    <span><i class="bi bi-check-circle text-success me-1"></i> <strong>Current Approved:</strong> v<?php echo (int)$currentVersion['version_no']; ?></span>
                    <span><i class="bi bi-arrow-right text-muted me-1"></i> <strong>Proposed Revision:</strong> v<?php echo (int)$proposedVersion['version_no']; ?></span>
                    <span><i class="bi bi-pencil-fill text-warning me-1"></i> <strong>Changed Fields:</strong> <?php echo $modifiedCount; ?> of <?php echo count($comparison); ?></span>
                </div>
            </div>
        </div>

        <!-- Side-by-Side Comparison Container -->
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden mb-4">
            <div class="card-header bg-white border-bottom p-3">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">Side-by-Side Proposal Comparison</h5>
                        <small class="text-secondary">Review changes between the currently approved proposal and the student's proposed version.</small>
                    </div>
                    <div class="d-flex gap-2">
                        <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i> Yellow = Modified</span>
                        <span class="badge bg-light text-secondary border px-2 py-1">Gray = Unchanged</span>
                    </div>
                </div>
            </div>

            <div class="card-body p-0">
                <!-- Comparison Header -->
                <div class="row g-0 border-bottom bg-light text-dark fw-bold py-2 px-3 small text-uppercase">
                    <div class="col-md-3">Field</div>
                    <div class="col-md-4 border-start ps-3">Current Active Proposal (v<?php echo (int)$currentVersion['version_no']; ?>)</div>
                    <div class="col-md-5 border-start ps-3">Proposed Proposal Revision (v<?php echo (int)$proposedVersion['version_no']; ?>)</div>
                </div>

                <!-- Comparison Rows -->
                <?php foreach ($comparison as $key => $item): ?>
                    <?php $isMod = !empty($item['is_modified']); ?>
                    <div class="row g-0 border-bottom p-3 align-items-stretch <?php echo $isMod ? 'bg-warning-subtle' : 'bg-white'; ?>">
                        <div class="col-md-3 pe-3 mb-2 mb-md-0">
                            <span class="fw-bold text-dark d-block"><?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if ($isMod): ?>
                                <span class="badge bg-warning text-dark px-2 py-1 small mt-1">
                                    <i class="bi bi-pencil-fill me-1"></i> Modified
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border small mt-1">Unchanged</span>
                            <?php endif; ?>
                        </div>

                        <!-- Current Approved Value -->
                        <div class="col-md-4 border-start ps-md-3 pe-md-3 mb-2 mb-md-0">
                            <div class="small text-muted fw-semibold mb-1 d-md-none">Current Active:</div>
                            <div class="p-2 bg-white rounded border small" style="white-space: pre-wrap; line-height: 1.5; max-height: 250px; overflow-y: auto;">
                                <?php echo htmlspecialchars($item['current'] ?: '— (Empty)', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>

                        <!-- Proposed Value -->
                        <div class="col-md-5 border-start ps-md-3">
                            <div class="small text-muted fw-semibold mb-1 d-md-none">Proposed Revision:</div>
                            <div class="p-2 rounded border small <?php echo $isMod ? 'bg-white border-warning fw-semibold text-dark' : 'bg-white'; ?>" style="white-space: pre-wrap; line-height: 1.5; max-height: 250px; overflow-y: auto;">
                                <?php echo htmlspecialchars($item['proposed'] ?: '— (Empty)', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Supervisor Review Decision Form -->
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">
                <i class="bi bi-shield-check text-primary me-2"></i>Supervisor Decision &amp; Feedback
            </h5>

            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/change-requests/' . (int)$cr['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="changeReviewForm">
                <?php echo Csrf::field(); ?>

                <div class="mb-4">
                    <label class="form-label fw-bold text-dark mb-2">Select Your Decision <span class="text-danger">*</span></label>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light-subtle h-100">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="decision" id="decision_accept" value="accepted" required>
                                    <label class="form-check-label fw-bold text-success fs-6" for="decision_accept">
                                        <i class="bi bi-check-circle-fill me-1"></i> Accept Proposed Changes
                                    </label>
                                </div>
                                <p class="small text-secondary mb-0 mt-2 ms-4">
                                    Promotes proposed version v<?php echo (int)$proposedVersion['version_no']; ?> to the officially active approved proposal. Version history is fully preserved.
                                </p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light-subtle h-100">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="decision" id="decision_decline" value="declined" required>
                                    <label class="form-check-label fw-bold text-danger fs-6" for="decision_decline">
                                        <i class="bi bi-x-circle-fill me-1"></i> Decline Changes
                                    </label>
                                </div>
                                <p class="small text-secondary mb-0 mt-2 ms-4">
                                    Declines the change request. The currently approved proposal v<?php echo (int)$currentVersion['version_no']; ?> remains in full effect with zero alterations.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="feedback_text" class="form-label fw-bold text-dark">
                        Supervisor Feedback &amp; Decision Comments <span class="text-danger">* (Required if declining)</span>
                    </label>
                    <textarea name="feedback_text" id="feedback_text" rows="4" class="form-control" placeholder="Provide constructive explanation, rationale, or guidance regarding your decision for the Group Leader..."></textarea>
                    <div class="form-text small text-secondary">
                        The Group Leader will be notified via email and in-app alert with your decision and feedback.
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-4 py-2">
                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel
                    </a>
                    <button type="submit" class="btn btn-primary px-5 py-2 fw-semibold shadow-sm" data-confirm="Confirm and submit your official review decision for this proposal change request?">
                        <i class="bi bi-check-lg me-1"></i> Submit Review Decision
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
