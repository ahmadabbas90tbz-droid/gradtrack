<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$activeTab = $activeTab ?? 'membership';
$currentStatus = $currentStatus ?? 'pending';
$pendingCount = $pendingCount ?? 0;
$pendingRenameCount = $pendingRenameCount ?? 0;
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/supervisor/projects'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold text-dark mb-0">FYP Group Change &amp; Rename Requests</h2>
        <p class="text-secondary small mb-0">Review and approve or reject group change and rename requests initiated by Group Leaders for your assigned FYP groups. You can also add or remove members directly inside any Group Overview page.</p>
    </div>
</div>

<!-- Primary Navigation Tabs: Membership Changes vs Group Name Requests -->
<ul class="nav nav-tabs mb-4 border-bottom">
    <li class="nav-item">
        <a class="nav-link fw-bold px-4 py-2 <?php echo ($activeTab === 'membership') ? 'active text-primary border-bottom border-primary border-3' : 'text-secondary'; ?>" 
           href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=membership&status=' . urlencode($currentStatus), ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-people me-1"></i> Membership Changes
            <?php if (!empty($pendingCount)): ?>
                <span class="badge bg-danger rounded-pill ms-1"><?php echo (int)$pendingCount; ?></span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-bold px-4 py-2 <?php echo ($activeTab === 'rename') ? 'active text-primary border-bottom border-primary border-3' : 'text-secondary'; ?>" 
           href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=rename&status=' . urlencode($currentStatus), ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-pencil-square me-1"></i> Group Name Requests
            <?php if (!empty($pendingRenameCount)): ?>
                <span class="badge bg-danger rounded-pill ms-1"><?php echo (int)$pendingRenameCount; ?></span>
            <?php endif; ?>
        </a>
    </li>
</ul>

<!-- Status Filter Pills -->
<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'pending') ? 'active' : 'bg-white border text-dark'; ?>" 
           href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=' . urlencode($activeTab) . '&status=pending', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-clock-history me-1"></i> Pending Requests
            <?php 
            $curPending = ($activeTab === 'rename') ? $pendingRenameCount : $pendingCount;
            if (!empty($curPending)): ?>
                <span class="badge bg-danger rounded-pill ms-1"><?php echo (int)$curPending; ?></span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'approved') ? 'active' : 'bg-white border text-dark'; ?>" 
           href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=' . urlencode($activeTab) . '&status=approved', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-check-circle me-1"></i> Approved
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'rejected') ? 'active' : 'bg-white border text-dark'; ?>" 
           href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=' . urlencode($activeTab) . '&status=rejected', ENT_QUOTES, 'UTF-8'); ?>">
            <i class="bi bi-x-circle me-1"></i> Rejected
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo ($currentStatus === 'all') ? 'active' : 'bg-white border text-dark'; ?>" 
           href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=' . urlencode($activeTab) . '&status=all', ENT_QUOTES, 'UTF-8'); ?>">
            All Requests
        </a>
    </li>
</ul>

