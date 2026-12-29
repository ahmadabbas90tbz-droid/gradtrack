<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');

$admJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
$admSum = $adminSummaryMetrics ?? [];
$pendingResets = isset($pendingResetsCount) ? (int)$pendingResetsCount : 0;
$pendingStudentsQueue = (int)($admSum['pending_approval'] ?? $metrics['pending_students'] ?? 0);
$pendingSupervisorsQueue = (int)($admSum['pending_supervisor_approval'] ?? $metrics['pending_supervisors'] ?? 0);

// Build active filter query string & human-readable summary
$activeFilterQuery = [];
$activeFilterLabels = [];
if (!empty($filters['department_id'])) {
    $activeFilterQuery['department_id'] = $filters['department_id'];
    foreach ($departments as $d) {
        if ((string)$d['id'] === (string)$filters['department_id']) {
            $activeFilterLabels[] = $d['code'] ?: $d['name'];
            break;
        }
    }
}
if (!empty($filters['academic_session'])) {
    $activeFilterQuery['academic_session'] = $filters['academic_session'];
    $activeFilterLabels[] = 'Session: ' . $filters['academic_session'];
}
if (!empty($filters['cohort_id'])) {
    $activeFilterQuery['cohort_id'] = $filters['cohort_id'];
    foreach ($cohorts as $c) {
        if ((string)$c['id'] === (string)$filters['cohort_id']) {
            $activeFilterLabels[] = $c['label'];
            break;
        }
    }
}
if (!empty($filters['supervisor_id'])) {
    $activeFilterQuery['supervisor_id'] = $filters['supervisor_id'];
    foreach ($supervisors as $sup) {
        if ((string)$sup['id'] === (string)$filters['supervisor_id']) {
            $activeFilterLabels[] = $sup['name'];
            break;
        }
    }
}
$analyticsQueryStr = !empty($activeFilterQuery) ? ('?' . http_build_query($activeFilterQuery)) : '';
$activeFilterSummaryText = !empty($activeFilterLabels) ? implode(' · ', $activeFilterLabels) : '';

$admChartColors = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#06b6d4', '#ec4899', '#64748b', '#3b82f6'];

// Primary Dashboard Chart 1: Students by Department (horizontal bar)
$stuDeptRows = is_array($chartData['students_by_dept'] ?? null) ? $chartData['students_by_dept'] : [];
$admSpecStudentsDept = [
    'canvasId' => 'chartStudentsByDept',
    'widgetId' => 'adm_chart_students_dept',
    'defaultType' => 'horizontalBar',
    'height' => 230,
    'labels' => array_values(array_map(static fn($d) => (string)($d['code'] ?: ($d['name'] ?? '')), $stuDeptRows)),
    'datasets' => [[
        'label' => 'Students',
        'data' => array_values(array_map(static fn($d) => (int)($d['count'] ?? 0), $stuDeptRows)),
        'backgroundColor' => '#2563eb',
        'borderRadius' => 5,
    ]],
    'options' => ['stepSize' => 1, 'emptyMessage' => 'No student department records match current filters.'],
];

// Primary Dashboard Chart 2: Proposal Status (ordered horizontal bars matching Reference 1)
$propRows = is_array($chartData['proposal_status'] ?? null) ? $chartData['proposal_status'] : [];
$propLabels = [];
$propData = [];
$propColors = [];
foreach ($propRows as $pr) {
    $st = (string)($pr['status'] ?? '');
    $lbl = (string)($pr['label'] ?? ($st !== '' ? ucfirst(str_replace('_', ' ', $st)) : 'Unknown'));
    $propLabels[] = $lbl;
    $propData[] = (int)($pr['count'] ?? 0);
    $propColors[] = match ($st) {
        'not_submitted' => '#2563eb',
        'pending_review' => '#f59e0b',
        'approved' => '#10b981',
        'rejected' => '#ef4444',
        default => '#64748b',
    };
}
$admSpecProposalStatus = [
    'canvasId' => 'chartProposalStatus',
    'widgetId' => 'adm_chart_proposal_status',
    'defaultType' => 'horizontalBar',
    'height' => 230,
    'labels' => $propLabels,
    'datasets' => [[
        'label' => 'Groups',
        'data' => $propData,
        'backgroundColor' => $propColors,
        'borderRadius' => 5,
    ]],
    'options' => ['stepSize' => 1, 'emptyMessage' => 'No FYP group proposal records match current filters.'],
];

