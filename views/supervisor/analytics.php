<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$activeTab = in_array($activeTab ?? 'overview', ['overview', 'projects', 'students', 'tasks'], true) ? $activeTab : 'overview';
$authorizedClasses = is_array($authorizedClasses ?? null) ? $authorizedClasses : [];
$sessions = is_array($sessions ?? null) ? $sessions : [];
$filters = is_array($filters ?? null) ? $filters : [];
$classOverview = is_array($classOverview ?? null) ? $classOverview : [];
$groupOverview = is_array($groupOverview ?? null) ? $groupOverview : [];
$soloProjects = is_array($soloProjects ?? null) ? $soloProjects : [];
$metrics = is_array($metrics ?? null) ? $metrics : [];
$chartData = is_array($chartData ?? null) ? $chartData : [];
$propCounts = is_array($propStatusCounts ?? null) ? $propStatusCounts : [
    'pending_review' => 0, 'not_submitted' => 0, 'approved' => 0, 'rejected' => 0,
];

$totalProjectsCount = count($groupOverview) + count($soloProjects);
if ($totalProjectsCount === 0 && !empty($metrics['total_supervised_groups'])) {
    $totalProjectsCount = (int)$metrics['total_supervised_groups'];
}
$totalTasksCount = (int)($metrics['total_weekly_tasks'] ?? 0);
$propMax = max(1, (int)$propCounts['pending_review'], (int)$propCounts['not_submitted'], (int)$propCounts['approved'], (int)$propCounts['rejected']);
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
?>

