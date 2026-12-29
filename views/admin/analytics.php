<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');

$activeTab = in_array($activeTab ?? 'students', ['students', 'supervisors', 'projects', 'tasks'], true) ? $activeTab : 'students';
$deptBreakdown = is_array($deptBreakdown ?? null) ? $deptBreakdown : [];
$supDeptBreakdown = is_array($supDeptBreakdown ?? null) ? $supDeptBreakdown : [];
$classBreakdown = is_array($classBreakdown ?? null) ? $classBreakdown : [];

// Build human-readable filter summary
$filterDeptLabel = 'All departments';
if (!empty($filters['department_id'])) {
    foreach ($departments as $d) {
        if ((string)$d['id'] === (string)$filters['department_id']) {
            $filterDeptLabel = $d['name'] . ' (' . $d['code'] . ')';
            break;
        }
    }
}
$filterSessionLabel = !empty($filters['academic_session']) ? ('Session: ' . $filters['academic_session']) : 'All sessions';
$filterCohortLabel = 'All cohorts';
if (!empty($filters['cohort_id'])) {
    foreach ($cohorts as $c) {
        if ((string)$c['id'] === (string)$filters['cohort_id']) {
            $filterCohortLabel = $c['label'];
            break;
        }
    }
}
$filterSupLabel = 'All supervisors';
if (!empty($filters['supervisor_id'])) {
    foreach ($supervisors as $sup) {
        if ((string)$sup['id'] === (string)$filters['supervisor_id']) {
            $filterSupLabel = $sup['name'];
            break;
        }
    }
}
$activeFilterSummary = implode(' · ', [$filterDeptLabel, $filterSessionLabel, $filterCohortLabel, $filterSupLabel]);
$hasActiveFilters = !empty($filters['department_id']) || !empty($filters['academic_session']) || !empty($filters['cohort_id']) || !empty($filters['supervisor_id']);

// Query string preserving active filters for API polling and Export links
$filterQueryArr = array_filter([
    'department_id' => $filters['department_id'] ?? '',
    'academic_session' => $filters['academic_session'] ?? '',
    'cohort_id' => $filters['cohort_id'] ?? '',
    'supervisor_id' => $filters['supervisor_id'] ?? '',
], static fn($v) => $v !== '' && $v !== null);
$filterQs = http_build_query($filterQueryArr);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
$reportCatMap = [
    'students' => 'admin_students',
    'supervisors' => 'admin_supervisors',
    'projects' => 'admin_univ_overview',
    'tasks' => 'admin_univ_overview',
];
$initialReportCat = $reportCatMap[$activeTab] ?? 'admin_univ_overview';
$initialExportHref = $baseUrl . '/reports?category=' . urlencode($initialReportCat) . ($filterQs !== '' ? '&' . $filterQs : '');
?>

