<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/admin/academics'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold text-dark mb-0">Class Enrollment Requests</h2>
        <p class="text-secondary small mb-0">Review, verify, and approve student admissions into specific academic classes.</p>
    </div>
    <div>
        <?php echo gt_table_columns_btn('admin_enrollments'); ?>
    </div>
</div>

<!-- Status Tabs -->
<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link <?php echo ($filters['status'] === 'pending') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments?status=pending', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-clock-history me-1"></i> Pending Requests
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($filters['status'] === 'approved') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments?status=approved', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-check-circle me-1"></i> Approved Enrollments
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($filters['status'] === 'rejected') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments?status=rejected', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-x-circle me-1"></i> Rejected Enrollments
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($filters['status'] === 'all') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments?status=all', ENT_QUOTES, 'UTF-8'); ?>">
            All Records
        </a>
    </li>
</ul>

<!-- Filter Form -->
<div class="gt-card p-3 mb-4 shadow-sm">
    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-center">
        <input type="hidden" name="status" value="<?php echo htmlspecialchars($filters['status'] ?? 'pending', ENT_QUOTES, 'UTF-8'); ?>">
        <div class="col-md-4">
            <input type="text" name="search" class="form-control" placeholder="Search student name, roll no, email, class..." value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="col-md-3">
            <select name="class_id" class="form-select">
                <option value="">All Classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?php echo (int)$cls['id']; ?>" <?php echo ((string)($filters['class_id'] ?? '') === (string)$cls['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cls['name'] . ' (' . $cls['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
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
        <div class="col-md-1 d-flex gap-1">
            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
            <?php if (!empty($filters['search']) || !empty($filters['class_id']) || !empty($filters['department_id']) || !empty($filters['cohort_id'])): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments?status=' . ($filters['status'] ?? 'pending'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Enrollments Desktop Table -->
<div class="gt-card p-4 shadow-sm d-none d-md-block">
    <?php if (empty($enrollments)): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
            No enrollment records found for the selected status and criteria.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" data-gt-table="admin_enrollments">
                <thead class="table-light">
                    <tr>
                        <th data-gt-col="student">Student</th>
                        <th data-gt-col="target_class">Target Class</th>
                        <th data-gt-col="supervisor">Supervisor</th>
                        <th data-gt-col="department_cohort">Dept & Cohort</th>
                        <th data-gt-col="status">Status</th>
                        <th data-gt-col="requested_at">Requested At</th>
                        <th data-gt-col="actions" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($enrollments as $enr): ?>
                        <tr>
                            <td data-gt-col="student">
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($enr['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="font-monospace small text-primary"><?php echo htmlspecialchars($enr['roll_no'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted"><?php echo htmlspecialchars($enr['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td data-gt-col="target_class">
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($enr['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="badge bg-light font-monospace text-dark border"><?php echo htmlspecialchars($enr['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="small text-muted ms-1"><?php echo htmlspecialchars($enr['section'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="supervisor">
                                <span class="text-dark small"><?php echo htmlspecialchars($enr['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="department_cohort">
                                <div class="small"><?php echo htmlspecialchars($enr['department_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="badge bg-light text-secondary border small"><?php echo htmlspecialchars($enr['cohort_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="status">
                                <?php if ($enr['status'] === 'approved'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Approved</span>
                                <?php elseif ($enr['status'] === 'rejected'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">Rejected</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">Pending Review</span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="requested_at" class="small text-muted font-monospace">
                                <?php echo htmlspecialchars(substr($enr['created_at'], 0, 16), ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                            <td data-gt-col="actions" class="text-end">
                                <?php if ($enr['status'] === 'pending'): ?>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <!-- Approve Form -->
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments/' . $enr['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="<?php echo htmlspecialchars('Approve this student into ' . ($enr['class_name'] ?? '') . '?', ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo Csrf::field(); ?>
                                            <button type="submit" class="btn btn-outline-success">
                                                <i class="bi bi-check-lg me-1"></i> Approve
                                            </button>
                                        </form>

                                        <!-- Reject Form -->
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments/' . $enr['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this class enrollment?">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="reason" value="Class enrollment rejected by administrator.">
                                            <button type="submit" class="btn btn-outline-danger ms-1">
                                                <i class="bi bi-x-lg me-1"></i> Reject
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small">
                                        <?php if (!empty($enr['reviewer_name'])): ?>
                                            By <?php echo htmlspecialchars($enr['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php else: ?>
                                            Processed
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Enrollments Mobile Cards (< 768px Viewports) -->
<div class="d-md-none" data-gt-mobile-table="admin_enrollments">
    <?php if (empty($enrollments)): ?>
        <div class="card border-0 shadow-sm p-4 text-center text-muted">
            <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
            No enrollment records found for the selected status and criteria.
        </div>
    <?php else: ?>
        <?php foreach ($enrollments as $enr): ?>
            <div class="gt-mobile-record-card">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div data-gt-col="student">
                        <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($enr['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="font-monospace small text-primary"><?php echo htmlspecialchars($enr['roll_no'] ?: 'No Roll No', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <?php if ($enr['status'] === 'approved'): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Approved</span>
                    <?php elseif ($enr['status'] === 'rejected'): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Rejected</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Pending</span>
                    <?php endif; ?>
                </div>
                <div class="small text-secondary mb-2">
                    <div data-gt-col="target_class"><i class="bi bi-mortarboard me-1"></i> Class: <strong><?php echo htmlspecialchars($enr['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong> (<?php echo htmlspecialchars($enr['class_code'] . ' ' . $enr['section'], ENT_QUOTES, 'UTF-8'); ?>)</div>
                    <div data-gt-col="supervisor"><i class="bi bi-person-badge me-1"></i> Supervisor: <?php echo htmlspecialchars($enr['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div data-gt-col="department_cohort"><i class="bi bi-building me-1"></i> <?php echo htmlspecialchars($enr['department_name'], ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($enr['cohort_label'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="text-truncate" data-gt-col="student"><i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($enr['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="d-flex align-items-center justify-content-between pt-2 border-top">
                    <span class="small text-muted font-monospace" data-gt-col="requested_at"><?php echo htmlspecialchars(substr($enr['created_at'], 0, 10), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if ($enr['status'] === 'pending'): ?>
                        <div class="d-flex gap-1">
                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments/' . $enr['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="<?php echo htmlspecialchars('Approve this student into ' . ($enr['class_name'] ?? '') . '?', ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo Csrf::field(); ?>
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="bi bi-check-lg me-1"></i> Approve
                                </button>
                            </form>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments/' . $enr['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this class enrollment?">
                                <?php echo Csrf::field(); ?>
                                <input type="hidden" name="reason" value="Class enrollment rejected by administrator.">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-x-lg me-1"></i> Reject
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <span class="text-muted small">
                            <?php echo !empty($enr['reviewer_name']) ? 'By ' . htmlspecialchars($enr['reviewer_name'], ENT_QUOTES, 'UTF-8') : 'Processed'; ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
