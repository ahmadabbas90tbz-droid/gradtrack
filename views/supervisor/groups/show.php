<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$canManageMembers = !empty($canManageMembers);
$isGroupMutable = !in_array((string)($group['status'] ?? ''), ['completed', 'archived'], true);
$showDirectMemberControls = (($user['role'] ?? '') === 'supervisor' && $canManageMembers && $isGroupMutable);
?>

<?php if (($user['role'] ?? '') === 'admin'): ?>
    <?php echo breadcrumb_bar([
        ['label' => 'Dashboard', 'url' => $baseUrl . '/dashboard'],
        ['label' => 'Classes', 'url' => $baseUrl . '/admin/classes'],
        ['label' => (string)$group['class_code']],
        ['label' => (string)$group['group_code']],
    ], $baseUrl . '/admin/classes', ['wrapper_class' => 'mb-2']); ?>
<?php else: ?>
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/supervisor/classes/' . (int)$group['class_id']); ?>
    </div>
<?php endif; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($group['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
            <span class="badge bg-primary font-monospace px-2 py-1"><?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
            <?php $isGrpSolo = !empty($group['is_solo']) || count($members) === 1; ?>
            <?php if ($isGrpSolo): ?>
                <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1"><i class="bi bi-person me-1"></i>Solo Project</span>
            <?php else: ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1"><i class="bi bi-people me-1"></i>FYP Group</span>
            <?php endif; ?>
            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><?php echo htmlspecialchars(ucfirst($group['status']), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <p class="text-secondary small mb-0 mt-1">
            Class: <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $group['class_id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none fw-semibold"><?php echo htmlspecialchars($group['class_name'] . ' (' . $group['class_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></a>
            • Department: <?php echo htmlspecialchars($group['department_name'], ENT_QUOTES, 'UTF-8'); ?>
            • Batch: <?php echo htmlspecialchars($group['cohort_label'], ENT_QUOTES, 'UTF-8'); ?>
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?php if ($user['role'] === 'supervisor'): ?>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-bar-chart-steps me-1"></i> Task Progress &amp; Reports
            </a>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'] . '/reschedule', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm text-dark fw-semibold">
                <i class="bi bi-calendar2-range me-1"></i> Reschedule Timeline
            </a>
            <?php if ($showDirectMemberControls): ?>
                <button type="button" class="btn btn-success btn-sm fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#directAddMemberModal">
                    <i class="bi bi-person-plus-fill me-1"></i> <?php echo $isGrpSolo ? 'Add Group Member' : 'Add Member'; ?>
                </button>
            <?php endif; ?>
            <?php if (!in_array($group['status'], ['completed', 'archived'], true)): ?>
                <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#directRenameModal">
                    <i class="bi bi-pencil-square me-1"></i> Edit Group Name
                </button>
            <?php else: ?>
                <button type="button" class="btn btn-outline-secondary btn-sm disabled" title="Completed groups can only be renamed by an Administrator">
                    <i class="bi bi-lock me-1"></i> Group Completed (Admin Only)
                </button>
            <?php endif; ?>
        <?php elseif ($user['role'] === 'admin'): ?>
            <button type="button" class="btn btn-outline-primary btn-sm fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#directRenameModal">
                <i class="bi bi-pencil-square me-1"></i> Edit Group Name
            </button>
        <?php endif; ?>
        <?php if (!empty($renameHistory)): ?>
            <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#groupRenameHistoryModal">
                <i class="bi bi-clock-history me-1"></i> Rename History (<?php echo count($renameHistory); ?>)
            </button>
        <?php endif; ?>
        <?php if ($user['role'] === 'admin' || $user['role'] === 'supervisor'): ?>
            <button type="button" class="btn btn-outline-danger btn-sm fw-semibold" onclick="openGroupDeletionModal(<?php echo (int)$group['id']; ?>, '<?php echo htmlspecialchars(addslashes($group['group_code']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($group['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($group['class_name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo count($members); ?> Members', '<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $group['id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $group['class_id'], ENT_QUOTES, 'UTF-8'); ?>')" title="Delete Group (Students remain preserved)">
                <i class="bi bi-trash3 me-1"></i> Delete Group
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Group Metadata KPI Row -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start <?php echo $isGrpSolo ? 'border-info' : 'border-primary'; ?> border-4 shadow-sm">
            <span class="text-secondary small d-block"><?php echo $isGrpSolo ? 'Solo Student' : 'Group Leader'; ?></span>
            <span class="fs-5 fw-bold text-dark d-block text-truncate"><?php echo htmlspecialchars($group['leader_name'], ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="text-muted small"><?php echo htmlspecialchars($group['leader_email'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-info border-4 shadow-sm">
            <span class="text-secondary small d-block">Active Members</span>
            <span class="fs-3 fw-bold text-dark"><?php echo count($members); ?></span>
            <span class="text-muted small">Student<?php echo count($members) === 1 ? '' : 's'; ?></span>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-success border-4 shadow-sm">
            <span class="text-secondary small d-block">Supervisor</span>
            <span class="fs-5 fw-bold text-dark d-block text-truncate"><?php echo htmlspecialchars($group['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="text-muted small"><?php echo htmlspecialchars($group['supervisor_email'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-warning border-4 shadow-sm">
            <span class="text-secondary small d-block">Proposal Status</span>
            <span class="fs-5 fw-bold text-dark d-block">
                <?php
                $propSt = $group['proposal_status'] ?? 'not_submitted';
                echo match ($propSt) {
                    'approved' => '<span class="text-success">✓ Approved</span>',
                    'rejected' => '<span class="text-danger">✕ Rejected</span>',
                    'pending_review', 'under_review', 'submitted', 'resubmitted' => '<span class="text-warning">⏳ Under Review</span>',
                    default => '<span class="text-secondary">Not Submitted</span>'
                };
                ?>
            </span>
            <span class="small">
                <?php if ($user['role'] === 'supervisor'): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals?search=' . urlencode($group['group_code']), ENT_QUOTES, 'UTF-8'); ?>" class="text-primary text-decoration-none">
                        Manage Proposal &rarr;
                    </a>
                <?php else: ?>
                    <span class="text-muted">FYP Milestone</span>
                <?php endif; ?>
            </span>
        </div>
    </div>
</div>

<?php if (!empty($pendingRenameRequest)): ?>
    <div class="alert alert-info border-info d-flex flex-column flex-md-row align-items-md-center justify-content-between mb-4 shadow-sm p-3 gap-2">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-hourglass-split fs-3 text-info"></i>
            <div>
                <strong class="text-dark">Pending Group Leader Rename Request:</strong>
                <div>Requested New Name: <span class="badge bg-primary fs-6"><?php echo htmlspecialchars($pendingRenameRequest['requested_name']); ?></span> (Current: <em><?php echo htmlspecialchars($pendingRenameRequest['old_name']); ?></em>)</div>
                <div class="small text-secondary mt-1">Submitted by <?php echo htmlspecialchars($pendingRenameRequest['requester_name']); ?> on <?php echo date('M d, Y h:i A', strtotime($pendingRenameRequest['requested_at'])); ?> • Reason: <?php echo htmlspecialchars($pendingRenameRequest['reason']); ?></div>
            </div>
        </div>
        <?php if ($user['role'] === 'supervisor'): ?>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes?tab=rename&status=pending', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 fw-bold">
                <i class="bi bi-inbox me-1" aria-hidden="true"></i>Review in Queue &rarr;
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Active Members Table with Technical Skills -->
<div class="gt-card p-4 mb-4 shadow-sm">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-2 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0">Active Group Members & Technical Profiles</h5>
            <span class="text-secondary small">Individual programming competencies and verified academic identities</span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($showDirectMemberControls): ?>
                <button type="button" class="btn btn-outline-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#directAddMemberModal">
                    <i class="bi bi-person-plus me-1"></i> Add Member
                </button>
            <?php endif; ?>
            <span class="badge bg-primary"><?php echo count($members); ?> Member<?php echo count($members) === 1 ? '' : 's'; ?></span>
            <?php echo gt_table_columns_btn('supervisor_group_members', [], ['compact' => true]); ?>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_members">
            <thead class="table-light">
                <tr>
                    <th data-gt-col="role">Role</th>
                    <th data-gt-col="roll_no">Roll Number</th>
                    <th data-gt-col="student_name">Student Name</th>
                    <th data-gt-col="email">Email Address</th>
                    <th data-gt-col="skills">Programming Languages & Skills</th>
                    <th data-gt-col="joined_at">Joined At</th>
                    <?php if ($showDirectMemberControls): ?>
                        <th class="text-end">Direct Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $m): ?>
                    <tr>
                        <td data-gt-col="role">
                            <?php if ($isGrpSolo): ?>
                                <span class="badge bg-info text-dark px-2 py-1">
                                    <i class="bi bi-person me-1"></i> Solo
                                </span>
                            <?php elseif (!empty($m['is_leader'])): ?>
                                <span class="badge bg-warning text-dark px-2 py-1">
                                    <i class="bi bi-star-fill me-1"></i> Group Leader
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border px-2 py-1">Member</span>
                            <?php endif; ?>
                            <?php if (!empty($m['is_suspended'])): ?>
                                <span class="badge bg-danger text-white px-2 py-1 ms-1" title="Account Suspended by Admin"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                            <?php endif; ?>
                        </td>
                        <td class="font-monospace fw-bold text-dark" data-gt-col="roll_no"><?php echo htmlspecialchars($m['roll_no'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td data-gt-col="student_name">
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($m['student_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if (!empty($m['is_suspended'])): ?>
                                <span class="badge bg-danger text-white ms-1" style="font-size: 0.72rem;" title="Account Suspended by Admin"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                            <?php endif; ?>
                            <?php if (!empty($m['student_username'])): ?>
                                <span class="text-muted small font-monospace d-block">@<?php echo htmlspecialchars($m['student_username'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-secondary" data-gt-col="email"><?php echo htmlspecialchars($m['student_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td data-gt-col="skills">
                            <?php if (!empty($m['skills'])): ?>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($m['skills'] as $sk): ?>
                                        <?php 
                                            $badgeClass = 'bg-secondary-subtle text-secondary';
                                            if ($sk['proficiency'] === 'advanced') $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                                            elseif ($sk['proficiency'] === 'intermediate') $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                                        ?>
                                        <span class="badge <?php echo $badgeClass; ?> small">
                                            <?php echo htmlspecialchars($sk['name'] . ' (' . ucfirst($sk['proficiency']) . ')', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted small">No skills recorded</span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted font-monospace" data-gt-col="joined_at"><?php echo htmlspecialchars(substr($m['joined_at'], 0, 10), ENT_QUOTES, 'UTF-8'); ?></td>
                        <?php if ($showDirectMemberControls): ?>
                            <td class="text-end">
                                <?php if (count($members) >= 2): ?>
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <?php if (empty($m['is_leader']) && empty($m['is_suspended'])): ?>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'] . '/leader', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Designate <?php echo htmlspecialchars(addslashes($m['student_name']), ENT_QUOTES, 'UTF-8'); ?> as the new Group Leader?">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="new_leader_id" value="<?php echo (int)$m['student_id']; ?>">
                                                <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2" title="Designate as Group Leader">
                                                    <i class="bi bi-star me-1"></i>Make Leader
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <button type="button"
                                                class="btn btn-outline-danger btn-sm py-0 px-2"
                                                onclick="openDirectRemoveMemberModal(<?php echo (int)$m['student_id']; ?>, '<?php echo htmlspecialchars(addslashes($m['student_name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($m['roll_no'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>', <?php echo !empty($m['is_leader']) ? 'true' : 'false'; ?>)"
                                                title="Directly remove member from group">
                                            <i class="bi bi-person-dash me-1"></i>Remove
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small" title="Use 'Delete Group' above to dissolve a single-member project safely">Sole member</span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Historical Members Section (Preserved Audit Record) -->
<?php if (!empty($historicalMembers)): ?>
    <div class="gt-card p-4 mb-4 shadow-sm border-warning">
        <h6 class="fw-bold text-dark mb-2"><i class="bi bi-clock-history me-1 text-warning"></i> Historical Group Members</h6>
        <p class="text-secondary small mb-3">Previous students who were members of this FYP group before an authorized membership transfer or change.</p>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 text-muted">
                <thead>
                    <tr>
                        <th>Roll No</th>
                        <th>Student Name</th>
                        <th>Joined At</th>
                        <th>Left At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historicalMembers as $hm): ?>
                        <tr>
                            <td class="font-monospace"><?php echo htmlspecialchars($hm['roll_no'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($hm['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($hm['joined_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($hm['left_at'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Modals: Supervisor Direct Group Member Management (Add / Remove without requiring a request) -->
<?php if ($showDirectMemberControls): ?>
    <?php
        $availableClassPeers = array_values(array_filter($classStudents ?? [], static fn($cs) => empty($cs['active_group_id'])));
        $eligibleClassPeers = array_values(array_filter($availableClassPeers, static fn($cs) => empty($cs['is_suspended'])));
    ?>
    <!-- Modal: Direct Add Group Member(s) -->
    <div class="modal fade" id="directAddMemberModal" tabindex="-1" aria-labelledby="directAddMemberModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'] . '/members/add', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content shadow border-0" id="directAddMemberForm">
                <?php echo Csrf::field(); ?>
                <div class="modal-header bg-success text-white py-3">
                    <h5 class="modal-title fw-bold" id="directAddMemberModalLabel">
                        <i class="bi bi-person-plus-fill me-2"></i>
                        <?php echo $isGrpSolo ? 'Add Student & Form Multi-Member Group' : 'Add Member(s) Directly to Group'; ?>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <?php if ($isGrpSolo): ?>
                        <div class="alert alert-info py-2 px-3 small mb-3">
                            <i class="bi bi-info-circle-fill me-1"></i>
                            Adding a student directly converts this Solo Project into a Multi-Member FYP Group under the same project ID, keeping the original student as Group Leader.
                        </div>
                    <?php else: ?>
                        <p class="text-secondary small mb-3">
                            As an authorized Supervisor, selected students are added directly to <strong><?php echo htmlspecialchars($group['name'], ENT_QUOTES, 'UTF-8'); ?></strong> immediately — no Group Leader request is required.
                        </p>
                    <?php endif; ?>

                    <?php if (empty($eligibleClassPeers)): ?>
                        <div class="alert alert-light border text-center py-4 mb-0 small text-secondary">
                            <i class="bi bi-people fs-3 d-block mb-1 text-muted"></i>
                            No unassigned active students are currently available in this class.
                        </div>
                    <?php else: ?>
                        <div class="mb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <label for="directAddPeerSearch" class="form-label fw-bold text-dark small mb-0">
                                Select Class Student(s) <span class="text-danger">*</span>
                            </label>
                            <input type="search" class="form-control form-control-sm" id="directAddPeerSearch" placeholder="Search by name, roll no, or email..." style="max-width: 260px;">
                        </div>

                        <div class="border rounded-3 p-2 bg-light mb-3" style="max-height: 250px; overflow-y: auto;" id="directAddPeerList">
                            <?php foreach ($availableClassPeers as $cs): ?>
                                <?php $isSusp = !empty($cs['is_suspended']); $sid = (int)$cs['student_id']; ?>
                                <label class="d-flex align-items-center justify-content-between p-2 mb-1 rounded bg-white border gt-direct-peer-item <?php echo $isSusp ? 'opacity-50' : ''; ?>"
                                       style="cursor: <?php echo $isSusp ? 'not-allowed' : 'pointer'; ?>;"
                                       data-search="<?php echo htmlspecialchars(strtolower(($cs['student_name'] ?? '') . ' ' . ($cs['roll_no'] ?? '') . ' ' . ($cs['student_email'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="form-check mb-0 d-flex align-items-center gap-2">
                                        <input class="form-check-input mt-0" type="checkbox" name="student_ids[]" value="<?php echo $sid; ?>" <?php echo $isSusp ? 'disabled' : ''; ?>>
                                        <div>
                                            <div class="fw-semibold text-dark small">
                                                <?php echo htmlspecialchars($cs['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <span class="font-monospace text-muted ms-1">(<?php echo htmlspecialchars($cs['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>)</span>
                                            </div>
                                            <div class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($cs['student_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                        </div>
                                    </div>
                                    <?php if ($isSusp): ?>
                                        <span class="badge bg-danger text-white" style="font-size: 0.7rem;">Suspended</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">Eligible</span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <div class="mb-0">
                            <label for="direct_add_reason" class="form-label fw-semibold text-dark small">Supervisor Note (Optional)</label>
                            <textarea class="form-control form-control-sm" id="direct_add_reason" name="reason" rows="2" maxlength="250" placeholder="Optional note recorded in audit trail &amp; member history..."></textarea>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <?php if (!empty($eligibleClassPeers)): ?>
                        <button type="submit" class="btn btn-success btn-sm px-4 fw-bold">
                            <i class="bi bi-check-lg me-1"></i> Add Selected Member(s)
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Direct Remove Group Member -->
    <div class="modal fade" id="directRemoveMemberModal" tabindex="-1" aria-labelledby="directRemoveMemberModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$group['id'] . '/members/remove', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content shadow border-0">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="student_id" id="directRemoveStudentId" value="0">
                <div class="modal-header bg-danger text-white py-3">
                    <h5 class="modal-title fw-bold" id="directRemoveMemberModalLabel">
                        <i class="bi bi-person-dash-fill me-2"></i> Remove Group Member Directly
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="small text-dark mb-2">
                        Remove <strong id="directRemoveStudentName">this student</strong> (<code id="directRemoveStudentRoll"></code>) directly from <strong><?php echo htmlspecialchars($group['name'], ENT_QUOTES, 'UTF-8'); ?></strong>?
                    </p>
                    <div id="directRemoveLeaderWarning" class="alert alert-warning py-2 px-3 small mb-3" style="display:none;">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        This student is the current <strong>Group Leader</strong>. Removing them will automatically reassign leadership to the next active member (or convert to a Solo Project if 1 member remains).
                    </div>
                    <div class="alert alert-light border py-2 px-3 small text-secondary mb-3">
                        <i class="bi bi-shield-check text-success me-1"></i> The student's account remains active and immediately eligible for assignment to another group.
                    </div>
                    <div>
                        <label for="direct_remove_reason" class="form-label fw-semibold text-dark small">Reason / Note (Optional)</label>
                        <textarea class="form-control form-control-sm" id="direct_remove_reason" name="reason" rows="2" maxlength="250" placeholder="Optional note recorded in group history..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm px-4 fw-bold">
                        <i class="bi bi-person-x me-1"></i> Confirm Remove
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function () {
        const searchInput = document.getElementById('directAddPeerSearch');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                document.querySelectorAll('.gt-direct-peer-item').forEach(function (el) {
                    const hay = el.getAttribute('data-search') || '';
                    const match = (!q || hay.indexOf(q) !== -1);
                    el.classList.toggle('d-none', !match);
                    el.classList.toggle('d-flex', match);
                });
            });
            searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') e.preventDefault();
            });
        }
    })();

    function openDirectRemoveMemberModal(studentId, studentName, rollNo, isLeader) {
        document.getElementById('directRemoveStudentId').value = String(studentId || 0);
        document.getElementById('directRemoveStudentName').textContent = studentName || 'Student';
        document.getElementById('directRemoveStudentRoll').textContent = rollNo || 'N/A';
        document.getElementById('directRemoveLeaderWarning').style.display = isLeader ? 'block' : 'none';
        const reasonEl = document.getElementById('direct_remove_reason');
        if (reasonEl) reasonEl.value = '';
        const modalEl = document.getElementById('directRemoveMemberModal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }
    </script>
<?php endif; ?>

<!-- Modal: Direct Edit Group Name (Supervisor & Admin) -->
<div class="modal fade" id="directRenameModal" tabindex="-1" aria-labelledby="directRenameModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?php echo htmlspecialchars($baseUrl . ($user['role'] === 'admin' ? '/admin/groups/' : '/supervisor/groups/') . (int)$group['id'] . '/rename', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content shadow border-0" data-confirm="Are you sure you want to rename this FYP group?">
            <?php echo Csrf::field(); ?>
            <div class="modal-header <?php echo ($user['role'] === 'admin') ? 'bg-dark text-white' : 'bg-primary text-white'; ?> py-3">
                <h5 class="modal-title fw-bold" id="directRenameModalLabel">
                    <i class="bi bi-pencil-square me-2"></i> <?php echo ($user['role'] === 'admin') ? 'Admin Direct Group Rename' : 'Edit FYP Group Name'; ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <?php if ($user['role'] === 'admin'): ?>
                    <div class="alert alert-secondary py-2 small mb-3">
                        <i class="bi bi-shield-check me-1"></i> As Administrator, you can rename active, in-progress, and completed FYP groups. All changes are recorded in permanent audit history.
                    </div>
                <?php else: ?>
                    <div class="alert alert-light border py-2 small mb-3 text-secondary">
                        <i class="bi bi-info-circle me-1"></i> As Primary Supervisor, you can update the official name for active groups under your academic supervision.
                    </div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label fw-bold text-dark small">Current Group Name</label>
                    <input type="text" class="form-control bg-light text-secondary fw-semibold" value="<?php echo htmlspecialchars($group['name'] ?? $group['title']); ?>" readonly disabled>
                    <div class="form-text small">FYP Group Code: <code><?php echo htmlspecialchars($group['group_code']); ?></code> (permanent academic identifier)</div>
                </div>

                <div class="mb-3">
                    <label for="direct_new_group_name" class="form-label fw-bold text-dark small">
                        New Official Group Name <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control" id="direct_new_group_name" name="new_name" required maxlength="255" placeholder="Enter updated official group name">
                </div>

                <div class="mb-3">
                    <label for="direct_group_rename_reason" class="form-label fw-bold text-dark small">
                        Reason for Change <span class="text-danger">* (Mandatory)</span>
                    </label>
                    <textarea class="form-control" id="direct_group_rename_reason" name="reason" rows="3" required placeholder="Provide mandatory explanation/justification for renaming this group..."></textarea>
                    <div class="form-text small text-muted">A mandatory reason is required for permanent academic audit records.</div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn <?php echo ($user['role'] === 'admin') ? 'btn-dark' : 'btn-primary'; ?> btn-sm px-4 fw-bold">
                    <i class="bi bi-check-lg me-1"></i> Save Group Name
                </button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($renameHistory)): ?>
<!-- Modal: Group Rename History -->
<div class="modal fade" id="groupRenameHistoryModal" tabindex="-1" aria-labelledby="groupRenameHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold" id="groupRenameHistoryModalLabel">
                    <i class="bi bi-clock-history me-2"></i> Permanent Group Name Change History
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle border mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Previous Name</th>
                                <th>New Name</th>
                                <th>Changed By</th>
                                <th>Role</th>
                                <th>Reason</th>
                                <th>Date (UTC)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($renameHistory as $rh): ?>
                                <tr>
                                    <td class="text-muted"><del><?php echo htmlspecialchars($rh['old_name']); ?></del></td>
                                    <td class="fw-bold text-primary"><?php echo htmlspecialchars($rh['new_name']); ?></td>
                                    <td class="small fw-semibold"><?php echo htmlspecialchars($rh['changer_name']); ?></td>
                                    <td>
                                        <span class="badge bg-secondary-subtle text-secondary border small"><?php echo ucfirst($rh['changed_by_role']); ?></span>
                                    </td>
                                    <td class="small text-secondary" style="max-width: 250px;"><?php echo htmlspecialchars($rh['reason']); ?></td>
                                    <td class="small font-monospace"><?php echo date('M d, Y h:i A', strtotime($rh['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>


<?php require_once GRADTRACK_ROOT . '/views/supervisor/partials/group_deletion_modal.php'; ?>