<style>
.gt-an-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}
.gt-an-kpi-icon {
    width: 42px;
    height: 42px;
    border-radius: 999px;
    background: #eff6ff;
    color: #2563eb;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    flex-shrink: 0;
}
.gt-an-kpi-val {
    font-size: 1.75rem;
    font-weight: 800;
    line-height: 1.1;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.gt-an-tabs {
    display: flex;
    gap: 24px;
    border-bottom: 1px solid #e2e8f0;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.gt-an-tab {
    background: transparent;
    border: 0;
    border-bottom: 2.5px solid transparent;
    padding: 10px 2px 12px;
    font-size: 0.95rem;
    font-weight: 600;
    color: #64748b;
    cursor: pointer;
    white-space: nowrap;
    transition: color 0.15s ease, border-color 0.15s ease;
}
.gt-an-tab:hover {
    color: #1e293b;
}
.gt-an-tab.active {
    color: #2563eb;
    border-bottom-color: #2563eb;
}
.gt-an-chart-wrap {
    position: relative;
    height: 255px;
    width: 100%;
}
.gt-an-empty {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    color: #64748b;
    background: #f8fafc;
    border-radius: 10px;
    padding: 16px;
}
</style>

<!-- Top Back Button -->
<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/admin/dashboard'); ?>
</div>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1" style="font-size: 1.7rem; letter-spacing: -0.02em;">Full Analytics</h2>
        <p class="text-secondary small mb-1">Explore detailed insights by category.</p>
        <div class="small text-muted" id="anFilterSummary"><?php echo htmlspecialchars($activeFilterSummary, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="<?php echo htmlspecialchars($initialExportHref, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 fw-semibold bg-white" id="anExportBtn">
            <i class="bi bi-download me-1"></i> Export Report
        </a>
        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm" id="anFilterToggleBtn" aria-expanded="<?php echo $hasActiveFilters ? 'true' : 'false'; ?>" aria-controls="anFiltersPanel">
            <i class="bi bi-funnel me-1"></i> Filters<?php if ($hasActiveFilters): ?> <span class="badge bg-white text-primary ms-1"><?php echo count($filterQueryArr); ?></span><?php endif; ?>
        </button>
    </div>
</div>

<!-- Collapsible Filters Panel -->
<div class="gt-an-card p-3 mb-4 <?php echo $hasActiveFilters ? '' : 'd-none'; ?>" id="anFiltersPanel">
    <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/admin/analytics', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-end" id="anFilterForm">
        <input type="hidden" name="tab" id="anFilterTabInput" value="<?php echo htmlspecialchars($activeTab, ENT_QUOTES, 'UTF-8'); ?>">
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
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/analytics?tab=' . urlencode($activeTab), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset</a>
        </div>
    </form>
</div>

<!-- Error Notice for Live Refresh Failures -->
<div class="alert alert-warning py-2 px-3 small d-none mb-3" id="anRefreshError">
    <i class="bi bi-exclamation-triangle me-1"></i> Unable to refresh live analytics right now. Displaying last loaded data.
</div>

<!-- Category Tabs -->
<div class="gt-an-tabs mb-4" role="tablist" aria-label="Analytics categories">
    <button type="button" class="gt-an-tab <?php echo $activeTab === 'students' ? 'active' : ''; ?>" data-an-tab="students" role="tab" aria-selected="<?php echo $activeTab === 'students' ? 'true' : 'false'; ?>">Students</button>
    <button type="button" class="gt-an-tab <?php echo $activeTab === 'supervisors' ? 'active' : ''; ?>" data-an-tab="supervisors" role="tab" aria-selected="<?php echo $activeTab === 'supervisors' ? 'true' : 'false'; ?>">Supervisors</button>
    <button type="button" class="gt-an-tab <?php echo $activeTab === 'projects' ? 'active' : ''; ?>" data-an-tab="projects" role="tab" aria-selected="<?php echo $activeTab === 'projects' ? 'true' : 'false'; ?>">Projects</button>
    <button type="button" class="gt-an-tab <?php echo $activeTab === 'tasks' ? 'active' : ''; ?>" data-an-tab="tasks" role="tab" aria-selected="<?php echo $activeTab === 'tasks' ? 'true' : 'false'; ?>">Tasks</button>
</div>

<!-- TAB 1: STUDENTS -->
<div class="gt-an-panel <?php echo $activeTab === 'students' ? '' : 'd-none'; ?>" data-an-panel="students">
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Total Students</div>
                    <div class="gt-an-kpi-val" data-an-metric="total_students"><?php echo number_format((int)$metrics['total_students']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-people-fill"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Active Students</div>
                    <div class="gt-an-kpi-val" data-an-metric="active_students"><?php echo number_format((int)$metrics['active_students']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-person-check"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Pending Approvals</div>
                    <div class="gt-an-kpi-val" data-an-metric="pending_students"><?php echo number_format((int)$metrics['pending_students']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-clipboard-check"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Suspended Students</div>
                    <div class="gt-an-kpi-val" data-an-metric="suspended_students"><?php echo number_format((int)$metrics['suspended_students']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-person-slash"></i></span>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Students by Department</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartStuDept"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyStuDept"><i class="bi bi-bar-chart fs-4 mb-1 opacity-50"></i><span class="small">No department student records match current filters.</span></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Enrollment by Session</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartStuSession"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyStuSession"><i class="bi bi-calendar3 fs-4 mb-1 opacity-50"></i><span class="small">No approved enrollments match current filters.</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="gt-an-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold text-dark mb-0">Department Breakdown</h6>
            <span class="small text-secondary" id="anDeptBreakdownCount"><?php echo count($deptBreakdown); ?> department<?php echo count($deptBreakdown) === 1 ? '' : 's'; ?></span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead style="background: #eff6ff;">
                    <tr>
                        <th class="fw-semibold text-dark border-0 py-2 ps-3">Department</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center">Total Students</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center">Active</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center">Pending</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center pe-3">Suspended</th>
                    </tr>
                </thead>
                <tbody id="anDeptBreakdownBody">
                    <?php if (empty($deptBreakdown)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No department records match current filters.</td></tr>
                    <?php else: foreach ($deptBreakdown as $row): ?>
                        <tr>
                            <td class="ps-3 fw-medium text-dark"><?php echo htmlspecialchars(($row['code'] ?: $row['name']), ENT_QUOTES, 'UTF-8'); ?> <span class="text-muted fw-normal d-none d-md-inline">&middot; <?php echo htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td class="text-center fw-semibold"><?php echo (int)$row['total_students']; ?></td>
                            <td class="text-center"><?php echo (int)$row['active_students']; ?></td>
                            <td class="text-center"><?php echo (int)$row['pending_students']; ?></td>
                            <td class="text-center pe-3"><?php echo (int)$row['suspended_students']; ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 2: SUPERVISORS -->
<div class="gt-an-panel <?php echo $activeTab === 'supervisors' ? '' : 'd-none'; ?>" data-an-panel="supervisors">
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Total Supervisors</div>
                    <div class="gt-an-kpi-val" data-an-metric="total_supervisors"><?php echo number_format((int)$metrics['total_supervisors']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-person-badge"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Active Supervisors</div>
                    <div class="gt-an-kpi-val" data-an-metric="active_supervisors"><?php echo number_format((int)$metrics['active_supervisors']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-patch-check"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Pending Verifications</div>
                    <div class="gt-an-kpi-val" data-an-metric="pending_supervisors"><?php echo number_format((int)$metrics['pending_supervisors']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-hourglass-split"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Suspended</div>
                    <div class="gt-an-kpi-val" data-an-metric="suspended_supervisors"><?php echo number_format((int)$metrics['suspended_supervisors']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-person-x"></i></span>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Supervisors by Department</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartSupDept"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptySupDept"><i class="bi bi-pie-chart fs-4 mb-1 opacity-50"></i><span class="small">No supervisor department records match current filters.</span></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Account Status Distribution</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartSupStatus"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptySupStatus"><i class="bi bi-person-check fs-4 mb-1 opacity-50"></i><span class="small">No supervisor accounts match current filters.</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="gt-an-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold text-dark mb-0">Department Supervisor Breakdown</h6>
            <span class="small text-secondary"><?php echo count($supDeptBreakdown); ?> department<?php echo count($supDeptBreakdown) === 1 ? '' : 's'; ?> (distinct accounts)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead style="background: #eff6ff;">
                    <tr>
                        <th class="fw-semibold text-dark border-0 py-2 ps-3">Department</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center">Total</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center">Active</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center">Pending</th>
                        <th class="fw-semibold text-dark border-0 py-2 text-center pe-3">Suspended</th>
                    </tr>
                </thead>
                <tbody id="anSupBreakdownBody">
                    <?php if (empty($supDeptBreakdown)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No supervisor records match current filters.</td></tr>
                    <?php else: foreach ($supDeptBreakdown as $row): ?>
                        <tr>
                            <td class="ps-3 fw-medium text-dark"><?php echo htmlspecialchars(($row['code'] ?: $row['name']), ENT_QUOTES, 'UTF-8'); ?> <span class="text-muted fw-normal d-none d-md-inline">&middot; <?php echo htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td class="text-center fw-semibold"><?php echo (int)$row['total_supervisors']; ?></td>
                            <td class="text-center"><?php echo (int)$row['active_supervisors']; ?></td>
                            <td class="text-center"><?php echo (int)$row['pending_supervisors']; ?></td>
                            <td class="text-center pe-3"><?php echo (int)$row['suspended_supervisors']; ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 3: PROJECTS -->
<div class="gt-an-panel <?php echo $activeTab === 'projects' ? '' : 'd-none'; ?>" data-an-panel="projects">
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">FYP Groups</div>
                    <div class="gt-an-kpi-val" data-an-metric="total_groups"><?php echo number_format((int)$metrics['total_groups']); ?></div>
                    <?php if (!empty($metrics['total_solo_projects'])): ?>
                        <div class="small text-muted mt-1"><?php echo number_format((int)$metrics['total_solo_projects']); ?> Solo projects</div>
                    <?php endif; ?>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-layers"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Submitted Proposals</div>
                    <div class="gt-an-kpi-val" data-an-metric="total_submitted_proposals"><?php echo number_format((int)$metrics['total_submitted_proposals']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-file-earmark-text"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Approved Proposals</div>
                    <div class="gt-an-kpi-val" data-an-metric="approved_proposals"><?php echo number_format((int)$metrics['approved_proposals']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-file-earmark-check"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Rejected Proposals</div>
                    <div class="gt-an-kpi-val" data-an-metric="rejected_proposals"><?php echo number_format((int)$metrics['rejected_proposals']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-file-earmark-x"></i></span>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">FYP Groups by Department</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartGrpDept"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyGrpDept"><i class="bi bi-diagram-3 fs-4 mb-1 opacity-50"></i><span class="small">No FYP groups match current filters.</span></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Proposal Status</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartPropStatus"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyPropStatus"><i class="bi bi-file-earmark-text fs-4 mb-1 opacity-50"></i><span class="small">No proposal records match current filters.</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Active vs Archived Classes</h6>
                <div class="gt-an-chart-wrap" style="height: 220px;">
                    <canvas id="anChartClassStatus"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyClassStatus"><i class="bi bi-archive fs-4 mb-1 opacity-50"></i><span class="small">No classes match current filters.</span></div>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-dark mb-0">Academic Classes Summary</h6>
                    <span class="small text-secondary"><?php echo count($classBreakdown); ?> class<?php echo count($classBreakdown) === 1 ? '' : 'es'; ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead style="background: #eff6ff;">
                            <tr>
                                <th class="fw-semibold text-dark border-0 py-2 ps-3">Class</th>
                                <th class="fw-semibold text-dark border-0 py-2">Dept</th>
                                <th class="fw-semibold text-dark border-0 py-2">Session</th>
                                <th class="fw-semibold text-dark border-0 py-2 text-center">Groups</th>
                                <th class="fw-semibold text-dark border-0 py-2 text-center pe-3">Status</th>
                            </tr>
                        </thead>
                        <tbody id="anClassBreakdownBody">
                            <?php if (empty($classBreakdown)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No classes match current filters.</td></tr>
                            <?php else: foreach ($classBreakdown as $cls): ?>
                                <tr>
                                    <td class="ps-3 fw-medium text-dark"><?php echo htmlspecialchars($cls['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($cls['department_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($cls['academic_session'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="text-center fw-semibold"><?php echo (int)($cls['group_count'] ?? 0); ?></td>
                                    <td class="text-center pe-3">
                                        <span class="badge <?php echo ($cls['status'] ?? '') === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'; ?>">
                                            <?php echo htmlspecialchars(ucfirst((string)($cls['status'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- TAB 4: TASKS -->
<div class="gt-an-panel <?php echo $activeTab === 'tasks' ? '' : 'd-none'; ?>" data-an-panel="tasks">
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Total Assigned Tasks</div>
                    <div class="gt-an-kpi-val" data-an-metric="total_assigned_tasks"><?php echo number_format((int)$metrics['total_assigned_tasks']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-list-task"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Submitted Tasks</div>
                    <div class="gt-an-kpi-val" data-an-metric="submitted_tasks"><?php echo number_format((int)$metrics['submitted_tasks']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-clock-history"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Approved Tasks</div>
                    <div class="gt-an-kpi-val" data-an-metric="approved_tasks"><?php echo number_format((int)$metrics['approved_tasks']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-check2-circle"></i></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="gt-an-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="small fw-semibold text-secondary mb-1">Overdue Tasks</div>
                    <div class="gt-an-kpi-val" data-an-metric="overdue_tasks"><?php echo number_format((int)$metrics['overdue_tasks']); ?></div>
                </div>
                <span class="gt-an-kpi-icon"><i class="bi bi-exclamation-circle"></i></span>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">Weekly Task Completion Trends</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartWeeklyTasks"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyWeeklyTasks"><i class="bi bi-graph-up fs-4 mb-1 opacity-50"></i><span class="small">No weekly task activity recorded yet for the selected filters.</span></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="gt-an-card p-3 p-md-4 h-100">
                <h6 class="fw-bold text-dark mb-3">On-Time vs Late Submissions</h6>
                <div class="gt-an-chart-wrap">
                    <canvas id="anChartPunctuality"></canvas>
                    <div class="gt-an-empty d-none" id="anEmptyPunctuality"><i class="bi bi-stopwatch fs-4 mb-1 opacity-50"></i><span class="small">No task submissions recorded yet for the selected filters.</span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const baseUrl = <?php echo json_encode($baseUrl, $jsonFlags); ?>;
    const filterQs = <?php echo json_encode($filterQs, $jsonFlags); ?>;
    const reportCatMap = <?php echo json_encode($reportCatMap, $jsonFlags); ?>;
    let activeTab = <?php echo json_encode($activeTab, $jsonFlags); ?>;

    let currentMetrics = <?php echo json_encode($metrics, $jsonFlags); ?>;
    let currentChartsData = <?php echo json_encode($chartData, $jsonFlags); ?>;
    const chartInstances = {};
    let pollSeq = 0;
    let activeAbort = null;

    // Collapsible filter toggle
    const filterToggle = document.getElementById('anFilterToggleBtn');
    const filterPanel = document.getElementById('anFiltersPanel');
    if (filterToggle && filterPanel) {
        filterToggle.addEventListener('click', function () {
            const hidden = filterPanel.classList.toggle('d-none');
            filterToggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
        });
    }

    function destroyChart(key) {
        if (chartInstances[key]) {
            try { chartInstances[key].destroy(); } catch (e) {}
            delete chartInstances[key];
        }
    }

    function toggleEmpty(canvasId, emptyId, isEmpty) {
        const c = document.getElementById(canvasId);
        const e = document.getElementById(emptyId);
        if (c) c.classList.toggle('d-none', isEmpty);
        if (e) e.classList.toggle('d-none', !isEmpty);
    }

    function renderActiveTabCharts() {
        if (typeof Chart === 'undefined') return;
        const palette = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#06b6d4', '#64748b'];

        if (activeTab === 'students') {
            const stuDept = Array.isArray(currentChartsData.students_by_dept) ? currentChartsData.students_by_dept : [];
            const stuEmpty = stuDept.length === 0 || stuDept.every(r => parseInt(r.count || 0, 10) === 0);
            toggleEmpty('anChartStuDept', 'anEmptyStuDept', stuDept.length === 0);
            if (stuDept.length > 0) {
                destroyChart('stuDept');
                chartInstances.stuDept = new Chart(document.getElementById('anChartStuDept'), {
                    type: 'bar',
                    data: {
                        labels: stuDept.map(d => d.code || d.name),
                        datasets: [{ label: 'Students', data: stuDept.map(d => parseInt(d.count || 0, 10)), backgroundColor: '#2563eb', borderRadius: 5, barThickness: 18 }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }

            const enr = Array.isArray(currentChartsData.enrollment_trends) ? currentChartsData.enrollment_trends : [];
            toggleEmpty('anChartStuSession', 'anEmptyStuSession', enr.length === 0);
            if (enr.length > 0) {
                destroyChart('stuSession');
                chartInstances.stuSession = new Chart(document.getElementById('anChartStuSession'), {
                    type: 'bar',
                    data: {
                        labels: enr.map(e => e.session_name),
                        datasets: [{ label: 'Enrolled Students', data: enr.map(e => parseInt(e.enrolled_count || 0, 10)), backgroundColor: '#2563eb', borderRadius: 5, maxBarThickness: 72 }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }
        } else if (activeTab === 'supervisors') {
            const supDept = Array.isArray(currentChartsData.supervisors_by_dept) ? currentChartsData.supervisors_by_dept : [];
            const hasSupData = supDept.some(r => parseInt(r.count || 0, 10) > 0);
            toggleEmpty('anChartSupDept', 'anEmptySupDept', !hasSupData);
            if (hasSupData) {
                destroyChart('supDept');
                chartInstances.supDept = new Chart(document.getElementById('anChartSupDept'), {
                    type: 'doughnut',
                    data: {
                        labels: supDept.map(d => d.code || d.name),
                        datasets: [{ data: supDept.map(d => parseInt(d.count || 0, 10)), backgroundColor: palette }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '55%' }
                });
            }

            const sVals = [
                parseInt(currentMetrics.active_supervisors || 0, 10),
                parseInt(currentMetrics.pending_supervisors || 0, 10),
                parseInt(currentMetrics.suspended_supervisors || 0, 10)
            ];
            toggleEmpty('anChartSupStatus', 'anEmptySupStatus', sVals.every(v => v === 0));
            if (sVals.some(v => v > 0)) {
                destroyChart('supStatus');
                chartInstances.supStatus = new Chart(document.getElementById('anChartSupStatus'), {
                    type: 'bar',
                    data: {
                        labels: ['Active', 'Pending Verification', 'Suspended'],
                        datasets: [{ label: 'Supervisors', data: sVals, backgroundColor: ['#10b981', '#f59e0b', '#ef4444'], borderRadius: 5, maxBarThickness: 64 }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }
        } else if (activeTab === 'projects') {
            const grpDept = Array.isArray(currentChartsData.groups_by_dept) ? currentChartsData.groups_by_dept : [];
            const hasGrp = grpDept.some(r => parseInt(r.count || 0, 10) > 0);
            toggleEmpty('anChartGrpDept', 'anEmptyGrpDept', !hasGrp);
            if (hasGrp) {
                destroyChart('grpDept');
                chartInstances.grpDept = new Chart(document.getElementById('anChartGrpDept'), {
                    type: 'bar',
                    data: {
                        labels: grpDept.map(d => d.code || d.name),
                        datasets: [{ label: 'FYP Groups', data: grpDept.map(d => parseInt(d.count || 0, 10)), backgroundColor: '#2563eb', borderRadius: 5, maxBarThickness: 56 }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }

            const propRows = Array.isArray(currentChartsData.proposal_status) ? currentChartsData.proposal_status : [];
            const hasProp = propRows.some(r => parseInt(r.count || 0, 10) > 0);
            toggleEmpty('anChartPropStatus', 'anEmptyPropStatus', !hasProp);
            if (hasProp) {
                destroyChart('propStatus');
                chartInstances.propStatus = new Chart(document.getElementById('anChartPropStatus'), {
                    type: 'bar',
                    data: {
                        labels: propRows.map(p => p.label || p.status),
                        datasets: [{
                            label: 'Projects',
                            data: propRows.map(p => parseInt(p.count || 0, 10)),
                            backgroundColor: ['#2563eb', '#f59e0b', '#10b981', '#ef4444'],
                            borderRadius: 5
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }

            const clsRows = Array.isArray(currentChartsData.class_status) ? currentChartsData.class_status : [];
            const hasCls = clsRows.some(r => parseInt(r.count || 0, 10) > 0);
            toggleEmpty('anChartClassStatus', 'anEmptyClassStatus', !hasCls);
            if (hasCls) {
                destroyChart('classStatus');
                chartInstances.classStatus = new Chart(document.getElementById('anChartClassStatus'), {
                    type: 'doughnut',
                    data: {
                        labels: clsRows.map(c => (c.status || '').toUpperCase()),
                        datasets: [{ data: clsRows.map(c => parseInt(c.count || 0, 10)), backgroundColor: ['#10b981', '#94a3b8'] }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '55%' }
                });
            }
        } else if (activeTab === 'tasks') {
            const wk = Array.isArray(currentChartsData.task_weekly_trends) ? currentChartsData.task_weekly_trends : [];
            toggleEmpty('anChartWeeklyTasks', 'anEmptyWeeklyTasks', wk.length === 0);
            if (wk.length > 0) {
                destroyChart('weeklyTasks');
                chartInstances.weeklyTasks = new Chart(document.getElementById('anChartWeeklyTasks'), {
                    type: 'line',
                    data: {
                        labels: wk.map(t => 'Week ' + t.week_number),
                        datasets: [
                            { label: 'Assigned Tasks', data: wk.map(t => parseInt(t.total || 0, 10)), borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.1)', tension: 0.25 },
                            { label: 'Approved Tasks', data: wk.map(t => parseInt(t.approved || 0, 10)), borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,0.1)', tension: 0.25 }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            }

            const sub = currentChartsData.submission_stats || {};
            const onT = parseInt(sub.ontime_submissions || 0, 10);
            const late = parseInt(sub.late_submissions || 0, 10);
            toggleEmpty('anChartPunctuality', 'anEmptyPunctuality', (onT + late) === 0);
            if ((onT + late) > 0) {
                destroyChart('punctuality');
                chartInstances.punctuality = new Chart(document.getElementById('anChartPunctuality'), {
                    type: 'doughnut',
                    data: {
                        labels: ['On-Time', 'Late Submissions'],
                        datasets: [{ data: [onT, late], backgroundColor: ['#10b981', '#ef4444'] }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '55%' }
                });
            }
        }
    }

    function switchTab(tab) {
        activeTab = tab;
        document.querySelectorAll('.gt-an-tab').forEach(btn => {
            const isAct = btn.dataset.anTab === tab;
            btn.classList.toggle('active', isAct);
            btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
        });
        document.querySelectorAll('.gt-an-panel').forEach(p => {
            p.classList.toggle('d-none', p.dataset.anPanel !== tab);
        });
        const tabInput = document.getElementById('anFilterTabInput');
        if (tabInput) tabInput.value = tab;

        const exportBtn = document.getElementById('anExportBtn');
        if (exportBtn) {
            const cat = reportCatMap[tab] || 'admin_univ_overview';
            exportBtn.href = baseUrl + '/reports?category=' + encodeURIComponent(cat) + (filterQs ? '&' + filterQs : '');
        }

        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}

        renderActiveTabCharts();
    }

    document.querySelectorAll('.gt-an-tab').forEach(btn => {
        btn.addEventListener('click', function () {
            switchTab(this.dataset.anTab);
        });
    });

    function updateMetricsDom(m) {
        document.querySelectorAll('[data-an-metric]').forEach(el => {
            const key = el.getAttribute('data-an-metric');
            if (Object.prototype.hasOwnProperty.call(m, key)) {
                el.textContent = Number(m[key] || 0).toLocaleString();
            }
        });
    }

    // Live polling (60s, paused when tab hidden, race-condition safe)
    function pollAnalytics() {
        if (document.visibilityState !== 'visible') return;
        const seq = ++pollSeq;
        if (activeAbort) {
            try { activeAbort.abort(); } catch (e) {}
        }
        activeAbort = new AbortController();
        const errEl = document.getElementById('anRefreshError');

        fetch(baseUrl + '/api/analytics/admin' + (filterQs ? '?' + filterQs : ''), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: activeAbort.signal
        })
        .then(r => {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(data => {
            if (seq !== pollSeq || !data || data.status !== 'success') return;
            if (errEl) errEl.classList.add('d-none');
            currentMetrics = data.metrics || currentMetrics;
            currentChartsData = data.chartData || currentChartsData;
            updateMetricsDom(currentMetrics);
            renderActiveTabCharts();
        })
        .catch(err => {
            if (err && err.name === 'AbortError') return;
            if (seq === pollSeq && errEl) errEl.classList.remove('d-none');
        });
    }

    renderActiveTabCharts();
    setInterval(pollAnalytics, 60000);
});
</script>
