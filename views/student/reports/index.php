<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$groupTaskProgress = $groupTaskProgress ?? ['total_tasks' => 0, 'completed_tasks' => 0, 'in_progress_tasks' => 0, 'pending_tasks' => 0, 'completion_percentage' => 0];
if (!empty($group['id']) && (int)($groupTaskProgress['total_tasks'] ?? 0) === 0) {
    try {
        $groupTaskProgress = \App\Services\GroupTaskService::calculateProjectProgress((int)$group['id']);
    } catch (\Throwable $e) {}
}

$compPct = (int)($groupTaskProgress['completion_percentage'] ?? 0);
$totalTasksCount = (int)($groupTaskProgress['total_tasks'] ?? 0);
$compTasksCount = (int)($groupTaskProgress['completed_tasks'] ?? 0);
$inProgTasksCount = (int)($groupTaskProgress['in_progress_tasks'] ?? 0);
$pendingTasksCount = (int)($groupTaskProgress['pending_tasks'] ?? 0);
$reportsCount = count($reports ?? []);
$approvedReportsCount = 0;
foreach ($reports ?? [] as $r) {
    if (($r['status'] ?? '') === 'approved') {
        $approvedReportsCount++;
    }
}
?>

<div class="row g-4 py-3">
    <!-- Header Navigation & Page Title -->
    <div class="col-12">
        <div class="d-flex align-items-center gap-2 mb-2 d-md-none">
            <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/student/project'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-light border rounded-circle p-2 d-inline-flex align-items-center justify-content-center text-dark gt-smart-back-btn" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/student/project', ENT_QUOTES, 'UTF-8'); ?>" style="width: 36px; height: 36px;" aria-label="Back to My Project">
                <i class="bi bi-arrow-left"></i>
            </a>
            <h1 class="h5 fw-bold text-dark mb-0">Project Reports &amp; Analytics</h1>
        </div>

        <div class="d-none d-md-flex align-items-center mb-2">
            <?php echo smart_back_button($baseUrl . '/student/project'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0 h4">Project Reports &amp; Analytics</h2>
                <p class="text-secondary small mb-0">
                    Track your project progress, reports, and key insights.
                </p>
            </div>
            <div class="d-none d-md-flex flex-wrap gap-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-sm">
                    <i class="bi bi-list-task me-1"></i> My Assigned Tasks
                </a>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                    <i class="bi bi-pencil-square me-1"></i> Submit Weekly Progress
                </a>
            </div>
        </div>

        <!-- Segmented Navigation Tabs (Mobile Screen 6 Reference) -->
        <div class="d-flex align-items-center gap-2 mt-3 d-md-none" id="mobileReportTabs">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-semibold text-white tab-trigger active" data-target="#tabMobileOverview"><i class="bi bi-grid-1x2 me-1" aria-hidden="true"></i>Overview</button>
            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary tab-trigger" data-target="#tabMobileReports"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Reports</button>
            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary tab-trigger" data-target="#tabMobileAnalytics"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>Analytics</button>
        </div>
    </div>

    <!-- Mobile Screen 6: Overview Tab Panel (Shown on Mobile) -->
    <div class="col-12 d-md-none" id="tabMobileOverview">
        <!-- 3 Top Metric Cards -->
        <div class="row g-2 mb-3">
            <!-- Overall Progress -->
            <div class="col-4">
                <div class="gt-mobile-card p-2 text-center bg-white h-100 d-flex flex-column justify-content-between">
                    <div class="small text-secondary" style="font-size: 0.72rem;">Overall Progress</div>
                    <div class="fw-bold text-dark fs-5 my-1"><?php echo $compPct; ?>%</div>
                    <div class="progress" style="height: 5px;">
                        <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $compPct; ?>%"></div>
                    </div>
                </div>
            </div>

            <!-- Tasks -->
            <div class="col-4">
                <div class="gt-mobile-card p-2 text-center bg-white h-100 d-flex flex-column justify-content-between">
                    <div class="small text-secondary" style="font-size: 0.72rem;">Tasks</div>
                    <div class="fw-bold text-dark fs-5 my-1"><?php echo $totalTasksCount; ?></div>
                    <div class="small text-muted" style="font-size: 0.68rem;"><?php echo $compTasksCount; ?> Completed</div>
                </div>
            </div>

            <!-- Submissions -->
            <div class="col-4">
                <div class="gt-mobile-card p-2 text-center bg-white h-100 d-flex flex-column justify-content-between">
                    <div class="small text-secondary" style="font-size: 0.72rem;">Submissions</div>
                    <div class="fw-bold text-dark fs-5 my-1"><?php echo $reportsCount; ?></div>
                    <div class="small text-muted" style="font-size: 0.68rem;"><?php echo $approvedReportsCount; ?> Approved</div>
                </div>
            </div>
        </div>

        <!-- Task Status Card (Donut Style Breakdown) -->
        <div class="gt-mobile-card p-3 bg-white mb-3">
            <div class="fw-bold text-dark mb-3 fs-6">Task Status</div>
            <div class="d-flex align-items-center justify-content-around">
                <!-- Circular Indicator -->
                <div class="position-relative d-inline-flex align-items-center justify-content-center" style="width: 100px; height: 100px;">
                    <svg viewBox="0 0 36 36" class="circular-chart" style="width: 100%; height: 100%;">
                        <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#f1f5f9" stroke-width="4"/>
                        <path class="circle" stroke-dasharray="<?php echo max(5, $compPct); ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#2563eb" stroke-width="4" stroke-linecap="round"/>
                    </svg>
                    <div class="position-absolute text-center">
                        <div class="fw-bold text-dark fs-5 lh-1"><?php echo $totalTasksCount; ?></div>
                        <div class="small text-secondary" style="font-size: 0.65rem;">Tasks</div>
                    </div>
                </div>

                <!-- Legend Breakdown -->
                <div class="d-flex flex-column gap-2 small">
                    <div class="d-flex align-items-center gap-2">
                        <span class="rounded-circle bg-success d-inline-block" style="width: 10px; height: 10px;"></span>
                        <span class="text-secondary">Completed (<?php echo $compTasksCount; ?>)</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="rounded-circle bg-primary d-inline-block" style="width: 10px; height: 10px;"></span>
                        <span class="text-secondary">In Progress (<?php echo $inProgTasksCount; ?>)</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="rounded-circle bg-warning d-inline-block" style="width: 10px; height: 10px;"></span>
                        <span class="text-secondary">Pending (<?php echo $pendingTasksCount; ?>)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Weekly Progress Bar Chart Card (Screen 6 Reference) -->
        <div class="gt-mobile-card p-3 bg-white mb-3">
            <div class="fw-bold text-dark mb-3 fs-6">Weekly Progress</div>
            <div class="d-flex align-items-end justify-content-between pt-3 pb-1 px-1" style="height: 140px; border-bottom: 1px solid #e2e8f0;">
                <?php
                $durW = max(6, (int)($calendar['duration_weeks'] ?? 6));
                $currW = (int)($calendar['current_week'] ?? 1);
                for ($w = 1; $w <= min(6, $durW); $w++): 
                    $hPercent = ($w < $currW) ? 100 : (($w === $currW) ? max(25, $compPct) : 10);
                    $barBg = ($w <= $currW) ? '#2563eb' : '#e2e8f0';
                ?>
                    <div class="d-flex flex-column align-items-center gap-1 flex-grow-1">
                        <div class="w-100 d-flex justify-content-center" style="height: 100px; align-items: flex-end;">
                            <div class="rounded-top" style="width: 18px; height: <?php echo $hPercent; ?>%; background: <?php echo $barBg; ?>; transition: height 0.3s ease;"></div>
                        </div>
                        <span class="small text-secondary fw-semibold" style="font-size: 0.72rem;">W<?php echo $w; ?></span>
                    </div>
                <?php endfor; ?>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-2 small text-secondary" style="font-size: 0.75rem;">
                <span>0% Progress</span>
                <span>Current Cycle: Week <?php echo $currW; ?></span>
                <span>100% Target</span>
            </div>
        </div>
    </div>

    <!-- Reports Section (Shown on Desktop, or when Reports tab selected on Mobile) -->
    <div class="col-12" id="tabMobileReports">

    <!-- Current Week Target Banner -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-primary-subtle text-primary p-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                        <i class="bi bi-calendar-week fs-4"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">Current Reporting Cycle: Week <?php echo (int)$calendar['current_week']; ?> of <?php echo (int)$calendar['duration_weeks']; ?></h6>
                        <span class="small text-secondary">
                            Cycle: <?php echo htmlspecialchars($calendar['start_date']); ?> to <?php echo htmlspecialchars($calendar['end_date']); ?> &bull; 
                            Target: <strong>Sunday 11:59 PM (PKT)</strong>
                        </span>
                    </div>
                </div>
                <div>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary px-3 fw-semibold">
                        <i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>Submit Week <?php echo (int)$calendar['current_week']; ?> Report &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Reports Table -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="fw-bold text-dark mb-0"><i class="bi bi-journal-text me-1 text-primary"></i> Submitted Progress History</h6>
                <?php echo gt_table_columns_btn('student_weekly_reports'); ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($reports)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-journal-x fs-1 text-muted"></i>
                        <h5 class="fw-bold text-dark mt-3">No Progress Reports Submitted Yet</h5>
                        <p class="text-secondary small max-w-md mx-auto">
                            Submit your weekly progress reports against your assigned tasks before Sunday 11:59 PM to keep your Group Leader and Supervisor updated.
                        </p>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-4 shadow-sm">
                            <i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>Submit First Report
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" data-gt-table="student_weekly_reports">
                            <thead class="table-light text-secondary small text-uppercase">
                                <tr>
                                    <th data-gt-col="week">Week</th>
                                    <th data-gt-col="work_summary">Work Summary</th>
                                    <th data-gt-col="related_tasks">Related Task(s)</th>
                                    <th data-gt-col="submitted_on">Submitted On</th>
                                    <th data-gt-col="evidence">Evidence</th>
                                    <th data-gt-col="status_feedback">Status &amp; Feedback</th>
                                    <th data-gt-col="actions" class="text-end">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $r): ?>
                                    <tr>
                                        <td data-gt-col="week">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold fs-6">
                                                W<?php echo (int)$r['week_number']; ?>
                                            </span>
                                            <div class="text-muted" style="font-size: 0.7rem;">
                                                <?php echo htmlspecialchars(date('M d', strtotime($r['period_start_date']))); ?> - <?php echo htmlspecialchars(date('M d', strtotime($r['period_end_date']))); ?>
                                            </div>
                                        </td>
                                        <td data-gt-col="work_summary">
                                            <div class="fw-semibold text-dark text-truncate" style="max-width: 280px;" title="<?php echo htmlspecialchars($r['work_completed']); ?>">
                                                <?php echo htmlspecialchars($r['work_completed']); ?>
                                            </div>
                                            <div class="text-secondary small text-truncate" style="max-width: 280px;" title="<?php echo htmlspecialchars($r['detailed_description']); ?>">
                                                <?php echo htmlspecialchars($r['detailed_description']); ?>
                                            </div>
                                        </td>
                                        <td data-gt-col="related_tasks">
                                            <?php if (!empty($r['tasks'])): ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($r['tasks'] as $tsk): ?>
                                                        <span class="badge bg-light text-dark border" style="font-size: 0.72rem;">
                                                            <?php echo htmlspecialchars($tsk['title']); ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small fst-italic">Independent Work</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="submitted_on" class="small">
                                            <div><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($r['submitted_at']))); ?></div>
                                            <?php if (!empty($r['is_late'])): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-0 px-1" style="font-size: 0.65rem;">
                                                    Late Submission
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle py-0 px-1" style="font-size: 0.65rem;">
                                                    On-Time
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="evidence">
                                            <?php if (!empty($r['attachments'])): ?>
                                                <div class="dropdown">
                                                    <button class="btn btn-outline-secondary btn-xs py-0 px-2 dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                        <i class="bi bi-paperclip me-1"></i> <?php echo count($r['attachments']); ?> file(s)
                                                    </button>
                                                    <ul class="dropdown-menu shadow-sm">
                                                        <?php foreach ($r['attachments'] as $att): ?>
                                                            <li>
                                                                <a class="dropdown-item small" href="<?php echo htmlspecialchars($baseUrl . '/student/reports/evidence/' . (int)$att['file_id'] . '/download'); ?>">
                                                                    <i class="bi bi-download me-1 text-primary"></i> <?php echo htmlspecialchars($att['original_name']); ?>
                                                                </a>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="status_feedback">
                                            <?php if ($r['status'] === 'reviewed'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle me-1"></i> Reviewed
                                                </span>
                                            <?php elseif ($r['status'] === 'changes_requested'): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="bi bi-exclamation-circle me-1"></i> Changes Requested
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                    <i class="bi bi-clock me-1"></i> Submitted
                                                </span>
                                            <?php endif; ?>

                                            <?php if (!empty($r['leader_feedback'])): ?>
                                                <div class="small text-muted mt-1 fst-italic" style="font-size: 0.75rem;">
                                                    <strong>Leader:</strong> "<?php echo htmlspecialchars($r['leader_feedback']); ?>"
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="actions" class="text-end">
                                            <button type="button" class="btn btn-sm btn-outline-primary gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#viewReportModal<?php echo (int)$r['id']; ?>" title="View Full Report" aria-label="View Full Report">
                                                <i class="bi bi-eye" aria-hidden="true"></i>
                                            </button>
                                        </td>
                                    </tr>

                                    <!-- Modal: Full Report View -->
                                    <div class="modal fade" id="viewReportModal<?php echo (int)$r['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold text-dark">
                                                        Week <?php echo (int)$r['week_number']; ?> Progress Report Details
                                                    </h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <h6 class="fw-bold text-dark">Work Completed</h6>
                                                        <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['work_completed'])); ?></p>
                                                    </div>
                                                    <div class="mb-3">
                                                        <h6 class="fw-bold text-dark">Detailed Description &amp; Technical Methodologies</h6>
                                                        <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['detailed_description'])); ?></p>
                                                    </div>
                                                    <?php if (!empty($r['challenges_faced'])): ?>
                                                        <div class="mb-3">
                                                            <h6 class="fw-bold text-dark">Problems / Challenges Faced</h6>
                                                            <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['challenges_faced'])); ?></p>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($r['next_week_plan'])): ?>
                                                        <div class="mb-3">
                                                            <h6 class="fw-bold text-dark">Next Week's Plan</h6>
                                                            <p class="text-secondary"><?php echo nl2br(htmlspecialchars($r['next_week_plan'])); ?></p>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($r['leader_feedback'])): ?>
                                                        <div class="p-3 bg-light border-start border-primary border-3 rounded mb-3">
                                                            <h6 class="fw-bold text-dark mb-1">Group Leader Feedback</h6>
                                                            <p class="text-secondary mb-0"><?php echo nl2br(htmlspecialchars($r['leader_feedback'])); ?></p>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Analytics Tab Panel (Mobile Screen 6) -->
    <div class="col-12 d-none" id="tabMobileAnalytics">
        <div class="gt-mobile-card p-3 bg-white mb-3 text-center">
            <div class="gt-mobile-icon-box bg-light-blue text-primary mx-auto mb-2">
                <i class="bi bi-graph-up fs-3"></i>
            </div>
            <div class="fw-bold text-dark fs-6 mb-1">Detailed Analytics &amp; Milestone Timeline</div>
            <p class="small text-secondary mb-3">View detailed milestone trends, KPI analytics, and supervisor evaluation charts.</p>
            <a href="<?php echo htmlspecialchars($baseUrl . '/student/progress', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-4 fw-semibold rounded-pill">
                <i class="bi bi-graph-up me-1" aria-hidden="true"></i>Open Full Analytics Workspace &rarr;
            </a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var triggers = document.querySelectorAll('#mobileReportTabs .tab-trigger');
    var tabOverview = document.getElementById('tabMobileOverview');
    var tabReports = document.getElementById('tabMobileReports');
    var tabAnalytics = document.getElementById('tabMobileAnalytics');

    // On mobile screens, initially show Overview and hide Reports & Analytics
    function applyMobileTab(targetId) {
        triggers.forEach(function (t) {
            t.classList.remove('btn-primary', 'text-white', 'active');
            t.classList.add('btn-light', 'border', 'text-secondary');
        });
        var activeTrigger = document.querySelector('#mobileReportTabs .tab-trigger[data-target="' + targetId + '"]');
        if (activeTrigger) {
            activeTrigger.classList.remove('btn-light', 'border', 'text-secondary');
            activeTrigger.classList.add('btn-primary', 'text-white', 'active');
        }

        if (window.innerWidth < 768) {
            if (targetId === '#tabMobileOverview') {
                if (tabOverview) tabOverview.classList.remove('d-none');
                if (tabReports) tabReports.classList.add('d-none');
                if (tabAnalytics) tabAnalytics.classList.add('d-none');
            } else if (targetId === '#tabMobileReports') {
                if (tabOverview) tabOverview.classList.add('d-none');
                if (tabReports) tabReports.classList.remove('d-none');
                if (tabAnalytics) tabAnalytics.classList.add('d-none');
            } else if (targetId === '#tabMobileAnalytics') {
                if (tabOverview) tabOverview.classList.add('d-none');
                if (tabReports) tabReports.classList.add('d-none');
                if (tabAnalytics) tabAnalytics.classList.remove('d-none');
            }
        }
    }

    triggers.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = btn.getAttribute('data-target');
            applyMobileTab(target);
        });
    });

    // Initial check for mobile
    if (window.innerWidth < 768) {
        applyMobileTab('#tabMobileOverview');
    }
});
</script>
