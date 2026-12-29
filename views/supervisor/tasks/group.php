<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$isSolo = !empty($is_solo) || !empty($project['is_solo']);
$weeksBreakdown = $progress['weeks_breakdown'] ?? [];
$durationWeeks = (int)($calendar['duration_weeks'] ?? 0);
$allWeeksList = $durationWeeks > 0 ? range(1, $durationWeeks) : [];
$isLocked = !empty($progress['is_locked']) || empty($calendar['has_configured_timeline']) || ($durationWeeks === 0);
$lockTitle = $progress['lock_title'] ?? ($progress['status_label'] ?? 'Project Task Management Locked');
$lockMessage = $progress['lock_message'] ?? ($progress['lock_reason'] ?? 'Timeline configuration required.');
$lockLevel = (int)($progress['level'] ?? ($progress['lock_level'] ?? 1));
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/tasks'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">
                    <?php echo htmlspecialchars($project['project_title'], ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                <p class="text-secondary small mb-0">
                    <?php if ($isSolo): ?>
                        <span class="badge bg-primary text-white me-1"><i class="bi bi-person-fill me-1"></i>Solo Project</span>
                        Student: <strong><?php echo htmlspecialchars($project['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull;
                        Roll No: <span class="font-monospace fw-bold"><?php echo htmlspecialchars($project['student_roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span> &bull;
                        Class: <?php echo htmlspecialchars($project['class_name'] . ' (' . ($project['section'] ?? '') . ')', ENT_QUOTES, 'UTF-8'); ?>
                    <?php else: ?>
                        Group: <strong><?php echo htmlspecialchars($project['group_code'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull;
                        Class: <?php echo htmlspecialchars($project['class_name'] . ' (' . $project['section'] . ')', ENT_QUOTES, 'UTF-8'); ?> &bull;
                        Leader: <strong><?php echo htmlspecialchars($project['leader_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if (!$isSolo): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$project['id'] . '/reschedule', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm px-3 shadow-sm text-dark fw-semibold">
                        <i class="bi bi-calendar2-range me-1"></i> Reschedule Project Deadline
                    </a>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$project['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-sm">
                        <i class="bi bi-people me-1"></i> Group Details
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-sm">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($isLocked): ?>
        <!-- Level-Based Lock Notification Banner -->
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-3 bg-white p-4 border-start border-4 <?php echo $lockLevel === 1 ? 'border-warning' : 'border-info'; ?>">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle p-3 <?php echo $lockLevel === 1 ? 'bg-warning-subtle text-warning' : 'bg-info-subtle text-info'; ?>">
                        <i class="bi <?php echo $lockLevel === 1 ? 'bi-lock-fill' : 'bi-calendar-range'; ?> fs-2"></i>
                    </div>
                    <div>
                        <h4 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($lockTitle, ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p class="text-secondary mb-0"><?php echo htmlspecialchars($lockMessage, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Overall Dynamic Progress Card -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-2">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Overall Project Progress</span>
                    <h3 class="fw-bold text-dark mb-0">
                        <?php if ($progress['has_tasks']): ?>
                            <?php echo (int)$progress['completion_percentage']; ?>% Completed
                        <?php else: ?>
                            <span class="text-secondary fs-5">No Tasks Added Yet (0%)</span>
                        <?php endif; ?>
                    </h3>
                </div>
                <div class="text-md-end">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                        <?php echo (int)$progress['completed_tasks']; ?> / <?php echo (int)$progress['total_tasks']; ?> Tasks Approved Completed
                    </span>
                    <div class="text-muted small mt-1">
                        Timeline: <?php echo (int)$calendar['duration_weeks']; ?> Weeks &bull; Target End: <strong><?php echo htmlspecialchars($project['target_end_date'] ?? 'Configured via group'); ?></strong> &bull; Schedule: <strong><?php echo htmlspecialchars($calendar['reporting_label'] ?? 'Weekly'); ?></strong>
                    </div>
                </div>
            </div>
            <div class="progress" style="height: 14px;">
                <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" role="progressbar" 
                     style="width: <?php echo (int)$progress['completion_percentage']; ?>%;" 
                     aria-valuenow="<?php echo (int)$progress['completion_percentage']; ?>" 
                     aria-valuemin="0" 
                     aria-valuemax="100"></div>
            </div>
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center text-muted small mt-2 gap-1">
                <span>
                    <i class="bi bi-info-circle me-1 text-primary"></i> 
                    Dynamic completion is calculated as the average of weekly progress percentages across all <?php echo (int)$calendar['duration_weeks']; ?> configured project weeks.
                </span>
                <span class="fw-semibold">
                    <?php echo (int)$progress['in_progress_tasks']; ?> In Progress &bull; <?php echo (int)$progress['pending_tasks']; ?> Pending &bull; <?php echo (int)($progress['pending_review_tasks'] ?? 0); ?> Awaiting Review
                </span>
            </div>

            <!-- Mandatory Academic Authority Notice -->
            <div class="alert alert-light border small text-secondary mt-3 mb-0">
                <i class="bi bi-shield-check text-success me-1"></i>
                <strong>Supervisor Academic Authority Notice:</strong>
                A 100% task completion percentage reflects internal student task tracking and does <u>NOT</u> automatically constitute final FYP approval. As supervisor, you retain full academic authority over final evaluation and project acceptance.
            </div>
        </div>
    </div>

    <!-- Quick Metric Counters -->
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-primary">
            <span class="text-muted small fw-semibold text-uppercase">Configured Duration</span>
            <h2 class="fw-bold text-primary mb-0 mt-1"><?php echo $durationWeeks > 0 ? $durationWeeks : 0; ?> <span class="fs-6 fw-normal text-muted"><?php echo $durationWeeks > 0 ? 'Weeks' : 'Not Set'; ?></span></h2>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-success">
            <span class="text-muted small fw-semibold text-uppercase">Approved Completed</span>
            <h2 class="fw-bold text-success mb-0 mt-1"><?php echo (int)$progress['completed_tasks']; ?> <span class="fs-6 fw-normal text-muted">/ <?php echo (int)$progress['total_tasks']; ?></span></h2>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-warning">
            <span class="text-muted small fw-semibold text-uppercase">In Progress</span>
            <h2 class="fw-bold text-warning-emphasis mb-0 mt-1"><?php echo (int)$progress['in_progress_tasks']; ?></h2>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-secondary">
            <span class="text-muted small fw-semibold text-uppercase">Weekly Reports</span>
            <h2 class="fw-bold text-dark mb-0 mt-1"><?php echo count($weeklyReports); ?></h2>
        </div>
    </div>

    <!-- Supervisor Tabs Section -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom p-3">
                <ul class="nav nav-pills card-header-pills" id="supervisorGroupTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" id="weekly-overview-tab" data-bs-toggle="pill" data-bs-target="#tab-weekly-overview" type="button" role="tab">
                            <i class="bi bi-calendar-week me-1"></i> Week-by-Week Progress Breakdown (<?php echo (int)$calendar['duration_weeks']; ?> Weeks)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="tasks-tab" data-bs-toggle="pill" data-bs-target="#tab-tasks" type="button" role="tab">
                            <i class="bi bi-list-check me-1"></i> All Active Group Tasks (<?php echo count($activeGroupTasks); ?>)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="reports-tab" data-bs-toggle="pill" data-bs-target="#tab-reports" type="button" role="tab">
                            <i class="bi bi-file-earmark-text me-1"></i> Weekly Student Reports &amp; Evidence (<?php echo count($weeklyReports); ?>)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="archived-tab" data-bs-toggle="pill" data-bs-target="#tab-archived" type="button" role="tab">
                            <i class="bi bi-archive me-1"></i> Archived Tasks (<?php echo count($archivedGroupTasks); ?>)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="history-tab" data-bs-toggle="pill" data-bs-target="#tab-history" type="button" role="tab">
                            <i class="bi bi-clock-history me-1"></i> Activity Audit History
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card-body p-0">
                <div class="tab-content" id="supervisorGroupTabsContent">
                    <!-- Tab 1: Week-by-Week Progress Breakdown -->
                    <div class="tab-pane fade show active p-3" id="tab-weekly-overview" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold text-dark mb-0">
                                <i class="bi bi-kanban me-1 text-primary"></i> Configured Timeline Allocation (Weeks 1 to <?php echo (int)$durationWeeks; ?>)
                            </h6>
                            <span class="text-muted small">
                                Reporting Frequency: <strong><?php echo htmlspecialchars($calendar['reporting_label'] ?? 'Weekly'); ?></strong>
                            </span>
                        </div>

                        <div class="row g-3">
                            <?php if (empty($allWeeksList)): ?>
                                <div class="col-12 text-center py-5 bg-light rounded-3 border">
                                    <i class="bi bi-calendar-x fs-1 text-muted mb-2 d-block"></i>
                                    <h6 class="fw-bold text-dark mb-1">No Project Timeline Configured</h6>
                                    <p class="text-secondary small mb-0">The project timeline has not been set up yet. Once configured by the student, the weekly breakdown and milestone schedule will appear here.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($allWeeksList as $wNum): ?>
                                <?php
                                $wStats = $weeksBreakdown[$wNum] ?? ['total_tasks' => 0, 'completed_tasks' => 0, 'completion_percentage' => 0, 'has_tasks' => false];
                                $wTasks = array_values(array_filter($activeGroupTasks, fn($t) => (int)($t['week_number'] ?? 1) === $wNum));
                                $wPct = (int)$wStats['completion_percentage'];
                                $wBadgeClass = !$wStats['has_tasks'] ? 'bg-light text-secondary border' : ($wPct === 100 ? 'bg-success text-white' : 'bg-warning text-dark');
                                ?>
                                <div class="col-12 col-lg-6">
                                    <div class="card border rounded-3 shadow-sm h-100">
                                        <div class="card-header bg-light border-bottom d-flex justify-content-between align-items-center py-2 px-3">
                                            <div>
                                                <strong class="text-dark">Week <?php echo $wNum; ?></strong>
                                                <span class="text-muted small ms-2">(<?php echo count($wTasks); ?> task<?php echo count($wTasks) === 1 ? '' : 's'; ?>)</span>
                                            </div>
                                            <span class="badge <?php echo $wBadgeClass; ?> px-2 py-1">
                                                <?php echo $wStats['has_tasks'] ? "{$wPct}% Completed" : "Not Yet Planned (0%)"; ?>
                                            </span>
                                        </div>
                                        <div class="card-body p-3">
                                            <div class="progress mb-3" style="height: 8px;">
                                                <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $wPct; ?>%;" aria-valuenow="<?php echo $wPct; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>

                                            <?php if (empty($wTasks)): ?>
                                                <p class="text-muted small fst-italic mb-0 text-center py-3">
                                                    No tasks planned yet by Group Leader for Week <?php echo $wNum; ?>.
                                                </p>
                                            <?php else: ?>
                                                <div class="list-group list-group-flush small">
                                                    <?php foreach ($wTasks as $wt): ?>
                                                        <?php
                                                        $cStatus = $wt['completion_status'] ?? ($wt['status'] === 'completed' ? 'approved' : 'not_submitted');
                                                        $isDone = ($cStatus === 'approved' || $wt['status'] === 'completed');
                                                        ?>
                                                        <div class="list-group-item px-0 py-2 border-bottom d-flex justify-content-between align-items-start gap-2">
                                                            <div>
                                                                <div class="fw-semibold text-dark">
                                                                    <?php echo htmlspecialchars($wt['title']); ?>
                                                                </div>
                                                                <div class="text-muted" style="font-size: 0.75rem;">
                                                                    Assignee: 
                                                                    <?php if (!empty($wt['assignees'])): ?>
                                                                        <?php echo htmlspecialchars(implode(', ', array_column($wt['assignees'], 'name'))); ?>
                                                                    <?php else: ?>
                                                                        <span class="fst-italic">Unassigned</span>
                                                                    <?php endif; ?>
                                                                    &bull; Priority: <span class="text-capitalize"><?php echo htmlspecialchars($wt['priority']); ?></span>
                                                                </div>
                                                                <?php if (!empty($wt['original_week_number'])): ?>
                                                                    <div class="mt-1">
                                                                        <span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 0.68rem;">
                                                                            Transferred from W<?php echo (int)$wt['original_week_number']; ?> (<?php echo (int)($wt['transfer_percentage'] ?? 0); ?>% carry-forward)
                                                                        </span>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                            <div class="text-end text-nowrap">
                                                                <?php if ($isDone): ?>
                                                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.72rem;">
                                                                        <i class="bi bi-check-circle me-1"></i> Completed
                                                                    </span>
                                                                <?php elseif ($cStatus === 'pending_review'): ?>
                                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">
                                                                        <i class="bi bi-hourglass-split me-1"></i> Under Review
                                                                    </span>
                                                                <?php elseif ($cStatus === 'rejected'): ?>
                                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.72rem;">
                                                                        <i class="bi bi-exclamation-octagon me-1"></i> Needs Revision
                                                                    </span>
                                                                <?php elseif ($wt['status'] === 'in_progress'): ?>
                                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.72rem;">
                                                                        <i class="bi bi-arrow-repeat me-1"></i> In Progress
                                                                    </span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.72rem;">
                                                                        <i class="bi bi-clock me-1"></i> Pending
                                                                    </span>
                                                                <?php endif; ?>

                                                                <?php if (!empty($wt['completion_proof_file'])): ?>
                                                                    <div class="mt-1">
                                                                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/evidence/' . (int)$wt['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="badge bg-light text-primary border text-decoration-none" style="font-size: 0.68rem;" target="_blank">
                                                                            <i class="bi bi-paperclip"></i> Proof
                                                                        </a>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Tab 2: All Active Group Tasks (Read-Only) -->
                    <div class="tab-pane fade p-3" id="tab-tasks" role="tabpanel">
                        <?php if (empty($activeGroupTasks)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-clipboard-x fs-1 d-block mb-2"></i>
                                No active tasks created by the Group Leader yet.
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h6 class="fw-bold text-dark mb-0">All Active Group Tasks</h6>
                                <?php echo gt_table_columns_btn('supervisor_group_tasks', [], ['compact' => true]); ?>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_tasks">
                                    <thead class="table-light text-secondary small text-uppercase">
                                        <tr>
                                            <th data-gt-col="task_details">Task Details</th>
                                            <th data-gt-col="week">Week</th>
                                            <th data-gt-col="assignees">Assignee(s)</th>
                                            <th data-gt-col="priority">Priority</th>
                                            <th data-gt-col="timeline">Timeline</th>
                                            <th data-gt-col="completion_status">Completion Status</th>
                                            <th class="text-end" data-gt-col="actions">Proof / Details</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($activeGroupTasks as $t): ?>
                                            <?php
                                            $compStatus = $t['completion_status'] ?? ($t['status'] === 'completed' ? 'approved' : 'not_submitted');
                                            $isCompleted = ($compStatus === 'approved' || $t['status'] === 'completed');
                                            ?>
                                            <tr>
                                                <td data-gt-col="task_details">
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                    <div class="text-secondary small text-truncate" style="max-width: 320px;" title="<?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                    <?php if (!empty($t['expected_deliverable'])): ?>
                                                        <div class="small text-muted mt-1">
                                                            <i class="bi bi-box-seam me-1 text-primary"></i> <strong>Deliverable:</strong> <?php echo htmlspecialchars($t['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($t['original_week_number'])): ?>
                                                        <div class="mt-1">
                                                            <span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 0.72rem;">
                                                                <i class="bi bi-arrow-return-right me-1"></i> Transferred from Week <?php echo (int)$t['original_week_number']; ?> (<?php echo (int)($t['transfer_percentage'] ?? 0); ?>% carry-forward)
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($compStatus === 'rejected' && !empty($t['leader_feedback'])): ?>
                                                        <div class="alert alert-danger-subtle text-danger border border-danger-subtle p-2 mt-2 mb-0 small rounded">
                                                            <strong>Leader Revision Feedback:</strong> <?php echo htmlspecialchars($t['leader_feedback']); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-gt-col="week">
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold text-nowrap">
                                                        <i class="bi bi-calendar-week me-1"></i>Week <?php echo (int)($t['week_number'] ?? 1); ?>
                                                    </span>
                                                </td>
                                                <td data-gt-col="assignees">
                                                    <?php if (!empty($t['assignees'])): ?>
                                                        <div class="d-flex flex-wrap gap-1">
                                                            <?php foreach ($t['assignees'] as $asg): ?>
                                                                <span class="badge bg-light text-dark border">
                                                                    <?php echo htmlspecialchars($asg['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                                </span>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-muted small fst-italic">Unassigned</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-gt-col="priority">
                                                    <?php 
                                                    $prioBadge = match($t['priority']) {
                                                        'high' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                                        'medium' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                                        'low' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                                        default => 'bg-light text-secondary border',
                                                    };
                                                    ?>
                                                    <span class="badge <?php echo $prioBadge; ?> text-capitalize">
                                                        <?php echo htmlspecialchars($t['priority'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </td>
                                                <td class="small" data-gt-col="timeline">
                                                    <div><strong>Start:</strong> <?php echo htmlspecialchars($t['start_date'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></div>
                                                    <div><strong>Due:</strong> <?php echo htmlspecialchars($t['due_date'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></div>
                                                </td>
                                                <td data-gt-col="completion_status">
                                                    <?php if ($isCompleted): ?>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                            <i class="bi bi-shield-check me-1"></i> Completed &amp; Approved
                                                        </span>
                                                        <?php if (!empty($t['completed_at'])): ?>
                                                            <div class="text-muted" style="font-size: 0.72rem;">
                                                                <?php echo htmlspecialchars(date('M d, Y', strtotime($t['completed_at']))); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php elseif ($compStatus === 'pending_review'): ?>
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                                            <i class="bi bi-hourglass-split me-1"></i> Pending Leader Review
                                                        </span>
                                                    <?php elseif ($compStatus === 'rejected'): ?>
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                                            <i class="bi bi-exclamation-octagon me-1"></i> Revision Requested
                                                        </span>
                                                    <?php elseif ($t['status'] === 'in_progress'): ?>
                                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                                                            <i class="bi bi-arrow-repeat me-1"></i> In Progress
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                                            <i class="bi bi-clock me-1"></i> Pending
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end text-nowrap" data-gt-col="actions">
                                                    <?php if (!empty($t['completion_proof_file'])): ?>
                                                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/evidence/' . (int)$t['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-2 py-1 shadow-sm" target="_blank">
                                                            <i class="bi bi-file-earmark-arrow-down me-1"></i> Proof File
                                                        </a>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm px-2 py-1 shadow-sm ms-1" data-bs-toggle="modal" data-bs-target="#modalSupervisorViewTask_<?php echo (int)$t['id']; ?>">
                                                        <i class="bi bi-eye"></i> Details
                                                    </button>

                                                    <!-- Modal: Read-Only Task Details for Supervisor -->
                                                    <div class="modal fade text-start" id="modalSupervisorViewTask_<?php echo (int)$t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                        <div class="modal-dialog modal-dialog-centered">
                                                            <div class="modal-content shadow border-0">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title fw-bold text-dark"><i class="bi bi-info-circle text-primary me-2"></i> Task Details</h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                </div>
                                                                <div class="modal-body p-4">
                                                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold">Week <?php echo (int)($t['week_number'] ?? 1); ?></span>
                                                                        <span class="badge <?php echo $prioBadge; ?> text-capitalize"><?php echo htmlspecialchars($t['priority']); ?> Priority</span>
                                                                    </div>
                                                                    <h5 class="fw-bold text-dark mb-2"><?php echo htmlspecialchars($t['title']); ?></h5>
                                                                    <p class="text-secondary small mb-3"><?php echo nl2br(htmlspecialchars($t['description'])); ?></p>

                                                                    <?php if (!empty($t['expected_deliverable'])): ?>
                                                                        <div class="alert alert-light border small text-dark p-2 mb-3">
                                                                            <strong>Deliverable:</strong> <?php echo htmlspecialchars($t['expected_deliverable']); ?>
                                                                        </div>
                                                                    <?php endif; ?>

                                                                    <?php if (!empty($t['original_week_number'])): ?>
                                                                        <div class="alert alert-info-subtle text-info border border-info-subtle small p-2 mb-3">
                                                                            <strong>Transferred Task:</strong> Moved from Week <?php echo (int)$t['original_week_number']; ?> with <?php echo (int)($t['transfer_percentage'] ?? 0); ?>% progress carry-forward.
                                                                            <?php if (!empty($t['transfer_reason'])): ?>
                                                                                <div class="mt-1 text-dark">Reason: "<?php echo htmlspecialchars($t['transfer_reason']); ?>"</div>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    <?php endif; ?>

                                                                    <?php if (!empty($t['completion_notes'])): ?>
                                                                        <div class="alert alert-light border small text-dark p-2 mb-3">
                                                                            <strong>Member Submission Note:</strong> <?php echo nl2br(htmlspecialchars($t['completion_notes'])); ?>
                                                                        </div>
                                                                    <?php endif; ?>

                                                                    <?php if (!empty($t['leader_feedback'])): ?>
                                                                        <div class="alert alert-danger-subtle text-danger border border-danger-subtle small p-2 mb-3">
                                                                            <strong>Leader Feedback:</strong> <?php echo htmlspecialchars($t['leader_feedback']); ?>
                                                                        </div>
                                                                    <?php endif; ?>

                                                                    <div class="small text-muted border-top pt-2">
                                                                        <div><strong>Assigned To:</strong> <?php echo !empty($t['assignees']) ? htmlspecialchars(implode(', ', array_column($t['assignees'], 'name'))) : 'Unassigned'; ?></div>
                                                                        <div><strong>Start Date:</strong> <?php echo htmlspecialchars($t['start_date'] ?? 'N/A'); ?> &bull; <strong>Due Date:</strong> <?php echo htmlspecialchars($t['due_date'] ?? 'N/A'); ?></div>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer bg-light">
                                                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tab 3: Weekly Reports & Evidence -->
                    <div class="tab-pane fade p-3" id="tab-reports" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h6 class="fw-bold text-dark mb-0">Student Weekly Submissions (Tuesday - Monday Cycle)</h6>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="badge bg-secondary">Total: <?php echo count($weeklyReports); ?></span>
                                <?php echo gt_table_columns_btn('supervisor_group_weekly_reports', [], ['compact' => true]); ?>
                            </div>
                        </div>

                        <?php if (empty($weeklyReports)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-file-earmark-x fs-1 d-block mb-2"></i>
                                No student progress reports submitted yet for this project cycle.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_weekly_reports">
                                    <thead class="table-light text-secondary small text-uppercase">
                                        <tr>
                                            <th data-gt-col="week">Week</th>
                                            <th data-gt-col="student">Student</th>
                                            <th data-gt-col="period">Reporting Period</th>
                                            <th data-gt-col="submitted_at">Submitted At</th>
                                            <th data-gt-col="work_summary">Work Summary</th>
                                            <th data-gt-col="evidence">Evidence</th>
                                            <th data-gt-col="leader_review">Leader Review</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($weeklyReports as $r): ?>
                                            <tr>
                                                <td data-gt-col="week">
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold">
                                                        Week <?php echo (int)$r['week_number']; ?>
                                                    </span>
                                                </td>
                                                <td data-gt-col="student">
                                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars($r['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                    <div class="text-muted small"><?php echo htmlspecialchars($r['roll_no'] ?? $r['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                </td>
                                                <td class="small" data-gt-col="period">
                                                    <?php echo htmlspecialchars(date('M d', strtotime($r['period_start_date'])) . ' - ' . date('M d, Y', strtotime($r['period_end_date']))); ?>
                                                </td>
                                                <td class="small text-nowrap" data-gt-col="submitted_at">
                                                    <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($r['submitted_at']))); ?>
                                                    <?php if (!empty($r['is_late'])): ?>
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle d-block mt-1" style="font-size: 0.65rem;">LATE</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-gt-col="work_summary">
                                                    <div class="small text-dark fw-semibold text-truncate" style="max-width: 250px;">
                                                        <?php echo htmlspecialchars($r['work_completed']); ?>
                                                    </div>
                                                </td>
                                                <td data-gt-col="evidence">
                                                    <?php if (!empty($r['evidence_files'])): ?>
                                                        <div class="d-flex flex-wrap gap-1">
                                                            <?php foreach ($r['evidence_files'] as $ef): ?>
                                                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/evidence/' . (int)$ef['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm py-0 px-2 text-decoration-none" style="font-size: 0.75rem;" title="<?php echo htmlspecialchars($ef['file_name']); ?>">
                                                                    <i class="bi bi-paperclip"></i> File
                                                                </a>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-muted small fst-italic">None</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-gt-col="leader_review">
                                                    <span class="badge bg-light text-dark border text-capitalize">
                                                        <?php echo htmlspecialchars($r['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tab 4: Archived Tasks -->
                    <div class="tab-pane fade p-3" id="tab-archived" role="tabpanel">
                        <?php if (empty($archivedGroupTasks)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-archive fs-1 d-block mb-2"></i>
                                No archived tasks found for this group.
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h6 class="fw-bold text-dark mb-0">Archived Tasks</h6>
                                <?php echo gt_table_columns_btn('supervisor_group_archived_tasks', [], ['compact' => true]); ?>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_archived_tasks">
                                    <thead class="table-light text-secondary small text-uppercase">
                                        <tr>
                                            <th data-gt-col="task">Task</th>
                                            <th data-gt-col="week">Week</th>
                                            <th data-gt-col="reason">Reason</th>
                                            <th data-gt-col="archived_by">Archived By</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($archivedGroupTasks as $at): ?>
                                            <tr>
                                                <td data-gt-col="task">
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($at['title']); ?></div>
                                                    <div class="text-muted small"><?php echo htmlspecialchars($at['description']); ?></div>
                                                </td>
                                                <td data-gt-col="week">Week <?php echo (int)($at['week_number'] ?? 1); ?></td>
                                                <td class="small text-secondary" data-gt-col="reason"><?php echo htmlspecialchars($at['archive_reason'] ?? 'None recorded'); ?></td>
                                                <td class="small text-muted" data-gt-col="archived_by"><?php echo htmlspecialchars($at['archiver_name'] ?? 'Group Leader'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tab 5: Activity Audit History -->
                    <div class="tab-pane fade p-3" id="tab-history" role="tabpanel">
                        <?php if (empty($activityHistory)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-clock-history fs-1 d-block mb-2"></i>
                                No audit activity logged for this group yet.
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($activityHistory as $h): ?>
                                    <div class="list-group-item px-0 py-2 border-bottom">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1" style="font-size: 0.7rem;">
                                                    <?php echo htmlspecialchars(str_replace('_', ' ', $h['action_type']), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($h['actor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if (!empty($h['task_title'])): ?>
                                                    &bull; <span class="text-secondary"><?php echo htmlspecialchars($h['task_title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($h['reason'])): ?>
                                                    <div class="small text-muted mt-1 fst-italic">Reason/Note: "<?php echo htmlspecialchars($h['reason'], ENT_QUOTES, 'UTF-8'); ?>"</div>
                                                <?php endif; ?>
                                            </div>
                                            <span class="text-muted small" style="font-size: 0.75rem;">
                                                <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($h['created_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>