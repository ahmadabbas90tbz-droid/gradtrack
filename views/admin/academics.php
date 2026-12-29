<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$classTotal = (int)($classCounts['total'] ?? 0);
$classActive = (int)($classCounts['active'] ?? 0);
$classArchived = (int)($classCounts['archived'] ?? 0);

$enrollmentPending = (int)($enrollmentCounts['pending'] ?? 0);
$enrollmentEnrolled = (int)($enrollmentCounts['enrolled'] ?? 0);

$broadcastsCount = (int)($totalBroadcasts ?? 0);
?>

<!-- Hub Header Navigation -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/admin/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">Academic Operations Hub</h1>
            <p class="text-secondary small mb-0">Manage FYP class cohorts, student enrollments, and institutional broadcasts.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-mortarboard-fill me-1"></i> All Classes
            </a>
        </div>
    </div>
</div>

<!-- 1. KPI Summary Cards (Responsive Grid) -->
<div class="row g-2 g-md-3 mb-4">
    <!-- Card 1: FYP Classes -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">FYP Classes</span>
                    <span class="gt-stat-icon gt-stat-icon-blue">
                        <i class="bi bi-mortarboard-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($classTotal); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo "{$classActive} active"; ?> &rarr;
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Pending Enrollments -->
    <div class="col-6 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Enrollments</span>
                    <span class="gt-stat-icon gt-stat-icon-amber">
                        <i class="bi bi-person-check-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $enrollmentPending > 0 ? 'text-primary' : ''; ?>"><?php echo number_format($enrollmentPending); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">
                    <?php echo $enrollmentPending > 0 ? 'Pending Verification &rarr;' : 'Up to Date &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Broadcasts Dispatched -->
    <div class="col-12 col-md-4">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Broadcasts</span>
                    <span class="gt-stat-icon gt-stat-icon-teal">
                        <i class="bi bi-megaphone-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($broadcastsCount); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Audited Notices &rarr;</div>
            </div>
        </a>
    </div>
</div>

<!-- 2. Academic Operations Modules -->
<h2 class="h6 fw-bold text-dark text-uppercase letter-spacing-wide mb-3">Academic Modules</h2>
<div class="row g-3 mb-4">
    <!-- Module 1: Classes Directory -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-primary bg-opacity-10 text-primary">
                        <i class="bi bi-journal-code"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Classes Directory</div>
                        <div class="small text-secondary">Create and configure FYP classes, assign Primary Supervisors, set milestones and quotas.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <span class="badge bg-light text-secondary border"><?php echo $classTotal; ?> classes</span>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Module 2: Class Enrollments -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/enrollments', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-amber bg-opacity-10 text-warning">
                        <i class="bi bi-person-lines-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Enrollment Approvals</div>
                        <div class="small text-secondary">Review pending student enrollment applications, approve registrations, or reassign sections.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <?php if ($enrollmentPending > 0): ?>
                        <span class="badge bg-primary text-white"><?php echo $enrollmentPending; ?> pending</span>
                    <?php endif; ?>
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Module 3: Supervisor Broadcasts -->
    <div class="col-12 col-md-6">
        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-admin-hub-card h-100 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-admin-hub-icon bg-teal bg-opacity-10 text-success">
                        <i class="bi bi-megaphone-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6">Institutional Broadcasts</div>
                        <div class="small text-secondary">Audit class announcements, inspect delivery states, read counts, and message bodies.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                    <i class="bi bi-chevron-right text-muted"></i>
                </div>
            </div>
        </a>
    </div>
</div>

