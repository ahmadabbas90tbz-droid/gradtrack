<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
$currentStatus = $filters['status'] ?? 'active';
$activeSearch = $filters['search'] ?? '';
$activeDept = $filters['department_id'] ?? '';
$activeCohort = $filters['cohort_id'] ?? '';

// Build tab URLs preserving search, department, and cohort filters
$buildTabUrl = function(string $statusKey) use ($baseUrl, $activeSearch, $activeDept, $activeCohort): string {
    $params = ['status' => $statusKey];
    if ($activeSearch !== '') $params['search'] = $activeSearch;
    if ($activeDept !== '') $params['department_id'] = $activeDept;
    if ($activeCohort !== '') $params['cohort_id'] = $activeCohort;
    return $baseUrl . '/admin/students?' . http_build_query($params);
};

$hasActiveFilters = ($activeSearch !== '' || $activeDept !== '' || $activeCohort !== '' || ($currentStatus !== 'active' && $currentStatus !== 'all'));
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/admin/users'); ?>
</div>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">Student Management & Verification</h2>
        <p class="text-secondary small mb-0">Inspect student technical competencies, manage active enrollment status, and maintain account standing</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php echo gt_table_columns_btn('admin_students'); ?>
        <div class="text-muted small">
            Total Students: <strong class="text-dark"><?php echo (int)($statusCounts['all'] ?? 0); ?></strong>
        </div>
    </div>
</div>

