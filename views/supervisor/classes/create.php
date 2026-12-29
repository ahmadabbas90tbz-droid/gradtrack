<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/classes'); ?>
        </div>
        <div class="mb-4">
            <h2 class="fw-bold text-dark mb-0">Create Academic Class</h2>
        </div>

        <?php if (empty($scopes)): ?>
            <div class="gt-card p-4 text-center border-warning shadow-sm">
                <div class="rounded-circle bg-warning-subtle text-warning d-inline-flex align-items-center justify-content-center mb-3" style="width: 64px; height: 64px;">
                    <i class="bi bi-exclamation-triangle-fill fs-2"></i>
                </div>
                <h4 class="fw-bold text-dark mb-2">No Authorized Academic Scopes</h4>
                <p class="text-secondary mb-3">
                    Your supervisor account does not currently have any active academic cohort scopes authorized by the Admin. 
                    GradTrack security policy requires an Administrator to authorize your academic cohort scope before you can create classes.
                </p>
                <p class="text-muted small">Please contact the University Admin office to assign your departmental cohort scopes.</p>
            </div>
        <?php else: ?>
            <div class="gt-card p-4 p-md-5 shadow-sm">
                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="createClassForm">
                    <?php echo Csrf::field(); ?>

                    <div class="mb-4">
                        <h5 class="fw-bold text-dark border-bottom pb-2">Academic Authorization Scope</h5>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="cohort_id" class="form-label">Authorized Cohort Scope <span class="text-danger">*</span></label>
                                <select class="form-select <?= has_error('cohort_id') ? 'is-invalid' : '' ?>" id="cohort_id" name="cohort_id" required>
                                    <?php if (count($scopes) > 1): ?>
                                        <option value="">-- Choose Authorized Cohort --</option>
                                    <?php endif; ?>
                                    <?php foreach ($scopes as $s): ?>
                                        <?php 
                                            $isSelected = ((int)old('cohort_id', 0) === (int)$s['cohort_id']) || (empty(old('cohort_id')) && count($scopes) === 1);
                                        ?>
                                        <option value="<?php echo (int)$s['cohort_id']; ?>" 
                                                data-dept-id="<?php echo (int)($s['department_id'] ?? 0); ?>" 
                                                data-dept-name="<?php echo htmlspecialchars($s['department_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo $isSelected ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($s['cohort_label'] . ' — ' . $s['department_name'] . ' [' . $s['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?= form_error('cohort_id') ?>
                                <div class="form-text">Only cohorts specifically assigned to you by the Admin are available.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="department_id" class="form-label">Academic Department <span class="text-danger">*</span></label>
                                <select class="form-select <?= has_error('department_id') ? 'is-invalid' : '' ?>" id="department_id" name="department_id" required>
                                    <option value="">-- Select Department --</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo (int)$dept['id']; ?>" <?php echo ((int)old('department_id', 0) === (int)$dept['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($dept['name'] . ' (' . $dept['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?= form_error('department_id') ?>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h5 class="fw-bold text-dark border-bottom pb-2">Class Information</h5>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="name" class="form-label">Class Display Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control <?= has_error('name') ? 'is-invalid' : '' ?>" id="name" name="name" value="<?php echo htmlspecialchars(old('name', ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., BS Information Technology 2023-2027 (Morning)" required>
                                <?= form_error('name') ?>
                            </div>

                            <div class="col-md-6">
                                <label for="academic_program" class="form-label">Academic Program <span class="text-danger">*</span></label>
                                <input type="text" class="form-control <?= has_error('academic_program') ? 'is-invalid' : '' ?>" id="academic_program" name="academic_program" value="<?php echo htmlspecialchars(old('academic_program', ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., BS Information Technology" required>
                                <?= form_error('academic_program') ?>
                            </div>

                            <div class="col-md-6">
                                <label for="semester" class="form-label">Semester <span class="text-danger">*</span></label>
                                <input type="text" class="form-control <?= has_error('semester') ? 'is-invalid' : '' ?>" id="semester" name="semester" value="<?php echo htmlspecialchars(old('semester', '7th Semester'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., 7th Semester" required>
                                <?= form_error('semester') ?>
                            </div>

                            <div class="col-md-6">
                                <label for="academic_session" class="form-label">Academic Session <span class="text-danger">*</span></label>
                                <input type="text" class="form-control <?= has_error('academic_session') ? 'is-invalid' : '' ?>" id="academic_session" name="academic_session" value="<?php echo htmlspecialchars(old('academic_session', ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., 2023-2027 or Fall 2024" required>
                                <?= form_error('academic_session') ?>
                                <div class="form-text">Used to prevent duplicate class identities within the same session.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="section" class="form-label">Section <span class="text-danger">*</span></label>
                                <input type="text" class="form-control <?= has_error('section') ? 'is-invalid' : '' ?>" id="section" name="section" value="<?php echo htmlspecialchars(old('section', 'Morning'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., Morning, Evening, A, B" required>
                                <?= form_error('section') ?>
                            </div>

                            <div class="col-md-6">
                                <label for="default_duration_weeks" class="form-label">Default Project Duration (Weeks) <span class="text-danger">*</span></label>
                                <select class="form-select <?= has_error('default_duration_weeks') ? 'is-invalid' : '' ?>" id="default_duration_weeks" name="default_duration_weeks" required>
                                    <option value="4" <?php echo ((int)old('default_duration_weeks', 8) === 4) ? 'selected' : ''; ?>>4 Weeks</option>
                                    <option value="6" <?php echo ((int)old('default_duration_weeks', 8) === 6) ? 'selected' : ''; ?>>6 Weeks</option>
                                    <option value="8" <?php echo ((int)old('default_duration_weeks', 8) === 8) ? 'selected' : ''; ?>>8 Weeks (Standard)</option>
                                    <option value="10" <?php echo ((int)old('default_duration_weeks', 8) === 10) ? 'selected' : ''; ?>>10 Weeks</option>
                                    <option value="12" <?php echo ((int)old('default_duration_weeks', 8) === 12) ? 'selected' : ''; ?>>12 Weeks</option>
                                    <option value="16" <?php echo ((int)old('default_duration_weeks', 8) === 16) ? 'selected' : ''; ?>>16 Weeks</option>
                                </select>
                                <?= form_error('default_duration_weeks') ?>
                                <div class="form-text">Default duration automatically applies to groups in this class for weekly reporting periods.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="reporting_start_date" class="form-label">Class Reporting Start Date</label>
                                <input type="date" class="form-control <?= has_error('reporting_start_date') ? 'is-invalid' : '' ?>" id="reporting_start_date" name="reporting_start_date" value="<?php echo htmlspecialchars(old('reporting_start_date', date('Y-m-d')), ENT_QUOTES, 'UTF-8'); ?>">
                                <?= form_error('reporting_start_date') ?>
                                <div class="form-text">Used to establish weekly reporting schedules.</div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border small text-secondary mb-4">
                        <i class="bi bi-info-circle me-1 text-primary"></i> 
                        <strong>Note:</strong> A cryptographically secure, unique invitation link and an institutional Class Code will be automatically generated upon class creation.
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-check-circle me-1"></i> Create Class & Generate Invitation
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const cohortSelect = document.getElementById('cohort_id');
    const deptSelect = document.getElementById('department_id');

    function syncDepartment() {
        if (!cohortSelect || !deptSelect) return;
        const selectedOption = cohortSelect.options[cohortSelect.selectedIndex];
        if (selectedOption && selectedOption.dataset.deptId) {
            deptSelect.value = selectedOption.dataset.deptId;
        }
    }

    if (cohortSelect) {
        cohortSelect.addEventListener('change', syncDepartment);
        if (cohortSelect.value) {
            syncDepartment();
        }
    }
});
</script>

