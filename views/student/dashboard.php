<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = $user ?? [];
$student = $student ?? [];
$proposalData = $proposalData ?? [];
$proposalDeadline = $proposalDeadline ?? [];
$groupTaskProgress = $groupTaskProgress ?? [];
$reportingCalendar = $reportingCalendar ?? null;
$dashData = $dashData ?? [];
$unreadCounts = $unreadCounts ?? ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];

$group = $proposalData['group'] ?? null;
$members = is_array($proposalData['members'] ?? null) ? $proposalData['members'] : [];
$memberCount = count($members);
$isSolo = !empty($proposalData['is_solo']) || ($group !== null && $memberCount === 1 && !empty($group['is_solo']));
$hasMultiGroup = !$isSolo && !empty($group) && $memberCount >= 2;
$isLeader = !$isSolo && !empty($proposalData['is_leader']);
$canManage = $isLeader || $isSolo;

// Student identity & academic context (dynamic DB records)
$studentName = trim((string)($user['name'] ?? 'Student'));
$roleBadgeText = $isSolo ? 'Solo Member' : ($isLeader ? 'Group Leader' : ($hasMultiGroup || !empty($group) ? 'Group Member' : 'Student'));

$programText = trim((string)($group['academic_program'] ?? $student['program'] ?? ''));
$sessionText = trim((string)($group['academic_session'] ?? $student['cohort_label'] ?? ''));
$deptText = trim((string)($student['department_name'] ?? $group['department_name'] ?? ''));
$metaParts = [];
if ($programText !== '') {
    $metaParts[] = $programText;
}
if ($sessionText !== '') {
    $metaParts[] = str_starts_with(strtolower($sessionText), 'session') ? $sessionText : ('Session ' . $sessionText);
}
if ($deptText !== '') {
    $metaParts[] = $deptText;
}
$metaLine = !empty($metaParts) ? implode(' · ', $metaParts) . '.' : 'Student Portal.';

// 1. Project / Proposal Status
$proposal = $proposalData['proposal'] ?? null;
$proposalStatus = strtolower((string)($proposal['status'] ?? 'not_submitted'));
$draftVersion = $proposalData['draft_version'] ?? null;
if ($proposalStatus === 'not_submitted' && !empty($draftVersion)) {
    $proposalStatus = 'draft';
}
$proposalApproved = ($proposalStatus === 'approved');

[$statusLabel, $statusSub, $wfBadgeClass] = match ($proposalStatus) {
    'approved'       => ['Approved', 'Proposal approved by supervisor', 'bg-success-subtle text-success'],
    'pending_review' => ['Under review', 'Awaiting supervisor decision', 'bg-warning-subtle text-warning-emphasis'],
    'rejected'       => ['Revision required', 'Update and resubmit proposal', 'bg-danger-subtle text-danger'],
    'draft'          => ['Draft', 'Draft saved, not yet submitted', 'bg-secondary-subtle text-secondary'],
    default          => ['Not submitted', 'Proposal pending submission', 'bg-primary-subtle text-primary'],
};

// 2. Current Week & Timeline state (never auto-creates or assumes a duration)
$hasTimeline = false;
$currentWeekVal = null;
$totalWeeksVal = 0;
if (is_array($reportingCalendar)) {
    $tw = (int)($reportingCalendar['total_weeks'] ?? $reportingCalendar['duration_weeks'] ?? 0);
    $cw = (int)($reportingCalendar['current_week'] ?? 0);
    if (!empty($reportingCalendar['is_configured']) || ($tw > 0 && !empty($reportingCalendar['start_date']))) {
        $hasTimeline = true;
        $totalWeeksVal = $tw;
        $currentWeekVal = $cw > 0 ? $cw : null;
    }
}

$weekDisplay = $hasTimeline && $currentWeekVal !== null
    ? ('Week ' . $currentWeekVal)
    : ($hasTimeline ? 'Configured' : 'Not set');