<style>
.gt-sa-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}
.gt-sa-icon {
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
.gt-sa-kpi-val {
    font-size: 1.75rem;
    font-weight: 800;
    line-height: 1.1;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.gt-sa-tabs {
    display: flex;
    gap: 24px;
    border-bottom: 1px solid #e2e8f0;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.gt-sa-tab {
    background: transparent;
    border: 0;
    border-bottom: 2.5px solid transparent;
    padding: 10px 2px 12px;
    font-size: 0.95rem;
    font-weight: 600;
    color: #64748b;
    cursor: pointer;
    white-space: nowrap;
}
.gt-sa-tab.active {
    color: #2563eb;
    border-bottom-color: #2563eb;
}
.gt-sa-prop-row {
    display: grid;
    grid-template-columns: 112px 1fr 28px;
    gap: 10px;
    align-items: center;
    margin-bottom: 13px;
    font-size: 0.86rem;
}
.gt-sa-prop-track {
    height: 11px;
    background: #f1f5f9;
    border-radius: 999px;
    overflow: hidden;
}
.gt-sa-prop-fill {
    height: 100%;
    border-radius: 999px;
}
.gt-sa-chart-wrap {
    position: relative;
    height: 255px;
    width: 100%;
}
.gt-sa-empty {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    background: #f8fafc;
    border-radius: 10px;
    color: #64748b;
    padding: 16px;
}
@media (max-width: 767.98px) {
    .gt-sa-wrap {
        padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
    }
}
</style>

<div class="gt-sa-wrap">
    <!-- Header with Back button -->
    <div class="d-flex align-items-center gap-3 mb-2">
        <?php echo smart_back_button($baseUrl . '/supervisor/dashboard'); ?>
        <div>
            <h2 class="fw-bold text-dark mb-0" style="font-size: 1.7rem; letter-spacing: -0.02em;">My Analytics</h2>
            <p class="text-secondary small mb-0">Project, student and task insights for your assigned classes.</p>
        </div>
    </div>

    <!-- Category Tabs -->
    <div class="gt-sa-tabs mb-3" role="tablist" aria-label="Analytics categories">
        <button type="button" class="gt-sa-tab <?php echo $activeTab === 'overview' ? 'active' : ''; ?>" data-sa-tab="overview" role="tab"><i class="bi bi-grid-1x2 me-1" aria-hidden="true"></i>Overview</button>
        <button type="button" class="gt-sa-tab <?php echo $activeTab === 'projects' ? 'active' : ''; ?>" data-sa-tab="projects" role="tab"><i class="bi bi-layers me-1" aria-hidden="true"></i>Projects</button>
        <button type="button" class="gt-sa-tab <?php echo $activeTab === 'students' ? 'active' : ''; ?>" data-sa-tab="students" role="tab"><i class="bi bi-people me-1" aria-hidden="true"></i>Students</button>
        <button type="button" class="gt-sa-tab <?php echo $activeTab === 'tasks' ? 'active' : ''; ?>" data-sa-tab="tasks" role="tab"><i class="bi bi-list-task me-1" aria-hidden="true"></i>Tasks</button>
    </div>

    <!-- Class & Session Filters -->
    <div class="gt-sa-card p-3 mb-4">
        <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/supervisor/analytics', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-end">
            <input type="hidden" name="tab" id="saFilterTabInput" value="<?php echo htmlspecialchars($activeTab, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="col-md-5 col-sm-6">
                <label class="form-label small fw-semibold text-secondary mb-1">Class</label>
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">All assigned classes</option>
                    <?php foreach ($authorizedClasses as $ac):
                        $acid = (int)($ac['id'] ?? $ac['class_id'] ?? 0);
                        $acLabel = trim((string)($ac['name'] ?? $ac['class_name'] ?? 'Class'));
                        if (!empty($ac['academic_session'])) $acLabel .= ' (' . $ac['academic_session'] . ')';
                    ?>
                        <option value="<?php echo $acid; ?>" <?php echo ((int)($filters['class_id'] ?? 0) === $acid) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($acLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 col-sm-6">
                <label class="form-label small fw-semibold text-secondary mb-1">Session</label>
                <select name="academic_session" class="form-select form-select-sm">
                    <option value="">All sessions</option>
                    <?php foreach ($sessions as $sess): ?>
                        <option value="<?php echo htmlspecialchars($sess, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($filters['academic_session'] ?? '') === $sess) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sess, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">
                    <i class="bi bi-funnel me-1"></i> Apply Filters
                </button>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/analytics?tab=' . urlencode($activeTab), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset</a>
            </div>
        </form>
    </div>

    <!-- TAB 1: OVERVIEW -->
    <div class="gt-sa-panel <?php echo $activeTab === 'overview' ? '' : 'd-none'; ?>" data-sa-panel="overview">
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <div class="small fw-semibold text-secondary mb-1">Assigned Classes</div>
                        <div class="gt-sa-kpi-val"><?php echo number_format((int)($metrics['total_assigned_classes'] ?? count($classOverview))); ?></div>
                    </div>
                    <span class="gt-sa-icon d-none d-sm-inline-flex"><i class="bi bi-mortarboard"></i></span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <div class="small fw-semibold text-secondary mb-1">Enrolled Students</div>
                        <div class="gt-sa-kpi-val"><?php echo number_format((int)($metrics['total_enrolled_students'] ?? 0)); ?></div>
                    </div>
                    <span class="gt-sa-icon d-none d-sm-inline-flex"><i class="bi bi-people-fill"></i></span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <div class="small fw-semibold text-secondary mb-1">Supervised Projects</div>
                        <div class="gt-sa-kpi-val"><?php echo number_format($totalProjectsCount); ?></div>
                    </div>
                    <span class="gt-sa-icon d-none d-sm-inline-flex"><i class="bi bi-layers"></i></span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <div class="small fw-semibold text-secondary mb-1">Pending Reviews</div>
                        <div class="gt-sa-kpi-val"><?php echo number_format((int)($metrics['pending_proposal_reviews'] ?? 0)); ?></div>
                    </div>
                    <span class="gt-sa-icon d-none d-sm-inline-flex"><i class="bi bi-file-earmark-check"></i></span>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="gt-sa-card p-3 p-md-4 h-100">
                    <h6 class="fw-bold text-dark mb-1">Proposal Status</h6>
                    <div class="small text-secondary mb-3">Current status of <?php echo number_format($totalProjectsCount); ?> project<?php echo $totalProjectsCount === 1 ? '' : 's'; ?>.</div>
                    <?php
                    $pItems = [
                        ['Under review', (int)$propCounts['pending_review'], '#f59e0b'],
                        ['Not submitted', (int)$propCounts['not_submitted'], '#94a3b8'],
                        ['Approved', (int)$propCounts['approved'], '#10b981'],
                        ['Rejected', (int)$propCounts['rejected'], '#ef4444'],
                    ];
                    foreach ($pItems as $pi):
                        $pct = round(($pi[1] / $propMax) * 100, 1);
                    ?>
                        <div class="gt-sa-prop-row">
                            <span class="text-dark fw-medium"><?php echo htmlspecialchars($pi[0], ENT_QUOTES, 'UTF-8'); ?></span>
                            <div class="gt-sa-prop-track">
                                <div class="gt-sa-prop-fill" style="width: <?php echo $pct; ?>%; background: <?php echo $pi[2]; ?>;"></div>
                            </div>
                            <span class="text-end fw-bold text-dark"><?php echo $pi[1]; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="gt-sa-card p-3 p-md-4 h-100 d-flex flex-column">
                    <h6 class="fw-bold text-dark mb-3">Task Activity</h6>
                    <?php if ($totalTasksCount <= 0): ?>
                        <div class="p-4 rounded-3 text-center my-auto" style="background: #f8fafc;">
                            <i class="bi bi-graph-up fs-2 text-secondary opacity-50 d-block mb-2"></i>
                            <div class="fw-bold text-dark mb-1">No task data yet</div>
                            <div class="small text-secondary mb-2">Weekly trends will appear after tasks are created.</div>
                            <button type="button" class="btn btn-link btn-sm text-primary fw-semibold text-decoration-none p-0" data-sa-jump="tasks"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>View task analytics &rarr;</button>
                        </div>
                    <?php else: ?>
                        <div class="row g-3 my-auto">
                            <div class="col-6">
                                <div class="p-3 rounded-3 bg-light text-center">
                                    <div class="fs-4 fw-bold text-dark"><?php echo number_format($totalTasksCount); ?></div>
                                    <div class="small text-secondary">Total Tasks</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 rounded-3 bg-light text-center">
                                    <div class="fs-4 fw-bold text-success"><?php echo number_format((int)($metrics['approved_tasks'] ?? 0)); ?></div>
                                    <div class="small text-secondary">Approved</div>
                                </div>
                            </div>
                            <div class="col-12 text-center">
                                <button type="button" class="btn btn-link btn-sm text-primary fw-semibold text-decoration-none" data-sa-jump="tasks"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>View task analytics &rarr;</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="gt-sa-card p-3 p-md-4">
            <h6 class="fw-bold text-dark mb-1">Class Summary</h6>
            <div class="small text-secondary mb-3"><?php echo count($classOverview); ?> assigned class<?php echo count($classOverview) === 1 ? '' : 'es'; ?></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead style="background: #f8fafc;">
                        <tr>
                            <th class="fw-semibold text-dark py-2 ps-3">Class</th>
                            <th class="fw-semibold text-dark py-2">Session</th>
                            <th class="fw-semibold text-dark py-2 text-center">Students</th>
                            <th class="fw-semibold text-dark py-2 text-center">Projects</th>
                            <th class="fw-semibold text-dark py-2 text-center">Under review</th>
                            <th class="fw-semibold text-dark py-2 text-center pe-3">Task activity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($classOverview)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No assigned classes match the selected filters.</td></tr>
                        <?php else: foreach ($classOverview as $cls):
                            $clsTasks = (int)($cls['total_tasks'] ?? 0);
                            $clsUnderRev = (int)($cls['pending_proposals'] ?? 0);
                        ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars((string)($cls['class_name'] ?? $cls['name'] ?? 'Class'), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="text-muted" style="font-size: 0.78rem;"><?php echo htmlspecialchars((string)($cls['department_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($cls['academic_session'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="text-center fw-semibold"><?php echo (int)($cls['student_count'] ?? $cls['enrolled_count'] ?? 0); ?></td>
                                <td class="text-center fw-semibold"><?php echo (int)($cls['group_count'] ?? 0); ?></td>
                                <td class="text-center fw-semibold"><?php echo $clsUnderRev; ?></td>
                                <td class="text-center pe-3">
                                    <?php if ($clsTasks > 0): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?php echo $clsTasks; ?> tasks</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border">No tasks yet</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: PROJECTS -->
    <div class="gt-sa-panel <?php echo $activeTab === 'projects' ? '' : 'd-none'; ?>" data-sa-panel="projects">
        <div class="gt-sa-card p-3 p-md-4 mb-4">
            <h6 class="fw-bold text-dark mb-1">Supervised Projects Overview</h6>
            <div class="small text-secondary mb-3"><?php echo count($groupOverview); ?> group(s) &middot; <?php echo count($soloProjects); ?> solo project(s)</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead style="background: #f8fafc;">
                        <tr>
                            <th class="fw-semibold text-dark py-2 ps-3">Project / Group</th>
                            <th class="fw-semibold text-dark py-2">Type</th>
                            <th class="fw-semibold text-dark py-2">Class</th>
                            <th class="fw-semibold text-dark py-2">Leader / Student</th>
                            <th class="fw-semibold text-dark py-2 text-center">Proposal</th>
                            <th class="fw-semibold text-dark py-2 text-center pe-3">Progress</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($groupOverview) && empty($soloProjects)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No projects match the selected filters.</td></tr>
                        <?php else: ?>
                            <?php foreach ($groupOverview as $g):
                                $pst = (string)($g['proposal_status'] ?? 'not_submitted');
                            ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars((string)($g['group_name'] ?? $g['title'] ?? $g['group_code'] ?? 'Group'), ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="text-muted font-monospace" style="font-size: 0.74rem;"><?php echo htmlspecialchars((string)($g['group_code'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td><span class="badge bg-primary-subtle text-primary">Group</span></td>
                                    <td><?php echo htmlspecialchars((string)($g['class_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string)($g['leader_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="text-center"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $pst)), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td class="text-center pe-3 fw-semibold"><?php echo (int)($g['progress_percent'] ?? 0); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                            <?php foreach ($soloProjects as $sp):
                                $spst = (string)($sp['proposal_status'] ?? 'not_submitted');
                            ?>
                                <tr>
                                    <td class="ps-3 fw-bold text-dark"><?php echo htmlspecialchars((string)($sp['title'] ?? 'Solo Project'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><span class="badge bg-info-subtle text-info-emphasis">Solo</span></td>
                                    <td><?php echo htmlspecialchars((string)($sp['class_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string)($sp['student_name'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="text-center"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $spst)), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td class="text-center pe-3 fw-semibold"><?php echo (int)($sp['progress_percent'] ?? 0); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: STUDENTS -->
    <div class="gt-sa-panel <?php echo $activeTab === 'students' ? '' : 'd-none'; ?>" data-sa-panel="students">
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="gt-sa-card p-3 p-md-4 h-100">
                    <h6 class="fw-bold text-dark mb-3">Student Approved Output</h6>
                    <div class="gt-sa-chart-wrap">
                        <canvas id="saChartStudentOutput"></canvas>
                        <div class="gt-sa-empty d-none" id="saEmptyStudentOutput"><i class="bi bi-people fs-3 opacity-50 mb-1"></i><span class="small">No approved student deliverables recorded yet.</span></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="gt-sa-card p-3 p-md-4 h-100">
                    <h6 class="fw-bold text-dark mb-3">Technical Skills Inventory</h6>
                    <div class="gt-sa-chart-wrap">
                        <canvas id="saChartSkills"></canvas>
                        <div class="gt-sa-empty d-none" id="saEmptySkills"><i class="bi bi-tools fs-3 opacity-50 mb-1"></i><span class="small">No student skill entries recorded yet.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: TASKS -->
    <div class="gt-sa-panel <?php echo $activeTab === 'tasks' ? '' : 'd-none'; ?>" data-sa-panel="tasks">
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100">
                    <div class="small fw-semibold text-secondary mb-1">Total Tasks</div>
                    <div class="gt-sa-kpi-val"><?php echo number_format($totalTasksCount); ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100">
                    <div class="small fw-semibold text-secondary mb-1">In Review</div>
                    <div class="gt-sa-kpi-val"><?php echo number_format((int)($metrics['tasks_awaiting_review'] ?? 0)); ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100">
                    <div class="small fw-semibold text-secondary mb-1">Approved</div>
                    <div class="gt-sa-kpi-val text-success"><?php echo number_format((int)($metrics['approved_tasks'] ?? 0)); ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="gt-sa-card p-3 h-100">
                    <div class="small fw-semibold text-secondary mb-1">Overdue</div>
                    <div class="gt-sa-kpi-val text-danger"><?php echo number_format((int)($metrics['overdue_tasks'] ?? 0)); ?></div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="gt-sa-card p-3 p-md-4 h-100">
                    <h6 class="fw-bold text-dark mb-3">Class-Wise Deliverables Completion</h6>
                    <div class="gt-sa-chart-wrap">
                        <canvas id="saChartClassTasks"></canvas>
                        <div class="gt-sa-empty d-none" id="saEmptyClassTasks"><i class="bi bi-list-task fs-3 opacity-50 mb-1"></i><span class="small">No task completion data yet.</span></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="gt-sa-card p-3 p-md-4 h-100">
                    <h6 class="fw-bold text-dark mb-3">Weekly Submission Punctuality</h6>
                    <div class="gt-sa-chart-wrap">
                        <canvas id="saChartWeeklyPunct"></canvas>
                        <div class="gt-sa-empty d-none" id="saEmptyWeeklyPunct"><i class="bi bi-graph-up fs-3 opacity-50 mb-1"></i><span class="small">Weekly trends will appear after tasks are submitted.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartData = <?php echo json_encode($chartData, $jsonFlags); ?>;
    let activeTab = <?php echo json_encode($activeTab, $jsonFlags); ?>;
    const chartInstances = {};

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

    function renderActiveCharts() {
        if (typeof Chart === 'undefined') return;
        const colors = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#06b6d4', '#64748b'];

        if (activeTab === 'students') {
            const contrib = Array.isArray(chartData.student_contributions) ? chartData.student_contributions : [];
            toggleEmpty('saChartStudentOutput', 'saEmptyStudentOutput', contrib.length === 0);
            if (contrib.length > 0) {
                destroyChart('studentOutput');
                chartInstances.studentOutput = new Chart(document.getElementById('saChartStudentOutput'), {
                    type: 'bar',
                    data: {
                        labels: contrib.map(s => s.student_name || s.name),
                        datasets: [{ label: 'Approved Deliverables', data: contrib.map(s => parseInt(s.approved_count || s.count || 0, 10)), backgroundColor: '#2563eb', borderRadius: 4 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
                });
            }

            const skills = Array.isArray(chartData.skills_inventory) ? chartData.skills_inventory : [];
            toggleEmpty('saChartSkills', 'saEmptySkills', skills.length === 0);
            if (skills.length > 0) {
                destroyChart('skills');
                chartInstances.skills = new Chart(document.getElementById('saChartSkills'), {
                    type: 'doughnut',
                    data: {
                        labels: skills.map(s => s.name || s.skill_name),
                        datasets: [{ data: skills.map(s => parseInt(s.count || s.student_count || 0, 10)), backgroundColor: colors }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, cutout: '55%' }
                });
            }
        } else if (activeTab === 'tasks') {
            const clsTasks = Array.isArray(chartData.class_task_completion) ? chartData.class_task_completion : [];
            toggleEmpty('saChartClassTasks', 'saEmptyClassTasks', clsTasks.length === 0);
            if (clsTasks.length > 0) {
                destroyChart('classTasks');
                chartInstances.classTasks = new Chart(document.getElementById('saChartClassTasks'), {
                    type: 'bar',
                    data: {
                        labels: clsTasks.map(c => c.class_name || c.class_code),
                        datasets: [{ label: 'Completion %', data: clsTasks.map(c => parseFloat(c.completion_percent || 0)), backgroundColor: '#2563eb', borderRadius: 4 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, max: 100 } } }
                });
            }

            const wk = Array.isArray(chartData.weekly_submissions) ? chartData.weekly_submissions : [];
            toggleEmpty('saChartWeeklyPunct', 'saEmptyWeeklyPunct', wk.length === 0);
            if (wk.length > 0) {
                destroyChart('weeklyPunct');
                chartInstances.weeklyPunct = new Chart(document.getElementById('saChartWeeklyPunct'), {
                    type: 'line',
                    data: {
                        labels: wk.map(w => 'Week ' + w.week_number),
                        datasets: [
                            { label: 'On-Time', data: wk.map(w => parseInt(w.ontime || 0, 10)), borderColor: '#10b981', tension: 0.2 },
                            { label: 'Late', data: wk.map(w => parseInt(w.late || 0, 10)), borderColor: '#ef4444', tension: 0.2 }
                        ]
                    },
                    options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
                });
            }
        }
    }

    function switchTab(tab) {
        activeTab = tab;
        document.querySelectorAll('.gt-sa-tab').forEach(btn => btn.classList.toggle('active', btn.dataset.saTab === tab));
        document.querySelectorAll('.gt-sa-panel').forEach(p => p.classList.toggle('d-none', p.dataset.saPanel !== tab));
        const input = document.getElementById('saFilterTabInput');
        if (input) input.value = tab;
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
        renderActiveCharts();
    }

    document.querySelectorAll('.gt-sa-tab').forEach(btn => btn.addEventListener('click', () => switchTab(btn.dataset.saTab)));
    document.querySelectorAll('[data-sa-jump]').forEach(btn => btn.addEventListener('click', () => switchTab(btn.dataset.saJump)));

    renderActiveCharts();
});
</script>
