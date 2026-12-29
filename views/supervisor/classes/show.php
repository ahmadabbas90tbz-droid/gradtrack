<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$isPrimarySupervisor = isset($isPrimarySupervisor)
    ? (bool)$isPrimarySupervisor
    : \App\Services\ClassService::isPrimarySupervisorOfClass((int)($user['id'] ?? 0), (int)$class['id']);
?>

<!-- Header Navigation -->
<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/supervisor/classes'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
            <?php if ($isPrimarySupervisor): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                    <i class="bi bi-star-fill me-1"></i>Primary Supervisor
                </span>
            <?php else: ?>
                <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle px-2 py-1">
                    <i class="bi bi-person-badge me-1"></i>Co-Supervisor
                </span>
            <?php endif; ?>
            <?php if ($class['status'] === 'active'): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Active</span>
            <?php else: ?>
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">Archived</span>
            <?php endif; ?>
        </div>
        <p class="text-secondary small mb-0 mt-1">
            <?php echo htmlspecialchars($class['department_name'] . ' (' . $class['department_code'] . ') — ' . $class['academic_program'] . ' • ' . $class['semester'] . ' • ' . $class['academic_session'] . ' (' . $class['section'] . ')', ENT_QUOTES, 'UTF-8'); ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/edit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-pencil me-1"></i> Edit Class
        </a>
        <?php if ($class['status'] === 'active'): ?>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/groups/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm shadow-sm">
                <i class="bi bi-people-fill me-1"></i> Form FYP Group
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Metrics Cards (Clickable) -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-primary border-4 shadow-sm gt-kpi-clickable" 
             onclick="switchClassTab('students-tab')" 
             role="button" 
             tabindex="0"
             title="Click to view Approved Students roster">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-secondary small fw-semibold">Approved Students</span>
                <i class="bi bi-people text-primary opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-dark d-block mb-1"><?php echo count($students); ?></span>
            <div class="d-flex justify-content-between align-items-center text-muted small">
                <?php
                $classSuspendedCount = 0;
                foreach ($students as $csStu) {
                    if (!empty($csStu['is_suspended'])) $classSuspendedCount++;
                }
                ?>
                <?php if ($classSuspendedCount > 0): ?>
                    <span class="text-danger fw-semibold"><i class="bi bi-shield-x me-1"></i><?php echo $classSuspendedCount; ?> Suspended</span>
                <?php else: ?>
                    <span>Active class members</span>
                <?php endif; ?>
                <span class="text-primary fw-bold small">View &rarr;</span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-warning border-4 shadow-sm gt-kpi-clickable" 
             onclick="switchClassTab('pending-tab')" 
             role="button" 
             tabindex="0"
             title="Click to view Pending Enrollments">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-secondary small fw-semibold">Pending Enrollments</span>
                <i class="bi bi-clock-history text-warning opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-warning d-block mb-1"><?php echo (int)($pendingEnrollmentCount ?? count($pendingEnrollments ?? [])); ?></span>
            <div class="d-flex justify-content-between align-items-center text-muted small">
                <span>Click to review &amp; accept</span>
                <span class="text-warning fw-bold small">Review &rarr;</span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-success border-4 shadow-sm gt-kpi-clickable" 
             onclick="switchClassTab('groups-tab')" 
             role="button" 
             tabindex="0"
             title="Click to view FYP Groups">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-secondary small fw-semibold">Total FYP Groups</span>
                <i class="bi bi-collection text-success opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-success d-block mb-1"><?php echo count($groups); ?></span>
            <div class="d-flex justify-content-between align-items-center text-muted small">
                <span>Formed in this class</span>
                <span class="text-success fw-bold small">View &rarr;</span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="gt-card p-3 border-start border-info border-4 shadow-sm gt-kpi-clickable" 
             onclick="switchClassTab('supervisors-tab')" 
             role="button" 
             tabindex="0"
             title="Click to view Class Supervisors">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-secondary small fw-semibold">Class Supervisors</span>
                <i class="bi bi-person-badge text-info opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-info d-block mb-1"><?php echo count($classSupervisors ?? [1]); ?></span>
            <div class="d-flex justify-content-between align-items-center text-muted small">
                <span>Faculty teaching team</span>
                <span class="text-info fw-bold small">View &rarr;</span>
            </div>
        </div>
    </div>
</div>