<?php if ($activeTab === 'rename'): ?>
    <!-- ========================================================================= -->
    <!-- SECTION: GROUP NAME CHANGE REQUESTS                                       -->
    <!-- ========================================================================= -->
    <div class="gt-card p-4 shadow-sm">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h6 class="fw-bold text-dark mb-0"><i class="bi bi-pencil-square me-2 text-primary"></i>Group Name Change Requests</h6>
            <?php echo gt_table_columns_btn('supervisor_group_rename_requests'); ?>
        </div>
        <?php if (empty($renameRequests)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-pencil-square fs-1 d-block mb-2 text-secondary"></i>
                No group rename requests found for the selected status.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_rename_requests">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="fyp_group">FYP Group</th>
                            <th data-gt-col="class">Class</th>
                            <th data-gt-col="leader">Group Leader</th>
                            <th data-gt-col="current_name">Current Name</th>
                            <th data-gt-col="requested_name">Requested New Name</th>
                            <th data-gt-col="reason">Reason</th>
                            <th data-gt-col="request_date">Request Date</th>
                            <th data-gt-col="status">Status</th>
                            <th data-gt-col="actions" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($renameRequests as $req): ?>
                            <tr>
                                <td data-gt-col="fyp_group">
                                    <div class="fw-semibold text-dark">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$req['group_id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
                                            <?php echo htmlspecialchars($req['current_group_title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </div>
                                    <span class="badge font-monospace bg-light text-dark border"><?php echo htmlspecialchars($req['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if ($req['group_status'] === 'completed'): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border small ms-1">Completed Group</span>
                                    <?php endif; ?>
                                </td>
                                <td data-gt-col="class">
                                    <div class="small fw-semibold"><?php echo htmlspecialchars($req['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <span class="badge bg-light text-secondary font-monospace"><?php echo htmlspecialchars($req['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td data-gt-col="leader">
                                    <span class="small text-dark fw-semibold"><?php echo htmlspecialchars($req['requester_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <div class="small text-muted"><?php echo htmlspecialchars($req['requester_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td data-gt-col="current_name">
                                    <span class="text-muted"><del><?php echo htmlspecialchars($req['old_name'], ENT_QUOTES, 'UTF-8'); ?></del></span>
                                </td>
                                <td data-gt-col="requested_name">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                                        <?php echo htmlspecialchars($req['requested_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-gt-col="reason">
                                    <span class="small text-secondary" style="max-width: 200px; display: inline-block; word-break: break-word;" title="<?php echo htmlspecialchars($req['reason'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($req['reason'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-gt-col="request_date">
                                    <span class="small font-monospace text-muted"><?php echo date('M d, Y', strtotime($req['requested_at'])); ?></span>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo date('h:i A', strtotime($req['requested_at'])); ?></div>
                                </td>
                                <td data-gt-col="status">
                                    <?php if ($req['status'] === 'approved'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Approved</span>
                                    <?php elseif ($req['status'] === 'rejected'): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Rejected</span>
                                    <?php elseif ($req['status'] === 'superseded'): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Superseded</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td data-gt-col="actions" class="text-end">
                                    <?php if ($req['status'] === 'pending'): ?>
                                        <?php if ($req['group_status'] === 'completed'): ?>
                                            <span class="badge bg-light text-muted border small" title="Completed groups can only be modified by Administrator">Admin Only</span>
                                        <?php else: ?>
                                            <div class="btn-group btn-group-sm" role="group">
                                                <!-- Approve Form -->
                                                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-rename-requests/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="<?php echo htmlspecialchars('Approve official group rename to \'' . ($req['requested_name'] ?? '') . '\'?', ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php echo Csrf::field(); ?>
                                                    <input type="hidden" name="decision" value="approved">
                                                    <input type="hidden" name="redirect" value="/supervisor/group-changes?tab=rename&status=<?php echo urlencode($currentStatus); ?>">
                                                    <button type="submit" class="btn btn-outline-success">
                                                        <i class="bi bi-check-lg me-1"></i> Approve
                                                    </button>
                                                </form>

                                                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-rename-requests/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline ms-1" data-confirm="Are you sure you want to reject this group rename request?">
                                                    <?php echo Csrf::field(); ?>
                                                    <input type="hidden" name="decision" value="rejected">
                                                    <input type="hidden" name="redirect" value="/supervisor/group-changes?tab=rename&status=<?php echo urlencode($currentStatus); ?>">
                                                    <input type="hidden" name="feedback" value="Group name request rejected by supervisor.">
                                                    <button type="submit" class="btn btn-outline-danger">
                                                        <i class="bi bi-x-lg me-1"></i> Reject
                                                    </button>
                                                </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="small text-muted">
                                            <?php if (!empty($req['reviewer_name'])): ?>
                                                Reviewed by <?php echo htmlspecialchars($req['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                            <?php if (!empty($req['reviewed_at'])): ?>
                                                <div class="font-monospace text-muted" style="font-size: 0.75rem;"><?php echo date('M d, Y', strtotime($req['reviewed_at'])); ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($req['reviewer_feedback'])): ?>
                                                <div class="small text-danger mt-1 text-truncate" style="max-width: 150px;" title="<?php echo htmlspecialchars($req['reviewer_feedback'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    "<?php echo htmlspecialchars($req['reviewer_feedback'], ENT_QUOTES, 'UTF-8'); ?>"
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php else: ?>
    <!-- ========================================================================= -->
    <!-- SECTION: GROUP MEMBERSHIP CHANGE REQUESTS                                 -->
    <!-- ========================================================================= -->
    <div class="gt-card p-4 shadow-sm">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h6 class="fw-bold text-dark mb-0"><i class="bi bi-people me-2 text-primary"></i>Group Membership Change Requests</h6>
            <?php echo gt_table_columns_btn('supervisor_group_change_requests'); ?>
        </div>
        <?php if (empty($requests)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-people fs-1 d-block mb-2 text-secondary"></i>
                No group membership change requests found for the selected status in your classes.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_change_requests">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="fyp_group">FYP Group</th>
                            <th data-gt-col="class">Class</th>
                            <th data-gt-col="requester">Requester</th>
                            <th data-gt-col="action_type">Action Type</th>
                            <th data-gt-col="target_student">Target Student</th>
                            <th data-gt-col="justification">Justification</th>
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
                                    <?php elseif ($req['request_type'] === 'exchange_member'): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Exchange Member</span>
                                    <?php elseif ($req['request_type'] === 'other'): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Other Change</span>
                                    <?php elseif ($req['request_type'] === 'transfer_leader' || $req['request_type'] === 'change_leader'): ?>
                                        <span class="badge bg-info-subtle text-info border border-info-subtle">Change Leader</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($req['request_type'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-gt-col="target_student">
                                    <?php 
                                    $isAdd = ($req['request_type'] === 'add_member');
                                    $isRequesterSame = (!empty($req['student_id']) && (int)$req['student_id'] === (int)$req['requested_by']);
                                    if ($isAdd): 
                                        $resolvedStudent = null;
                                        if (!empty($req['student_name']) && !$isRequesterSame) {
                                            $candDisplay = $req['student_name'] . (!empty($req['student_roll_no']) ? ' (' . $req['student_roll_no'] . ')' : '');
                                        } else {
                                            $candId = \App\Services\GroupService::resolveCandidateStudentId((string)$req['reason'], (int)($req['class_id'] ?? 0));
                                            if ($candId > 0) {
                                                $resolvedStudent = \App\Core\Database::fetchOne(
                                                    "SELECT u.`name`, sp.`roll_no` 
                                                     FROM `users` u 
                                                     LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id` 
                                                     WHERE u.`id` = ?",
                                                    [$candId]
                                                );
                                            }
                                            if ($resolvedStudent) {
                                                $candDisplay = $resolvedStudent['name'] . (!empty($resolvedStudent['roll_no']) ? ' (' . $resolvedStudent['roll_no'] . ')' : '');
                                            } else {
                                                $candDisplay = '';
                                                if (preg_match('/\[Add Member:\s*(?:Candidate)?\s*([^\]]+)\]/i', (string)$req['reason'], $cm)) {
                                                    $candDisplay = trim($cm[1]);
                                                }
                                                if (empty($candDisplay)) {
                                                    $candDisplay = 'Candidate Student';
                                                }
                                            }
                                        }
                                    ?>
                                        <div class="fw-semibold text-success"><i class="bi bi-person-plus me-1"></i><?php echo htmlspecialchars($candDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle small"><?php echo (!empty($resolvedStudent) || (!empty($req['student_name']) && !$isRequesterSame)) ? 'Matched Class Student' : 'New Candidate'; ?></span>
                                    <?php elseif (!empty($req['student_name'])): ?>
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($req['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if (!empty($req['student_roll_no'])): ?>
                                            <span class="font-monospace small text-primary"><?php echo htmlspecialchars($req['student_roll_no'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">N/A (Group General)</span>
                                    <?php endif; ?>
                                </td>
                                <td data-gt-col="justification">
                                    <span class="small text-secondary"><?php echo nl2br(htmlspecialchars($req['reason'] ?? '', ENT_QUOTES, 'UTF-8')); ?></span>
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
                                        <?php
                                        $isAdd = ($req['request_type'] === 'add_member');
                                        $classId = (int)($req['class_id'] ?? 0);
                                        if ($classId <= 0 && !empty($req['group_id'])) {
                                            try {
                                                $classId = (int)\App\Core\Database::fetchColumn("SELECT `class_id` FROM `fyp_groups` WHERE `id` = ?", [(int)$req['group_id']]);
                                            } catch (\Throwable $e) {}
                                        }

                                        $candStudentId = 0;
                                        if ($isAdd) {
                                            if (!empty($req['student_id']) && (int)$req['student_id'] !== (int)$req['requested_by']) {
                                                $candStudentId = (int)$req['student_id'];
                                            } else {
                                                $candStudentId = \App\Services\GroupService::resolveCandidateStudentId((string)$req['reason'], $classId);
                                            }
                                        }

                                        $eligibleStudents = [];
                                        if ($isAdd && $classId > 0) {
                                            try {
                                                $eligibleStudents = \App\Core\Database::fetchAll(
                                                    "SELECT u.`id`, u.`name`, sp.`roll_no`, u.`email`
                                                     FROM `class_enrollments` ce
                                                     JOIN `users` u ON ce.`student_id` = u.`id`
                                                     LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                                                     WHERE ce.`class_id` = ? AND ce.`status` = 'approved' AND u.`status` = 'active'
                                                       AND NOT EXISTS (
                                                           SELECT 1 FROM `group_members` gm 
                                                           WHERE gm.`student_id` = u.`id` AND gm.`is_active` = 1
                                                       )
                                                     ORDER BY u.`name` ASC",
                                                    [$classId]
                                                );
                                            } catch (\Throwable $e) {}
                                        }

                                        // Show candidate selector modal when an Add Member request could not auto-resolve the student ID
                                        ?>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <?php if ($isAdd && $candStudentId <= 0): ?>
                                                <?php if (!empty($eligibleStudents)): ?>
                                                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalApproveAdd_<?php echo (int)$req['id']; ?>">
                                                        <i class="bi bi-person-check me-1"></i> Select Student &amp; Approve
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-outline-secondary" disabled title="No unassigned eligible students available in this class"><i class="bi bi-slash-circle me-1" aria-hidden="true"></i>No Eligible Peers</button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- Direct Approve with verified target_student_id -->
                                                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Approve this membership change for <?php echo htmlspecialchars(addslashes($req['group_name'])); ?>?">
                                                    <?php echo Csrf::field(); ?>
                                                    <input type="hidden" name="decision" value="approved">
                                                    <?php if ($candStudentId > 0): ?>
                                                        <input type="hidden" name="target_student_id" value="<?php echo $candStudentId; ?>">
                                                    <?php endif; ?>
                                                    <input type="hidden" name="redirect" value="/supervisor/group-changes?tab=membership&status=<?php echo urlencode($currentStatus); ?>">
                                                    <button type="submit" class="btn btn-outline-success">
                                                        <i class="bi bi-check-lg me-1"></i> Approve
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline ms-1" data-confirm="Are you sure you want to reject this group membership change?">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="decision" value="rejected">
                                                <input type="hidden" name="redirect" value="/supervisor/group-changes?tab=membership&status=<?php echo urlencode($currentStatus); ?>">
                                                <input type="hidden" name="admin_notes" value="Group membership change rejected by supervisor.">
                                                <button type="submit" class="btn btn-outline-danger">
                                                    <i class="bi bi-x-lg me-1"></i> Reject
                                                </button>
                                            </form>
                                        </div>

                                        <?php if ($isAdd && $candStudentId <= 0 && !empty($eligibleStudents)): ?>
                                            <!-- Modal to choose candidate student -->
                                            <div class="modal fade text-start" id="modalApproveAdd_<?php echo (int)$req['id']; ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes/' . $req['id'] . '/review', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content shadow border-0">
                                                        <?php echo Csrf::field(); ?>
                                                        <input type="hidden" name="decision" value="approved">
                                                        <input type="hidden" name="redirect" value="/supervisor/group-changes?tab=membership&status=<?php echo urlencode($currentStatus); ?>">
                                                        <div class="modal-header bg-success text-white py-3">
                                                            <h5 class="modal-title fw-bold"><i class="bi bi-person-plus-fill me-2"></i> Confirm Student to Add</h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body p-4">
                                                            <p class="small text-secondary mb-3">
                                                                Select which enrolled student you are approving into FYP group <strong><?php echo htmlspecialchars($req['group_name']); ?></strong>:
                                                            </p>
                                                            <div class="mb-3">
                                                                <label class="form-label fw-bold text-dark small">Select Student <span class="text-danger">*</span></label>
                                                                <select class="form-select" name="target_student_id" required>
                                                                    <option value="">-- Choose Candidate Student --</option>
                                                                    <?php foreach ($eligibleStudents as $es): ?>
                                                                        <option value="<?php echo (int)$es['id']; ?>">
                                                                            <?php echo htmlspecialchars($es['name'] . (!empty($es['roll_no']) ? ' (' . $es['roll_no'] . ')' : '') . ' - ' . $es['email']); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer bg-light">
                                                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                                                            <button type="submit" class="btn btn-success btn-sm px-4 fw-bold"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Confirm &amp; Add Student</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">
                                            <?php if (!empty($req['reviewer_name'])): ?>
                                                Reviewed by <?php echo htmlspecialchars($req['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                            <?php if (!empty($req['reviewed_at'])): ?>
                                                <div class="text-muted font-monospace" style="font-size: 0.75rem;"><?php echo htmlspecialchars(date('M d, Y', strtotime($req['reviewed_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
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
<?php endif; ?>