// Secondary / Optional Chart Specs (available via Customize Dashboard)
$supDeptRows = is_array($chartData['supervisors_by_dept'] ?? null) ? $chartData['supervisors_by_dept'] : [];
$admSpecSupDept = [
    'canvasId' => 'chartSupervisorsByDept',
    'widgetId' => 'adm_chart_sup_dept',
    'defaultType' => 'doughnut',
    'height' => 240,
    'labels' => array_values(array_map(static fn($d) => (string)($d['code'] ?: ($d['name'] ?? '')), $supDeptRows)),
    'datasets' => [[
        'label' => 'Supervisors',
        'data' => array_values(array_map(static fn($d) => (int)($d['count'] ?? 0), $supDeptRows)),
        'backgroundColor' => $admChartColors,
    ]],
    'options' => ['cutout' => '55%', 'emptyMessage' => 'No supervisor records match current filters.'],
];

$grpDeptRows = is_array($chartData['groups_by_dept'] ?? null) ? $chartData['groups_by_dept'] : [];
$admSpecGroupsDept = [
    'canvasId' => 'chartGroupsByDept',
    'widgetId' => 'adm_chart_groups_dept',
    'defaultType' => 'bar',
    'height' => 240,
    'labels' => array_values(array_map(static fn($d) => (string)($d['code'] ?: ($d['name'] ?? '')), $grpDeptRows)),
    'datasets' => [[
        'label' => 'FYP Groups',
        'data' => array_values(array_map(static fn($d) => (int)($d['count'] ?? 0), $grpDeptRows)),
        'backgroundColor' => '#06b6d4',
        'borderRadius' => 4,
    ]],
    'options' => ['stepSize' => 1, 'emptyMessage' => 'No formed FYP groups match current filters.'],
];

$weekRows = is_array($chartData['task_weekly_trends'] ?? null) ? $chartData['task_weekly_trends'] : [];
$admSpecWeeklyTrends = [
    'canvasId' => 'chartWeeklyTrends',
    'widgetId' => 'adm_chart_weekly_trends',
    'defaultType' => 'line',
    'height' => 240,
    'labels' => array_values(array_map(static fn($t) => 'Week ' . (string)($t['week_number'] ?? ''), $weekRows)),
    'datasets' => [
        [
            'label' => 'Assigned Tasks',
            'data' => array_values(array_map(static fn($t) => (int)($t['total'] ?? 0), $weekRows)),
            'borderColor' => '#2563eb',
            'backgroundColor' => 'rgba(37, 99, 235, 0.12)',
            'tension' => 0.2,
            'fill' => false,
        ],
        [
            'label' => 'Approved Tasks',
            'data' => array_values(array_map(static fn($t) => (int)($t['approved'] ?? 0), $weekRows)),
            'borderColor' => '#10b981',
            'backgroundColor' => 'rgba(16, 185, 129, 0.12)',
            'tension' => 0.2,
            'fill' => false,
        ],
    ],
    'options' => ['stepSize' => 1, 'showLegend' => true, 'emptyMessage' => 'No weekly deliverable trends recorded yet.'],
];

$subStats = is_array($chartData['submission_stats'] ?? null) ? $chartData['submission_stats'] : [];
$admSpecOntimeLate = [
    'canvasId' => 'chartOntimeLate',
    'widgetId' => 'adm_chart_ontime_late',
    'defaultType' => 'doughnut',
    'height' => 240,
    'labels' => ['On-Time', 'Late Submissions'],
    'datasets' => [[
        'label' => 'Submissions',
        'data' => [(int)($subStats['ontime_submissions'] ?? 0), (int)($subStats['late_submissions'] ?? 0)],
        'backgroundColor' => ['#10b981', '#ef4444'],
    ]],
    'options' => ['cutout' => '55%', 'emptyMessage' => 'No graded submissions recorded yet.'],
];

