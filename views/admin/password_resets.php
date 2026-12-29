<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$currentStatus = $filters['status'] ?? '';
$currentRole = $filters['role'] ?? '';
$currentSearch = $filters['search'] ?? '';
?>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1">Password Reset Requests</h2>
            <p class="text-secondary small mb-0">Review, approve, or reject administrative password assistance requests submitted by university users</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php echo gt_table_columns_btn('admin_password_resets'); ?>
            <?php echo smart_back_button($baseUrl . '/admin/users'); ?>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-3 p-3">
                <div class="text-secondary small fw-medium">Total Requests</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?php echo (int)($stats['total'] ?? 0); ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-3 p-3 border-start border-warning border-4">
                <div class="text-warning small fw-medium">Pending</div>
                <div class="fs-4 fw-bold text-warning mt-1"><?php echo (int)($stats['pending'] ?? 0); ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-3 p-3 border-start border-info border-4">
                <div class="text-info small fw-medium">Processing</div>
                <div class="fs-4 fw-bold text-info mt-1"><?php echo (int)($stats['processing'] ?? 0); ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-3 p-3 border-start border-success border-4">
                <div class="text-success small fw-medium">Completed</div>
                <div class="fs-4 fw-bold text-success mt-1"><?php echo (int)($stats['completed'] ?? 0); ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-3 p-3 border-start border-danger border-4">
                <div class="text-danger small fw-medium">Rejected</div>
                <div class="fs-4 fw-bold text-danger mt-1"><?php echo (int)($stats['rejected'] ?? 0); ?></div>
            </div>
        </div>
        <div class="col-12 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-light">
                <div class="text-secondary small fw-medium">Queue Status</div>
                <div class="small fw-semibold text-dark mt-1 d-flex align-items-center gap-1">
                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Phase 1 Active</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="card border-0 shadow-sm rounded-3 p-3 mb-4">
        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-center">
            <div class="col-md-5 col-lg-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                    <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($currentSearch, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search by name, email, or request ID...">
                </div>
            </div>
            <div class="col-md-3 col-lg-3">
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <option value="pending" <?php echo $currentStatus === 'pending' ? 'selected' : ''; ?>>Pending Approval</option>
                    <option value="processing" <?php echo $currentStatus === 'processing' ? 'selected' : ''; ?>>Processing</option>
                    <option value="completed" <?php echo $currentStatus === 'completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="rejected" <?php echo $currentStatus === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
            <div class="col-md-2 col-lg-2">
                <select class="form-select form-select-sm" name="role">
                    <option value="">All Roles</option>
                    <option value="student" <?php echo $currentRole === 'student' ? 'selected' : ''; ?>>Student</option>
                    <option value="supervisor" <?php echo $currentRole === 'supervisor' ? 'selected' : ''; ?>>Supervisor</option>
                    <option value="admin" <?php echo $currentRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                </select>
            </div>
            <div class="col-md-2 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-light border px-3"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset</a>
            </div>
        </form>
    </div>

    <!-- Requests Table (Desktop) -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden d-none d-md-block">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;" data-gt-table="admin_password_resets">
                <thead class="table-light text-secondary">
                    <tr>
                        <th data-gt-col="id" class="ps-4" style="width: 80px;">ID</th>
                        <th data-gt-col="user_name">User Name</th>
                        <th data-gt-col="registered_email">Registered Email</th>
                        <th data-gt-col="account_role">Account Role</th>
                        <th data-gt-col="request_date">Request Date</th>
                        <th data-gt-col="reason">Reason</th>
                        <th data-gt-col="status">Status</th>
                        <th data-gt-col="actions" class="pe-4 text-end" style="min-width: 170px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requests)): ?>
                        <tr>
                            <td colspan="8" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary opacity-50"></i>
                                <span>No password reset requests found matching your filter criteria.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($requests as $item): ?>
                            <?php 
                                $statusBadgeClass = match($item['status']) {
                                    'pending' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                    'processing' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                    'completed' => 'bg-success-subtle text-success border border-success-subtle',
                                    'rejected' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                    default => 'bg-secondary-subtle text-secondary border'
                                };
                                $roleBadgeClass = match($item['account_role']) {
                                    'admin' => 'bg-dark text-white',
                                    'supervisor' => 'bg-primary-subtle text-primary border border-primary-subtle',
                                    'student' => 'bg-secondary-subtle text-dark border',
                                    default => 'bg-light text-secondary'
                                };
                            ?>
                            <tr>
                                <td data-gt-col="id" class="ps-4 fw-semibold text-secondary">#<?php echo (int)$item['id']; ?></td>
                                <td data-gt-col="user_name">
                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars($item['user_name'] ?? 'Unknown User', ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if (!empty($item['user_status'])): ?>
                                        <small class="text-muted">Account: <span class="badge bg-light text-secondary border p-1" style="font-size: 0.72rem;"><?php echo htmlspecialchars($item['user_status'], ENT_QUOTES, 'UTF-8'); ?></span></small>
                                    <?php endif; ?>
                                </td>
                                <td data-gt-col="registered_email">
                                    <span class="font-monospace text-dark"><?php echo htmlspecialchars($item['registered_email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td data-gt-col="account_role">
                                    <span class="badge <?php echo $roleBadgeClass; ?> text-capitalize px-2 py-1">
                                        <?php echo htmlspecialchars($item['account_role'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-gt-col="request_date">
                                    <span class="small text-secondary"><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($item['created_at'])), ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td data-gt-col="reason">
                                    <span class="text-truncate d-inline-block" style="max-width: 220px;" title="<?php echo htmlspecialchars($item['reason'] ?? 'No reason provided', ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($item['reason'] ?? 'No reason provided', ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-gt-col="status">
                                    <span class="badge <?php echo $statusBadgeClass; ?> text-capitalize px-2 py-1">
                                        <?php echo htmlspecialchars($item['status'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-gt-col="actions" class="pe-4 text-end">
                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-sm btn-light border dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-three-dots-vertical me-1" aria-hidden="true"></i>Actions</button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <!-- View Request Details -->
                                            <li>
                                                <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#viewModal<?php echo (int)$item['id']; ?>">
                                                    <i class="bi bi-eye text-primary"></i>
                                                    <span>View Details</span>
                                                </button>
                                            </li>

                                            <?php if ($item['status'] === 'pending'): ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <!-- Approve & Reset -->
                                                <li>
                                                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets/' . (int)$item['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline w-100" data-confirm="<?php echo htmlspecialchars('Are you sure you want to approve password recovery for ' . ($item['user_name'] ?? $item['registered_email'] ?? '') . '? A single-use recovery link valid for 24 hours will be sent to their email.', ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo Csrf::field(); ?>
                                                        <button type="submit" class="dropdown-item d-flex align-items-center gap-2 text-success">
                                                            <i class="bi bi-check-circle-fill"></i>
                                                            <span>Approve &amp; Reset</span>
                                                        </button>
                                                    </form>
                                                </li>
                                                <!-- Reject Request -->
                                                <li>
                                                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets/' . (int)$item['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline w-100" data-confirm="Are you sure you want to reject this password reset request?">
                                                        <?php echo Csrf::field(); ?>
                                                        <input type="hidden" name="rejection_reason" value="Password reset request rejected by administrator.">
                                                        <button type="submit" class="dropdown-item d-flex align-items-center gap-2 text-danger">
                                                            <i class="bi bi-x-circle-fill"></i>
                                                            <span>Reject Request</span>
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                </td>
                            </tr>

                            <!-- View Request Modal -->
                            <div class="modal fade" id="viewModal<?php echo (int)$item['id']; ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content border-0 shadow">
                                        <div class="modal-header border-bottom">
                                            <h5 class="modal-title fw-bold">Password Reset Request #<?php echo (int)$item['id']; ?></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body text-start">
                                            <div class="mb-3">
                                                <label class="text-secondary small fw-medium">User Name</label>
                                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($item['user_name'] ?? 'Unknown', ENT_QUOTES, 'UTF-8'); ?></div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="text-secondary small fw-medium">Registered Email</label>
                                                <div class="font-monospace text-dark"><?php echo htmlspecialchars($item['registered_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            </div>
                                            <div class="row mb-3">
                                                <div class="col-6">
                                                    <label class="text-secondary small fw-medium">Account Role</label>
                                                    <div><span class="badge <?php echo $roleBadgeClass; ?> text-capitalize"><?php echo htmlspecialchars($item['account_role'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                                                </div>
                                                <div class="col-6">
                                                    <label class="text-secondary small fw-medium">Request Status</label>
                                                    <div><span class="badge <?php echo $statusBadgeClass; ?> text-capitalize"><?php echo htmlspecialchars($item['status'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="text-secondary small fw-medium">Request Date & Time</label>
                                                <div class="text-dark"><?php echo htmlspecialchars(date('l, F j, Y — g:i A', strtotime($item['created_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="text-secondary small fw-medium">User Stated Reason</label>
                                                <div class="p-3 rounded-2 bg-light text-dark small border">
                                                    <?php echo nl2br(htmlspecialchars($item['reason'] ?? 'No reason supplied by the user.', ENT_QUOTES, 'UTF-8')); ?>
                                                </div>
                                            </div>
                                            <?php if (!empty($item['admin_notes'])): ?>
                                                <div class="mb-2">
                                                    <label class="text-secondary small fw-medium">Admin Notes / Resolution</label>
                                                    <div class="p-3 rounded-2 bg-warning-subtle text-dark small border border-warning-subtle">
                                                        <?php echo nl2br(htmlspecialchars($item['admin_notes'], ENT_QUOTES, 'UTF-8')); ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="modal-footer border-top">
                                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Password Resets Mobile Cards (< 768px Viewports) -->
    <div class="d-md-none mt-3" data-gt-mobile-table="admin_password_resets">
        <?php if (empty($requests)): ?>
            <div class="card border-0 shadow-sm p-4 text-center text-muted">
                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary opacity-50"></i>
                <span>No password reset requests found matching your filter criteria.</span>
            </div>
        <?php else: ?>
            <?php foreach ($requests as $item): ?>
                <?php 
                    $statusBadgeClass = match($item['status']) {
                        'pending' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                        'processing' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                        'completed' => 'bg-success-subtle text-success border border-success-subtle',
                        'rejected' => 'bg-danger-subtle text-danger border border-danger-subtle',
                        default => 'bg-secondary-subtle text-secondary border'
                    };
                    $roleBadgeClass = match($item['account_role']) {
                        'admin' => 'bg-dark text-white',
                        'supervisor' => 'bg-primary-subtle text-primary border border-primary-subtle',
                        'student' => 'bg-secondary-subtle text-dark border',
                        default => 'bg-light text-secondary'
                    };
                ?>
                <div class="gt-mobile-record-card">
                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                        <div>
                            <div class="fw-bold text-dark fs-6" data-gt-col="user_name"><?php echo htmlspecialchars($item['user_name'] ?? 'Unknown User', ENT_QUOTES, 'UTF-8'); ?></div>
                            <span class="badge <?php echo $roleBadgeClass; ?> text-capitalize px-2 py-0" data-gt-col="account_role" style="font-size: 0.72rem;">
                                <?php echo htmlspecialchars($item['account_role'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <span class="text-muted small ms-1" data-gt-col="id">#<?php echo (int)$item['id']; ?></span>
                        </div>
                        <span class="badge <?php echo $statusBadgeClass; ?> text-capitalize px-2 py-1 flex-shrink-0" data-gt-col="status">
                            <?php echo htmlspecialchars($item['status'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="small text-secondary mb-2">
                        <div class="text-truncate font-monospace" data-gt-col="registered_email"><i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($item['registered_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div data-gt-col="request_date"><i class="bi bi-clock me-1"></i> <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($item['created_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php if (!empty($item['reason'])): ?>
                            <div class="mt-1 text-dark bg-light p-2 rounded small border text-truncate" data-gt-col="reason">
                                "<?php echo htmlspecialchars($item['reason'], ENT_QUOTES, 'UTF-8'); ?>"
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex align-items-center justify-content-end gap-1 pt-2 border-top">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#viewModal<?php echo (int)$item['id']; ?>">
                            <i class="bi bi-eye me-1"></i> Details
                        </button>
                        <?php if ($item['status'] === 'pending'): ?>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets/' . $item['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Approve this password reset request?">
                                <?php echo Csrf::field(); ?>
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="bi bi-check-lg me-1"></i> Approve
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
