<?php
use App\Core\Config;
use App\Core\Csrf;
use App\Services\PlanningService;
use App\Services\BroadcastService;

$baseUrl = rtrim(Config::get('app.url'), '/');

$group = $proposalData['group'] ?? null;
$isLeader = $proposalData['is_leader'] ?? false;
$isSolo = $proposalData['is_solo'] ?? false;
$canManage = ($isLeader || $isSolo);
$members = $proposalData['members'] ?? [];
$proposal = $proposalData['proposal'] ?? null;
$currentVersion = $proposalData['current_version'] ?? null;
$latestReview = $proposalData['latest_review'] ?? null;
$history = $proposalData['history'] ?? [];
$proposalStatus = $proposal['status'] ?? 'not_submitted';
$pendingChangeRequest = $proposalData['pending_change_request'] ?? null;
$draftVersion = $proposalData['draft_version'] ?? null;
$coSupervisors = $proposalData['co_supervisors'] ?? [];
$dashUnreadBroadcasts = 0;
try {
    $dashUnreadBroadcasts = BroadcastService::getStudentUnreadBroadcastsCount((int)($user['id'] ?? 0));
} catch (\Throwable $e) {}
$dashUpcomingMeetings = [];
try {
    if (class_exists(\App\Services\MeetingService::class)) {
        $dashUpcomingMeetings = \App\Services\MeetingService::getStudentUpcomingMeetings((int)($user['id'] ?? 0), 3);
    }
} catch (\Throwable $e) {}
$pageMode = $pageMode ?? 'full';
?>
<?php if ($pageMode === 'proposal' || $pageMode === 'group'): ?>
<style>
/* Dedicated single-section page mode (hides dashboard overview cards cleanly) */
.gt-dash-toolbar,
.gt-welcome-panel,
#student-welcome-panel,
.gt-dash-grid[data-gt-dashboard="student_dashboard"] > .gt-dash-widget:not([data-gt-widget="<?php echo $pageMode === 'proposal' ? 'stu_proposal_workspace' : 'stu_group_project_card'; ?>"]) {
    display: none !important;
}
.gt-dash-grid[data-gt-dashboard="student_dashboard"] {
    display: block !important;
}
.gt-dash-grid[data-gt-dashboard="student_dashboard"] > .gt-dash-widget[data-gt-widget="<?php echo $pageMode === 'proposal' ? 'stu_proposal_workspace' : 'stu_group_project_card'; ?>"] {
    display: block !important;
    width: 100% !important;
}
.gt-dash-edit-toolbar,
[data-gt-customize-btn="student_dashboard"],
.gt-dash-widget-chrome {
    display: none !important;
}
</style>
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-3 gap-2">
    <div>
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/student/dashboard'); ?>
        </div>
        <h2 class="fw-bold text-dark mb-0" style="font-size: 1.55rem; letter-spacing: -0.02em;">
            <?php echo $pageMode === 'proposal' ? 'My Proposal' : ($isSolo ? 'Solo Details' : 'My Group'); ?>
        </h2>
        <p class="text-secondary small mb-0">
            <?php echo $pageMode === 'proposal' ? 'Draft, upload, submit, and track supervisor reviews for your FYP proposal.' : ($isSolo ? 'View your academic class, project, and supervisor details.' : 'View your academic class, group members, supervisor details, and requests.'); ?>
        </p>
    </div>
</div>
<?php endif; ?>

<?php
$groupTaskProgress = $groupTaskProgress ?? [
    'total_tasks' => 0,
    'completed_tasks' => 0,
    'in_progress_tasks' => 0,
    'pending_tasks' => 0,
    'completion_percentage' => 0,
    'has_tasks' => false,
    'status_label' => 'No Tasks Added Yet',
];
$reportingCalendar = $reportingCalendar ?? null;
$pendingReportsCount = (int)($pendingReportsCount ?? 0);
$myReportsSummary = $myReportsSummary ?? ['total_submitted' => 0, 'latest_week' => null];
$unreadCounts = $unreadCounts ?? ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];

$kpis = $dashData['kpis'] ?? [
    'total_assigned_tasks' => 0, 'pending_tasks' => 0, 'in_progress_tasks' => 0,
    'submitted_tasks' => 0, 'approved_tasks' => 0, 'overdue_tasks' => 0,
    'ontime_submissions' => 0, 'personal_completion_percent' => 0
];
$prof = $dashData['profile'] ?? [];
$upcomingDeadlines = $dashData['upcoming_deadlines'] ?? [];
$recentFeedback = $dashData['recent_feedback'] ?? [];
$weeklyProgress = $dashData['weekly_progress'] ?? [];

$currentWeek = (int)($reportingCalendar['current_week'] ?? ($prof['current_week'] ?? 1));
$durationWeeks = (int)($reportingCalendar['duration_weeks'] ?? ($prof['duration_weeks'] ?? 8));
$projectTitle = $currentVersion['title'] ?? ($prof['approved_project_title'] ?? 'Title Pending Approval');
?>

<?php
$groupId = (int)($group['group_id'] ?? ($group['id'] ?? ($prof['group_id'] ?? 0)));
$projectStage = [
    'level' => 1,
    'stage' => 'proposal_pending',
    'is_proposal_approved' => ($proposalStatus === 'approved'),
    'has_configured_timeline' => false,
    'duration_weeks' => 0,
    'status_label' => 'Proposal Submission',
    'lock_message' => 'Complete your proposal to unlock timeline setup and task deliverables.'
];
if ($groupId > 0) {
    try {
        $projectStage = \App\Services\GroupTaskService::getProjectStage($groupId);
    } catch (\Throwable $e) {}
} elseif ($isSolo && !empty($proposalData['solo_project'])) {
    $soloProjectRow = $proposalData['solo_project'];
    $soloDuration = (int)($soloProjectRow['duration_weeks'] ?? 0);
    $soloHasTimeline = ($soloDuration > 0 && !empty($soloProjectRow['start_date']));
    if ($proposalStatus === 'approved') {
        $projectStage = $soloHasTimeline ? [
            'level' => 3,
            'stage' => 'active_tasks',
            'is_proposal_approved' => true,
            'has_configured_timeline' => true,
            'duration_weeks' => $soloDuration,
            'status_label' => 'Task Management Active',
            'lock_message' => ''
        ] : [
            'level' => 2,
            'stage' => 'timeline_required',
            'is_proposal_approved' => true,
            'has_configured_timeline' => false,
            'duration_weeks' => 0,
            'status_label' => 'Awaiting Project Timeline Setup',
            'lock_message' => 'Proposal is approved. Configure project timeline to unlock weekly tasks.'
        ];
    }
}

$isProposalApproved = ($proposalStatus === 'approved');
$hasTimelineConfigured = !empty($projectStage['has_configured_timeline']);
$actualDurationWeeks = (int)($projectStage['duration_weeks'] ?? $durationWeeks);
$notifications = $notifications ?? ($dashData['notifications'] ?? []);
$hasGroupBool = !empty($group);
$hasFinalThesisBool = ($isProposalApproved && !empty($group['id']));

$stuDashCtx = [
    'is_leader' => !empty($isLeader),
    'is_solo' => !empty($isSolo),
    'has_group' => $hasGroupBool,
    'is_proposal_approved' => $isProposalApproved,
    'has_final_thesis' => $hasFinalThesisBool,
];

$stuJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
$stuWeeklyRows = is_array($weeklyProgress ?? null) ? $weeklyProgress : [];
$stuWeeklyLabels = array_values(array_map(static fn($w) => 'Week ' . (string)($w['week_number'] ?? ''), $stuWeeklyRows));
$stuWeeklyPcts = array_values(array_map(static function ($w) {
    $assigned = (int)($w['assigned_count'] ?? 0);
    $approved = (int)($w['approved_count'] ?? 0);
    return $assigned > 0 ? round(($approved / $assigned) * 100, 1) : 0;
}, $stuWeeklyRows));

$stuSpecWeeklyProgress = [
    'canvasId' => 'stuChartWeeklyProgress',
    'widgetId' => 'stu_chart_weekly_progress',
    'defaultType' => 'line',
    'height' => 240,
    'labels' => $stuWeeklyLabels,
    'datasets' => [[
        'label' => 'Weekly Completion %',
        'data' => $stuWeeklyPcts,
        'borderColor' => '#2563eb',
        'backgroundColor' => 'rgba(37, 99, 235, 0.14)',
        'tension' => 0.25,
        'fill' => true,
    ]],
    'options' => ['maxY' => 100, 'unit' => '%', 'emptyMessage' => 'No weekly deliverable progress recorded for your account yet.'],
];

if ($canManage && ((int)($groupTaskProgress['total_tasks'] ?? 0)) > 0) {
    $stuSpecTaskBreakdown = [
        'canvasId' => 'stuChartTaskBreakdown',
        'widgetId' => 'stu_chart_task_breakdown',
        'defaultType' => 'doughnut',
        'height' => 240,
        'labels' => ['Completed', 'In Progress', 'Pending'],
        'datasets' => [[
            'label' => 'Project Tasks',
            'data' => [
                (int)($groupTaskProgress['completed_tasks'] ?? 0),
                (int)($groupTaskProgress['in_progress_tasks'] ?? 0),
                (int)($groupTaskProgress['pending_tasks'] ?? 0),
            ],
            'backgroundColor' => ['#10b981', '#3b82f6', '#f59e0b'],
        ]],
        'options' => ['cutout' => '55%', 'emptyMessage' => 'No project tasks configured on your task board yet.'],
    ];
} else {
    $stuSpecTaskBreakdown = [
        'canvasId' => 'stuChartTaskBreakdown',
        'widgetId' => 'stu_chart_task_breakdown',
        'defaultType' => 'doughnut',
        'height' => 240,
        'labels' => ['Approved', 'Submitted', 'In Progress', 'Pending', 'Overdue'],
        'datasets' => [[
            'label' => 'My Deliverables',
            'data' => [
                (int)($kpis['approved_tasks'] ?? 0),
                (int)($kpis['submitted_tasks'] ?? 0),
                (int)($kpis['in_progress_tasks'] ?? 0),
                (int)($kpis['pending_tasks'] ?? 0),
                (int)($kpis['overdue_tasks'] ?? 0),
            ],
            'backgroundColor' => ['#10b981', '#8b5cf6', '#3b82f6', '#f59e0b', '#ef4444'],
        ]],
        'options' => ['cutout' => '55%', 'emptyMessage' => 'No deliverables assigned to you yet.'],
    ];
}

$welcomeAcademicTerm = trim((string)($group['class_name'] ?? ($proposalData['class_name'] ?? ($prof['class_name'] ?? ''))));
if ($welcomeAcademicTerm === '') {
    $welcomeAcademicTerm = 'Active Term';
}
$welcomeProgram = trim((string)($group['academic_program'] ?? ($proposalData['academic_program'] ?? ($prof['academic_program'] ?? ''))));
if ($welcomeProgram === '') {
    $welcomeProgram = 'Not Available';
}
?>

<?php if ($pageMode === 'full'): ?>
<!-- Mobile In-Content Page Title & Dashboard Customize Trigger -->
<div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
    <h1 class="h4 fw-bold text-dark mb-0 d-md-none">Dashboard Overview</h1>
    <div class="d-none d-md-flex align-items-center gap-2 text-secondary small fw-semibold">
        <i class="bi bi-grid-1x2 text-primary" aria-hidden="true"></i>
        <span>Student Workspace</span>
    </div>
    <div class="d-flex align-items-center gap-2 ms-auto">
        <?php /* Customize Dashboard button removed */ ?>
    </div>
</div>

