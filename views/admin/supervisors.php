<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
$currentStatus = $filters['status'] ?? 'active';
$activeSearch = $filters['search'] ?? '';
$activeDept = $filters['department_id'] ?? '';

// Build tab URLs preserving search and department filters
$buildTabUrl = function(string $statusKey) use ($baseUrl, $activeSearch, $activeDept): string {
    $params = ['status' => $statusKey];
    if ($activeSearch !== '') $params['search'] = $activeSearch;
    if ($activeDept !== '') $params['department_id'] = $activeDept;
    return $baseUrl . '/admin/supervisors?' . http_build_query($params);
};

$hasActiveFilters = ($activeSearch !== '' || $activeDept !== '' || ($currentStatus !== 'active' && $currentStatus !== 'all'));
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/admin/users'); ?>
</div>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">Supervisor Management & Faculty Verification</h2>
        <p class="text-secondary small mb-0">Verify faculty credentials against university employment records, approve supervisor accounts, and review audit history.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php echo gt_table_columns_btn('admin_supervisors'); ?>
        <div class="text-muted small d-none d-md-block me-1">
            Total Supervisors: <strong class="text-dark"><?php echo (int)($statusCounts['all'] ?? 0); ?></strong>
        </div>
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addSupervisorModal">
            <i class="bi bi-person-plus-fill"></i>
            <span>Add Supervisor</span>
        </button>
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
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'offboarded' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('offboarded'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>Offboarded</span>
            <span class="badge <?php echo $currentStatus === 'offboarded' ? 'bg-white text-primary' : 'bg-dark-subtle text-dark border border-dark-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['offboarded'] ?? 0); ?>
            </span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link d-inline-flex align-items-center gap-2 <?php echo $currentStatus === 'all' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildTabUrl('all'), ENT_QUOTES, 'UTF-8'); ?>">
            <span>All Supervisors</span>
            <span class="badge <?php echo $currentStatus === 'all' ? 'bg-white text-primary' : 'bg-dark-subtle text-dark border border-dark-subtle'; ?> rounded-pill font-monospace" style="font-size: 0.72rem;">
                <?php echo (int)($statusCounts['all'] ?? 0); ?>
            </span>
        </a>
    </li>
</ul>