$weekSub = $hasTimeline
    ? ($totalWeeksVal > 0 ? ("of {$totalWeeksVal} weeks planned") : 'Timeline active')
    : 'Timeline not configured';

// 3. Overall Progress (existing calculation, distinguishes missing config from 0%)
$hasTasks = !empty($groupTaskProgress['has_tasks']) || ((int)($groupTaskProgress['total_tasks'] ?? 0) > 0);
$progressPct = (int)round((float)($groupTaskProgress['completion_percentage'] ?? 0));
if (!$hasTimeline && !$hasTasks) {
    $progressSub = 'Project not started';
} elseif (!$hasTasks) {
    $progressSub = 'No tasks assigned yet';
} else {
    $doneCnt = (int)($groupTaskProgress['completed_tasks'] ?? 0);
    $totCnt = (int)($groupTaskProgress['total_tasks'] ?? 0);
    $progressSub = "{$doneCnt} of {$totCnt} tasks done";
}

// 4. Next Deadline (uses current active proposal/resubmission deadline or task deadline; never invents dates)
$deadlineDisplay = 'Not set';
$deadlineSub = 'Awaiting supervisor';
$hasDeadline = !empty($proposalDeadline['has_deadline']) && !empty($proposalDeadline['deadline_iso']);
if ($hasDeadline && !$proposalApproved) {
    $dlTs = strtotime((string)$proposalDeadline['deadline_iso']);
    if ($dlTs !== false) {
        $deadlineDisplay = date('M d, Y', $dlTs);
        $dlType = ($proposalDeadline['deadline_type'] ?? '') === 'resubmission' ? 'Resubmission deadline' : 'Proposal deadline';
        $deadlineSub = !empty($proposalDeadline['is_expired']) ? ($dlType . ' expired') : $dlType;
    }
} elseif (!empty($dashData['upcoming_deadlines'][0]['due_at'])) {
    $nextTaskDl = $dashData['upcoming_deadlines'][0];
    $dlTs = strtotime((string)$nextTaskDl['due_at']);
    if ($dlTs !== false) {
        $deadlineDisplay = date('M d, Y', $dlTs);
        $deadlineSub = !empty($nextTaskDl['title']) ? mb_strimwidth((string)$nextTaskDl['title'], 0, 28, '...') : 'Upcoming task';
    }
}

// Workflow step states
$step1Active = !$proposalApproved;
$step2Unlocked = $proposalApproved;
$step2Done = $proposalApproved && $hasTimeline;
$step3Unlocked = $proposalApproved && $hasTimeline;

// Workspace destination routes & role-adapted labels
$proposalUrl = $baseUrl . '/student/proposal';
$projectUrl = $proposalApproved
    ? ($canManage ? ($baseUrl . '/student/tasks/manage') : ($baseUrl . '/student/tasks'))
    : ($baseUrl . '/student/project');
$groupUrl = $baseUrl . '/student/group';
$groupTitle = $isSolo ? 'Solo Details' : 'My Group';
$groupSub = $isSolo ? 'Class and supervisor details.' : 'Class, members and supervisor details.';

$commUrl = $baseUrl . '/student/messages';
$commSub = $isSolo
    ? 'Supervisor, announcements & meetings.'
    : ($isLeader
        ? 'Supervisor, group chat & meetings.'
        : 'Group chat, announcements & meetings.');
$unreadTotal = (int)($unreadCounts['total'] ?? 0);

$profileUrl = $baseUrl . '/student/profile';
$reportsUrl = $baseUrl . '/student/progress';
?>

<style>
/* Scoped styles for compact Student Dashboard (does not affect Admin or Supervisor portals) */
.gt-stu-v2-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}
.gt-stu-v2-kpi-link {
    text-decoration: none;
    color: inherit;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}
