<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$studentTotal = (int)($studentCounts['total'] ?? 0);
$studentActive = (int)($studentCounts['active'] ?? 0);
$studentPending = (int)($studentCounts['pending'] ?? 0);
$studentSuspended = (int)($studentCounts['suspended'] ?? 0);

$supervisorTotal = (int)($supervisorCounts['total'] ?? 0);
$supervisorActive = (int)($supervisorCounts['active'] ?? 0);
$supervisorPending = (int)($supervisorCounts['pending'] ?? 0);
$supervisorSuspended = (int)($supervisorCounts['suspended'] ?? 0);

$pendingResetsCount = (int)($pendingResets ?? 0);
$totalResetsCount = (int)($totalResets ?? 0);
?>

<!-- Hub Header Navigation -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/admin/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">User Management Hub</h1>
            <p class="text-secondary small mb-0">Oversee student rosters, supervisor accreditations, password recovery, and access states.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-person-plus-fill me-1"></i> Add Supervisor
            </a>
        </div>
    </div>
</div>

<!-- 1. KPI Summary Cards (2-Column Grid on Mobile) -->
<div class="row g-2 g-md-3 mb-4">
    <!-- Card 1: Total Students -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Total Students</span>
                    <span class="gt-stat-icon gt-stat-icon-blue">
                        <i class="bi bi-people-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($studentTotal); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $studentPending > 0 ? "<span class='text-warning fw-semibold'>{$studentPending} pending</span>" : "{$studentActive} active"; ?> &rarr;
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Faculty Supervisors -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Supervisors</span>
                    <span class="gt-stat-icon gt-stat-icon-teal">
                        <i class="bi bi-person-badge-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($supervisorTotal); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $supervisorPending > 0 ? "<span class='text-danger fw-semibold'>{$supervisorPending} pending</span>" : "{$supervisorActive} active"; ?> &rarr;
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Password Resets -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Password Resets</span>
                    <span class="gt-stat-icon gt-stat-icon-amber">
                        <i class="bi bi-key-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pendingResetsCount > 0 ? 'text-warning' : ''; ?>"><?php echo number_format($pendingResetsCount); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $pendingResetsCount > 0 ? 'Action Required &rarr;' : 'All Cleared &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Suspended / Inactive -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=suspended', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Suspensions</span>
                    <span class="gt-stat-icon gt-stat-icon-rose">
                        <i class="bi bi-slash-circle-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($studentSuspended + $supervisorSuspended); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Suspended Accounts &rarr;</div>
            </div>
        </a>
    </div>
</div>

<!-- 2. Management Modules Section -->
<h2 class="h6 fw-bold text-dark text-uppercase letter-spacing-wide mb-3">Management Modules</h2>
<div class="row g-3 mb-4">
    <!-- Module 1: Students Roster -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-primary bg-opacity-10 text-primary">
                        <i class="bi bi-mortarboard-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Students Directory</div>
                        <div class="small text-secondary">View cohorts, manage active students, verify registrations, and account states.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($studentPending > 0): ?>
                        <span class="badge bg-warning text-dark"><?php echo $studentPending; ?> pending</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Module 2: Faculty Supervisors -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-teal bg-opacity-10 text-success">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Faculty Supervisors</div>
                        <div class="small text-secondary">Accredit new supervisors, assign teaching loads, manage co-supervisors, and offboard.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($supervisorPending > 0): ?>
                        <span class="badge bg-danger text-white"><?php echo $supervisorPending; ?> pending</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Module 3: Password Reset Assistance -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-warning bg-opacity-10 text-warning">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Password Reset Requests</div>
                        <div class="small text-secondary">Review manual password recovery requests from locked-out students and faculty.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($pendingResetsCount > 0): ?>
                        <span class="badge bg-warning text-dark"><?php echo $pendingResetsCount; ?> pending</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Module 4: Account Statuses & Suspensions -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=suspended', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-danger bg-opacity-10 text-danger">
                        <i class="bi bi-person-x-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Suspended Accounts</div>
                        <div class="small text-secondary">Review temporarily suspended user accounts, reactivate access, or purge records.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Quick Shortcuts Card -->
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-body p-3">
        <h6 class="fw-bold text-dark mb-2">Quick Navigation</h6>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-clock-history me-1"></i> Pending Student Approvals (<?php echo $studentPending; ?>)
            </a>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-person-check-fill me-1"></i> Pending Supervisor Approvals (<?php echo $supervisorPending; ?>)
            </a>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/audit-logs', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-journal-text me-1"></i> User Audit Logs
            </a>
        </div>
    </div>
</div>

