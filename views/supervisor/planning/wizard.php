<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
$currentDuration = !empty($existingPlan['duration_weeks']) ? (int)$existingPlan['duration_weeks'] : 8;
$currentStartDate = !empty($existingPlan['start_date']) ? htmlspecialchars($existingPlan['start_date'], ENT_QUOTES, 'UTF-8') : date('Y-m-d');
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/groups/' . (int)$group['id']); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">Project Weekly Planning Setup</h2>
                <p class="text-secondary small mb-0">Automatic task generation using the 24-task software master template, worked presets (4, 6, 8, 10, 12 weeks), and custom project durations.</p>
            </div>
            <?php if (!empty($existingPlan)): ?>
                <div class="d-flex gap-2">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$existingPlan['plan']['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm">
                        <i class="bi bi-clock-history me-1"></i> View Plan (v<?php echo (int)$existingPlan['plan']['version_no']; ?> &mdash; <?php echo ucfirst($existingPlan['plan']['status']); ?>)
                    </a>
                    <?php if ($existingPlan['plan']['status'] === 'approved'): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$existingPlan['plan']['id'] . '/reschedule', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-warning btn-sm px-3 shadow-sm">
                            <i class="bi bi-calendar2-range me-1"></i> Reschedule Project
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Proposal Approval Notification Alert -->
    <?php if (!empty($isApprovedRedirect)): ?>
        <div class="col-12">
            <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-3 p-3">
                <i class="bi bi-check-circle-fill fs-2 text-success"></i>
                <div class="flex-grow-1">
                    <h5 class="fw-bold mb-1">Proposal Approved Successfully!</h5>
                    <p class="mb-0 text-dark small">
                        Project proposal approved successfully. Now select the project duration to generate the weekly development schedule.
                    </p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Comprehensive Project Metadata Banner -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <div class="row g-3">
                <div class="col-md-8">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                            <i class="bi bi-check-circle-fill me-1"></i> Proposal Approved
                        </span>
                        <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="text-muted small"><?php echo htmlspecialchars($group['class_name'] . ' (' . $group['class_code'] . ' • ' . $group['academic_session'] . ' • ' . ucfirst($group['section']) . ')', ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <h3 class="fw-bold text-dark mb-2">
                        <?php echo htmlspecialchars($group['project_title'] ?: ($group['title'] ?: 'FYP Project'), ENT_QUOTES, 'UTF-8'); ?>
                    </h3>
                    <?php if (!empty($group['project_summary'])): ?>
                        <div class="mb-2">
                            <span class="text-secondary small fw-bold text-uppercase d-block mb-1">Project Summary / Abstract:</span>
                            <div class="p-2 bg-light rounded text-secondary small border">
                                <?php echo htmlspecialchars($group['project_summary'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($group['project_objectives'])): ?>
                        <div>
                            <span class="text-secondary small fw-bold text-uppercase d-block mb-1">Key Objectives:</span>
                            <div class="p-2 bg-light rounded text-secondary small border">
                                <?php echo htmlspecialchars($group['project_objectives'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4 border-start-md ps-md-4 d-flex flex-column justify-content-between">
                    <div>
                        <span class="text-secondary small fw-semibold text-uppercase d-block">Group Leader</span>
                        <p class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($group['leader_name'] ?? 'Designated Student', ENT_QUOTES, 'UTF-8'); ?></p>
                        <p class="text-muted small mb-3"><?php echo htmlspecialchars($group['leader_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>

                        <span class="text-secondary small fw-semibold text-uppercase d-block">Supervising Faculty</span>
                        <p class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'); ?></p>
                        <p class="text-muted small mb-3"><?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>

                    <div class="p-2 bg-light rounded border text-secondary small">
                        <i class="bi bi-calendar3 me-1 text-primary"></i>
                        <strong>Standard Academic Week:</strong> Tuesday 00:00 &rarr; Monday 23:59:59 PKT.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Weekly Planning Form -->
    <div class="col-12">
        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'] . '/planning/generate', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="planningForm" class="needs-validation">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">

            <!-- SECTION 1: DURATION & TIMELINE SELECTION -->
            <div class="card border-0 shadow-sm rounded-3 bg-white mb-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="fw-bold text-dark mb-0">1. Select Project Duration &amp; Start Date</h5>
                </div>
                <div class="card-body p-4">
                    <label class="form-label fw-bold text-dark mb-2">
                        Select Project Duration Preset (Weeks) <span class="text-danger">*</span>
                    </label>

                    <!-- Worked Preset Pills (4, 6, 8, 10, 12 weeks) -->
                    <div class="row g-2 mb-3" id="presetButtonsRow">
                        <?php foreach ([4, 6, 8, 10, 12] as $pw): ?>
                            <?php $presetInfo = $presets[$pw] ?? null; ?>
                            <div class="col-6 col-md">
                                <button type="button" 
                                        class="btn btn-outline-primary w-100 py-2 d-flex flex-column align-items-center preset-pill <?php echo ($currentDuration === $pw) ? 'active' : ''; ?>" 
                                        data-weeks="<?php echo $pw; ?>"
                                        title="<?php echo htmlspecialchars($presetInfo['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="fs-4 fw-bold"><?php echo $pw; ?></span>
                                    <small class="fw-semibold">Weeks</small>
                                    <span class="badge <?php echo ($pw <= 6) ? 'bg-warning-subtle text-warning-emphasis' : 'bg-primary-subtle text-primary'; ?> mt-1" style="font-size: 0.65rem;">
                                        <?php echo ($pw === 4) ? 'Essential MVP' : (($pw === 6) ? 'Extended MVP' : (($pw === 8) ? 'Standard FYP' : (($pw === 10) ? 'Advanced FYP' : '3-Month Plan'))); ?>
                                    </span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label for="duration_weeks" class="form-label small fw-semibold text-secondary">Custom Duration (1&ndash;52 Weeks)</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="duration_weeks" name="duration_weeks" min="1" max="52" value="<?php echo $currentDuration; ?>" required>
                                <span class="input-group-text">Weeks</span>
                            </div>
                            <div class="form-text small">Enter any duration (e.g. 5, 7, 9, 11, 13, 16 weeks).</div>
                        </div>

                        <div class="col-md-4">
                            <label for="start_date" class="form-label small fw-semibold text-secondary">Project Start Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $currentStartDate; ?>" required>
                            <div class="form-text small">Automatically aligns with academic Tuesday-Monday period.</div>
                        </div>

                        <div class="col-md-4">
                            <div class="p-2 bg-light rounded border small text-secondary">
                                <span class="fw-bold text-dark d-block mb-1"><i class="bi bi-clock-history text-primary me-1"></i> Estimated Finish:</span>
                                <span id="calculatedEndDate" class="font-monospace fw-semibold text-dark">&mdash;</span>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label small fw-semibold text-secondary">Supervisor Planning Notes (Optional)</label>
                            <textarea class="form-control form-control-sm" id="notes" name="notes" rows="2" placeholder="Specific technical requirements, semester milestones, or evaluation notes for this group..."><?php echo !empty($existingPlan['notes']) ? htmlspecialchars($existingPlan['notes'], ENT_QUOTES, 'UTF-8') : ''; ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: 24-TASK SOFTWARE TEMPLATE & CORE MODULE CUSTOMIZATION -->
            <div class="card border-0 shadow-sm rounded-3 bg-white mb-4">
                <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">2. Software Master Template &amp; Project Core Modules</h5>
                        <small class="text-secondary">Based on the GradTrack 24-Task Master Catalogue. Customize Core Modules (T11&ndash;T13) with your approved project features.</small>
                    </div>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                        <i class="bi bi-layers-fill me-1"></i> 24-Task Reusable Library
                    </span>
                </div>
                <div class="card-body p-4">
                    
                    <!-- Notice on Core Modules Placeholder Replacement -->
                    <div class="alert alert-info border-0 shadow-sm p-3 mb-4">
                        <div class="d-flex gap-2">
                            <i class="bi bi-info-circle-fill text-info fs-5 mt-1"></i>
                            <div>
                                <h6 class="fw-bold mb-1">Project-Specific Core Modules (T11&ndash;T13)</h6>
                                <p class="small mb-0 text-dark">
                                    The 24 baseline tasks provide software development foundations (T01&ndash;T10) and delivery/QA (T19&ndash;T24). Tasks <strong>T11, T12, and T13</strong> are placeholders for your approved project's primary domain modules. Enter your project's modules below to customize the generated plan.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Core Module Inputs -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="card border p-3 h-100 bg-light-subtle">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-primary">T11 &mdash; Core Module 1</span>
                                    <span class="badge bg-secondary-subtle text-secondary small">High Complexity</span>
                                </div>
                                <label class="form-label small fw-semibold text-dark">Module 1 Title <span class="text-danger">*</span></label>
                                <input type="text" name="modules[0][name]" class="form-control form-control-sm mb-2" value="User Management &amp; Core Operations" placeholder="e.g. Patient Registration / Product Catalog">
                                <label class="form-label small text-secondary">Description / Scope</label>
                                <textarea name="modules[0][description]" class="form-control form-control-sm" rows="2" placeholder="First primary domain feature implementation..."></textarea>
                                <input type="hidden" name="modules[0][complexity]" value="high">
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card border p-3 h-100 bg-light-subtle">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-primary">T12 &mdash; Core Module 2</span>
                                    <span class="badge bg-secondary-subtle text-secondary small">High Complexity</span>
                                </div>
                                <label class="form-label small fw-semibold text-dark">Module 2 Title <span class="text-danger">*</span></label>
                                <input type="text" name="modules[1][name]" class="form-control form-control-sm mb-2" value="Primary Domain Logic &amp; Workflows" placeholder="e.g. Doctor Scheduling / Cart &amp; Checkout">
                                <label class="form-label small text-secondary">Description / Scope</label>
                                <textarea name="modules[1][description]" class="form-control form-control-sm" rows="2" placeholder="Second primary domain feature implementation..."></textarea>
                                <input type="hidden" name="modules[1][complexity]" value="high">
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card border p-3 h-100 bg-light-subtle">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-primary">T13 &mdash; Core Module 3</span>
                                    <span class="badge bg-secondary-subtle text-secondary small">High Complexity</span>
                                </div>
                                <label class="form-label small fw-semibold text-dark">Module 3 Title <span class="text-danger">*</span></label>
                                <input type="text" name="modules[2][name]" class="form-control form-control-sm mb-2" value="Interconnected Processing &amp; Records" placeholder="e.g. Medical Records / Order Management">
                                <label class="form-label small text-secondary">Description / Scope</label>
                                <textarea name="modules[2][description]" class="form-control form-control-sm" rows="2" placeholder="Third primary domain feature implementation..."></textarea>
                                <input type="hidden" name="modules[2][complexity]" value="high">
                            </div>
                        </div>
                    </div>

                    <!-- 24-Task Master Catalogue Reference Collapsible Accordion -->
                    <div class="accordion" id="taskCatalogueAccordion">
                        <div class="accordion-item border rounded-2">
                            <h2 class="accordion-header" id="headingCatalogue">
                                <button class="accordion-button collapsed py-2 text-dark fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCatalogue">
                                    <i class="bi bi-book me-2 text-primary"></i> View Complete 24-Task Baseline Specification (T01 &ndash; T24)
                                </button>
                            </h2>
                            <div id="collapseCatalogue" class="accordion-collapse collapse" data-bs-parent="#taskCatalogueAccordion">
                                <div class="accordion-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0 font-monospace" style="font-size: 0.85rem;">
                                            <thead class="table-light text-secondary text-uppercase">
                                                <tr>
                                                    <th style="width: 60px;">ID</th>
                                                    <th>Reference Task</th>
                                                    <th>Scope Category</th>
                                                    <th>Complexity</th>
                                                    <th>Expected Output / Focus</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($masterCatalog as $code => $t): ?>
                                                    <tr>
                                                        <td class="fw-bold text-primary"><?php echo $code; ?></td>
                                                        <td class="fw-semibold text-dark font-sans-serif"><?php echo htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($t['scope'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                        <td>
                                                            <span class="badge <?php echo ($t['complexity'] === 'high') ? 'bg-danger-subtle text-danger' : (($t['complexity'] === 'medium') ? 'bg-warning-subtle text-warning-emphasis' : 'bg-success-subtle text-success'); ?>">
                                                                <?php echo ucfirst($t['complexity']); ?>
                                                            </span>
                                                        </td>
                                                        <td class="text-secondary font-sans-serif"><?php echo htmlspecialchars($t['deliverable'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Workload & Feasibility Summary Box -->
                    <div class="alert alert-light border mt-4 mb-0 d-flex justify-content-between align-items-center" id="feasibilityBanner">
                        <div>
                            <h6 class="fw-bold mb-1 text-dark" id="feasibilityTitle"><i class="bi bi-speedometer2 text-success me-1"></i> Rule-Based Feasibility Analysis</h6>
                            <p class="small mb-0 text-secondary" id="feasibilityDesc">Calculating workload distribution across selected duration...</p>
                        </div>
                        <div id="feasibilityBadge">
                            <span class="badge bg-success px-3 py-2 fs-6">Balanced Plan</span>
                        </div>
                    </div>

                    <!-- Instant Activation Toggle Box -->
                    <div class="card border border-primary-subtle bg-primary-subtle bg-opacity-10 rounded-3 p-3 mt-4 mb-0">
                        <div class="form-check form-switch mb-0 d-flex align-items-center gap-3">
                            <input class="form-check-input fs-5 ms-0 mt-0" type="checkbox" role="switch" id="activateImmediatelySwitch" name="activate_immediately" value="1" checked>
                            <div>
                                <label class="form-check-label fw-bold text-dark d-block mb-1" for="activateImmediatelySwitch" style="cursor: pointer;">
                                    <i class="bi bi-rocket-takeoff-fill text-primary me-1"></i> Immediately Activate &amp; Publish Weekly Tasks
                                </label>
                                <div class="text-secondary small">
                                    When checked, tasks are immediately published into the Weekly Tasks Directory and Student Workspace. If unchecked, the plan is saved in Draft Preview for manual review and staging.
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Primary Action Bar -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/supervisor/groups/' . (int)$group['id']), ENT_QUOTES, 'UTF-8'); ?>" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-4 gt-smart-back-btn">
                    <i class="bi bi-arrow-left me-1"></i> Cancel &amp; Back to Group
                </a>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" name="activate_immediately" value="0" class="btn btn-outline-primary px-4 py-2 fw-semibold">
                        <i class="bi bi-file-earmark-diff me-1"></i> Save as Draft Preview
                    </button>
                    <button type="submit" name="activate_immediately" value="1" class="btn btn-primary px-5 py-2 shadow fw-semibold" id="btnGenerate">
                        <i class="bi bi-lightning-charge-fill me-2"></i> Generate &amp; Publish Weekly Plan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const durationInput = document.getElementById('duration_weeks');
    const startDateInput = document.getElementById('start_date');
    const calculatedEndDate = document.getElementById('calculatedEndDate');
    const presetPills = document.querySelectorAll('.preset-pill');
    const feasibilityTitle = document.getElementById('feasibilityTitle');
    const feasibilityDesc = document.getElementById('feasibilityDesc');
    const feasibilityBadge = document.getElementById('feasibilityBadge');

    function updateEndDate() {
        const weeks = parseInt(durationInput.value, 10) || 8;
        const startDateVal = startDateInput.value;
        if (!startDateVal) return;

        const start = new Date(startDateVal);
        // Find Tuesday
        const day = start.getDay(); // 0 = Sun, 1 = Mon, 2 = Tue
        const offset = (day === 2) ? 0 : (day < 2 ? (2 - day) : (9 - day));
        start.setDate(start.getDate() + offset);

        const end = new Date(start);
        end.setDate(end.getDate() + (weeks * 7) - 1); // Ends Monday

        const options = { year: 'numeric', month: 'short', day: 'numeric' };
        calculatedEndDate.textContent = end.toLocaleDateString('en-US', options) + ' (Monday 23:59 PKT)';

        // Feasibility check
        if (weeks < 4) {
            feasibilityTitle.innerHTML = '<i class="bi bi-exclamation-triangle-fill text-danger me-1"></i> Highly Compressed Timeline';
            feasibilityDesc.textContent = `${weeks} weeks is very short for complete FYP deliverables. Only essential MVP features will be scheduled.`;
            feasibilityBadge.innerHTML = '<span class="badge bg-danger px-3 py-2 fs-6">Intense MVP</span>';
        } else if (weeks === 4) {
            feasibilityTitle.innerHTML = '<i class="bi bi-exclamation-circle text-warning me-1"></i> 4-Week Essential MVP Preset';
            feasibilityDesc.textContent = 'Advanced features (T15-T18) will be transparently deferred to guarantee deliverable MVP feasibility.';
            feasibilityBadge.innerHTML = '<span class="badge bg-warning text-dark px-3 py-2 fs-6">MVP Focus</span>';
        } else if (weeks === 6) {
            feasibilityTitle.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i> 6-Week Extended MVP Preset';
            feasibilityDesc.textContent = 'Covers foundation, core modules, basic automation, and delivery. Detailed reporting (T18) deferred.';
            feasibilityBadge.innerHTML = '<span class="badge bg-success px-3 py-2 fs-6">Feasible Extended MVP</span>';
        } else if (weeks >= 8 && weeks <= 12) {
            feasibilityTitle.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i> Standard Academic FYP Timeline';
            feasibilityDesc.textContent = `Full 24-task coverage smoothly balanced across ${weeks} weeks with adequate room for reviews and iterations.`;
            feasibilityBadge.innerHTML = '<span class="badge bg-success px-3 py-2 fs-6">Optimal Workload</span>';
        } else {
            feasibilityTitle.innerHTML = '<i class="bi bi-info-circle text-primary me-1"></i> Extended Custom Project Duration';
            feasibilityDesc.textContent = `Tasks will be distributed across ${weeks} weeks via dependency-aware topological ordering.`;
            feasibilityBadge.innerHTML = '<span class="badge bg-primary px-3 py-2 fs-6">Custom Schedule</span>';
        }
    }

    presetPills.forEach(pill => {
        pill.addEventListener('click', function() {
            presetPills.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            durationInput.value = this.dataset.weeks;
            updateEndDate();
        });
    });

    durationInput.addEventListener('input', function() {
        const val = parseInt(this.value, 10);
        presetPills.forEach(p => {
            if (parseInt(p.dataset.weeks, 10) === val) {
                p.classList.add('active');
            } else {
                p.classList.remove('active');
            }
        });
        updateEndDate();
    });

    startDateInput.addEventListener('change', updateEndDate);
    updateEndDate();
});
</script>
