<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');

// Ensure counts array is populated
$counts = array_merge([
    'all' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'pending' => 0,
    'overdue' => 0,
    'reports' => 0,
], $counts ?? []);
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/projects'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">Group Progress &amp; Task Directory</h2>
                <p class="text-secondary small mb-0">Monitor Group Leader-managed tasks, task completion percentages, milestones, and weekly progress reports across all your supervised FYP groups.</p>
            </div>
            <div>
                <?php if ($selectedGroupId > 0): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . $selectedGroupId . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                        <i class="bi bi-pie-chart-fill me-1"></i> View Group Details &amp; Reports
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Group Task Progress Overview Section -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div>
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="bi bi-bar-chart-steps me-2 text-primary"></i> FYP Group Task Progress Overview
                    </h5>
                    <span class="text-secondary small">
                        Real-time task completion percentages dynamically calculated from active database tasks.
                    </span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-light text-secondary border px-2 py-1">
                        <?php echo count($groupProgressOverview ?? []); ?> Authorized Group(s)
                    </span>
                    <?php echo gt_table_columns_btn('supervisor_group_progress'); ?>
                </div>
            </div>

            <div class="card-body p-0">
                <?php if (empty($groupProgressOverview)): ?>
                    <div class="text-center py-4 text-muted small">
                        No groups found under your authorized classes.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_group_progress">
                            <thead class="table-light text-secondary small text-uppercase">
                                <tr>
                                    <th style="min-width: 140px;" data-gt-col="group_name">Group Name &amp; Code</th>
                                    <th style="min-width: 170px;" data-gt-col="project_title">Project Title</th>
                                    <th style="min-width: 210px;" data-gt-col="group_leader">Group Leader / Solo Student</th>
                                    <th class="text-center" style="width: 75px; white-space: nowrap;" data-gt-col="total_tasks">Total Tasks</th>
                                    <th class="text-center" style="width: 75px; white-space: nowrap;" data-gt-col="completed">Completed</th>
                                    <th class="text-center" style="width: 75px; white-space: nowrap;" data-gt-col="pending">Pending</th>
                                    <th class="text-center" style="width: 75px; white-space: nowrap;" data-gt-col="in_progress">In Progress</th>
                                    <th style="min-width: 160px; white-space: nowrap;" data-gt-col="task_completion">Task Completion %</th>
                                    <th style="min-width: 140px; white-space: nowrap;" data-gt-col="latest_report">Latest Weekly Report</th>
                                    <th class="text-center" style="min-width: 140px; white-space: nowrap;" data-gt-col="report_status">Weekly Report Status</th>
                                    <th class="text-end" style="width: 110px;" data-gt-col="actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groupProgressOverview as $grp): ?>
                                    <tr>
                                        <td data-gt-col="group_name">
                                            <div class="d-flex align-items-center gap-1">
                                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($grp['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if (!empty($grp['is_solo'])): ?>
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle px-1" style="font-size: 0.68rem;">Solo</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-muted small"><?php echo htmlspecialchars($grp['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td data-gt-col="project_title">
                                            <div class="fw-semibold text-dark text-truncate" style="max-width: 220px;" title="<?php echo htmlspecialchars($grp['project_title'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($grp['project_title'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <?php if (!empty($grp['is_solo'])): ?>
                                                <span class="badge bg-light text-secondary border px-1" style="font-size: 0.65rem;">Solo Project</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="group_leader">
                                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($grp['leader_name'] ?: 'Not Assigned', ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if (!empty($grp['is_solo'])): ?>
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 0.68rem;">
                                                        <i class="bi bi-person me-1"></i>Solo Student
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.68rem;">
                                                        <i class="bi bi-star-fill text-warning me-1"></i>Leader
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-muted small"><?php echo htmlspecialchars($grp['leader_email'] ?: '', ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td class="text-center fw-bold text-dark" data-gt-col="total_tasks"><?php echo (int)$grp['total_tasks']; ?></td>
                                        <td class="text-center" data-gt-col="completed"><span class="badge bg-success-subtle text-success border border-success-subtle"><?php echo (int)$grp['completed_tasks']; ?></span></td>
                                        <td class="text-center" data-gt-col="pending"><span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle"><?php echo (int)$grp['pending_tasks']; ?></span></td>
                                        <td class="text-center" data-gt-col="in_progress"><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><?php echo (int)$grp['in_progress_tasks']; ?></span></td>
                                        <td data-gt-col="task_completion">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="small fw-bold text-dark">
                                                    <?php if ($grp['has_tasks']): ?>
                                                        <?php echo (int)$grp['completion_percentage']; ?>%
                                                    <?php else: ?>
                                                        <span class="text-muted fw-normal" style="font-size: 0.75rem;">No Tasks Added Yet</span>
                                                    <?php endif; ?>
                                                </span>
                                                <span class="text-muted" style="font-size: 0.72rem;"><?php echo (int)$grp['completed_tasks']; ?>/<?php echo (int)$grp['total_tasks']; ?></span>
                                            </div>
                                            <div class="progress" style="height: 8px;">
                                                <div class="progress-bar bg-success" role="progressbar" 
                                                     style="width: <?php echo (int)$grp['completion_percentage']; ?>%;" 
                                                     aria-valuenow="<?php echo (int)$grp['completion_percentage']; ?>" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100"></div>
                                            </div>
                                        </td>
                                        <td class="small" data-gt-col="latest_report">
                                            <?php if (!empty($grp['latest_report_date'])): ?>
                                                <div><?php echo htmlspecialchars(date('M d, Y', strtotime($grp['latest_report_date']))); ?></div>
                                                <span class="text-muted" style="font-size: 0.7rem;"><?php echo htmlspecialchars(date('H:i', strtotime($grp['latest_report_date']))); ?> PKT</span>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic">None submitted</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center" data-gt-col="report_status">
                                            <?php 
                                            $repStatus = $grp['reporting_status'] ?? ($grp['missing_reports'] > 0 ? 'missing' : 'up_to_date');
                                            if ($repStatus === 'awaiting_tasks'): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1" title="No tasks added yet by student. Sprint reporting commences once tasks are created.">
                                                    <i class="bi bi-hourglass me-1"></i>Awaiting Tasks
                                                </span>
                                            <?php elseif ($repStatus === 'proposal_pending'): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1" title="Project proposal is awaiting academic approval.">
                                                    <i class="bi bi-file-earmark-text me-1"></i><?php echo htmlspecialchars($grp['reporting_status_label'] ?? 'Proposal Pending', ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php elseif ($repStatus === 'in_progress'): ?>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1" title="Current academic week sprint in progress.">
                                                    <i class="bi bi-clock me-1"></i>Due W<?php echo (int)$grp['current_week']; ?>
                                                </span>
                                            <?php elseif ($repStatus === 'missing' && (int)$grp['missing_reports'] > 0): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo (int)$grp['missing_reports']; ?> missing (W<?php echo (int)$grp['current_week']; ?>)
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                    <i class="bi bi-check2-circle me-1"></i>Up to date
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end" data-gt-col="actions">
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$grp['group_id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold text-nowrap">
                                                <i class="bi bi-eye me-1" aria-hidden="true"></i>View Details
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-light p-3 small text-secondary">
                <i class="bi bi-shield-lock me-1 text-primary"></i> 
                <strong>Academic Authority:</strong> Dynamic task completion percentage reflects group leader-managed deliverables. Final project evaluation and FYP acceptance remains solely under your academic approval.
            </div>
        </div>
    </div>

    <!-- KPI Metric Cards -->
    <?php
    $classParam = !empty($selectedClassId) ? '&class_id=' . (int)$selectedClassId : '';
    $groupParam = !empty($selectedGroupId) ? '&group_id=' . (int)$selectedGroupId : '';
    $extraParams = $classParam . $groupParam;
    ?>
    <div class="col-12">
        <div class="row g-3">
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks?state=all' . $extraParams, ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white gt-card-clickable text-decoration-none h-100 <?php echo $selectedState === 'all' ? 'border-start border-4 border-primary' : ''; ?>" title="View all tasks">
                    <span class="text-secondary small fw-semibold text-uppercase">Total Tasks</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['all']; ?></h3>
                    <span class="text-muted small mt-1 d-block">All active tasks &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks?state=pending_approval' . $extraParams, ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-warning gt-card-clickable text-decoration-none h-100" title="Tasks awaiting supervisor approval">
                    <span class="text-warning-emphasis small fw-semibold text-uppercase">Awaiting Approval</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['pending_approval'] ?? 0; ?></h3>
                    <span class="text-muted small mt-1 d-block">Needs your review &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks?state=in_progress' . $extraParams, ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-info gt-card-clickable text-decoration-none h-100" title="Filter in-progress tasks">
                    <span class="text-info small fw-semibold text-uppercase">In Progress</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['in_progress']; ?></h3>
                    <span class="text-muted small mt-1 d-block">Under development &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks?state=completed' . $extraParams, ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-success gt-card-clickable text-decoration-none h-100" title="Filter completed tasks">
                    <span class="text-success small fw-semibold text-uppercase">Completed</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['completed']; ?></h3>
                    <span class="text-muted small mt-1 d-block">Finished deliverables &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks?state=pending' . $extraParams, ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-secondary gt-card-clickable text-decoration-none h-100" title="Filter pending tasks">
                    <span class="text-secondary small fw-semibold text-uppercase">Pending</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['pending']; ?></h3>
                    <span class="text-muted small mt-1 d-block">Awaiting start &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks?state=overdue' . $extraParams, ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-danger gt-card-clickable text-decoration-none h-100" title="Filter overdue tasks">
                    <span class="text-danger small fw-semibold text-uppercase">Overdue</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['overdue']; ?></h3>
                    <span class="text-muted small mt-1 d-block">Past deadline &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-primary h-100">
                    <span class="text-primary small fw-semibold text-uppercase">Weekly Reports</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo $counts['reports']; ?></h3>
                    <span class="text-muted small mt-1 d-block">Submitted by groups</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-3">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-3 align-items-center">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Filter by Class</label>
                    <select name="class_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="0">All Supervised Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo $selectedClassId === (int)$c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($c['class_code'], ENT_QUOTES, 'UTF-8'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Filter by FYP Group</label>
                    <select name="group_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="0">All FYP Groups</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo (int)$g['id']; ?>" <?php echo $selectedGroupId === (int)$g['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($g['group_code'], ENT_QUOTES, 'UTF-8'); ?> &mdash; <?php echo htmlspecialchars($g['title'] ?? 'Group', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Status &amp; Approval Filter</label>
                    <select name="state" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="all" <?php echo $selectedState === 'all' ? 'selected' : ''; ?>>All Tasks</option>
                        <option value="pending_approval" <?php echo $selectedState === 'pending_approval' ? 'selected' : ''; ?>>Awaiting Supervisor Approval (<?php echo $counts['pending_approval'] ?? 0; ?>)</option>
                        <option value="in_progress" <?php echo $selectedState === 'in_progress' ? 'selected' : ''; ?>>In Progress (Approved)</option>
                        <option value="completed" <?php echo $selectedState === 'completed' ? 'selected' : ''; ?>>Completed</option>
                        <option value="pending" <?php echo $selectedState === 'pending' ? 'selected' : ''; ?>>Pending Assignment/Start</option>
                        <option value="overdue" <?php echo $selectedState === 'overdue' ? 'selected' : ''; ?>>Overdue Tasks</option>
                        <option value="rejected" <?php echo $selectedState === 'rejected' ? 'selected' : ''; ?>>Rejected Tasks</option>
                        <option value="high_priority" <?php echo $selectedState === 'high_priority' ? 'selected' : ''; ?>>High Priority Tasks</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm w-100">
                        <i class="bi bi-x-circle me-1"></i> Reset Filters
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Task Directory Table -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Student &amp; Group Leader-Created Tasks</h5>
                    <span class="text-secondary small">Comprehensive directory of student tasks across supervised FYP projects and groups</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-secondary-subtle text-secondary border">Showing <?php echo count($tasks); ?> Task(s)</span>
                    <?php echo gt_table_columns_btn('supervisor_task_directory'); ?>
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (empty($tasks)): ?>
                    <div class="text-center py-5 px-3">
                        <i class="bi bi-clipboard-x display-4 text-muted"></i>
                        <h5 class="fw-bold text-dark mt-3">No Group Tasks Found</h5>
                        <p class="text-secondary small mb-0">No active tasks match the selected filters. Group Leaders and Solo Students create tasks directly from their task management dashboard.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_task_directory">
                            <thead class="table-light small text-secondary text-uppercase">
                                <tr>
                                    <th style="width: 24%;" data-gt-col="task_priority">Task &amp; Priority</th>
                                    <th style="width: 9%;" class="text-center" data-gt-col="week">Week</th>
                                    <th style="width: 18%;" data-gt-col="group_class">Group &amp; Class</th>
                                    <th style="width: 18%;" data-gt-col="assignees">Assigned Members</th>
                                    <th style="width: 12%;" data-gt-col="due_date">Due Date</th>
                                    <th style="width: 10%;" data-gt-col="status">Status</th>
                                    <th style="width: 9%;" class="text-end" data-gt-col="actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                <?php foreach ($tasks as $t): ?>
                                    <tr>
                                        <td data-gt-col="task_priority">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <?php
                                                $priorityBadge = match ($t['priority'] ?? 'medium') {
                                                    'high' => 'bg-danger-subtle text-danger border-danger-subtle',
                                                    'low' => 'bg-light text-secondary border',
                                                    default => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                                                };
                                                ?>
                                                <span class="badge border <?php echo $priorityBadge; ?> px-2 py-0 text-uppercase" style="font-size: 0.7rem;">
                                                    <?php echo htmlspecialchars($t['priority'] ?? 'medium'); ?>
                                                </span>
                                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </div>
                                            <?php if (!empty($t['description'])): ?>
                                                <div class="text-secondary small text-truncate" style="max-width: 280px;" title="<?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($t['expected_deliverable'])): ?>
                                                <div class="text-muted small mt-1">
                                                    <i class="bi bi-box-arrow-down me-1 text-primary"></i><strong>Deliverable:</strong> <?php echo htmlspecialchars($t['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($t['linked_reports_count'])): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.7rem;">
                                                        <i class="bi bi-link-45deg me-1"></i><?php echo (int)$t['linked_reports_count']; ?> Weekly Report(s) Linked
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center" data-gt-col="week">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold text-nowrap">
                                                <i class="bi bi-calendar-week me-1"></i>Week <?php echo (int)($t['week_number'] ?? 1); ?>
                                            </span>
                                        </td>
                                        <td data-gt-col="group_class">
                                            <div>
                                                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$t['group_id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="fw-bold text-primary text-decoration-none">
                                                    <?php echo htmlspecialchars($t['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                                                </a>
                                            </div>
                                            <div class="text-dark small text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($t['project_title'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($t['project_title'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                            <div class="text-muted small">
                                                <?php echo htmlspecialchars($t['class_name'] . ' (' . $t['class_code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td data-gt-col="assignees">
                                            <?php if (!empty($t['assignees']) && is_array($t['assignees'])): ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($t['assignees'] as $assignee): ?>
                                                        <span class="badge bg-light text-dark border p-1" title="<?php echo htmlspecialchars($assignee['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                            <i class="bi bi-person me-1 text-secondary"></i><?php echo htmlspecialchars($assignee['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                            <?php if (!empty($assignee['roll_no'])): ?>
                                                                <span class="text-muted">(<?php echo htmlspecialchars($assignee['roll_no'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border">
                                                    <i class="bi bi-person-x me-1"></i> Unassigned
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="due_date">
                                            <?php if (!empty($t['due_date'])): ?>
                                                <div class="fw-semibold text-dark">
                                                    <?php echo htmlspecialchars(date('M d, Y', strtotime($t['due_date']))); ?>
                                                </div>
                                                <?php if (!empty($t['is_overdue'])): ?>
                                                    <span class="badge bg-danger mt-1">
                                                        <i class="bi bi-alarm-fill me-1"></i> Overdue
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">&mdash; No deadline &mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="status">
                                            <?php if (($t['approval_status'] ?? 'approved') === 'pending'): ?>
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">
                                                    <i class="bi bi-hourglass-split me-1"></i> Awaiting Approval
                                                </span>
                                            <?php elseif (($t['approval_status'] ?? 'approved') === 'rejected'): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1" title="<?php echo htmlspecialchars($t['rejection_reason'] ?? 'Rejected by supervisor'); ?>">
                                                    <i class="bi bi-x-circle me-1"></i> Rejected
                                                </span>
                                            <?php else: ?>
                                                <?php if ($t['status'] === 'completed'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                        <i class="bi bi-check-circle-fill me-1"></i> Completed
                                                    </span>
                                                    <?php if (!empty($t['completed_at'])): ?>
                                                        <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                                            <?php echo htmlspecialchars(date('M d, Y', strtotime($t['completed_at']))); ?>
                                                            <?php if (!empty($t['completer_name'])): ?>
                                                                <br>by <?php echo htmlspecialchars($t['completer_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                <?php elseif ($t['status'] === 'in_progress'): ?>
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1">
                                                        <i class="bi bi-arrow-repeat me-1"></i> In Progress
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">
                                                        <i class="bi bi-clock me-1"></i> Pending
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap" data-gt-col="actions">
                                            <?php if (($t['approval_status'] ?? 'approved') === 'pending'): ?>
                                                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-tasks/' . (int)$t['id'] . '/review'); ?>" method="POST" class="d-inline" data-confirm="Approve task '<?php echo htmlspecialchars(addslashes($t['title'])); ?>'?">
                                                    <?php echo Csrf::field(); ?>
                                                    <input type="hidden" name="decision" value="approved">
                                                    <input type="hidden" name="redirect_url" value="<?php echo htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/supervisor/tasks'); ?>">
                                                    <button type="submit" class="btn btn-outline-success btn-sm px-2 py-1 me-1 shadow-sm" title="Approve Task">
                                                        <i class="bi bi-check-lg"></i> Approve
                                                    </button>
                                                </form>
                                                <button type="button" class="btn btn-outline-danger btn-sm px-2 py-1 me-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalRejectTask_<?php echo (int)$t['id']; ?>" title="Reject Task">
                                                    <i class="bi bi-x-lg"></i> Reject
                                                </button>

                                                <!-- Rejection Modal -->
                                                <div class="modal fade text-start" id="modalRejectTask_<?php echo (int)$t['id']; ?>" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog modal-dialog-centered">
                                                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-tasks/' . (int)$t['id'] . '/review'); ?>" method="POST" class="modal-content shadow border-0">
                                                            <?php echo Csrf::field(); ?>
                                                            <input type="hidden" name="decision" value="rejected">
                                                            <input type="hidden" name="redirect_url" value="<?php echo htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/supervisor/tasks'); ?>">
                                                            <div class="modal-header bg-danger text-white py-3">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-x-octagon-fill me-2"></i> Reject Task Deliverable</h5>
                                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body p-4">
                                                                <p class="small text-secondary mb-3">
                                                                    Rejecting <strong><?php echo htmlspecialchars($t['title']); ?></strong> for <strong><?php echo htmlspecialchars($t['project_title']); ?></strong>. Please provide constructive written feedback explaining why this task is rejected so the Group Leader can revise it:
                                                                </p>
                                                                <div class="mb-3">
                                                                    <label class="form-label fw-bold text-dark small">Mandatory Rejection Feedback <span class="text-danger">*</span></label>
                                                                    <textarea name="rejection_reason" class="form-control" rows="4" required placeholder="Explain why this task scope or deliverable is rejected and specify required revisions..." minlength="5"></textarea>
                                                                    <div class="form-text small">This feedback will be sent directly to the Group Leader.</div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer bg-light">
                                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                                                                <button type="submit" class="btn btn-danger btn-sm px-4 fw-bold"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i>Confirm &amp; Reject Task</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$t['group_id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-2 py-1 shadow-sm" title="View group tasks and weekly reports">
                                                <i class="bi bi-arrow-right-circle me-1"></i> Group Tasks
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
