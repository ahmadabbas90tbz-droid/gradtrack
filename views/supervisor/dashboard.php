<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = $user ?? [];
$supervisorId = (int)($user['id'] ?? 0);
$classes = is_array($classes ?? null) ? $classes : [];
$classOverview = is_array($classOverview ?? null) ? $classOverview : [];
$soloProjects = is_array($soloProjects ?? null) ? $soloProjects : [];
$proposalDeadline = $proposalDeadline ?? [];
$metrics = is_array($metrics ?? null) ? $metrics : [];

$assignedClassesCount = (int)($metrics['total_assigned_classes'] ?? count($classes));
$enrolledStudentsCount = (int)($metrics['total_enrolled_students'] ?? 0);
$soloCount = count($soloProjects);
$supervisedProjectsCount = (int)($metrics['total_supervised_groups'] ?? 0) + $soloCount;
$pendingProposalReviews = (int)($metrics['pending_proposal_reviews'] ?? 0);
$tasksToReview = (int)($metrics['tasks_awaiting_review'] ?? $metrics['awaiting_review'] ?? 0);

// Pending Documentation reviews (real DB count, never hardcoded)
$pendingDocsCount = 0;
try {
    $pendingDocsCount = (int)\App\Core\Database::fetchColumn(
        "SELECT COUNT(*) FROM `thesis_submissions` ts
         JOIN `fyp_groups` fg ON fg.id = ts.group_id
         WHERE (fg.supervisor_id = ? OR fg.id IN (
             SELECT group_id FROM group_supervisors WHERE supervisor_id = ? AND status = 'active'
         )) AND ts.status = 'pending_review'",
        [$supervisorId, $supervisorId]
    );
} catch (\Throwable $e) {}

$departmentName = trim((string)($supervisor['department_name'] ?? ''));
if ($departmentName === '' && !empty($classes[0]['department_name'])) {
    $departmentName = trim((string)$classes[0]['department_name']);
}

$hasDeadline = !empty($proposalDeadline['has_deadline']) && !empty($proposalDeadline['deadline_formatted']);
$canSetDeadline = true;
if (!empty($supCapabilities) && isset($supCapabilities['can_review_proposals'])) {
    $canSetDeadline = !empty($supCapabilities['can_review_proposals']);
}
$selectedClass = !empty($classOverview) ? $classOverview[0] : (!empty($classes) ? $classes[0] : null);
$totalTasksCount = (int)($metrics['total_weekly_tasks'] ?? 0);
$approvedTasksCount = (int)($metrics['approved_tasks'] ?? 0);
$taskCompletionPct = $totalTasksCount > 0 ? (int)round(($approvedTasksCount / $totalTasksCount) * 100) : 0;
?>

<style>
/* Scoped styles for compact Supervisor Dashboard */
.gt-sup-v2-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.gt-sup-v2-kpi:hover {
    border-color: #93c5fd;
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.07);
}
.gt-sup-v2-icon {
    width: 44px;
    height: 44px;
    border-radius: 999px;
    background: #eff6ff;
    color: #2563eb;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    flex-shrink: 0;
}
.gt-sup-v2-kpi-val {
    font-size: 1.8rem;
    font-weight: 800;
    line-height: 1.1;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.gt-sup-v2-queue-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f1f5f9;
}
.gt-sup-v2-queue-row:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}
@media (max-width: 767.98px) {
    .gt-sup-v2-wrap {
        padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
    }
}
</style>