<!-- 7. Student Welcome Panel -->
<div class="gt-welcome-panel mb-4" id="student-welcome-panel">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div class="d-flex align-items-center gap-0 gap-md-3">
            <div class="gt-welcome-avatar d-none d-md-inline-flex">
                <?php echo htmlspecialchars(substr($user['name'] ?? 'S', 0, 1), ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <div class="w-100">
                <div class="d-flex align-items-center gap-2 mb-2 mb-md-1 flex-wrap">
                    <span class="badge gt-welcome-badge">Student Portal</span>
                    <?php if ($isSolo): ?>
                        <span class="badge gt-welcome-badge"><i class="bi bi-person-fill me-1"></i>Solo Member</span>
                    <?php elseif ($isLeader): ?>
                        <span class="badge gt-welcome-badge"><i class="bi bi-star-fill me-1"></i>Group Leader</span>
                    <?php elseif (!empty($group)): ?>
                        <span class="badge gt-welcome-badge">Group Member</span>
                    <?php else: ?>
                        <span class="badge gt-welcome-badge">Ungrouped</span>
                    <?php endif; ?>
                </div>
                <h2 class="fw-bold text-dark mb-1 gt-welcome-heading">
                    Hello, <?php echo htmlspecialchars($user['name'] ?? 'Student', ENT_QUOTES, 'UTF-8'); ?>!
                </h2>
                <p class="text-secondary small mb-0">
                    Here's an overview of your FYP project and academic progress.
                </p>
            </div>
        </div>

        <!-- Right Side: Term, (Program on Mobile 2x2), Stage, and Proposal Status Chips -->
        <div class="d-flex flex-wrap gap-2 align-items-center gt-student-meta-grid">
            <div class="gt-meta-chip">
                <span class="gt-meta-chip-label">Academic Term</span>
                <span class="gt-meta-chip-val text-truncate" title="<?php echo htmlspecialchars($welcomeAcademicTerm, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($welcomeAcademicTerm, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
            <div class="gt-meta-chip d-md-none">
                <span class="gt-meta-chip-label">Program</span>
                <span class="gt-meta-chip-val" title="<?php echo htmlspecialchars($welcomeProgram, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($welcomeProgram, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
            <div class="gt-meta-chip">
                <span class="gt-meta-chip-label">Project Stage</span>
                <span class="gt-meta-chip-val text-primary">
                    Level <?php echo (int)($projectStage['level'] ?? 1); ?>: <?php echo match((int)($projectStage['level'] ?? 1)) {
                        2 => 'Timeline Setup',
                        3 => 'Task Management',
                        default => 'Proposal'
                    }; ?>
                </span>
            </div>
            <div class="gt-meta-chip">
                <span class="gt-meta-chip-label">Proposal Status</span>
                <span class="gt-meta-chip-val">
                    <?php echo match($proposalStatus) {
                        'approved' => '<span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Approved</span>',
                        'pending_review' => '<span class="text-warning"><i class="bi bi-clock-history me-1"></i>Under Review</span>',
                        'rejected' => '<span class="text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisions</span>',
                        'draft' => '<span class="text-secondary">Draft Saved</span>',
                        default => '<span class="text-muted">Not Submitted</span>'
                    }; ?>
                </span>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
<?php echo gt_dashboard_edit_toolbar('student_dashboard', 'Student Dashboard'); ?>

<div class="gt-dash-grid mb-4" data-gt-dashboard="student_dashboard" id="gtDashGrid">

<!-- 8. Student Information Summary Cards -->
<!-- Card 1: Department & Cohort -->
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_card_dept">
    <div class="gt-dash-widget-body">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Department &amp; Cohort</span>
                <span class="gt-stat-icon">
                    <i class="bi bi-mortarboard-fill"></i>
                </span>
            </div>
            <div>
                <div class="gt-stat-value" title="<?php echo htmlspecialchars($student['department_name'] ?? ($group['department_name'] ?? 'Department of Information Technology'), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($student['department_name'] ?? ($group['department_name'] ?? 'Information Technology'), ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
            <div class="gt-stat-meta d-flex align-items-center gap-1">
                <i class="bi bi-calendar3 text-muted"></i>
                <span>Cohort: <strong><?php echo htmlspecialchars($student['cohort_label'] ?? ($group['cohort_label'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></strong></span>
            </div>
        </div>
    </div>
</section>

<!-- Card 2: Active Class & Term -->
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_card_class">
    <div class="gt-dash-widget-body">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Active Class &amp; Term</span>
                <span class="gt-stat-icon">
                    <i class="bi bi-collection-fill"></i>
                </span>
            </div>
            <div>
                <div class="gt-stat-value" title="<?php echo htmlspecialchars($group['class_name'] ?? ($prof['class_name'] ?? 'Not Enrolled'), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($group['class_name'] ?? ($prof['class_name'] ?? 'Not Enrolled'), ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
            <div class="gt-stat-meta d-flex align-items-center gap-1">
                <i class="bi bi-tag text-muted"></i>
                <span>Code: <strong><?php echo htmlspecialchars(($group['class_code'] ?? ($prof['class_code'] ?? '—')) . (!empty($group['section']) ? ' (' . ucfirst($group['section']) . ')' : ''), ENT_QUOTES, 'UTF-8'); ?></strong></span>
            </div>
        </div>
    </div>
</section>

<!-- Card 3: FYP Group & Supervisor -->
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_card_group">
    <div class="gt-dash-widget-body">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label"><?php echo $isSolo ? 'Solo Project' : 'FYP Group'; ?></span>
                <span class="gt-stat-icon">
                    <i class="bi bi-people-fill"></i>
                </span>
            </div>
            <div>
                <div class="gt-stat-value" title="<?php echo htmlspecialchars($isSolo ? ($proposalData['solo_project']['title'] ?? 'Solo FYP Project') : ($group['group_name'] ?? ($group['group_code'] ?? 'No Group')), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php if ($isSolo): ?>
                        Solo Member
                    <?php else: ?>
                        <?php echo htmlspecialchars($group['group_code'] ?? ($prof['group_code'] ?? 'No Group'), ENT_QUOTES, 'UTF-8'); ?>
                        <?php if (!empty($group['group_name'])): ?>
                            <span class="fw-normal text-secondary small"> · <?php echo htmlspecialchars($group['group_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="gt-stat-meta d-flex flex-column gap-1">
                <div class="text-truncate">
                    Supervisor: <strong class="text-dark"><?php echo htmlspecialchars($group['supervisor_name'] ?? ($prof['supervisor_name'] ?? 'Not Assigned'), ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <?php 
                $headerCoSups = $coSupervisors ?: ($prof['co_supervisors'] ?? []);
                if (!empty($headerCoSups)): ?>
                    <div class="small text-muted text-truncate" style="font-size: 0.74rem;">
                        Co-Sup: <?php echo htmlspecialchars($headerCoSups[0]['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Card 4: Project Status -->
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_card_status">
    <div class="gt-dash-widget-body">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Project Status</span>
                <span class="gt-stat-icon">
                    <i class="bi bi-shield-check"></i>
                </span>
            </div>
            <div>
                <div class="gt-stat-value d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge <?php echo match($proposalStatus) {
                        'approved' => 'bg-success text-white',
                        'pending_review' => 'bg-warning text-dark',
                        'rejected' => 'bg-danger text-white',
                        default => 'bg-secondary text-white'
                    }; ?> px-2 py-1" style="font-size: 0.8rem;">
                        Level <?php echo (int)($projectStage['level'] ?? 1); ?>: <?php echo match((int)($projectStage['level'] ?? 1)) {
                            2 => 'Timeline',
                            3 => 'Active',
                            default => 'Proposal'
                        }; ?>
                    </span>
                    <span class="small fw-semibold text-secondary">
                        <?php echo match($proposalStatus) {
                            'approved' => 'Approved',
                            'pending_review' => 'Under Review',
                            'rejected' => 'Revisions',
                            default => 'Pending'
                        }; ?>
                    </span>
                </div>
            </div>
            <div class="gt-stat-meta d-flex align-items-center gap-1">
                <i class="bi bi-clock-history text-muted"></i>
                <span class="fw-semibold text-dark">
                    <?php if ($hasTimelineConfigured && (int)($projectStage['level'] ?? 1) === 3): ?>
                        Week <?php echo $currentWeek; ?> of <?php echo $actualDurationWeeks; ?>
                    <?php elseif ($proposalStatus === 'approved'): ?>
                        Timeline Not Configured
                    <?php else: ?>
                        Awaiting Proposal Approval
                    <?php endif; ?>
                </span>
            </div>
        </div>
    </div>
</section>

<!-- 9 & 10. Project Workflow — Level-Based Progression & Progress Summary -->
<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_workflow_tracker">
    <div class="gt-dash-widget-body">
<div class="gt-workflow-card mb-0" id="project-workflow-section">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0">Project Workflow</h5>
            <span class="small text-secondary">Complete each stage to unlock the next.</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <div class="small text-muted">
                Duration: <strong class="text-dark"><?php echo $hasTimelineConfigured ? ($actualDurationWeeks . ' Weeks') : 'Not Configured'; ?></strong>
            </div>
            <div class="small text-muted">
                Current Week: <strong class="text-dark"><?php echo $hasTimelineConfigured ? ('Week ' . $currentWeek) : 'N/A'; ?></strong>
            </div>
        </div>
    </div>

    <!-- 3 Connected Stage Cards -->
    <div class="row g-3 mb-3">
        <!-- Stage 1: Proposal -->
        <div class="col-12 col-md-4">
            <?php 
            $stage1Completed = ($proposalStatus === 'approved');
            $stage1Active = ($proposalStatus !== 'approved');
            ?>
            <div class="gt-workflow-step <?php echo $stage1Completed ? 'step-completed' : ($stage1Active ? 'step-active' : 'step-locked'); ?>">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="gt-workflow-num">
                            <?php if ($stage1Completed): ?>
                                <i class="bi bi-check-lg"></i>
                            <?php else: ?>
                                1
                            <?php endif; ?>
                        </span>
                        <span class="gt-workflow-status-badge <?php echo match($proposalStatus) {
                            'approved' => 'bg-success-subtle text-success border border-success-subtle',
                            'pending_review' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                            'rejected' => 'bg-danger-subtle text-danger border border-danger-subtle',
                            default => 'bg-secondary-subtle text-secondary'
                        }; ?>">
                            <?php echo match($proposalStatus) {
                                'approved' => '<i class="bi bi-check-circle-fill"></i> Approved',
                                'pending_review' => '<i class="bi bi-clock-history"></i> Under Review',
                                'rejected' => '<i class="bi bi-exclamation-triangle-fill"></i> Revisions',
                                'draft' => 'Draft Saved',
                                default => 'Not Submitted'
                            }; ?>
                        </span>
                    </div>
                    <div class="gt-workflow-title">1 — Proposal Submission</div>
                    <div class="gt-workflow-desc">
                        Submit official FYP proposal for formal supervisor evaluation and academic clearance.
                    </div>
                </div>
                <div>
                    <a href="#proposal-workspace" class="small fw-bold text-decoration-none <?php echo $stage1Completed ? 'text-success' : 'text-primary'; ?>">
                        <?php echo $stage1Completed ? 'View Approved Proposal &rarr;' : 'Go to Proposal Workspace &rarr;'; ?>
                    </a>
                </div>
            </div>
        </div>

        <!-- Stage 2: Timeline Setup -->
        <div class="col-12 col-md-4">
            <?php 
            $stage2Completed = $hasTimelineConfigured;
            $stage2Active = ($proposalStatus === 'approved' && !$hasTimelineConfigured);
            $stage2Locked = ($proposalStatus !== 'approved');
            ?>
            <div class="gt-workflow-step <?php echo $stage2Completed ? 'step-completed' : ($stage2Active ? 'step-active' : 'step-locked'); ?>">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="gt-workflow-num">
                            <?php if ($stage2Completed): ?>
                                <i class="bi bi-check-lg"></i>
                            <?php elseif ($stage2Locked): ?>
                                <i class="bi bi-lock-fill"></i>
                            <?php else: ?>
                                2
                            <?php endif; ?>
                        </span>
                        <span class="gt-workflow-status-badge <?php echo $stage2Completed ? 'bg-success-subtle text-success border border-success-subtle' : ($stage2Active ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-muted border'); ?>">
                            <?php if ($stage2Completed): ?>
                                <i class="bi bi-check-circle-fill"></i> Configured (<?php echo $actualDurationWeeks; ?> Wks)
                            <?php elseif ($stage2Active): ?>
                                <i class="bi bi-exclamation-circle-fill"></i> Setup Required
                            <?php else: ?>
                                <i class="bi bi-lock-fill"></i> Locked
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="gt-workflow-title">2 — Timeline Setup</div>
                    <div class="gt-workflow-desc">
                        Configure project start date and duration weeks to establish the university milestone calendar.
                    </div>
                </div>
                <div>
                    <?php if ($stage2Active && $canManage): ?>
                        <a href="#timeline-settings" class="small fw-bold text-primary text-decoration-none">
                            Configure Timeline Duration &rarr;
                        </a>
                    <?php elseif ($stage2Completed): ?>
                        <span class="small fw-semibold text-success"><i class="bi bi-check2"></i> Timeline Active</span>
                    <?php else: ?>
                        <span class="small text-muted"><i class="bi bi-lock-fill me-1"></i>Unlocks Upon Proposal Approval</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Stage 3: Task Management -->
        <div class="col-12 col-md-4">
            <?php 
            $stage3Completed = ($hasTimelineConfigured && (int)($groupTaskProgress['completion_percentage'] ?? 0) === 100 && !empty($groupTaskProgress['has_tasks']));
            $stage3Active = $hasTimelineConfigured;
            $stage3Locked = !$hasTimelineConfigured;
            ?>
            <div class="gt-workflow-step <?php echo $stage3Completed ? 'step-completed' : ($stage3Active ? 'step-active' : 'step-locked'); ?>">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="gt-workflow-num">
                            <?php if ($stage3Completed): ?>
                                <i class="bi bi-check-lg"></i>
                            <?php elseif ($stage3Locked): ?>
                                <i class="bi bi-lock-fill"></i>
                            <?php else: ?>
                                3
                            <?php endif; ?>
                        </span>
                        <span class="gt-workflow-status-badge <?php echo $stage3Completed ? 'bg-success-subtle text-success border border-success-subtle' : ($stage3Active ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-muted border'); ?>">
                            <?php if ($stage3Completed): ?>
                                <i class="bi bi-trophy-fill"></i> 100% Completed
                            <?php elseif ($stage3Active): ?>
                                <i class="bi bi-kanban"></i> <?php echo (int)($groupTaskProgress['total_tasks'] ?? 0); ?> Tasks Active
                            <?php else: ?>
                                <i class="bi bi-lock-fill"></i> Locked
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="gt-workflow-title">3 — Task Management</div>
                    <div class="gt-workflow-desc">
                        Manage weekly tasks, assign deliverables, submit work with evidence, and conduct reviews.
                    </div>
                </div>
                <div>
                    <?php if ($stage3Active): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-bold text-primary text-decoration-none">
                            Open Task Board &rarr;
                        </a>
                    <?php else: ?>
                        <span class="small text-muted"><i class="bi bi-lock-fill me-1"></i>Unlocks After Timeline Setup</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Overall Progress Bar -->
    <?php
    $progressPercent = $hasTimelineConfigured ? (int)($groupTaskProgress['completion_percentage'] ?? ($kpis['personal_completion_percent'] ?? 0)) : 0;
    ?>
    <div class="p-3 bg-light rounded-3 border">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="small fw-bold text-dark">Overall Project Progress</span>
            <span class="small fw-bold text-primary"><?php echo $progressPercent; ?>%</span>
        </div>
        <div class="progress" style="height: 8px; border-radius: 999px;">
            <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $progressPercent; ?>%;" aria-valuenow="<?php echo $progressPercent; ?>" aria-valuemin="0" aria-valuemax="100"></div>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-2 small text-muted flex-wrap gap-2">
            <span>
                <i class="bi bi-info-circle me-1"></i>
                <?php if (!$isProposalApproved): ?>
                    Timeline setup and task management will become available after your proposal is approved.
                <?php elseif (!$hasTimelineConfigured): ?>
                    Proposal approved! Please configure your project timeline duration to start creating weekly tasks.
                <?php else: ?>
                    Project timeline active. Maintain regular submissions and meet weekly deadlines.
                <?php endif; ?>
            </span>
            <span class="fw-semibold text-secondary">
                <?php echo $hasTimelineConfigured ? (int)($groupTaskProgress['completed_tasks'] ?? 0) . ' of ' . (int)($groupTaskProgress['total_tasks'] ?? 0) . ' Tasks Done' : 'Stage 1 of 3'; ?>
            </span>
        </div>
    </div>
</div>
    </div>
</section>

<!-- 11. Quick Actions Section -->
<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_quick_actions_bar">
    <div class="gt-dash-widget-body">
<div class="mb-0" id="student-quick-actions">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h5 class="fw-bold text-dark mb-0">Quick Actions</h5>
        <span class="small text-muted">Fast shortcuts to your essential FYP workspaces</span>
    </div>
    <div class="row g-3">
        <!-- Action 1: View / Edit Proposal -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="#proposal-workspace" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-blue">
                    <i class="bi bi-file-earmark-text-fill"></i>
                </span>
                <div class="min-w-0">
                    <div class="gt-qa-title text-truncate">Proposal Workspace</div>
                    <div class="gt-qa-desc text-truncate">View, draft, or edit proposal</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- Action 2: My Group -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="#officialGroupCard" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-indigo">
                    <i class="bi bi-people-fill"></i>
                </span>
                <div class="min-w-0">
                    <div class="gt-qa-title text-truncate">My Group</div>
                    <div class="gt-qa-desc text-truncate">Group members &amp; supervisor</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- Action 3: My Tasks -->
        <div class="col-12 col-sm-6 col-lg-3">
            <?php if ($isProposalApproved): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                    <span class="gt-qa-icon gt-qa-icon-amber">
                        <i class="bi bi-card-checklist"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="gt-qa-title text-truncate">My Tasks</div>
                        <div class="gt-qa-desc text-truncate">Deliverables &amp; deadlines</div>
                    </div>
                    <i class="bi bi-chevron-right gt-qa-arrow"></i>
                </a>
            <?php else: ?>
                <div class="gt-quick-action-card disabled" title="Task management unlocks upon proposal approval">
                    <span class="gt-qa-icon bg-light text-muted">
                        <i class="bi bi-lock-fill"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="gt-qa-title text-muted text-truncate">My Tasks</div>
                        <div class="gt-qa-desc text-muted text-truncate">Locked until proposal approval</div>
                    </div>
                    <i class="bi bi-lock text-muted ms-auto"></i>
                </div>
            <?php endif; ?>
        </div>

        <!-- Action 4: View Progress -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($baseUrl . '/student/progress', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-teal">
                    <i class="bi bi-graph-up"></i>
                </span>
                <div class="min-w-0">
                    <div class="gt-qa-title text-truncate">View Progress</div>
                    <div class="gt-qa-desc text-truncate">Analytics &amp; weekly velocity</div>
                </div>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>
    </div>
</div>
    </div>
</section>

<!-- Technical Skills & Proficiencies Card with Custom Skill Requests -->
<?php
$currentStudentId = (int)\App\Core\Auth::id();
$studentSkillsList = [];
$studentCustomRequests = [];
try {
    \App\Services\SkillService::ensureTablesExist();
    $studentSkillsList = \App\Core\Database::fetchAll(
        "SELECT s.`id`, s.`name`, s.`category`, ss.`proficiency`
         FROM `student_skills` ss
         JOIN `skills` s ON ss.`skill_id` = s.`id`
         WHERE ss.`student_id` = ?
         ORDER BY s.`category` ASC, s.`name` ASC",
        [$currentStudentId]
    );
    $studentCustomRequests = \App\Services\SkillService::getStudentCustomSkillRequests($currentStudentId);
} catch (\Throwable $e) {}
?>
<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_skills_card">
    <div class="gt-dash-widget-body">
<div class="gt-card p-4 mb-0 shadow-sm bg-white rounded-3 border">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold text-dark text-uppercase small tracking-wider mb-0">
                <i class="bi bi-code-slash me-1 text-primary"></i> Technical Skills &amp; Proficiencies
            </h6>
            <span class="small text-muted">Your verified technical competencies, proficiencies, and custom skill requests</span>
        </div>
        <div>
            <button type="button" class="btn btn-outline-primary btn-sm px-3 shadow-xs d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#requestCustomSkillModal">
                <i class="bi bi-plus-circle"></i>
                <span>Request Custom Skill</span>
            </button>
        </div>
    </div>

    <!-- Verified Skills -->
    <div class="mb-3">
        <?php if (empty($studentSkillsList)): ?>
            <p class="text-muted small mb-0">No technical skills recorded on your profile. Click <strong>Request Custom Skill</strong> to add skills for review.</p>
        <?php else: ?>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($studentSkillsList as $sk): ?>
                    <?php
                    $badgeClass = match ($sk['proficiency']) {
                        'advanced' => 'bg-success-subtle text-success border border-success-subtle',
                        'intermediate' => 'bg-primary-subtle text-primary border border-primary-subtle',
                        default => 'bg-secondary-subtle text-secondary'
                    };
                    ?>
                    <span class="badge <?php echo $badgeClass; ?> px-3 py-2 fs-6 d-inline-flex align-items-center gap-2">
                        <span><?php echo htmlspecialchars($sk['name']); ?></span>
                        <span class="badge bg-white text-dark small"><?php echo htmlspecialchars(ucfirst($sk['proficiency'])); ?></span>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Pending / Reviewed Custom Requests -->
    <?php if (!empty($studentCustomRequests)): ?>
        <div class="pt-3 border-top mt-2">
            <span class="small fw-semibold text-secondary text-uppercase tracking-wider d-block mb-2">Custom Skill Requests</span>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($studentCustomRequests as $cr): ?>
                    <?php
                        $crStatus = $cr['status'] ?? 'pending';
                        $crBadge = match($crStatus) {
                            'approved' => 'bg-success-subtle text-success border border-success-subtle',
                            'rejected' => 'bg-danger-subtle text-danger border border-danger-subtle',
                            default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                        };
                    ?>
                    <div class="p-2 px-3 border rounded-3 bg-light d-inline-flex align-items-center gap-2">
                        <span class="fw-semibold small text-dark"><?php echo htmlspecialchars($cr['skill_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="badge <?php echo $crBadge; ?>" style="font-size: 0.72rem;">
                            <?php echo ucfirst($crStatus); ?>
                        </span>
                        <?php if ($crStatus === 'rejected' && !empty($cr['admin_notes'])): ?>
                            <span class="text-danger small" style="font-size: 0.75rem;" title="Rejection Reason: <?php echo htmlspecialchars($cr['admin_notes'], ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="bi bi-info-circle"></i> <?php echo htmlspecialchars($cr['admin_notes'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
    </div>
</section>

<?php if ($canManage): ?>
<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_leader_tasks_overview">
    <div class="gt-dash-widget-body">
    <!-- Group Leader / Solo Task Management & FYP Progress Section -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold text-dark text-uppercase small tracking-wider mb-0">
                <i class="bi bi-kanban me-1 text-primary"></i> <?php echo $isSolo ? 'Solo Project Task Management &amp; FYP Progress' : 'Group Leader Task Management &amp; FYP Progress'; ?>
            </h6>
            <span class="small text-muted">Real-time team task deliverables, weekly review queue, and approval lifecycle</span>
        </div>
        <div>
            <?php if ($proposalStatus === 'approved'): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                    <i class="bi bi-kanban-fill me-1"></i> Open Task Board &rarr;
                </a>
            <?php else: ?>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 small">
                    <i class="bi bi-lock-fill me-1"></i> Task Board Locked &mdash; Requires Proposal Approval
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- 8 Group Leader Metrics & Workflow Cards -->
    <div class="row g-3 mb-4">
        <!-- 1. Total Project Tasks -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks/manage' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'Manage all group project tasks' : 'Locked: Supervisor must approve proposal first'; ?>">
                <div class="metric-icon blue flex-shrink-0"><i class="bi bi-kanban fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value"><?php echo (int)$groupTaskProgress['total_tasks']; ?></div>
                    <div class="metric-label">Total Project Tasks</div>
                    <?php if ($proposalStatus === 'approved'): ?>
                        <small class="text-primary d-block mt-1">Manage All Tasks &rarr;</small>
                    <?php else: ?>
                        <small class="text-muted d-block mt-1"><i class="bi bi-lock-fill text-warning me-1"></i>Locked</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- 2. Completed Tasks -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks/manage?status=completed' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'View completed project tasks' : 'Locked: Supervisor must approve proposal first'; ?>">
                <div class="metric-icon green flex-shrink-0"><i class="bi bi-check-circle-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-success"><?php echo (int)$groupTaskProgress['completed_tasks']; ?></div>
                    <div class="metric-label">Completed Tasks</div>
                    <?php if ($proposalStatus === 'approved'): ?>
                        <small class="text-success d-block mt-1">Verified Done &rarr;</small>
                    <?php else: ?>
                        <small class="text-muted d-block mt-1"><i class="bi bi-lock-fill text-warning me-1"></i>Locked</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- 3. In Progress Tasks -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks/manage?status=in_progress' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'View tasks currently in progress' : 'Locked: Supervisor must approve proposal first'; ?>">
                <div class="metric-icon cyan flex-shrink-0"><i class="bi bi-arrow-repeat fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-primary"><?php echo (int)$groupTaskProgress['in_progress_tasks']; ?></div>
                    <div class="metric-label">In Progress Tasks</div>
                    <?php if ($proposalStatus === 'approved'): ?>
                        <small class="text-info d-block mt-1">Underway &rarr;</small>
                    <?php else: ?>
                        <small class="text-muted d-block mt-1"><i class="bi bi-lock-fill text-warning me-1"></i>Locked</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- 4. Pending Tasks -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks/manage?status=pending' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'View pending project tasks' : 'Locked: Supervisor must approve proposal first'; ?>">
                <div class="metric-icon amber flex-shrink-0"><i class="bi bi-hourglass-split fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-warning"><?php echo (int)$groupTaskProgress['pending_tasks']; ?></div>
                    <div class="metric-label">Pending Tasks</div>
                    <?php if ($proposalStatus === 'approved'): ?>
                        <small class="text-warning d-block mt-1">To Be Started &rarr;</small>
                    <?php else: ?>
                        <small class="text-muted d-block mt-1"><i class="bi bi-lock-fill text-warning me-1"></i>Locked</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- 5. Task Completion Percentage -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks/manage' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'View task completion progress' : 'Locked: Requires Proposal Approval'; ?>">
                <div class="metric-icon green flex-shrink-0"><i class="bi bi-pie-chart-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-success"><?php echo (int)$groupTaskProgress['completion_percentage']; ?>%</div>
                    <div class="metric-label">Task Completion %</div>
                    <div class="progress mt-1" style="height: 6px;">
                        <div class="progress-bar bg-success" style="width: <?php echo (int)$groupTaskProgress['completion_percentage']; ?>%;"></div>
                    </div>
                    <small class="text-muted d-block mt-1 text-truncate"><?php echo htmlspecialchars($groupTaskProgress['status_label'], ENT_QUOTES, 'UTF-8'); ?></small>
                </div>
            </a>
        </div>

        <!-- 6. Weekly Reports Inbox -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/reports/inbox' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'Review member weekly progress reports' : 'Locked: Requires Proposal Approval'; ?>">
                <div class="metric-icon purple flex-shrink-0"><i class="bi bi-inbox-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value <?php echo $pendingReportsCount > 0 ? 'text-danger' : 'text-dark'; ?>">
                        <?php echo $pendingReportsCount; ?>
                    </div>
                    <div class="metric-label">Weekly Reports Inbox</div>
                    <?php if ($proposalStatus === 'approved'): ?>
                        <small class="<?php echo $pendingReportsCount > 0 ? 'text-danger fw-bold' : 'text-muted'; ?> d-block mt-1">
                            <?php echo $pendingReportsCount > 0 ? $pendingReportsCount . ' Awaiting Review &rarr;' : 'All Reports Reviewed &rarr;'; ?>
                        </small>
                    <?php else: ?>
                        <small class="text-muted d-block mt-1"><i class="bi bi-lock-fill text-warning me-1"></i>Locked</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- 7. My Weekly Progress -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/reports' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="<?php echo $proposalStatus === 'approved' ? 'Submit or view your weekly progress reports' : 'Locked: Requires Proposal Approval'; ?>">
                <div class="metric-icon teal flex-shrink-0"><i class="bi bi-calendar2-check-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-dark">Week <?php echo $currentWeek; ?></div>
                    <div class="metric-label">My Weekly Progress</div>
                    <?php if ($proposalStatus === 'approved'): ?>
                        <small class="text-primary fw-semibold d-block mt-1">Submit / View Reports &rarr;</small>
                    <?php else: ?>
                        <small class="text-muted d-block mt-1"><i class="bi bi-lock-fill text-warning me-1"></i>Locked</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>

        <!-- 8. Project Proposal & Approval Status -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="#proposal-workspace" 
               class="metric-card border shadow-sm gt-card-clickable h-100" 
               title="View FYP proposal workspace and supervisor review history">
                <div class="metric-icon <?php echo ($proposalStatus === 'approved' ? 'green' : ($proposalStatus === 'rejected' ? 'red' : ($proposalStatus === 'pending_review' ? 'amber' : 'blue'))); ?> flex-shrink-0">
                    <?php if ($proposalStatus === 'approved'): ?>
                        <i class="bi bi-file-earmark-check-fill fs-4"></i>
                    <?php elseif ($proposalStatus === 'rejected'): ?>
                        <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                    <?php elseif ($proposalStatus === 'pending_review'): ?>
                        <i class="bi bi-clock-history fs-4"></i>
                    <?php else: ?>
                        <i class="bi bi-file-earmark-text fs-4"></i>
                    <?php endif; ?>
                </div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value" style="font-size: 1.25rem;">
                        <?php echo match ($proposalStatus) {
                            'approved' => '<span class="text-success">Approved</span>',
                            'rejected' => '<span class="text-danger">Revisions</span>',
                            'pending_review' => '<span class="text-warning">Under Review</span>',
                            'draft' => '<span class="text-secondary">Draft</span>',
                            default => '<span class="text-secondary">Not Submitted</span>'
                        }; ?>
                    </div>
                    <div class="metric-label">Proposal &amp; Status</div>
                    <small class="d-block mt-1 <?php echo ($proposalStatus === 'approved' ? 'text-success' : ($proposalStatus === 'rejected' ? 'text-danger' : 'text-primary')); ?>">
                        <?php echo match ($proposalStatus) {
                            'approved' => 'v' . (int)($currentVersion['version_no'] ?? 1) . ' Active &bull; View PDF &rarr;',
                            'rejected' => 'Feedback Available &rarr;',
                            'pending_review' => 'Awaiting Supervisor &rarr;',
                            'draft' => 'Resume Draft &rarr;',
                            default => 'Submit Proposal &rarr;'
                        }; ?>
                    </small>
                </div>
            </a>
        </div>
    </div>

    <!-- Proposal Approval Restriction Alert (if locked) -->
    <?php if ($proposalStatus !== 'approved'): ?>
        <div class="alert alert-warning border shadow-sm rounded-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="flex-shrink-0 d-inline-flex align-items-center justify-content-center bg-warning-subtle text-warning border border-warning-subtle rounded-circle" style="width: 44px; height: 44px; font-size: 1.3rem;">
                    <i class="bi bi-lock-fill"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-1 text-dark">Project Task Management is Locked</h6>
                    <p class="small text-secondary mb-0">
                        <?php if ($proposalStatus === 'pending_review'): ?>
                            Your FYP proposal is currently under review by supervisor <strong><?php echo htmlspecialchars($group['supervisor_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?></strong>. Once approved, project task creation, assignment, and weekly progress reporting will unlock automatically.
                        <?php elseif ($proposalStatus === 'rejected'): ?>
                            Revisions were requested on your proposal. Please submit the revised version in the proposal workspace below to unlock task management upon supervisor approval.
                        <?php elseif ($proposalStatus === 'draft'): ?>
                            You have a saved proposal draft. Complete and submit your proposal below to start supervisor review and unlock task management.
                        <?php else: ?>
                            Your FYP proposal has not been submitted yet. As Group Leader, submit your official proposal in the workspace below to begin supervisor review.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="flex-shrink-0">
                <a href="#proposal-workspace" class="btn btn-warning btn-sm text-dark fw-bold px-3 py-2 text-nowrap shadow-sm">
                    <i class="bi bi-file-earmark-arrow-up-fill me-1"></i>
                    <?php echo ($proposalStatus === 'rejected' ? 'Submit Revisions' : ($proposalStatus === 'draft' ? 'Continue Draft' : ($proposalStatus === 'pending_review' ? 'View Proposal' : 'Submit Proposal'))); ?>
                </a>
            </div>
        </div>
    <?php endif; ?>
    </div>
</section>

<?php else: ?>
<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_member_deliverables">
    <div class="gt-dash-widget-body">
    <!-- Member Personal Deliverables & FYP Performance -->
    <h6 class="fw-bold text-dark text-uppercase small tracking-wider mb-3">Personal Deliverables &amp; FYP Performance</h6>
    <div class="row g-3 mb-0">
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View all assigned project tasks' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon blue flex-shrink-0"><i class="bi bi-list-task fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value"><?php echo (int)$kpis['total_assigned_tasks']; ?></div>
                    <div class="metric-label">Assigned Tasks</div>
                    <small class="text-muted d-block mt-1">Total Deliverables &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks?status=pending' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View pending deliverables' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon amber flex-shrink-0"><i class="bi bi-hourglass-split fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-warning"><?php echo (int)$kpis['pending_tasks']; ?></div>
                    <div class="metric-label">Pending Tasks</div>
                    <small class="text-warning d-block mt-1">Not Yet Started &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks?status=in_progress' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View in-progress deliverables' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon cyan flex-shrink-0"><i class="bi bi-play-circle-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-primary"><?php echo (int)$kpis['in_progress_tasks']; ?></div>
                    <div class="metric-label">In Progress Tasks</div>
                    <small class="text-info d-block mt-1">Work Underway &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/reports' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View submitted weekly reports' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon purple flex-shrink-0"><i class="bi bi-upload fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value"><?php echo (int)$kpis['submitted_tasks']; ?></div>
                    <div class="metric-label">Submitted Tasks</div>
                    <small class="text-muted d-block mt-1">Awaiting Review &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks?status=approved' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View verified deliverables' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon green flex-shrink-0"><i class="bi bi-check-circle-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-success"><?php echo (int)$kpis['approved_tasks']; ?></div>
                    <div class="metric-label">Approved Tasks</div>
                    <small class="text-success d-block mt-1">Verified By Supervisor &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/tasks?filter=overdue' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View overdue task milestones' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon red flex-shrink-0"><i class="bi bi-alarm-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-danger"><?php echo (int)$kpis['overdue_tasks']; ?></div>
                    <div class="metric-label">Overdue Tasks</div>
                    <small class="text-danger d-block mt-1">Breached Deadline &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($proposalStatus === 'approved' ? $baseUrl . '/student/reports' : '#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="<?php echo $proposalStatus === 'approved' ? 'View on-time reports' : 'Unlocks upon proposal approval'; ?>">
                <div class="metric-icon teal flex-shrink-0"><i class="bi bi-clock-check-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value"><?php echo (int)$kpis['ontime_submissions']; ?></div>
                    <div class="metric-label">On-Time Submissions</div>
                    <small class="text-success d-block mt-1">Punctual Submissions &rarr;</small>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($baseUrl . '/student/progress', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View full timeline and personal progress">
                <div class="metric-icon green flex-shrink-0"><i class="bi bi-trophy-fill fs-4"></i></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="metric-value text-success"><?php echo $kpis['personal_completion_percent']; ?>%</div>
                    <div class="metric-label">Completion %</div>
                    <div class="progress mt-1" style="height: 6px;">
                        <div class="progress-bar bg-success" style="width: <?php echo $kpis['personal_completion_percent']; ?>%;"></div>
                    </div>
                </div>
            </a>
        </div>
    </div>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($group) || !empty($isSolo)): ?>
<?php $commColClass = empty($isSolo) ? 'col-12 col-sm-6 col-lg-3' : 'col-12 col-md-4'; ?>
<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_comm_hub">
    <div class="gt-dash-widget-body">
    <!-- Interactive FYP Communication & Contact Hub -->
    <div class="row g-3 mb-0">
        <?php if (empty($isSolo) && !empty($group)): ?>
        <div class="<?php echo $commColClass; ?>">
            <div class="gt-card p-3 border shadow-sm h-100 bg-white d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle p-2 rounded-2 flex-shrink-0">
                                <i class="bi bi-chat-dots-fill fs-5"></i>
                            </span>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-0 text-truncate">FYP Group Chat</h6>
                                <span class="small text-muted d-block text-truncate">Internal collaboration</span>
                            </div>
                        </div>
                        <?php if (!empty($unreadCounts['group_chat'])): ?>
                            <span class="badge bg-danger rounded-pill flex-shrink-0 ms-1"><?php echo (int)$unreadCounts['group_chat']; ?> New</span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-secondary mb-3 text-truncate">
                        Group: <strong><?php echo htmlspecialchars($group['group_name'] ?? 'FYP Group', ENT_QUOTES, 'UTF-8'); ?></strong> (<?php echo count($members); ?> members)
                    </div>
                </div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/group/chat', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm fw-semibold w-100">
                    <i class="bi bi-chat-dots me-1"></i> Open Group Chat &rarr;
                </a>
            </div>
        </div>
        <?php endif; ?>
        <div class="<?php echo $commColClass; ?>">
            <div class="gt-card p-3 border shadow-sm h-100 bg-white d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle p-2 rounded-2 flex-shrink-0">
                                <i class="bi bi-chat-left-text-fill fs-5 text-info"></i>
                            </span>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-0 text-truncate">Supervisor Channel</h6>
                                <span class="small text-muted d-block text-truncate">Official consultations</span>
                            </div>
                        </div>
                        <?php if (($isLeader || $isSolo) && !empty($unreadCounts['supervisor_messages'])): ?>
                            <span class="badge bg-danger rounded-pill flex-shrink-0 ms-1"><?php echo (int)$unreadCounts['supervisor_messages']; ?> New</span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-secondary mb-3 text-truncate">
                        Supervisor: <strong><?php echo htmlspecialchars($group['supervisor_name'] ?? ($proposalData['solo_project']['supervisor_name'] ?? 'Assigned'), ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php if (!empty($coSupervisors)): ?>
                            &bull; Co-Sup: <strong><?php echo htmlspecialchars($coSupervisors[0]['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($isLeader || $isSolo): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-info btn-sm text-white fw-bold w-100">
                    <i class="bi bi-chat-left-text me-1"></i> Contact Supervisor &rarr;
                </a>
                <?php else: ?>
                <button type="button" class="btn btn-secondary btn-sm text-white fw-semibold w-100" disabled title="Only the appointed Group Leader or Solo Student can message the Supervisor privately.">
                    <i class="bi bi-lock-fill me-1"></i> Leader-Only Channel
                </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="<?php echo $commColClass; ?>">
            <div class="gt-card p-3 border shadow-sm h-100 bg-white d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle p-2 rounded-2 flex-shrink-0">
                                <i class="bi bi-megaphone-fill fs-5 text-warning"></i>
                            </span>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-0 text-truncate">Supervisor Announcements</h6>
                                <span class="small text-muted d-block text-truncate">Official one-way broadcasts</span>
                            </div>
                        </div>
                        <?php if (!empty($dashUnreadBroadcasts)): ?>
                            <span class="badge bg-danger rounded-pill flex-shrink-0 ms-1"><?php echo (int)$dashUnreadBroadcasts; ?> New</span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-secondary mb-3 text-truncate">
                        One-way notices &bull; <span class="text-muted">Read-only</span>
                    </div>
                </div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm text-dark fw-bold w-100">
                    <i class="bi bi-megaphone me-1"></i> View Announcements &rarr;
                </a>
            </div>
        </div>
        <div class="<?php echo $commColClass; ?>">
            <div class="gt-card p-3 border shadow-sm h-100 bg-white d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <span class="badge bg-success-subtle text-success border border-success-subtle p-2 rounded-2 flex-shrink-0">
                                <i class="bi bi-camera-video-fill fs-5 text-success"></i>
                            </span>
                            <div class="min-w-0">
                                <h6 class="fw-bold text-dark mb-0 text-truncate">FYP Meetings</h6>
                                <span class="small text-muted d-block text-truncate">Schedules &amp; join links</span>
                            </div>
                        </div>
                        <?php if (!empty($dashUpcomingMeetings)): ?>
                            <span class="badge bg-success rounded-pill flex-shrink-0 ms-1"><?php echo count($dashUpcomingMeetings); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-secondary mb-3 text-truncate">
                        <?php if (!empty($dashUpcomingMeetings)): ?>
                            Next: <strong><?php echo htmlspecialchars($dashUpcomingMeetings[0]['date_formatted'] . ' · ' . $dashUpcomingMeetings[0]['start_time_formatted'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <?php else: ?>
                            Online, Physical &amp; Hybrid
                        <?php endif; ?>
                    </div>
                </div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-success btn-sm fw-bold w-100">
                    <i class="bi bi-calendar-event me-1"></i> View Meetings &rarr;
                </a>
            </div>
        </div>
    </div>
    </div>
</section>
<?php endif; ?>

<section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_group_project_card">
    <div class="gt-dash-widget-body">
        <?php if (!$group): ?>
            <!-- No Active Group Notice -->
            <div class="alert alert-info border shadow-sm p-4 rounded-3 mb-0">
                <h5 class="fw-bold text-dark mb-2">No Active FYP Group Assigned</h5>
                <p class="mb-0 text-secondary">
                    You have not been assigned to an active FYP group yet. Once your authorized supervisor creates your group in their academic class and designates group membership, your FYP workspace and proposal submission options will appear here.
                </p>
            </div>
        <?php else: ?>
            <?php if (!empty($pendingLeaderChangeRequest)): ?>
                <!-- Pending Group Change Request Banner -->
                <div class="alert alert-warning border shadow-sm p-3 rounded-3 mb-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                    <div class="d-flex align-items-start gap-3">
                        <i class="bi bi-clock-history fs-3 text-warning flex-shrink-0 mt-1"></i>
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <strong class="text-dark">Pending Group Change Request:</strong>
                                <span class="badge bg-warning text-dark border px-2 py-1">
                                    <?php 
                                    echo match($pendingLeaderChangeRequest['request_type']) {
                                        'add_member' => '1. Add Member',
                                        'remove_member' => '2. Remove Member',
                                        'exchange_member' => '3. Exchange Member',
                                        'other' => '4. Other Change',
                                        default => ucwords(str_replace('_', ' ', $pendingLeaderChangeRequest['request_type']))
                                    };
                                    ?>
                                </span>
                            </div>
                            <div class="small text-secondary">
                                Submitted on <strong><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($pendingLeaderChangeRequest['created_at']))); ?></strong> &bull; Awaiting review by your Supervisor.
                            </div>
                            <?php if (!empty($pendingLeaderChangeRequest['reason'])): ?>
                                <div class="small text-dark mt-1 bg-white p-2 rounded border border-warning-subtle">
                                    <strong>Details:</strong> <?php echo nl2br(htmlspecialchars($pendingLeaderChangeRequest['reason'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 fw-bold text-nowrap">
                        <i class="bi bi-hourglass-split me-1"></i> In Supervisor Queue
                    </span>
                </div>
            <?php endif; ?>

            <!-- 2. Active FYP Group / Solo Project Details Card -->
            <?php if (!empty($group) || $isSolo): ?>
            <div class="card border-0 shadow-sm rounded-3 mb-0 bg-white overflow-hidden" id="officialGroupCard">
                <div class="card-header bg-primary text-white p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div>
                        <span class="badge bg-white text-primary text-uppercase px-2 py-1 mb-1"><?php echo $isSolo ? 'Solo Project' : 'Active FYP Group'; ?></span>
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <h4 class="fw-bold mb-0" id="officialGroupNameLabel"><?php echo htmlspecialchars($isSolo ? ($proposalData['solo_project']['title'] ?? 'Solo FYP Project') : ($group['group_name'] ?? 'FYP Group'), ENT_QUOTES, 'UTF-8'); ?></h4>
                            <?php if ($isLeader && !in_array($group['group_status'] ?? '', ['completed', 'archived'], true)): ?>
                                <button type="button" class="btn btn-sm btn-outline-light ms-2 shadow-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#requestGroupNameChangeModal" title="Request to change your FYP group name">
                                    <i class="bi bi-pencil-square me-1"></i> Request Name Change
                                </button>
                            <?php endif; ?>
                            <?php if (!empty($groupRenameHistory)): ?>
                                <button type="button" class="btn btn-sm btn-outline-light shadow-sm gt-icon-util-btn" data-bs-toggle="modal" data-bs-target="#groupRenameHistoryModal" title="View Group Name History" aria-label="View Group Name History">
                                    <i class="bi bi-clock-history" aria-hidden="true"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="text-md-end">
                        <span class="badge bg-white text-primary border px-3 py-2 fw-bold shadow-sm">
                            Code: <?php echo htmlspecialchars($group['group_code'] ?? ($proposalData['solo_project']['class_code'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                </div>

                <div class="card-body p-4">
                    <?php if (!empty($pendingLeaderRenameRequest)): ?>
                        <div class="alert alert-info border-info d-flex flex-column flex-md-row align-items-md-center justify-content-between mb-4 shadow-sm py-2 px-3 gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-hourglass-split fs-4 text-info"></i>
                                <div>
                                    <strong class="text-dark">Pending Rename Request:</strong> Requested to rename from <em>"<?php echo htmlspecialchars($pendingLeaderRenameRequest['old_name']); ?>"</em> to <strong class="text-primary">"<?php echo htmlspecialchars($pendingLeaderRenameRequest['requested_name']); ?>"</strong>.
                                    <div class="small text-secondary">Submitted on <?php echo date('M d, Y h:i A', strtotime($pendingLeaderRenameRequest['requested_at'])); ?> • Reason: <?php echo htmlspecialchars($pendingLeaderRenameRequest['reason']); ?></div>
                                </div>
                            </div>
                            <span class="badge bg-warning text-dark border px-2 py-1"><i class="bi bi-clock me-1"></i>Awaiting Primary Supervisor Review</span>
                        </div>
                    <?php endif; ?>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <span class="small text-secondary fw-semibold">Academic Class</span>
                                    <h6 class="fw-bold text-dark mt-1 mb-0"><?php echo htmlspecialchars($group['class_name'], ENT_QUOTES, 'UTF-8'); ?></h6>
                                </div>
                                <div class="small text-muted mt-2"><?php echo htmlspecialchars($group['class_code'] . ' (' . ucfirst($group['section']) . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <span class="small text-secondary fw-semibold">Assigned Supervisor</span>
                                    <h6 class="fw-bold text-dark mt-1 mb-0">
                                        <?php echo htmlspecialchars($group['supervisor_name'] ?? 'Not Assigned', ENT_QUOTES, 'UTF-8'); ?>
                                        <span class="badge bg-primary text-white ms-1" style="font-size: 0.65rem;">Primary</span>
                                    </h6>
                                    <div class="small text-muted"><?php echo htmlspecialchars($group['supervisor_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                                <?php if (!empty($coSupervisors)): ?>
                                    <div class="mt-2 pt-2 border-top">
                                        <span class="small text-secondary fw-semibold" style="font-size: 0.75rem;">Co-Supervisor(s)</span>
                                        <?php foreach ($coSupervisors as $cs): ?>
                                            <div class="fw-bold text-dark small mt-1">
                                                <?php echo htmlspecialchars($cs['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <span class="badge bg-secondary text-white ms-1" style="font-size: 0.65rem;">Co-Supervisor</span>
                                            </div>
                                            <div class="small text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($cs['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="p-3 bg-light rounded-3 border h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <span class="small text-secondary fw-semibold"><?php echo $isSolo ? 'Project Status' : 'Leadership Role'; ?></span>
                                    <div class="mt-1">
                                        <?php if ($isSolo): ?>
                                            <span class="badge bg-primary text-white px-2 py-1 fs-6"><i class="bi bi-person-fill me-1"></i>Solo Member (Independent Project)</span>
                                        <?php elseif ($isLeader): ?>
                                            <span class="badge bg-warning text-dark border px-2 py-1 fs-6"><i class="bi bi-star-fill text-dark me-1"></i>You are Group Leader</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary text-white px-2 py-1 fs-6">Group Member</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="small text-muted mt-2">
                                    <?php if ($isSolo): ?>
                                        Authorized to independently manage your proposal, project duration, weekly tasks, and progress updates.
                                    <?php elseif ($isLeader): ?>
                                        Authorized to manage group proposal, tasks, and progress reports.
                                    <?php else: ?>
                                        Collaborating member for assigned project deliverables.
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Member Roster -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 class="fw-bold text-dark mb-0"><?php echo $isSolo ? 'Project Member (1)' : 'Group Members (' . count($members) . ')'; ?></h6>
                        <?php if ($isLeader || $isSolo): ?>
                            <button type="button" class="btn btn-outline-warning btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#requestGroupChangeModal">
                                <i class="bi bi-person-gear me-1"></i> Request Group Change
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive mb-0">
                        <table class="table table-sm table-bordered align-middle">
                            <thead class="table-light small">
                                <tr>
                                    <th>Member Name</th>
                                    <th>Roll No</th>
                                    <th>Role</th>
                                    <th>Skills</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $m): ?>
                                    <tr <?php echo ((int)$m['student_id'] === (int)$user['id']) ? 'class="table-active"' : ''; ?>>
                                        <td>
                                            <span class="fw-semibold"><?php echo htmlspecialchars($m['student_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php if ((int)$m['student_id'] === (int)$user['id']): ?>
                                                <span class="badge bg-light text-primary border ms-1 small">You</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($m['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <?php if ($isSolo): ?>
                                                <span class="badge bg-info text-dark border fw-bold"><i class="bi bi-person-fill me-1"></i>Solo Member</span>
                                            <?php elseif ((int)$m['student_id'] === (int)$group['leader_student_id']): ?>
                                                <span class="badge bg-warning text-dark border fw-bold"><i class="bi bi-star-fill text-dark me-1"></i>Group Leader</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border">Member</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (empty($m['skills'])): ?>
                                                <span class="text-muted small">None recorded</span>
                                            <?php else: ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($m['skills'] as $sk): ?>
                                                        <span class="badge bg-light text-dark border small" style="font-size: 0.75rem;">
                                                            <?php echo htmlspecialchars($sk['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php else: ?>
                <!-- Ungrouped Student Banner / Information Card -->
                <div class="card border-0 shadow-sm rounded-3 mb-0 bg-white overflow-hidden border-start border-4 border-secondary">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-circle bg-secondary-subtle p-3 text-secondary">
                                <i class="bi bi-person-x fs-3"></i>
                            </div>
                            <div>
                                <span class="badge bg-secondary-subtle text-secondary text-uppercase px-2 py-1 mb-1">Ungrouped / Unassigned</span>
                                <h5 class="fw-bold text-dark mb-0">You are currently not assigned to an FYP Group</h5>
                            </div>
                        </div>
                        <p class="text-secondary small mb-3">
                            You are not part of an active FYP student group or solo project. When a group is deleted, your account and profile remain completely intact. You are now available to be assigned to a new group, join another group, or create a group once authorized.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3">
                                <i class="bi bi-mortarboard me-1"></i> View My Classes
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php if (!empty($group)): ?>
            <!-- Dedicated Final Documentation Submission Section -->
            <?php if ($proposalStatus === 'approved' && !empty($group['id'])): 
                $stThesis = null;
                $stEligibility = null;
                try {
                    $stThesis = \App\Core\Database::fetchOne(
                        "SELECT ts.status as thesis_status, ts.current_version_id, tv.version_no, tv.submitted_at, tv.feedback_text, u.name as reviewer_name,
                                wt.week_number as final_week, wt.deadline as thesis_deadline
                         FROM `weekly_tasks` wt
                         LEFT JOIN `thesis_submissions` ts ON ts.weekly_task_id = wt.id
                         LEFT JOIN `thesis_versions` tv ON tv.id = ts.current_version_id
                         LEFT JOIN `users` u ON u.id = tv.reviewed_by
                         WHERE wt.group_id = ? AND (wt.is_final_thesis = 1 OR wt.task_type = 'final_thesis')
                         ORDER BY wt.id DESC LIMIT 1",
                        [(int)$group['id']]
                    );
                    $stEligibility = (new \App\Services\ThesisService())->checkThesisSubmissionEligibility((int)$group['id']);
                } catch (\Throwable $e) {}

                $stSubStatus = $stThesis['thesis_status'] ?? 'not_submitted';
                $stBadgeClass = 'bg-secondary';
                $stBadgeLabel = 'Not Submitted';
                if ($stSubStatus === 'pending_review') {
                    $stBadgeClass = 'bg-warning text-dark';
                    $stBadgeLabel = 'Pending Supervisor Review';
                } elseif ($stSubStatus === 'rejected') {
                    $stBadgeClass = 'bg-danger text-white';
                    $stBadgeLabel = 'Revision Required';
                } elseif ($stSubStatus === 'approved') {
                    $stBadgeClass = 'bg-success text-white';
                    $stBadgeLabel = 'Approved & Completed';
                }
            ?>
            <section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_final_thesis_card">
                <div class="gt-dash-widget-body">
                <div class="card border-0 shadow-sm rounded-3 mb-0 bg-white overflow-hidden border-top border-4 border-primary">
                    <div class="card-header bg-white border-bottom p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle p-2 rounded-2">
                                <i class="bi bi-mortarboard-fill fs-5"></i>
                            </span>
                            <div>
                                <h5 class="fw-bold text-dark mb-0">Final Documentation Submission</h5>
                                <span class="small text-muted">Mandatory concluding milestone in Week <?php echo (int)($stThesis['final_week'] ?? $durationWeeks); ?></span>
                            </div>
                        </div>
                        <div>
                            <span class="badge <?php echo $stBadgeClass; ?> px-3 py-2 fs-6" data-live="thesis-status" data-current="<?php echo htmlspecialchars($stSubStatus, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($stBadgeLabel, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6 col-lg-3">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <span class="small text-secondary fw-semibold">Final Project Week</span>
                                    <div class="fw-bold text-dark mt-1">Week <?php echo (int)($stThesis['final_week'] ?? $durationWeeks); ?> of <?php echo (int)$durationWeeks; ?></div>
                                    <span class="small text-muted">Pinned concluding task</span>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-3">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <span class="small text-secondary fw-semibold">Documentation Deadline</span>
                                    <div class="fw-bold text-dark mt-1">
                                        <?php echo !empty($stThesis['thesis_deadline']) ? date('M j, Y', strtotime($stThesis['thesis_deadline'])) : 'End of Project'; ?>
                                    </div>
                                    <span class="small text-muted">Official submission target</span>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-3">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <span class="small text-secondary fw-semibold">Development Tasks</span>
                                    <div class="fw-bold <?php echo !empty($stEligibility['is_eligible']) ? 'text-success' : 'text-warning'; ?> mt-1">
                                        <?php echo (int)($stEligibility['completed_tasks'] ?? 0); ?> / <?php echo (int)($stEligibility['total_required'] ?? 0); ?> Approved
                                    </div>
                                    <span class="small text-muted">
                                        <?php echo !empty($stEligibility['is_eligible']) ? '<i class="bi bi-unlock-fill text-success me-1"></i>Unlocked for Submission' : 'Locked until dev tasks complete'; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-3">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <span class="small text-secondary fw-semibold">Latest Documentation Version</span>
                                    <div class="fw-bold text-dark mt-1">
                                        <?php echo !empty($stThesis['version_no']) ? 'Version v' . (int)$stThesis['version_no'] : 'No Upload'; ?>
                                    </div>
                                    <span class="small text-muted">
                                        <?php echo !empty($stThesis['submitted_at']) ? date('M j, Y', strtotime($stThesis['submitted_at'])) : 'Pending submission'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <?php if ($stSubStatus === 'rejected' && !empty($stThesis['feedback_text'])): ?>
                            <div class="alert alert-danger border-danger-subtle rounded-3 p-3 mb-3">
                                <div class="fw-bold small text-danger mb-1">
                                    <i class="bi bi-exclamation-octagon-fill me-1"></i> Supervisor Revision Instructions (<?php echo htmlspecialchars($stThesis['reviewer_name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8'); ?>):
                                </div>
                                <div class="small text-dark"><?php echo nl2br(htmlspecialchars($stThesis['feedback_text'], ENT_QUOTES, 'UTF-8')); ?></div>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 pt-2 border-top">
                            <div class="small text-secondary">
                                <?php if ($isLeader): ?>
                                    <i class="bi bi-person-badge-fill text-warning me-1"></i> As <strong>Group Leader</strong>, you are responsible for uploading and resubmitting the official final documentation PDF.
                                <?php else: ?>
                                    <i class="bi bi-info-circle text-primary me-1"></i> The Group Leader submits the official thesis. All members can track review progress and download files.
                                <?php endif; ?>
                            </div>
                            <div>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-4 shadow-sm fw-semibold">
                                    <i class="bi bi-journal-arrow-up me-1"></i>
                                    <?php echo $isLeader ? ($stSubStatus === 'rejected' ? 'Submit Revised Documentation &rarr;' : 'Open Documentation Workspace &rarr;') : 'View Documentation Details &rarr;'; ?>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- 3. Proposal Status & Management Section -->
            <section class="gt-dash-widget gt-dash-span-12" data-gt-widget="stu_proposal_workspace">
                <div class="gt-dash-widget-body">
            <div class="card border-0 shadow-sm rounded-3 mb-0 bg-white" id="proposal-workspace">
                <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0">FYP Proposal Workspace</h5>
                    <div>
                        <?php
                        $statusBadge = match ($proposalStatus) {
                            'approved' => '<span class="badge bg-success px-3 py-2 fs-6" data-live="proposal-status" data-current="approved"><i class="bi bi-check-circle-fill me-1"></i>Approved</span>',
                            'rejected' => '<span class="badge bg-danger px-3 py-2 fs-6" data-live="proposal-status" data-current="rejected"><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisions Requested</span>',
                            'pending_review' => '<span class="badge bg-warning text-dark px-3 py-2 fs-6" data-live="proposal-status" data-current="pending_review"><i class="bi bi-clock-history me-1"></i>Pending Supervisor Review</span>',
                            'draft' => '<span class="badge bg-secondary px-3 py-2 fs-6" data-live="proposal-status" data-current="draft"><i class="bi bi-file-earmark-text me-1"></i>Draft Saved</span>',
                            default => '<span class="badge bg-secondary px-3 py-2 fs-6" data-live="proposal-status" data-current="not_submitted">Not Submitted</span>'
                        };
                        echo $statusBadge;
                        ?>
                    </div>
                </div>

                <div class="card-body p-4">
                    <!-- Proposal Deadline Banner & Real-Time Countdown -->
                    <?php if (!empty($proposalDeadline) && !empty($proposalDeadline['has_deadline'])): ?>
                        <?php
                        $dlIsExpired = !empty($proposalDeadline['is_expired']);
                        $dlType = $proposalDeadline['deadline_type'] ?? 'initial';
                        $dlTitle = ($dlType === 'resubmission')
                            ? "Proposal Resubmission Deadline" . (!empty($proposalDeadline['cycle_number']) ? " (Revision Cycle #{$proposalDeadline['cycle_number']})" : "")
                            : "Initial Proposal Submission Deadline";
                        ?>
                        <div class="alert <?php echo $dlIsExpired ? 'alert-danger border-danger-subtle' : 'alert-primary border-primary-subtle bg-light'; ?> p-3 p-md-4 rounded-3 shadow-sm mb-4" id="proposalDeadlineAlertBanner">
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                <div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="badge <?php echo $dlIsExpired ? 'bg-danger' : 'bg-primary'; ?> px-2 py-1">
                                            <i class="bi <?php echo $dlIsExpired ? 'bi-x-circle-fill' : 'bi-clock-fill'; ?> me-1"></i>
                                            <?php echo $dlIsExpired ? 'DEADLINE EXPIRED' : 'ACTIVE DEADLINE'; ?>
                                        </span>
                                        <h6 class="fw-bold mb-0 text-dark"><?php echo htmlspecialchars($dlTitle, ENT_QUOTES, 'UTF-8'); ?></h6>
                                        <span class="badge bg-secondary-subtle text-secondary border px-2 py-1" style="font-size: 0.72rem;">Asia/Karachi (PKT)</span>
                                    </div>
                                    
                                    <p class="mb-1 text-dark">
                                        Official Target: <strong class="<?php echo $dlIsExpired ? 'text-danger' : 'text-primary'; ?> fs-6"><?php echo htmlspecialchars($proposalDeadline['deadline_formatted'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <?php if (!empty($proposalDeadline['supervisor_name'])): ?>
                                            <span class="text-secondary small ms-2">· Assigned Supervisor: <strong><?php echo htmlspecialchars($proposalDeadline['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong></span>
                                        <?php endif; ?>
                                    </p>

                                    <?php if ($dlIsExpired): ?>
                                        <p class="small text-danger mb-0">
                                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                            The deadline for submitting this proposal has expired. Official submission is currently closed. If you have saved an unsubmitted draft, you can still view and edit it. Contact your supervisor to request a deadline extension.
                                        </p>
                                    <?php else: ?>
                                        <p class="small text-secondary mb-0">
                                            Please complete and submit your proposal before this target timestamp. Submissions are strictly locked once the deadline passes.
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <?php if (!$dlIsExpired): ?>
                                    <!-- Live Real-Time Countdown Timer -->
                                    <div class="text-center bg-white p-2 px-3 rounded-3 border shadow-sm flex-shrink-0" id="proposalCountdownWidget" data-deadline-iso="<?php echo htmlspecialchars($proposalDeadline['deadline_iso'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <div class="small text-muted text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">Time Remaining</div>
                                        <div class="d-flex align-items-center gap-2 text-dark font-monospace fw-bold fs-5 mt-1">
                                            <div class="text-center"><span id="cdDays">00</span><small class="d-block text-secondary" style="font-size: 0.6rem;">DAYS</small></div>
                                            <span>:</span>
                                            <div class="text-center"><span id="cdHours">00</span><small class="d-block text-secondary" style="font-size: 0.6rem;">HRS</small></div>
                                            <span>:</span>
                                            <div class="text-center"><span id="cdMins">00</span><small class="d-block text-secondary" style="font-size: 0.6rem;">MIN</small></div>
                                            <span>:</span>
                                            <div class="text-center"><span id="cdSecs">00</span><small class="d-block text-secondary" style="font-size: 0.6rem;">SEC</small></div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif (!empty($proposalDeadline) && empty($proposalDeadline['has_deadline']) && in_array($proposalStatus, ['not_submitted', 'draft'], true)): ?>
                        <div class="alert alert-light border p-3 rounded-3 mb-4 d-flex align-items-center gap-3">
                            <div class="rounded-circle p-2 bg-secondary-subtle text-secondary flex-shrink-0">
                                <i class="bi bi-clock-history fs-5"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold text-dark mb-0">Awaiting Supervisor Proposal Deadline</h6>
                                <p class="small text-secondary mb-0">
                                    Your assigned supervisor has not yet published an initial submission deadline. You may prepare and save your proposal draft in the meantime.
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Proposal States Handling -->
                    <?php if ($proposalStatus === 'not_submitted' || $proposalStatus === 'draft'): ?>
                        <?php if ($canManage): ?>
                            <?php $activeForm = $draftVersion ?: []; ?>
                            <!-- Group Leader Submission Form -->
                            <?php if ($draftVersion): ?>
                                <div class="alert alert-secondary border d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
                                    <div>
                                        <h6 class="fw-bold mb-1"><i class="bi bi-pencil-square me-1 text-primary"></i> Draft in Progress</h6>
                                        <p class="small mb-0">Your proposal draft was last saved on <strong><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($draftVersion['submitted_at'])), ENT_QUOTES, 'UTF-8'); ?></strong>. Continue editing below or submit it for supervisor review.</p>
                                    </div>
                                    <span class="badge bg-secondary px-3 py-2">Unsubmitted Draft</span>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-info border mb-4">
                                    <h6 class="fw-bold mb-1"><i class="bi bi-file-earmark-text me-1 text-info"></i> Submit Initial FYP Proposal (v1)</h6>
                                    <p class="small mb-0">As the Group Leader, please complete the structured project proposal form below. Uploading a supplementary PDF document is optional; if omitted, a clean standard PDF document will be generated automatically for your supervisor.</p>
                                </div>
                            <?php endif; ?>

                            <form action="<?php echo htmlspecialchars($baseUrl . '/student/proposals/submit', ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data" id="resubmitProposalForm">
                                    <?php echo Csrf::field(); ?>
                                    <input type="hidden" name="is_draft" id="is_draft_resubmit" value="0">

                                    <div class="p-4 mb-4 rounded-3 border bg-white">
                                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                                            <div>
                                                <h6 class="fw-bold text-dark mb-1"><i class="bi bi-file-earmark-pdf me-1 text-primary"></i> Upload Revised Proposal PDF <span class="text-danger">*</span></h6>
                                                <p class="small text-secondary mb-0">Upload your revised proposal document (PDF only, max 10 MB). GradTrack saves your PDF directly.</p>
                                            </div>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/student/proposals/template', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm fw-semibold flex-shrink-0">
                                                <i class="bi bi-file-earmark-arrow-down me-1"></i> Download Proposal Template
                                            </a>
                                        </div>
                                        <input type="file" name="proposal_pdf" id="proposal_pdf_resubmit" class="form-control <?= has_error('proposal_pdf') ? 'is-invalid' : '' ?>" accept="application/pdf,.pdf" required onchange="showSelectedProposalPdf('resubmitProposalForm', this)">
                                        <?= form_error('proposal_pdf') ?>
                                        <div id="pdfSelectedFile_resubmitProposalForm" class="small text-primary fw-semibold mt-2 d-none"></div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="submit" name="action" value="submit" class="btn btn-danger px-4 py-2 fw-semibold shadow-sm" <?php echo !empty($proposalDeadline['is_expired']) ? 'disabled title="Resubmissions closed: Deadline has expired."' : ''; ?> onclick="document.getElementById('is_draft_resubmit').value='0'">
                                            <i class="bi bi-send me-1"></i> Submit Revised Proposal v<?php echo ((int)$currentVersion['version_no'] + 1); ?>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-light border py-3 text-center mb-0">
                                <p class="small text-muted mb-0">
                                    Revisions were requested on the previous proposal submission. Your Group Leader is currently preparing the revised version.
                                </p>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($proposalStatus === 'approved'): ?>
                        <!-- Approved Display -->
                        <div class="alert alert-success border mb-4">
                            <h6 class="fw-bold mb-1"><i class="bi bi-check-circle-fill text-success me-1"></i>Proposal Officially Approved</h6>
                            <p class="small mb-0">Congratulations! Your final year project proposal was approved by your supervisor on <strong><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($latestReview['decided_at'] ?? 'now')), ENT_QUOTES, 'UTF-8'); ?></strong>.</p>
                        </div>

                        <!-- Pending Change Request Notice if exists -->
                        <?php if (!empty($pendingChangeRequest)): ?>
                            <div class="alert alert-warning border mb-4 shadow-sm">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-warning text-dark px-2 py-1">CHANGE REQUEST PENDING</span>
                                    <h6 class="fw-bold mb-0">Proposal Change Request (v<?php echo (int)$pendingChangeRequest['proposed_version_no']; ?>) is Awaiting Supervisor Review</h6>
                                </div>
                                <p class="small mb-2">Submitted on <strong><?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($pendingChangeRequest['created_at'])), ENT_QUOTES, 'UTF-8'); ?></strong>.</p>
                                <div class="p-3 bg-white rounded border small mb-2">
                                    <strong>Reason for Requested Changes:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($pendingChangeRequest['change_reason'], ENT_QUOTES, 'UTF-8')); ?>
                                </div>
                                <div class="small text-muted">
                                    <i class="bi bi-info-circle me-1"></i> Your currently active approved proposal (v<?php echo (int)$currentVersion['version_no']; ?>) remains in full effect while your supervisor reviews this request.
                                </div>
                            </div>
                        <?php elseif ($canManage): ?>
                            <!-- Request Changes CTA -->
                            <div class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 p-3 bg-light rounded-3 border">
                                <div>
                                    <h6 class="fw-bold text-dark mb-0"><i class="bi bi-pencil-square text-primary me-1"></i> Need to Update Your Approved Proposal?</h6>
                                    <small class="text-secondary">Submit proposed revisions with a justification reason for your supervisor to review. Your active approved proposal remains in effect until changes are approved.</small>
                                </div>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/proposals/change-request', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary fw-semibold text-nowrap">
                                    <i class="bi bi-arrow-repeat me-1"></i> Request Proposal Changes
                                </a>
                            </div>
                        <?php endif; ?>

                        <!-- Proposal Approved: Direct Task Management Enablement -->
                        <div class="alert alert-success border d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 shadow-sm">
                            <div>
                                <h6 class="fw-bold mb-1"><i class="bi bi-check-circle-fill me-2 text-success"></i> Project Proposal Approved &mdash; Project Tasks Active</h6>
                                <p class="small mb-0">Your Primary Supervisor has approved your FYP proposal. Project task management and weekly reporting are now active. Group Leaders can add tasks directly, select the desired project week, and assign deliverables to team members.</p>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <?php if ($isLeader): ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-success fw-bold px-3 py-2 text-nowrap shadow-sm">
                                        <i class="bi bi-kanban-fill me-1"></i> Manage Project Tasks
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-success fw-bold px-3 py-2 text-nowrap shadow-sm">
                                        <i class="bi bi-list-task me-1"></i> My Assigned Tasks
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-success fw-semibold px-3 py-2 text-nowrap">
                                    <i class="bi bi-pencil-square me-1"></i> Submit Weekly Progress
                                </a>
                            </div>
                        </div>

                        <div class="p-4 bg-light rounded-3 border mb-3">
                            <h4 class="fw-bold text-dark mb-3"><?php echo htmlspecialchars($currentVersion['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                            
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">1. Introduction:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['introduction'] ?? ($currentVersion['description'] ?? ($currentVersion['summary'] ?? 'N/A'))); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">2. Problem Statement:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['problem_statement'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">3. Objective:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['objective'] ?? ($currentVersion['objectives'] ?? 'N/A')); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">4. Scope:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['scope'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">5. Methodology:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['methodology'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">6. Resources:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['resources'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block mb-1">7. Project Timeline &amp; Weekly Plan:</span>
                                <?php 
                                $vTimeline2 = \App\Services\PlanningService::formatTimelineForDisplay($currentVersion['project_timeline'] ?? '');
                                ?>
                                <?php if (!empty($vTimeline2['is_structured'])): ?>
                                    <div class="p-3 bg-light rounded border text-dark">
                                        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                            <span class="fw-bold text-primary"><i class="bi bi-calendar3 me-1"></i> Approved Project Duration</span>
                                            <span class="badge bg-primary text-white"><?php echo (int)$vTimeline2['duration_weeks']; ?> Weeks</span>
                                        </div>
                                        <div class="d-flex flex-column gap-2">
                                            <?php foreach ($vTimeline2['weeks'] as $vw): ?>
                                                <?php $isFinalW = ((int)$vw['week_number'] === (int)$vTimeline2['duration_weeks']); ?>
                                                <div class="card border <?php echo $isFinalW ? 'border-primary-subtle bg-primary-subtle bg-opacity-10' : 'border-secondary-subtle bg-white'; ?> shadow-none">
                                                    <div class="card-header py-1 px-3 d-flex justify-content-between align-items-center <?php echo $isFinalW ? 'bg-primary-subtle text-primary-emphasis' : 'bg-light text-secondary'; ?> small fw-bold">
                                                        <span>Week <?php echo (int)$vw['week_number']; ?></span>
                                                        <?php if ($isFinalW): ?>
                                                            <span class="badge bg-primary text-white" style="font-size: 0.65rem;">Final Milestone</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="card-body p-2 px-3 small">
                                                        <?php if (empty($vw['tasks'])): ?>
                                                            <div class="text-muted fst-italic">No tasks listed for this week.</div>
                                                        <?php else: ?>
                                                            <ul class="list-unstyled mb-0">
                                                                <?php foreach ($vw['tasks'] as $vt): ?>
                                                                    <li class="mb-2 pb-1 border-bottom border-light last-border-0">
                                                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($vt['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                                                        <?php if (!empty($vt['description'])): ?>
                                                                            <div class="text-secondary mt-1"><?php echo htmlspecialchars($vt['description'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                                        <?php endif; ?>
                                                                        <?php if (!empty($vt['expected_deliverable'])): ?>
                                                                            <div class="text-primary mt-1 small">
                                                                                <i class="bi bi-box-seam me-1"></i><strong>Deliverable:</strong> <?php echo htmlspecialchars($vt['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    </li>
                                                                <?php endforeach; ?>
                                                            </ul>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['project_timeline'] ?? 'N/A'); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">8. Estimated Budget:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['estimated_budget'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="mb-3">
                                <span class="fw-bold text-dark d-block">9. Conclusion:</span>
                                <div class="text-secondary mt-1" style="white-space: pre-wrap;"><?php echo \App\Services\ProposalService::renderSpecContent($currentVersion['conclusion'] ?? 'N/A'); ?></div>
                            </div>

                            <?php if (!empty($currentVersion['technologies']) || !empty($currentVersion['expected_outcomes']) || !empty($currentVersion['additional_notes'])): ?>
                                <div class="mt-4 pt-3 border-top">
                                    <span class="small fw-bold text-muted text-uppercase d-block mb-2">Historical Submission Records (Legacy Fields)</span>
                                    <?php if (!empty($currentVersion['technologies'])): ?>
                                        <div class="mb-2 small"><strong>Technologies & Tools:</strong> <span class="text-secondary"><?php echo htmlspecialchars($currentVersion['technologies'], ENT_QUOTES, 'UTF-8'); ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($currentVersion['expected_outcomes'])): ?>
                                        <div class="mb-2 small"><strong>Expected Outcomes:</strong> <span class="text-secondary"><?php echo nl2br(htmlspecialchars($currentVersion['expected_outcomes'], ENT_QUOTES, 'UTF-8')); ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($currentVersion['additional_notes'])): ?>
                                        <div class="mb-2 small"><strong>Additional Notes:</strong> <span class="text-secondary"><?php echo nl2br(htmlspecialchars($currentVersion['additional_notes'], ENT_QUOTES, 'UTF-8')); ?></span></div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($isLeader && !empty($latestReview['feedback_text'])): ?>
                                <div class="p-3 bg-white rounded-3 border border-success-subtle mb-3">
                                    <span class="small fw-bold text-success text-uppercase">Supervisor Feedback</span>
                                    <p class="small text-dark mb-0 mt-1"><?php echo nl2br(htmlspecialchars($latestReview['feedback_text'], ENT_QUOTES, 'UTF-8')); ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="d-flex flex-wrap gap-2 pt-3 border-top mt-3">
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/proposals/versions/' . (int)($currentVersion['id'] ?? ($currentVersion['version_id'] ?? 0)) . '/preview', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-file-earmark-pdf me-1"></i> View Approved PDF
                                </a>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/proposals/versions/' . (int)($currentVersion['id'] ?? ($currentVersion['version_id'] ?? 0)) . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-success btn-sm">
                                    <i class="bi bi-download me-1"></i> Download Approved PDF
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- 4. Version History Table -->
                    <?php if (!empty($history)): ?>
                        <div class="mt-4 pt-4 border-top">
                            <h6 class="fw-bold text-dark mb-3">Proposal Version History (<?php echo count($history); ?>)</h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle border mb-0">
                                    <thead class="table-light small text-secondary">
                                        <tr>
                                            <th>Version</th>
                                            <th>Submitted At</th>
                                            <th>Submitted By</th>
                                            <th>Status</th>
                                            <?php if ($canManage): ?>
                                                <th>Feedback</th>
                                            <?php endif; ?>
                                            <th class="text-end">Document</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $h): ?>
                                            <tr>
                                                <td>
                                                    <span class="badge bg-secondary">v<?php echo (int)$h['version_no']; ?></span>
                                                </td>
                                                <?php 
                                                $hSubAt = $h['submitted_at'] ?? '';
                                                if (!empty($hSubAt)) {
                                                    $hTs = strtotime($hSubAt);
                                                    if (date('Y-m-d', $hTs) === '2026-10-29' && (int)date('H', $hTs) >= 18) {
                                                        $hTs += 12 * 3600;
                                                    }
                                                    $hDisplay = date('M d, Y h:i A', $hTs);
                                                } else {
                                                    $hDisplay = 'N/A';
                                                }
                                                ?>
                                                <td class="small"><?php echo htmlspecialchars($hDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td class="small"><?php echo htmlspecialchars($h['submitted_by'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td>
                                                    <?php
                                                    echo match ($h['status']) {
                                                        'approved' => '<span class="badge bg-success-subtle text-success border border-success-subtle small">Approved</span>',
                                                        'rejected' => '<span class="badge bg-danger-subtle text-danger border border-danger-subtle small">Rejected</span>',
                                                        'draft' => '<span class="badge bg-secondary-subtle text-secondary border small">Draft</span>',
                                                        default => '<span class="badge bg-warning-subtle text-warning small">Pending</span>'
                                                    };
                                                    ?>
                                                </td>
                                                <?php if ($canManage): ?>
                                                    <td class="small text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($h['feedback_text'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($h['feedback_text'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                                                    </td>
                                                <?php endif; ?>
                                                <td class="text-end">
                                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/proposals/versions/' . (int)$h['id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Download version PDF">
                                                        <i class="bi bi-download me-1"></i> PDF
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
                </div>
            </section>
        <?php endif; ?>

<!-- Optional Catalog-Only Student Widgets (Added via "Add Widget") -->
<?php if ($hasGroupBool || $isSolo): ?>
<section class="gt-dash-widget gt-dash-span-6" data-gt-widget="stu_chart_weekly_progress" hidden>
    <div class="gt-dash-widget-body">
        <div class="gt-card p-3 p-md-4 border shadow-sm bg-white h-100">
            <div class="gt-card-header d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-dark"><i class="bi bi-graph-up-arrow text-primary me-1"></i> Weekly Progress Chart</span>
                <span class="badge bg-primary-subtle text-primary">Deliverables</span>
            </div>
            <div class="gt-dash-chart-box" style="height: 240px;">
                <canvas id="stuChartWeeklyProgress" data-gt-chart-canvas></canvas>
                <div class="gt-dash-chart-empty d-none">
                    <i class="bi bi-graph-up fs-3 text-secondary opacity-50 mb-1"></i>
                    <span class="small text-muted gt-dash-chart-empty-text">No weekly progress recorded yet.</span>
                </div>
                <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($stuSpecWeeklyProgress, $stuJsonFlags); ?></script>
            </div>
        </div>
    </div>
</section>

<section class="gt-dash-widget gt-dash-span-6" data-gt-widget="stu_chart_task_breakdown" hidden>
    <div class="gt-dash-widget-body">
        <div class="gt-card p-3 p-md-4 border shadow-sm bg-white h-100">
            <div class="gt-card-header d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-dark"><i class="bi bi-pie-chart-fill text-success me-1"></i> Project Task Status</span>
                <span class="badge bg-success-subtle text-success">Breakdown</span>
            </div>
            <div class="gt-dash-chart-box" style="height: 240px;">
                <canvas id="stuChartTaskBreakdown" data-gt-chart-canvas></canvas>
                <div class="gt-dash-chart-empty d-none">
                    <i class="bi bi-pie-chart fs-3 text-secondary opacity-50 mb-1"></i>
                    <span class="small text-muted gt-dash-chart-empty-text">No tasks assigned yet.</span>
                </div>
                <script type="application/json" class="gt-dash-chart-spec"><?php echo json_encode($stuSpecTaskBreakdown, $stuJsonFlags); ?></script>
            </div>
        </div>
    </div>
</section>

<section class="gt-dash-widget gt-dash-span-6" data-gt-widget="stu_widget_deadlines" hidden>
    <div class="gt-dash-widget-body">
        <div class="gt-card p-3 p-md-4 border shadow-sm bg-white h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-dark"><i class="bi bi-calendar-check text-danger me-2"></i>Upcoming Task Deadlines</span>
                <?php if ($isProposalApproved): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-xs btn-outline-primary"><i class="bi bi-list-check me-1" aria-hidden="true"></i>All Tasks &rarr;</a>
                <?php endif; ?>
            </div>
            <?php if (empty($upcomingDeadlines)): ?>
                <div class="text-center py-4 text-muted small">
                    <i class="bi bi-calendar-check fs-4 d-block mb-1 opacity-50"></i>
                    <?php if (!empty($proposalDeadline['has_deadline']) && !$isProposalApproved && !empty($proposalDeadline['deadline_at'])): ?>
                        Next milestone: <strong>Proposal Deadline</strong> (<?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($proposalDeadline['deadline_at'])), ENT_QUOTES, 'UTF-8'); ?>)
                    <?php else: ?>
                        No pending task deadlines scheduled for your account.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush small">
                    <?php foreach (array_slice($upcomingDeadlines, 0, 5) as $ud): ?>
                        <?php $udDue = $ud['revision_due_at'] ?: $ud['due_at']; ?>
                        <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
                            <div class="min-w-0">
                                <div class="fw-semibold text-dark text-truncate"><?php echo htmlspecialchars($ud['title'] ?? 'Task', ENT_QUOTES, 'UTF-8'); ?></div>
                                <small class="text-muted">Week <?php echo (int)($ud['week_number'] ?? 1); ?> &bull; <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $ud['state'] ?? 'pending')), ENT_QUOTES, 'UTF-8'); ?></small>
                            </div>
                            <span class="badge <?php echo !empty($ud['is_overdue']) ? 'bg-danger' : 'bg-light text-dark border'; ?> flex-shrink-0">
                                <?php echo $udDue ? htmlspecialchars(date('M d', strtotime($udDue)), ENT_QUOTES, 'UTF-8') : 'TBD'; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="gt-dash-widget gt-dash-span-6" data-gt-widget="stu_widget_recent_feedback" hidden>
    <div class="gt-dash-widget-body">
        <div class="gt-card p-3 p-md-4 border shadow-sm bg-white h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-dark"><i class="bi bi-chat-square-quote text-primary me-2"></i>Recent Supervisor Feedback</span>
                <span class="badge bg-secondary-subtle text-secondary"><?php echo count($recentFeedback); ?> Reviews</span>
            </div>
            <?php if (empty($recentFeedback)): ?>
                <div class="text-center py-4 text-muted small">
                    <i class="bi bi-chat-square-text fs-4 d-block mb-1 opacity-50"></i>
                    No recent deliverable review comments yet.
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush small">
                    <?php foreach (array_slice($recentFeedback, 0, 4) as $rf): ?>
                        <div class="list-group-item px-0 py-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong class="text-dark text-truncate"><?php echo htmlspecialchars($rf['task_title'] ?? 'Deliverable', ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="badge <?php echo (($rf['decision'] ?? '') === 'approved') ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis'; ?>">
                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $rf['decision'] ?? 'reviewed')), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <p class="mb-0 text-secondary text-truncate"><?php echo htmlspecialchars($rf['feedback_text'] ?: 'Reviewed without written notes.', ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="gt-dash-widget gt-dash-span-6" data-gt-widget="stu_widget_notifications" hidden>
    <div class="gt-dash-widget-body">
        <div class="gt-card p-3 p-md-4 border shadow-sm bg-white h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-dark"><i class="bi bi-bell-fill text-primary me-2"></i>Recent Portal Notifications</span>
                <a href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-xs btn-outline-secondary"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>View All &rarr;</a>
            </div>
            <?php if (empty($notifications)): ?>
                <div class="text-center py-4 text-muted small">
                    <i class="bi bi-bell-slash fs-4 d-block mb-1 opacity-50"></i>
                    No notifications yet.
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush small">
                    <?php foreach (array_slice($notifications, 0, 5) as $sn): ?>
                        <div class="list-group-item px-0 py-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong class="text-dark text-truncate"><?php echo htmlspecialchars($sn['title'] ?? 'Update', ENT_QUOTES, 'UTF-8'); ?></strong>
                                <small class="text-muted flex-shrink-0 ms-2"><?php echo !empty($sn['created_at']) ? htmlspecialchars(date('M d, H:i', strtotime($sn['created_at'])), ENT_QUOTES, 'UTF-8') : ''; ?></small>
                            </div>
                            <p class="mb-0 text-secondary text-truncate"><?php echo htmlspecialchars($sn['body'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($isProposalApproved && ($hasGroupBool || $isSolo)): ?>
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_my_tasks" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-blue flex-shrink-0"><i class="bi bi-check2-circle"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">My Tasks</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;">View &amp; submit deliverables</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>
<?php endif; ?>

<?php if ($canManage && $isProposalApproved): ?>
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_task_board" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-indigo flex-shrink-0"><i class="bi bi-kanban-fill"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">Manage Task Board</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;">Schedule weekly milestones</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>
<?php endif; ?>

<?php if ($isProposalApproved && ($hasGroupBool || $isSolo)): ?>
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_weekly_reports" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-amber flex-shrink-0"><i class="bi bi-journal-text"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">Weekly Reports</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;">Submit weekly progress updates</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>
<?php endif; ?>

<?php if ($hasGroupBool && !$isSolo): ?>
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_group_chat" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/group/chat', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-blue flex-shrink-0"><i class="bi bi-chat-dots-fill"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">Group Chat</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;"><?php echo (int)($unreadCounts['group_chat'] ?? 0); ?> unread messages</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>
<?php endif; ?>

<?php if ($canManage && ($hasGroupBool || $isSolo)): ?>
<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_supervisor_messages" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/supervisor/messages', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-teal flex-shrink-0"><i class="bi bi-chat-left-text-fill"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">Supervisor Messages</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;">Direct faculty consultation</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>
<?php endif; ?>

<section class="gt-dash-widget gt-dash-span-6" data-gt-widget="stu_widget_upcoming_meetings" hidden>
    <div class="gt-dash-widget-body">
        <div class="gt-card p-3 p-md-4 border shadow-sm bg-white h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold text-dark"><i class="bi bi-camera-video-fill text-success me-2"></i>Upcoming FYP Meetings</span>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-xs btn-outline-success"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>View All &rarr;</a>
            </div>
            <?php if (empty($dashUpcomingMeetings)): ?>
                <div class="text-center py-4 text-muted small">
                    <i class="bi bi-calendar2-x fs-4 d-block mb-1 opacity-50"></i>
                    No upcoming meetings scheduled right now.
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush small">
                    <?php foreach ($dashUpcomingMeetings as $dm): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings/' . (int)$dm['id'], ENT_QUOTES, 'UTF-8'); ?>" class="list-group-item list-group-item-action px-0 py-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong class="text-dark text-truncate"><?php echo htmlspecialchars($dm['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="badge bg-info-subtle text-info-emphasis border"><?php echo htmlspecialchars(ucfirst((string)$dm['meeting_type']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="text-muted text-truncate">
                                <?php echo htmlspecialchars($dm['date_formatted'] . ' · ' . $dm['start_time_formatted'] . ' (PKT) · ' . $dm['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_meetings" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-green flex-shrink-0"><i class="bi bi-camera-video-fill"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">FYP Meetings</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;"><?php echo count($dashUpcomingMeetings); ?> upcoming</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>

<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_announcements" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-amber flex-shrink-0"><i class="bi bi-megaphone-fill"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">Announcements</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;"><?php echo (int)$dashUnreadBroadcasts; ?> unread notices</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>

<section class="gt-dash-widget gt-dash-span-3" data-gt-widget="stu_qa_view_progress" hidden>
    <div class="gt-dash-widget-body">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/progress', ENT_QUOTES, 'UTF-8'); ?>" class="gt-dash-qa-single-card">
            <span class="gt-qa-icon gt-qa-icon-teal flex-shrink-0"><i class="bi bi-graph-up"></i></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">Progress Analytics</div>
                <div class="text-muted text-truncate" style="font-size:0.75rem;">View velocity &amp; completion</div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</section>

</div><!-- /#gtDashGrid -->

<!-- Modal: Request Custom Skill (Student) -->
<div class="modal fade" id="requestCustomSkillModal" tabindex="-1" aria-labelledby="requestCustomSkillModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?php echo htmlspecialchars($baseUrl . '/student/skills/custom', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
            <?php echo Csrf::field(); ?>
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="requestCustomSkillModalLabel">
                    <i class="bi bi-patch-question-fill text-primary"></i>
                    <span>Request Custom Technical Skill</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary mb-3">
                    Submit a technical skill not currently listed in the catalog. Once approved by FYP Administrators, it will be added to your profile.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Skill Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="skill_name" placeholder="e.g. FastAPI, Tailwind, Swift, PyTorch" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Domain Category</label>
                    <select class="form-select form-select-sm" name="category">
                        <option value="Programming Languages">Programming Languages</option>
                        <option value="Web & Full Stack">Web & Full Stack</option>
                        <option value="Mobile Development">Mobile Development</option>
                        <option value="AI, ML & Data Science">AI, ML & Data Science</option>
                        <option value="Database & Cloud">Database & Cloud</option>
                        <option value="Cyber Security & Networking">Cyber Security & Networking</option>
                        <option value="UI/UX & Design">UI/UX & Design</option>
                        <option value="DevOps & Tools">DevOps & Tools</option>
                        <option value="Other" selected>Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Your Self-Assessed Proficiency</label>
                    <select class="form-select form-select-sm" name="proficiency">
                        <option value="beginner">Beginner</option>
                        <option value="intermediate" selected>Intermediate</option>
                        <option value="advanced">Advanced</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light btn-sm border gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-medium">
                    <i class="bi bi-send-check me-1"></i> Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<?php if (($isLeader || $isSolo) && !empty($group)): ?>
<!-- Modal: Group Leader Request Group Change -->
<div class="modal fade text-start" id="requestGroupChangeModal" tabindex="-1" aria-labelledby="requestGroupChangeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="<?php echo htmlspecialchars($baseUrl . '/student/group/request-change', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content shadow border-0" id="leaderGroupChangeForm" data-confirm="Are you sure you want to submit this group change request to your supervisor?">
            <?php echo Csrf::field(); ?>
            <div class="modal-header bg-warning text-dark py-3">
                <h5 class="modal-title fw-bold" id="requestGroupChangeModalLabel">
                    <i class="bi bi-people-fill me-2"></i> Request Group Change
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 border mb-3">
                    <div class="row g-2 small">
                        <div class="col-sm-6">
                            <span class="text-secondary">FYP Group:</span> <strong><?php echo htmlspecialchars($group['group_name']); ?></strong> (<code><?php echo htmlspecialchars($group['group_code']); ?></code>)
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary">Assigned Supervisor:</span> <strong><?php echo htmlspecialchars($group['supervisor_name'] ?? 'Supervisor'); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="leader_change_type" class="form-label fw-bold text-dark">
                        Select Change Action <span class="text-danger">*</span>
                    </label>
                    <select class="form-select form-select-lg" id="leader_change_type" name="request_type" required onchange="handleLeaderChangeType(this.value)">
                        <option value="">-- Choose One Option --</option>
                        <option value="add_member">1. Add Member</option>
                        <option value="remove_member">2. Remove Member</option>
                        <option value="exchange_member">3. Exchange Member</option>
                        <option value="other">4. Other</option>
                    </select>
                    <div class="form-text small">Select what type of group membership modification you wish to request.</div>
                </div>

                <!-- Dynamic Field 1: Add Member Details -->
                <div class="mb-3" id="field_add_member" style="display: none;">
                    <?php if (!empty($availableClassStudents)): ?>
                        <label for="add_member_select" class="form-label fw-semibold text-dark">
                            Select Enrolled Class Peer <span class="text-danger">*</span>
                        </label>
                        <select class="form-select mb-2" id="add_member_select" name="add_target_student_id" onchange="handleAddMemberSelect(this.value)">
                            <option value="">-- Choose Class Student to Add --</option>
                            <?php foreach ($availableClassStudents as $cs): ?>
                                <option value="<?php echo (int)$cs['id']; ?>" data-name="<?php echo htmlspecialchars($cs['name']); ?>" data-roll="<?php echo htmlspecialchars($cs['roll_no'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($cs['name'] . (!empty($cs['roll_no']) ? ' (' . $cs['roll_no'] . ')' : '')); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="0">-- Enter Student Details Manually --</option>
                        </select>
                    <?php endif; ?>
                    <div id="add_member_manual_group" style="<?php echo !empty($availableClassStudents) ? 'display: none;' : ''; ?>">
                        <label for="add_member_details" class="form-label fw-semibold text-dark">
                            Candidate Student Details to Add <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="add_member_details" name="candidate_info" placeholder="Enter student's Roll Number, Full Name, or Email...">
                        <div class="form-text small">The student must be enrolled in the same class and not active in another group.</div>
                    </div>
                </div>

                <!-- Dynamic Field 2: Remove Member Selection -->
                <div class="mb-3" id="field_remove_member" style="display: none;">
                    <label for="remove_target_student" class="form-label fw-semibold text-dark">
                        Select Member to Remove <span class="text-danger">*</span>
                    </label>
                    <select class="form-select" id="remove_target_student" name="remove_target_student_id">
                        <option value="">-- Choose Group Member --</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo (int)$m['student_id']; ?>">
                                <?php echo htmlspecialchars($m['student_name'] . ' (Roll No: ' . $m['roll_no'] . ')'); ?>
                                <?php if ((int)$m['student_id'] === (int)$user['id']): ?>
                                    (You - Group Leader)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text small">Select which team member you are requesting to remove from this group.</div>
                </div>

                <!-- Dynamic Field 3: Exchange Member Details -->
                <div class="mb-3" id="field_exchange_member" style="display: none;">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="exchange_outgoing_student" class="form-label fw-semibold text-dark">
                                Current Member to Release <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="exchange_outgoing_student" name="exchange_outgoing_id">
                                <option value="">-- Choose Member to Release --</option>
                                <?php foreach ($members as $m): ?>
                                    <option value="<?php echo (int)$m['student_id']; ?>">
                                        <?php echo htmlspecialchars($m['student_name'] . ' (' . $m['roll_no'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="exchange_incoming_student" class="form-label fw-semibold text-dark">
                                Incoming Replacement Student <span class="text-danger">*</span>
                            </label>
                            <?php if (!empty($availableClassStudents)): ?>
                                <select class="form-select mb-2" id="exchange_incoming_select" name="exchange_incoming_id" onchange="handleExchangeIncomingSelect(this.value)">
                                    <option value="">-- Choose Class Student to Add --</option>
                                    <?php foreach ($availableClassStudents as $cs): ?>
                                        <option value="<?php echo (int)$cs['id']; ?>">
                                            <?php echo htmlspecialchars($cs['name'] . (!empty($cs['roll_no']) ? ' (' . $cs['roll_no'] . ')' : '')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="0">-- Enter Replacement Details Manually --</option>
                                </select>
                            <?php endif; ?>
                            <div id="exchange_incoming_manual_group" style="<?php echo !empty($availableClassStudents) ? 'display: none;' : ''; ?>">
                                <input type="text" class="form-control" id="exchange_incoming_student" name="exchange_incoming_info" placeholder="Enter Roll Number / Name of replacement student...">
                            </div>
                        </div>
                    </div>
                    <div class="form-text small mt-1">Specify both the member to be replaced and the proposed replacement student.</div>
                </div>

                <!-- Dynamic Info for Other -->
                <div class="alert alert-light border border-warning-subtle mb-3" id="field_other_info" style="display: none;">
                    <div class="d-flex align-items-start gap-2">
                        <i class="bi bi-info-circle-fill text-warning fs-5 flex-shrink-0 mt-1"></i>
                        <div class="small">
                            <strong>Detailed Justification Required:</strong> You have selected <em>Other</em>. Please clearly describe your specific group change request in the reason field below. A written reason is compulsory for this option.
                        </div>
                    </div>
                </div>

                <!-- Reason Field (Compulsory for Other, Optional for first 3) -->
                <div class="mb-3">
                    <label for="leader_change_reason" class="form-label fw-bold text-dark" id="leader_reason_label">
                        Reason / Explanation <span class="text-muted fw-normal" id="leader_reason_required_badge">(Optional)</span>
                    </label>
                    <textarea class="form-control" id="leader_change_reason" name="reason" rows="4" placeholder="Explain the rationale or background for this request..."></textarea>
                    <div class="form-text small" id="leader_reason_help">
                        Reason is optional for Add, Remove, and Exchange Member requests.
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                <button type="submit" class="btn btn-warning fw-bold text-dark px-4 shadow-sm" id="btn_submit_group_change">
                    <i class="bi bi-send-fill me-1"></i> Submit Request to Supervisor
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Group Leader Request Group Name Change -->
<div class="modal fade text-start" id="requestGroupNameChangeModal" tabindex="-1" aria-labelledby="requestGroupNameChangeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?php echo htmlspecialchars($baseUrl . '/student/group/rename-request', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content shadow border-0" id="leaderGroupNameChangeForm" data-confirm="Are you sure you want to request an official group name change?">
            <?php echo Csrf::field(); ?>
            <input type="hidden" name="group_id" value="<?php echo (int)($group['group_id'] ?? 0); ?>">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="requestGroupNameChangeModalLabel">
                    <i class="bi bi-pencil-square me-2"></i> Request Group Name Change
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div id="renameModalAlert" class="alert alert-danger d-none py-2 mb-3 small"></div>

                <div class="mb-3">
                    <label class="form-label fw-bold text-dark small">Current Group Name</label>
                    <input type="text" class="form-control bg-light text-secondary fw-semibold" value="<?php echo htmlspecialchars($group['group_name']); ?>" readonly disabled>
                    <div class="form-text small">FYP Group Code: <code><?php echo htmlspecialchars($group['group_code']); ?></code> (will remain unchanged)</div>
                </div>

                <div class="mb-3">
                    <label for="new_group_name_input" class="form-label fw-bold text-dark small">
                        New Group Name <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control" id="new_group_name_input" name="new_name" required maxlength="255" placeholder="e.g. GradTrack Development Team">
                    <div class="form-text small">Enter your proposed FYP group name (maximum 255 characters).</div>
                </div>

                <div class="mb-3">
                    <label for="group_rename_reason_input" class="form-label fw-bold text-dark small">
                        Reason for Name Change <span class="text-danger">*</span>
                    </label>
                    <textarea class="form-control" id="group_rename_reason_input" name="reason" rows="3" required placeholder="Explain why your group wants to update its name..."></textarea>
                    <div class="form-text small">A meaningful explanation is required for Primary Supervisor review.</div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Cancel" aria-label="Cancel"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold shadow-sm" id="btnSubmitRenameRequest">
                    <i class="bi bi-send-fill me-1"></i> Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($groupRenameHistory)): ?>
<!-- Modal: Group Rename History -->
<div class="modal fade text-start" id="groupRenameHistoryModal" tabindex="-1" aria-labelledby="groupRenameHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold" id="groupRenameHistoryModalLabel">
                    <i class="bi bi-clock-history me-2"></i> Group Name Change History
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle border mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Previous Name</th>
                                <th>New Name</th>
                                <th>Changed By</th>
                                <th>Reason</th>
                                <th>Date (UTC)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($groupRenameHistory as $rh): ?>
                                <tr>
                                    <td class="text-muted"><del><?php echo htmlspecialchars($rh['old_name']); ?></del></td>
                                    <td class="fw-bold text-primary"><?php echo htmlspecialchars($rh['new_name']); ?></td>
                                    <td>
                                        <span class="small fw-semibold"><?php echo htmlspecialchars($rh['changer_name']); ?></span>
                                        <span class="badge bg-secondary-subtle text-secondary border small ms-1"><?php echo ucfirst($rh['changed_by_role']); ?></span>
                                    </td>
                                    <td class="small text-secondary" style="max-width: 250px;"><?php echo htmlspecialchars($rh['reason']); ?></td>
                                    <td class="small font-monospace"><?php echo date('M d, Y h:i A', strtotime($rh['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
function handleLeaderChangeType(val) {
    const fAdd = document.getElementById('field_add_member');
    const fRemove = document.getElementById('field_remove_member');
    const fExchange = document.getElementById('field_exchange_member');
    const fOther = document.getElementById('field_other_info');
    
    const reasonInput = document.getElementById('leader_change_reason');
    const reqBadge = document.getElementById('leader_reason_required_badge');
    const helpText = document.getElementById('leader_reason_help');

    // Hide all dynamic fields first
    if (fAdd) fAdd.style.display = 'none';
    if (fRemove) fRemove.style.display = 'none';
    if (fExchange) fExchange.style.display = 'none';
    if (fOther) fOther.style.display = 'none';

    // Reset required and disabled attributes on conditional target inputs
    const addSel = document.getElementById('add_member_select');
    const addInput = document.getElementById('add_member_details');
    const removeSelect = document.getElementById('remove_target_student');
    const exchangeSelect = document.getElementById('exchange_outgoing_student');
    const exchangeIncSelect = document.getElementById('exchange_incoming_select');
    const exchangeInput = document.getElementById('exchange_incoming_student');

    if (addSel) { addSel.required = false; addSel.disabled = (val !== 'add_member'); }
    if (addInput) { addInput.required = false; addInput.disabled = (val !== 'add_member'); }
    if (removeSelect) { removeSelect.required = false; removeSelect.disabled = (val !== 'remove_member'); }
    if (exchangeSelect) { exchangeSelect.required = false; exchangeSelect.disabled = (val !== 'exchange_member'); }
    if (exchangeIncSelect) { exchangeIncSelect.required = false; exchangeIncSelect.disabled = (val !== 'exchange_member'); }
    if (exchangeInput) { exchangeInput.required = false; exchangeInput.disabled = (val !== 'exchange_member'); }

    if (val === 'add_member') {
        if (fAdd) fAdd.style.display = 'block';
        if (addSel) {
            addSel.required = true;
            if (addSel.value === '0' || addSel.value === '') {
                if (addInput) addInput.required = (addSel.value === '0');
            }
        } else if (addInput) {
            addInput.required = true;
        }
        reasonInput.required = false;
        reqBadge.className = 'text-muted fw-normal';
        reqBadge.textContent = '(Optional)';
        helpText.className = 'form-text small text-muted';
        helpText.textContent = 'Reason is optional for Add Member requests.';
    } else if (val === 'remove_member') {
        if (fRemove) fRemove.style.display = 'block';
        if (removeSelect) removeSelect.required = true;
        reasonInput.required = false;
        reqBadge.className = 'text-muted fw-normal';
        reqBadge.textContent = '(Optional)';
        helpText.className = 'form-text small text-muted';
        helpText.textContent = 'Reason is optional for Remove Member requests.';
    } else if (val === 'exchange_member') {
        if (fExchange) fExchange.style.display = 'block';
        if (exchangeSelect) exchangeSelect.required = true;
        if (exchangeIncSelect) {
            exchangeIncSelect.required = true;
            if (exchangeInput) exchangeInput.required = (exchangeIncSelect.value === '0');
        } else if (exchangeInput) {
            exchangeInput.required = true;
        }
        reasonInput.required = false;
        reqBadge.className = 'text-muted fw-normal';
        reqBadge.textContent = '(Optional)';
        helpText.className = 'form-text small text-muted';
        helpText.textContent = 'Reason is optional for Exchange Member requests.';
    } else if (val === 'other') {
        if (fOther) fOther.style.display = 'block';
        reasonInput.required = true;
        reqBadge.className = 'text-danger fw-bold';
        reqBadge.textContent = '* (Compulsory)';
        helpText.className = 'form-text small text-danger fw-semibold';
        helpText.textContent = 'A written explanation reason is compulsory when selecting Other.';
    } else {
        reasonInput.required = false;
        reqBadge.className = 'text-muted fw-normal';
        reqBadge.textContent = '(Optional)';
        helpText.className = 'form-text small text-muted';
        helpText.textContent = 'Reason is optional for the first 3 options, compulsory for Other.';
    }
}

function handleAddMemberSelect(val) {
    const manualGroup = document.getElementById('add_member_manual_group');
    const addInput = document.getElementById('add_member_details');
    if (!manualGroup) return;
    if (val === '0' || val === '') {
        manualGroup.style.display = (val === '0') ? 'block' : 'none';
        if (addInput) {
            addInput.required = (val === '0');
            if (val === '0') addInput.focus();
            else addInput.value = '';
        }
    } else {
        manualGroup.style.display = 'none';
        if (addInput) {
            addInput.required = false;
            addInput.value = '';
        }
    }
}

function handleExchangeIncomingSelect(val) {
    const manualGroup = document.getElementById('exchange_incoming_manual_group');
    const excInput = document.getElementById('exchange_incoming_student');
    if (!manualGroup) return;
    if (val === '0') {
        manualGroup.style.display = 'block';
        if (excInput) {
            excInput.required = true;
            excInput.focus();
        }
    } else {
        manualGroup.style.display = 'none';
        if (excInput) {
            excInput.required = false;
            excInput.value = '';
        }
    }
}

function showSelectedProposalPdf(formId, fileInput) {
    const selectedEl = document.getElementById('pdfSelectedFile_' + formId);
    if (!selectedEl || !fileInput) return;
    if (!fileInput.files || !fileInput.files[0]) {
        selectedEl.classList.add('d-none');
        selectedEl.textContent = '';
        return;
    }
    const file = fileInput.files[0];
    if (file.size > 10 * 1024 * 1024) {
        selectedEl.className = 'small text-danger fw-semibold mt-2';
        selectedEl.textContent = 'Selected PDF exceeds the 10 MB maximum file size limit.';
        fileInput.value = '';
        return;
    }
    selectedEl.className = 'small text-primary fw-semibold mt-2';
    selectedEl.textContent = 'Selected PDF: ' + file.name + ' (' + Math.max(1, Math.round(file.size / 1024)) + ' KB)';
}

function handleSaveDraft(formId) {
    const form = document.getElementById(formId);
    if (!form) return;

    const titleInput = form.querySelector('input[name="title"]');
    if (!titleInput || !titleInput.value.trim()) {
        window.showGradTrackToast('Please enter at least a Project Title to save as a draft.', 'warning');
        if (titleInput) titleInput.focus();
        return;
    }

    const draftInput = form.querySelector('input[name="is_draft"]');
    if (draftInput) draftInput.value = '1';

    const btn = form.querySelector('#btnSaveDraft') || form.querySelector('button[value="draft"]');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving Draft...';
    }

    const formData = new FormData(form);
    formData.set('is_draft', '1');
    formData.set('action', 'draft');

    fetch(form.action, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
        if (data.success) {
            let alertBox = document.getElementById('draftSaveAlert') || document.getElementById('draftSaveAlertResubmit');
            if (alertBox) {
                alertBox.classList.remove('d-none');
                const msgSpan = alertBox.querySelector('span');
                if (msgSpan) msgSpan.textContent = data.message || 'Proposal draft saved successfully.';
                alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            } else {
                window.showGradTrackToast(data.message || 'Proposal draft saved successfully.', 'success');
            }
        } else {
            window.showGradTrackToast('Draft Save Error: ' + (data.error || 'Could not save draft.'), 'error');
        }
    })
    .catch(err => {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
        form.submit();
    });
}

// Proposal Deadline Real-time Countdown Timer
document.addEventListener('DOMContentLoaded', function() {
    const cdWidget = document.getElementById('proposalCountdownWidget');
    if (cdWidget) {
        const deadlineIso = cdWidget.getAttribute('data-deadline-iso');
        if (deadlineIso) {
            const targetDate = new Date(deadlineIso).getTime();
            function updateCd() {
                const now = new Date().getTime();
                const distance = targetDate - now;
                if (distance <= 0) {
                    const daysEl = document.getElementById('cdDays');
                    const hrsEl = document.getElementById('cdHours');
                    const minsEl = document.getElementById('cdMins');
                    const secsEl = document.getElementById('cdSecs');
                    if (daysEl) daysEl.textContent = '00';
                    if (hrsEl) hrsEl.textContent = '00';
                    if (minsEl) minsEl.textContent = '00';
                    if (secsEl) secsEl.textContent = '00';
                    return;
                }
                const days = Math.floor(distance / (1000 * 60 * 60 * 24));
                const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);

                const daysEl = document.getElementById('cdDays');
                const hrsEl = document.getElementById('cdHours');
                const minsEl = document.getElementById('cdMins');
                const secsEl = document.getElementById('cdSecs');
                if (daysEl) daysEl.textContent = String(days).padStart(2, '0');
                if (hrsEl) hrsEl.textContent = String(hours).padStart(2, '0');
                if (minsEl) minsEl.textContent = String(minutes).padStart(2, '0');
                if (secsEl) secsEl.textContent = String(seconds).padStart(2, '0');
            }
            updateCd();
            setInterval(updateCd, 1000);
        }
    }
});
</script>
<?php endif; ?>
