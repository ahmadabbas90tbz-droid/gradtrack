<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/plans/' . (int)$plan['id']); ?>
        </div>
        <div>
            <h2 class="fw-bold text-dark mb-0">Dynamic Project Weekly Rescheduling</h2>
            <p class="text-secondary small mb-0">Adjust project duration or deadline without altering completed work or submission history. Unfinished tasks are automatically redistributed.</p>
        </div>
    </div>

    <!-- Preservation Safety Guarantee Alert -->
    <div class="col-12">
        <div class="alert alert-info border-0 shadow-sm d-flex align-items-center gap-3 p-3">
            <i class="bi bi-shield-check fs-2 text-info"></i>
            <div class="flex-grow-1">
                <h6 class="fw-bold mb-1">Critical Task Preservation Active</h6>
                <p class="small mb-0 text-dark">
                    Completed/Approved tasks (<strong><?php echo count($completed_tasks); ?></strong>) and Submitted tasks awaiting review (<strong><?php echo count($submitted_tasks); ?></strong>) will remain completely untouched. Their completion timestamps, submission evidence, and reviews are permanently preserved. Only unfinished tasks (<strong><?php echo (int)$remaining_tasks_count; ?></strong>) will be redistributed across the newly selected remaining weeks.
                </p>
            </div>
        </div>
    </div>

    <!-- Current Project Progress & Workload State -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <div class="row g-3">
                <div class="col-md-6">
                    <span class="badge bg-light text-secondary border font-monospace mb-2"><?php echo htmlspecialchars($plan['group_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <h4 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($plan['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                    <p class="text-secondary small mb-3">
                        Class: <?php echo htmlspecialchars($plan['class_name'] . ' (' . $plan['class_code'] . ')', ENT_QUOTES, 'UTF-8'); ?> &bull;
                        Group: <strong><?php echo htmlspecialchars($plan['group_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    </p>

                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                            <i class="bi bi-calendar-event me-1"></i> Original Duration: <strong><?php echo (int)$total_duration_weeks; ?> Weeks</strong>
                        </span>
                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-3 py-2">
                            <i class="bi bi-hourglass-split me-1"></i> Current Week: <strong>Week <?php echo (int)$current_week; ?></strong>
                        </span>
                        <span class="badge bg-secondary-subtle text-secondary border px-3 py-2">
                            <i class="bi bi-clock me-1"></i> Expected Finish: <?php echo date('M d, Y', strtotime($original_end_date)); ?>
                        </span>
                    </div>
                </div>

                <div class="col-md-6 border-start-md ps-md-4">
                    <span class="text-secondary small fw-bold text-uppercase d-block mb-2">Live Task Portfolio Breakdown</span>
                    <div class="row g-2">
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border bg-success-subtle text-success text-center">
                                <span class="fs-4 fw-bold d-block"><?php echo count($completed_tasks); ?></span>
                                <small class="fw-semibold">Approved (Done)</small>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border bg-info-subtle text-info-emphasis text-center">
                                <span class="fs-4 fw-bold d-block"><?php echo count($submitted_tasks); ?></span>
                                <small class="fw-semibold">Submitted Review</small>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border bg-primary-subtle text-primary text-center">
                                <span class="fs-4 fw-bold d-block"><?php echo count($in_progress_tasks); ?></span>
                                <small class="fw-semibold">In-Progress</small>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border bg-warning-subtle text-warning-emphasis text-center">
                                <span class="fs-4 fw-bold d-block"><?php echo count($pending_tasks); ?></span>
                                <small class="fw-semibold">Pending</small>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border bg-danger-subtle text-danger text-center">
                                <span class="fs-4 fw-bold d-block"><?php echo count($overdue_tasks); ?></span>
                                <small class="fw-semibold">Overdue</small>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border bg-light text-dark text-center">
                                <span class="fs-4 fw-bold d-block"><?php echo (int)$remaining_workload_points; ?></span>
                                <small class="fw-semibold">Remaining Pts</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Rescheduling Configuration Form -->
    <div class="col-12">
        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'] . '/reschedule/preview', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="rescheduleForm" class="needs-validation">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">

            <div class="card border-0 shadow-sm rounded-3 bg-white mb-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="fw-bold text-dark mb-0">1. Select New Remaining Project Timeline</h5>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-12">
                            <label class="form-label fw-bold text-dark mb-2">
                                How Many Remaining Weeks Available for Finishing Outstanding Work? <span class="text-danger">*</span>
                            </label>

                            <!-- Quick Preset Pills for Remaining Weeks -->
                            <div class="d-flex flex-wrap gap-2 mb-3" id="remainingWeekPills">
                                <?php foreach ([1, 2, 3, 4, 5, 6, 8, 10] as $rw): ?>
                                    <button type="button" 
                                            class="btn btn-outline-primary px-3 py-2 rw-pill <?php echo ($remaining_weeks === $rw) ? 'active' : ''; ?>"
                                            data-rw="<?php echo $rw; ?>">
                                        <span class="fw-bold"><?php echo $rw; ?> Remaining Week<?php echo ($rw > 1 ? 's' : ''); ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <div class="row g-3 align-items-end">
                                <div class="col-md-5">
                                    <label for="remaining_weeks" class="form-label small fw-semibold text-secondary">Custom Number of Remaining Weeks</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" id="remaining_weeks" name="remaining_weeks" min="1" max="52" value="<?php echo $remaining_weeks; ?>" required>
                                        <span class="input-group-text">Weeks from now</span>
                                    </div>
                                    <div class="form-text small">Unfinished tasks will be redistributed starting from Week <?php echo (int)$current_week; ?>.</div>
                                </div>

                                <div class="col-md-4">
                                    <label for="new_final_date" class="form-label small fw-semibold text-secondary">OR Pick New Final Completion Date</label>
                                    <input type="date" class="form-control" id="new_final_date" name="new_final_date">
                                    <div class="form-text small">System calculates weeks to this cutoff automatically.</div>
                                </div>

                                <div class="col-md-3">
                                    <div class="p-2 bg-light rounded border small text-secondary">
                                        <span class="fw-bold text-dark d-block"><i class="bi bi-calendar-check text-primary me-1"></i> New Total Weeks:</span>
                                        <span id="newTotalWeeksDisplay" class="fs-5 fw-bold text-primary"><?php echo ($current_week - 1) + $remaining_weeks; ?> Weeks</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="reason" class="form-label fw-bold text-dark mb-1">
                                Mandatory Reason for Changing the Deadline / Rescheduling <span class="text-danger">*</span>
                            </label>
                            <textarea class="form-control" id="reason" name="reason" rows="3" placeholder="Explain why the deadline is changing (e.g., University final defense moved up by faculty committee, scope adjustment, medical leave accommodation, semester calendar shift)..." required></textarea>
                            <div class="form-text small text-muted">
                                This justification will be recorded in the audit history and communicated in notification emails to the student team.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: OUTSTANDING WORK SUMMARY -->
            <div class="card border-0 shadow-sm rounded-3 bg-white mb-4">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0">2. Outstanding Tasks to be Redistributed (<?php echo (int)$remaining_tasks_count; ?>)</h5>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-1">
                        Total Effort: <?php echo (int)$remaining_workload_points; ?> Pts
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 font-sans-serif">
                            <thead class="table-light small text-secondary text-uppercase">
                                <tr>
                                    <th>Task Title &amp; Deliverable</th>
                                    <th>Assignee</th>
                                    <th>Current Week</th>
                                    <th>Current Status</th>
                                    <th>Current Deadline</th>
                                    <th>Action in Revised Schedule</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($in_progress_tasks) && empty($pending_tasks) && empty($changes_requested_tasks)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4 text-muted">
                                            <i class="bi bi-check-all fs-3 text-success d-block mb-1"></i>
                                            All tasks for this group are already completed or submitted! No outstanding work to reschedule.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach (array_merge($in_progress_tasks, $pending_tasks, $changes_requested_tasks) as $ut): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($ut['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <small class="text-muted"><?php echo htmlspecialchars($ut['expected_deliverable'], ENT_QUOTES, 'UTF-8'); ?></small>
                                            </td>
                                            <td>
                                                <div class="small fw-semibold text-dark"><?php echo htmlspecialchars($ut['student_name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8'); ?></div>
                                                <small class="text-muted"><?php echo htmlspecialchars($ut['student_roll_no'] ?? '', ENT_QUOTES, 'UTF-8'); ?></small>
                                            </td>
                                            <td><span class="badge bg-light text-dark border">Week <?php echo (int)$ut['week_number']; ?></span></td>
                                            <td>
                                                <?php if ($ut['state'] === 'in_progress'): ?>
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                        In-Progress (<?php echo (int)$ut['progress_percent']; ?>%)
                                                    </span>
                                                <?php elseif ($ut['state'] === 'changes_requested'): ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                        Revision Requested
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                        Pending
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small font-monospace"><?php echo date('M d, Y', strtotime($ut['due_at'])); ?></td>
                                            <td>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                    Will Redistribute &rarr;
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/plans/' . (int)$plan['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-4">
                    <i class="bi bi-x-lg me-1"></i> Cancel Rescheduling
                </a>
                <button type="submit" class="btn btn-warning px-5 py-2 shadow fw-semibold text-dark" id="btnPreviewReschedule">
                    <i class="bi bi-shuffle me-2"></i> Generate Revised Weekly Schedule
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const remainingWeeksInput = document.getElementById('remaining_weeks');
    const newFinalDateInput = document.getElementById('new_final_date');
    const newTotalWeeksDisplay = document.getElementById('newTotalWeeksDisplay');
    const rwPills = document.querySelectorAll('.rw-pill');
    const currentWeek = <?php echo (int)$current_week; ?>;

    function updateTotalWeeks() {
        const rw = parseInt(remainingWeeksInput.value, 10) || 1;
        const total = (currentWeek - 1) + rw;
        newTotalWeeksDisplay.textContent = `${total} Weeks Total`;
    }

    rwPills.forEach(pill => {
        pill.addEventListener('click', function() {
            rwPills.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            remainingWeeksInput.value = this.dataset.rw;
            newFinalDateInput.value = '';
            updateTotalWeeks();
        });
    });

    remainingWeeksInput.addEventListener('input', function() {
        const val = parseInt(this.value, 10);
        rwPills.forEach(p => {
            if (parseInt(p.dataset.rw, 10) === val) {
                p.classList.add('active');
            } else {
                p.classList.remove('active');
            }
        });
        updateTotalWeeks();
    });

    updateTotalWeeks();
});
</script>
