<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/supervisor/academics'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold text-dark mb-0">Supervisor Students Management</h2>
        <p class="text-secondary small mb-0 mt-1">
            Oversee, filter, and manage student enrollment and account standing across your authorized FYP classes.
        </p>
    </div>
</div>

<!-- KPI Dashboard Statistics -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students?status=all', ENT_QUOTES, 'UTF-8'); ?>" class="gt-card gt-card-clickable p-3 border-start border-primary border-4 shadow-sm" title="View all linked students">
            <span class="text-secondary small fw-semibold text-truncate d-block">Total Linked</span>
            <span class="fs-3 fw-bold text-dark d-block mt-1"><?php echo (int)($stats['total_linked_students'] ?? 0); ?></span>
            <span class="text-muted small">All linked students &rarr;</span>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students?status=active', ENT_QUOTES, 'UTF-8'); ?>" class="gt-card gt-card-clickable p-3 border-start border-success border-4 shadow-sm" title="Filter active students in normal standing">
            <span class="text-secondary small fw-semibold text-truncate d-block">Active Students</span>
            <span class="fs-3 fw-bold text-success d-block mt-1"><?php echo (int)($stats['active_students'] ?? 0); ?></span>
            <span class="text-muted small">Normal standing &rarr;</span>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students?status=pending', ENT_QUOTES, 'UTF-8'); ?>" class="gt-card gt-card-clickable p-3 border-start border-warning border-4 shadow-sm" title="Filter pending student enrollments">
            <span class="text-secondary small fw-semibold text-truncate d-block">Pending</span>
            <span class="fs-3 fw-bold text-warning d-block mt-1"><?php echo (int)($stats['pending_enrollments'] ?? 0); ?></span>
            <span class="text-muted small">Awaiting review &rarr;</span>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students?status=suspended', ENT_QUOTES, 'UTF-8'); ?>" class="gt-card gt-card-clickable p-3 border-start border-danger border-4 shadow-sm" title="Filter suspended students">
            <span class="text-secondary small fw-semibold text-truncate d-block">Suspended</span>
            <span class="fs-3 fw-bold text-danger d-block mt-1"><?php echo (int)($stats['suspended_students'] ?? 0); ?></span>
            <span class="text-muted small">Access blocked &rarr;</span>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="gt-card gt-card-clickable p-3 border-start border-info border-4 shadow-sm" title="Open academic classes directory">
            <span class="text-secondary small fw-semibold text-truncate d-block">Total Classes</span>
            <span class="fs-3 fw-bold text-info d-block mt-1"><?php echo (int)($stats['total_classes'] ?? 0); ?></span>
            <span class="text-muted small">Academic classes &rarr;</span>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="gt-card gt-card-clickable p-3 border-start border-secondary border-4 shadow-sm" title="Manage project teams across your classes">
            <span class="text-secondary small fw-semibold text-truncate d-block">FYP Groups</span>
            <span class="fs-3 fw-bold text-secondary d-block mt-1"><?php echo (int)($stats['total_fyp_groups'] ?? 0); ?></span>
            <span class="text-muted small">Project teams &rarr;</span>
        </a>
    </div>
</div>