$clsRows = is_array($chartData['class_status'] ?? null) ? $chartData['class_status'] : [];
$admSpecClassStatus = [
    'canvasId' => 'chartClassStatus',
    'widgetId' => 'adm_chart_class_status',
    'defaultType' => 'doughnut',
    'height' => 240,
    'labels' => array_values(array_map(static fn($c) => strtoupper((string)($c['status'] ?? '')), $clsRows)),
    'datasets' => [[
        'label' => 'Classes',
        'data' => array_values(array_map(static fn($c) => (int)($c['count'] ?? 0), $clsRows)),
        'backgroundColor' => ['#10b981', '#94a3b8'],
    ]],
    'options' => ['cutout' => '55%', 'emptyMessage' => 'No FYP classes configured yet.'],
];

$enrRows = is_array($chartData['enrollment_trends'] ?? null) ? $chartData['enrollment_trends'] : [];
$admSpecEnrollmentTrends = [
    'canvasId' => 'chartEnrollmentTrends',
    'widgetId' => 'adm_chart_enrollment_trends',
    'defaultType' => 'bar',
    'height' => 240,
    'labels' => array_values(array_map(static fn($e) => (string)($e['session_name'] ?? ''), $enrRows)),
    'datasets' => [[
        'label' => 'Approved Enrollments',
        'data' => array_values(array_map(static fn($e) => (int)($e['enrolled_count'] ?? 0), $enrRows)),
        'backgroundColor' => '#2563eb',
        'borderRadius' => 4,
    ]],
    'options' => ['stepSize' => 1, 'emptyMessage' => 'No approved class enrollments recorded yet.'],
];

$admPendingStuTotal = (int)($admSum['pending_approval'] ?? 0) + (int)($admSum['pending_email'] ?? 0);
$admSpecAccountHealth = [
    'canvasId' => 'chartAccountHealth',
    'widgetId' => 'adm_chart_account_health',
    'defaultType' => 'doughnut',
    'height' => 240,
    'labels' => ['Active Students', 'Pending Students', 'Suspended Students', 'Active Supervisors', 'Pending Supervisors', 'Suspended Supervisors'],
    'datasets' => [[
        'label' => 'Accounts',
        'data' => [
            (int)($admSum['active_students'] ?? 0),
            $admPendingStuTotal,
            (int)($admSum['suspended_students'] ?? 0),
            (int)($admSum['active_supervisors'] ?? 0),
            (int)($admSum['pending_supervisor_approval'] ?? 0),
            (int)($admSum['suspended_supervisors'] ?? 0),
        ],
        'backgroundColor' => ['#10b981', '#f59e0b', '#ef4444', '#2563eb', '#8b5cf6', '#64748b'],
    ]],
    'options' => ['cutout' => '55%', 'emptyMessage' => 'No user accounts registered yet.'],
];

$totalGroupsVal = (int)($metrics['total_groups'] ?? 0);
$totalSoloVal = (int)($metrics['total_solo_projects'] ?? 0);
$submittedGroupsVal = (int)($metrics['submitted_groups_count'] ?? 0);
$activeDeptsCount = (int)($metrics['active_departments_count'] ?? 0);
if ($activeDeptsCount <= 0) {
    $activeDeptsCount = (int)($metrics['total_departments'] ?? 0);
}
?>

