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
        <h2 class="fw-bold text-dark mb-0">FYP Group Membership Change Requests</h2>
        <p class="text-secondary small mb-0">Review and authorize membership modifications submitted by Supervisors.</p>
    </div>
    <div>
        <?php echo gt_table_columns_btn('admin_group_changes'); ?>
    </div>
</div>

<!-- Status Tabs -->
<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'pending') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes?status=pending', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-clock-history me-1"></i> Pending Requests
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'approved') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes?status=approved', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-check-circle me-1"></i> Approved Changes
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'rejected') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes?status=rejected', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-x-circle me-1"></i> Rejected Changes
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'all') ? 'active' : 'bg-white border text-dark'; ?>" href="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes?status=all', ENT_QUOTES, 'UTF-8'); ?>">
            All Requests
        </a>
    </li>
</ul>

<!-- Change Requests Desktop Table -->
<div class="gt-card p-4 shadow-sm d-none d-md-block">
    <?php if (empty($requests)): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-people fs-1 d-block mb-2 text-secondary"></i>
            No group membership change requests found for the selected status.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" data-gt-table="admin_group_changes">
                <thead class="table-light">
                    <tr>
                        <th data-gt-col="fyp_group">FYP Group</th>
                        <th data-gt-col="class">Class</th>
                        <th data-gt-col="requester">Requester</th>
                        <th data-gt-col="action_type">Action Type</th>
                        <th data-gt-col="target_student">Target Student</th>
                        <th data-gt-col="justification">Supervisor Justification</th>
                        <th data-gt-col="status">Status</th>
                        <th data-gt-col="actions" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $req): ?>
                        <tr>
                            <td data-gt-col="fyp_group">
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($req['group_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="badge font-monospace bg-light text-dark border"><?php echo htmlspecialchars($req['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="class">
                                <div class="small fw-semibold"><?php echo htmlspecialchars($req['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="badge bg-light text-secondary font-monospace"><?php echo htmlspecialchars($req['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="requester">
                                <span class="small text-dark"><?php echo htmlspecialchars($req['requester_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="action_type">
                                <?php if ($req['request_type'] === 'add_member'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Add Member</span>
                                <?php elseif ($req['request_type'] === 'remove_member'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Remove Member</span>
                                <?php elseif ($req['request_type'] === 'change_leader'): ?>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Change Leader</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($req['request_type'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="target_student">
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($req['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <span class="font-monospace small text-primary"><?php echo htmlspecialchars($req['student_roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="justification">
                                <span class="small text-secondary"><?php echo htmlspecialchars($req['reason'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td data-gt-col="status">
                                <?php if ($req['status'] === 'approved'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Approved</span>
                                <?php elseif ($req['status'] === 'rejected'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Rejected</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="actions" class="text-end">
                                <?php if ($req['status'] === 'pending'): ?>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <!-- Approve Form -->
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Approve this membership change?">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="decision" value="approved">
                                            <button type="submit" class="btn btn-outline-success">
                                                <i class="bi bi-check-lg me-1"></i> Approve
                                            </button>
                                        </form>

                                        <!-- Reject Form -->
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this group membership change?">
                                            <?php echo Csrf::field(); ?>
                                            <input type="hidden" name="decision" value="rejected">
                                            <input type="hidden" name="admin_notes" value="Membership change rejected by administrator.">
                                            <button type="submit" class="btn btn-outline-danger ms-1">
                                                <i class="bi bi-x-lg me-1"></i> Reject
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small">
                                        <?php if (!empty($req['reviewer_name'])): ?>
                                            Reviewed by <?php echo htmlspecialchars($req['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?>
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

<!-- Group Changes Mobile Cards (< 768px Viewports) -->
<div class="d-md-none" data-gt-mobile-table="admin_group_changes">
    <?php if (empty($requests)): ?>
        <div class="card border-0 shadow-sm p-4 text-center text-muted">
            <i class="bi bi-people fs-1 d-block mb-2 text-secondary"></i>
            No group membership change requests found for the selected status.
        </div>
    <?php else: ?>
        <?php foreach ($requests as $req): ?>
            <div class="gt-mobile-record-card">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div data-gt-col="fyp_group">
                        <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($req['group_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <span class="badge font-monospace bg-light text-dark border"><?php echo htmlspecialchars($req['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <?php if ($req['status'] === 'approved'): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Approved</span>
                    <?php elseif ($req['status'] === 'rejected'): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Rejected</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 flex-shrink-0" data-gt-col="status">Pending</span>
                    <?php endif; ?>
                </div>
                <div class="small text-secondary mb-2">
                    <div data-gt-col="action_type">
                        Action: 
                        <?php if ($req['request_type'] === 'add_member'): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Add Member</span>
                        <?php elseif ($req['request_type'] === 'remove_member'): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Remove Member</span>
                        <?php elseif ($req['request_type'] === 'change_leader'): ?>
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Change Leader</span>
                        <?php else: ?>
                            <span class="badge bg-secondary"><?php echo htmlspecialchars($req['request_type'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="mt-1" data-gt-col="target_student"><i class="bi bi-person me-1"></i> Student: <strong><?php echo htmlspecialchars($req['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong> (<?php echo htmlspecialchars($req['student_roll_no'], ENT_QUOTES, 'UTF-8'); ?>)</div>
                    <div data-gt-col="class"><i class="bi bi-mortarboard me-1"></i> Class: <?php echo htmlspecialchars($req['class_name'] . ' (' . $req['class_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                    <div data-gt-col="requester"><i class="bi bi-person-badge me-1"></i> Requester: <?php echo htmlspecialchars($req['requester_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php if (!empty($req['reason'])): ?>
                        <div class="mt-1 text-dark bg-light p-2 rounded small border text-truncate" data-gt-col="justification">
                            "<?php echo htmlspecialchars($req['reason'], ENT_QUOTES, 'UTF-8'); ?>"
                        </div>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-items-center justify-content-end gap-1 pt-2 border-top">
                    <?php if ($req['status'] === 'pending'): ?>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Approve this membership change?">
                            <?php echo Csrf::field(); ?>
                            <input type="hidden" name="decision" value="approved">
                            <button type="submit" class="btn btn-sm btn-success">
                                <i class="bi bi-check-lg me-1"></i> Approve
                            </button>
                        </form>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this group membership change?">
                            <?php echo Csrf::field(); ?>
                            <input type="hidden" name="decision" value="rejected">
                            <input type="hidden" name="admin_notes" value="Membership change rejected by administrator.">
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-x-lg me-1"></i> Reject
                            </button>
                        </form>
                    <?php else: ?>
                        <span class="text-muted small">
                            <?php if (!empty($req['reviewer_name'])): ?>
                                Reviewed by <?php echo htmlspecialchars($req['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