.gt-stu-v2-kpi-link:hover {
    border-color: #93c5fd;
    box-shadow: 0 6px 16px rgba(37, 99, 235, 0.08);
    transform: translateY(-1px);
    color: inherit;
}
.gt-stu-v2-icon {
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
.gt-stu-v2-tile {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 18px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    text-decoration: none;
    color: inherit;
    height: 100%;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}
.gt-stu-v2-tile:hover {
    border-color: #93c5fd;
    box-shadow: 0 6px 16px rgba(37, 99, 235, 0.08);
    transform: translateY(-1px);
    color: inherit;
}
.gt-stu-v2-tile-locked {
    background: #f8fafc;
}
.gt-stu-v2-tile-locked .gt-stu-v2-icon {
    background: #f1f5f9;
    color: #64748b;
}
.gt-stu-v2-kpi-val {
    font-size: 1.35rem;
    font-weight: 800;
    line-height: 1.15;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.gt-stu-v2-step-num {
    width: 32px;
    height: 32px;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.85rem;
    flex-shrink: 0;
}
.gt-stu-v2-step-line {
    flex: 1 1 36px;
    height: 1.5px;
    background: #e2e8f0;
    min-width: 24px;
}
.gt-stu-v2-step-line.done {
    background: #2563eb;
}

/* Scoped Student MOBILE Dashboard (< 768px) — Blue Welcome Panel with 2x2 White Cards inside */
.gt-stu-mob-dash {
    padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
    box-sizing: border-box;
}
.gt-stu-mob-dash * {
    box-sizing: border-box;
}
.gt-stu-mob-hero {
    background: linear-gradient(145deg, #1d4ed8 0%, #175cd3 55%, #1e40af 100%);
    border-radius: 18px;
    padding: 16px;
    color: #ffffff;
    box-shadow: 0 8px 20px rgba(29, 78, 216, 0.18);
}
.gt-stu-mob-pill {
    display: inline-flex;
    align-items: center;
    padding: 4px 11px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.28);
    color: #ffffff;
    font-size: 0.74rem;
    font-weight: 600;
    line-height: 1.25;
    max-width: 100%;
    overflow-wrap: anywhere;
}
.gt-stu-mob-greet {
    font-size: 1.25rem;
    font-weight: 800;
    line-height: 1.25;
    color: #ffffff;
    letter-spacing: -0.015em;
    overflow-wrap: anywhere;
}
.gt-stu-mob-sub {
    font-size: 0.84rem;
    color: rgba(255, 255, 255, 0.9);
    line-height: 1.35;
}
.gt-stu-mob-clock {
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.92);
    font-weight: 600;
}
.gt-stu-mob-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.gt-stu-mob-kpi {
    background: #ffffff;
    border-radius: 12px;
    padding: 11px 12px;
    text-decoration: none;
    display: block;
    min-width: 0;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
}
.gt-stu-mob-kpi-lbl {
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    color: #64748b;
    margin-bottom: 3px;
}
.gt-stu-mob-kpi-val {
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
    overflow-wrap: anywhere;
}
.gt-stu-mob-wf-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 16px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}
.gt-stu-mob-wf-list {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.gt-stu-mob-wf-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    position: relative;
    text-decoration: none;
    color: inherit;
    min-width: 0;
}
.gt-stu-mob-wf-item:not(:last-child)::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 32px;
    bottom: -14px;
    width: 1.5px;
    background: #e2e8f0;
}
.gt-stu-mob-wf-item.done-line:not(:last-child)::before {
    background: #2563eb;
}
.gt-stu-mob-ws-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.gt-stu-mob-ws-tile {
    display: flex;
    align-items: center;
    gap: 9px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 13px 12px;
    text-decoration: none;
    color: #0f172a;
    font-weight: 700;
    font-size: 0.88rem;
    min-width: 0;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
}
.gt-stu-mob-ws-tile i.gt-ws-ico {
    font-size: 1.15rem;
    color: #334155;
    flex-shrink: 0;
}
.gt-stu-mob-ws-tile span.gt-ws-lbl {
    min-width: 0;
    overflow-wrap: anywhere;
    line-height: 1.25;
}
</style>

