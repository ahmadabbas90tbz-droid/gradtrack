<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3 justify-content-center">
    <div class="col-12 col-xl-10">
        <!-- Header Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/groups/' . (int)$project['id'] . '/tasks'); ?>
        </div>

        <div class="mb-3">
            <h2 class="fw-bold text-dark mb-0">Reschedule Project Timeline</h2>
            <p class="text-secondary small mb-0">
                Adjust project duration and completion deadlines under the Group Leader task management model.
            </p>
        </div>

        <!-- Preservation Guarantee Alert -->
        <div class="alert alert-success border-0 shadow-sm rounded-3 p-3 mb-4">
            <div class="d-flex align-items-start gap-3">
                <i class="bi bi-shield-check fs-3 text-success"></i>
                <div class="small">
                    <strong>Historical Data Protection Guarantee:</strong>
                    Rescheduling this project will <u>NOT</u> erase any historical weekly progress reports, uploaded student evidence attachments, completed task timestamps, or leader reviews. Future reporting calendars are automatically adjusted while preserving all existing student work.
                </div>
            </div>
        </div>

        <!-- Form Card -->
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$project['id'] . '/reschedule', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">

                <!-- Current Timeline Summary -->
                <div class="row g-3 mb-4 bg-light p-3 rounded border">
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-0">Current Duration</label>
                        <div class="fw-bold text-dark fs-6"><?php echo (int)$calendar['duration_weeks']; ?> Weeks</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-0">Elapsed Weeks</label>
                        <div class="fw-bold text-dark fs-6">Week <?php echo (int)$calendar['current_week']; ?> active</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-0">Project Start Date</label>
                        <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($project['start_date'] ?? $calendar['start_date'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-0">Current Target End Date</label>
                        <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($project['target_end_date'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>

                <!-- Reschedule Inputs -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="duration_weeks" class="form-label fw-bold text-dark">
                            New Total Project Duration (Weeks) <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="duration_weeks" name="duration_weeks" required>
                            <?php foreach ([4, 6, 8, 10, 12, 14, 16, 20] as $w): ?>
                                <option value="<?php echo $w; ?>" <?php echo ((int)$calendar['duration_weeks'] === $w) ? 'selected' : ''; ?>>
                                    <?php echo $w; ?> Weeks
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Select the total revised project duration from project start date.</div>
                    </div>

                    <div class="col-md-6">
                        <label for="target_end_date" class="form-label fw-bold text-dark">
                            Or Set Specific Target Completion Date
                        </label>
                        <input type="date" class="form-control" id="target_end_date" name="target_end_date" value="<?php echo htmlspecialchars($project['target_end_date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="form-text">Optional override date for institutional academic calendar alignment.</div>
                    </div>

                    <div class="col-12">
                        <label for="reason" class="form-label fw-bold text-dark">
                            Reason for Rescheduling Timeline (Audit History)
                        </label>
                        <textarea class="form-control" id="reason" name="reason" rows="3" placeholder="Explain the rationale for adjusting project duration (e.g. academic calendar extension, hardware component delivery delays, expanded research scope)..."></textarea>
                    </div>
                </div>

                <!-- Pending Tasks Check -->
                <div class="mb-4">
                    <h6 class="fw-bold text-dark mb-2"><i class="bi bi-list-check me-1 text-primary"></i> Current Active Tasks Status</h6>
                    <p class="text-secondary small mb-2">
                        The Group Leader will be notified of the updated project deadline to adjust any unfinished task due dates if required.
                    </p>
                    <div class="border rounded p-3 bg-light small">
                        <strong>Active Tasks:</strong> <?php echo count($tasks); ?> task(s) registered under this group.
                        Completed tasks remain locked and untouched.
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$project['id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel
                    </a>
                    <button type="submit" class="btn btn-warning px-4 fw-bold text-dark">
                        <i class="bi bi-calendar-check me-1"></i> Approve &amp; Activate Revised Timeline
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