<style>
/* Scoped styles for redesigned Admin Dashboard (does not affect Student/Supervisor portals) */
.gt-adm-v2-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.gt-adm-v2-kpi:hover {
    border-color: #bfdbfe;
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.07);
}
.gt-adm-v2-kpi-icon {
    width: 44px;
    height: 44px;
    border-radius: 999px;
    background: #eff6ff;
    color: #2563eb;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    flex-shrink: 0;
}
.gt-adm-v2-kpi-val {
    font-size: 1.85rem;
    font-weight: 800;
    line-height: 1.1;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.gt-adm-v2-kpi-sub {
    font-size: 0.78rem;
    color: #64748b;
    margin-top: 6px;
}
.gt-adm-v2-attn-item + .gt-adm-v2-attn-item {
    border-top: 1px solid #e2e8f0;
    padding-top: 12px;
    margin-top: 12px;
}
@media (min-width: 768px) {
    .gt-adm-v2-attn-item + .gt-adm-v2-attn-item {
        border-top: 0;
        padding-top: 0;
        margin-top: 0;
        border-left: 1px solid #e2e8f0;
        padding-left: 20px;
    }
}
@media (max-width: 991.98px) {
    .gt-dash-grid[data-gt-dashboard="admin_dashboard"] .gt-dash-widget.gt-dash-span-3 {
        grid-column: span 6;
    }
}
.gt-adm-v2-prop-row {
    display: grid;
    grid-template-columns: 112px 1fr 28px;
    gap: 10px;
    align-items: center;
    margin-bottom: 14px;
    font-size: 0.85rem;
}
.gt-adm-v2-prop-track {
    height: 12px;
    background: #f1f5f9;
    border-radius: 999px;
    overflow: hidden;
}
.gt-adm-v2-prop-fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.35s ease;
}
</style>

