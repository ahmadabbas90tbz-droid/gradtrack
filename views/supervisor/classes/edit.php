<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/classes/' . (int)$class['id']); ?>
        </div>
        <div class="mb-4">
            <h2 class="fw-bold text-dark mb-0">Edit Academic Class</h2>
        </div>

        <div class="gt-card p-4 p-md-5 shadow-sm">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'], ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                <?php echo Csrf::field(); ?>

                <div class="mb-4">
                    <h5 class="fw-bold text-dark border-bottom pb-2">Academic Authorization Scope</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="cohort_id" class="form-label">Authorized Cohort Scope <span class="text-danger">*</span></label>
                            <select class="form-select <?= has_error('cohort_id') ? 'is-invalid' : '' ?>" id="cohort_id" name="cohort_id" required>
                                <?php foreach ($scopes as $s): ?>
                                    <option value="<?php echo (int)$s['cohort_id']; ?>" 
                                            <?php echo ((int)old('cohort_id', $class['cohort_id']) === (int)$s['cohort_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($s['cohort_label'] . ' — ' . $s['department_name'] . ' [' . $s['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= form_error('cohort_id') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="department_id" class="form-label">Academic Department <span class="text-danger">*</span></label>
                            <select class="form-select <?= has_error('department_id') ? 'is-invalid' : '' ?>" id="department_id" name="department_id" required>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo (int)$dept['id']; ?>" <?php echo ((int)old('department_id', $class['department_id']) === (int)$dept['id']) ? 'selected' : ''; ?>>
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
                            <input type="text" class="form-control <?= has_error('name') ? 'is-invalid' : '' ?>" id="name" name="name" value="<?php echo htmlspecialchars(old('name', $class['name']), ENT_QUOTES, 'UTF-8'); ?>" required>
                            <?= form_error('name') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="academic_program" class="form-label">Academic Program <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?= has_error('academic_program') ? 'is-invalid' : '' ?>" id="academic_program" name="academic_program" value="<?php echo htmlspecialchars(old('academic_program', $class['academic_program']), ENT_QUOTES, 'UTF-8'); ?>" required>
                            <?= form_error('academic_program') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="semester" class="form-label">Semester <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?= has_error('semester') ? 'is-invalid' : '' ?>" id="semester" name="semester" value="<?php echo htmlspecialchars(old('semester', $class['semester']), ENT_QUOTES, 'UTF-8'); ?>" required>
                            <?= form_error('semester') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="academic_session" class="form-label">Academic Session <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?= has_error('academic_session') ? 'is-invalid' : '' ?>" id="academic_session" name="academic_session" value="<?php echo htmlspecialchars(old('academic_session', $class['academic_session']), ENT_QUOTES, 'UTF-8'); ?>" required>
                            <?= form_error('academic_session') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="section" class="form-label">Section <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?= has_error('section') ? 'is-invalid' : '' ?>" id="section" name="section" value="<?php echo htmlspecialchars(old('section', $class['section']), ENT_QUOTES, 'UTF-8'); ?>" required>
                            <?= form_error('section') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="default_duration_weeks" class="form-label">Default Project Duration (Weeks) <span class="text-danger">*</span></label>
                            <select class="form-select <?= has_error('default_duration_weeks') ? 'is-invalid' : '' ?>" id="default_duration_weeks" name="default_duration_weeks" required>
                                <?php $dur = (int)old('default_duration_weeks', $class['default_duration_weeks'] ?? 8); ?>
                                <option value="4" <?php echo ($dur === 4) ? 'selected' : ''; ?>>4 Weeks</option>
                                <option value="6" <?php echo ($dur === 6) ? 'selected' : ''; ?>>6 Weeks</option>
                                <option value="8" <?php echo ($dur === 8) ? 'selected' : ''; ?>>8 Weeks (Standard)</option>
                                <option value="10" <?php echo ($dur === 10) ? 'selected' : ''; ?>>10 Weeks</option>
                                <option value="12" <?php echo ($dur === 12) ? 'selected' : ''; ?>>12 Weeks</option>
                                <option value="16" <?php echo ($dur === 16) ? 'selected' : ''; ?>>16 Weeks</option>
                            </select>
                            <?= form_error('default_duration_weeks') ?>
                            <div class="form-text">Default duration applies to class groups.</div>
                        </div>

                        <div class="col-md-6">
                            <label for="reporting_start_date" class="form-label">Reporting Start Date</label>
                            <input type="date" class="form-control <?= has_error('reporting_start_date') ? 'is-invalid' : '' ?>" id="reporting_start_date" name="reporting_start_date" value="<?php echo htmlspecialchars(old('reporting_start_date', $class['reporting_start_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            <?= form_error('reporting_start_date') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                            <select class="form-select <?= has_error('status') ? 'is-invalid' : '' ?>" id="status" name="status" required>
                                <?php $curStatus = old('status', $class['status']); ?>
                                <option value="active" <?php echo ($curStatus === 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="archived" <?php echo ($curStatus === 'archived') ? 'selected' : ''; ?>>Archived</option>
                            </select>
                            <?= form_error('status') ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check-circle me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
