<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$pSkills = (int)($pendingSkills ?? 0);
$pRecs = (int)($pendingRecs ?? 0);
$pSupervisors = (int)($pendingSupervisors ?? 0);
$pEnrollments = (int)($pendingEnrollments ?? 0);
$pResets = (int)($pendingResets ?? 0);
$totalPending = (int)($totalPendingApprovals ?? ($pSkills + $pRecs + $pSupervisors + $pEnrollments + $pResets));
?>

<!-- Hub Header Navigation -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/admin/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">Approvals Hub</h1>
            <p class="text-secondary small mb-0">Centralized oversight for pending student requests, faculty recommendations, enrollments, and resets.</p>
        </div>
        <div>
            <?php if ($totalPending > 0): ?>
                <span class="badge bg-danger fs-6 px-3 py-2 rounded-pill">
                    <i class="bi bi-clock-history me-1"></i> <?php echo $totalPending; ?> Total Pending
                </span>
            <?php else: ?>
                <span class="badge bg-success fs-6 px-3 py-2 rounded-pill">
                    <i class="bi bi-check-circle me-1"></i> All Caught Up
                </span>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 1. KPI Summary Cards (2-Column Grid on Mobile) -->
<div class="row g-2 g-md-3 mb-4">
    <!-- Card 1: Custom Skills -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/skills#requests', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Custom Skills</span>
                    <span class="gt-stat-icon gt-stat-icon-blue">
                        <i class="bi bi-tools"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pSkills > 0 ? 'text-primary' : ''; ?>"><?php echo number_format($pSkills); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $pSkills > 0 ? 'Student Requests &rarr;' : 'None Pending &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Faculty Skill Recs -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/skills#recommendations', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Supervisor Recs</span>
                    <span class="gt-stat-icon gt-stat-icon-teal">
                        <i class="bi bi-award-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pRecs > 0 ? 'text-teal' : ''; ?>"><?php echo number_format($pRecs); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $pRecs > 0 ? 'Faculty Endorsements &rarr;' : 'None Pending &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Supervisor Signups -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Faculty Accounts</span>
                    <span class="gt-stat-icon gt-stat-icon-rose">
                        <i class="bi bi-person-plus-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pSupervisors > 0 ? 'text-danger' : ''; ?>"><?php echo number_format($pSupervisors); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $pSupervisors > 0 ? 'Account Approval &rarr;' : 'None Pending &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Enrollments -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Enrollments</span>
                    <span class="gt-stat-icon gt-stat-icon-amber">
                        <i class="bi bi-mortarboard-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pEnrollments > 0 ? 'text-warning' : ''; ?>"><?php echo number_format($pEnrollments); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $pEnrollments > 0 ? 'Class Admissions &rarr;' : 'None Pending &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 5: Password Resets -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Password Resets</span>
                    <span class="gt-stat-icon gt-stat-icon-indigo">
                        <i class="bi bi-key-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pResets > 0 ? 'text-indigo' : ''; ?>"><?php echo number_format($pResets); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $pResets > 0 ? 'Identity Resets &rarr;' : 'None Pending &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- 2. Detailed Approval Queue Cards -->
<h2 class="h6 fw-bold text-dark text-uppercase letter-spacing-wide mb-3">Approval Queues</h2>
<div class="row g-3 mb-4">
    <!-- Queue 1: Custom Skills -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/skills#requests', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-primary bg-opacity-10 text-primary">
                        <i class="bi bi-tools"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Student Custom Skill Requests</div>
                        <div class="small text-secondary">Student requests for new technical tools or proficiencies to be added to the registry.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($pSkills > 0): ?>
                        <span class="badge bg-primary text-white"><?php echo $pSkills; ?> pending</span>
                    <?php else: ?>
                        <span class="badge bg-light text-secondary border">0</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Queue 2: Faculty Skill Recommendations -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/skills#recommendations', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-teal bg-opacity-10 text-success">
                        <i class="bi bi-award-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Supervisor Skill Recommendations</div>
                        <div class="small text-secondary">Faculty member skill endorsements submitted for students under their project supervision.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($pRecs > 0): ?>
                        <span class="badge bg-success text-white"><?php echo $pRecs; ?> pending</span>
                    <?php else: ?>
                        <span class="badge bg-light text-secondary border">0</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Queue 3: Supervisor Signups -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-danger bg-opacity-10 text-danger">
                        <i class="bi bi-person-check-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Supervisor Account Accreditations</div>
                        <div class="small text-secondary">Review identity and credentials for newly registered faculty requesting supervisor privileges.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($pSupervisors > 0): ?>
                        <span class="badge bg-danger text-white"><?php echo $pSupervisors; ?> pending</span>
                    <?php else: ?>
                        <span class="badge bg-light text-secondary border">0</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Queue 4: Class Enrollments -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-amber bg-opacity-10 text-warning">
                        <i class="bi bi-mortarboard-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Student Class Enrollments</div>
                        <div class="small text-secondary">Verify student enrollment requests to ensure correct degree program and semester alignment.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($pEnrollments > 0): ?>
                        <span class="badge bg-warning text-dark"><?php echo $pEnrollments; ?> pending</span>
                    <?php else: ?>
                        <span class="badge bg-light text-secondary border">0</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Queue 5: Password Reset Requests -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-indigo bg-opacity-10 text-indigo">
                        <i class="bi bi-key-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Password Reset Assistance</div>
                        <div class="small text-secondary">Manual reset verification for users without working self-service email credentials.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($pResets > 0): ?>
                        <span class="badge bg-indigo text-white"><?php echo $pResets; ?> pending</span>
                    <?php else: ?>
                        <span class="badge bg-light text-secondary border">0</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>
</div>