<!-- Filter Tabs -->
<ul class="nav nav-pills mb-3 gap-1 flex-wrap">
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'active' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('active'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>Active</span>
            <span class="badge <?php echo $currentStatus === 'active' ? 'bg-white text-primary' : 'bg-success-subtle text-success border border-success-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['active'] ?? 0); ?>
            </span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo in_array($currentStatus, ['pending_admin_approval', 'pending'], true) ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('pending_admin_approval'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>Pending Approval</span>
            <?php $pendingCount = (int)($statusCounts['pending_admin_approval'] ?? 0); ?>
            <span class="badge <?php echo in_array($currentStatus, ['pending_admin_approval', 'pending'], true) ? 'bg-white text-primary' : ($pendingCount > 0 ? 'bg-warning text-dark fw-bold' : 'bg-warning-subtle text-warning border border-warning-subtle'); ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo $pendingCount; ?>
            </span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'pending_email_verification' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('pending_email_verification'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>Pending Email</span>
            <span class="badge <?php echo $currentStatus === 'pending_email_verification' ? 'bg-white text-primary' : 'bg-info-subtle text-info border border-info-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['pending_email_verification'] ?? 0); ?>
            </span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'suspended' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('suspended'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>Suspended</span>
            <span class="badge <?php echo $currentStatus === 'suspended' ? 'bg-white text-primary' : 'bg-danger-subtle text-danger border border-danger-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['suspended'] ?? 0); ?>
            </span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'rejected' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('rejected'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>Rejected</span>
            <span class="badge <?php echo $currentStatus === 'rejected' ? 'bg-white text-primary' : 'bg-secondary-subtle text-secondary border border-secondary-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['rejected'] ?? 0); ?>
            </span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'all' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('all'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>All Students</span>
            <span class="badge <?php echo $currentStatus === 'all' ? 'bg-white text-primary' : 'bg-dark-subtle text-dark border border-dark-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['all'] ?? 0); ?>
            </span>
        </a>
    </li>
</ul>

<!-- Filter Form -->
<div class="gt-card p-3 mb-4 shadow-xs border">
    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-end">
        <div class="col-lg-3 col-md-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Search Keywords</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Name, roll no, email, username...">
            </div>
        </div>

        <div class="col-lg-2 col-md-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Account Status</label>
            <select class="form-select form-select-sm" name="status">
                <option value="all" <?php echo $currentStatus === 'all' ? 'selected' : ''; ?>>All Statuses (<?php echo (int)($statusCounts['all'] ?? 0); ?>)</option>
                <option value="active" <?php echo $currentStatus === 'active' ? 'selected' : ''; ?>>Active (<?php echo (int)($statusCounts['active'] ?? 0); ?>)</option>
                <option value="pending_admin_approval" <?php echo in_array($currentStatus, ['pending_admin_approval', 'pending'], true) ? 'selected' : ''; ?>>Pending Approval (<?php echo (int)($statusCounts['pending_admin_approval'] ?? 0); ?>)</option>
                <option value="pending_email_verification" <?php echo $currentStatus === 'pending_email_verification' ? 'selected' : ''; ?>>Email Pending (<?php echo (int)($statusCounts['pending_email_verification'] ?? 0); ?>)</option>
                <option value="suspended" <?php echo $currentStatus === 'suspended' ? 'selected' : ''; ?>>Suspended (<?php echo (int)($statusCounts['suspended'] ?? 0); ?>)</option>
                <option value="rejected" <?php echo $currentStatus === 'rejected' ? 'selected' : ''; ?>>Rejected (<?php echo (int)($statusCounts['rejected'] ?? 0); ?>)</option>
            </select>
        </div>

        <div class="col-lg-3 col-md-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Academic Department</label>
            <select class="form-select form-select-sm" name="department_id">
                <option value="">All Departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo (int)$dept['id']; ?>" <?php echo ((string)($filters['department_id'] ?? '') === (string)$dept['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($dept['name'] . ' (' . $dept['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-lg-2 col-md-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Academic Cohort</label>
            <select class="form-select form-select-sm" name="cohort_id">
                <option value="">All Cohorts</option>
                <?php foreach ($cohorts as $cohort): ?>
                    <option value="<?php echo (int)$cohort['id']; ?>" <?php echo ((string)($filters['cohort_id'] ?? '') === (string)$cohort['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cohort['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-lg-2 col-md-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">
                <i class="bi bi-funnel-fill me-1"></i> Filter
            </button>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Clear all filters">
                <i class="bi bi-arrow-counterclockwise"></i> Reset
            </a>
        </div>
    </form>

    <?php if ($hasActiveFilters): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 pt-3 mt-3 border-top border-light-subtle">
            <span class="small text-secondary fw-semibold">Active Filters:</span>
            <?php if ($activeSearch !== ''): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center gap-1">
                    Search: "<?php echo htmlspecialchars($activeSearch, ENT_QUOTES, 'UTF-8'); ?>"
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?' . http_build_query(array_merge($filters, ['search' => ''])), ENT_QUOTES, 'UTF-8'); ?>" class="text-primary ms-1 text-decoration-none">&times;</a>
                </span>
            <?php endif; ?>
            <?php if ($activeDept !== ''): ?>
                <?php
                $deptName = '';
                foreach ($departments as $d) {
                    if ((int)$d['id'] === (int)$activeDept) {
                        $deptName = $d['code'];
                        break;
                    }
                }
                ?>
                <span class="badge bg-info-subtle text-info border border-info-subtle d-inline-flex align-items-center gap-1">
                    Dept: <?php echo htmlspecialchars($deptName ?: $activeDept, ENT_QUOTES, 'UTF-8'); ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?' . http_build_query(array_merge($filters, ['department_id' => ''])), ENT_QUOTES, 'UTF-8'); ?>" class="text-info ms-1 text-decoration-none">&times;</a>
                </span>
            <?php endif; ?>
            <?php if ($activeCohort !== ''): ?>
                <?php
                $cohortLabel = '';
                foreach ($cohorts as $c) {
                    if ((int)$c['id'] === (int)$activeCohort) {
                        $cohortLabel = $c['label'];
                        break;
                    }
                }
                ?>
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle d-inline-flex align-items-center gap-1">
                    Cohort: <?php echo htmlspecialchars($cohortLabel ?: $activeCohort, ENT_QUOTES, 'UTF-8'); ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?' . http_build_query(array_merge($filters, ['cohort_id' => ''])), ENT_QUOTES, 'UTF-8'); ?>" class="text-secondary ms-1 text-decoration-none">&times;</a>
                </span>
            <?php endif; ?>
            <?php if ($currentStatus !== 'active' && $currentStatus !== 'all'): ?>
                <span class="badge bg-warning-subtle text-warning border border-warning-subtle d-inline-flex align-items-center gap-1">
                    Status: <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $currentStatus)), ENT_QUOTES, 'UTF-8'); ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?' . http_build_query(array_merge($filters, ['status' => 'all'])), ENT_QUOTES, 'UTF-8'); ?>" class="text-warning ms-1 text-decoration-none">&times;</a>
                </span>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" class="small text-danger ms-auto text-decoration-none fw-semibold">
                Clear all filters
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Desktop Student Roster Table -->
<div class="gt-card d-none d-md-block">
    <div class="table-responsive">
        <table class="table gt-table align-middle" data-gt-table="admin_students">
            <thead>
                <tr>
                    <th data-gt-col="roll_no">Roll Number</th>
                    <th data-gt-col="student_name">Student Name</th>
                    <th data-gt-col="department_cohort">Department &amp; Cohort</th>
                    <th data-gt-col="email">Email Address</th>
                    <th data-gt-col="status">Status</th>
                    <th data-gt-col="registered">Registered</th>
                    <th data-gt-col="actions" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr>
                        <td colspan="7" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                            <i class="bi bi-people fs-1 text-secondary opacity-50 d-block mb-2"></i>
                            <div class="fw-semibold text-dark mb-1">No student records found matching the selected criteria.</div>
                            <?php if ($hasActiveFilters): ?>
                                <p class="text-secondary small mb-3">Try adjusting or clearing your keyword, status, or department filters.</p>
                                <div class="d-flex justify-content-center gap-2">
                                    <?php if ($currentStatus !== 'all'): ?>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?' . http_build_query(array_merge($filters, ['status' => 'all'])), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-search me-1"></i> Search Across All Statuses
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary btn-sm">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset All Filters
                                    </a>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td data-gt-col="roll_no">
                                <?php if (!empty($s['roll_no'])): ?>
                                    <strong class="text-dark font-monospace"><?php echo htmlspecialchars($s['roll_no'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php else: ?>
                                    <span class="text-muted fst-italic small">Unassigned</span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="student_name">
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if (!empty($s['username'])): ?>
                                    <small class="text-muted font-monospace">@<?php echo htmlspecialchars($s['username'], ENT_QUOTES, 'UTF-8'); ?></small>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="department_cohort">
                                <div><?php echo htmlspecialchars($s['department_name'] ?? 'Not Assigned', ENT_QUOTES, 'UTF-8'); ?></div>
                                <small class="text-muted"><?php echo htmlspecialchars($s['cohort_label'] ?? 'No Cohort', ENT_QUOTES, 'UTF-8'); ?></small>
                            </td>
                            <td data-gt-col="email"><?php echo htmlspecialchars($s['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td data-gt-col="status">
                                <?php
                                $statusClass = match ($s['status']) {
                                    'pending_email_verification' => 'badge-status-pending-verification',
                                    'pending_admin_approval' => 'badge-status-pending-approval',
                                    'active' => 'badge-status-active',
                                    'rejected' => 'badge-status-rejected',
                                    'suspended' => 'badge-status-suspended',
                                    default => 'bg-secondary text-white'
                                };
                                $statusLabel = match ($s['status']) {
                                    'pending_email_verification' => 'Email Pending',
                                    'pending_admin_approval' => 'Pending Approval',
                                    'active' => 'Active',
                                    'rejected' => 'Rejected',
                                    'suspended' => 'Suspended',
                                    default => ucfirst($s['status'])
                                };
                                ?>
                                <span class="badge <?php echo $statusClass; ?> px-2 py-1">
                                    <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td data-gt-col="registered" class="text-muted small"><?php echo htmlspecialchars(date('M d, Y', strtotime($s['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td data-gt-col="actions" class="text-end text-nowrap">
                                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary px-2">
                                    <i class="bi bi-eye me-1"></i> Review
                                </a>
                                <?php if (in_array($s['status'], ['pending_admin_approval', 'pending_email_verification'], true)): ?>
                                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline ms-1" data-confirm="Approve this student account?">
                                        <?php echo Csrf::field(); ?>
                                        <button type="submit" class="btn btn-sm btn-success px-2">
                                            <i class="bi bi-check-lg me-1"></i> Approve
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($s['status'] === 'active'): ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'] . '#suspendStudentModal', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-warning px-2">
                                        <i class="bi bi-pause-circle me-1"></i> Suspend
                                    </a>
                                <?php elseif (in_array($s['status'], ['suspended', 'rejected', 'offboarded'], true)): ?>
                                    <?php if ($s['status'] === 'suspended'): ?>
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this student account?">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="target_status" value="active">
                                            <button type="submit" class="btn btn-sm btn-success px-2">
                                                <i class="bi bi-play-circle me-1"></i> Reactivate
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-danger px-2" onclick="openAccountDeletionModal(<?php echo (int)$s['id']; ?>, 'student', '<?php echo htmlspecialchars(addslashes($s['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($s['email']), ENT_QUOTES, 'UTF-8'); ?>', null, '<?php echo $s['status']; ?>')" title="Permanently Delete Account from MySQL">
                                        <i class="bi bi-trash3-fill me-1"></i> Permanently Delete
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Mobile Card View for Students (< 768px Viewports) -->
<div class="d-md-none" data-gt-mobile-table="admin_students">
    <?php if (empty($students)): ?>
        <div class="card border-0 shadow-sm p-4 text-center text-muted">
            <i class="bi bi-people fs-1 text-secondary opacity-50 d-block mb-2"></i>
            <div class="fw-semibold text-dark mb-1">No student records found.</div>
            <p class="text-secondary small mb-0">Try adjusting or clearing your filters.</p>
        </div>
    <?php else: ?>
        <?php foreach ($students as $s): ?>
            <div class="gt-mobile-record-card">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div>
                        <div class="fw-bold text-dark fs-6" data-gt-col="student_name"><?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="small text-muted font-monospace" data-gt-col="roll_no">
                            <?php echo !empty($s['roll_no']) ? htmlspecialchars($s['roll_no'], ENT_QUOTES, 'UTF-8') : 'Unassigned'; ?>
                        </div>
                    </div>
                    <?php
                    $statusClass = match ($s['status']) {
                        'pending_email_verification' => 'badge-status-pending-verification',
                        'pending_admin_approval' => 'badge-status-pending-approval',
                        'active' => 'badge-status-active',
                        'rejected' => 'badge-status-rejected',
                        'suspended' => 'badge-status-suspended',
                        default => 'bg-secondary text-white'
                    };
                    $statusLabel = match ($s['status']) {
                        'pending_email_verification' => 'Email Pending',
                        'pending_admin_approval' => 'Pending Approval',
                        'active' => 'Active',
                        'rejected' => 'Rejected',
                        'suspended' => 'Suspended',
                        default => ucfirst($s['status'])
                    };
                    ?>
                    <span class="badge <?php echo $statusClass; ?> px-2 py-1 flex-shrink-0" data-gt-col="status">
                        <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="small text-secondary mb-2">
                    <div data-gt-col="department_cohort"><i class="bi bi-building me-1"></i> <?php echo htmlspecialchars($s['department_name'] ?? 'Not Assigned', ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($s['cohort_label'] ?? 'No Cohort', ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="text-truncate" data-gt-col="email"><i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($s['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div data-gt-col="registered"><i class="bi bi-calendar3 me-1"></i> Registered: <?php echo htmlspecialchars(date('M d, Y', strtotime($s['created_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="d-flex flex-wrap gap-1 pt-2 border-top">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary flex-grow-1">
                        <i class="bi bi-eye me-1"></i> Review
                    </a>
                    <?php if (in_array($s['status'], ['pending_admin_approval', 'pending_email_verification'], true)): ?>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline flex-grow-1" data-confirm="Approve this student account?">
                            <?php echo Csrf::field(); ?>
                            <button type="submit" class="btn btn-sm btn-success w-100">
                                <i class="bi bi-check-lg me-1"></i> Approve
                            </button>
                        </form>
                    <?php endif; ?>
                    <?php if ($s['status'] === 'active'): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'] . '#suspendStudentModal', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-warning">
                            <i class="bi bi-pause-circle"></i> Suspend
                        </a>
                    <?php elseif (in_array($s['status'], ['suspended', 'rejected', 'offboarded'], true)): ?>
                        <?php if ($s['status'] === 'suspended'): ?>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $s['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this student account?">
                                <?php echo Csrf::field(); ?>
                                <input type="hidden" name="target_status" value="active">
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="bi bi-play-circle"></i> Reactivate
                                </button>
                            </form>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-danger" onclick="openAccountDeletionModal(<?php echo (int)$s['id']; ?>, 'student', '<?php echo htmlspecialchars(addslashes($s['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($s['email']), ENT_QUOTES, 'UTF-8'); ?>', null, '<?php echo $s['status']; ?>')" title="Permanently Delete Account from MySQL">
                            <i class="bi bi-trash3-fill"></i> Delete
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once GRADTRACK_ROOT . '/views/admin/partials/account_deletion_modal.php'; ?>