<?php
$mobStatusColor = match ($proposalStatus) {
    'approved'       => '#15803d',
    'pending_review' => '#92400e',
    'rejected'       => '#b91c1c',
    'draft'          => '#475569',
    default          => '#0f172a',
};
$mobWfBadgeStyle = match ($proposalStatus) {
    'approved'       => 'background:#dcfce7;color:#166534;',
    'pending_review' => 'background:#fef3c7;color:#92400e;',
    'rejected'       => 'background:#fee2e2;color:#991b1b;',
    'draft'          => 'background:#e2e8f0;color:#334155;',
    default          => 'background:#dbeafe;color:#1e40af;',
};
$mobPktClockInitial = (new \DateTime('now', new \DateTimeZone('Asia/Karachi')))->format('g:i A');
$mobSessionDisplay = $sessionText !== '' ? (str_starts_with(strtolower($sessionText), 'session') ? $sessionText : ('Session ' . $sessionText)) : '';
$mobDeadlineUrl = ($hasDeadline && !$proposalApproved) ? $proposalUrl : ($baseUrl . '/student/tasks');
?>

<!-- STUDENT MOBILE DASHBOARD (< 768px) -->
<div class="d-md-none gt-stu-mob-dash">
    <h1 class="fw-bold text-dark mb-3" style="font-size: 1.4rem; letter-spacing: -0.02em;">Student Dashboard</h1>

    <!-- Rounded Blue Welcome Panel with 4 White Cards INSIDE (2x2) -->
    <div class="gt-stu-mob-hero mb-3">
        <!-- Row 1: Role & Session badges -->
        <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="gt-stu-mob-pill"><?php echo htmlspecialchars($roleBadgeText, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php if ($mobSessionDisplay !== ''): ?>
                <span class="gt-stu-mob-pill"><?php echo htmlspecialchars($mobSessionDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
        </div>

        <!-- Row 2: Department badge -->
        <?php if ($deptText !== ''): ?>
            <div class="mb-3">
                <span class="gt-stu-mob-pill"><?php echo htmlspecialchars($deptText, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Greeting & Supporting Text -->
        <div class="gt-stu-mob-greet mb-1">Hello, <?php echo htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?>!</div>
        <div class="gt-stu-mob-sub mb-2">Your project, progress and upcoming deadlines.</div>

        <!-- Live Local Time (Asia/Karachi PKT) -->
        <div class="gt-stu-mob-clock mb-3">
            Local Time: <span id="gtStuMobPktClock"><?php echo htmlspecialchars($mobPktClockInitial, ENT_QUOTES, 'UTF-8'); ?></span> (PKT)
        </div>

        <!-- 4 White Summary Cards INSIDE the Blue Panel (2x2 Grid) -->
        <div class="gt-stu-mob-kpi-grid">
            <a href="<?php echo htmlspecialchars($proposalUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-kpi">
                <div class="gt-stu-mob-kpi-lbl">Project Status</div>
                <div class="gt-stu-mob-kpi-val" style="color: <?php echo $mobStatusColor; ?>;"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></div>
            </a>
            <a href="<?php echo htmlspecialchars($projectUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-kpi">
                <div class="gt-stu-mob-kpi-lbl">Current Week</div>
                <div class="gt-stu-mob-kpi-val"><?php echo htmlspecialchars($weekDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
            </a>
            <a href="<?php echo htmlspecialchars($reportsUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-kpi">
                <div class="gt-stu-mob-kpi-lbl">Overall Progress</div>
                <div class="gt-stu-mob-kpi-val" style="color: #1d4ed8;"><?php echo $progressPct; ?>%</div>
            </a>
            <a href="<?php echo htmlspecialchars($mobDeadlineUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-kpi">
                <div class="gt-stu-mob-kpi-lbl">Next Deadline</div>
                <div class="gt-stu-mob-kpi-val"><?php echo htmlspecialchars($deadlineDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
            </a>
        </div>
    </div>

    <!-- Compact Project Workflow Card (Vertical Stepper) -->
    <div class="gt-stu-mob-wf-card mb-3">
        <div class="fw-bold text-dark mb-3" style="font-size: 1.05rem;">Project Workflow</div>
        <div class="gt-stu-mob-wf-list">
            <!-- 1. Proposal -->
            <a href="<?php echo htmlspecialchars($proposalUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-wf-item <?php echo $proposalApproved ? 'done-line' : ''; ?>">
                <span class="gt-stu-v2-step-num" style="background: <?php echo $proposalApproved ? '#10b981' : '#1d4ed8'; ?>; color: #ffffff;">
                    <?php echo $proposalApproved ? '<i class="bi bi-check-lg"></i>' : '1'; ?>
                </span>
                <div class="min-w-0">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="fw-bold" style="color: <?php echo $proposalApproved ? '#15803d' : '#1d4ed8'; ?>; font-size: 0.94rem;">Proposal</span>
                        <span class="badge rounded-pill px-2 py-1 fw-semibold" style="<?php echo $mobWfBadgeStyle; ?> font-size: 0.7rem;"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="text-secondary mt-1" style="font-size: 0.8rem;"><?php echo $proposalApproved ? 'Completed' : htmlspecialchars($statusSub, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </a>

            <!-- 2. Timeline -->
            <a href="<?php echo htmlspecialchars($projectUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-wf-item <?php echo $step2Done ? 'done-line' : ''; ?>">
                <span class="gt-stu-v2-step-num" style="background: <?php echo $step2Done ? '#10b981' : ($step2Unlocked ? '#1d4ed8' : '#cbd5e1'); ?>; color: #ffffff;">
                    <?php echo $step2Done ? '<i class="bi bi-check-lg"></i>' : '2'; ?>
                </span>
                <div class="min-w-0">
                    <div class="fw-bold <?php echo $step2Unlocked ? 'text-dark' : 'text-secondary'; ?>" style="font-size: 0.94rem;">
                        Timeline <?php if (!$step2Unlocked): ?><i class="bi bi-lock ms-1 text-secondary" style="font-size: 0.82rem;"></i><?php endif; ?>
                    </div>
                    <div class="text-secondary mt-1" style="font-size: 0.8rem;">
                        <?php echo $step2Done ? htmlspecialchars($totalWeeksVal > 0 ? "{$totalWeeksVal} weeks set" : 'Configured', ENT_QUOTES, 'UTF-8') : ($step2Unlocked ? 'Ready to configure' : 'After proposal approval'); ?>
                    </div>
                </div>
            </a>

            <!-- 3. Tasks -->
            <a href="<?php echo htmlspecialchars($step3Unlocked ? ($canManage ? ($baseUrl . '/student/tasks/manage') : ($baseUrl . '/student/tasks')) : ($baseUrl . '/student/project'), ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-wf-item">
                <span class="gt-stu-v2-step-num" style="background: <?php echo $step3Unlocked ? '#1d4ed8' : '#cbd5e1'; ?>; color: #ffffff;">3</span>
                <div class="min-w-0">
                    <div class="fw-bold <?php echo $step3Unlocked ? 'text-dark' : 'text-secondary'; ?>" style="font-size: 0.94rem;">
                        Tasks <?php if (!$step3Unlocked): ?><i class="bi bi-lock ms-1 text-secondary" style="font-size: 0.82rem;"></i><?php endif; ?>
                    </div>
                    <div class="text-secondary mt-1" style="font-size: 0.8rem;">
                        <?php echo $step3Unlocked ? ($hasTasks ? "{$progressPct}% complete" : 'Ready for tasks') : 'After timeline setup'; ?>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Your Workspace (2-Column Grid of 6 Tiles) -->
    <div class="fw-bold text-dark mb-2" style="font-size: 1.05rem;">Your Workspace</div>
    <div class="gt-stu-mob-ws-grid">
        <a href="<?php echo htmlspecialchars($proposalUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-ws-tile">
            <i class="bi bi-file-earmark-text gt-ws-ico"></i>
            <span class="gt-ws-lbl">My Proposal</span>
        </a>
        <a href="<?php echo htmlspecialchars($projectUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-ws-tile">
            <i class="bi bi-folder gt-ws-ico"></i>
            <span class="gt-ws-lbl">My Project<?php if (!$proposalApproved): ?> <i class="bi bi-lock text-secondary ms-1" style="font-size: 0.82rem;"></i><?php endif; ?></span>
        </a>
        <a href="<?php echo htmlspecialchars($groupUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-ws-tile">
            <i class="bi <?php echo $isSolo ? 'bi-person' : 'bi-people'; ?> gt-ws-ico"></i>
            <span class="gt-ws-lbl"><?php echo htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8'); ?></span>
        </a>
        <a href="<?php echo htmlspecialchars($commUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-ws-tile">
            <i class="bi bi-chat-dots gt-ws-ico"></i>
            <span class="gt-ws-lbl">Communication<?php if ($unreadTotal > 0): ?> <span class="badge bg-danger rounded-pill ms-1" style="font-size: 0.64rem;"><?php echo $unreadTotal; ?></span><?php endif; ?></span>
        </a>
        <a href="<?php echo htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-ws-tile">
            <i class="bi bi-person-gear gt-ws-ico"></i>
            <span class="gt-ws-lbl">Profile &amp; Skills</span>
        </a>
        <a href="<?php echo htmlspecialchars($reportsUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-mob-ws-tile">
            <i class="bi bi-bar-chart-line gt-ws-ico"></i>
            <span class="gt-ws-lbl">Reports &amp; Analytics</span>
        </a>
    </div>
</div>

<!-- STUDENT DESKTOP DASHBOARD (>= 768px — Preserved Unchanged) -->
<div class="d-none d-md-block">

<!-- Student Intro Card (soft blue gradient + wave, no duplicate metrics) -->
<?php
$introInitial = strtoupper(substr(trim((string)$studentName) ?: 'S', 0, 1));
$introParts = array_values(array_filter(array_map(
    static fn($p) => trim(rtrim(trim($p), '.')),
    explode('·', (string)($metaLine ?? ''))
)));
$introIcons = ['bi-mortarboard', 'bi-calendar3', 'bi-layers'];
?>
<div class="gt-stu-intro-card mb-3">
    <div class="gt-stu-intro-wave" aria-hidden="true"></div>
    <div class="gt-stu-intro-inner">
        <div class="d-flex align-items-center gap-3 min-w-0">
            <span class="gt-stu-intro-avatar" aria-hidden="true"><?php echo htmlspecialchars($introInitial, ENT_QUOTES, 'UTF-8'); ?></span>
            <div class="min-w-0">
                <div class="gt-stu-intro-kicker">Welcome Back</div>
                <div class="gt-stu-intro-greeting">
                    Hello, <?php echo htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?>!
                </div>
                <?php if (!empty($introParts)): ?>
                    <div class="gt-stu-intro-chips">
                        <?php foreach ($introParts as $idx => $part): ?>
                            <span class="gt-stu-intro-chip">
                                <i class="bi <?php echo $introIcons[$idx] ?? 'bi-dot'; ?> text-primary" aria-hidden="true"></i>
                                <span><?php echo htmlspecialchars($part, ENT_QUOTES, 'UTF-8'); ?></span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <span class="gt-stu-intro-role">
            <i class="bi bi-person" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars($roleBadgeText, ENT_QUOTES, 'UTF-8'); ?></span>
        </span>
    </div>
</div>

<!-- Four Default Summary Cards (4-col desktop, 2x2 tablet/mobile, clickable links) -->
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($proposalUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-v2-card gt-stu-v2-kpi-link p-3 h-100 d-flex justify-content-between align-items-center gap-2">
            <div class="min-w-0">
                <div class="small fw-semibold text-secondary mb-1">Project Status</div>
                <div class="gt-stu-v2-kpi-val text-truncate"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="small text-muted mt-1 text-truncate" style="font-size: 0.76rem;"><?php echo htmlspecialchars($statusSub, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <span class="gt-stu-v2-icon d-none d-sm-inline-flex"><i class="bi bi-file-earmark-text"></i></span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($projectUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-v2-card gt-stu-v2-kpi-link p-3 h-100 d-flex justify-content-between align-items-center gap-2">
            <div class="min-w-0">
                <div class="small fw-semibold text-secondary mb-1">Current Week</div>
                <div class="gt-stu-v2-kpi-val text-truncate"><?php echo htmlspecialchars($weekDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="small text-muted mt-1 text-truncate" style="font-size: 0.76rem;"><?php echo htmlspecialchars($weekSub, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <span class="gt-stu-v2-icon d-none d-sm-inline-flex"><i class="bi bi-calendar3"></i></span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($reportsUrl, ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-v2-card gt-stu-v2-kpi-link p-3 h-100 d-flex justify-content-between align-items-center gap-2">
            <div class="min-w-0">
                <div class="small fw-semibold text-secondary mb-1">Overall Progress</div>
                <div class="gt-stu-v2-kpi-val"><?php echo $progressPct; ?>%</div>
                <div class="small text-muted mt-1 text-truncate" style="font-size: 0.76rem;"><?php echo htmlspecialchars($progressSub, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <span class="gt-stu-v2-icon d-none d-sm-inline-flex"><i class="bi bi-bar-chart-fill"></i></span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?php echo htmlspecialchars(($hasDeadline && !$proposalApproved) ? $proposalUrl : ($baseUrl . '/student/tasks'), ENT_QUOTES, 'UTF-8'); ?>" class="gt-stu-v2-card gt-stu-v2-kpi-link p-3 h-100 d-flex justify-content-between align-items-center gap-2">
            <div class="min-w-0">
                <div class="small fw-semibold text-secondary mb-1">Next Deadline</div>
                <div class="gt-stu-v2-kpi-val text-truncate"><?php echo htmlspecialchars($deadlineDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="small text-muted mt-1 text-truncate" style="font-size: 0.76rem;"><?php echo htmlspecialchars($deadlineSub, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <span class="gt-stu-v2-icon d-none d-sm-inline-flex"><i class="bi bi-bell"></i></span>
        </a>
    </div>
</div>

<!-- Compact Project Workflow Card -->
<div class="gt-stu-v2-card p-3 px-md-4 mb-3">
    <div class="fw-bold text-dark mb-3" style="font-size: 1rem;">Project Workflow</div>
    <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
        <!-- Step 1: Proposal -->
        <a href="<?php echo htmlspecialchars($proposalUrl, ENT_QUOTES, 'UTF-8'); ?>" class="d-flex align-items-center gap-2 text-decoration-none">
            <span class="gt-stu-v2-step-num" style="background: <?php echo $proposalApproved ? '#10b981' : '#2563eb'; ?>; color: #ffffff;">
                <?php echo $proposalApproved ? '<i class="bi bi-check-lg"></i>' : '1'; ?>
            </span>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold small <?php echo $proposalApproved ? 'text-success' : 'text-primary'; ?>">Proposal</span>
                    <span class="badge <?php echo $wfBadgeClass; ?>" style="font-size: 0.68rem;"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="text-muted" style="font-size: 0.74rem;"><?php echo $proposalApproved ? 'Completed' : htmlspecialchars($statusSub, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </a>

        <div class="gt-stu-v2-step-line d-none d-md-block <?php echo $proposalApproved ? 'done' : ''; ?>"></div>

        <!-- Step 2: Timeline -->
        <a href="<?php echo htmlspecialchars($projectUrl, ENT_QUOTES, 'UTF-8'); ?>" class="d-flex align-items-center gap-2 text-decoration-none">
            <span class="gt-stu-v2-step-num" style="background: <?php echo $step2Done ? '#10b981' : ($step2Unlocked ? '#2563eb' : '#cbd5e1'); ?>; color: #ffffff;">
                <?php echo $step2Done ? '<i class="bi bi-check-lg"></i>' : '2'; ?>
            </span>
            <div>
                <div class="fw-semibold small <?php echo $step2Unlocked ? 'text-dark' : 'text-secondary'; ?>">
                    Timeline <?php if (!$step2Unlocked): ?><i class="bi bi-lock ms-1" style="font-size: 0.75rem;"></i><?php endif; ?>
                </div>
                <div class="text-muted" style="font-size: 0.74rem;">
                    <?php echo $step2Done ? htmlspecialchars($totalWeeksVal > 0 ? "{$totalWeeksVal} weeks set" : 'Configured', ENT_QUOTES, 'UTF-8') : ($step2Unlocked ? 'Ready to configure' : 'After proposal approval'); ?>
                </div>
            </div>
        </a>

        <div class="gt-stu-v2-step-line d-none d-md-block <?php echo $step2Done ? 'done' : ''; ?>"></div>

        <!-- Step 3: Tasks -->
        <a href="<?php echo htmlspecialchars($step3Unlocked ? ($canManage ? ($baseUrl . '/student/tasks/manage') : ($baseUrl . '/student/tasks')) : ($baseUrl . '/student/project'), ENT_QUOTES, 'UTF-8'); ?>" class="d-flex align-items-center gap-2 text-decoration-none">
            <span class="gt-stu-v2-step-num" style="background: <?php echo $step3Unlocked ? '#2563eb' : '#cbd5e1'; ?>; color: #ffffff;">3</span>
            <div>
                <div class="fw-semibold small <?php echo $step3Unlocked ? 'text-dark' : 'text-secondary'; ?>">
                    Tasks <?php if (!$step3Unlocked): ?><i class="bi bi-lock ms-1" style="font-size: 0.75rem;"></i><?php endif; ?>
                </div>
                <div class="text-muted" style="font-size: 0.74rem;">
                    <?php echo $step3Unlocked ? ($hasTasks ? "{$progressPct}% complete" : 'Ready for tasks') : 'After timeline setup'; ?>
                </div>
            </div>
        </a>
    </div>
</div>

</div>
<!-- Backward-compatibility redirect for old dashboard hash links -->
<script>
(function () {
    const hash = window.location.hash;
    const baseUrl = <?php echo json_encode($baseUrl); ?>;
    if (hash === '#proposal-workspace') {
        window.location.replace(baseUrl + '/student/proposal');
    } else if (hash === '#officialGroupCard') {
        window.location.replace(baseUrl + '/student/group');
    } else if (hash === '#skills-section' || hash === '#my-skills') {
        window.location.replace(baseUrl + '/student/profile');
    }

    // Live Asia/Karachi (PKT) clock for mobile welcome panel (no duplicate timers)
    const clockEl = document.getElementById('gtStuMobPktClock');
    if (clockEl && !window.__gtStuMobClockTimer) {
        function updatePktClock() {
            try {
                clockEl.textContent = new Intl.DateTimeFormat('en-US', {
                    timeZone: 'Asia/Karachi',
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true
                }).format(new Date());
            } catch (e) {}
        }
        updatePktClock();
        window.__gtStuMobClockTimer = setInterval(updatePktClock, 30000);
    }
})();
</script>
