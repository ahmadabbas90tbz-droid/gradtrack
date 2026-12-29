<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$totalClasses = count($classes ?? []);
$totalStudents = (int)($metrics['total_enrolled_students'] ?? 0);
$pendingEnrollments = (int)($pendingEnrollmentsCount ?? 0);
$totalCohorts = count($scopes ?? []);
?>

<!-- Header Navigation & Title -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/supervisor/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">Academic Management</h1>
            <p class="text-secondary small mb-0">Manage authorized academic classes, enrolled students, and cohort scopes.</p>
        </div>
        <div>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-plus-circle me-1"></i> Create Class
            </a>
        </div>
    </div>
</div>

<!-- 1. Academic Summary KPI Cards (2-Column Grid on Mobile) -->
<div class="row g-2 g-md-3 mb-4">
    <!-- Card 1: My Classes -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">My Classes</span>
                    <span class="gt-stat-icon gt-stat-icon-blue">
                        <i class="bi bi-collection-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalClasses); ?></div>
                <div class="gt-stat-meta text-primary text-truncate">Active Portfolios &rarr;</div>
            </div>
        </a>
    </div>

    <!-- Card 2: Enrolled Students -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Students</span>
                    <span class="gt-stat-icon gt-stat-icon-teal">
                        <i class="bi bi-people-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalStudents); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Active Enrolled &rarr;</div>
            </div>
        </a>
    </div>

    <!-- Card 3: Pending Join Requests -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Join Requests</span>
                    <span class="gt-stat-icon gt-stat-icon-amber">
                        <i class="bi bi-clock-history"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pendingEnrollments > 0 ? 'text-warning' : ''; ?>">
                    <?php echo number_format($pendingEnrollments); ?>
                </div>
                <div class="gt-stat-meta <?php echo $pendingEnrollments > 0 ? 'text-warning fw-semibold' : 'text-secondary'; ?> text-truncate">
                    <?php echo $pendingEnrollments > 0 ? 'Pending Review &rarr;' : 'All Cleared &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Cohort Scopes -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Scopes</span>
                    <span class="gt-stat-icon gt-stat-icon-indigo">
                        <i class="bi bi-award-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalCohorts); ?></div>
                <div class="gt-stat-meta text-secondary text-truncate">Authorized Cohorts &rarr;</div>
            </div>
        </a>
    </div>
</div>

<!-- 2. Academic Module Navigation Cards -->
<div class="mb-4">
    <h5 class="fw-bold text-dark mb-3">Academic Management Modules</h5>
    <div class="row g-2 g-md-3">
        <div class="col-12 col-md-4">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-blue">
                    <i class="bi bi-collection-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">My Academic Classes</div>
                    <div class="gt-qa-desc text-truncate">Manage classes, codes &amp; student rosters</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>
        <div class="col-12 col-md-4">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-teal">
                    <i class="bi bi-people-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Students &amp; Enrollments</div>
                    <div class="gt-qa-desc text-truncate">Review student profiles &amp; pending join requests</div>
                </div>
                <?php if ($pendingEnrollments > 0): ?>
                    <span class="badge bg-warning text-dark me-1"><?php echo $pendingEnrollments; ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>
        <div class="col-12 col-md-4">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-indigo">
                    <i class="bi bi-plus-circle-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Create New Class</div>
                    <div class="gt-qa-desc text-truncate">Generate class codes &amp; invite students</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>
    </div>
</div>

<!-- 3. Active Academic Classes Roster -->
<div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0">Active Academic Classes</h5>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="small text-primary fw-semibold text-decoration-none">
            View All Classes &rarr;
        </a>
    </div>

    <?php if (empty($classes)): ?>
        <div class="card border-0 shadow-sm rounded-3 p-4 text-center bg-white">
            <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3 mx-auto" style="width: 56px; height: 56px;">
                <i class="bi bi-collection fs-3"></i>
            </div>
            <h6 class="fw-bold text-dark mb-1">No Academic Classes Found</h6>
            <p class="text-secondary small mb-3">You haven't created any academic classes yet. Start by creating your first FYP class cohort.</p>
            <div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-plus-circle me-1"></i> Create Your First Class
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($classes as $c): ?>
                <div class="col-12 col-md-6">
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 h-100">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h6 class="fw-bold text-dark mb-1">
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . (int)$c['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark">
                                        <?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </h6>
                                <div class="d-flex align-items-center gap-1 flex-wrap small text-secondary">
                                    <span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($c['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span>&bull;</span>
                                    <span><?php echo htmlspecialchars($c['department_name'] ?? 'Faculty'); ?></span>
                                </div>
                            </div>
                            <span class="badge bg-<?php echo ($c['status'] === 'active') ? 'success' : 'secondary'; ?>-subtle text-<?php echo ($c['status'] === 'active') ? 'success' : 'secondary'; ?> border">
                                <?php echo ucfirst($c['status'] ?? 'active'); ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top small text-secondary">
                            <div>
                                <i class="bi bi-people me-1"></i><strong><?php echo (int)($c['enrolled_students_count'] ?? 0); ?></strong> Students
                                <span class="mx-1">&bull;</span>
                                <i class="bi bi-microsoft-teams me-1"></i><strong><?php echo (int)($c['groups_count'] ?? 0); ?></strong> Groups
                            </div>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . (int)$c['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm py-1 px-2 fw-semibold">
                                <i class="bi bi-gear me-1" aria-hidden="true"></i>Manage &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

