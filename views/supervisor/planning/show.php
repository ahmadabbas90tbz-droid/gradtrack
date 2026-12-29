<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');

// Group tasks by week_number
$tasksByWeek = [];
foreach ($timeline as $t) {
    $tasksByWeek[$t['week_number']] = [];
}
foreach ($tasks as $task) {
    $w = (int)$task['week_number'];
    if (!isset($tasksByWeek[$w])) {
        $tasksByWeek[$w] = [];
    }
    $tasksByWeek[$w][] = $task;
}
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/groups/' . (int)$plan['group_id']); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                    <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($plan['group_name'] ?? $plan['group_code'], ENT_QUOTES, 'UTF-8'); ?> &mdash; Project Plan</h2>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                        Version <?php echo (int)$plan['version_no']; ?>
                    </span>
                    <?php if ($plan['status'] === 'approved'): ?>
                        <span class="badge bg-success fs-6"><i class="bi bi-check-circle-fill me-1"></i> Plan: Approved &amp; Active</span>
                    <?php elseif ($plan['status'] === 'revision_required'): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle fs-6"><i class="bi bi-exclamation-octagon-fill me-1"></i> Plan: Revision Required</span>
                    <?php elseif ($plan['status'] === 'pending_review'): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6"><i class="bi bi-hourglass-split me-1"></i> Plan: Pending Review</span>
                    <?php elseif ($plan['status'] === 'draft'): ?>
                        <span class="badge bg-secondary-subtle text-secondary border fs-6"><i class="bi bi-pencil me-1"></i> Plan: Draft Preview</span>
                    <?php else: ?>
                        <span class="badge bg-secondary fs-6"><?php echo ucfirst($plan['status']); ?></span>
                    <?php endif; ?>

                    <?php if (($proposalStatus ?? '') === 'approved'): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle fs-6"><i class="bi bi-file-earmark-check-fill me-1"></i> Proposal: Approved</span>
                    <?php elseif (($proposalStatus ?? '') === 'rejected'): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle fs-6"><i class="bi bi-file-earmark-x-fill me-1"></i> Proposal: Revision Requested</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6"><i class="bi bi-hourglass-split me-1"></i> Proposal: Pending</span>
                    <?php endif; ?>
                </div>
                <p class="text-secondary small mb-0">
                    <?php echo htmlspecialchars($plan['class_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($plan['class_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>) &bull;
                    Duration: <strong><?php echo (int)$plan['duration_weeks']; ?> Weeks</strong>
                    <?php if (!empty($plan['start_date']) && !empty($plan['end_date'])): ?>
                        &bull; Cycle: <strong><?php echo date('M d, Y', strtotime($plan['start_date'])); ?> &rarr; <?php echo date('M d, Y', strtotime($plan['end_date'])); ?></strong>
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($proposal['id'])): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$proposal['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm px-3 shadow-sm">
                        <i class="bi bi-file-earmark-text me-1"></i> View Proposal
                    </a>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$plan['group_id'] . '/planning', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-sm">
                    <i class="bi bi-arrow-repeat me-1"></i> Planning Wizard
                </a>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$plan['group_id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-list-check me-1"></i> Group Progress View
                </a>
                <?php if ($plan['status'] === 'approved'): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'] . '/reschedule', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm px-3 shadow-sm text-dark fw-semibold">
                        <i class="bi bi-calendar2-range me-1"></i> Reschedule Project
                    </a>
                <?php else: ?>
                    <?php $canApprove = (($proposalStatus ?? '') === 'approved'); ?>
                    <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Officially approve this weekly project plan? This will instantiate active weekly student tasks.">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" class="btn btn-success btn-sm px-3 shadow-sm fw-semibold" <?php echo !$canApprove ? 'disabled title="Project Proposal must be approved first"' : ''; ?>>
                            <i class="bi bi-check-lg me-1"></i> Approve Weekly Plan
                        </button>
                    </form>
                    <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to request revisions on this weekly project plan?">
                        <?php echo Csrf::field(); ?>
                        <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="feedback_text" value="Revision required on weekly plan.">
                        <button type="submit" class="btn btn-outline-danger btn-sm px-3 shadow-sm fw-semibold">
                            <i class="bi bi-x-circle me-1"></i> Request Revision
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Status Alert Banner -->
    <div class="col-12">
        <?php if (($proposalStatus ?? '') !== 'approved'): ?>
            <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center gap-3 p-3 mb-3">
                <i class="bi bi-info-circle-fill fs-3 text-warning"></i>
                <div class="flex-grow-1">
                    <h6 class="fw-bold mb-1">Proposal Approval Required Prior to Weekly Plan Activation</h6>
                    <p class="small mb-0 text-dark">
                        The FYP Project Proposal is currently in <strong><?php echo ucfirst($proposalStatus ?? 'pending'); ?></strong> status. The Primary Supervisor must approve the project proposal before the weekly plan can be approved and weekly tasks activated.
                        <?php if (!empty($proposal['id'])): ?>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$proposal['id'], ENT_QUOTES, 'UTF-8'); ?>" class="fw-semibold text-primary ms-1">Review Proposal &rarr;</a>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($plan['status'] === 'revision_required'): ?>
            <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center gap-3 p-3 mb-3">
                <i class="bi bi-exclamation-octagon-fill fs-3 text-danger"></i>
                <div class="flex-grow-1">
                    <h6 class="fw-bold mb-1">Plan Revision Requested</h6>
                    <p class="small mb-1 text-dark">
                        This student-proposed plan was sent back to the Group Leader for revision.
                    </p>
                    <?php if (!empty($plan['supervisor_feedback'])): ?>
                        <div class="p-2 bg-white rounded border small mt-2">
                            <strong>Feedback sent to Group Leader:</strong><br>
                            <?php echo htmlspecialchars($plan['supervisor_feedback'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php elseif ($plan['status'] === 'pending_review'): ?>
            <div class="alert alert-info border-0 shadow-sm d-flex align-items-center gap-3 p-3 mb-3">
                <i class="bi bi-calendar-check-fill fs-3 text-info"></i>
                <div class="flex-grow-1">
                    <h6 class="fw-bold mb-1">Student-Proposed Weekly Plan Awaiting Supervisor Review</h6>
                    <p class="small mb-0 text-dark">
                        The Group Leader submitted a custom <strong><?php echo (int)$plan['duration_weeks']; ?>-week</strong> development schedule with week-by-week deliverables. You can review the breakdown below. Once satisfied (and once the proposal is approved), click <strong>"Approve Weekly Plan"</strong> to activate student task tracking. If adjustments are needed, click <strong>"Request Revision"</strong>.
                    </p>
                </div>
            </div>
        <?php elseif ($plan['status'] === 'draft'): ?>
            <div class="alert alert-secondary border-0 shadow-sm d-flex align-items-center gap-3 p-3 mb-3">
                <i class="bi bi-pencil-square fs-3 text-secondary"></i>
                <div class="flex-grow-1">
                    <h6 class="fw-bold mb-1">Draft Weekly Plan Preview</h6>
                    <p class="small mb-0 text-dark">
                        This plan is currently in draft preview mode.
                    </p>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-3 p-3 mb-3">
                <i class="bi bi-check-circle-fill fs-3 text-success"></i>
                <div class="flex-grow-1">
                    <h6 class="fw-bold mb-1">
                        <?php echo !empty($plan['is_rescheduled']) ? "Approved &amp; Active Revised Plan (v{$plan['version_no']})" : "Approved &amp; Active Plan (v{$plan['version_no']})"; ?>
                    </h6>
                    <p class="small mb-0 text-dark">
                        Officially approved<?php echo !empty($plan['reviewed_at']) ? (' on <strong>' . date('M d, Y h:i A', strtotime($plan['reviewed_at'])) . '</strong>') : ''; ?>. Weekly student tasks are active in the system.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Summary Metrics -->
    <div class="col-12">
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm rounded-3 p-3 bg-white">
                    <span class="text-secondary small fw-semibold text-uppercase">Project Weeks</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)$plan['duration_weeks']; ?></h3>
                    <span class="text-muted small">Tue&ndash;Mon PKT cycle</span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-primary">
                    <span class="text-primary small fw-semibold text-uppercase">Planned Modules</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo count($modules); ?></h3>
                    <span class="text-muted small">Topologically sorted</span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-info">
                    <span class="text-info small fw-semibold text-uppercase">Total Planned Tasks</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo count($tasks); ?></h3>
                    <span class="text-muted small">Individual student assignments</span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-success">
                    <span class="text-success small fw-semibold text-uppercase">Group Members</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo count($members); ?></h3>
                    <span class="text-muted small">Available for task allocation</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Week-by-Week Timeline -->
    <div class="col-12">
        <h4 class="fw-bold text-dark mb-3">Weekly Schedule &amp; Task Breakdown</h4>

        <div class="timeline-container d-flex flex-column gap-4">
            <?php foreach ($timeline as $w): ?>
                <?php
                $weekNum = $w['week_number'];
                $weekTasks = $tasksByWeek[$weekNum] ?? [];
                $weekModules = array_filter($modules, fn($m) => (int)$m['target_week'] === $weekNum);
                ?>
                <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden" id="week-card-<?php echo $weekNum; ?>">
                    <div class="card-header bg-light border-bottom py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary px-3 py-2 fs-6">Week <?php echo $weekNum; ?></span>
                            <div>
                                <span class="fw-bold text-dark">
                                    <?php echo date('D, M d', strtotime($w['cycle_start_pkt'])); ?> &rarr; <?php echo date('D, M d, Y', strtotime($w['cycle_end_pkt'])); ?>
                                </span>
                                <span class="badge bg-light text-secondary border ms-2">Deadline: Mon 23:59:59 PKT</span>
                            </div>
                        </div>
                        <div>
                            <?php if (!empty($weekModules)): ?>
                                <span class="badge bg-info-subtle text-info border border-info-subtle me-1">
                                    Focus: <?php echo implode(', ', array_map(fn($m) => htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'), $weekModules)); ?>
                                </span>
                            <?php endif; ?>
                            <span class="badge bg-secondary-subtle text-secondary border">
                                <?php echo count($weekTasks); ?> Task<?php echo count($weekTasks) === 1 ? '' : 's'; ?>
                            </span>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <?php if (empty($weekTasks)): ?>
                            <div class="p-3 text-center text-muted small bg-light rounded">
                                <i class="bi bi-calendar-check me-1"></i> No individual tasks scheduled for Week <?php echo $weekNum; ?>.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light small">
                                        <tr>
                                            <th style="width: 25%;">Task Title &amp; Description</th>
                                            <th style="width: 20%;">Expected Deliverable</th>
                                            <th style="width: 15%;">Required Skills</th>
                                            <th style="width: 10%;">Priority</th>
                                            <th style="width: 18%;">Assigned Student</th>
                                            <th style="width: 12%;" class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="small">
                                        <?php foreach ($weekTasks as $t): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                    <div class="text-muted small text-truncate" style="max-width: 280px;" title="<?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge bg-light text-dark border">
                                                        <i class="bi bi-file-earmark-check me-1 text-primary"></i>
                                                        <?php echo htmlspecialchars($t['expected_deliverable'] ?? 'Deliverable Artifact', ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if (!empty($t['required_skills'])): ?>
                                                        <div class="d-flex flex-wrap gap-1">
                                                            <?php foreach ($t['required_skills'] as $sk): ?>
                                                                <span class="badge bg-secondary-subtle text-secondary border" title="Min Proficiency: <?php echo ucfirst($sk['min_proficiency']); ?>">
                                                                    <?php echo htmlspecialchars($sk['skill_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                                </span>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-muted small">&mdash;</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php
                                                    $pBadge = match ($t['priority']) {
                                                        'urgent' => 'bg-danger text-white',
                                                        'high' => 'bg-warning text-dark',
                                                        'medium' => 'bg-primary-subtle text-primary border border-primary-subtle',
                                                        default => 'bg-light text-secondary border',
                                                    };
                                                    ?>
                                                    <span class="badge <?php echo $pBadge; ?>">
                                                        <?php echo ucfirst($t['priority']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if (!empty($t['assigned_student_id'])): ?>
                                                        <div class="fw-semibold text-dark">
                                                            <i class="bi bi-person-check-fill text-success me-1"></i>
                                                            <?php echo htmlspecialchars($t['assigned_student_name'] ?? 'Assigned Student', ENT_QUOTES, 'UTF-8'); ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                            <i class="bi bi-person-x me-1"></i> Unassigned
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-info btn-recommendation" data-task-id="<?php echo (int)$t['id']; ?>" data-task-title="<?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>" title="Skill-based Student Recommendation">
                                                            <i class="bi bi-stars"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-outline-secondary btn-edit-task" 
                                                                data-task-id="<?php echo (int)$t['id']; ?>"
                                                                data-title="<?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-description="<?php echo htmlspecialchars($t['description'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-deliverable="<?php echo htmlspecialchars($t['expected_deliverable'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-week="<?php echo (int)$t['week_number']; ?>"
                                                                data-priority="<?php echo htmlspecialchars($t['priority'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-assignee="<?php echo (int)($t['assigned_student_id'] ?? 0); ?>"
                                                                title="Edit Task Details">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Before & After Schedule Comparison (When Viewing Rescheduled Draft or Approved Revision) -->
    <?php if (!empty($plan['is_rescheduled'])): ?>
        <div class="col-12 mt-2">
            <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
                <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="bi bi-arrow-left-right text-primary me-2"></i>Before &amp; After Schedule Comparison
                        </h5>
                        <small class="text-secondary">Comparing Plan v<?php echo (int)($parentPlan['version_no'] ?? 1); ?> (Original) with Plan v<?php echo (int)$plan['version_no']; ?> (Revised Schedule)</small>
                    </div>
                    <?php if ($plan['status'] === 'draft'): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2">
                            Draft Preview &mdash; Awaiting Approval
                        </span>
                    <?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 font-sans-serif small">
                        <thead class="table-light text-secondary text-uppercase">
                            <tr>
                                <th>Deliverable / Task</th>
                                <th>Assignee</th>
                                <th>Original Week &amp; Due</th>
                                <th>Revised Week &amp; Due</th>
                                <th>Current Status</th>
                                <th>Preservation &amp; Scheduling Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tasks as $t): ?>
                                <?php
                                $state = $t['weekly_task_state'] ?? 'pending';
                                $origWeek = (int)$t['week_number']; // In revised plan, week_number is the target week
                                $isCompleted = ($state === 'approved');
                                $isSubmitted = ($state === 'submitted');
                                $revisedTimeline = $timeline[$t['week_number']] ?? null;
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($t['expected_deliverable'] ?? '', ENT_QUOTES, 'UTF-8'); ?></small>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($t['assigned_student_name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if (!empty($t['assigned_student_roll_no'])): ?>
                                            <small class="text-muted d-block"><?php echo htmlspecialchars($t['assigned_student_roll_no'], ENT_QUOTES, 'UTF-8'); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($t['weekly_task_due_at'])): ?>
                                            <span class="small font-monospace text-secondary">
                                                <?php echo date('M d, Y', strtotime($t['weekly_task_due_at'])); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace me-1">Week <?php echo (int)$t['week_number']; ?></span>
                                        <?php if ($revisedTimeline): ?>
                                            <span class="small font-monospace fw-semibold text-primary">
                                                <?php echo date('M d, Y', strtotime($revisedTimeline['due_at_pkt'])); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isCompleted): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="bi bi-check-circle-fill me-1"></i> Approved
                                            </span>
                                        <?php elseif ($isSubmitted): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                                <i class="bi bi-file-earmark-check me-1"></i> Submitted
                                            </span>
                                        <?php elseif ($state === 'in_progress'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                In-Progress (<?php echo (int)($t['progress_percent'] ?? 0); ?>%)
                                            </span>
                                        <?php elseif ($state === 'changes_requested'): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                Revision Requested
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isCompleted): ?>
                                            <span class="badge bg-success text-white">✓ 100% Preserved (Unchanged)</span>
                                        <?php elseif ($isSubmitted): ?>
                                            <span class="badge bg-info text-dark">✓ Submission &amp; Evidence Preserved</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary text-white">
                                                <i class="bi bi-shuffle me-1"></i> Redistributed to Week <?php echo (int)$t['week_number']; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($plan['status'] === 'draft'): ?>
                    <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['parent_plan_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-danger">
                            <i class="bi bi-x-circle me-1"></i> Cancel &amp; Discard Revised Draft
                        </a>
                        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'] . '/reschedule/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" data-confirm="Officially activate this revised schedule? This will update weekly task deadlines and notify all students.">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="btn btn-success px-4 py-2 shadow fw-bold">
                                <i class="bi bi-check2-circle me-1"></i> Approve &amp; Activate Revised Plan (v<?php echo (int)$plan['version_no']; ?>)
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Rescheduling Audit & Revision History -->
    <?php if (!empty($reschedulingHistory)): ?>
        <div class="col-12 mt-2">
            <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
                <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">
                    <i class="bi bi-clock-history text-secondary me-2"></i>Historical Rescheduling &amp; Deadline Revisions
                </h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 font-sans-serif small">
                        <thead class="table-light text-secondary text-uppercase">
                            <tr>
                                <th>Revision Date</th>
                                <th>Authorized Supervisor</th>
                                <th>Rescheduled At</th>
                                <th>New Duration</th>
                                <th>Tasks Redistributed</th>
                                <th>Completed Preserved</th>
                                <th>Justification / Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reschedulingHistory as $rh): ?>
                                <tr>
                                    <td><?php echo date('M d, Y · h:i A', strtotime($rh['created_at'])); ?></td>
                                    <td class="fw-semibold text-dark"><?php echo htmlspecialchars($rh['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><span class="badge bg-light text-dark border">Week <?php echo (int)$rh['rescheduled_at_week']; ?></span></td>
                                    <td><span class="badge bg-primary-subtle text-primary border"><?php echo (int)$rh['remaining_weeks']; ?> Remaining Wks</span></td>
                                    <td class="text-center font-monospace fw-bold text-primary"><?php echo (int)$rh['tasks_rescheduled_count']; ?></td>
                                    <td class="text-center font-monospace fw-bold text-success"><?php echo (int)$rh['completed_tasks_preserved_count']; ?></td>
                                    <td class="text-muted"><?php echo htmlspecialchars($rh['reason'], ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>

<!-- Edit Task Modal -->
<div class="modal fade" id="editTaskModal" tabindex="-1" aria-labelledby="editTaskModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="" method="POST" id="editTaskForm">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="plan_id" value="<?php echo (int)$plan['id']; ?>">
                
                <div class="modal-header border-bottom py-3">
                    <h5 class="modal-title fw-bold text-dark" id="editTaskModalLabel"><i class="bi bi-pencil-square me-2 text-primary"></i> Edit Planned Task</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="modal_title" class="form-label small fw-semibold text-dark">Task Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="modal_title" name="title" required>
                    </div>
                    <div class="mb-3">
                        <label for="modal_description" class="form-label small fw-semibold text-dark">Task Description</label>
                        <textarea class="form-control" id="modal_description" name="description" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="modal_deliverable" class="form-label small fw-semibold text-dark">Expected Deliverable</label>
                        <input type="text" class="form-control" id="modal_deliverable" name="expected_deliverable">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="modal_week_number" class="form-label small fw-semibold text-dark">Project Week</label>
                            <input type="number" class="form-control" id="modal_week_number" name="week_number" min="1" max="<?php echo (int)$plan['duration_weeks']; ?>" required>
                        </div>
                        <div class="col-6">
                            <label for="modal_priority" class="form-label small fw-semibold text-dark">Priority</label>
                            <select class="form-select" id="modal_priority" name="priority">
                                <option value="low">Low</option>
                                <option value="medium">Medium</option>
                                <option value="high">High</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="modal_assigned_student_id" class="form-label small fw-semibold text-dark">Assigned Group Member</label>
                        <select class="form-select" id="modal_assigned_student_id" name="assigned_student_id">
                            <option value="">-- Unassigned --</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?php echo (int)$m['student_id']; ?>">
                                    <?php echo htmlspecialchars($m['student_name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($m['roll_no'] ?? $m['student_email'], ENT_QUOTES, 'UTF-8'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-top py-2 bg-light">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save Task Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Skill-Based Recommendation Modal -->
<div class="modal fade" id="recommendationModal" tabindex="-1" aria-labelledby="recommendationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <div>
                    <h5 class="modal-title fw-bold text-dark" id="recommendationModalLabel">
                        <i class="bi bi-stars text-warning me-2"></i> Hybrid Skill-Based Recommendations
                    </h5>
                    <small class="text-secondary" id="recTaskTitleHeading">Evaluating eligible group members...</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Scoring Formula Info Box -->
                <div class="p-2 mb-3 bg-light rounded border text-secondary small d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-info-circle text-primary me-1"></i> <strong>Formula:</strong> 50% Skill Coverage + 20% Proficiency + 20% Workload Availability + 10% Past Performance</span>
                    <span class="badge bg-dark text-white">Rule-Based Scoring</span>
                </div>

                <div id="recLoadingSpinner" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Calculating candidate scores...</span>
                    </div>
                    <p class="text-secondary small mt-2">Computing student profile coverage and workload metrics...</p>
                </div>

                <div id="recResultsContainer" style="display: none;">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>Rank &amp; Student</th>
                                    <th>Overall Score</th>
                                    <th>Skill Coverage (50%)</th>
                                    <th>Proficiency (20%)</th>
                                    <th>Workload (20%)</th>
                                    <th>Past Performance (10%)</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody id="recTableBody" class="small">
                            </tbody>
                        </table>
                    </div>
                </div>

                <div id="recErrorAlert" class="alert alert-danger mb-0" style="display: none;">
                </div>
            </div>
            <div class="modal-footer border-top py-2 bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
            </div>
        </div>
    </div>
</div>



<script>
document.addEventListener('DOMContentLoaded', function() {
    const editModal = new bootstrap.Modal(document.getElementById('editTaskModal'));
    const recModal = new bootstrap.Modal(document.getElementById('recommendationModal'));
    const baseUrl = '<?php echo $baseUrl; ?>';

    // Edit Task Modal Trigger
    document.querySelectorAll('.btn-edit-task').forEach(btn => {
        btn.addEventListener('click', function() {
            const taskId = this.dataset.taskId;
            document.getElementById('editTaskForm').action = `${baseUrl}/supervisor/planned-tasks/${taskId}`;
            document.getElementById('modal_title').value = this.dataset.title;
            document.getElementById('modal_description').value = this.dataset.description;
            document.getElementById('modal_deliverable').value = this.dataset.deliverable;
            document.getElementById('modal_week_number').value = this.dataset.week;
            document.getElementById('modal_priority').value = this.dataset.priority;
            document.getElementById('modal_assigned_student_id').value = this.dataset.assignee || '';
            editModal.show();
        });
    });

    // Skill Recommendation Modal Trigger
    let currentRecTaskId = null;
    document.querySelectorAll('.btn-recommendation').forEach(btn => {
        btn.addEventListener('click', function() {
            currentRecTaskId = this.dataset.taskId;
            document.getElementById('recTaskTitleHeading').textContent = `Task: ${this.dataset.taskTitle}`;
            document.getElementById('recLoadingSpinner').style.display = 'block';
            document.getElementById('recResultsContainer').style.display = 'none';
            document.getElementById('recErrorAlert').style.display = 'none';
            recModal.show();

            fetch(`${baseUrl}/api/tasks/${currentRecTaskId}/recommendations`)
                .then(res => res.json())
                .then(res => {
                    document.getElementById('recLoadingSpinner').style.display = 'none';
                    if (!res.success) {
                        document.getElementById('recErrorAlert').textContent = res.error || 'Failed to fetch recommendations.';
                        document.getElementById('recErrorAlert').style.display = 'block';
                        return;
                    }

                    const recs = res.data.recommendations || [];
                    const tbody = document.getElementById('recTableBody');
                    tbody.innerHTML = '';

                    if (recs.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No eligible group members found.</td></tr>';
                    } else {
                        recs.forEach(r => {
                            const tr = document.createElement('tr');
                            const badgeColor = r.final_score >= 70 ? 'bg-success' : (r.final_score >= 50 ? 'bg-primary' : 'bg-secondary');
                            tr.innerHTML = `
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge ${badgeColor}">#${r.rank}</span>
                                        <div>
                                            <div class="fw-bold text-dark">${r.student_name}</div>
                                            <div class="text-muted small">${r.roll_no || r.student_email}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge ${badgeColor} fs-6">${r.final_score}%</span>
                                </td>
                                <td>
                                    <span class="fw-semibold">${r.components.skill_coverage_score}%</span>
                                    <div class="text-muted small">${r.components.matched_skills_count}/${r.components.required_skills_count} skills</div>
                                </td>
                                <td>
                                    <span class="fw-semibold">${r.components.proficiency_suitability_score}%</span>
                                </td>
                                <td>
                                    <span class="fw-semibold">${r.components.workload_availability_score}%</span>
                                    <div class="text-muted small">${r.components.active_unfinished_tasks} active tasks</div>
                                </td>
                                <td>
                                    <span class="fw-semibold">${r.components.previous_performance_score}%</span>
                                    <div class="text-muted small">${r.components.historical_completed_tasks > 0 ? (r.components.historical_on_time_tasks + ' on-time') : 'Neutral baseline'}</div>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-success btn-select-candidate" data-student-id="${r.student_id}">
                                        <i class="bi bi-check2"></i> Assign
                                    </button>
                                </td>
                            `;
                            tbody.appendChild(tr);
                        });
                    }

                    document.getElementById('recResultsContainer').style.display = 'block';

                    // Attach Assign action to automatically populate edit form and trigger confirmation
                    document.querySelectorAll('.btn-select-candidate').forEach(selBtn => {
                        selBtn.addEventListener('click', function() {
                            const studentId = this.dataset.studentId;
                            recModal.hide();
                            // Trigger edit task with this student
                            const editBtn = document.querySelector(`.btn-edit-task[data-task-id="${currentRecTaskId}"]`);
                            if (editBtn) {
                                editBtn.dataset.assignee = studentId;
                                editBtn.click();
                            }
                        });
                    });
                })
                .catch(err => {
                    document.getElementById('recLoadingSpinner').style.display = 'none';
                    document.getElementById('recErrorAlert').textContent = 'Network or server error while computing scores.';
                    document.getElementById('recErrorAlert').style.display = 'block';
                });
        });
    });
});
</script>