<!-- Dual Invitation Management Cards (Students & Co-Supervisors) -->
<div class="row g-3 mb-4">
    <!-- 1. Student Joining Link Card -->
    <div class="col-lg-6">
        <div class="gt-card p-4 h-100 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <div>
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="bi bi-mortarboard me-1 text-primary"></i> Student Class-Joining Link
                    </h5>
                    <p class="text-secondary small mb-0">Share with students to automatically assign them to this class.</p>
                </div>
                <div class="d-flex gap-1">
                    <?php if (!empty($invitation) && (int)$invitation['is_active'] === 1): ?>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/invitations/deactivate', ENT_QUOTES, 'UTF-8'); ?>" method="POST" data-confirm="Deactivate student invitation link?">
                            <?php echo Csrf::field(); ?>
                            <input type="hidden" name="invitation_id" value="<?php echo (int)$invitation['id']; ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Deactivate Link">
                                <i class="bi bi-x-circle"></i>
                            </button>
                        </form>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#regenerateStudentInviteModal">
                        <i class="bi bi-arrow-repeat me-1"></i> <?php echo !empty($invitation) ? 'Regenerate' : 'Generate'; ?>
                    </button>
                </div>
            </div>

            <?php if (!empty($invitation) && (int)$invitation['is_active'] === 1): ?>
                <div class="input-group mb-2">
                    <span class="input-group-text bg-light"><i class="bi bi-link"></i></span>
                    <input type="text" class="form-control font-monospace form-control-sm" id="studentInviteInput" value="<?php echo htmlspecialchars($invitation['join_url'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                    <button class="btn btn-primary btn-sm" type="button" id="copyStudentInviteBtn" onclick="copyInviteLink('studentInviteInput', 'copyStudentInviteBtn')">
                        <i class="bi bi-clipboard me-1"></i> Copy Link
                    </button>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center text-muted small">
                    <span class="badge bg-success-subtle text-success">Active Student Link</span>
                    <span><strong>Token:</strong> <code><?php echo htmlspecialchars($invitation['token'], ENT_QUOTES, 'UTF-8'); ?></code></span>
                    <?php if (!empty($invitation['expires_at'])): ?>
                        <span>Expires: <?php echo htmlspecialchars($invitation['expires_at'], ENT_QUOTES, 'UTF-8'); ?> UTC</span>
                    <?php else: ?>
                        <span>Does not expire</span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-warning mb-0 py-2 d-flex align-items-center justify-content-between">
                    <small><i class="bi bi-exclamation-triangle-fill me-1"></i> No active student invitation link.</small>
                    <button type="button" class="btn btn-warning btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#regenerateStudentInviteModal"><i class="bi bi-magic me-1" aria-hidden="true"></i>Generate Now</button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 2. Co-Supervisor Invitation & Collaboration Card -->
    <div class="col-lg-6">
        <div class="gt-card p-4 h-100 shadow-sm border-start border-indigo border-4 d-flex flex-column justify-content-between">
            <div>
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="bi bi-person-badge me-1 text-indigo"></i> Co-Supervisor Collaboration
                        </h5>
                        <p class="text-secondary small mb-0">Faculty supervisors collaborating on this academic class.</p>
                    </div>
                    <?php if ($isPrimarySupervisor): ?>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#addCoSupervisorEmailModal">
                                <i class="bi bi-person-plus-fill"></i> Add Co-Supervisor
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#regenerateSupervisorInviteModal" title="Advanced Options">
                                <i class="bi bi-gear"></i>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <?php
                $assignedCoSupervisors = array_values(array_filter($classSupervisors ?? [], function($cs) {
                    return ($cs['role'] ?? '') !== 'primary';
                }));
                $coSupervisorsCount = count($assignedCoSupervisors);
                ?>

                <!-- Assigned Co-Supervisors List -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-semibold text-secondary text-uppercase tracking-wider">
                            <i class="bi bi-people-fill me-1 text-indigo"></i> Assigned Co-Supervisors
                        </span>
                        <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle px-2">
                            <?php echo $coSupervisorsCount; ?> Co-Supervisor<?php echo $coSupervisorsCount === 1 ? '' : 's'; ?>
                        </span>
                    </div>

                    <?php if (!empty($assignedCoSupervisors)): ?>
                        <div class="d-flex flex-column gap-2" style="max-height: 230px; overflow-y: auto;">
                            <?php foreach ($assignedCoSupervisors as $cs): ?>
                                <?php
                                    $assignmentStatus = $cs['status'] ?? 'active';
                                    $assignBadgeClass = match($assignmentStatus) {
                                        'active' => 'bg-success-subtle text-success border border-success-subtle',
                                        'pending_approval' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                        'pending_invitation' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                        'suspended' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                        'revoked' => 'bg-secondary-subtle text-secondary border',
                                        default => 'bg-light text-secondary border'
                                    };
                                    $assignLabel = match($assignmentStatus) {
                                        'active' => 'Active',
                                        'pending_approval' => 'Pending Approval',
                                        'pending_invitation' => 'Pending Invitation',
                                        'suspended' => 'Suspended',
                                        'revoked' => 'Revoked',
                                        default => ucfirst($assignmentStatus)
                                    };
                                ?>
                                <div class="p-2 px-3 border rounded-3 bg-light d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar-sm rounded-circle bg-indigo-subtle text-indigo fw-bold d-inline-flex align-items-center justify-content-center" style="width: 34px; height: 34px; font-size: 0.85rem;">
                                            <?php echo strtoupper(substr($cs['name'] ?? 'S', 0, 1)); ?>
                                        </div>
                                        <div>
                                            <div class="fw-semibold text-dark small lh-sm">
                                                <?php echo htmlspecialchars($cs['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if ((int)$cs['supervisor_id'] === (int)($user['id'] ?? 0)): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size: 0.65rem;">You</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-muted small" style="font-size: 0.75rem;">
                                                <span><?php echo htmlspecialchars($cs['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if (!empty($cs['department_name'])): ?>
                                                    &bull; <span><?php echo htmlspecialchars($cs['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge <?php echo $assignBadgeClass; ?>" style="font-size: 0.72rem;">
                                            <?php echo htmlspecialchars($assignLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <?php if ($isPrimarySupervisor && in_array($assignmentStatus, ['active', 'suspended', 'pending_approval'], true)): ?>
                                            <button type="button" class="btn btn-outline-primary btn-sm px-2 py-0 d-inline-flex align-items-center gap-1 shadow-xs" style="font-size: 0.72rem; line-height: 1.5;" data-bs-toggle="modal" data-bs-target="#coSupPermModal_<?php echo (int)$cs['supervisor_id']; ?>" title="Configure Co-Supervisor Permissions">
                                                <i class="bi bi-sliders"></i>
                                                <span>Permissions</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="p-3 border rounded-3 bg-light text-center">
                            <i class="bi bi-person-x text-muted fs-4 d-block mb-1"></i>
                            <div class="small fw-semibold text-secondary mb-1">No Co-Supervisors Assigned</div>
                            <div class="text-muted small" style="font-size: 0.78rem;">
                                <?php if ($isPrimarySupervisor): ?>
                                    Use <strong>Add Co-Supervisor</strong> above or share the invitation link below to collaborate with faculty colleagues.
                                <?php else: ?>
                                    No additional Co-Supervisors are currently assigned to this class.
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Co-Supervisor Invitation Link Section (Primary Supervisor Only) -->
            <div class="pt-2 border-top mt-2">
                <?php if ($isPrimarySupervisor): ?>
                    <?php if (!empty($supervisorInvitation) && (int)$supervisorInvitation['is_active'] === 1): ?>
                        <div class="input-group mb-2">
                            <span class="input-group-text bg-light"><i class="bi bi-person-plus text-indigo"></i></span>
                            <input type="text" class="form-control font-monospace form-control-sm" id="supervisorInviteInput" value="<?php echo htmlspecialchars($supervisorInvitation['join_url'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                            <button class="btn btn-outline-indigo btn-sm" type="button" id="copySupInviteBtn" onclick="copyInviteLink('supervisorInviteInput', 'copySupInviteBtn')">
                                <i class="bi bi-clipboard me-1"></i> Copy Link
                            </button>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center text-muted small">
                            <span class="badge bg-indigo-subtle text-indigo">Active Co-Supervisor Link</span>
                            <span><strong>Token:</strong> <code><?php echo htmlspecialchars($supervisorInvitation['token'], ENT_QUOTES, 'UTF-8'); ?></code></span>
                            <?php if (!empty($supervisorInvitation['expires_at'])): ?>
                                <span>Expires: <?php echo htmlspecialchars($supervisorInvitation['expires_at'], ENT_QUOTES, 'UTF-8'); ?> UTC</span>
                            <?php else: ?>
                                <span>Does not expire</span>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light border mb-0 py-2 d-flex align-items-center justify-content-between">
                            <small class="text-secondary"><i class="bi bi-info-circle me-1"></i> Add an existing supervisor or generate a registration link for a colleague.</small>
                            <button type="button" class="btn btn-outline-indigo btn-sm py-0 px-2" data-bs-toggle="modal" data-bs-target="#regenerateSupervisorInviteModal"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add / Invite</button>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-light border mb-0 py-2 d-flex align-items-center justify-content-between">
                        <small class="text-secondary"><i class="bi bi-info-circle me-1"></i> You are actively collaborating as a Co-Supervisor for this class alongside Primary Supervisor <strong><?php echo htmlspecialchars($class['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>. Only the Primary Supervisor manages Co-Supervisors.</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Tabs: Enrolled Students, FYP Groups, Class Supervisors, Settings -->
<div class="gt-card p-4 shadow-sm">
    <ul class="nav nav-tabs mb-4" id="classTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="students-tab" data-bs-toggle="tab" data-bs-target="#students-pane" type="button" role="tab">
                <i class="bi bi-people me-1"></i> Enrolled Students (<?php echo count($students); ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold text-warning" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending-pane" type="button" role="tab">
                <i class="bi bi-clock-history me-1"></i> Pending Enrollments (<?php echo (int)($pendingEnrollmentCount ?? count($pendingEnrollments ?? [])); ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="groups-tab" data-bs-toggle="tab" data-bs-target="#groups-pane" type="button" role="tab">
                <i class="bi bi-collection me-1"></i> FYP Groups (<?php echo count($groups); ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="supervisors-tab" data-bs-toggle="tab" data-bs-target="#supervisors-pane" type="button" role="tab">
                <i class="bi bi-person-badge me-1"></i> Supervisors &amp; Faculty Team (<?php echo count($classSupervisors ?? [1]); ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold text-secondary" id="settings-tab" data-bs-toggle="tab" data-bs-target="#settings-pane" type="button" role="tab">
                <i class="bi bi-gear me-1"></i> Class Settings
            </button>
        </li>
    </ul>

    <div class="tab-content" id="classTabsContent">
        <!-- TAB 1: Enrolled Students & Skills -->
        <div class="tab-pane fade show active" id="students-pane" role="tabpanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h6 class="fw-bold text-dark mb-0">Approved Enrolled Students & Technical Skills</h6>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php echo gt_table_columns_btn('supervisor_class_students'); ?>
                    <?php if ($class['status'] === 'active' && !empty($students)): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/groups/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-plus-circle me-1"></i> Form Group with Selected Students
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (empty($students)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-person-x fs-1 d-block mb-2 text-secondary"></i>
                    <p class="mb-1 fw-semibold">No students currently enrolled in this class.</p>
                    <p class="small">Share the student invitation link above with students. Once Admin approves their enrollment, they will appear here.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_class_students">
                        <thead class="table-light">
                            <tr>
                                <th data-gt-col="roll_no">Roll Number</th>
                                <th data-gt-col="student_name">Student Name</th>
                                <th data-gt-col="email">Email</th>
                                <th data-gt-col="account_status">Account Status</th>
                                <th data-gt-col="skills">Technical Skills & Proficiencies</th>
                                <th data-gt-col="group_status">Group Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $stu): ?>
                                <tr data-student-id="<?php echo (int)$stu['student_id']; ?>">
                                    <td data-gt-col="roll_no" class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($stu['roll_no'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-gt-col="student_name">
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($stu['student_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="badge bg-danger text-white ms-1 student-suspended-badge" style="font-size: 0.72rem; <?php echo !empty($stu['is_suspended']) ? '' : 'display:none;'; ?>" title="Account Suspended by Admin"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                                    </td>
                                    <td data-gt-col="email" class="small text-secondary"><?php echo htmlspecialchars($stu['student_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-gt-col="account_status">
                                        <?php if (!empty($stu['is_suspended'])): ?>
                                            <span class="badge bg-danger text-white" data-role="account-status-badge"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                                        <?php elseif (($stu['user_status'] ?? '') === 'active'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle" data-role="account-status-badge">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border" data-role="account-status-badge"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $stu['user_status'] ?? 'Active'))); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="skills">
                                        <?php if (!empty($stu['skills'])): ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php foreach ($stu['skills'] as $sk): ?>
                                                    <?php 
                                                        $badgeClass = 'bg-secondary-subtle text-secondary';
                                                        if ($sk['proficiency'] === 'advanced') $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                                                        elseif ($sk['proficiency'] === 'intermediate') $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                                                    ?>
                                                    <span class="badge <?php echo $badgeClass; ?> small" title="Category: <?php echo htmlspecialchars($sk['category'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($sk['name'] . ' (' . ucfirst($sk['proficiency']) . ')', ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">No skills recorded</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="group_status">
                                        <?php if (!empty($stu['active_group_id'])): ?>
                                            <?php
                                                $stuGroupTitle = trim((string)($stu['active_group_title'] ?? ''));
                                                $stuGroupCode = trim((string)($stu['active_group_code'] ?? ''));
                                                $stuGroupLabel = $stuGroupTitle !== '' ? $stuGroupTitle : $stuGroupCode;
                                            ?>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $stu['active_group_id'], ENT_QUOTES, 'UTF-8'); ?>"
                                               class="badge bg-primary text-white text-decoration-none px-2 py-1 d-inline-flex align-items-center gap-1 text-start"
                                               style="max-width: 220px; white-space: normal; line-height: 1.25;"
                                               title="<?php echo htmlspecialchars($stuGroupTitle !== '' && $stuGroupCode !== '' ? ($stuGroupTitle . ' (' . $stuGroupCode . ')') : $stuGroupLabel, ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="bi bi-people flex-shrink-0"></i>
                                                <span><?php echo htmlspecialchars($stuGroupLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                            </a>
                                            <?php if ($stuGroupTitle !== '' && $stuGroupCode !== ''): ?>
                                                <div class="text-muted font-monospace mt-1" style="font-size: 0.72rem;">
                                                    <?php echo htmlspecialchars($stuGroupCode, ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif (!empty($stu['solo_project_id'])): ?>
                                            <span class="badge bg-primary text-white px-2 py-1 fw-semibold">
                                                <i class="bi bi-person-fill me-1"></i> Solo
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">
                                                <i class="bi bi-dash-circle me-1"></i> Ungrouped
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

        <!-- TAB 2: FYP Groups -->
        <div class="tab-pane fade" id="groups-pane" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-dark mb-0">FYP Groups Roster</h6>
                <?php if ($class['status'] === 'active'): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/groups/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-circle me-1"></i> Create New Group
                    </a>
                <?php endif; ?>
            </div>

            <?php if (empty($groups)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-people fs-1 d-block mb-2 text-secondary"></i>
                    <p class="mb-1 fw-semibold">No FYP groups formed yet.</p>
                    <p class="small">Click "Create New Group" to select enrolled students and designate a Group Leader.</p>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($groups as $grp): ?>
                        <?php
                            $grpTitle = trim((string)($grp['title'] ?? $grp['name'] ?? ''));
                            $grpCode = trim((string)($grp['group_code'] ?? ''));
                            $grpDisplay = $grpTitle !== '' ? $grpTitle : $grpCode;
                        ?>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 bg-light h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div class="min-w-0">
                                            <h6 class="fw-bold text-dark mb-1">
                                                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $grp['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark hover-primary">
                                                    <?php echo htmlspecialchars($grpDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                                </a>
                                            </h6>
                                            <?php if ($grpTitle !== '' && $grpCode !== ''): ?>
                                                <span class="badge font-monospace bg-white border text-secondary px-2 py-1" style="font-size: 0.72rem;">
                                                    <?php echo htmlspecialchars($grpCode, ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php $isGrpSolo = !empty($grp['is_solo']) || (int)$grp['members_count'] === 1; ?>
                                        <?php if ($isGrpSolo): ?>
                                            <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1 flex-shrink-0">
                                                <i class="bi bi-person me-1"></i>Solo
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 flex-shrink-0">
                                                <i class="bi bi-people me-1"></i>Group (<?php echo (int)$grp['members_count']; ?>)
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="small text-secondary mb-2">
                                        <?php if ($isGrpSolo): ?>
                                            <i class="bi bi-person-fill text-info me-1"></i>
                                            <strong>Student:</strong> <?php echo htmlspecialchars($grp['leader_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php else: ?>
                                            <i class="bi bi-star-fill text-warning me-1"></i>
                                            <strong>Leader:</strong> <?php echo htmlspecialchars($grp['leader_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($grp['members'])): ?>
                                        <div class="d-flex flex-wrap gap-1 mb-2">
                                            <?php foreach ($grp['members'] as $m): ?>
                                                <span class="badge bg-white border text-secondary small">
                                                    <?php echo htmlspecialchars($m['student_name'] . ' (' . $m['roll_no'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                                    <?php if (!empty($m['is_suspended'])): ?>
                                                        <span class="badge bg-danger text-white ms-1" style="font-size: 0.7rem;" title="Account Suspended by Admin">Suspended</span>
                                                    <?php endif; ?>
                                                    <?php if (!$isGrpSolo && (int)$m['student_id'] === (int)$grp['leader_student_id']): ?>
                                                        <i class="bi bi-star-fill text-warning ms-1" title="Leader"></i>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex gap-1 pt-2 border-top mt-2">
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $grp['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm flex-fill">
                                        <i class="bi bi-eye me-1"></i> Overview
                                    </a>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $grp['id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm flex-fill">
                                        <i class="bi bi-bar-chart-steps me-1"></i> Tasks
                                    </a>
                                    <?php $grpJsCode = trim((string)preg_replace('/[\r\n]+/', ' ', $grpCode)); $grpJsTitle = trim((string)preg_replace('/[\r\n]+/', ' ', $grpDisplay)); ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="openGroupDeletionModal(<?php echo (int)$grp['id']; ?>, '<?php echo htmlspecialchars(addslashes($grpJsCode), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($grpJsTitle), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($class['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo (int)$grp['members_count']; ?> Members', '<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $grp['id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'], ENT_QUOTES, 'UTF-8'); ?>')" title="Delete Group (Students remain preserved)">
                                        <i class="bi bi-trash3 me-1"></i> Delete
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($soloStudents)): ?>
                <!-- Dedicated Solo Members Section -->
                <div class="mt-4 pt-4 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="bi bi-person-workspace text-primary me-2"></i>Solo Members &mdash; Independent Projects
                        </h6>
                        <span class="badge bg-primary text-white"><?php echo count($soloStudents); ?> Solo</span>
                    </div>
                    <div class="row g-3">
                        <?php foreach ($soloStudents as $solo): ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="card h-100 border shadow-sm rounded-3 p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <span class="badge bg-primary text-white mb-1"><i class="bi bi-person-fill me-1"></i>Solo</span>
                                            <h6 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($solo['student_name'], ENT_QUOTES, 'UTF-8'); ?></h6>
                                            <small class="text-muted font-monospace"><?php echo htmlspecialchars($solo['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></small>
                                        </div>
                                        <?php
                                        $pStatus = $solo['proposal_status'] ?? 'not_submitted';
                                        $badgeClass = match ($pStatus) {
                                            'approved' => 'badge-status-active',
                                            'pending_review' => 'bg-warning text-dark',
                                            'rejected' => 'bg-danger text-white',
                                            default => 'bg-secondary text-white'
                                        };
                                        ?>
                                        <span class="badge <?php echo $badgeClass; ?>"><?php echo ucwords(str_replace('_', ' ', $pStatus)); ?></span>
                                    </div>
                                    <div class="small text-secondary mb-3 text-truncate" title="<?php echo htmlspecialchars($solo['project_title'] ?: 'Solo FYP Project'); ?>">
                                        <strong>Project:</strong> <?php echo htmlspecialchars($solo['project_title'] ?: 'Solo FYP Project'); ?>
                                    </div>
                                    <div class="d-flex gap-2 mt-auto">
                                        <?php if (!empty($solo['proposal_id'])): ?>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$solo['proposal_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-success btn-sm flex-fill"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Proposal</a>
                                        <?php endif; ?>
                                        <?php if (!empty($solo['solo_project_id'])): ?>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/solo/' . (int)$solo['solo_project_id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm flex-fill"><i class="bi bi-list-check me-1" aria-hidden="true"></i>Tasks &amp; Progress</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- TAB 3: Class Supervisors (Multi-Supervisor Team) -->
        <div class="tab-pane fade" id="supervisors-pane" role="tabpanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold text-dark mb-0">Class Supervisors & Co-Supervisors</h6>
                    <p class="text-secondary small mb-0">Faculty teaching team collaborating on this academic class. An active Co-Supervisor may access academic information for this assigned class.</p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php echo gt_table_columns_btn('supervisor_class_supervisors', [], ['context' => ['is_primary_supervisor' => !empty($isPrimarySupervisor)]]); ?>
                    <?php if ($isPrimarySupervisor): ?>
                        <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#addCoSupervisorEmailModal">
                            <i class="bi bi-person-plus-fill"></i> Add Co-Supervisor
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;" data-gt-table="supervisor_class_supervisors">
                    <thead class="table-light text-secondary">
                        <tr>
                            <th data-gt-col="supervisor_name">Co-Supervisor Name</th>
                            <th data-gt-col="email">Email Address</th>
                            <th data-gt-col="department">Department</th>
                            <th data-gt-col="role_in_class">Role in Class</th>
                            <th data-gt-col="approval_status">Approval Status</th>
                            <th data-gt-col="assignment_status">Assignment Status</th>
                            <th data-gt-col="date_added">Date Added</th>
                            <?php if ($isPrimarySupervisor): ?>
                                <th data-gt-col="actions" class="text-end">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($classSupervisors)): ?>
                            <?php foreach ($classSupervisors as $cs): ?>
                                <?php
                                    $assignmentStatus = $cs['status'] ?? 'active';
                                    $userStatus = $cs['user_status'] ?? 'active';
                                    $assignBadgeClass = match($assignmentStatus) {
                                        'active' => 'bg-success-subtle text-success border border-success-subtle',
                                        'pending_approval' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                        'pending_invitation' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                        'suspended' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                        'revoked' => 'bg-secondary-subtle text-secondary border',
                                        default => 'bg-light text-secondary border'
                                    };
                                    $userBadgeClass = match($userStatus) {
                                        'active' => 'bg-success-subtle text-success border border-success-subtle',
                                        'pending_admin_approval' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                        'pending_email_verification' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                        default => 'bg-light text-secondary'
                                    };
                                    $userLabel = match($userStatus) {
                                        'active' => 'Approved',
                                        'pending_admin_approval' => 'Pending Admin',
                                        'pending_email_verification' => 'Pending Email',
                                        default => ucfirst($userStatus)
                                    };
                                    $assignLabel = match($assignmentStatus) {
                                        'active' => 'Active',
                                        'pending_approval' => 'Pending Approval',
                                        'pending_invitation' => 'Pending Invitation',
                                        'suspended' => 'Suspended',
                                        'revoked' => 'Revoked',
                                        default => ucfirst($assignmentStatus)
                                    };
                                ?>
                                <tr>
                                    <td data-gt-col="supervisor_name">
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-sm rounded-circle bg-primary-subtle text-primary fw-bold d-inline-flex align-items-center justify-content-center me-2" style="width: 36px; height: 36px;">
                                                <?php echo strtoupper(substr($cs['name'] ?? 'S', 0, 1)); ?>
                                            </div>
                                            <div>
                                                <span class="fw-bold text-dark d-block"><?php echo htmlspecialchars($cs['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <small class="text-muted font-monospace"><?php echo htmlspecialchars($cs['staff_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></small>
                                                <?php if ((int)$cs['supervisor_id'] === (int)($user['id'] ?? 0)): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary small ms-1">You</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td data-gt-col="email">
                                        <span class="font-monospace text-dark small"><?php echo htmlspecialchars($cs['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td data-gt-col="department">
                                        <span class="small text-secondary"><?php echo htmlspecialchars($cs['department_name'] ?? $class['department_name'] ?? 'Faculty', ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td data-gt-col="role_in_class">
                                        <?php if ($cs['role'] === 'primary'): ?>
                                            <span class="badge bg-primary px-2 py-1">Primary Supervisor</span>
                                        <?php else: ?>
                                            <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle px-2 py-1">Co-Supervisor</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="approval_status">
                                        <span class="badge <?php echo $userBadgeClass; ?> px-2 py-1">
                                            <?php echo htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="assignment_status">
                                        <span class="badge <?php echo $assignBadgeClass; ?> px-2 py-1">
                                            <?php echo htmlspecialchars($assignLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="date_added" class="text-secondary small">
                                        <?php echo htmlspecialchars(date('M d, Y', strtotime($cs['created_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <?php if ($isPrimarySupervisor): ?>
                                        <td data-gt-col="actions" class="text-end">
                                            <?php if ($cs['role'] === 'co_supervisor'): ?>
                                                <?php
                                                    $isCoSupSuspended = ($assignmentStatus === 'suspended' || $userStatus === 'suspended');
                                                ?>
                                                <div class="d-inline-flex gap-1 align-items-center">
                                                    <?php if ($isCoSupSuspended): ?>
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/supervisors/' . $cs['supervisor_id'] . '/reactivate', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate Co-Supervisor access for <?php echo htmlspecialchars(addslashes($cs['name']), ENT_QUOTES, 'UTF-8'); ?> on this class?">
                                                            <?php echo Csrf::field(); ?>
                                                            <button type="submit" class="btn btn-outline-success btn-sm py-1 px-2" title="Reactivate Class Access">
                                                                <i class="bi bi-play-circle me-1"></i> Reactivate
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/supervisors/' . $cs['supervisor_id'] . '/suspend', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to suspend this co-supervisor class access?">
                                                            <?php echo Csrf::field(); ?>
                                                            <input type="hidden" name="reason" value="Class access suspended by primary supervisor.">
                                                            <button type="submit" class="btn btn-outline-warning btn-sm py-1 px-2" title="Suspend Class Access">
                                                                <i class="bi bi-pause-circle me-1"></i> Suspend
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if ($assignmentStatus !== 'revoked'): ?>
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/supervisors/remove', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to remove this co-supervisor from the class? This action cannot be undone.">
                                                            <?php echo Csrf::field(); ?>
                                                            <input type="hidden" name="co_supervisor_id" value="<?php echo (int)$cs['supervisor_id']; ?>">
                                                            <input type="hidden" name="reason" value="Co-supervisor removed from class by primary supervisor.">
                                                            <button type="submit" class="btn btn-outline-danger btn-sm py-1 px-2" title="Remove Co-Supervisor">
                                                                <i class="bi bi-person-x me-1"></i> Remove Co-Supervisor
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if ($isCoSupSuspended || in_array($assignmentStatus, ['rejected', 'offboarded', 'revoked'], true)): ?>
                                                        <button type="button" class="btn btn-danger btn-sm py-1 px-2" onclick="openAccountDeletionModal(<?php echo (int)$cs['supervisor_id']; ?>, 'co_supervisor', '<?php echo htmlspecialchars(addslashes($cs['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($cs['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/supervisors/' . $cs['supervisor_id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>', '<?php echo $assignmentStatus; ?>')" title="Permanently Delete Co-Supervisor Account from MySQL">
                                                            <i class="bi bi-trash3-fill me-1"></i> Permanently Delete
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">Primary</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo $isPrimarySupervisor ? '8' : '7'; ?>" data-gt-empty-colspan="1" class="text-center py-4 text-muted">
                                    No Co-Supervisors assigned yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($isPrimarySupervisor): ?>
                <!-- Co-Supervisor Removal History Section (Primary Supervisor Only) -->
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="bi bi-clock-history me-1 text-secondary"></i> Co-Supervisor Removal History
                        </h6>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <?php echo gt_table_columns_btn('supervisor_class_supervisor_removals'); ?>
                            <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">
                                <?php echo count($removalHistory ?? []); ?> Record<?php echo count($removalHistory ?? []) === 1 ? '' : 's'; ?>
                            </span>
                        </div>
                    </div>
                    <?php if (empty($removalHistory)): ?>
                        <div class="text-center py-4 bg-light rounded border text-muted small">
                            <i class="bi bi-shield-check fs-4 d-block mb-1 text-secondary opacity-50"></i>
                            No Co-Supervisors have been removed from this class. All assignments are in good standing.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive border rounded bg-white">
                            <table class="table table-sm table-hover align-middle mb-0" data-gt-table="supervisor_class_supervisor_removals">
                                <thead class="table-light small">
                                    <tr>
                                        <th data-gt-col="removed_supervisor">Removed Co-Supervisor</th>
                                        <th data-gt-col="removed_by">Removed By</th>
                                        <th data-gt-col="removal_reason">Removal Reason</th>
                                        <th data-gt-col="status">Status</th>
                                        <th data-gt-col="removal_date" class="text-end">Removal Date</th>
                                    </tr>
                                </thead>
                                <tbody class="small">
                                    <?php foreach ($removalHistory as $rh): ?>
                                        <tr>
                                            <td data-gt-col="removed_supervisor">
                                                <strong class="text-dark d-block"><?php echo htmlspecialchars($rh['co_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span class="font-monospace text-muted small"><?php echo htmlspecialchars($rh['co_supervisor_email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </td>
                                            <td data-gt-col="removed_by">
                                                <span class="fw-semibold text-dark d-block"><?php echo htmlspecialchars($rh['remover_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <span class="badge bg-light text-secondary border small">
                                                    <?php echo $rh['removed_by_role'] === 'admin' ? 'University Admin' : 'Primary Supervisor'; ?>
                                                </span>
                                            </td>
                                            <td data-gt-col="removal_reason">
                                                <div class="text-dark fw-medium"><?php echo htmlspecialchars($rh['removal_reason'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            </td>
                                            <td data-gt-col="status">
                                                <span class="badge bg-secondary-subtle text-secondary border">Revoked</span>
                                            </td>
                                            <td data-gt-col="removal_date" class="text-end text-muted font-monospace">
                                                <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($rh['removed_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- TAB 4: Class Settings -->
        <div class="tab-pane fade" id="settings-pane" role="tabpanel">
            <h6 class="fw-bold text-dark mb-3">Academic Class Controls</h6>
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="border rounded p-3 bg-light">
                        <h6 class="fw-bold mb-1">Edit Class Information</h6>
                        <p class="text-secondary small mb-3">Modify name, program, semester, or section details.</p>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/edit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-pencil me-1"></i> Edit Class Details
                        </a>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="border rounded p-3 bg-light">
                        <h6 class="fw-bold mb-1">Archive Class</h6>
                        <p class="text-secondary small mb-3">Archiving freezes new student enrollments and invitations without deleting any historical FYP or student records.</p>
                        <?php if ($class['status'] === 'active'): ?>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/archive', ENT_QUOTES, 'UTF-8'); ?>" method="POST" data-confirm="Are you sure you want to archive this class? Enrolled student history will be preserved.">
                                <?php echo Csrf::field(); ?>
                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                    <i class="bi bi-archive me-1"></i> Archive This Class
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="badge bg-secondary">Class is currently archived</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 5: Pending Student Enrollments -->
        <div class="tab-pane fade" id="pending-pane" role="tabpanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold text-dark mb-0">Student Enrollment Requests</h6>
                    <p class="text-secondary small mb-0">Students who joined using your class link. You can accept and enroll them directly below, or an Administrator can approve them from the Admin Portal.</p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php echo gt_table_columns_btn('supervisor_class_pending_enrollments'); ?>
                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">
                        <?php echo (int)($pendingEnrollmentCount ?? count($pendingEnrollments ?? [])); ?> Pending
                    </span>
                </div>
            </div>

            <?php if (empty($pendingEnrollments)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-check2-circle fs-1 d-block mb-2 text-success"></i>
                    <p class="mb-1 fw-semibold">No pending student enrollments.</p>
                    <p class="small text-secondary">All students who joined have been processed or none are currently waiting.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_class_pending_enrollments">
                        <thead class="table-light">
                            <tr>
                                <th data-gt-col="roll_no">Roll Number</th>
                                <th data-gt-col="student_name">Student Name</th>
                                <th data-gt-col="email">Email Address</th>
                                <th data-gt-col="joined_at">Joined Via Link At</th>
                                <th data-gt-col="current_status">Current Status</th>
                                <th data-gt-col="actions" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingEnrollments as $pe): ?>
                                <tr>
                                    <td data-gt-col="roll_no" class="font-monospace fw-bold text-dark"><?php echo htmlspecialchars($pe['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-gt-col="student_name">
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($pe['student_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td data-gt-col="email" class="small text-secondary"><?php echo htmlspecialchars($pe['student_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-gt-col="joined_at" class="small text-muted font-monospace"><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($pe['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-gt-col="current_status">
                                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">
                                            <i class="bi bi-hourglass-split me-1"></i> Pending Approval
                                        </span>
                                    </td>
                                    <td data-gt-col="actions" class="text-end">
                                        <div class="d-inline-flex gap-2">
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/enrollments/' . $pe['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" data-confirm="Approve and accept <?php echo htmlspecialchars(addslashes($pe['student_name']), ENT_QUOTES, 'UTF-8'); ?> into this class?">
                                                <?php echo Csrf::field(); ?>
                                                <button type="submit" class="btn btn-success btn-sm fw-semibold shadow-sm px-3">
                                                    <i class="bi bi-check-lg me-1"></i> Accept &amp; Enroll
                                                </button>
                                            </form>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/enrollments/' . $pe['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this enrollment request?">
                                                <?php echo Csrf::field(); ?>
                                                <input type="hidden" name="reason" value="Class enrollment rejected by supervisor.">
                                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                                    <i class="bi bi-x-lg"></i> Reject
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal 1: Regenerate Student Invitation Link -->
<div class="modal fade" id="regenerateStudentInviteModal" tabindex="-1" aria-labelledby="regenerateStudentInviteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/invitations/regenerate', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content">
            <?php echo Csrf::field(); ?>
            <input type="hidden" name="invitation_type" value="student">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="regenerateStudentInviteModalLabel">
                    <i class="bi bi-mortarboard me-1 text-primary"></i> Student Class-Joining Link
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary small">
                    Students will join this class through this link. Any student who registers with this link is automatically assigned to this class and will not be able to manually select another supervisor.
                </p>
                <div class="mb-3">
                    <label for="student_expires_in_days" class="form-label">Link Expiration</label>
                    <select name="expires_in_days" id="student_expires_in_days" class="form-select">
                        <option value="0">No Expiration (Never expires)</option>
                        <option value="7">Expires in 7 Days</option>
                        <option value="14" selected>Expires in 14 Days</option>
                        <option value="30">Expires in 30 Days</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Generate Student Link</button>
            </div>
        </form>
    </div>
</div>

<?php if ($isPrimarySupervisor): ?>
<!-- Modal 2: Add / Invite Co-Supervisor -->
<div class="modal fade" id="regenerateSupervisorInviteModal" tabindex="-1" aria-labelledby="regenerateSupervisorInviteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="regenerateSupervisorInviteModalLabel">
                    <i class="bi bi-person-badge me-1 text-indigo"></i> Add Co-Supervisor to Class
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="nav nav-tabs nav-fill px-3 pt-2 bg-light border-bottom" id="coSupModalTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" id="direct-assign-tab" data-bs-toggle="tab" data-bs-target="#direct-assign-pane" type="button" role="tab">
                            <i class="bi bi-person-check-fill me-1"></i> Assign Existing
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="invite-link-tab" data-bs-toggle="tab" data-bs-target="#invite-link-pane" type="button" role="tab">
                            <i class="bi bi-link-45deg me-1"></i> Invite via Link
                        </button>
                    </li>
                </ul>

                <div class="tab-content p-3" id="coSupModalTabContent">
                    <!-- Tab 1: Direct Assignment of Existing Approved Supervisor -->
                    <div class="tab-pane fade show active" id="direct-assign-pane" role="tabpanel">
                        <p class="text-secondary small mb-3">
                            Directly associate an approved Faculty Supervisor with <strong><?php echo htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8'); ?></strong>. The supervisor will immediately gain equal functional management access without needing to re-register.
                        </p>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/supervisors/assign', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                            <?php echo Csrf::field(); ?>
                            <div class="mb-3">
                                <label for="existing_supervisor_select" class="form-label fw-semibold small">Select Approved Faculty Supervisor</label>
                                <select name="supervisor_id" id="existing_supervisor_select" class="form-select">
                                    <option value="">-- Choose from approved faculty --</option>
                                    <?php if (!empty($availableSupervisors)): ?>
                                        <?php foreach ($availableSupervisors as $as): ?>
                                            <option value="<?php echo (int)$as['id']; ?>">
                                                <?php echo htmlspecialchars($as['name'], ENT_QUOTES, 'UTF-8'); ?> 
                                                (Staff ID: <?php echo htmlspecialchars($as['staff_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>)
                                                <?php echo !empty($as['department_name']) ? ' — ' . htmlspecialchars($as['department_name'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="supervisor_identifier_input" class="form-label fw-semibold small">Or Lookup by Official Email / Staff ID</label>
                                <input type="text" name="supervisor_identifier" id="supervisor_identifier_input" class="form-control" placeholder="faculty.email@university.edu or Staff ID">
                                <div class="form-text small">Use this if the supervisor is registered under another faculty roster.</div>
                            </div>
                            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                                <button type="submit" class="btn btn-gt-primary btn-sm">
                                    <i class="bi bi-person-check-fill me-1"></i> Assign Co-Supervisor
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Tab 2: Generate / Share Invitation Link -->
                    <div class="tab-pane fade" id="invite-link-pane" role="tabpanel">
                        <p class="text-secondary small mb-3">
                            Generate a class-linked invitation link. A colleague who is not yet registered can use this link to register and automatically join as Co-Supervisor upon Admin approval.
                        </p>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/invitations/regenerate', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                            <?php echo Csrf::field(); ?>
                            <input type="hidden" name="invitation_type" value="supervisor">
                            <div class="mb-3">
                                <label for="sup_expires_in_days" class="form-label fw-semibold small">Link Expiration</label>
                                <select name="expires_in_days" id="sup_expires_in_days" class="form-select">
                                    <option value="0">No Expiration (Never expires)</option>
                                    <option value="7" selected>Expires in 7 Days</option>
                                    <option value="14">Expires in 14 Days</option>
                                    <option value="30">Expires in 30 Days</option>
                                </select>
                            </div>
                            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-link-45deg me-1"></i> Generate Invitation Link
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Add Co-Supervisor via Email (Phase 3 Upgrade) -->
<div class="modal fade" id="addCoSupervisorEmailModal" tabindex="-1" aria-labelledby="addCoSupervisorEmailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/co-supervisors/invite', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="addCoSupervisorEmailForm">
                <?php echo Csrf::field(); ?>
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="addCoSupervisorEmailModalLabel">
                        <i class="bi bi-person-plus-fill text-primary"></i>
                        <span>Add Co-Supervisor</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-start">
                    <p class="text-secondary small mb-3">
                        Enter the faculty colleague's email address to assign or invite them as a Co-Supervisor for this FYP class.
                    </p>

                    <!-- Co-Supervisor Email Address -->
                    <div class="mb-3">
                        <label for="co_sup_invite_email" class="form-label small fw-semibold text-dark">Co-Supervisor Email Address <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control form-control-sm" id="co_sup_invite_email" name="email" placeholder="e.g. colleague@university.edu.pk" required>
                        </div>
                        <div class="form-text text-muted small">
                            If the colleague already has an approved supervisor account, they will be directly linked. If not, an onboarding invitation will be queued.
                        </div>
                    </div>

                    <!-- Selected Class (Read Only) -->
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-dark">Selected FYP Class</label>
                        <input type="text" class="form-control form-control-sm bg-light" value="<?php echo htmlspecialchars($class['name'] . ' (' . $class['class_code'] . ')', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                    </div>

                    <!-- Optional Message -->
                    <div class="mb-3">
                        <label for="co_sup_invite_message" class="form-label small fw-semibold text-dark">Optional Message / Project Scope <span class="text-muted fw-normal">(Optional)</span></label>
                        <textarea class="form-control form-control-sm" id="co_sup_invite_message" name="message" rows="3" placeholder="Add an optional message or note for your colleague..."></textarea>
                    </div>

                    <div class="alert alert-light border py-2 px-3 small rounded-3 mb-0 text-secondary" style="background-color: #f8fafc;">
                        <i class="bi bi-info-circle text-primary me-1"></i>
                        <strong>Access Boundary:</strong> Co-Supervisors will be authorized to access proposals, student progress, and messaging for this class only.
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-medium d-inline-flex align-items-center gap-1">
                        <i class="bi bi-send-check"></i>
                        <span>Send Co-Supervisor Invitation</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isPrimarySupervisor && !empty($assignedCoSupervisors)): ?>
    <?php foreach ($assignedCoSupervisors as $cs): ?>
        <?php
            $csId = (int)$cs['supervisor_id'];
            $csPerms = $cs['permissions'] ?? \App\Services\CoSupervisorPermissionService::getDefaultPermissions();
        ?>
        <div class="modal fade" id="coSupPermModal_<?php echo $csId; ?>" tabindex="-1" aria-labelledby="coSupPermModalLabel_<?php echo $csId; ?>" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-0 shadow">
                    <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/co-supervisors/' . $csId . '/permissions', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                        <?php echo Csrf::field(); ?>
                        <div class="modal-header border-bottom bg-light">
                            <div>
                                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-1" id="coSupPermModalLabel_<?php echo $csId; ?>">
                                    <i class="bi bi-shield-lock-fill text-primary"></i>
                                    <span>Co-Supervisor Permissions & Access Control</span>
                                </h5>
                                <div class="text-secondary small">
                                    Configuring granular access for <strong><?php echo htmlspecialchars($cs['name'], ENT_QUOTES, 'UTF-8'); ?></strong> (<?php echo htmlspecialchars($cs['email'], ENT_QUOTES, 'UTF-8'); ?>) on <strong><?php echo htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <div class="alert alert-light border py-2 px-3 small rounded-3 mb-4 text-secondary">
                                <i class="bi bi-info-circle text-primary me-1"></i>
                                As Primary Supervisor, you can independently configure granular permissions for this Co-Supervisor. Disabling an option immediately restricts the corresponding action.
                            </div>

                            <div class="row g-3">
                                <?php
                                $permCategories = [
                                    'Student Management' => [
                                        'can_add_students',
                                        'can_remove_students',
                                        'can_view_student_profiles',
                                        'can_view_student_skills',
                                    ],
                                    'Class & Group Management' => [
                                        'can_manage_classes',
                                        'can_manage_groups',
                                    ],
                                    'Project & Milestone Supervision' => [
                                        'can_review_proposals',
                                        'can_monitor_projects',
                                    ],
                                    'Communication & Announcements' => [
                                        'can_publish_announcements',
                                        'can_schedule_meetings',
                                        'can_student_private_chat',
                                    ],
                                ];

                                $definitions = \App\Services\CoSupervisorPermissionService::PERMISSION_DEFINITIONS;
                                ?>

                                <?php foreach ($permCategories as $catTitle => $permKeys): ?>
                                    <div class="col-md-6">
                                        <div class="card h-100 border rounded-3 shadow-none bg-light-subtle">
                                            <div class="card-header bg-white py-2 px-3 border-bottom fw-bold small text-dark d-flex align-items-center gap-1">
                                                <i class="bi bi-bookmark-fill text-primary" style="font-size: 0.75rem;"></i>
                                                <span><?php echo htmlspecialchars($catTitle, ENT_QUOTES, 'UTF-8'); ?></span>
                                            </div>
                                            <div class="card-body p-3 d-flex flex-column gap-3">
                                                <?php foreach ($permKeys as $pk): ?>
                                                    <?php
                                                        $def = $definitions[$pk] ?? null;
                                                        if (!$def) continue;
                                                        $isChecked = !empty($csPerms[$pk]);
                                                    ?>
                                                    <div class="form-check form-switch ps-0 d-flex justify-content-between align-items-start gap-2">
                                                        <div>
                                                            <label class="form-check-label fw-semibold text-dark small d-block" for="perm_<?php echo $csId . '_' . $pk; ?>">
                                                                <?php echo htmlspecialchars($def['label'], ENT_QUOTES, 'UTF-8'); ?>
                                                            </label>
                                                            <div class="text-muted small" style="font-size: 0.76rem; line-height: 1.3;">
                                                                <?php echo htmlspecialchars($def['description'], ENT_QUOTES, 'UTF-8'); ?>
                                                            </div>
                                                        </div>
                                                        <input class="form-check-input ms-2" type="checkbox" role="switch" name="permissions[<?php echo $pk; ?>]" value="1" id="perm_<?php echo $csId . '_' . $pk; ?>" <?php echo $isChecked ? 'checked' : ''; ?> style="width: 2.2em; height: 1.2em; cursor: pointer;">
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="modal-footer border-top bg-light">
                            <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm px-4 fw-medium d-inline-flex align-items-center gap-1">
                                <i class="bi bi-check2-circle"></i>
                                <span>Save Permissions</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>


<style>
.gt-kpi-clickable {
    cursor: pointer;
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
    user-select: none;
}
.gt-kpi-clickable:hover {
    transform: translateY(-3px);
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08) !important;
}
.gt-kpi-clickable:active {
    transform: translateY(-1px);
}
</style>

<script>
function switchClassTab(tabId) {
    const tabEl = document.getElementById(tabId);
    if (!tabEl) return;
    
    // Switch Bootstrap tab
    if (window.bootstrap && bootstrap.Tab) {
        bootstrap.Tab.getOrCreateInstance(tabEl).show();
    } else {
        tabEl.click();
    }
    
    // Smoothly scroll down to the tab section
    const tabsContainer = document.getElementById('classTabs');
    if (tabsContainer) {
        tabsContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function copyInviteLink(inputId, btnId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.select();
    input.setSelectionRange(0, 99999);
    navigator.clipboard.writeText(input.value).then(() => {
        const btn = document.getElementById(btnId);
        if (!btn) return;
        const origText = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Copied!';
        setTimeout(() => {
            btn.innerHTML = origText;
        }, 2000);
    }).catch(err => {
        window.showGradTrackToast('Failed to copy link: ' + err, 'error');
    });
}
</script>


<?php if ($isPrimarySupervisor): ?>
<?php require_once GRADTRACK_ROOT . '/views/admin/partials/account_deletion_modal.php'; ?>
<?php endif; ?>


<?php require_once GRADTRACK_ROOT . '/views/supervisor/partials/group_deletion_modal.php'; ?>