<!-- Filter Form -->
<div class="gt-card p-3 mb-4 shadow-xs border">
    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-end">
        <div class="col-lg-4 col-md-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Search Keywords</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Name, email, username, staff ID, department...">
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Account Status</label>
            <select class="form-select form-select-sm" name="status">
                <option value="all" <?php echo $currentStatus === 'all' ? 'selected' : ''; ?>>All Statuses (<?php echo (int)($statusCounts['all'] ?? 0); ?>)</option>
                <option value="active" <?php echo $currentStatus === 'active' ? 'selected' : ''; ?>>Active (<?php echo (int)($statusCounts['active'] ?? 0); ?>)</option>
                <option value="pending_admin_approval" <?php echo in_array($currentStatus, ['pending_admin_approval', 'pending'], true) ? 'selected' : ''; ?>>Pending Approval (<?php echo (int)($statusCounts['pending_admin_approval'] ?? 0); ?>)</option>
                <option value="pending_email_verification" <?php echo $currentStatus === 'pending_email_verification' ? 'selected' : ''; ?>>Email Pending (<?php echo (int)($statusCounts['pending_email_verification'] ?? 0); ?>)</option>
                <option value="suspended" <?php echo $currentStatus === 'suspended' ? 'selected' : ''; ?>>Suspended (<?php echo (int)($statusCounts['suspended'] ?? 0); ?>)</option>
                <option value="rejected" <?php echo $currentStatus === 'rejected' ? 'selected' : ''; ?>>Rejected (<?php echo (int)($statusCounts['rejected'] ?? 0); ?>)</option>
                <option value="offboarded" <?php echo $currentStatus === 'offboarded' ? 'selected' : ''; ?>>Offboarded (<?php echo (int)($statusCounts['offboarded'] ?? 0); ?>)</option>
            </select>
        </div>

        <div class="col-lg-3 col-md-8">
            <label class="form-label small fw-semibold text-secondary mb-1">Academic Department</label>
            <select class="form-select form-select-sm" name="department_id">
                <option value="">All Academic Departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo (int)$dept['id']; ?>" <?php echo ((string)($filters['department_id'] ?? '') === (string)$dept['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($dept['name'] . ' (' . $dept['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-lg-2 col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">
                <i class="bi bi-funnel-fill me-1"></i> Filter
            </button>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Clear all filters">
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
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?' . http_build_query(array_merge($filters, ['search' => ''])), ENT_QUOTES, 'UTF-8'); ?>" class="text-primary ms-1 text-decoration-none">&times;</a>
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
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?' . http_build_query(array_merge($filters, ['department_id' => ''])), ENT_QUOTES, 'UTF-8'); ?>" class="text-info ms-1 text-decoration-none">&times;</a>
                </span>
            <?php endif; ?>
            <?php if ($currentStatus !== 'active' && $currentStatus !== 'all'): ?>
                <span class="badge bg-warning-subtle text-warning border border-warning-subtle d-inline-flex align-items-center gap-1">
                    Status: <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $currentStatus)), ENT_QUOTES, 'UTF-8'); ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?' . http_build_query(array_merge($filters, ['status' => 'all'])), ENT_QUOTES, 'UTF-8'); ?>" class="text-warning ms-1 text-decoration-none">&times;</a>
                </span>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="small text-danger ms-auto text-decoration-none fw-semibold">
                Clear all filters
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Supervisor Roster Table (Desktop) -->
<div class="gt-card d-none d-md-block">
    <div class="table-responsive">
        <table class="table gt-table align-middle mb-0" data-gt-table="admin_supervisors">
            <thead>
                <tr>
                    <th data-gt-col="staff_id">Staff / Employee ID</th>
                    <th data-gt-col="supervisor_name">Supervisor Name</th>
                    <th data-gt-col="department">Academic Department</th>
                    <th data-gt-col="email">University Email</th>
                    <th data-gt-col="status">Account Status</th>
                    <th data-gt-col="registered">Registered</th>
                    <th data-gt-col="actions" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($supervisors)): ?>
                    <tr>
                        <td colspan="7" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                            <i class="bi bi-person-workspace fs-1 text-secondary opacity-50 d-block mb-2"></i>
                            <div class="fw-semibold text-dark mb-1">No supervisor records found matching the selected criteria.</div>
                            <?php if ($hasActiveFilters): ?>
                                <p class="text-secondary small mb-3">Try adjusting or clearing your keyword, status, or department filters.</p>
                                <div class="d-flex justify-content-center gap-2">
                                    <?php if ($currentStatus !== 'all'): ?>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?' . http_build_query(array_merge($filters, ['status' => 'all'])), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-search me-1"></i> Search Across All Statuses
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset All Filters
                                    </a>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($supervisors as $s): ?>
                        <tr>
                            <td data-gt-col="staff_id"><strong class="text-dark"><?php echo htmlspecialchars($s['staff_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></strong></td>
                            <td data-gt-col="supervisor_name">
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if (!empty($s['username'])): ?>
                                    <small class="text-muted">@<?php echo htmlspecialchars($s['username'], ENT_QUOTES, 'UTF-8'); ?></small>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="department">
                                <div><?php echo htmlspecialchars($s['department_name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8'); ?></div>
                                <small class="text-muted"><?php echo htmlspecialchars($s['department_code'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></small>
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
                                    'offboarded' => 'badge-status-offboarded bg-dark text-white',
                                    default => 'bg-secondary text-white'
                                };
                                $statusLabel = match ($s['status']) {
                                    'pending_email_verification' => 'Email Pending',
                                    'pending_admin_approval' => 'Pending Approval',
                                    'active' => 'Active',
                                    'rejected' => 'Rejected',
                                    'suspended' => 'Suspended',
                                    'offboarded' => 'Offboarded',
                                    default => ucfirst($s['status'])
                                };
                                ?>
                                <span class="badge <?php echo $statusClass; ?> px-2 py-1">
                                    <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td data-gt-col="registered" class="text-muted small"><?php echo htmlspecialchars(date('M d, Y', strtotime($s['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td data-gt-col="actions" class="text-end text-nowrap">
                                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $s['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary px-2">
                                    <i class="bi bi-eye me-1"></i> View
                                </a>
                                <?php if ($s['status'] === 'active'): ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $s['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-warning px-2">
                                        <i class="bi bi-pause-circle me-1"></i> Suspend
                                    </a>
                                <?php elseif (in_array($s['status'], ['suspended', 'rejected', 'offboarded'], true)): ?>
                                    <?php if ($s['status'] === 'suspended'): ?>
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $s['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this Supervisor account?">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="target_status" value="active">
                                            <button type="submit" class="btn btn-sm btn-success px-2">
                                                <i class="bi bi-play-circle me-1"></i> Reactivate
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-danger px-2" onclick="openAccountDeletionModal(<?php echo (int)$s['id']; ?>, 'supervisor', '<?php echo htmlspecialchars(addslashes($s['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($s['email']), ENT_QUOTES, 'UTF-8'); ?>', null, '<?php echo $s['status']; ?>')" title="Permanently Delete Account from MySQL">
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

<!-- Mobile Card View for Supervisors (< 768px Viewports) -->
<div class="d-md-none" data-gt-mobile-table="admin_supervisors">
    <?php if (empty($supervisors)): ?>
        <div class="card border-0 shadow-sm p-4 text-center text-muted">
            <i class="bi bi-person-workspace fs-1 text-secondary opacity-50 d-block mb-2"></i>
            <div class="fw-semibold text-dark mb-1">No supervisor records found.</div>
            <p class="text-secondary small mb-0">Try adjusting or clearing your filters.</p>
        </div>
    <?php else: ?>
        <?php foreach ($supervisors as $s): ?>
            <div class="gt-mobile-record-card">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div>
                        <div class="fw-bold text-dark fs-6" data-gt-col="supervisor_name"><?php echo htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="small text-muted font-monospace" data-gt-col="staff_id">
                            ID: <?php echo htmlspecialchars($s['staff_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <?php
                    $statusClass = match ($s['status']) {
                        'pending_email_verification' => 'badge-status-pending-verification',
                        'pending_admin_approval' => 'badge-status-pending-approval',
                        'active' => 'badge-status-active',
                        'rejected' => 'badge-status-rejected',
                        'suspended' => 'badge-status-suspended',
                        'offboarded' => 'badge-status-offboarded bg-dark text-white',
                        default => 'bg-secondary text-white'
                    };
                    $statusLabel = match ($s['status']) {
                        'pending_email_verification' => 'Email Pending',
                        'pending_admin_approval' => 'Pending Approval',
                        'active' => 'Active',
                        'rejected' => 'Rejected',
                        'suspended' => 'Suspended',
                        'offboarded' => 'Offboarded',
                        default => ucfirst($s['status'])
                    };
                    ?>
                    <span class="badge <?php echo $statusClass; ?> px-2 py-1 flex-shrink-0" data-gt-col="status">
                        <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="small text-secondary mb-2">
                    <div data-gt-col="department"><i class="bi bi-building me-1"></i> <?php echo htmlspecialchars($s['department_name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($s['department_code'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>)</div>
                    <div class="text-truncate" data-gt-col="email"><i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($s['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div data-gt-col="registered"><i class="bi bi-calendar3 me-1"></i> Registered: <?php echo htmlspecialchars(date('M d, Y', strtotime($s['created_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="d-flex flex-wrap gap-1 pt-2 border-top">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $s['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary flex-grow-1">
                        <i class="bi bi-eye me-1"></i> View Profile
                    </a>
                    <?php if ($s['status'] === 'active'): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $s['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-warning">
                            <i class="bi bi-pause-circle me-1"></i> Suspend
                        </a>
                    <?php elseif (in_array($s['status'], ['suspended', 'rejected', 'offboarded'], true)): ?>
                        <?php if ($s['status'] === 'suspended'): ?>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $s['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this Supervisor account?">
                                <?php echo Csrf::field(); ?>
                                <input type="hidden" name="target_status" value="active">
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="bi bi-play-circle me-1"></i> Reactivate
                                </button>
                            </form>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-danger" onclick="openAccountDeletionModal(<?php echo (int)$s['id']; ?>, 'supervisor', '<?php echo htmlspecialchars(addslashes($s['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($s['email']), ENT_QUOTES, 'UTF-8'); ?>', null, '<?php echo $s['status']; ?>')" title="Permanently Delete Account from MySQL">
                            <i class="bi bi-trash3-fill me-1"></i> Delete
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Add Faculty Supervisor Modal -->
<div class="modal fade" id="addSupervisorModal" tabindex="-1" aria-labelledby="addSupervisorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/create', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="addSupervisorForm">
                <?php echo Csrf::field(); ?>
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="addSupervisorModalLabel">
                        <i class="bi bi-person-plus-fill text-primary"></i>
                        <span>Add Faculty Supervisor</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-start">
                    <p class="text-secondary small mb-3">
                        Directly register a faculty supervisor account. A secure single-use activation and password setup link will be queued to the supervisor's email address.
                    </p>

                    <!-- Supervisor Email -->
                    <div class="mb-3">
                        <label for="sup_email" class="form-label small fw-semibold text-dark">Supervisor Email Address <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control form-control-sm" id="sup_email" name="email" placeholder="e.g. supervisor@university.edu.pk" required>
                        </div>
                        <div class="form-text text-muted small">Duplicate accounts across roles are strictly prevented.</div>
                    </div>

                    <!-- Full Name -->
                    <div class="mb-3">
                        <label for="sup_name" class="form-label small fw-semibold text-dark">Full Name <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control form-control-sm" id="sup_name" name="name" placeholder="e.g. Dr. Muhammad Usman" required>
                        </div>
                    </div>

                    <!-- Department -->
                    <div class="mb-3">
                        <label for="sup_department" class="form-label small fw-semibold text-dark">Academic Department <span class="text-danger">*</span></label>
                        <select class="form-select form-select-sm" id="sup_department" name="department_id" required>
                            <option value="">Select Department...</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo (int)$dept['id']; ?>">
                                    <?php echo htmlspecialchars($dept['name'] . ' (' . $dept['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Staff Code (Optional) -->
                    <div class="mb-3">
                        <label for="sup_staff_code" class="form-label small fw-semibold text-dark">Staff / Faculty ID <span class="text-muted fw-normal">(Optional)</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-upc-scan"></i></span>
                            <input type="text" class="form-control form-control-sm text-uppercase" id="sup_staff_code" name="staff_code" placeholder="Leave blank to auto-generate unique ID">
                        </div>
                    </div>

                    <!-- Security Alert -->
                    <div class="alert alert-info py-2 px-3 small border-0 rounded-3 mb-0" style="background-color: #eff6ff; color: #1e40af;">
                        <i class="bi bi-shield-check me-1"></i>
                        <strong>Administrative Pre-Approval:</strong> The account will be pre-approved. The recipient will verify email ownership and establish their private password using the secure link.
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-medium d-inline-flex align-items-center gap-1">
                        <i class="bi bi-send-check"></i>
                        <span>Create Supervisor &amp; Send Onboarding Email</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once GRADTRACK_ROOT . '/views/admin/partials/account_deletion_modal.php'; ?>