<div class="gt-sup-v2-wrap">
    <!-- Page Header -->
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-3 gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1" style="font-size: 1.7rem; letter-spacing: -0.02em;">Supervisor Dashboard</h2>
            <div class="fw-semibold text-dark" style="font-size: 1.02rem;">Hello, <?php echo htmlspecialchars((string)($user['name'] ?? 'Supervisor'), ENT_QUOTES, 'UTF-8'); ?>!</div>
            <?php if ($departmentName !== ''): ?>
                <div class="small text-secondary"><?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
        </div>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/analytics', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 py-2 fw-semibold shadow-sm align-self-start align-self-sm-center">
            <i class="bi bi-bar-chart-line me-1"></i> My Analytics
        </a>
    </div>

    <!-- Four Default Summary Cards (4-col desktop, 2x2 tablet/mobile) -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="gt-sup-v2-card gt-sup-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold text-dark small mb-2">Assigned Classes</div>
                        <div class="gt-sup-v2-kpi-val"><?php echo number_format($assignedClassesCount); ?></div>
                    </div>
                    <span class="gt-sup-v2-icon d-none d-sm-inline-flex"><i class="bi bi-mortarboard"></i></span>
                </div>
                <div class="small text-secondary mt-2">Your academic classes</div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/students', ENT_QUOTES, 'UTF-8'); ?>" class="gt-sup-v2-card gt-sup-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold text-dark small mb-2">Enrolled Students</div>
                        <div class="gt-sup-v2-kpi-val"><?php echo number_format($enrolledStudentsCount); ?></div>
                    </div>
                    <span class="gt-sup-v2-icon d-none d-sm-inline-flex"><i class="bi bi-people-fill"></i></span>
                </div>
                <div class="small text-secondary mt-2">Students in your classes</div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/projects', ENT_QUOTES, 'UTF-8'); ?>" class="gt-sup-v2-card gt-sup-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold text-dark small mb-2">Supervised Projects</div>
                        <div class="gt-sup-v2-kpi-val"><?php echo number_format($supervisedProjectsCount); ?></div>
                    </div>
                    <span class="gt-sup-v2-icon d-none d-sm-inline-flex"><i class="bi bi-layers"></i></span>
                </div>
                <div class="small text-secondary mt-2">Assigned project units<?php echo $soloCount > 0 ? (' &middot; ' . $soloCount . ' solo') : ''; ?></div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="gt-sup-v2-card gt-sup-v2-kpi d-block p-3 p-md-4 text-decoration-none h-100">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold text-dark small mb-2">Pending Reviews</div>
                        <div class="gt-sup-v2-kpi-val"><?php echo number_format($pendingProposalReviews); ?></div>
                    </div>
                    <span class="gt-sup-v2-icon d-none d-sm-inline-flex"><i class="bi bi-file-earmark-check"></i></span>
                </div>
                <div class="small text-secondary mt-2">Proposals awaiting review</div>
            </a>
        </div>
    </div>

    <!-- Compact Common Proposal Deadline Strip -->
    <div class="gt-sup-v2-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div class="d-flex align-items-start gap-3">
                <span class="gt-sup-v2-icon" style="border-radius: 12px;"><i class="bi bi-calendar-event"></i></span>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="fw-bold text-dark">Common Proposal Deadline</span>
                        <?php if ($hasDeadline): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?php echo htmlspecialchars((string)$proposalDeadline['deadline_formatted'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Not set</span>
                        <?php endif; ?>
                        <span class="badge bg-light text-secondary border">Asia/Karachi (PKT)</span>
                    </div>
                    <div class="small text-secondary">
                        <?php if ($hasDeadline): ?>
                            Active submission deadline covering <?php echo (int)($proposalDeadline['covered_groups_count'] ?? 0); ?> group(s) and <?php echo (int)($proposalDeadline['covered_solo_count'] ?? 0); ?> solo student(s).
                        <?php else: ?>
                            Set the submission deadline for your classes.
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if ($canSetDeadline): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="btn <?php echo $hasDeadline ? 'btn-outline-primary' : 'btn-outline-primary'; ?> btn-sm px-3 fw-semibold flex-shrink-0">
                    <i class="bi bi-calendar-plus me-1"></i> <?php echo $hasDeadline ? 'Edit Deadline' : 'Set Deadline'; ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Lower Panels: Needs Attention & My Class -->
    <div class="row g-3">
        <!-- Needs Attention -->
        <div class="col-lg-7">
            <div class="gt-sup-v2-card p-3 p-md-4 h-100">
                <h5 class="fw-bold text-dark mb-1" style="font-size: 1.15rem;">Needs Attention</h5>
                <p class="small text-secondary mb-3">Items awaiting your attention.</p>

                <div class="gt-sup-v2-queue-row">
                    <span class="fw-semibold text-dark small">Proposal reviews</span>
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge <?php echo $pendingProposalReviews > 0 ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-light text-secondary border'; ?> px-2 py-1">
                            <?php echo number_format($pendingProposalReviews); ?> pending
                        </span>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none text-nowrap">Review &rarr;</a>
                    </div>
                </div>

                <div class="gt-sup-v2-queue-row">
                    <span class="fw-semibold text-dark small">Tasks to review</span>
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge <?php echo $tasksToReview > 0 ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-light text-secondary border'; ?> px-2 py-1">
                            <?php echo number_format($tasksToReview); ?> pending
                        </span>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none text-nowrap">Open &rarr;</a>
                    </div>
                </div>

                <div class="gt-sup-v2-queue-row">
                    <span class="fw-semibold text-dark small">Documentation submissions</span>
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge <?php echo $pendingDocsCount > 0 ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-light text-secondary border'; ?> px-2 py-1">
                            <?php echo number_format($pendingDocsCount); ?> pending
                        </span>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none text-nowrap">View &rarr;</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- My Class / My Classes -->
        <div class="col-lg-5">
            <div class="gt-sup-v2-card p-3 p-md-4 h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0" style="font-size: 1.15rem;"><?php echo count($classes) > 1 ? 'My Classes' : 'My Class'; ?></h5>
                    <?php if (count($classes) > 1): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="small fw-semibold text-primary text-decoration-none">View All Classes &rarr;</a>
                    <?php endif; ?>
                </div>

                <?php if (!$selectedClass): ?>
                    <div class="text-center py-4 my-auto text-secondary small">
                        <i class="bi bi-mortarboard fs-3 opacity-50 d-block mb-2"></i>
                        No academic classes are assigned yet.
                    </div>
                <?php else:
                    $clsId = (int)($selectedClass['class_id'] ?? $selectedClass['id'] ?? 0);
                    $clsName = (string)($selectedClass['class_name'] ?? $selectedClass['name'] ?? 'Class');
                    $clsSess = (string)($selectedClass['academic_session'] ?? '');
                    $clsDept = (string)($selectedClass['department_name'] ?? $departmentName);
                    $clsStudents = (int)($selectedClass['student_count'] ?? $selectedClass['enrolled_count'] ?? $enrolledStudentsCount);
                    $clsProjects = (int)($selectedClass['group_count'] ?? $supervisedProjectsCount);
                ?>
                    <div class="p-3 rounded-3 border bg-light-subtle flex-grow-1 d-flex flex-column justify-content-between" style="background: #f8fafc;">
                        <div>
                            <div class="fw-bold text-dark mb-1">
                                <?php echo htmlspecialchars($clsName, ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($clsSess !== ''): ?>
                                    <span class="text-secondary fw-semibold">(<?php echo htmlspecialchars($clsSess, ENT_QUOTES, 'UTF-8'); ?>)</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($clsDept !== ''): ?>
                                <div class="small text-secondary mb-3"><?php echo htmlspecialchars($clsDept, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>

                            <div class="d-flex align-items-center gap-3 small text-dark mb-3">
                                <span><i class="bi bi-people text-primary me-1"></i> <strong><?php echo number_format($clsStudents); ?></strong> students</span>
                                <span class="text-muted">|</span>
                                <span><i class="bi bi-layers text-primary me-1"></i> <strong><?php echo number_format($clsProjects); ?></strong> projects</span>
                            </div>

                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <span class="text-secondary">Task completion</span>
                                <span class="fw-bold text-dark"><?php echo $totalTasksCount > 0 ? ($taskCompletionPct . '%') : 'No tasks yet'; ?></span>
                            </div>
                            <div class="progress" style="height: 7px; background: #e2e8f0; border-radius: 999px;">
                                <div class="progress-bar" role="progressbar" style="width: <?php echo $totalTasksCount > 0 ? $taskCompletionPct : 0; ?>%; background: #2563eb; border-radius: 999px;"></div>
                            </div>
                        </div>

                        <div class="text-end mt-3">
                            <a href="<?php echo htmlspecialchars($clsId > 0 ? ($baseUrl . '/supervisor/classes/' . $clsId) : ($baseUrl . '/supervisor/classes'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 fw-semibold bg-white">
                                <i class="bi bi-building me-1" aria-hidden="true"></i>View Class
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
