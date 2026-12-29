<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$isProposalApproved = !empty($isProposalApproved);
$proposalStatus = $proposalStatus ?? 'not_submitted';
$selectedFilter = $selectedFilter ?? ($_GET['filter'] ?? 'assigned');
$selectedWeek = $selectedWeek ?? ($_GET['week'] ?? 'all');
$selectedWeekStr = (string)$selectedWeek;
$progress = $progress ?? [
    'has_tasks' => false,
    'completion_percentage' => 0,
    'completed_tasks' => 0,
    'total_tasks' => 0,
    'in_progress_tasks' => 0,
    'pending_tasks' => 0,
    'pending_review_tasks' => 0,
    'weeks_breakdown' => [],
];
$weeksBreakdown = $weeksBreakdown ?? ($progress['weeks_breakdown'] ?? []);
$durationWeeks = (int)($calendar['duration_weeks'] ?? 8);
if ($durationWeeks < 1) {
    $durationWeeks = 1;
}
$allWeeksList = range(1, $durationWeeks);
?>

<div class="row g-4 py-3">
    <!-- Header Navigation & Page Title -->
    <div class="col-12">
        <!-- Mobile Header Back Row (Screen 4 Reference) -->
        <div class="d-flex align-items-center gap-2 mb-3 d-md-none">
            <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/student/project'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-light border rounded-circle p-2 d-inline-flex align-items-center justify-content-center text-dark gt-smart-back-btn" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/student/project', ENT_QUOTES, 'UTF-8'); ?>" style="width: 36px; height: 36px;" aria-label="Back to My Project">
                <i class="bi bi-arrow-left"></i>
            </a>
            <h1 class="h5 fw-bold text-dark mb-0">Tasks</h1>
        </div>

        <div class="d-none d-md-flex align-items-center mb-2">
            <?php echo smart_back_button($baseUrl . '/student/project'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">My Assigned Tasks &amp; Project Progress</h2>
                <p class="text-secondary small mb-0">
                    <?php if (!empty($isSolo)): ?>
                        Track your independent project tasks, submit completed milestones, and maintain your weekly timeline.
                    <?php else: ?>
                        Track tasks assigned to you by your Group Leader, submit completed tasks for Leader review, and report progress according to the configured schedule.
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($isSolo)): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm text-white fw-bold">
                        <i class="bi bi-kanban-fill me-1"></i> Manage Solo Tasks
                    </a>
                <?php elseif (!empty($isLeader)): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm px-3 shadow-sm text-dark fw-bold">
                        <i class="bi bi-kanban-fill me-1"></i> Manage Group Tasks (Leader)
                    </a>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                    <i class="bi bi-pencil-square me-1"></i> Submit Progress Report
                </a>
            </div>
        </div>
    </div>

    <!-- Proposal Approval Requirement Alert Banner -->
    <?php if (!$isProposalApproved): ?>
        <div class="col-12">
            <?php if ($proposalStatus === 'pending_review'): ?>
                <div class="alert alert-info border-info-subtle shadow-sm rounded-3 p-3 mb-0 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-clock-history fs-2 text-info"></i>
                        <div>
                            <h5 class="fw-bold text-dark mb-1">FYP Proposal Under Review &mdash; Task Workflow Pending Approval</h5>
                            <p class="small text-secondary mb-0">
                                Your group's proposal is currently being reviewed by your supervisor. Task creation and management will be enabled as soon as your supervisor officially approves the proposal.
                            </p>
                        </div>
                    </div>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-info btn-sm text-white text-nowrap px-3 fw-semibold">
                        <i class="bi bi-file-earmark-check me-1" aria-hidden="true"></i>View Proposal Status &rarr;
                    </a>
                </div>
            <?php elseif ($proposalStatus === 'rejected'): ?>
                <div class="alert alert-danger border-danger-subtle shadow-sm rounded-3 p-3 mb-0 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-exclamation-octagon-fill fs-2 text-danger"></i>
                        <div>
                            <h5 class="fw-bold text-dark mb-1">FYP Proposal Rejected &mdash; Task Workflow Blocked</h5>
                            <p class="small text-secondary mb-0">
                                Your group's proposal was rejected by your supervisor. Project tasks are on hold until your Group Leader and team revise and resubmit the proposal for approval.
                            </p>
                        </div>
                    </div>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-danger btn-sm text-white text-nowrap px-3 fw-semibold">
                        <i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Review Feedback &rarr;
                    </a>
                </div>
            <?php else: ?>
                <div class="alert alert-warning border-warning-subtle shadow-sm rounded-3 p-3 mb-0 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-file-earmark-text-fill fs-2 text-warning"></i>
                        <div>
                            <h5 class="fw-bold text-dark mb-1">FYP Proposal Not Submitted &mdash; Task Workflow Locked</h5>
                            <p class="small text-secondary mb-0">
                                Tasks cannot be managed until your group's FYP proposal has been formally submitted and approved by your supervisor.
                            </p>
                        </div>
                    </div>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm text-dark text-nowrap px-3 fw-bold">
                        <i class="bi bi-folder2-open me-1" aria-hidden="true"></i>Go to Proposal Workspace &rarr;
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Overall Project Task Progress & Schedule Card -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-2">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Overall FYP Project Progress</span>
                    <h4 class="fw-bold text-dark mb-0">
                        <?php if ($progress['has_tasks']): ?>
                            <?php echo (int)$progress['completion_percentage']; ?>% Complete
                        <?php else: ?>
                            <span class="text-secondary">No Tasks Added Yet (0%)</span>
                        <?php endif; ?>
                    </h4>
                </div>
                <div class="text-md-end">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                        <?php echo (int)$progress['completed_tasks']; ?> of <?php echo (int)$progress['total_tasks']; ?> Tasks Completed
                    </span>
                    <div class="text-muted small mt-1">
                        Timeline: <?php echo (int)$calendar['duration_weeks']; ?> Weeks &bull; Reporting Schedule: <strong><?php echo htmlspecialchars($calendar['reporting_label'] ?? 'Weekly'); ?></strong>
                    </div>
                </div>
            </div>
            <div class="progress" style="height: 12px;">
                <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" role="progressbar" 
                     style="width: <?php echo (int)$progress['completion_percentage']; ?>%;" 
                     aria-valuenow="<?php echo (int)$progress['completion_percentage']; ?>" 
                     aria-valuemin="0" 
                     aria-valuemax="100"></div>
            </div>
            <div class="d-flex flex-column flex-sm-row justify-content-between text-muted small mt-2 gap-1">
                <span>Group: <strong><?php echo htmlspecialchars($group['title'] ?? $group['group_code'], ENT_QUOTES, 'UTF-8'); ?></strong></span>
                <span><?php echo (int)$progress['in_progress_tasks']; ?> in progress &bull; <?php echo (int)$progress['pending_tasks']; ?> pending &bull; <?php echo (int)($progress['pending_review_tasks'] ?? 0); ?> awaiting review</span>
            </div>
        </div>
    </div>

    <!-- Assigned Tasks List Card -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <h6 class="fw-bold text-dark mb-0">
                        <i class="bi bi-list-task me-1 text-primary"></i> Tasks Directory
                    </h6>
                    <div class="btn-group btn-group-sm ms-md-2">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks' . ($selectedWeekStr !== 'all' ? '?week=' . (int)$selectedWeekStr : ''), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-<?php echo $selectedFilter !== 'all_group' ? 'primary' : 'outline-secondary'; ?> py-1 px-3 fw-semibold">
                            <i class="bi bi-person-check me-1"></i> Assigned to Me
                        </a>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks?filter=all_group' . ($selectedWeekStr !== 'all' ? '&week=' . (int)$selectedWeekStr : ''), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-<?php echo $selectedFilter === 'all_group' ? 'primary' : 'outline-secondary'; ?> py-1 px-3 fw-semibold">
                            <i class="bi bi-people me-1"></i> All Group Tasks
                        </a>
                    </div>
                </div>

                <!-- Week Selector Pills -->
                <div class="d-flex flex-wrap align-items-center gap-1">
                    <span class="small text-secondary fw-semibold me-1">Week:</span>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks' . ($selectedFilter === 'all_group' ? '?filter=all_group&week=all' : '?week=all'), ENT_QUOTES, 'UTF-8'); ?>" 
                       class="btn btn-sm <?php echo ($selectedWeekStr === 'all') ? 'btn-primary' : 'btn-outline-secondary'; ?> py-0 px-2" style="font-size: 0.78rem;">
                        All
                    </a>
                    <?php foreach ($allWeeksList as $wN): ?>
                        <?php
                        $wData = $weeksBreakdown[$wN] ?? ['completion_percentage' => 0, 'total_tasks' => 0];
                        $wCount = (int)$wData['total_tasks'];
                        $wPct = (int)$wData['completion_percentage'];
                        $btnCls = ($selectedWeekStr === (string)$wN) ? 'btn-primary' : 'btn-outline-secondary';
                        ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks' . ($selectedFilter === 'all_group' ? '?filter=all_group&week=' . $wN : '?week=' . $wN), ENT_QUOTES, 'UTF-8'); ?>" 
                           class="btn btn-sm <?php echo $btnCls; ?> py-0 px-2" style="font-size: 0.78rem;" title="<?php echo $wCount; ?> task(s) - <?php echo $wPct; ?>% completed">
                            W<?php echo $wN; ?>
                        </a>
                    <?php endforeach; ?>
                    <span class="d-none d-md-inline-flex ms-1">
                        <?php echo gt_table_columns_btn('student_tasks', [], ['compact' => true]); ?>
                    </span>
                </div>
            </div>

            <div class="card-body p-0">
                <?php if (empty($tasks)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-clipboard-check fs-1 text-muted"></i>
                        <h5 class="fw-bold text-dark mt-3">No Tasks Found</h5>
                        <p class="text-secondary small max-w-md mx-auto mb-3">
                            <?php if ($selectedFilter === 'all_group'): ?>
                                <?php if ($selectedWeekStr !== 'all'): ?>
                                    No tasks have been planned for Week <?php echo htmlspecialchars($selectedWeekStr); ?> in your group.
                                <?php else: ?>
                                    No project tasks have been defined yet for your FYP group.
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if ($selectedWeekStr !== 'all'): ?>
                                    You have no tasks assigned to you for Week <?php echo htmlspecialchars($selectedWeekStr); ?>. Switch to "All Weeks" or "All Group Tasks".
                                <?php else: ?>
                                    You currently have no tasks specifically assigned to you. Click "All Group Tasks" above to see the team's milestones.
                                <?php endif; ?>
                            <?php endif; ?>
                        </p>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks?filter=all_group', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-people me-1" aria-hidden="true"></i>View All Group Tasks
                        </a>
                    </div>
                <?php else: ?>
                    <!-- Mobile Stacked Task Cards (Screen 4 Reference) -->
                    <div class="d-md-none p-3">
                        <?php
                        $mPending = 0;
                        $mInProgress = 0;
                        $mCompleted = 0;
                        foreach ($tasks as $chk) {
                            $cs = $chk['completion_status'] ?? ($chk['status'] === 'completed' ? 'approved' : 'not_submitted');
                            if ($cs === 'approved' || $chk['status'] === 'completed') {
                                $mCompleted++;
                            } elseif ($chk['status'] === 'in_progress' || $cs === 'pending_review') {
                                $mInProgress++;
                            } else {
                                $mPending++;
                            }
                        }
                        ?>
                        <!-- Mobile Filter Pills -->
                        <div class="d-flex align-items-center gap-2 mb-3 overflow-x-auto pb-1" id="mobileTaskFilterPills">
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-semibold text-white filter-btn active" data-filter="all">
                                <i class="bi bi-list-task me-1" aria-hidden="true"></i>All (<?php echo count($tasks); ?>)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary filter-btn" data-filter="pending">
                                <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Pending (<?php echo $mPending; ?>)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary filter-btn" data-filter="in_progress">
                                <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>In Progress (<?php echo $mInProgress; ?>)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold text-secondary filter-btn" data-filter="completed">
                                <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Completed (<?php echo $mCompleted; ?>)
                            </button>
                        </div>

                        <!-- Stacked Task Cards List -->
                        <div class="d-flex flex-column gap-2" id="mobileTaskList">
                            <?php foreach ($tasks as $t): ?>
                                <?php
                                $cs = $t['completion_status'] ?? ($t['status'] === 'completed' ? 'approved' : 'not_submitted');
                                $isComp = ($cs === 'approved' || $t['status'] === 'completed');
                                $isInProg = ($t['status'] === 'in_progress' || $cs === 'pending_review');
                                
                                $cardFilterGroup = 'pending';
                                $badgeCls = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                                $badgeTxt = 'Pending';
                                
                                if ($isComp) {
                                    $cardFilterGroup = 'completed';
                                    $badgeCls = 'bg-success-subtle text-success border border-success-subtle';
                                    $badgeTxt = 'Completed';
                                } elseif ($isInProg) {
                                    $cardFilterGroup = 'in_progress';
                                    $badgeCls = 'bg-primary-subtle text-primary border border-primary-subtle';
                                    $badgeTxt = 'In Progress';
                                }
                                ?>
                                <div class="gt-mobile-card p-3 bg-white d-flex align-items-center justify-content-between gt-mobile-task-item" data-status="<?php echo $cardFilterGroup; ?>" data-bs-toggle="modal" data-bs-target="#taskModal_<?php echo (int)$t['id']; ?>" style="cursor: pointer;">
                                    <div class="d-flex align-items-center gap-3 min-w-0">
                                        <div class="gt-mobile-icon-box bg-light-blue text-primary flex-shrink-0">
                                            <i class="bi bi-file-earmark-text fs-4"></i>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="fw-bold text-dark text-truncate mb-0" style="max-width: 170px;">
                                                <?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div class="small text-secondary">
                                                Week <?php echo (int)($t['week_number'] ?? 1); ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <span class="badge <?php echo $badgeCls; ?> px-2 py-1 fw-semibold small">
                                            <?php echo $badgeTxt; ?>
                                        </span>
                                        <i class="bi bi-chevron-right text-secondary small"></i>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-hover align-middle mb-0" data-gt-table="student_tasks">
                            <thead class="table-light text-secondary small text-uppercase">
                                <tr>
                                    <th style="min-width: 240px;" data-gt-col="task_title">Task Title &amp; Deliverable</th>
                                    <th data-gt-col="week">Week</th>
                                    <th data-gt-col="assignees">Assignee(s)</th>
                                    <th data-gt-col="priority">Priority</th>
                                    <th data-gt-col="timeline">Timeline</th>
                                    <th data-gt-col="status">Status</th>
                                    <th class="text-end" style="min-width: 160px;" data-gt-col="actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tasks as $t): ?>
                                    <?php
                                    $isAssignedToMe = false;
                                    if (!empty($t['assignees']) && is_array($t['assignees'])) {
                                        foreach ($t['assignees'] as $asg) {
                                            if ((int)$asg['id'] === (int)$user['id']) {
                                                $isAssignedToMe = true;
                                                break;
                                            }
                                        }
                                    }
                                    $compStatus = $t['completion_status'] ?? ($t['status'] === 'completed' ? 'approved' : 'not_submitted');
                                    $isCompleted = ($compStatus === 'approved' || $t['status'] === 'completed');
                                    ?>
                                    <tr class="<?php echo $isAssignedToMe ? 'table-light' : ''; ?>">
                                        <td data-gt-col="task_title">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if ($isAssignedToMe): ?>
                                                    <span class="badge bg-primary text-white" style="font-size: 0.68rem;">
                                                        <i class="bi bi-person-fill"></i> Yours
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-secondary small text-truncate" style="max-width: 320px;" title="<?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <?php if (!empty($t['expected_deliverable'])): ?>
                                                <div class="small text-muted mt-1">
                                                    <i class="bi bi-box-seam me-1 text-primary"></i> Deliverable: <strong><?php echo htmlspecialchars($t['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?></strong>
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
                                                    <i class="bi bi-exclamation-octagon-fill me-1"></i><strong>Group Leader Feedback:</strong> <?php echo htmlspecialchars($t['leader_feedback'], ENT_QUOTES, 'UTF-8'); ?>
                                                    <div class="mt-1 fw-semibold text-dark">Please revise your deliverable and resubmit for review.</div>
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
                                                        <span class="badge <?php echo ((int)$asg['id'] === (int)$user['id']) ? 'bg-primary text-white border-primary' : 'bg-light text-dark border'; ?>">
                                                            <?php echo htmlspecialchars($asg['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                            <?php if ((int)$asg['id'] === (int)$user['id']): ?>
                                                                (You)
                                                            <?php endif; ?>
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
                                        <td data-gt-col="status">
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
                                        <td class="text-end" data-gt-col="actions">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#taskModal_<?php echo (int)$t['id']; ?>" title="View Task Details" aria-label="View Task Details">
                                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                                </button>

                                                <?php if ($isAssignedToMe || !empty($isLeader)): ?>
                                                    <?php if (!$isCompleted && $compStatus === 'not_submitted'): ?>
                                                        <button type="button" class="btn btn-success btn-sm py-1 px-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#submitCompletionModal_<?php echo $t['id']; ?>" title="Submit task for completion review">
                                                            <i class="bi bi-check2-circle me-1"></i> Submit Completion
                                                        </button>
                                                    <?php elseif ($compStatus === 'rejected'): ?>
                                                        <button type="button" class="btn btn-warning btn-sm py-1 px-2 fw-semibold text-dark" data-bs-toggle="modal" data-bs-target="#submitCompletionModal_<?php echo $t['id']; ?>" title="Revise and resubmit completion">
                                                            <i class="bi bi-arrow-repeat me-1"></i> Revise &amp; Resubmit
                                                        </button>
                                                    <?php elseif ($compStatus === 'pending_review'): ?>
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle py-1 px-2" title="Waiting for Group Leader decision">
                                                            <i class="bi bi-hourglass-split me-1"></i> Under Review
                                                        </span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Modal: Task Details -->
                                    <div class="modal fade" id="taskModal_<?php echo (int)$t['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content shadow border-0">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold text-dark">
                                                        <i class="bi bi-info-circle me-1 text-primary"></i> Task Details
                                                    </h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body p-4">
                                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold">
                                                            Week <?php echo (int)($t['week_number'] ?? 1); ?>
                                                        </span>
                                                        <span class="badge <?php echo $prioBadge; ?> text-capitalize">
                                                            <?php echo htmlspecialchars($t['priority'], ENT_QUOTES, 'UTF-8'); ?> Priority
                                                        </span>
                                                    </div>

                                                    <h5 class="fw-bold text-dark mb-2"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></h5>
                                                    <p class="text-secondary small mb-3"><?php echo nl2br(htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8')); ?></p>

                                                    <?php if (!empty($t['expected_deliverable'])): ?>
                                                        <div class="alert alert-light border small text-dark p-2 mb-3">
                                                            <strong>Deliverable:</strong> <?php echo htmlspecialchars($t['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($t['original_week_number'])): ?>
                                                        <div class="alert alert-info-subtle text-info border border-info-subtle small p-2 mb-3">
                                                            <strong>Transferred Task:</strong> Moved from Week <?php echo (int)$t['original_week_number']; ?> with <?php echo (int)($t['transfer_percentage'] ?? 0); ?>% completion carry-forward.
                                                            <?php if (!empty($t['transfer_reason'])): ?>
                                                                <div class="mt-1 text-dark">Reason: "<?php echo htmlspecialchars($t['transfer_reason']); ?>"</div>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($t['leader_feedback'])): ?>
                                                        <div class="alert alert-danger-subtle text-danger border border-danger-subtle small p-2 mb-3">
                                                            <strong>Leader Feedback:</strong> <?php echo htmlspecialchars($t['leader_feedback']); ?>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($t['completion_proof_file'])): ?>
                                                        <div class="mb-3">
                                                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/evidence/' . (int)$t['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm w-100" target="_blank">
                                                                <i class="bi bi-download me-1"></i> Download Submitted Evidence File
                                                            </a>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="small text-muted border-top pt-2">
                                                        <div><strong>Start Date:</strong> <?php echo htmlspecialchars($t['start_date'] ?? 'Not set'); ?></div>
                                                        <div><strong>Due Date:</strong> <?php echo htmlspecialchars($t['due_date'] ?? 'Not set'); ?></div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer bg-light">
                                                    <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Modal: Submit Task for Completion Review -->
                                    <div class="modal fade" id="submitCompletionModal_<?php echo (int)$t['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <div class="modal-content shadow border-0">
                                                <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . (int)$t['id'] . '/submit-completion', ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data">
                                                    <?php echo Csrf::field(); ?>
                                                    <input type="hidden" name="redirect_url" value="<?php echo htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>">
                                                    <div class="modal-header bg-success text-white">
                                                        <h5 class="modal-title fw-bold">
                                                            <i class="bi bi-check2-circle me-1"></i> Submit Task for Completion Review
                                                        </h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body p-4">
                                                        <div class="alert alert-light border small text-secondary mb-3">
                                                            Task: <strong><?php echo htmlspecialchars($t['title']); ?></strong> (Week <?php echo (int)($t['week_number'] ?? 1); ?>)<br>
                                                            Your submission will be reviewed and officially approved by your Group Leader.
                                                        </div>

                                                        <?php if ($compStatus === 'rejected' && !empty($t['leader_feedback'])): ?>
                                                            <div class="alert alert-danger-subtle text-danger border border-danger-subtle small p-2 mb-3">
                                                                <strong>Leader's Previous Feedback:</strong> <?php echo htmlspecialchars($t['leader_feedback']); ?>
                                                            </div>
                                                        <?php endif; ?>

                                                        <div class="mb-3">
                                                            <label class="form-label small fw-bold text-dark">Proof / Evidence File (Optional)</label>
                                                            <input type="file" name="proof_file" class="form-control" accept=".jpg,.jpeg,.png,.pdf,.txt,.zip,.doc,.docx">
                                                            <div class="form-text small">Upload an image or document proof (JPG, PNG, PDF, DOCX, ZIP &mdash; max 20MB). Optional.</div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label small fw-bold text-dark">Completion Notes / Message (Optional)</label>
                                                            <textarea name="completion_notes" class="form-control" rows="3" placeholder="Provide a summary of the completed work, links, or explanation..."><?php echo htmlspecialchars($t['completion_notes'] ?? ''); ?></textarea>
                                                            <div class="form-text small">Optional message or explanation for your Group Leader.</div>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer bg-light">
                                                        <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                        <button type="submit" class="btn btn-success btn-sm px-4 fw-bold"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit for Review</button>
                                                    </div>
                                                </form>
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
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var filterBtns = document.querySelectorAll('#mobileTaskFilterPills .filter-btn');
    filterBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            filterBtns.forEach(function (b) {
                b.classList.remove('btn-primary', 'text-white', 'active');
                b.classList.add('btn-light', 'border', 'text-secondary');
            });
            btn.classList.remove('btn-light', 'border', 'text-secondary');
            btn.classList.add('btn-primary', 'text-white', 'active');
            var f = btn.getAttribute('data-filter');
            var items = document.querySelectorAll('#mobileTaskList .gt-mobile-task-item');
            items.forEach(function (card) {
                if (f === 'all' || card.getAttribute('data-status') === f) {
                    card.classList.remove('d-none');
                    card.classList.add('d-flex');
                } else {
                    card.classList.remove('d-flex');
                    card.classList.add('d-none');
                }
            });
        });
    });
});
</script>