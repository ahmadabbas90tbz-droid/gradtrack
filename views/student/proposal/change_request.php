<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
?>

<div class="row justify-content-center m-0">
    <div class="col-12 col-xl-11">
        <!-- Top Back Bar -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <?php echo smart_back_button($baseUrl . '/student/project'); ?>
            </div>
            <div>
                <span class="badge bg-warning text-dark border px-3 py-1">
                    <i class="bi bi-pencil-square me-1"></i> Formal Proposal Change Request
                </span>
            </div>
        </div>

        <!-- Header Card -->
        <div class="card border-0 shadow-sm rounded-3 bg-white mb-4">
            <div class="card-header bg-warning-subtle text-dark border-bottom p-3">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div>
                        <span class="badge bg-warning text-dark text-uppercase px-2 py-1 mb-2">Proposal Amendment</span>
                        <h3 class="fw-bold text-dark mb-1">Request Changes to Approved Proposal</h3>
                        <p class="text-secondary small mb-0">Currently Active Version: <strong>v<?php echo (int)($currentVersion['version_no'] ?? 1); ?></strong> &bull; <?php echo !empty($group['is_solo']) ? 'Project' : 'Group'; ?>: <strong><?php echo htmlspecialchars(!empty($group['is_solo']) ? ($data['solo_project']['title'] ?? 'Solo FYP Project') : ($group['group_name'] ?? ($group['title'] ?? 'FYP Group')), ENT_QUOTES, 'UTF-8'); ?></strong> (<?php echo htmlspecialchars($group['group_code'] ?? ($data['solo_project']['class_code'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)</p>
                    </div>
                    <div class="text-md-end">
                        <span class="badge bg-white text-dark border px-3 py-2">
                            Supervisor: <?php echo htmlspecialchars($group['supervisor_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="card-body p-4">
                <!-- Important Notice -->
                <div class="alert alert-info border d-flex align-items-start gap-3 mb-4">
                    <i class="bi bi-info-circle-fill fs-4 text-info flex-shrink-0 mt-1"></i>
                    <div>
                        <h6 class="fw-bold mb-1">How Proposal Change Requests Work</h6>
                        <p class="small mb-0">
                            Submitting this form creates a proposed draft version (<strong>v<?php echo (int)(($currentVersion['version_no'] ?? 1) + 1); ?></strong>) and sends it to your supervisor for review. 
                            <strong>Your active approved proposal v<?php echo (int)($currentVersion['version_no'] ?? 1); ?> remains officially active and untouched</strong> until your supervisor reviews and accepts your requested changes. If declined, your existing approved proposal remains intact.
                        </p>
                    </div>
                </div>

                <form action="<?php echo htmlspecialchars($baseUrl . '/student/proposals/change-request', ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data">
                    <?php echo Csrf::field(); ?>

                    <!-- Mandatory Justification Reason -->
                    <div class="p-4 bg-warning-subtle rounded-3 border border-warning mb-4">
                        <label for="change_reason" class="form-label fw-bold text-dark fs-6">
                            <i class="bi bi-chat-left-text-fill text-warning me-1"></i> Reason for Proposal Changes <span class="text-danger">* (Mandatory)</span>
                        </label>
                        <textarea name="change_reason" id="change_reason" rows="3" class="form-control bg-white <?= has_error('change_reason') ? 'is-invalid' : '' ?>" placeholder="Explain the specific technical, scope, or methodology reasons justifying these changes (minimum 10 characters)..." required minlength="10"><?php echo htmlspecialchars(old('change_reason'), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <?= form_error('change_reason') ?>
                        <div class="form-text small text-dark mt-1">
                            Your supervisor will review this justification reason side-by-side with your modifications before deciding to accept or decline.
                        </div>
                    </div>

                    <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">Proposed Proposal Specifications</h5>

                    <!-- 1. Project Title -->
                    <div class="mb-3">
                        <label for="title" class="form-label fw-bold text-dark">Project Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="title" class="form-control <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?php echo htmlspecialchars(old('title', $currentVersion['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter your final year project title." required minlength="3" maxlength="255">
                        <div class="form-text small text-secondary">Enter a clear and meaningful title that represents your project idea.</div>
                        <?= form_error('title') ?>
                    </div>

                    <!-- 2. Introduction -->
                    <div class="mb-3">
                        <label for="introduction" class="form-label fw-bold text-dark">Introduction <span class="text-danger">*</span></label>
                        <textarea name="introduction" id="introduction" rows="4" class="form-control <?= has_error('introduction') ? 'is-invalid' : '' ?>" placeholder="Write your project introduction here..." required minlength="5"><?php echo htmlspecialchars(old('introduction', $currentVersion['introduction'] ?? ($currentVersion['description'] ?? ($currentVersion['summary'] ?? ''))), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Briefly introduce your project and explain its main purpose.</div>
                        <?= form_error('introduction') ?>
                    </div>

                    <!-- 3. Problem Statement -->
                    <div class="mb-3">
                        <label for="problem_statement" class="form-label fw-bold text-dark">Problem Statement <span class="text-danger">*</span></label>
                        <textarea name="problem_statement" id="problem_statement" rows="4" class="form-control <?= has_error('problem_statement') ? 'is-invalid' : '' ?>" placeholder="Describe the problem your project will address..." required minlength="5"><?php echo htmlspecialchars(old('problem_statement', $currentVersion['problem_statement'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Describe the real-world problem your project aims to solve.</div>
                        <?= form_error('problem_statement') ?>
                    </div>

                    <!-- 4. Objective -->
                    <div class="mb-3">
                        <label for="objective" class="form-label fw-bold text-dark">Objective <span class="text-danger">*</span></label>
                        <textarea name="objective" id="objective" rows="4" class="form-control <?= has_error('objective') ? 'is-invalid' : '' ?>" placeholder="Describe the main objectives of your project..." required minlength="5"><?php echo htmlspecialchars(old('objective', $currentVersion['objective'] ?? ($currentVersion['objectives'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Explain the main goals and expected achievements of your project.</div>
                        <?= form_error('objective') ?>
                    </div>

                    <!-- 5. Scope -->
                    <div class="mb-3">
                        <label for="scope" class="form-label fw-bold text-dark">Scope <span class="text-danger">*</span></label>
                        <textarea name="scope" id="scope" rows="4" class="form-control <?= has_error('scope') ? 'is-invalid' : '' ?>" placeholder="Explain the scope and limitations of your project..." required minlength="5"><?php echo htmlspecialchars(old('scope', $currentVersion['scope'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Define what your project will cover and its key limitations.</div>
                        <?= form_error('scope') ?>
                    </div>

                    <!-- 6. Methodology -->
                    <div class="mb-3">
                        <label for="methodology" class="form-label fw-bold text-dark">Methodology <span class="text-danger">*</span></label>
                        <textarea name="methodology" id="methodology" rows="4" class="form-control <?= has_error('methodology') ? 'is-invalid' : '' ?>" placeholder="Describe your development approach and technologies..." required minlength="5"><?php echo htmlspecialchars(old('methodology', $currentVersion['methodology'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Explain the methods, technologies, and development approach you will use.</div>
                        <?= form_error('methodology') ?>
                    </div>

                    <!-- 7. Resources -->
                    <div class="mb-3">
                        <label for="resources" class="form-label fw-bold text-dark">Resources <span class="text-danger">*</span></label>
                        <textarea name="resources" id="resources" rows="4" class="form-control <?= has_error('resources') ? 'is-invalid' : '' ?>" placeholder="List the resources required to develop your project..." required minlength="5"><?php echo htmlspecialchars(old('resources', $currentVersion['resources'] ?? ($currentVersion['technologies'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">List the software, hardware, tools, and other resources required for your project.</div>
                        <?= form_error('resources') ?>
                    </div>

                    <!-- 8. Project Timeline -->
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark mb-1">8. Project Timeline &amp; Week-by-Week Plan <span class="text-danger">*</span></label>
                        <div class="form-text small text-secondary mb-3">
                            As Group Leader, define the project duration and week-by-week development tasks with deliverables. The final scheduled week is automatically locked for the Final Thesis Submission milestone.
                        </div>
                        <?php 
                        $widgetId = 'change_request_timeline';
                        $fieldName = 'project_timeline';
                        $initialData = old('project_timeline', $currentVersion['project_timeline'] ?? null);
                        require __DIR__ . '/../../partials/weekly_planning_form.php'; 
                        ?>
                        <?= form_error('project_timeline') ?>
                    </div>

                    <!-- 9. Estimated Budget -->
                    <div class="mb-3">
                        <label for="estimated_budget" class="form-label fw-bold text-dark">Estimated Budget <span class="text-danger">*</span></label>
                        <textarea name="estimated_budget" id="estimated_budget" rows="3" class="form-control <?= has_error('estimated_budget') ? 'is-invalid' : '' ?>" placeholder="Describe your project's estimated budget and expenses..." required minlength="2"><?php echo htmlspecialchars(old('estimated_budget', $currentVersion['estimated_budget'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Mention the estimated total cost and major expenses of your project.</div>
                        <?= form_error('estimated_budget') ?>
                    </div>

                    <!-- 10. Conclusion -->
                    <div class="mb-3">
                        <label for="conclusion" class="form-label fw-bold text-dark">Conclusion <span class="text-danger">*</span></label>
                        <textarea name="conclusion" id="conclusion" rows="4" class="form-control <?= has_error('conclusion') ? 'is-invalid' : '' ?>" placeholder="Write the conclusion of your proposed project..." required minlength="5"><?php echo htmlspecialchars(old('conclusion', $currentVersion['conclusion'] ?? ($currentVersion['expected_outcomes'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div class="form-text small text-secondary">Summarize your project idea, proposed solution, and expected benefits.</div>
                        <?= form_error('conclusion') ?>
                    </div>

                    <!-- Optional PDF Attachment -->
                    <div class="mb-4 p-3 bg-light rounded-3 border">
                        <label for="proposal_pdf" class="form-label fw-bold text-dark">Updated Supplementary PDF Document <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="file" name="proposal_pdf" id="proposal_pdf" class="form-control <?= has_error('proposal_pdf') ? 'is-invalid' : '' ?>" accept="application/pdf,.pdf">
                        <?= form_error('proposal_pdf') ?>
                        <div class="form-text small text-secondary mt-1">
                            Optional: Attach an updated PDF document (max 10 MB). If omitted, GradTrack will automatically generate a PDF from the structured fields above.
                        </div>
                        <?php if (!empty($old)): ?>
                            <div class="alert alert-info py-2 px-3 small mt-2 mb-0">
                                <i class="bi bi-info-circle me-1"></i> If you selected an updated PDF file previously, please re-attach it before submitting.
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Action Buttons -->
                    <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-4 py-2">
                            <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel
                        </a>
                        <button type="submit" class="btn btn-warning text-dark px-4 py-2 fw-bold shadow-sm">
                            <i class="bi bi-send me-1"></i> Submit Proposal Change Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