<!-- Tabs: Student Directory vs Secondary Supervisors -->
<div class="gt-card shadow-sm mb-4">
    <div class="gt-card-header p-0 border-bottom">
        <ul class="nav nav-tabs border-0 px-3 pt-2" id="managementTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active fw-semibold" id="students-tab" data-bs-toggle="tab" data-bs-target="#students-pane" type="button" role="tab">
                    <i class="bi bi-people me-1"></i> Student Directory (<?php echo (int)($students['total'] ?? 0); ?>)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold text-indigo" id="supervisors-tab" data-bs-toggle="tab" data-bs-target="#supervisors-pane" type="button" role="tab">
                    <i class="bi bi-person-badge me-1"></i> Secondary Supervisors (<?php echo count($secondarySupervisors ?? []); ?>)
                </button>
            </li>
        </ul>
    </div>

    <div class="tab-content" id="managementTabsContent">
        <!-- TAB 1: Student Directory -->
        <div class="tab-pane fade show active p-4" id="students-pane" role="tabpanel">
            <!-- Filter Bar -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 mb-4">
                <div class="col-md-3">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by name, roll no, email..." value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="all" <?php echo (($filters['status'] ?? '') === 'all') ? 'selected' : ''; ?>>All Linked Students (Default)</option>
                        <option value="active" <?php echo (($filters['status'] ?? '') === 'active') ? 'selected' : ''; ?>>Active Students</option>
                        <option value="suspended" <?php echo (($filters['status'] ?? '') === 'suspended') ? 'selected' : ''; ?>>Suspended Students</option>
                        <option value="pending" <?php echo (($filters['status'] ?? '') === 'pending') ? 'selected' : ''; ?>>Pending Enrollments</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="class_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All My Classes</option>
                        <?php if (!empty($classes)): ?>
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?php echo (int)$cls['id']; ?>" <?php echo ((string)($filters['class_id'] ?? '') === (string)$cls['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cls['class_code'] . ' — ' . $cls['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="group_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All FYP Groups &amp; Solo</option>
                        <option value="solo" <?php echo (($filters['group_id'] ?? '') === 'solo') ? 'selected' : ''; ?>>Solo Members (No Group)</option>
                        <?php if (!empty($groups)): ?>
                            <?php foreach ($groups as $grp): ?>
                                <option value="<?php echo (int)$grp['id']; ?>" <?php echo ((string)($filters['group_id'] ?? '') === (string)$grp['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($grp['group_code'] . ' — ' . $grp['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100" title="Filter Students">
                        <i class="bi bi-funnel"></i>
                    </button>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </form>

            <!-- Students Table -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span class="text-secondary small">
                    Showing <strong><?php echo count($students['items'] ?? []); ?></strong> student record(s)
                </span>
                <?php echo gt_table_columns_btn('supervisor_students'); ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_students">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="student_name">Student Name</th>
                            <th data-gt-col="roll_no">Roll Number</th>
                            <th data-gt-col="email">Email</th>
                            <th data-gt-col="department">Department</th>
                            <th data-gt-col="class_name">Class Name</th>
                            <th data-gt-col="fyp_group">FYP Group</th>
                            <th data-gt-col="group_leader">Group Leader</th>
                            <th data-gt-col="registration_date">Registration Date</th>
                            <th data-gt-col="enrollment_status">Enrollment Status</th>
                            <th data-gt-col="account_status">Account Status</th>
                            <th class="text-end" data-gt-col="actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students['items'])): ?>
                            <tr>
                                <td colspan="11" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                                    <i class="bi bi-people fs-2 d-block mb-2 text-secondary opacity-50"></i>
                                    <span class="fw-semibold">No students found matching your criteria.</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($students['items'] as $stu): ?>
                                <?php
                                $isStudentSuspended = ($stu['effective_status'] === 'suspended_admin' || $stu['user_account_status'] === 'suspended' || !empty($stu['active_suspension_id']));
                                ?>
                                <tr data-student-id="<?php echo (int)$stu['student_id']; ?>">
                                    <td data-gt-col="student_name">
                                        <span class="fw-bold text-dark d-block">
                                            <?php echo htmlspecialchars($stu['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <span class="badge bg-danger text-white ms-1 student-suspended-badge" style="font-size: 0.72rem; <?php echo $isStudentSuspended ? '' : 'display:none;'; ?>" title="Account Suspended by Admin"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                                        </span>
                                    </td>
                                    <td data-gt-col="roll_no">
                                        <code class="text-dark fw-bold"><?php echo htmlspecialchars($stu['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></code>
                                    </td>
                                    <td class="small text-secondary font-monospace" data-gt-col="email">
                                        <?php echo htmlspecialchars($stu['student_email'], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td class="small text-secondary" data-gt-col="department">
                                        <?php echo htmlspecialchars($stu['department_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td data-gt-col="class_name">
                                        <span class="badge bg-light text-dark border font-monospace" title="<?php echo htmlspecialchars($stu['class_name']); ?>">
                                            <?php echo htmlspecialchars($stu['class_code'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="fyp_group">
                                        <?php if (!empty($stu['group_code'])): ?>
                                            <span class="badge bg-light text-primary border font-monospace">
                                                <?php echo htmlspecialchars($stu['group_code']); ?>
                                            </span>
                                            <?php if (!empty($stu['is_solo'])): ?>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle px-1" style="font-size: 0.68rem;">Solo</span>
                                            <?php endif; ?>
                                        <?php elseif (!empty($stu['is_solo'])): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1"><i class="bi bi-person-fill me-1"></i>Solo Project</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border px-2 py-1"><i class="bi bi-dash-circle me-1"></i>Ungrouped</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="group_leader">
                                        <?php if (!empty($stu['is_solo'])): ?>
                                            <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1">Solo Student</span>
                                        <?php elseif (!empty($stu['is_group_leader'])): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                <i class="bi bi-star-fill text-warning me-1"></i> Leader
                                            </span>
                                        <?php elseif (!empty($stu['group_code'])): ?>
                                            <span class="text-muted small">Member</span>
                                        <?php else: ?>
                                            <span class="text-secondary small fst-italic">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted font-monospace" data-gt-col="registration_date">
                                        <?php echo htmlspecialchars(date('M d, Y', strtotime($stu['registered_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td data-gt-col="enrollment_status">
                                        <?php if ($stu['enrollment_status'] === 'approved'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Approved</span>
                                        <?php elseif ($stu['enrollment_status'] === 'pending'): ?>
                                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Pending</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Rejected</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="account_status">
                                        <?php if ($isStudentSuspended): ?>
                                            <span class="badge bg-danger text-white" data-role="account-status-badge" title="Suspended by FYP Administrator"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                                        <?php elseif ($stu['effective_status'] === 'suspended_supervisor'): ?>
                                            <span class="badge bg-warning text-dark" data-role="account-status-badge" title="Suspended by Supervisor: <?php echo htmlspecialchars($stu['suspension_reason'] ?? ''); ?>">Suspended (Supervisor)</span>
                                        <?php elseif ($stu['user_account_status'] === 'active'): ?>
                                            <span class="badge bg-success" data-role="account-status-badge">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary" data-role="account-status-badge"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $stu['user_account_status']))); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end" data-gt-col="actions">
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <button type="button" class="btn btn-outline-primary btn-sm py-1 px-2" onclick="loadStudentModal(<?php echo (int)$stu['student_id']; ?>)" title="View Student Details">
                                                <i class="bi bi-eye me-1"></i> View Details
                                            </button>
                                            <?php $isRemovableStudent = $isStudentSuspended || in_array($stu['user_account_status'], ['rejected', 'offboarded'], true); ?>
                                            <?php if ($isStudentSuspended): ?>
                                                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/students/' . $stu['student_id'] . '/reactivate', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this student account?">
                                                    <?php echo Csrf::field(); ?>
                                                    <button type="submit" class="btn btn-sm btn-success py-1 px-2" title="Reactivate Student Account">
                                                        <i class="bi bi-play-circle me-1"></i> Reactivate
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($isRemovableStudent): ?>
                                                <button type="button" class="btn btn-sm btn-danger py-1 px-2" onclick="openAccountDeletionModal(<?php echo (int)$stu['student_id']; ?>, 'student', '<?php echo htmlspecialchars(addslashes($stu['student_name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($stu['student_email']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($baseUrl . '/supervisor/students/' . $stu['student_id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>', '<?php echo $stu['user_account_status']; ?>')" title="Permanently Delete Account from MySQL">
                                                    <i class="bi bi-trash3-fill me-1"></i> Permanently Delete
                                                </button>
                                            <?php endif; ?>
                                            <?php if (!$isRemovableStudent): ?>
                                                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/students/' . $stu['student_id'] . '/suspend', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to suspend this student account?">
                                                    <?php echo Csrf::field(); ?>
                                                    <input type="hidden" name="reason" value="Suspended by Primary Supervisor.">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning py-1 px-2" title="Suspend Student Account">
                                                        <i class="bi bi-pause-circle me-1"></i> Suspend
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

            <!-- Pagination -->
            <?php if (($students['total_pages'] ?? 1) > 1): ?>
                <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                    <span class="text-secondary small">
                        Showing page <?php echo (int)$students['page']; ?> of <?php echo (int)$students['total_pages']; ?>
                    </span>
                    <nav aria-label="Student pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <?php for ($p = 1; $p <= $students['total_pages']; $p++): ?>
                                <?php
                                $cleanFilters = array_filter($filters, fn($val) => $val !== '' && $val !== null);
                                $queryParams = array_merge($cleanFilters, ['page' => $p]);
                                $pageUrl = $baseUrl . '/supervisor/students?' . http_build_query($queryParams);
                                ?>
                                <li class="page-item <?php echo $p === (int)$students['page'] ? 'active' : ''; ?>">
                                    <a class="page-link" href="<?php echo htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $p; ?></a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>

        <!-- TAB 2: Secondary Supervisors Management -->
        <div class="tab-pane fade p-4" id="supervisors-pane" role="tabpanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-1"><i class="bi bi-person-badge text-indigo me-1"></i> Secondary Supervisors on Your Classes</h5>
                    <p class="text-secondary small mb-0">
                        As Primary Supervisor, you can manage and suspend/reactivate class-level access for Co-Supervisors on your classes.
                    </p>
                </div>
                <?php echo gt_table_columns_btn('supervisor_secondary_supervisors'); ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_secondary_supervisors">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="supervisor_name">Supervisor Full Name</th>
                            <th data-gt-col="staff_code">Staff Code</th>
                            <th data-gt-col="email">Email Address</th>
                            <th data-gt-col="department">Department</th>
                            <th data-gt-col="assigned_class">Assigned Class</th>
                            <th data-gt-col="primary_supervisor">Primary Supervisor</th>
                            <th data-gt-col="assignment_status">Assignment Status</th>
                            <th class="text-end" data-gt-col="actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($secondarySupervisors)): ?>
                            <tr>
                                <td colspan="8" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                                    <i class="bi bi-person-check fs-2 d-block mb-2 text-secondary opacity-50"></i>
                                    <span class="fw-semibold">No Secondary Supervisors currently assigned to your classes.</span>
                                    <p class="small text-muted mt-1">You can invite colleagues as Co-Supervisors directly from your Class Detail pages.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($secondarySupervisors as $sec): ?>
                                <tr>
                                    <td data-gt-col="supervisor_name">
                                        <span class="fw-bold text-dark d-block"><?php echo htmlspecialchars($sec['secondary_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td data-gt-col="staff_code">
                                        <code class="text-dark font-monospace"><?php echo htmlspecialchars($sec['staff_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></code>
                                    </td>
                                    <td class="small text-secondary font-monospace" data-gt-col="email">
                                        <?php echo htmlspecialchars($sec['secondary_supervisor_email'], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td class="small text-secondary" data-gt-col="department">
                                        <?php echo htmlspecialchars($sec['department_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td data-gt-col="assigned_class">
                                        <span class="badge bg-light text-dark border font-monospace">
                                            <?php echo htmlspecialchars($sec['class_code'] . ' — ' . $sec['class_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="small text-secondary fw-semibold" data-gt-col="primary_supervisor">
                                        <?php echo htmlspecialchars($sec['primary_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <?php
                                        $isCoSupSuspended = ($sec['assignment_status'] === 'suspended' || ($sec['user_status'] ?? '') === 'suspended');
                                    ?>
                                    <td data-gt-col="assignment_status">
                                        <?php if (!$isCoSupSuspended): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1" title="Suspension Reason: <?php echo htmlspecialchars($sec['suspension_reason'] ?? 'Suspended'); ?>">Suspended</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end" data-gt-col="actions">
                                        <?php if (!$isCoSupSuspended): ?>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $sec['class_id'] . '/supervisors/' . $sec['supervisor_id'] . '/suspend', ENT_QUOTES, 'UTF-8'); ?>?redirect=<?php echo urlencode($baseUrl . '/supervisor/students#supervisors-pane'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to suspend this co-supervisor class access?">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="reason" value="Class access suspended by primary supervisor.">
                                                <button type="submit" class="btn btn-outline-warning btn-sm py-1 px-2" title="Suspend Access">
                                                    <i class="bi bi-pause-circle me-1"></i> Suspend Access
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $sec['class_id'] . '/supervisors/' . $sec['supervisor_id'] . '/reactivate', ENT_QUOTES, 'UTF-8'); ?>?redirect=<?php echo urlencode($baseUrl . '/supervisor/students#supervisors-pane'); ?>" method="POST" class="d-inline" data-confirm="Reactivate Co-Supervisor access for <?php echo htmlspecialchars(addslashes($sec['secondary_supervisor_name']), ENT_QUOTES, 'UTF-8'); ?> on this class?">
                                                <?php echo Csrf::field(); ?>
                                                <button type="submit" class="btn btn-success btn-sm py-1 px-2" title="Reactivate Co-Supervisor Access">
                                                    <i class="bi bi-play-circle me-1"></i> Reactivate Access
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-danger btn-sm py-1 px-2" onclick="openAccountDeletionModal(<?php echo (int)$sec['supervisor_id']; ?>, 'co_supervisor', '<?php echo htmlspecialchars(addslashes($sec['secondary_supervisor_name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($sec['secondary_supervisor_email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $sec['class_id'] . '/supervisors/' . $sec['supervisor_id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>', 'suspended')" title="Permanently Delete Co-Supervisor Account from MySQL">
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
    </div>
</div>

<!-- Dynamic Student Details Modal -->
<div class="modal fade" id="studentDetailsModal" tabindex="-1" aria-labelledby="studentDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-dark" id="studentDetailsModalLabel">
                    <i class="bi bi-person-circle me-1 text-primary"></i> Student Profile &amp; Technical Skills
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="studentModalBody">
                <div class="text-center py-5 text-muted">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading student details...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function loadStudentModal(studentId) {
    const modalEl = document.getElementById('studentDetailsModal');
    const modalBody = document.getElementById('studentModalBody');
    const modal = new bootstrap.Modal(modalEl);
    
    modalBody.innerHTML = `
        <div class="text-center py-5 text-muted">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="small mt-2 mb-0">Loading student record...</p>
        </div>
    `;
    modal.show();

    fetch('<?php echo $baseUrl; ?>/supervisor/students/' + studentId + '?format=json', {
        headers: {
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (!data.success || !data.student) {
            modalBody.innerHTML = `<div class="alert alert-danger py-2 mb-0">${data.message || 'Failed to load student details.'}</div>`;
            return;
        }

        const s = data.student;
        let skillsHtml = '<span class="text-muted small">No technical skills recorded.</span>';
        if (s.skills && s.skills.length > 0) {
            skillsHtml = '<div class="d-flex flex-wrap gap-1">';
            s.skills.forEach(sk => {
                let badgeClass = 'bg-secondary-subtle text-secondary';
                if (sk.proficiency === 'advanced') badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                else if (sk.proficiency === 'intermediate') badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                skillsHtml += `<span class="badge ${badgeClass} px-2 py-1">${sk.name} (${sk.proficiency})</span>`;
            });
            skillsHtml += '</div>';
        }

        let suspensionHtml = '';
        if (s.active_suspension_id || s.account_status === 'suspended') {
            suspensionHtml = `
                <div class="alert alert-danger py-2 mb-3">
                    <strong class="d-block small"><i class="bi bi-exclamation-triangle-fill me-1"></i> Current Suspension:</strong>
                    <span class="small">${s.suspension_reason || 'Account suspended.'}</span>
                    <div class="text-muted small mt-1">Suspended by: ${s.suspended_by_name || 'Administrator'} on ${s.suspended_at || 'N/A'}</div>
                </div>
            `;
        }

        let requestNoteHtml = '';
        if (s.request_note) {
            requestNoteHtml = `
                <div class="col-12">
                    <div class="border rounded p-3 bg-white border-primary-subtle shadow-sm">
                        <h6 class="fw-bold mb-1 text-primary"><i class="bi bi-chat-left-text me-1"></i> Student's Request Note / Statement</h6>
                        <p class="small text-dark mb-0">${s.request_note}</p>
                    </div>
                </div>
            `;
        }

        modalBody.innerHTML = `
            ${suspensionHtml}
            <div class="row g-3">
                ${requestNoteHtml}
                <div class="col-md-6">
                    <div class="border rounded p-3 bg-light h-100">
                        <h6 class="fw-bold mb-2 text-dark"><i class="bi bi-person-vcard me-1 text-primary"></i> Academic Profile</h6>
                        <table class="table table-sm table-borderless mb-0">
                            <tr><td class="text-secondary" style="width: 40%;">Name:</td><td><strong>${s.name}</strong></td></tr>
                            <tr><td class="text-secondary">Roll Number:</td><td><code>${s.roll_no || 'N/A'}</code></td></tr>
                            <tr><td class="text-secondary">Email:</td><td><a href="mailto:${s.email}">${s.email}</a></td></tr>
                            <tr><td class="text-secondary">Department:</td><td>${s.department_name || 'N/A'}</td></tr>
                            <tr><td class="text-secondary">Account Status:</td><td><span class="badge bg-info-subtle text-info border">${s.account_status}</span></td></tr>
                        </table>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded p-3 bg-light h-100">
                        <h6 class="fw-bold mb-2 text-dark"><i class="bi bi-people me-1 text-primary"></i> FYP Class &amp; Group</h6>
                        <table class="table table-sm table-borderless mb-0">
                            <tr><td class="text-secondary" style="width: 40%;">Class:</td><td><strong>${s.class_code}</strong> — ${s.class_name}</td></tr>
                            <tr><td class="text-secondary">Enrollment:</td><td><span class="badge bg-success-subtle text-success border">${s.enrollment_status}</span></td></tr>
                            <tr><td class="text-secondary">FYP Group:</td><td>${s.group_code ? s.group_code + ' (' + s.group_name + ')' : '<span class="text-muted">None</span>'}</td></tr>
                            <tr><td class="text-secondary">Group Role:</td><td>${s.is_group_leader ? '<span class="badge bg-warning text-dark"><i class="bi bi-star-fill me-1"></i> Leader</span>' : '<span class="text-muted">Member</span>'}</td></tr>
                            <tr><td class="text-secondary">Enrolled Date:</td><td class="font-monospace small">${s.enrolled_at || '—'}</td></tr>
                        </table>
                    </div>
                </div>
                <div class="col-12">
                    <div class="border rounded p-3 bg-light">
                        <h6 class="fw-bold mb-2 text-dark"><i class="bi bi-code-slash me-1 text-primary"></i> Technical Skills &amp; Proficiencies</h6>
                        ${skillsHtml}
                    </div>
                </div>
            </div>
        `;
    })
    .catch(err => {
        modalBody.innerHTML = `<div class="alert alert-danger py-2 mb-0">Failed to load student details.</div>`;
    });
}

document.addEventListener('DOMContentLoaded', function() {
    if (window.location.hash === '#supervisors-pane') {
        const supTab = document.getElementById('supervisors-tab');
        if (supTab) {
            const tabTrigger = new bootstrap.Tab(supTab);
            tabTrigger.show();
        }
    }
});
</script>


<?php require_once GRADTRACK_ROOT . '/views/admin/partials/account_deletion_modal.php'; ?>