<!-- Header -->
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-3 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1" style="font-size: 1.7rem; letter-spacing: -0.02em;">Admin Dashboard</h2>
        <p class="text-secondary small mb-0">
            Institution-wide overview.
            <?php if ($activeFilterSummaryText !== ''): ?>
                <span class="ms-1 text-primary fw-medium">&middot; <?php echo htmlspecialchars($activeFilterSummaryText, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm" id="admDashFilterToggleBtn" aria-expanded="<?php echo !empty($activeFilterQuery) ? 'true' : 'false'; ?>" aria-controls="admDashFiltersPanel">
            <i class="bi bi-funnel me-1"></i> Filters<?php if (!empty($activeFilterQuery)): ?> <span class="badge bg-white text-primary ms-1"><?php echo count($activeFilterQuery); ?></span><?php endif; ?>
        </button>
    </div>
</div>

<!-- Collapsible Filters Panel (Closed by default unless filters are active) -->
<div class="gt-adm-v2-card p-3 mb-4 <?php echo !empty($activeFilterQuery) ? '' : 'd-none'; ?>" id="admDashFiltersPanel">
    <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-end">
        <div class="col-lg-3 col-md-6 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Department</label>
            <select name="department_id" class="form-select form-select-sm">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?php echo (int)$d['id']; ?>" <?php echo ((string)($filters['department_id'] ?? '') === (string)$d['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($d['name'] . ' (' . $d['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Session</label>
            <select name="academic_session" class="form-select form-select-sm">
                <option value="">All Sessions</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo htmlspecialchars($s['academic_session'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($filters['academic_session'] ?? '') === $s['academic_session']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($s['academic_session'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Cohort</label>
            <select name="cohort_id" class="form-select form-select-sm">
                <option value="">All Cohorts</option>
                <?php foreach ($cohorts as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo ((string)($filters['cohort_id'] ?? '') === (string)$c['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Supervisor</label>
            <select name="supervisor_id" class="form-select form-select-sm">
                <option value="">All Supervisors</option>
                <?php foreach ($supervisors as $sup): ?>
                    <option value="<?php echo (int)$sup['id']; ?>" <?php echo ((string)($filters['supervisor_id'] ?? '') === (string)$sup['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($sup['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-3 col-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Apply</button>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset
            </a>
        </div>
    </form>
</div>

<?php echo gt_dashboard_edit_toolbar('admin_dashboard', 'Admin Dashboard'); ?>

<div class="gt-dash-grid mb-4" data-gt-dashboard="admin_dashboard" id="gtDashGrid">

    <!-- 1. Total Students (Default KPI) -->
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_students">
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card gt-adm-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold text-dark small mb-2">Total Students</div>
                        <div class="gt-adm-v2-kpi-val" data-adm-metric="total_students"><?php echo number_format((int)$metrics['total_students']); ?></div>
                    </div>
                    <span class="gt-adm-v2-kpi-icon"><i class="bi bi-people-fill"></i></span>
                </div>
                <div class="gt-adm-v2-kpi-sub">
                    <span data-adm-metric="active_students"><?php echo number_format((int)$metrics['active_students']); ?></span> active &middot;
                    <span data-adm-metric="suspended_students"><?php echo number_format((int)$metrics['suspended_students']); ?></span> suspended
                </div>
            </a>
        </div>
    </section>

    <!-- 2. Total Supervisors (Default KPI) -->
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_supervisors">
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card gt-adm-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold text-dark small mb-2">Total Supervisors</div>
                        <div class="gt-adm-v2-kpi-val" data-adm-metric="total_supervisors"><?php echo number_format((int)$metrics['total_supervisors']); ?></div>
                    </div>
                    <span class="gt-adm-v2-kpi-icon"><i class="bi bi-person-badge"></i></span>
                </div>
                <div class="gt-adm-v2-kpi-sub">
                    <span data-adm-metric="active_supervisors"><?php echo number_format((int)$metrics['active_supervisors']); ?></span> active
                </div>
            </a>
        </div>
    </section>

    <!-- 3. Active Classes (Default KPI) -->
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_classes">
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/classes', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card gt-adm-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold text-dark small mb-2">Active Classes</div>
                        <div class="gt-adm-v2-kpi-val" data-adm-metric="active_classes"><?php echo number_format((int)$metrics['active_classes']); ?></div>
                    </div>
                    <span class="gt-adm-v2-kpi-icon"><i class="bi bi-mortarboard"></i></span>
                </div>
                <div class="gt-adm-v2-kpi-sub">
                    Across <?php echo number_format($activeDeptsCount); ?> department<?php echo $activeDeptsCount === 1 ? '' : 's'; ?>
                </div>
            </a>
        </div>
    </section>

    <!-- 4. FYP Groups (Default KPI) -->
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_groups">
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/academics', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card gt-adm-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold text-dark small mb-2">FYP Groups</div>
                        <div class="gt-adm-v2-kpi-val" data-adm-metric="total_groups"><?php echo number_format($totalGroupsVal); ?></div>
                    </div>
                    <span class="gt-adm-v2-kpi-icon"><i class="bi bi-layers"></i></span>
                </div>
                <div class="gt-adm-v2-kpi-sub">
                    Registered project groups<?php echo $totalSoloVal > 0 ? (' &middot; ' . number_format($totalSoloVal) . ' solo') : ''; ?>
                </div>
            </a>
        </div>
    </section>

    <!-- 5. Compact Needs Attention Panel (Default) -->
    <section class="gt-dash-widget gt-dash-span-12" data-gt-widget="adm_widget_needs_attention">
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 p-md-4">
                <h5 class="fw-bold text-dark mb-3" style="font-size: 1.05rem;">Needs Attention</h5>
                <div class="row g-0">
                    <div class="col-md-4 gt-adm-v2-attn-item pe-md-3">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold text-dark small">Student approvals</div>
                                <div class="small <?php echo $pendingStudentsQueue > 0 ? 'text-warning-emphasis fw-semibold' : 'text-secondary'; ?>">
                                    <span data-adm-pending="students"><?php echo number_format($pendingStudentsQueue); ?></span> pending
                                </div>
                            </div>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none text-nowrap">
                                View queue &rarr;
                            </a>
                        </div>
                    </div>
                    <div class="col-md-4 gt-adm-v2-attn-item pe-md-3">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold text-dark small">Supervisor verification</div>
                                <div class="small <?php echo $pendingSupervisorsQueue > 0 ? 'text-warning-emphasis fw-semibold' : 'text-secondary'; ?>">
                                    <span data-adm-pending="supervisors"><?php echo number_format($pendingSupervisorsQueue); ?></span> pending
                                </div>
                            </div>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/supervisors?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none text-nowrap">
                                View queue &rarr;
                            </a>
                        </div>
                    </div>
                    <div class="col-md-4 gt-adm-v2-attn-item">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold text-dark small">Password reset requests</div>
                                <div class="small <?php echo $pendingResets > 0 ? 'text-danger fw-semibold' : 'text-secondary'; ?>">
                                    <span data-adm-pending="resets"><?php echo number_format($pendingResets); ?></span> pending
                                </div>
                            </div>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/password-resets', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none text-nowrap">
                                View queue &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Overview Section Header -->
            <div class="d-flex justify-content-between align-items-center mt-4 mb-1">
                <h5 class="fw-bold text-dark mb-0" style="font-size: 1.2rem;">Overview</h5>
                <a href="<?php echo htmlspecialchars($baseUrl . '/admin/analytics' . $analyticsQueryStr, ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none">
                    Full Analytics &rarr;
                </a>
            </div>
        </div>
    </section>

    <!-- 6. Students by Department Chart (Default) -->
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_students_dept">
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-dark mb-0">Students by Department</h6>
                </div>
                <div class="gt-dash-chart-box" style="height: 230px;">
                    <canvas id="chartStudentsByDept" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none">
                        <span class="small text-muted gt-dash-chart-empty-text">No student department records match current filters.</span>
                    </div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecStudentsDept, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>

    <!-- 7. Proposal Status Chart (Default) -->
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_proposal_status">
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 p-md-4 h-100">
                <div class="mb-3">
                    <h6 class="fw-bold text-dark mb-0">Proposal Status</h6>
                    <div class="small text-secondary mt-1">
                        <?php echo number_format($totalGroupsVal); ?> group<?php echo $totalGroupsVal === 1 ? '' : 's'; ?> &middot;
                        <?php echo number_format($submittedGroupsVal); ?> submitted
                    </div>
                </div>
                <div class="pt-1" id="admProposalStatusBars">
                    <?php
                    $propMax = max(1, ...array_map(static fn($r) => (int)($r['count'] ?? 0), $propRows ?: [['count' => 1]]));
                    foreach ($propRows as $idx => $pr):
                        $cnt = (int)($pr['count'] ?? 0);
                        $pct = $propMax > 0 ? round(($cnt / $propMax) * 100, 1) : 0;
                        $lbl = (string)($pr['label'] ?? ucfirst(str_replace('_', ' ', (string)($pr['status'] ?? ''))));
                        $barColor = $propColors[$idx] ?? '#2563eb';
                    ?>
                        <div class="gt-adm-v2-prop-row">
                            <span class="text-dark fw-medium text-truncate"><?php echo htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8'); ?></span>
                            <div class="gt-adm-v2-prop-track">
                                <div class="gt-adm-v2-prop-fill" style="width: <?php echo $pct; ?>%; background-color: <?php echo $barColor; ?>;"></div>
                            </div>
                            <span class="text-end fw-semibold text-dark"><?php echo number_format($cnt); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Hidden Optional Catalog Widgets (Available via Customize Dashboard -> Add Widget) -->
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_active_students" hidden>
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=active', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card d-block p-3 text-decoration-none h-100">
                <div class="text-muted small fw-semibold">Active Students</div>
                <div class="fs-4 fw-bold text-success mt-1"><?php echo number_format((int)$metrics['active_students']); ?></div>
                <div class="small text-secondary"><?php echo number_format((int)$metrics['suspended_students']); ?> suspended</div>
            </a>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_pending_students" hidden>
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/students?status=pending_admin_approval', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card d-block p-3 text-decoration-none h-100">
                <div class="text-muted small fw-semibold">Pending Student Approvals</div>
                <div class="fs-4 fw-bold text-warning mt-1"><?php echo number_format((int)$metrics['pending_students']); ?></div>
                <div class="small text-secondary">Awaiting review</div>
            </a>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_departments" hidden>
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/academics', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card d-block p-3 text-decoration-none h-100">
                <div class="text-muted small fw-semibold">Academic Departments</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?php echo number_format((int)$metrics['total_departments']); ?></div>
            </a>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_proposals" hidden>
        <div class="gt-dash-widget-body">
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/analytics?tab=projects', ENT_QUOTES, 'UTF-8'); ?>" class="gt-adm-v2-card d-block p-3 text-decoration-none h-100">
                <div class="text-muted small fw-semibold">Submitted Proposals</div>
                <div class="fs-4 fw-bold text-primary mt-1"><?php echo number_format((int)$metrics['total_submitted_proposals']); ?></div>
            </a>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_approved_proposals" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Approved Proposals</div>
                <div class="fs-4 fw-bold text-success mt-1"><?php echo number_format((int)$metrics['approved_proposals']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_rejected_proposals" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Rejected Proposals</div>
                <div class="fs-4 fw-bold text-danger mt-1"><?php echo number_format((int)$metrics['rejected_proposals']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_total_tasks" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Total Assigned Tasks</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?php echo number_format((int)$metrics['total_assigned_tasks']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_submitted_tasks" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Submitted Tasks</div>
                <div class="fs-4 fw-bold text-info mt-1"><?php echo number_format((int)$metrics['submitted_tasks']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_approved_tasks" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Approved Tasks</div>
                <div class="fs-4 fw-bold text-success mt-1"><?php echo number_format((int)$metrics['approved_tasks']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_overdue_tasks" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Overdue Tasks</div>
                <div class="fs-4 fw-bold text-danger mt-1"><?php echo number_format((int)$metrics['overdue_tasks']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_active_sup" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Active Supervisors</div>
                <div class="fs-4 fw-bold text-success mt-1"><?php echo number_format((int)$metrics['active_supervisors']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-3" data-gt-widget="adm_kpi_pending_sup" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <div class="text-muted small fw-semibold">Pending Supervisors</div>
                <div class="fs-4 fw-bold text-warning mt-1"><?php echo number_format((int)$metrics['pending_supervisors']); ?></div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_sup_dept" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">Supervisors by Department</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartSupervisorsByDept" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecSupDept, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_groups_dept" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">FYP Groups by Department</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartGroupsByDept" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecGroupsDept, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_weekly_trends" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">Weekly Task Completion Trends</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartWeeklyTrends" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecWeeklyTrends, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_ontime_late" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">On-Time vs Late Submissions</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartOntimeLate" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecOntimeLate, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_class_status" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">Active vs Archived Classes</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartClassStatus" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecClassStatus, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_enrollment_trends" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">Enrollment by Session</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartEnrollmentTrends" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecEnrollmentTrends, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
    <section class="gt-dash-widget gt-dash-span-6" data-gt-widget="adm_chart_account_health" hidden>
        <div class="gt-dash-widget-body">
            <div class="gt-adm-v2-card p-3 h-100">
                <h6 class="fw-bold text-dark mb-3">Account Lifecycle &amp; Status</h6>
                <div class="gt-dash-chart-box" style="height: 240px;">
                    <canvas id="chartAccountHealth" data-gt-chart-canvas></canvas>
                    <div class="gt-dash-chart-empty d-none"><span class="small text-muted gt-dash-chart-empty-text">No data.</span></div>
                    <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($admSpecAccountHealth, $admJsonFlags); ?></script>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('admDashFilterToggleBtn');
    const panel = document.getElementById('admDashFiltersPanel');
    if (toggleBtn && panel) {
        toggleBtn.addEventListener('click', function () {
            const isHidden = panel.classList.toggle('d-none');
            toggleBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
        });
    }
});
</script>
