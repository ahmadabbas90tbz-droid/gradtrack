<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3 justify-content-center">
    <div class="col-12 col-xl-10">
        <!-- Header Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/student/reports'); ?>
        </div>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">Submit Weekly Progress Report</h2>
                <p class="text-secondary small mb-0">
                    Report your weekly FYP contributions, link your progress to group tasks, and attach evidence.
                </p>
            </div>
            <div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3">
                    <i class="bi bi-clock-history me-1"></i> My Report History
                </a>
            </div>
        </div>

        <!-- Submission Schedule Notice Card -->
        <div class="card border-0 shadow-sm rounded-3 bg-white mb-4">
            <div class="card-body p-3">
                <div class="row g-2 align-items-center">
                    <div class="col-md-7">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                                Week <?php echo (int)$calendar['current_week']; ?> of <?php echo (int)$calendar['duration_weeks']; ?>
                            </span>
                            <span class="text-dark fw-semibold small">
                                Reporting Period: <?php echo htmlspecialchars($calendar['start_date']); ?> to <?php echo htmlspecialchars($calendar['end_date']); ?>
                            </span>
                        </div>
                        <div class="text-muted small mt-1">
                            <i class="bi bi-calendar-check me-1 text-primary"></i> Target Submission Deadline: 
                            <strong class="text-dark">Sunday, 11:59 PM (Pakistan Time)</strong>
                        </div>
                    </div>
                    <div class="col-md-5 text-md-end">
                        <?php if (!empty($calendar['is_after_target'])): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                <i class="bi bi-exclamation-circle me-1"></i> Submitting in Monday Grace Period (Late against Sunday target)
                            </span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                <i class="bi bi-clock me-1"></i> On-Time Window Active
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Progress Report Form Card -->
        <div class="card border-0 shadow-sm rounded-3 bg-white p-4">
            <?php
            $selectedTaskIds = old('task_ids', $linkedTaskIds ?? []);
            if (!is_array($selectedTaskIds)) {
                $selectedTaskIds = [$selectedTaskIds];
            }
            $selectedTaskIds = array_map('intval', $selectedTaskIds);
            ?>
            <form action="<?php echo htmlspecialchars($baseUrl . '/student/reports/submit', ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data">
                <?php echo \App\Core\Csrf::field(); ?>
                <input type="hidden" name="week_number" value="<?php echo (int)$calendar['current_week']; ?>">
                <input type="hidden" name="period_start_date" value="<?php echo htmlspecialchars($calendar['start_date'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="period_end_date" value="<?php echo htmlspecialchars($calendar['end_date'], ENT_QUOTES, 'UTF-8'); ?>">

                <!-- Auto-Filled Read-Only Meta Row -->
                <div class="row g-3 mb-4 bg-light p-3 rounded-2 border">
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Project Name</label>
                        <input type="text" class="form-control form-control-sm bg-white" value="<?php echo htmlspecialchars($group['title'] ?? $group['group_code'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">FYP Group</label>
                        <input type="text" class="form-control form-control-sm bg-white" value="<?php echo htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Student Contributor</label>
                        <input type="text" class="form-control form-control-sm bg-white fw-bold" value="<?php echo htmlspecialchars($user['name'] . (!empty($user['username']) ? ' (@' . $user['username'] . ')' : ''), ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($isLeader) ? ' (Group Leader - Self Report)' : ''; ?>" readonly>
                    </div>
                </div>

                <!-- Section: Linked Group Tasks -->
                <div class="mb-4">
                    <label class="form-label fw-bold text-dark">
                        <i class="bi bi-link-45deg me-1 text-primary"></i> Tasks Worked On This Week
                    </label>
                    <div class="form-text mb-2">
                        Select one or more group tasks you contributed to during this reporting cycle. If reporting useful project work that does not yet have a formal task, you can leave this unselected and describe it below.
                    </div>
                    <?php if (empty($tasks)): ?>
                        <div class="alert alert-light border small text-muted">
                            No tasks created yet in this group. You can still submit your progress report below to notify the Group Leader.
                        </div>
                    <?php else: ?>
                        <div class="border rounded p-3 d-flex flex-column gap-2" style="max-height: 200px; overflow-y: auto;">
                            <?php foreach ($tasks as $t): ?>
                                <?php if (empty($t['is_archived'])): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="task_ids[]" value="<?php echo (int)$t['id']; ?>" id="task_chk_<?php echo (int)$t['id']; ?>"
                                            <?php echo in_array((int)$t['id'], $selectedTaskIds, true) ? 'checked' : ''; ?>>
                                        <label class="form-check-label small" for="task_chk_<?php echo (int)$t['id']; ?>">
                                            <strong><?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <span class="badge bg-light text-secondary border ms-1"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $t['status']))); ?></span>
                                            <?php if (!empty($t['expected_deliverable'])): ?>
                                                &mdash; <span class="text-muted"><?php echo htmlspecialchars($t['expected_deliverable']); ?></span>
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Section: Work Completed & Description -->
                <div class="mb-4">
                    <label for="work_completed" class="form-label fw-bold text-dark">
                        Work Completed This Week <span class="text-danger">*</span>
                    </label>
                    <textarea class="form-control <?= has_error('work_completed') ? 'is-invalid' : '' ?>" id="work_completed" name="work_completed" rows="2" placeholder="Summary of specific deliverables, milestones, experiments, or modules completed this week..." required><?php echo htmlspecialchars(old('work_completed', $existingReport['work_completed'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <?= form_error('work_completed') ?>
                </div>

                <div class="mb-4">
                    <label for="detailed_description" class="form-label fw-bold text-dark">
                        Detailed Work Description &amp; Technical Methodologies <span class="text-danger">*</span>
                    </label>
                    <textarea class="form-control <?= has_error('detailed_description') ? 'is-invalid' : '' ?>" id="detailed_description" name="detailed_description" rows="4" placeholder="Detail the steps taken, tools used (e.g. Python libraries, CAD software, Wireshark, circuit testers, React, MySQL), algorithms, or research papers reviewed..." required><?php echo htmlspecialchars(old('detailed_description', $existingReport['detailed_description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <?= form_error('detailed_description') ?>
                </div>

                <!-- Section: Challenges Faced & Next Week -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="challenges_faced" class="form-label fw-bold text-dark">Problems / Challenges Faced</label>
                        <textarea class="form-control <?= has_error('challenges_faced') ? 'is-invalid' : '' ?>" id="challenges_faced" name="challenges_faced" rows="3" placeholder="Any technical hurdles, bugs, hardware issues, or delays encountered..."><?php echo htmlspecialchars(old('challenges_faced', $existingReport['challenges_faced'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <?= form_error('challenges_faced') ?>
                    </div>
                    <div class="col-md-6">
                        <label for="next_week_plan" class="form-label fw-bold text-dark">Next Week's Planned Work</label>
                        <textarea class="form-control <?= has_error('next_week_plan') ? 'is-invalid' : '' ?>" id="next_week_plan" name="next_week_plan" rows="3" placeholder="Tasks and deliverables targeted for the upcoming reporting period..."><?php echo htmlspecialchars(old('next_week_plan', $existingReport['next_week_plan'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <?= form_error('next_week_plan') ?>
                    </div>
                </div>

                <!-- Section: Evidence Attachments -->
                <div class="mb-4">
                    <label for="evidence_files" class="form-label fw-bold text-dark">
                        <i class="bi bi-paperclip me-1 text-primary"></i> Supporting Evidence / Attachments
                    </label>
                    <input class="form-control <?= has_error('evidence_files') ? 'is-invalid' : '' ?>" type="file" id="evidence_files" name="evidence_files[]" multiple accept=".jpg,.jpeg,.png,.pdf,.txt,.zip">
                    <?= form_error('evidence_files') ?>
                    <div class="form-text">
                        Attach multiple evidence documents if needed. Supported formats: <strong>JPG, JPEG, PNG, PDF, TXT, ZIP</strong> (Max 20MB per file). Evidence is securely stored and accessible to your Group Leader and Supervisor.
                    </div>
                    <?php if (!empty($old)): ?>
                        <div class="alert alert-info py-2 px-3 small mt-2 mb-0">
                            <i class="bi bi-info-circle me-1"></i> If you selected supporting evidence files previously, please re-attach them before submitting.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Submit Button -->
                <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                    <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/student/reports'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary gt-smart-back-btn" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold">
                        <i class="bi bi-send-fill me-1"></i> Submit Weekly Progress Report
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
