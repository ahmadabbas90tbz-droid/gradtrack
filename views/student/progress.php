<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">My FYP Progress &amp; Milestone Timeline</h2>
        <p class="text-secondary small mb-0">Personal graduation deliverables tracking, verified milestone progression, and supervisor reviews</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/reports?key=stu_weekly_progress', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-dark btn-sm px-3">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Weekly Progress Report
        </a>
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-list-task me-1"></i> My Tasks
        </a>
        <?php echo smart_back_button($baseUrl . '/student/project'); ?>
    </div>
</div>

<!-- Academic Context Banner -->
<div class="gt-card p-4 mb-4 bg-white border shadow-sm">
    <div class="row g-3">
        <div class="col-md-3 col-sm-6">
            <span class="small text-secondary fw-semibold">Student &amp; Roll Number</span>
            <div class="fw-bold text-dark fs-5 mt-1"><?php echo htmlspecialchars($profile['name'] ?? $user['name'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="small font-monospace text-primary fw-bold"><?php echo htmlspecialchars($profile['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <div class="col-md-3 col-sm-6">
            <span class="small text-secondary fw-semibold">Academic Class &amp; Dept</span>
            <div class="fw-bold text-dark mt-1"><?php echo htmlspecialchars($profile['class_name'] ?? 'Unassigned Class', ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="small text-muted"><?php echo htmlspecialchars(($profile['department_name'] ?? 'N/A') . ' · ' . ($profile['cohort_label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <div class="col-md-3 col-sm-6">
            <span class="small text-secondary fw-semibold">FYP Group &amp; Supervisor</span>
            <div class="fw-bold text-dark mt-1"><?php echo htmlspecialchars($profile['group_code'] ?? 'No Group', ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="small text-muted">Supervisor: <?php echo htmlspecialchars($profile['supervisor_name'] ?? 'Not Assigned', ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <div class="col-md-3 col-sm-6">
            <span class="small text-secondary fw-semibold">Project Stage</span>
            <div class="mt-1">
                <span class="badge bg-primary px-3 py-2 fs-6">
                    Week <?php echo (int)($profile['current_week'] ?? 1); ?> of <?php echo (int)($profile['duration_weeks'] ?? 16); ?>
                </span>
            </div>
            <div class="small text-muted mt-1"><?php echo htmlspecialchars($profile['approved_project_title'] ?: 'Project Title Pending', ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
    </div>
</div>

<!-- 8 Personal KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View all assigned project deliverables">
            <div class="metric-icon blue flex-shrink-0"><i class="bi bi-list-task fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value"><?php echo (int)$kpis['total_assigned_tasks']; ?></div>
                <div class="metric-label">Assigned Tasks</div>
                <small class="text-muted d-block mt-1">Total Deliverables &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks?status=pending', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View pending deliverables">
            <div class="metric-icon amber flex-shrink-0"><i class="bi bi-hourglass-split fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value"><?php echo (int)$kpis['pending_tasks']; ?></div>
                <div class="metric-label">Pending Tasks</div>
                <small class="text-warning d-block mt-1">Not Yet Started &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks?status=in_progress', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View in-progress deliverables">
            <div class="metric-icon cyan flex-shrink-0"><i class="bi bi-play-circle-fill fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value"><?php echo (int)$kpis['in_progress_tasks']; ?></div>
                <div class="metric-label">In Progress Tasks</div>
                <small class="text-info d-block mt-1">Under Development &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View submitted task progress reports">
            <div class="metric-icon purple flex-shrink-0"><i class="bi bi-upload fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value"><?php echo (int)$kpis['submitted_tasks']; ?></div>
                <div class="metric-label">Submitted Tasks</div>
                <small class="text-muted d-block mt-1">Awaiting Review &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks?status=approved', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View verified approved deliverables">
            <div class="metric-icon green flex-shrink-0"><i class="bi bi-check-circle-fill fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value text-success"><?php echo (int)$kpis['approved_tasks']; ?></div>
                <div class="metric-label">Approved Tasks</div>
                <small class="text-success d-block mt-1">Verified By Supervisor &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks?filter=overdue', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View overdue milestones">
            <div class="metric-icon red flex-shrink-0"><i class="bi bi-alarm-fill fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value text-danger"><?php echo (int)$kpis['overdue_tasks']; ?></div>
                <div class="metric-label">Overdue Tasks</div>
                <small class="text-danger d-block mt-1">Past Deadline &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View punctual submission history">
            <div class="metric-icon teal flex-shrink-0"><i class="bi bi-clock-check-fill fs-4"></i></div>
            <div class="flex-grow-1 min-w-0">
                <div class="metric-value"><?php echo (int)$kpis['ontime_submissions']; ?></div>
                <div class="metric-label">On-Time Submissions</div>
                <small class="text-success d-block mt-1">Punctual Delivery &rarr;</small>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/reports?key=stu_weekly_progress', ENT_QUOTES, 'UTF-8'); ?>" class="metric-card border shadow-sm gt-card-clickable h-100" title="View official weekly progress report">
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

<!-- Weekly Progress Chart & Upcoming Deadlines -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="gt-card p-4 border shadow-sm h-100 bg-white">
            <h6 class="fw-bold text-dark mb-1">Weekly Task Progression Trajectory</h6>
            <p class="text-secondary small mb-3">Assigned versus supervisor-approved tasks across project weeks</p>
            <div style="height: 280px;"><canvas id="studentWeeklyChart"></canvas></div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="gt-card p-4 border shadow-sm h-100 bg-white">
            <h6 class="fw-bold text-dark mb-1">Upcoming Deadlines &amp; Cutoffs</h6>
            <p class="text-secondary small mb-3">Tasks requiring submission before Monday 23:59:59 PKT</p>
            
            <?php if (empty($upcomingDeadlines)): ?>
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-check2-all fs-2 text-success d-block mb-2"></i>
                    No pending upcoming deadlines. You're up to date!
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($upcomingDeadlines as $dl): ?>
                        <?php $isOver = (int)$dl['is_overdue'] === 1 || strtotime($dl['revision_due_at'] ?? $dl['due_at']) < time(); ?>
                        <div class="list-group-item px-0 py-2 border-bottom">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge bg-light text-dark border">Week <?php echo (int)$dl['week_number']; ?></span>
                                <?php if ($isOver): ?>
                                    <span class="badge bg-danger">OVERDUE</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Due <?php echo date('M d, H:i', strtotime($dl['revision_due_at'] ?? $dl['due_at'])); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="fw-bold text-dark small"><?php echo htmlspecialchars($dl['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="d-flex justify-content-between align-items-center mt-1">
                                <span class="small text-muted">State: <?php echo ucwords(str_replace('_', ' ', $dl['state'])); ?></span>
                                <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.75rem;"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Project Milestone Timeline -->
<div class="gt-card border shadow-sm bg-white mb-4">
    <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold text-dark"><i class="bi bi-flag-fill text-primary me-2"></i>Project Milestone Timeline</span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php echo gt_table_columns_btn('student_progress_milestones'); ?>
            <span class="text-muted small">Academic Weekly Milestones</span>
        </div>
    </div>
    <div class="p-4">
        <?php if (empty($milestones)): ?>
            <div class="text-center py-4 text-muted">
                No active project plan milestones defined for this group.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table gt-table align-middle mb-0" data-gt-table="student_progress_milestones">
                    <thead>
                        <tr>
                            <th data-gt-col="week">Week</th>
                            <th data-gt-col="cycle_dates">Cycle Dates</th>
                            <th data-gt-col="group_tasks">Group Tasks</th>
                            <th data-gt-col="assigned_tasks">My Assigned Tasks</th>
                            <th data-gt-col="approved_tasks">My Approved Tasks</th>
                            <th data-gt-col="milestone_status">Milestone Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($milestones as $m): ?>
                            <?php
                            $myTasks = (int)$m['my_tasks'];
                            $myApp = (int)$m['my_approved'];
                            $isComplete = $myTasks > 0 && $myApp >= $myTasks;
                            $curWeek = (int)($profile['current_week'] ?? 1);
                            $isCurrent = (int)$m['week_number'] === $curWeek;
                            ?>
                            <tr class="<?php echo $isCurrent ? 'table-primary-subtle' : ''; ?>">
                                <td data-gt-col="week">
                                    <strong>Week <?php echo (int)$m['week_number']; ?></strong>
                                    <?php if ($isCurrent): ?>
                                        <span class="badge bg-primary ms-1 small">Current Week</span>
                                    <?php endif; ?>
                                </td>
                                <td data-gt-col="cycle_dates" class="small text-muted">
                                    <?php echo htmlspecialchars($m['week_start_date'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?> &rarr; <?php echo htmlspecialchars(date('Y-m-d', strtotime($m['due_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td data-gt-col="group_tasks"><span class="badge bg-light text-dark border"><?php echo (int)$m['total_group_tasks']; ?> Tasks</span></td>
                                <td data-gt-col="assigned_tasks"><strong><?php echo $myTasks; ?></strong></td>
                                <td data-gt-col="approved_tasks"><span class="text-success fw-bold"><?php echo $myApp; ?></span></td>
                                <td data-gt-col="milestone_status">
                                    <?php if ($myTasks === 0): ?>
                                        <span class="badge bg-secondary">No Tasks Assigned</span>
                                    <?php elseif ($isComplete): ?>
                                        <span class="badge bg-success"><i class="bi bi-check-lg me-1"></i>Milestone Completed</span>
                                    <?php elseif ($isCurrent): ?>
                                        <span class="badge bg-warning text-dark">Active Week</span>
                                    <?php elseif ((int)$m['week_number'] < $curWeek): ?>
                                        <span class="badge bg-danger">Incomplete Milestone</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border">Upcoming</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Recent Supervisor Written Feedback -->
<div class="gt-card border shadow-sm bg-white mb-4">
    <div class="gt-card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold text-dark"><i class="bi bi-chat-quote-fill text-indigo me-2"></i>Recent Supervisor Written Task Feedback</span>
        <span class="text-muted small">Supervisor Review Logs</span>
    </div>
    <div class="p-4">
        <?php if (empty($recentFeedback)): ?>
            <div class="text-center py-4 text-muted">
                No task reviews recorded yet by your supervisor.
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($recentFeedback as $fb): ?>
                    <div class="col-md-6">
                        <div class="p-3 border rounded-3 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-light text-dark border">Week <?php echo (int)$fb['week_number']; ?></span>
                                <span class="badge <?php echo $fb['decision'] === 'approved' ? 'bg-success' : 'bg-warning text-dark'; ?>">
                                    <?php echo ucwords(str_replace('_', ' ', $fb['decision'])); ?>
                                </span>
                            </div>
                            <div class="fw-bold text-dark small mb-1"><?php echo htmlspecialchars($fb['task_title'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <p class="text-secondary small mb-2 fst-italic">"<?php echo htmlspecialchars($fb['feedback_text'] ?: 'Approved without comments.', ENT_QUOTES, 'UTF-8'); ?>"</p>
                            <small class="text-muted d-block" style="font-size: 0.75rem;">
                                Reviewed by <?php echo htmlspecialchars($fb['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?> on <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($fb['reviewed_at'])), ENT_QUOTES, 'UTF-8'); ?>
                            </small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const weeklyData = <?php echo json_encode($weeklyProgress, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const labels = weeklyData.map(w => 'Week ' + w.week_number);
    const assigned = weeklyData.map(w => parseInt(w.assigned_count));
    const approved = weeklyData.map(w => parseInt(w.approved_count));

    new Chart(document.getElementById('studentWeeklyChart'), {
        type: 'bar',
        data: {
            labels: labels.length ? labels : ['No Tasks'],
            datasets: [
                { label: 'Assigned Tasks', data: assigned.length ? assigned : [0], backgroundColor: '#3b82f6', borderRadius: 4 },
                { label: 'Approved Tasks', data: approved.length ? approved : [0], backgroundColor: '#10b981', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
});
</script>
