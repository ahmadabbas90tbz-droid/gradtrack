<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$progress = $project['progress'];
$calendar = $project['calendar'];
$members = $project['members'] ?? [];
$isProposalApproved = !empty($isProposalApproved);
$isSolo = !empty($is_solo);
$proposalStatus = $proposalStatus ?? 'not_submitted';
$weeksBreakdown = $progress['weeks_breakdown'] ?? [];
$pendingCompletions = $pendingCompletions ?? [];
$durationWeeks = (int)($calendar['duration_weeks'] ?? 8);
if ($durationWeeks < 1) {
    $durationWeeks = 1;
}
$allWeeksList = range(1, $durationWeeks);
$selectedWeekStr = (string)($selectedWeek ?? 'all');
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/student/tasks'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0"><?php echo $isSolo ? 'Solo Project Task Management' : 'Project Task Management'; ?></h2>
                <p class="text-secondary small mb-0">
                    <?php if ($isSolo): ?>
                        Solo Student Workspace &mdash; Define project timeline, manage weekly tasks, submit completion deliverables, and track progress.
                    <?php else: ?>
                        Group Leader Dashboard &mdash; Define project timeline, assign weekly tasks, review completion submissions, and track overall progress.
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if (!$isSolo): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/inbox', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm">
                        <i class="bi bi-inbox-fill me-1"></i> Weekly Reports Inbox
                    </a>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-sm">
                    <i class="bi bi-pencil-square me-1"></i> Submit Progress
                </a>
                <?php if ($isProposalApproved): ?>
                    <button type="button" class="btn btn-outline-dark btn-sm px-3 shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#timelineConfigModal">
                        <i class="bi bi-sliders me-1"></i> Timeline &amp; Schedule
                    </button>
                    <?php if (!empty($calendar['has_configured_timeline'])): ?>
                        <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTaskModal">
                            <i class="bi bi-plus-circle me-1"></i> Add New Task
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm px-3 shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#timelineConfigModal" title="Configure Timeline First">
                            <i class="bi bi-lock-fill me-1"></i> Add Task (Configure Timeline First)
                        </button>
                    <?php endif; ?>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary btn-sm px-3 shadow-sm fw-semibold" disabled title="Locked: FYP proposal must be approved by your supervisor first">
                        <i class="bi bi-lock-fill me-1"></i> Timeline &amp; Tasks (Locked)
                    </button>
                <?php endif; ?>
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
                            <h5 class="fw-bold text-dark mb-1">FYP Proposal Under Review &mdash; Task Creation Locked</h5>
                            <p class="small text-secondary mb-0">
                                Your group's proposal is currently being reviewed by your supervisor. Timeline setup and weekly task management will be unlocked as soon as your supervisor officially approves the proposal.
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
                            <h5 class="fw-bold text-dark mb-1">FYP Proposal Rejected &mdash; Task Creation Blocked</h5>
                            <p class="small text-secondary mb-0">
                                Your group's proposal was rejected by your supervisor. Task creation is blocked. Please review supervisor feedback in the Proposal Workspace, revise, and resubmit for approval.
                            </p>
                        </div>
                    </div>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-danger btn-sm text-white text-nowrap px-3 fw-semibold">
                        <i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Review Feedback &amp; Revise &rarr;
                    </a>
                </div>
            <?php else: ?>
                <div class="alert alert-warning border-warning-subtle shadow-sm rounded-3 p-3 mb-0 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-file-earmark-text-fill fs-2 text-warning"></i>
                        <div>
                            <h5 class="fw-bold text-dark mb-1">FYP Proposal Not Submitted &mdash; Task Creation Locked</h5>
                            <p class="small text-secondary mb-0">
                                <?php echo $isSolo ? 'Project tasks and timeline cannot be configured until your FYP proposal has been formally submitted and approved by your supervisor.' : 'A Group Leader cannot configure project timeline or create tasks until the group\'s FYP proposal has been formally submitted and approved by the supervisor.'; ?>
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

    <?php if ($isProposalApproved && empty($calendar['has_configured_timeline'])): ?>
        <!-- Level 2 Milestone Notice -->
        <div class="col-12">
            <div class="alert alert-warning border-warning-subtle shadow-sm rounded-3 p-3 mb-0 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-calendar2-range fs-2 text-warning"></i>
                    <div>
                        <h5 class="fw-bold text-dark mb-1">Level 2 Milestone: Project Timeline Setup Required</h5>
                        <p class="small text-secondary mb-0">
                            Your FYP proposal has been approved! Before creating weekly tasks, you must explicitly configure your project duration (number of weeks) and start date.
                        </p>
                    </div>
                </div>
                <button type="button" class="btn btn-warning btn-sm text-dark text-nowrap px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#timelineConfigModal">
                    <i class="bi bi-sliders me-1"></i> Configure Project Timeline &rarr;
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Project Information & Timeline Card -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <div class="row g-3">
                <div class="col-md-7">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold">
                            <?php echo htmlspecialchars($project['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <?php if ($isProposalApproved): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold">
                                <i class="bi bi-check-circle me-1"></i> Proposal Approved
                            </span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fw-semibold">
                                Proposal <?php echo ucfirst(str_replace('_', ' ', $proposalStatus)); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <h3 class="fw-bold text-dark mb-1">
                        <?php echo htmlspecialchars($project['project_title'], ENT_QUOTES, 'UTF-8'); ?>
                    </h3>
                    <p class="text-secondary small mb-3">
                        <i class="bi bi-mortarboard me-1"></i> <?php echo htmlspecialchars($project['class_name'] . ' (' . $project['section'] . ')', ENT_QUOTES, 'UTF-8'); ?> &bull;
                        Program: <?php echo htmlspecialchars($project['academic_program'], ENT_QUOTES, 'UTF-8'); ?> &bull;
                        Supervisor: <strong><?php echo htmlspecialchars($project['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    </p>

                    <div class="d-flex flex-wrap gap-3 small">
                        <div>
                            <?php if ($isSolo): ?>
                                <span class="text-muted d-block">Solo Project Owner:</span>
                                <span class="fw-semibold text-dark"><i class="bi bi-person-fill text-primary me-1"></i> <?php echo htmlspecialchars($project['leader_name'] ?? $user['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php else: ?>
                                <span class="text-muted d-block">Group Leader:</span>
                                <span class="fw-semibold text-dark"><i class="bi bi-star-fill text-warning me-1"></i> <?php echo htmlspecialchars($project['leader_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <span class="text-muted d-block">Configured Duration:</span>
                            <span class="fw-bold text-primary"><?php echo (int)$calendar['duration_weeks']; ?> Weeks</span>
                        </div>
                        <div>
                            <span class="text-muted d-block">Start Date:</span>
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($project['start_date'] ?? $calendar['start_date'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div>
                            <span class="text-muted d-block">Target End Date:</span>
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($project['target_end_date'] ?? 'Auto calculated', ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div>
                            <span class="text-muted d-block">Reporting Schedule:</span>
                            <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($calendar['reporting_label'] ?? 'Weekly'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Group Members List -->
                <div class="col-md-5 border-start-md ps-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-dark mb-0"><i class="bi bi-people me-1 text-primary"></i> Team Members (<?php echo count($members); ?>)</h6>
                        <?php if ($isProposalApproved): ?>
                            <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#timelineConfigModal" title="Edit Schedule" aria-label="Edit Schedule">
                                <i class="bi bi-pencil-square" aria-hidden="true"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($members)): ?>
                        <div class="alert alert-warning small p-2 mb-0">No active members enrolled in this group.</div>
                    <?php else: ?>
                        <div class="list-group list-group-flush small">
                            <?php foreach ($members as $m): ?>
                                <div class="list-group-item px-0 py-1 bg-transparent d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if (!empty($m['is_leader'])): ?>
                                            <span class="badge bg-warning text-dark py-0 px-1 ms-1" style="font-size: 0.65rem;">Leader</span>
                                        <?php endif; ?>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($m['roll_no'] ?? $m['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                    <span class="badge bg-light text-secondary border">Eligible</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Dynamic Overall Project Progress Bar (Average of Weekly Progress %) -->
            <div class="mt-4 pt-3 border-top">
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-1">
                    <div>
                        <span class="text-secondary small fw-semibold text-uppercase">Overall FYP Project Progress</span>
                        <h5 class="fw-bold text-dark mb-0">
                            <?php if ($progress['has_tasks']): ?>
                                <?php echo (int)$progress['completion_percentage']; ?>% Complete
                            <?php else: ?>
                                <span class="text-secondary">No Tasks Added Yet (0%)</span>
                            <?php endif; ?>
                        </h5>
                    </div>
                    <div class="text-sm-end">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                            <?php echo (int)$progress['completed_tasks']; ?> / <?php echo (int)$progress['total_tasks']; ?> Tasks Approved Completed
                        </span>
                        <div class="text-muted small mt-1">
                            Calculated as average of weekly progress percentages across all <?php echo (int)$calendar['duration_weeks']; ?> configured weeks.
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
            </div>
        </div>
    </div>

    <!-- Quick Metric Cards -->
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-primary">
            <span class="text-primary small fw-semibold text-uppercase">Total Active Tasks</span>
            <h2 class="fw-bold text-primary mb-0 mt-1"><?php echo (int)$progress['total_tasks']; ?></h2>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-success">
            <span class="text-success small fw-semibold text-uppercase">Approved / Completed</span>
            <h2 class="fw-bold text-success mb-0 mt-1"><?php echo (int)$progress['completed_tasks']; ?></h2>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-warning">
            <span class="text-warning-emphasis small fw-semibold text-uppercase">In Progress</span>
            <h2 class="fw-bold text-warning-emphasis mb-0 mt-1"><?php echo (int)$progress['in_progress_tasks']; ?></h2>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3 text-center border-start border-4 border-danger">
            <span class="text-danger small fw-semibold text-uppercase">Review Queue</span>
            <h2 class="fw-bold text-danger mb-0 mt-1"><?php echo count($pendingCompletions); ?></h2>
        </div>
    </div>

    <!-- Main Tasks Management Table & Tabs -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom p-3">
                <ul class="nav nav-pills card-header-pills" id="taskTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" id="active-tasks-tab" data-bs-toggle="pill" data-bs-target="#active-tasks" type="button" role="tab">
                            <i class="bi bi-list-check me-1"></i> Active Tasks (<?php echo (int)$progress['total_tasks']; ?>)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold <?php echo !empty($pendingCompletions) ? 'text-danger' : ''; ?>" id="review-queue-tab" data-bs-toggle="pill" data-bs-target="#review-queue" type="button" role="tab">
                            <i class="bi bi-patch-check-fill me-1"></i> Completion Review Queue
                            <?php if (!empty($pendingCompletions)): ?>
                                <span class="badge bg-danger text-white ms-1"><?php echo count($pendingCompletions); ?></span>
                            <?php endif; ?>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="archived-tasks-tab" data-bs-toggle="pill" data-bs-target="#archived-tasks" type="button" role="tab">
                            <i class="bi bi-archive me-1"></i> Archived Tasks
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="activity-tab" data-bs-toggle="pill" data-bs-target="#activity-log" type="button" role="tab">
                            <i class="bi bi-clock-history me-1"></i> Task Activity Audit Log
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card-body p-0">
                <div class="tab-content" id="taskTabsContent">
                    <!-- Tab 1: Active Tasks -->
                    <div class="tab-pane fade show active p-3" id="active-tasks" role="tabpanel">
                        <?php 
                        $activeTasks = array_values(array_filter($tasks, fn($t) => empty($t['is_archived'])));
                        ?>

                        <!-- Week-by-Week Navigation Pills -->
                        <div class="border rounded-3 p-3 bg-light mb-3">
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <span class="small fw-bold text-secondary text-uppercase me-2">
                                    <i class="bi bi-calendar-range me-1"></i> Timeline Weeks:
                                </span>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage?week=all', ENT_QUOTES, 'UTF-8'); ?>" 
                                   class="btn btn-sm <?php echo ($selectedWeekStr === 'all') ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                                    All Weeks
                                </a>
                                <?php foreach ($allWeeksList as $wN): ?>
                                    <?php 
                                    $wData = $weeksBreakdown[$wN] ?? ['completion_percentage' => 0, 'total_tasks' => 0];
                                    $wPct = (int)$wData['completion_percentage'];
                                    $wCount = (int)$wData['total_tasks'];
                                    $badgeCls = ($wCount === 0) ? 'bg-light text-secondary border' : (($wPct === 100) ? 'bg-success text-white' : (($wPct > 0) ? 'bg-warning text-dark' : 'bg-secondary text-white'));
                                    $btnCls = ($selectedWeekStr === (string)$wN) ? 'btn-primary' : 'btn-outline-secondary';
                                    ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage?week=' . $wN, ENT_QUOTES, 'UTF-8'); ?>" 
                                       class="btn btn-sm <?php echo $btnCls; ?> d-inline-flex align-items-center gap-1">
                                        Week <?php echo $wN; ?>
                                        <span class="badge <?php echo $badgeCls; ?>" style="font-size: 0.65rem;">
                                            <?php echo $wCount > 0 ? "{$wPct}%" : "0 tasks"; ?>
                                        </span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Weekly Selected Banner (If a specific week is selected) -->
                        <?php if ($selectedWeekStr !== 'all' && is_numeric($selectedWeekStr)): ?>
                            <?php 
                            $currWNum = (int)$selectedWeekStr;
                            $currWData = $weeklyProgress ?? ($weeksBreakdown[$currWNum] ?? ['total_tasks' => 0, 'completed_tasks' => 0, 'completion_percentage' => 0, 'has_tasks' => false]);
                            ?>
                            <div class="alert alert-light border shadow-sm p-3 mb-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">
                                        <i class="bi bi-calendar-check text-primary me-1"></i> Week <?php echo $currWNum; ?> Task Allocation
                                    </h6>
                                    <div class="text-secondary small">
                                        <?php if ($currWData['has_tasks']): ?>
                                            <strong><?php echo (int)$currWData['completed_tasks']; ?> of <?php echo (int)$currWData['total_tasks']; ?> tasks completed (<?php echo (int)$currWData['completion_percentage']; ?>%)</strong> &bull; Multiple tasks can be created and tracked in this week.
                                        <?php else: ?>
                                            <span class="text-warning-emphasis fw-semibold"><i class="bi bi-info-circle me-1"></i> No tasks planned yet for Week <?php echo $currWNum; ?> (0% progress).</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($isProposalApproved): ?>
                                    <div>
                                        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addTaskModal" onclick="document.getElementById('taskWeekNumberInput').value = <?php echo $currWNum; ?>;">
                                            <i class="bi bi-plus-circle me-1"></i> Add Task to Week <?php echo $currWNum; ?>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Task Filters & Search Bar -->
                        <?php if (!empty($activeTasks)): ?>
                            <div class="bg-light p-3 rounded-3 mb-3 border">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-3 col-sm-6">
                                        <label class="form-label small fw-semibold text-secondary mb-1">Filter by Status</label>
                                        <select id="filterStatusSelect" class="form-select form-select-sm">
                                            <option value="all">All Statuses</option>
                                            <option value="pending">Pending</option>
                                            <option value="in_progress">In Progress</option>
                                            <option value="completed">Completed</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <label class="form-label small fw-semibold text-secondary mb-1">Filter by Assignee</label>
                                        <select id="filterAssigneeSelect" class="form-select form-select-sm">
                                            <option value="all">All Group Members</option>
                                            <?php foreach ($members as $m): ?>
                                                <option value="<?php echo (int)$m['student_id']; ?>">
                                                    <?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 col-sm-12">
                                        <label class="form-label small fw-semibold text-secondary mb-1">Search Tasks</label>
                                        <div class="input-group input-group-sm">
                                            <input type="text" id="filterSearchInput" class="form-control" placeholder="Search by task title or deliverable...">
                                            <button type="button" id="resetFiltersBtn" class="btn btn-outline-secondary" title="Reset Filters">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Empty State for Filters -->
                        <div id="noMatchingTasksBanner" class="alert alert-info border-info-subtle text-center py-4 d-none">
                            <i class="bi bi-filter-circle fs-3 text-info d-block mb-2"></i>
                            <h6 class="fw-bold mb-1">No tasks match the selected filter criteria</h6>
                            <p class="small text-secondary mb-0">Try clearing the search box or selecting a different status filter.</p>
                        </div>

                        <?php if (empty($activeTasks)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-clipboard-plus fs-1 text-muted"></i>
                                <h5 class="fw-bold text-dark mt-3">
                                    <?php if ($selectedWeekStr !== 'all'): ?>
                                        No Tasks Planned for Week <?php echo htmlspecialchars($selectedWeekStr); ?>
                                    <?php else: ?>
                                        No Tasks Added Yet
                                    <?php endif; ?>
                                </h5>
                                <p class="text-secondary small max-w-md mx-auto mb-3">
                                    <?php echo $isSolo ? 'You can define multiple tasks for any project week and return anytime to add more tasks and track progress.' : 'As the Group Leader, you can define multiple tasks for any project week, assign them to eligible team members, and return anytime to add more tasks.'; ?>
                                </p>
                                <?php if ($isProposalApproved): ?>
                                    <button type="button" class="btn btn-primary btn-sm px-4 shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTaskModal" <?php if ($selectedWeekStr !== 'all'): ?>onclick="document.getElementById('taskWeekNumberInput').value = <?php echo (int)$selectedWeekStr; ?>;"<?php endif; ?>>
                                        <i class="bi bi-plus-circle me-1"></i> Add Task <?php echo ($selectedWeekStr !== 'all') ? 'to Week ' . htmlspecialchars($selectedWeekStr) : ''; ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                <span class="small text-secondary">Showing <?php echo count($activeTasks); ?> active task(s)</span>
                                <?php echo gt_table_columns_btn('student_leader_tasks'); ?>
                            </div>
                            <div class="table-responsive" id="leaderActiveTasksTable">
                                <table class="table table-hover align-middle mb-0" data-gt-table="student_leader_tasks">
                                    <thead class="table-light text-secondary small text-uppercase">
                                        <tr>
                                            <th style="min-width: 240px;" data-gt-col="task_details">Task Details</th>
                                            <th data-gt-col="week">Week</th>
                                            <th data-gt-col="assignees">Assignee(s)</th>
                                            <th data-gt-col="priority">Priority</th>
                                            <th data-gt-col="timeline">Timeline</th>
                                            <th data-gt-col="completion_status">Completion Status</th>
                                            <th class="text-end" data-gt-col="actions">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($activeTasks as $t): ?>
                                            <?php
                                             $tAssigneeIds = array_map('strval', $t['assignee_ids'] ?? []);
                                             $assigneeAttr = implode(',', $tAssigneeIds);
                                             $compStatus = $t['completion_status'] ?? ($t['status'] === 'completed' ? 'approved' : 'not_submitted');
                                             $isCompleted = ($compStatus === 'approved' || $t['status'] === 'completed');
                                            ?>
                                            <tr class="gt-task-row" 
                                                data-task-week="<?php echo (int)($t['week_number'] ?? 1); ?>" 
                                                data-task-status="<?php echo htmlspecialchars($t['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-task-assignees="<?php echo htmlspecialchars($assigneeAttr, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-task-title="<?php echo htmlspecialchars(strtolower($t['title']), ENT_QUOTES, 'UTF-8'); ?>">
                                                <td data-gt-col="task_details">
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></div>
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
                                                            <i class="bi bi-exclamation-octagon-fill me-1"></i><strong>Revision Feedback:</strong> <?php echo htmlspecialchars($t['leader_feedback']); ?>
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
                                                                    <?php if ((int)$asg['id'] === (int)$user['id']): ?>
                                                                        <span class="text-primary">(You)</span>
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
                                                            <i class="bi bi-hourglass-split me-1"></i> Awaiting Your Review
                                                        </span>
                                                        <div class="mt-1">
                                                            <button type="button" class="btn btn-sm btn-outline-warning py-0 px-1" style="font-size: 0.72rem;" onclick="document.getElementById('review-queue-tab').click();"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Go to Review Queue &rarr;</button>
                                                        </div>
                                                    <?php elseif ($compStatus === 'rejected'): ?>
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                                            <i class="bi bi-exclamation-octagon me-1"></i> Needs Revision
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
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-three-dots-vertical me-1" aria-hidden="true"></i>Actions</button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                            <?php if (!$isCompleted): ?>
                                                                <li>
                                                                    <button type="button" class="dropdown-item text-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#transferModal_<?php echo $t['id']; ?>">
                                                                        <i class="bi bi-arrow-right-circle me-2"></i> Transfer to Another Week
                                                                    </button>
                                                                </li>
                                                                <li>
                                                                    <button type="button" class="dropdown-item text-success fw-semibold" data-bs-toggle="modal" data-bs-target="#completeModal_<?php echo $t['id']; ?>">
                                                                        <i class="bi bi-check-circle me-2"></i> Mark Deliverable Complete
                                                                    </button>
                                                                </li>
                                                                <li>
                                                                    <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . $t['id'] . '/status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                                                        <?php echo Csrf::field(); ?>
                                                                        <input type="hidden" name="status" value="<?php echo $t['status'] === 'in_progress' ? 'pending' : 'in_progress'; ?>">
                                                                        <button type="submit" class="dropdown-item">
                                                                            <i class="bi bi-arrow-left-right me-2"></i> 
                                                                            <?php echo $t['status'] === 'in_progress' ? 'Change to Pending' : 'Change to In Progress'; ?>
                                                                        </button>
                                                                    </form>
                                                                </li>
                                                                <li><hr class="dropdown-divider"></li>
                                                                <li>
                                                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#editModal_<?php echo $t['id']; ?>">
                                                                        <i class="bi bi-pencil me-2"></i> Edit Task
                                                                    </button>
                                                                </li>
                                                            <?php else: ?>
                                                                <li>
                                                                    <button type="button" class="dropdown-item text-warning" data-bs-toggle="modal" data-bs-target="#reopenModal_<?php echo $t['id']; ?>">
                                                                        <i class="bi bi-arrow-counterclockwise me-2"></i> Reopen Task
                                                                    </button>
                                                                </li>
                                                            <?php endif; ?>
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li>
                                                                <button type="button" class="dropdown-item text-secondary" data-bs-toggle="modal" data-bs-target="#archiveModal_<?php echo $t['id']; ?>">
                                                                    <i class="bi bi-archive me-2"></i> Archive Task
                                                                </button>
                                                            </li>
                                                            <li>
                                                                <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . (int)$t['id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                                                    <?php echo Csrf::field(); ?>
                                                                    <button type="submit" class="dropdown-item text-danger" onclick="return confirm('Are you sure you want to permanently delete task &quot;<?php echo htmlspecialchars(addslashes($t['title']), ENT_QUOTES, 'UTF-8'); ?>&quot;?');">
                                                                        <i class="bi bi-trash me-2"></i> Delete Task
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                </td>
                                            </tr>

                                            <!-- Modal: Transfer Incomplete Task -->
                                            <div class="modal fade" id="transferModal_<?php echo $t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content shadow border-0">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . (int)$t['id'] . '/transfer', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                                            <?php echo Csrf::field(); ?>
                                                            <div class="modal-header bg-primary text-white">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-arrow-right-circle me-2"></i> Transfer Task to Another Week</h5>
                                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body p-4">
                                                                <div class="alert alert-light border small text-secondary mb-3">
                                                                    Task: <strong><?php echo htmlspecialchars($t['title']); ?></strong><br>
                                                                    Current Week: <strong>Week <?php echo (int)($t['week_number'] ?? 1); ?></strong>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-bold text-dark">Destination Project Week <span class="text-danger">*</span></label>
                                                                    <select name="destination_week" class="form-select" required>
                                                                        <?php foreach ($allWeeksList as $wN): ?>
                                                                            <?php if ($wN !== (int)($t['week_number'] ?? 1)): ?>
                                                                                <option value="<?php echo $wN; ?>">Week <?php echo $wN; ?><?php echo ($wN > (int)($t['week_number'] ?? 1)) ? ' (Later Week)' : ''; ?></option>
                                                                            <?php endif; ?>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <div class="form-text small">Select the target project week to move this unfinished task into.</div>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-bold text-dark">Work Already Completed Percentage (%) <span class="text-danger">*</span></label>
                                                                    <select name="transfer_percentage" class="form-select" required>
                                                                        <option value="0">0% - Not started</option>
                                                                        <option value="10">10% Completed</option>
                                                                        <option value="20">20% Completed</option>
                                                                        <option value="30">30% Completed</option>
                                                                        <option value="40">40% Completed</option>
                                                                        <option value="50">50% Completed</option>
                                                                        <option value="60">60% Completed</option>
                                                                        <option value="70">70% Completed</option>
                                                                        <option value="80">80% Completed</option>
                                                                        <option value="90">90% Completed</option>
                                                                        <option value="100">100% Completed</option>
                                                                    </select>
                                                                    <div class="form-text small">This progress carry-forward is recorded in the task history and carried into the destination week.</div>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-bold text-dark">Transfer Reason / Explanation (Optional)</label>
                                                                    <textarea name="transfer_reason" class="form-control" rows="2" placeholder="Explain why this task is being carried forward to another week..."></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                                <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Confirm Transfer</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Modal: Complete Task -->
                                            <div class="modal fade" id="completeModal_<?php echo $t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content shadow border-0">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . $t['id'] . '/complete', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                                            <?php echo Csrf::field(); ?>
                                                            <div class="modal-header bg-success text-white">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-check-circle me-1"></i> Mark Deliverable Complete</h5>
                                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body p-4">
                                                                <p class="small text-secondary mb-2">
                                                                    You are confirming completion for: <strong><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                                </p>
                                                                <?php if (!empty($t['expected_deliverable'])): ?>
                                                                    <div class="alert alert-light border small text-secondary mb-3">
                                                                        <i class="bi bi-box-seam me-1 text-primary"></i> <strong>Deliverable:</strong> <?php echo htmlspecialchars($t['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-semibold">Completion Notes / Artifact Links (Optional)</label>
                                                                    <textarea class="form-control" name="completion_notes" rows="3" placeholder="Summarize completed work, repository links, or test results..."></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                                <button type="submit" class="btn btn-success btn-sm px-4 fw-semibold"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Confirm Completion</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Modal: Edit Task -->
                                            <div class="modal fade" id="editModal_<?php echo $t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content shadow border-0">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . $t['id'] . '/update', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                                            <?php echo Csrf::field(); ?>
                                                            <div class="modal-header bg-primary text-white">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1"></i> Edit Task #<?php echo $t['id']; ?></h5>
                                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body p-4">
                                                                <div class="row g-3">
                                                                    <div class="col-12">
                                                                        <label class="form-label small fw-semibold">Task Title <span class="text-danger">*</span></label>
                                                                        <input type="text" class="form-control" name="title" value="<?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label small fw-semibold">Task Description <span class="text-danger">*</span></label>
                                                                        <textarea class="form-control" name="description" rows="3" required><?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-semibold">Project Week <span class="text-danger">*</span></label>
                                                                        <input type="number" class="form-control" name="week_number" min="1" max="100" value="<?php echo (int)($t['week_number'] ?? 1); ?>" required>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-semibold">Priority <span class="text-danger">*</span></label>
                                                                        <select class="form-select" name="priority" required>
                                                                            <option value="low" <?php echo $t['priority'] === 'low' ? 'selected' : ''; ?>>Low</option>
                                                                            <option value="medium" <?php echo $t['priority'] === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                                                            <option value="high" <?php echo $t['priority'] === 'high' ? 'selected' : ''; ?>>High</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-semibold">Start Date (Optional)</label>
                                                                        <input type="date" class="form-control" name="start_date" value="<?php echo htmlspecialchars($t['start_date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-semibold">Due Date (Optional)</label>
                                                                        <input type="date" class="form-control" name="due_date" value="<?php echo htmlspecialchars($t['due_date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label small fw-semibold">Expected Deliverable (Optional)</label>
                                                                        <input type="text" class="form-control" name="expected_deliverable" value="<?php echo htmlspecialchars($t['expected_deliverable'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label small fw-semibold">Assign Group Member(s) &mdash; Eligible Members Only</label>
                                                                        <?php if (empty($members)): ?>
                                                                            <div class="alert alert-warning small p-2 mb-0">No eligible members found in this group.</div>
                                                                        <?php else: ?>
                                                                            <div class="border rounded p-3 d-flex flex-wrap gap-3 bg-light">
                                                                                <?php foreach ($members as $m): ?>
                                                                                    <?php $isAssigned = in_array((int)$m['student_id'], $t['assignee_ids'] ?? [], true); ?>
                                                                                    <div class="form-check">
                                                                                        <input class="form-check-input" type="checkbox" name="assignee_ids[]" value="<?php echo (int)$m['student_id']; ?>" id="edit_asg_<?php echo $t['id'] . '_' . (int)$m['student_id']; ?>" <?php echo $isAssigned ? 'checked' : ''; ?>>
                                                                                        <label class="form-check-label small" for="edit_asg_<?php echo $t['id'] . '_' . (int)$m['student_id']; ?>">
                                                                                            <strong><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                                                            <?php if (!empty($m['is_leader'])): ?> <span class="badge bg-warning text-dark py-0 px-1 ms-1">Leader</span><?php endif; ?>
                                                                                            <span class="text-muted">(<?php echo htmlspecialchars($m['roll_no'] ?? $m['email']); ?>)</span>
                                                                                        </label>
                                                                                    </div>
                                                                                <?php endforeach; ?>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                    <div class="col-12">
                                                                        <label class="form-label small fw-semibold">Additional Notes (Optional)</label>
                                                                        <textarea class="form-control" name="additional_notes" rows="2"><?php echo htmlspecialchars($t['additional_notes'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                                <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save Changes</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Modal: Reopen Task -->
                                            <div class="modal fade" id="reopenModal_<?php echo $t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content shadow border-0">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . $t['id'] . '/reopen', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                                            <?php echo Csrf::field(); ?>
                                                            <div class="modal-header bg-warning text-dark">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-arrow-counterclockwise me-1"></i> Reopen Task</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body p-4">
                                                                <p class="small text-secondary mb-3">
                                                                    Reopening <strong><?php echo htmlspecialchars($t['title']); ?></strong> resets its status to In Progress. A mandatory reason is required for the audit log:
                                                                </p>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-semibold">Reason for Reopening <span class="text-danger">*</span></label>
                                                                    <textarea class="form-control" name="reason" rows="3" required placeholder="Explain why this task is being reopened..."></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                                <button type="submit" class="btn btn-warning btn-sm px-4 fw-bold"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reopen Task</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Modal: Archive Task -->
                                            <div class="modal fade" id="archiveModal_<?php echo $t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content shadow border-0">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . $t['id'] . '/archive', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                                            <?php echo Csrf::field(); ?>
                                                            <div class="modal-header bg-secondary text-white">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-archive me-1"></i> Archive Task</h5>
                                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body p-4">
                                                                <p class="small text-secondary mb-3">
                                                                    Archiving <strong><?php echo htmlspecialchars($t['title']); ?></strong> removes it from active weekly progress calculations while preserving history.
                                                                </p>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-semibold">Reason for Archiving (Optional)</label>
                                                                    <textarea class="form-control" name="reason" rows="2" placeholder="e.g. Scope revised or superseded by new milestone..."></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                                <button type="submit" class="btn btn-secondary btn-sm px-4 fw-semibold"><i class="bi bi-archive me-1" aria-hidden="true"></i>Archive Task</button>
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

                    <!-- Tab 2: Completion Review Queue -->
                    <div class="tab-pane fade p-3" id="review-queue" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 class="fw-bold text-dark mb-0"><i class="bi bi-patch-check-fill text-primary me-1"></i> Member Completion Submissions</h6>
                                <p class="text-secondary small mb-0">Review completion requests submitted by your team members. Only approved tasks count toward official weekly progress.</p>
                            </div>
                            <span class="badge bg-primary px-3 py-2 fs-6"><?php echo count($pendingCompletions); ?> Pending</span>
                        </div>

                        <?php if (empty($pendingCompletions)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-check2-all fs-1 d-block mb-2 text-success"></i>
                                <h6 class="fw-bold text-dark">No Completion Submissions Awaiting Review</h6>
                                <p class="small text-secondary">When group members mark an assigned task as completed, their submission and optional proof files will appear here for your review.</p>
                            </div>
                        <?php else: ?>
                            <div class="row g-3">
                                <?php foreach ($pendingCompletions as $pt): ?>
                                    <div class="col-12">
                                        <div class="card border border-warning-subtle shadow-sm rounded-3">
                                            <div class="card-body p-4">
                                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                                                    <div>
                                                        <div class="d-flex align-items-center gap-2 mb-1">
                                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold">
                                                                Week <?php echo (int)($pt['week_number'] ?? 1); ?>
                                                            </span>
                                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                                <i class="bi bi-hourglass-split me-1"></i> Awaiting Your Approval
                                                            </span>
                                                        </div>
                                                        <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($pt['title']); ?></h5>
                                                        <p class="text-secondary small mb-2"><?php echo htmlspecialchars($pt['description']); ?></p>

                                                        <div class="small text-muted mb-2">
                                                            <strong>Submitted by:</strong> <?php echo htmlspecialchars($pt['submitter_name'] ?? 'Team Member'); ?> &bull;
                                                            <strong>Submitted on:</strong> <?php echo !empty($pt['completion_submitted_at']) ? htmlspecialchars(date('M d, Y H:i', strtotime($pt['completion_submitted_at']))) : 'Recently'; ?>
                                                        </div>

                                                        <?php if (!empty($pt['completion_notes'])): ?>
                                                            <div class="alert alert-light border small text-dark p-2 mb-2 rounded">
                                                                <strong>Member Note / Message:</strong> <?php echo nl2br(htmlspecialchars($pt['completion_notes'])); ?>
                                                            </div>
                                                        <?php endif; ?>

                                                        <?php if (!empty($pt['completion_proof_file'])): ?>
                                                            <div class="mt-2">
                                                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/evidence/' . (int)$pt['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary fw-semibold" target="_blank">
                                                                    <i class="bi bi-file-earmark-arrow-down me-1"></i> Download Proof Evidence (<?php echo htmlspecialchars($pt['completion_proof_file']); ?>)
                                                                </a>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>

                                                    <div class="d-flex flex-row flex-md-column gap-2 text-nowrap align-self-start">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . (int)$pt['id'] . '/review-completion', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                                            <?php echo Csrf::field(); ?>
                                                            <input type="hidden" name="decision" value="approved">
                                                            <button type="submit" class="btn btn-success btn-sm px-3 fw-bold w-100" onclick="return confirm('Approve completion of &quot;<?php echo htmlspecialchars(addslashes($pt['title'])); ?>&quot;? This will count toward group progress.');">
                                                                <i class="bi bi-check-lg me-1"></i> Approve
                                                            </button>
                                                        </form>
                                                        <button type="button" class="btn btn-outline-danger btn-sm px-3 fw-semibold w-100" data-bs-toggle="modal" data-bs-target="#rejectModal_<?php echo $pt['id']; ?>">
                                                            <i class="bi bi-x-lg me-1"></i> Request Revision
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Modal: Reject / Request Revision -->
                                        <div class="modal fade" id="rejectModal_<?php echo $pt['id']; ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog">
                                                <div class="modal-content shadow border-0">
                                                    <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks/' . (int)$pt['id'] . '/review-completion', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                                        <?php echo Csrf::field(); ?>
                                                        <input type="hidden" name="decision" value="rejected">
                                                        <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-octagon-fill me-2"></i> Request Revision for Completion</h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body p-4">
                                                            <p class="small text-secondary mb-3">
                                                                Provide clear instructions and feedback for <strong><?php echo htmlspecialchars($pt['title']); ?></strong> so the member can revise their deliverable and resubmit:
                                                            </p>
                                                            <div class="mb-3">
                                                                <label class="form-label small fw-bold text-dark">Mandatory Leader Feedback <span class="text-danger">*</span></label>
                                                                <textarea name="feedback" class="form-control" rows="4" required placeholder="Explain what is missing, incomplete, or requires revision..."></textarea>
                                                                <div class="form-text small">This feedback is sent to the assignee so they can make revisions and submit again.</div>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer bg-light">
                                                            <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                                            <button type="submit" class="btn btn-danger btn-sm px-4 fw-bold"><i class="bi bi-reply me-1" aria-hidden="true"></i>Send Feedback &amp; Return Task</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tab 3: Archived Tasks -->
                    <div class="tab-pane fade p-3" id="archived-tasks" role="tabpanel">
                        <?php 
                        $archivedTasks = array_values(array_filter($tasks, fn($t) => !empty($t['is_archived'])));
                        ?>
                        <?php if (empty($archivedTasks)): ?>
                            <div class="text-center py-4 text-muted small">No archived tasks found.</div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                <span class="small text-secondary">Showing <?php echo count($archivedTasks); ?> archived task(s)</span>
                                <?php echo gt_table_columns_btn('student_leader_archived_tasks'); ?>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" data-gt-table="student_leader_archived_tasks">
                                    <thead class="table-light text-secondary small text-uppercase">
                                        <tr>
                                            <th data-gt-col="task">Task</th>
                                            <th data-gt-col="week">Week</th>
                                            <th data-gt-col="priority">Priority</th>
                                            <th data-gt-col="archive_reason">Archive Reason</th>
                                            <th data-gt-col="archived_by">Archived By</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($archivedTasks as $at): ?>
                                            <tr>
                                                <td data-gt-col="task">
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($at['title']); ?></div>
                                                    <div class="text-muted small"><?php echo htmlspecialchars($at['description']); ?></div>
                                                </td>
                                                <td data-gt-col="week">Week <?php echo (int)($at['week_number'] ?? 1); ?></td>
                                                <td data-gt-col="priority"><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($at['priority']); ?></span></td>
                                                <td class="small text-secondary" data-gt-col="archive_reason"><?php echo htmlspecialchars($at['archive_reason'] ?? 'None recorded'); ?></td>
                                                <td class="small text-muted" data-gt-col="archived_by"><?php echo htmlspecialchars($at['archiver_name'] ?? ($isSolo ? 'Project Student' : 'Group Leader')); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tab 4: Activity Audit Log -->
                    <div class="tab-pane fade p-3" id="activity-log" role="tabpanel">
                        <?php if (empty($history)): ?>
                            <div class="text-center py-4 text-muted small">No task activity recorded yet.</div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($history as $h): ?>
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
                                                    <div class="small text-muted mt-1 fst-italic">Note/Reason: "<?php echo htmlspecialchars($h['reason'], ENT_QUOTES, 'UTF-8'); ?>"</div>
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

<!-- Modal: Timeline & Reporting Schedule Configuration -->
<?php if ($isProposalApproved): ?>
    <div class="modal fade" id="timelineConfigModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content shadow border-0">
                <form action="<?php echo htmlspecialchars($baseUrl . '/student/timeline/configure', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                    <?php echo Csrf::field(); ?>
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold"><i class="bi bi-calendar-range me-2"></i> Configure FYP Timeline &amp; Schedule</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Total Project Duration (Weeks) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="duration_weeks" min="1" max="100" value="<?php echo (int)$durationWeeks; ?>" required>
                            <div class="form-text small">Enter the total duration required by your FYP project (not limited to 24 weeks).</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Project Start Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" name="start_date" value="<?php echo htmlspecialchars($project['start_date'] ?? $calendar['start_date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Member Reporting Schedule <span class="text-danger">*</span></label>
                            <select class="form-select" name="reporting_frequency" id="timelineReportingFrequency" onchange="toggleCustomInterval(this.value)" required>
                                <option value="weekly" <?php echo (($calendar['reporting_frequency'] ?? 'weekly') === 'weekly') ? 'selected' : ''; ?>>Weekly (Every 7 days)</option>
                                <option value="daily" <?php echo (($calendar['reporting_frequency'] ?? '') === 'daily') ? 'selected' : ''; ?>>Daily (Every 24 hours)</option>
                                <option value="2_days" <?php echo (($calendar['reporting_frequency'] ?? '') === '2_days') ? 'selected' : ''; ?>>Every 2 Days</option>
                                <option value="3_days" <?php echo (($calendar['reporting_frequency'] ?? '') === '3_days') ? 'selected' : ''; ?>>Every 3 Days</option>
                                <option value="custom" <?php echo (($calendar['reporting_frequency'] ?? '') === 'custom') ? 'selected' : ''; ?>>Custom Interval</option>
                            </select>
                            <div class="form-text small">Determines how frequently group members are expected to report weekly progress.</div>
                        </div>
                        <div class="mb-3 <?php echo (($calendar['reporting_frequency'] ?? '') === 'custom') ? '' : 'd-none'; ?>" id="customIntervalDiv">
                            <label class="form-label small fw-bold text-dark">Custom Interval (Days) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" name="reporting_interval_days" min="1" max="60" value="<?php echo (int)($calendar['reporting_interval_days'] ?? 7); ?>">
                            <div class="form-text small">Number of calendar days between submission deadlines.</div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Save Timeline &amp; Schedule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Modal: Add New Task -->
<?php if ($isProposalApproved): ?>
    <?php
    $oldTaskAssignees = old('assignee_ids', []);
    if (!is_array($oldTaskAssignees)) {
        $oldTaskAssignees = [$oldTaskAssignees];
    }
    $oldTaskAssignees = array_map('intval', $oldTaskAssignees);
    $oldPriority = old('priority', 'medium');
    $initialWeekVal = ($selectedWeekStr !== 'all' && is_numeric($selectedWeekStr)) ? (int)$selectedWeekStr : (int)($calendar['current_week'] ?? 1);
    ?>
    <div class="modal fade" id="addTaskModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content shadow border-0">
                <form action="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                    <?php echo Csrf::field(); ?>
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Add New Project Task</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Task Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="title" value="<?php echo htmlspecialchars(old('title', ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. Implement User Authentication / Hardware Interface / Design Schema" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Task Description <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="description" rows="3" placeholder="Provide detailed instructions and scope for this task..." required><?php echo htmlspecialchars(old('description', ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Project Week <span class="text-danger">*</span></label>
                                <input type="number" id="taskWeekNumberInput" class="form-control" name="week_number" min="1" max="100" value="<?php echo (int)old('week_number', $initialWeekVal); ?>" placeholder="Enter week number (e.g. 1, 2, 3...)" required>
                                <div class="form-text small">Multiple tasks can be planned and tracked in each week.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Priority <span class="text-danger">*</span></label>
                                <select class="form-select" name="priority" required>
                                    <option value="low" <?php echo ($oldPriority === 'low') ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo ($oldPriority === 'medium') ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo ($oldPriority === 'high') ? 'selected' : ''; ?>>High</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Start Date (Optional)</label>
                                <input type="date" class="form-control" name="start_date" value="<?php echo htmlspecialchars(old('start_date', ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Due Date (Optional)</label>
                                <input type="date" class="form-control" name="due_date" value="<?php echo htmlspecialchars(old('due_date', ''), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Expected Deliverable (Optional)</label>
                                <input type="text" class="form-control" name="expected_deliverable" value="<?php echo htmlspecialchars(old('expected_deliverable', ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. Working API endpoints, Circuit test results, UI prototypes">
                            </div>
                            <div class="col-12">
                                <?php if ($isSolo): ?>
                                    <label class="form-label small fw-semibold">Task Assignee</label>
                                    <div class="p-2 bg-light border rounded small d-flex align-items-center gap-2">
                                        <span class="badge bg-primary text-white">Solo</span>
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($user['name'] ?? 'Self', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="text-muted">(Auto-assigned to project owner)</span>
                                    </div>
                                    <input type="hidden" name="assignee_id" value="<?php echo (int)$user['id']; ?>">
                                    <input type="hidden" name="assignee_ids[]" value="<?php echo (int)$user['id']; ?>">
                                <?php else: ?>
                                    <label class="form-label small fw-semibold">Assign To Group Member &mdash; Eligible Members Only</label>
                                    <?php if (empty($members)): ?>
                                        <div class="alert alert-warning small p-2 mb-0">No eligible members found in this group.</div>
                                    <?php else: ?>
                                        <select class="form-select mb-2" name="assignee_id">
                                            <option value="">-- Select Member from Group --</option>
                                            <?php foreach ($members as $m): ?>
                                                <option value="<?php echo (int)$m['student_id']; ?>">
                                                    <?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($m['roll_no'] ?? $m['email'], ENT_QUOTES, 'UTF-8'); ?>)<?php if (!empty($m['is_leader'])): ?> &mdash; Leader<?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="form-text small mb-2">Or select multiple members if this is a collaborative task:</div>
                                        <div class="border rounded p-2 d-flex flex-wrap gap-3 bg-light">
                                            <?php foreach ($members as $m): ?>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="assignee_ids[]" value="<?php echo (int)$m['student_id']; ?>" id="asg_modal_<?php echo (int)$m['student_id']; ?>" <?php echo in_array((int)$m['student_id'], $oldTaskAssignees, true) ? 'checked' : ''; ?>>
                                                    <label class="form-check-label small" for="asg_modal_<?php echo (int)$m['student_id']; ?>">
                                                        <strong><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                        <?php if (!empty($m['is_leader'])): ?> <span class="badge bg-warning text-dark py-0 px-1 ms-1">Leader</span><?php endif; ?>
                                                        <span class="text-muted">(<?php echo htmlspecialchars($m['roll_no'] ?? $m['email']); ?>)</span>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Additional Notes (Optional)</label>
                                <textarea class="form-control" name="additional_notes" rows="2" placeholder="Any special instructions, references or requirements..."><?php echo htmlspecialchars(old('additional_notes', ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Create Task</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
function toggleCustomInterval(val) {
    var div = document.getElementById('customIntervalDiv');
    if (div) {
        if (val === 'custom') {
            div.classList.remove('d-none');
        } else {
            div.classList.add('d-none');
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var statusSelect = document.getElementById('filterStatusSelect');
    var assigneeSelect = document.getElementById('filterAssigneeSelect');
    var searchInput = document.getElementById('filterSearchInput');
    var taskRows = document.querySelectorAll('.gt-task-row');
    var noMatchingBanner = document.getElementById('noMatchingTasksBanner');
    var tableEl = document.getElementById('leaderActiveTasksTable');
    var resetBtn = document.getElementById('resetFiltersBtn');

    function applyFilters() {
        var selectedStatus = statusSelect ? statusSelect.value : 'all';
        var selectedAssignee = assigneeSelect ? assigneeSelect.value : 'all';
        var searchTerm = searchInput ? searchInput.value.trim().toLowerCase() : '';

        var visibleCount = 0;

        taskRows.forEach(function(row) {
            var rowStatus = row.getAttribute('data-task-status');
            var rowAssignees = (row.getAttribute('data-task-assignees') || '').split(',');
            var rowTitle = row.getAttribute('data-task-title') || '';

            var matchStatus = (selectedStatus === 'all' || selectedStatus === rowStatus);
            var matchAssignee = (selectedAssignee === 'all' || rowAssignees.indexOf(selectedAssignee) !== -1);
            var matchSearch = (!searchTerm || rowTitle.indexOf(searchTerm) !== -1);

            if (matchStatus && matchAssignee && matchSearch) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (tableEl && noMatchingBanner) {
            if (visibleCount === 0 && taskRows.length > 0) {
                tableEl.classList.add('d-none');
                noMatchingBanner.classList.remove('d-none');
            } else {
                tableEl.classList.remove('d-none');
                noMatchingBanner.classList.add('d-none');
            }
        }
    }

    if (statusSelect) statusSelect.addEventListener('change', applyFilters);
    if (assigneeSelect) assigneeSelect.addEventListener('change', applyFilters);
    if (searchInput) searchInput.addEventListener('input', applyFilters);

    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (statusSelect) statusSelect.value = 'all';
            if (assigneeSelect) assigneeSelect.value = 'all';
            if (searchInput) searchInput.value = '';
            applyFilters();
        });
    }
});
</script>