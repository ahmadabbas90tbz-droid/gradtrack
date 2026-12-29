<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/admin/academics'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold text-dark mb-0">Institution Academic Classes</h2>
        <p class="text-secondary small mb-0">Centralized oversight of all academic classes across all departments and cohorts.</p>
    </div>
    <div>
        <?php echo gt_table_columns_btn('admin_classes'); ?>
    </div>
</div>

<!-- Search & Filters -->
<div class="gt-card p-3 mb-4 shadow-sm">
    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-center">
        <div class="col-md-4">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" class="form-control border-start-0" placeholder="Search class name, code, supervisor..." value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>
        </div>
        <div class="col-md-3">
            <select name="department_id" class="form-select">
                <option value="">All Departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo (int)$dept['id']; ?>" <?php echo ((string)($filters['department_id'] ?? '') === (string)$dept['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <select name="cohort_id" class="form-select">
                <option value="">All Cohorts</option>
                <?php foreach ($cohorts as $coh): ?>
                    <option value="<?php echo (int)$coh['id']; ?>" <?php echo ((string)($filters['cohort_id'] ?? '') === (string)$coh['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($coh['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="active" <?php echo ($filters['status'] === 'active') ? 'selected' : ''; ?>>Active</option>
                <option value="archived" <?php echo ($filters['status'] === 'archived') ? 'selected' : ''; ?>>Archived</option>
            </select>
        </div>
        <div class="col-md-1 d-flex gap-1">
            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
            <?php if (!empty($filters['search']) || !empty($filters['department_id']) || !empty($filters['cohort_id']) || !empty($filters['status'])): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Classes Desktop Table -->
<div class="gt-card p-4 shadow-sm d-none d-md-block">
    <?php if (empty($classes)): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-folder-x fs-1 d-block mb-2 text-secondary"></i>
            No classes found matching the selected criteria.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" data-gt-table="admin_classes">
                <thead class="table-light">
                    <tr>
                        <th data-gt-col="class_code">Class Code</th>
                        <th data-gt-col="class_name">Class Name</th>
                        <th data-gt-col="department_cohort">Department & Cohort</th>
                        <th data-gt-col="primary_supervisor">Primary Supervisor</th>
                        <th data-gt-col="session_section">Session & Section</th>
                        <th data-gt-col="students">Students</th>
                        <th data-gt-col="groups">Groups</th>
                        <th data-gt-col="status">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($classes as $c): ?>
                        <tr>
                            <td data-gt-col="class_code" class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($c['class_code'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td data-gt-col="class_name">
                                <div class="fw-semibold text-dark">
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . (int)$c['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
                                        <?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </div>
                                <div class="small text-muted"><?php echo htmlspecialchars($c['academic_program'] . ' — ' . $c['semester'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td data-gt-col="department_cohort">
                                <div><?php echo htmlspecialchars($c['department_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($c['cohort_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="primary_supervisor">
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($c['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <div class="small text-muted"><?php echo htmlspecialchars($c['supervisor_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td data-gt-col="session_section">
                                <span class="small text-dark"><?php echo htmlspecialchars($c['academic_session'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="badge bg-light text-secondary border ms-1"><?php echo htmlspecialchars($c['section'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="students" class="fw-bold text-primary"><?php echo (int)$c['enrolled_count']; ?></td>
                            <td data-gt-col="groups" class="fw-bold text-dark"><?php echo (int)$c['groups_count']; ?></td>
                            <td data-gt-col="status">
                                <?php if ($c['status'] === 'active'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">Archived</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Classes Mobile Cards (< 768px Viewports) -->
<div class="d-md-none" data-gt-mobile-table="admin_classes">
    <?php if (empty($classes)): ?>
        <div class="card border-0 shadow-sm p-4 text-center text-muted">
            <i class="bi bi-folder-x fs-1 d-block mb-2 text-secondary"></i>
            No classes found matching the selected criteria.
        </div>
    <?php else: ?>
        <?php foreach ($classes as $c): ?>
            <div class="gt-mobile-record-card">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div>
                        <span class="badge bg-light text-dark border font-monospace" data-gt-col="class_code"><?php echo htmlspecialchars($c['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <h6 class="fw-bold text-dark mt-1 mb-0" data-gt-col="class_name">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . (int)$c['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark">
                                <?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        </h6>
                    </div>
                    <?php if ($c['status'] === 'active'): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Active</span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Archived</span>
                    <?php endif; ?>
                </div>
                <div class="small text-secondary mb-2">
                    <div data-gt-col="class_name"><i class="bi bi-mortarboard me-1"></i> <?php echo htmlspecialchars($c['academic_program'] . ' — ' . $c['semester'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div data-gt-col="department_cohort"><i class="bi bi-building me-1"></i> <?php echo htmlspecialchars($c['department_name'], ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($c['cohort_label'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div data-gt-col="primary_supervisor"><i class="bi bi-person-badge me-1"></i> <?php echo htmlspecialchars($c['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="d-flex align-items-center justify-content-between pt-2 border-top small">
                    <span class="text-muted" data-gt-col="session_section">
                        Session: <?php echo htmlspecialchars($c['academic_session'] . ' (' . $c['section'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <div class="d-flex gap-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" data-gt-col="students">
                            <?php echo (int)$c['enrolled_count']; ?> Students
                        </span>
                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" data-gt-col="groups">
                            <?php echo (int)$c['groups_count']; ?> Groups
                        </span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
