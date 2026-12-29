<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-4">
    <?php echo smart_back_button($baseUrl . '/admin/supervisors', ['class' => 'mb-3']); ?>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($supervisor['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
                <?php
                $statusClass = match ($supervisor['status']) {
                    'pending_email_verification' => 'badge-status-pending-verification',
                    'pending_admin_approval' => 'badge-status-pending-approval',
                    'active' => 'badge-status-active',
                    'rejected' => 'badge-status-rejected',
                    'suspended' => 'badge-status-suspended',
                    'offboarded' => 'badge-status-offboarded bg-dark text-white',
                    default => 'bg-secondary text-white'
                };
                ?>
                <span class="badge <?php echo $statusClass; ?> px-2 py-1">
                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $supervisor['status'])), ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
            <p class="text-secondary small mb-0 mt-1">
                Staff ID: <strong class="text-dark"><?php echo htmlspecialchars($supervisor['staff_code'], ENT_QUOTES, 'UTF-8'); ?></strong> · Registered on <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($supervisor['created_at'])), ENT_QUOTES, 'UTF-8'); ?>
                <?php if (!empty($supervisor['verified_at'])): ?>
                    · Admin Approved: <strong class="text-dark"><?php echo htmlspecialchars(date('M d, Y', strtotime($supervisor['verified_at'])), ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php endif; ?>
            </p>
        </div>

        <!-- Action Controls -->
        <div class="d-flex flex-wrap gap-2">
            <?php if ($supervisor['status'] === 'offboarded'): ?>
                <span class="badge bg-dark text-white px-3 py-2 d-flex align-items-center">
                    <i class="bi bi-person-x-fill me-1 text-warning"></i> Faculty Offboarded (Records Preserved)
                </span>
            <?php elseif (in_array($supervisor['status'], ['pending_admin_approval', 'pending_email_verification', 'rejected'], true)): ?>
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Confirm faculty credential verification and approve this Supervisor account?">
                    <?php echo Csrf::field(); ?>
                    <button type="submit" class="btn btn-success px-3">
                        <i class="bi bi-check-lg me-1"></i> Approve Supervisor
                    </button>
                </form>

                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this supervisor registration?">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="reason" value="Supervisor registration rejected by administrator.">
                    <button type="submit" class="btn btn-danger px-3">
                        <i class="bi bi-x-lg me-1"></i> Reject
                    </button>
                </form>
            <?php elseif ($supervisor['status'] === 'active'): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#transferClassModal">
                    <i class="bi bi-arrow-left-right me-1"></i> Transfer Class
                </button>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#offboardSupervisorModal">
                    <i class="bi bi-person-x me-1"></i> Offboard Supervisor
                </button>
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to suspend this supervisor account? Login access will be revoked immediately.">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="target_status" value="suspended">
                    <input type="hidden" name="reason" value="Administrative Suspension">
                    <button type="submit" class="btn btn-outline-warning">
                        <i class="bi bi-pause-circle me-1"></i> Suspend Supervisor
                    </button>
                </form>
            <?php elseif ($supervisor['status'] === 'suspended'): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#transferClassModal">
                    <i class="bi bi-arrow-left-right me-1"></i> Transfer Class
                </button>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#offboardSupervisorModal">
                    <i class="bi bi-person-x me-1"></i> Offboard Supervisor
                </button>
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this Supervisor account? Eligible students will regain access.">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="target_status" value="active">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-play-circle me-1"></i> Reactivate Supervisor
                    </button>
                </form>
                <button type="button" class="btn btn-danger" onclick="openAccountDeletionModal(<?php echo (int)$supervisor['id']; ?>, 'supervisor', '<?php echo htmlspecialchars(addslashes($supervisor['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($supervisor['email']), ENT_QUOTES, 'UTF-8'); ?>')">
                    <i class="bi bi-trash3-fill me-1"></i> Delete Permanently
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Offboarded Alert Banner if Account is Offboarded -->
<?php if ($supervisor['status'] === 'offboarded'): ?>
    <div class="alert alert-dark border-dark shadow-sm mb-4">
        <div class="d-flex align-items-start gap-3">
            <i class="bi bi-person-x-fill fs-2 text-warning flex-shrink-0"></i>
            <div class="flex-grow-1">
                <h5 class="alert-heading fw-bold mb-1">Supervisor Account Offboarded</h5>
                <p class="mb-2">
                    This faculty member has concluded their institutional appointment and is officially offboarded. Future logins and active sessions are terminated.
                    <strong>All completed classes, student project archives, proposal evaluations, and historical task submissions remain safely preserved under institutional policy.</strong>
                </p>
                <?php if (!empty($offboardingHistory)): ?>
                    <div class="bg-white border rounded p-2 text-dark small mb-0">
                        <div><strong>Offboarding Reason:</strong> <?php echo htmlspecialchars($offboardingHistory['reason'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php if (!empty($offboardingHistory['notes'])): ?>
                            <div class="mt-1"><strong>Administrative Notes:</strong> <?php echo nl2br(htmlspecialchars($offboardingHistory['notes'], ENT_QUOTES, 'UTF-8')); ?></div>
                        <?php endif; ?>
                        <div class="text-secondary mt-1 small">
                            Recorded by <strong><?php echo htmlspecialchars($offboardingHistory['admin_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></strong> on <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($offboardingHistory['offboarded_at'])), ENT_QUOTES, 'UTF-8'); ?> UTC
                            · Completed Classes: <strong><?php echo (int)$offboardingHistory['completed_classes_count']; ?></strong>
                            · Transferred Classes: <strong><?php echo (int)$offboardingHistory['transferred_classes_count']; ?></strong>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Suspension Alert Banner if Account is Suspended -->
<?php if ($supervisor['status'] === 'suspended'): ?>
    <div class="alert alert-danger border-danger shadow-sm mb-4">
        <div class="d-flex align-items-start gap-3">
            <i class="bi bi-exclamation-octagon-fill fs-2 text-danger"></i>
            <div class="flex-grow-1">
                <h5 class="alert-heading fw-bold mb-1">Supervisor Account Suspended</h5>
                <p class="mb-2">
                    This supervisor account is currently suspended. All students enrolled in this supervisor's active FYP classes are <strong>automatically blocked from logging in</strong> under the inherited suspension policy.
                </p>
                <?php if (!empty($supervisor['active_suspension'])): ?>
                    <div class="bg-white border border-danger-subtle rounded p-2 text-dark small mb-2">
                        <strong>Written Suspension Reason:</strong><br>
                        <?php echo nl2br(htmlspecialchars($supervisor['active_suspension']['suspension_reason'], ENT_QUOTES, 'UTF-8')); ?>
                        <div class="text-secondary mt-1 small">
                            Recorded by <strong><?php echo htmlspecialchars($supervisor['active_suspension']['suspended_by_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></strong> on <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($supervisor['active_suspension']['suspended_at'])), ENT_QUOTES, 'UTF-8'); ?> UTC
                        </div>
                    </div>
                <?php endif; ?>
                <p class="small text-muted mb-0">Clicking "Reactivate Supervisor" above will lift this suspension and automatically restore login access for eligible students.</p>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Summary Statistics Metrics -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-primary border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Total Classes</span>
            <span class="fs-4 fw-bold text-dark d-block mt-1"><?php echo (int)($academicSummary['metrics']['total_assigned_classes'] ?? $supervisor['total_classes'] ?? 0); ?></span>
            <span class="text-muted small">Assigned classes</span>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-warning border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Active Classes</span>
            <span class="fs-4 fw-bold text-warning d-block mt-1"><?php echo (int)($academicSummary['metrics']['active_classes_count'] ?? 0); ?></span>
            <span class="text-muted small">Ongoing supervision</span>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-secondary border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Completed Classes</span>
            <span class="fs-4 fw-bold text-secondary d-block mt-1"><?php echo (int)($academicSummary['metrics']['completed_classes_count'] ?? 0); ?></span>
            <span class="text-muted small">Historical archives</span>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-success border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Total Students</span>
            <span class="fs-4 fw-bold text-success d-block mt-1"><?php echo (int)($academicSummary['metrics']['total_students'] ?? $supervisor['total_linked_students'] ?? 0); ?></span>
            <span class="text-muted small">Enrolled students</span>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-info border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Total FYP Groups</span>
            <span class="fs-4 fw-bold text-info d-block mt-1"><?php echo (int)($academicSummary['metrics']['total_fyp_groups'] ?? $supervisor['total_groups'] ?? 0); ?></span>
            <span class="text-muted small">Project teams</span>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-danger border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Active Projects</span>
            <span class="fs-4 fw-bold text-danger d-block mt-1"><?php echo (int)($academicSummary['metrics']['active_projects_count'] ?? 0); ?></span>
            <span class="text-muted small">In-progress FYPs</span>
        </div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="gt-card p-3 border-start border-dark border-4 shadow-sm h-100">
            <span class="text-secondary small fw-semibold">Completed Projects</span>
            <span class="fs-4 fw-bold text-dark d-block mt-1"><?php echo (int)($academicSummary['metrics']['completed_projects_count'] ?? 0); ?></span>
            <span class="text-muted small">Finished projects</span>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Faculty Credentials Card -->
    <div class="col-lg-6">
        <div class="gt-card h-100 shadow-sm">
            <div class="gt-card-header fw-bold">
                <i class="bi bi-person-vcard me-1 text-primary"></i> Faculty Employee Credentials
            </div>
            <div class="p-4">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-secondary" style="width: 40%;">Staff / Employee ID:</td>
                        <td><strong class="text-dark font-monospace"><?php echo htmlspecialchars($supervisor['staff_code'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Full Name:</td>
                        <td><span class="text-dark fw-semibold"><?php echo htmlspecialchars($supervisor['name'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Academic Department:</td>
                        <td><?php echo htmlspecialchars($supervisor['department_name'] . ' (' . $supervisor['department_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Official Email:</td>
                        <td>
                            <a href="mailto:<?php echo htmlspecialchars($supervisor['email'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
                                <?php echo htmlspecialchars($supervisor['email'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Email Verified:</td>
                        <td>
                            <?php if (!empty($supervisor['email_verified_at'])): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <i class="bi bi-check-circle me-1"></i> Verified on <?php echo htmlspecialchars(date('M d, Y', strtotime($supervisor['email_verified_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                    <i class="bi bi-hourglass-split me-1"></i> Pending Verification
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-secondary">System Role:</td>
                        <td><span class="badge badge-role-supervisor text-uppercase px-2 py-1">Supervisor</span></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Administrative Verification Status Card -->
    <div class="col-lg-6">
        <div class="gt-card h-100 shadow-sm">
            <div class="gt-card-header fw-bold">
                <i class="bi bi-shield-check me-1 text-primary"></i> Verification &amp; Approval Status
            </div>
            <div class="p-4">
                <table class="table table-sm table-borderless mb-3">
                    <tr>
                        <td class="text-secondary" style="width: 40%;">Current Status:</td>
                        <td>
                            <span class="badge <?php echo $statusClass; ?> px-2 py-1">
                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $supervisor['status'])), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Verified By Admin:</td>
                        <td><?php echo htmlspecialchars($supervisor['verifier_name'] ?? 'Pending Review', ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Verification Timestamp:</td>
                        <td>
                            <?php echo !empty($supervisor['verified_at']) ? htmlspecialchars(date('M d, Y h:i A', strtotime($supervisor['verified_at'])), ENT_QUOTES, 'UTF-8') : '—'; ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Assigned Classes:</td>
                        <td>
                            <?php if (empty($supervisor['classes'])): ?>
                                <span class="text-muted small">No classes created yet</span>
                            <?php else: ?>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($supervisor['classes'] as $cls): ?>
                                        <span class="badge bg-light text-dark border font-monospace small">
                                            <?php echo htmlspecialchars($cls['class_code']); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <?php if (!empty($supervisor['verification_note'])): ?>
                    <div class="alert alert-danger border py-2 mb-0">
                        <strong class="d-block small">Rejection Feedback / Notes:</strong>
                        <p class="mb-0 small"><?php echo nl2br(htmlspecialchars($supervisor['verification_note'], ENT_QUOTES, 'UTF-8')); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
</div>

<!-- SECTION: Assigned Academic Classes & Supervision Directory -->
<div class="gt-card shadow-sm mb-4" id="academic-classes-card">
    <div class="gt-card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <div>
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-mortarboard-fill me-1 text-primary"></i> Assigned Academic Classes &amp; Projects
            </h5>
            <small class="text-secondary">Distinguishes ongoing academic responsibilities from completed historical supervision records.</small>
        </div>
        <div class="d-flex gap-2">
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                <?php echo (int)($academicSummary['metrics']['active_classes_count'] ?? 0); ?> Active Class<?php echo (int)($academicSummary['metrics']['active_classes_count'] ?? 0) === 1 ? '' : 'es'; ?>
            </span>
            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                <?php echo (int)($academicSummary['metrics']['completed_classes_count'] ?? 0); ?> Completed
            </span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Class Name &amp; Code</th>
                    <th>Program &amp; Session</th>
                    <th>Responsibility Status</th>
                    <th>Students</th>
                    <th>FYP Groups</th>
                    <th>Co-Supervisors</th>
                    <th class="text-end">Academic Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($academicSummary['primary_classes'])): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">
                            <i class="bi bi-folder2-open display-6 d-block mb-2 text-secondary"></i>
                            No primary academic classes currently assigned to this supervisor.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($academicSummary['primary_classes'] as $cl): ?>
                        <tr>
                            <td>
                                <strong class="text-dark d-block"><?php echo htmlspecialchars($cl['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="badge bg-light text-dark border font-monospace small"><?php echo htmlspecialchars($cl['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td class="small">
                                <div class="text-dark fw-semibold"><?php echo htmlspecialchars($cl['academic_program'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="text-muted"><?php echo htmlspecialchars($cl['academic_session'] . ' · ' . $cl['section'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td>
                                <?php if ($cl['is_active_responsibility']): ?>
                                    <span class="badge bg-warning text-dark px-2 py-1">
                                        <i class="bi bi-clock-history me-1"></i> Active Responsibility
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-secondary text-white px-2 py-1">
                                        <i class="bi bi-check-all me-1"></i> Completed (Historical)
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong class="text-dark"><?php echo (int)$cl['enrolled_count']; ?></strong> <span class="text-muted small">students</span>
                            </td>
                            <td class="small">
                                <div><strong class="text-dark"><?php echo (int)$cl['total_groups']; ?></strong> Total</div>
                                <div class="text-muted">
                                    <span class="text-danger fw-semibold"><?php echo (int)$cl['ongoing_groups']; ?> ongoing</span> · 
                                    <span class="text-success"><?php echo (int)$cl['completed_groups']; ?> completed</span>
                                </div>
                            </td>
                            <td class="small">
                                <?php if (empty($cl['co_supervisors'])): ?>
                                    <span class="text-muted">None</span>
                                <?php else: ?>
                                    <?php foreach ($cl['co_supervisors'] as $cs): ?>
                                        <div class="text-nowrap mb-1">
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                                <i class="bi bi-person-badge me-1"></i><?php echo htmlspecialchars($cs['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($cl['is_active_responsibility'] && $supervisor['status'] !== 'offboarded'): ?>
                                    <button type="button" class="btn btn-sm btn-primary px-3 shadow-sm" onclick="openTransferModalForClass(<?php echo (int)$cl['id']; ?>, '<?php echo htmlspecialchars(addslashes($cl['name'])); ?>')">
                                        <i class="bi bi-arrow-left-right me-1"></i> Transfer Class
                                    </button>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border">
                                        <i class="bi bi-shield-lock me-1"></i> Historically Preserved
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- SECTION: Co-Supervisor Class Assignments (If Any) -->
<?php if (!empty($academicSummary['co_supervisor_classes'])): ?>
    <div class="gt-card shadow-sm mb-4">
        <div class="gt-card-header d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-people me-1 text-primary"></i> Co-Supervisor Class Assignments
            </h5>
            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1">
                <?php echo count($academicSummary['co_supervisor_classes']); ?> Assignment<?php echo count($academicSummary['co_supervisor_classes']) === 1 ? '' : 's'; ?>
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Class Name &amp; Code</th>
                        <th>Academic Session</th>
                        <th>Primary Supervisor</th>
                        <th>Role Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($academicSummary['co_supervisor_classes'] as $csc): ?>
                        <tr>
                            <td>
                                <strong class="text-dark"><?php echo htmlspecialchars($csc['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="badge bg-light text-dark border font-monospace small ms-1"><?php echo htmlspecialchars($csc['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td><?php echo htmlspecialchars($csc['academic_session'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <strong class="text-dark"><?php echo htmlspecialchars($csc['primary_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </td>
                            <td>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <i class="bi bi-check-circle me-1"></i> Active Co-Supervisor
                                </span>
                            </td>
                            <td class="text-end">
                                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/remove-co-supervisor', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to remove this co-supervisor from the class?">
                                    <?php echo Csrf::field(); ?>
                                    <input type="hidden" name="class_id" value="<?php echo (int)$csc['class_id']; ?>">
                                    <input type="hidden" name="reason" value="Co-supervisor removed from class by administrator.">
                                    <button type="submit" class="btn btn-sm btn-outline-danger px-2" title="Remove Co-Supervisor">
                                        <i class="bi bi-person-x me-1"></i> Remove Co-Supervisor
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- SECTION: Co-Supervisor Removal History (Academic Accountability) -->
<?php if (!empty($coSupervisorRemovalHistory)): ?>
    <div class="gt-card shadow-sm mb-4">
        <div class="gt-card-header d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-clock-history me-1 text-danger"></i> Co-Supervisor Class Removal History
            </h5>
            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                <?php echo count($coSupervisorRemovalHistory); ?> Record<?php echo count($coSupervisorRemovalHistory) === 1 ? '' : 's'; ?>
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                <thead class="table-light text-secondary">
                    <tr>
                        <th>Class Name &amp; Code</th>
                        <th>Academic Session</th>
                        <th>Removed By</th>
                        <th>Role</th>
                        <th>Reason for Removal</th>
                        <th>Removed On</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($coSupervisorRemovalHistory as $hist): ?>
                        <tr>
                            <td>
                                <strong class="text-dark"><?php echo htmlspecialchars($hist['class_name'] ?? 'Class #' . $hist['class_id'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php if (!empty($hist['class_code'])): ?>
                                    <span class="badge bg-light text-dark border font-monospace small ms-1"><?php echo htmlspecialchars($hist['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($hist['academic_session'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <strong class="text-dark"><?php echo htmlspecialchars($hist['removed_by_name'] ?? 'User #' . $hist['removed_by_user_id'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">
                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $hist['removed_by_role'] ?? 'admin')), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="text-dark"><?php echo htmlspecialchars($hist['removal_reason'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td class="text-secondary small">
                                <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($hist['created_at'])), ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                            <td>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                    <?php echo htmlspecialchars(ucfirst($hist['new_status'] ?? 'revoked'), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- SECTION: Students Registered / Enrolled Through This Supervisor -->
<div class="gt-card shadow-sm mb-4" id="linked-students-card">
    <div class="gt-card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <div>
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-people-fill me-1 text-primary"></i> Students Registered / Enrolled Through This Supervisor
            </h5>
            <small class="text-secondary">All students associated with this supervisor's authorized classes and invitation links.</small>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1">
            <?php echo (int)($linkedStudents['total'] ?? 0); ?> Student<?php echo (int)($linkedStudents['total'] ?? 0) === 1 ? '' : 's'; ?>
        </span>
    </div>

    <div class="p-4">
        <!-- Filter Bar -->
        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'], ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 mb-4">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by name, roll no, email, class, group..." value="<?php echo htmlspecialchars($studentFilters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="col-md-2">
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">All Classes</option>
                    <?php if (!empty($supervisor['classes'])): ?>
                        <?php foreach ($supervisor['classes'] as $cls): ?>
                            <option value="<?php echo (int)$cls['id']; ?>" <?php echo ((string)($studentFilters['class_id'] ?? '') === (string)$cls['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cls['class_code'] . ' — ' . $cls['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All Departments</option>
                    <?php if (!empty($departments)): ?>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo (int)$dept['id']; ?>" <?php echo ((string)($studentFilters['department_id'] ?? '') === (string)$dept['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="enrollment_status" class="form-select form-select-sm">
                    <option value="">All Enrollments</option>
                    <option value="approved" <?php echo (($studentFilters['enrollment_status'] ?? '') === 'approved') ? 'selected' : ''; ?>>Approved</option>
                    <option value="pending" <?php echo (($studentFilters['enrollment_status'] ?? '') === 'pending') ? 'selected' : ''; ?>>Pending</option>
                    <option value="rejected" <?php echo (($studentFilters['enrollment_status'] ?? '') === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="account_status" class="form-select form-select-sm">
                    <option value="">All Account Statuses</option>
                    <option value="active" <?php echo (($studentFilters['account_status'] ?? '') === 'active') ? 'selected' : ''; ?>>Active</option>
                    <option value="pending_admin_approval" <?php echo (($studentFilters['account_status'] ?? '') === 'pending_admin_approval') ? 'selected' : ''; ?>>Pending Approval</option>
                    <option value="pending_email_verification" <?php echo (($studentFilters['account_status'] ?? '') === 'pending_email_verification') ? 'selected' : ''; ?>>Pending Verification</option>
                    <option value="suspended" <?php echo (($studentFilters['account_status'] ?? '') === 'suspended') ? 'selected' : ''; ?>>Suspended</option>
                    <option value="rejected" <?php echo (($studentFilters['account_status'] ?? '') === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100" title="Apply Filters">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>

        <!-- Students Table -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Student Name</th>
                        <th>Roll Number</th>
                        <th>Email Address</th>
                        <th>Department</th>
                        <th>Class</th>
                        <th>FYP Group</th>
                        <th>Group Leader</th>
                        <th>Enrollment Date</th>
                        <th>Enrollment Status</th>
                        <th>Account Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($linkedStudents['items'])): ?>
                        <tr>
                            <td colspan="11" class="text-center py-5 text-muted">
                                <i class="bi bi-people fs-2 d-block mb-2 text-secondary opacity-50"></i>
                                <span class="fw-semibold">No students found for this supervisor under current filters.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($linkedStudents['items'] as $stu): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-dark d-block"><?php echo htmlspecialchars($stu['student_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td>
                                    <code class="text-dark fw-bold"><?php echo htmlspecialchars($stu['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></code>
                                </td>
                                <td class="small text-secondary font-monospace">
                                    <?php echo htmlspecialchars($stu['student_email'], ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td class="small text-secondary">
                                    <?php echo htmlspecialchars($stu['department_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border font-monospace">
                                        <?php echo htmlspecialchars($stu['class_code'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($stu['group_code'])): ?>
                                        <span class="badge bg-light text-primary border font-monospace">
                                            <?php echo htmlspecialchars($stu['group_code']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">No Group</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($stu['is_group_leader'])): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                            <i class="bi bi-star-fill text-warning me-1"></i> Leader
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Member</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted font-monospace">
                                    <?php echo !empty($stu['enrollment_date']) ? htmlspecialchars(date('M d, Y', strtotime($stu['enrollment_date'])), ENT_QUOTES, 'UTF-8') : '—'; ?>
                                </td>
                                <td>
                                    <?php if ($stu['enrollment_status'] === 'approved'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Approved</span>
                                    <?php elseif ($stu['enrollment_status'] === 'pending'): ?>
                                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Pending</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Rejected</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($stu['effective_account_status'] === 'suspended_admin'): ?>
                                        <span class="badge bg-danger text-white">Suspended (Admin)</span>
                                    <?php elseif ($stu['effective_account_status'] === 'suspended_supervisor'): ?>
                                        <span class="badge bg-warning text-dark">Suspended (Supervisor)</span>
                                    <?php elseif ($stu['user_account_status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $stu['user_account_status']))); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $stu['student_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm py-1 px-2" title="View Full Student Record">
                                            <i class="bi bi-eye"></i> View
                                        </a>
                                        <?php if ($stu['user_account_status'] === 'active' && empty($stu['active_suspension_id'])): ?>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $stu['student_id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to suspend this student account?">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="target_status" value="suspended">
                                                <input type="hidden" name="reason" value="Administrative Suspension">
                                                <button type="submit" class="btn btn-outline-warning btn-sm py-1 px-2" title="Suspend Student">
                                                    <i class="bi bi-pause"></i>
                                                </button>
                                            </form>
                                        <?php elseif ($stu['user_account_status'] === 'suspended' || !empty($stu['active_suspension_id'])): ?>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $stu['student_id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this student account?">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="target_status" value="active">
                                                <button type="submit" class="btn btn-outline-success btn-sm py-1 px-2" title="Reactivate Student">
                                                    <i class="bi bi-play"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls -->
        <?php if (($linkedStudents['total_pages'] ?? 1) > 1): ?>
            <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                <span class="text-secondary small">
                    Showing page <?php echo (int)$linkedStudents['page']; ?> of <?php echo (int)$linkedStudents['total_pages']; ?>
                </span>
                <nav aria-label="Student pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <?php for ($p = 1; $p <= $linkedStudents['total_pages']; $p++): ?>
                            <?php
                            $queryParams = array_merge($studentFilters, ['page' => $p]);
                            $pageUrl = $baseUrl . '/admin/supervisors/' . $supervisor['id'] . '?' . http_build_query($queryParams);
                            ?>
                            <li class="page-item <?php echo $p === (int)$linkedStudents['page'] ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $p; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Academic Cohort Scopes Card -->
<div class="gt-card shadow-sm mb-4" id="scopes-card">
    <div class="gt-card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-check me-1 text-primary"></i> Authorized Academic Cohort Scopes</span>
        <span class="badge bg-light text-dark border"><?php echo count($supervisor['scopes'] ?? []); ?> Authorized</span>
    </div>
    <div class="p-4">
        <p class="text-secondary small mb-3">
            Supervisors can only create and manage classes within academic cohorts explicitly authorized by the Admin.
        </p>

        <!-- Currently Assigned Scopes Table -->
        <div class="table-responsive mb-4">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Academic Cohort</th>
                        <th>Department</th>
                        <th>Academic Year</th>
                        <th>Authorized By</th>
                        <th>Date Granted</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($supervisor['scopes'])): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted small">
                                <i class="bi bi-shield-slash fs-4 d-block mb-1 text-secondary"></i>
                                No academic scopes currently assigned. This supervisor cannot create any classes until a scope is granted below.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($supervisor['scopes'] as $sc): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-dark"><?php echo htmlspecialchars($sc['cohort_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="badge bg-light text-secondary border font-monospace ms-1"><?php echo htmlspecialchars($sc['academic_year'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td><?php echo htmlspecialchars($sc['department_name'] . ' (' . $sc['department_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="font-monospace"><?php echo htmlspecialchars($sc['academic_year'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="small text-secondary"><?php echo htmlspecialchars($sc['granted_by_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="small text-muted font-monospace"><?php echo htmlspecialchars(substr($sc['created_at'], 0, 10), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="text-end">
                                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/scopes/' . $sc['cohort_id'] . '/revoke', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="<?php echo htmlspecialchars('Revoke scope for ' . ($sc['cohort_label'] ?? '') . ' from this supervisor?', ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo Csrf::field(); ?>
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="bi bi-trash3 me-1"></i> Revoke Scope
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Assign Scope Form -->
        <div class="border rounded p-3 bg-light">
            <h6 class="fw-bold text-dark mb-2">Authorize New Cohort Scope</h6>
            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/scopes/assign', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="row g-2 align-items-center">
                <?php echo Csrf::field(); ?>
                <div class="col-md-9">
                    <select name="cohort_id" class="form-select" required>
                        <option value="">-- Choose Academic Cohort to Grant --</option>
                        <?php foreach ($allCohorts as $ac): ?>
                            <option value="<?php echo (int)$ac['id']; ?>">
                                <?php echo htmlspecialchars($ac['label'] . ' — ' . $ac['department_name'] . ' [' . $ac['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-circle me-1"></i> Grant Scope
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Supervisor Account Audit Trail -->
<div class="gt-card shadow-sm mb-4">
    <div class="gt-card-header fw-bold">
        <i class="bi bi-journal-text me-1 text-primary"></i> Account Activity &amp; Audit Logs
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Action</th>
                    <th>Change Summary</th>
                    <th>IP Address</th>
                    <th class="text-end">Timestamp</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($supervisor['audit_logs'])): ?>
                    <tr>
                        <td colspan="4" class="text-center py-4 text-muted small">No audit log records recorded yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($supervisor['audit_logs'] as $log): ?>
                        <tr>
                            <td>
                                <span class="badge bg-light text-dark border font-monospace">
                                    <?php echo htmlspecialchars($log['action'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td class="small text-secondary font-monospace">
                                <?php echo htmlspecialchars($log['change_summary_json'], ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                            <td class="small text-muted font-monospace"><?php echo htmlspecialchars($log['ip_address'] ?? '127.0.0.1', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-end text-muted small"><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($log['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Supervisor Class Transfer & Academic Handover History -->
<div class="gt-card shadow-sm mb-4">
    <div class="gt-card-header d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-clock-history me-1 text-primary"></i> Academic Class Transfer &amp; Handover History
            </h5>
            <small class="text-secondary">Official institutional audit trail of all academic class reassignments involving this supervisor.</small>
        </div>
        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
            <?php echo count($transferHistory ?? []); ?> Transfer Record<?php echo count($transferHistory ?? []) === 1 ? '' : 's'; ?>
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Class Name &amp; Code</th>
                    <th>Transfer Flow</th>
                    <th>Counterpart Faculty</th>
                    <th>Reason</th>
                    <th>Effective Date</th>
                    <th>Transferred By</th>
                    <th class="text-end">Recorded On</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transferHistory)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted small">
                            <i class="bi bi-arrow-left-right fs-4 d-block mb-1 text-secondary"></i>
                            No academic class transfers recorded for this supervisor.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transferHistory as $th): ?>
                        <?php
                        $isOutgoing = ((int)$th['previous_supervisor_id'] === (int)$supervisor['id']);
                        ?>
                        <tr>
                            <td>
                                <strong class="text-dark d-block"><?php echo htmlspecialchars($th['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="badge bg-light text-dark border font-monospace small"><?php echo htmlspecialchars($th['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td>
                                <?php if ($isOutgoing): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                        <i class="bi bi-box-arrow-right me-1"></i> Transferred Out
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="bi bi-box-arrow-in-left me-1"></i> Received Transfer
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isOutgoing): ?>
                                    <span class="text-secondary small d-block">Handed over to:</span>
                                    <strong class="text-dark"><?php echo htmlspecialchars($th['new_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php else: ?>
                                    <span class="text-secondary small d-block">Received from:</span>
                                    <strong class="text-dark"><?php echo htmlspecialchars($th['previous_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-dark fw-semibold small d-block"><?php echo htmlspecialchars($th['transfer_reason'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if (!empty($th['transfer_notes'])): ?>
                                    <span class="text-muted small"><?php echo htmlspecialchars($th['transfer_notes'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="font-monospace small"><?php echo htmlspecialchars($th['effective_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="small text-secondary"><?php echo htmlspecialchars($th['admin_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-end text-muted small font-monospace"><?php echo htmlspecialchars(substr($th['created_at'], 0, 16), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Transfer Academic Class (Admin Only) -->
<div class="modal fade" id="transferClassModal" tabindex="-1" aria-labelledby="transferClassModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/transfer-class', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content">
            <?php echo Csrf::field(); ?>
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="transferClassModalLabel">
                    <i class="bi bi-arrow-left-right me-2"></i> Transfer Academic Class to Another Supervisor
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-info small d-flex align-items-start gap-2 mb-3">
                    <i class="bi bi-shield-check fs-5 text-primary flex-shrink-0"></i>
                    <div>
                        <strong>Academic Data Preservation Guarantee:</strong>
                        Transferring an academic class transfers supervisory responsibility and refreshes future student enrollment invitation links.
                        All student accounts, project proposals, approved plans, weekly tasks, submissions, grades, and chat histories remain <strong>100% active and unchanged</strong>.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="transfer_class_select" class="form-label fw-bold">Select Class to Transfer <span class="text-danger">*</span></label>
                    <select class="form-select" id="transfer_class_select" name="class_id" required>
                        <option value="">-- Choose Class Assigned to <?php echo htmlspecialchars($supervisor['name']); ?> --</option>
                        <?php if (!empty($academicSummary['primary_classes'])): ?>
                            <?php foreach ($academicSummary['primary_classes'] as $cl): ?>
                                <option value="<?php echo (int)$cl['id']; ?>" <?php echo $cl['is_active_responsibility'] ? '' : 'class="text-muted"'; ?>>
                                    <?php echo htmlspecialchars($cl['name'] . ' (' . $cl['class_code'] . ') — ' . ($cl['is_active_responsibility'] ? 'Active: ' . $cl['ongoing_groups'] . ' Ongoing Project(s)' : 'Completed / Archived')); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="new_supervisor_select" class="form-label fw-bold">New Primary Supervisor <span class="text-danger">*</span></label>
                    <select class="form-select" id="new_supervisor_select" name="new_supervisor_id" required>
                        <option value="">-- Choose Eligible Active Supervisor --</option>
                        <?php if (!empty($eligibleSupervisors)): ?>
                            <?php foreach ($eligibleSupervisors as $es): ?>
                                <option value="<?php echo (int)$es['id']; ?>">
                                    <?php echo htmlspecialchars($es['name'] . ' (' . ($es['staff_code'] ?? $es['email']) . ' — ' . $es['department_name'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <div class="form-text small text-muted">
                        Existing active Co-Supervisors on the class can be selected here to promote them directly to Primary Supervisor.
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="transfer_reason" class="form-label fw-bold">Transfer Reason <span class="text-danger">*</span></label>
                        <select class="form-select" id="transfer_reason" name="transfer_reason" required>
                            <option value="Supervisor Resignation">Supervisor Resignation</option>
                            <option value="Supervisor Retirement">Supervisor Retirement</option>
                            <option value="Faculty Workload Reallocation">Faculty Workload Reallocation</option>
                            <option value="Leave of Absence">Leave of Absence</option>
                            <option value="Institutional Transfer">Institutional Transfer</option>
                            <option value="Administrative Reassignment">Administrative Reassignment</option>
                            <option value="Other">Other Institutional Reason</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="effective_date" class="form-label fw-bold">Effective Transfer Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="effective_date" name="effective_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>

                <div class="mb-2">
                    <label for="transfer_notes" class="form-label fw-semibold">Administrative Transfer Notes (Optional)</label>
                    <textarea class="form-control" id="transfer_notes" name="transfer_notes" rows="3" placeholder="Add any relevant handover instructions, accreditation notes, or administrative context..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-arrow-left-right me-1"></i> Confirm &amp; Execute Transfer
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Offboard Supervisor (Admin Only) -->
<div class="modal fade" id="offboardSupervisorModal" tabindex="-1" aria-labelledby="offboardSupervisorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors/' . $supervisor['id'] . '/offboard', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content" data-confirm="Are you sure you want to offboard this supervisor? All active classes must be reassigned and login access will be terminated.">
            <?php echo Csrf::field(); ?>
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold" id="offboardSupervisorModalLabel">
                    <i class="bi bi-person-x-fill me-2 text-warning"></i> Offboard Supervisor (Institutional Departure)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-3">
                    Offboarding is used when a Supervisor permanently leaves the university (e.g. resignation, retirement, or transfer).
                    <strong>Removing a Supervisor will NEVER delete student accounts, classes, projects, proposals, submissions, tasks, reports, or historical academic records.</strong>
                </p>

                <!-- Academic Responsibility Status Summary -->
                <div class="card bg-light border mb-4">
                    <div class="card-body p-3">
                        <h6 class="fw-bold text-dark mb-2"><i class="bi bi-clipboard-check-fill me-1 text-primary"></i> Academic Responsibilities Status:</h6>
                        <div class="row g-2 text-center small">
                            <div class="col-6 col-md-3">
                                <div class="border rounded bg-white p-2">
                                    <div class="fs-5 fw-bold text-warning"><?php echo (int)($academicSummary['metrics']['active_classes_count'] ?? 0); ?></div>
                                    <div class="text-secondary small">Active Classes</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded bg-white p-2">
                                    <div class="fs-5 fw-bold text-secondary"><?php echo (int)($academicSummary['metrics']['completed_classes_count'] ?? 0); ?></div>
                                    <div class="text-secondary small">Completed Classes</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded bg-white p-2">
                                    <div class="fs-5 fw-bold text-danger"><?php echo (int)($academicSummary['metrics']['active_projects_count'] ?? 0); ?></div>
                                    <div class="text-secondary small">Ongoing Projects</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded bg-white p-2">
                                    <div class="fs-5 fw-bold text-dark"><?php echo (int)($academicSummary['metrics']['co_supervisor_assignments_count'] ?? 0); ?></div>
                                    <div class="text-secondary small">Co-Supervisor Roles</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($academicSummary['offboarding_readiness']) && !$academicSummary['offboarding_readiness']['can_offboard']): ?>
                    <div class="alert alert-danger mb-3">
                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Class Transfer Required Before Supervisor Offboarding</div>
                        <?php foreach ($academicSummary['offboarding_readiness']['blocking_reasons'] as $br): ?>
                            <p class="mb-1 small"><?php echo htmlspecialchars($br, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endforeach; ?>
                        <div class="mt-3">
                            <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#transferClassModal">
                                <i class="bi bi-arrow-left-right me-1"></i> Transfer Active Classes Now &rarr;
                            </button>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success d-flex align-items-start gap-2 mb-3">
                        <i class="bi bi-check-circle-fill fs-5 text-success flex-shrink-0"></i>
                        <div>
                            <strong>Safe to Offboard:</strong> All active academic responsibilities have been successfully transferred or completed.
                            Historical records (completed classes, proposals, task evaluations, and progress reports) will remain permanently preserved under institutional policy.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="offboard_reason" class="form-label fw-bold">Offboarding Reason <span class="text-danger">*</span></label>
                        <select class="form-select" id="offboard_reason" name="offboard_reason" required>
                            <option value="Faculty Resignation">Faculty Resignation</option>
                            <option value="Faculty Retirement">Faculty Retirement</option>
                            <option value="Institutional Transfer / New Appointment">Institutional Transfer / New Appointment</option>
                            <option value="Contract Expiration">Contract Expiration</option>
                            <option value="Other">Other University Separation</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label for="offboard_notes" class="form-label fw-semibold">Offboarding &amp; Archiving Notes (Optional)</label>
                        <textarea class="form-control" id="offboard_notes" name="offboard_notes" rows="3" placeholder="Enter administrative notes, archiving references, or departing faculty contact info..."></textarea>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <?php if (!empty($academicSummary['offboarding_readiness']) && $academicSummary['offboarding_readiness']['can_offboard']): ?>
                    <button type="submit" class="btn btn-danger px-4" data-confirm="Confirm offboarding for this Supervisor? Login access will be terminated, and all historical academic records will be preserved.">
                        <i class="bi bi-person-x-fill me-1"></i> Confirm &amp; Offboard Supervisor
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-danger px-4" disabled title="Resolve active classes and co-supervisor assignments before offboarding">
                        <i class="bi bi-person-x-fill me-1"></i> Confirm &amp; Offboard Supervisor
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<script>
function openTransferModalForClass(classId, className) {
    var select = document.getElementById('transfer_class_select');
    if (select) {
        select.value = classId;
    }
    var modalEl = document.getElementById('transferClassModal');
    if (modalEl) {
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
}
</script>

<?php require_once GRADTRACK_ROOT . '/views/admin/partials/account_deletion_modal.php'; ?>
