<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$groups = $groups ?? $queue ?? [];
$statusFilter = $filters['status'] ?? $selectedStatus ?? 'all';
$classFilter = $filters['class_id'] ?? $selectedClassId ?? '';
$searchQuery = $filters['search'] ?? $search ?? '';
?>

<div class="row g-4 py-3">
    <!-- Header Navigation -->
    <div class="col-12">
        <?php if (($user['role'] ?? '') === 'admin'): ?>
            <?php echo breadcrumb_bar([
                ['label' => 'Dashboard', 'url' => $baseUrl . '/admin/dashboard'],
                ['label' => 'Final Documentation Reviews'],
            ], $baseUrl . '/admin/dashboard', ['wrapper_class' => 'mb-2']); ?>
        <?php else: ?>
            <div class="mb-2">
                <?php echo smart_back_button($baseUrl . '/supervisor/projects'); ?>
            </div>
        <?php endif; ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">Final Documentation Review & Completion</h2>
                <p class="text-secondary small mb-0">Evaluate final project documentation submissions, review revisions, and authorize official FYP completions.</p>
            </div>
            <div>
                <span class="badge bg-light text-dark border p-2 px-3 rounded-pill">
                    <i class="bi bi-mortarboard-fill text-primary me-1"></i> FYP Concluding Phase
                </span>
            </div>
        </div>
    </div>

    <!-- Metric KPI Cards -->
    <div class="col-12">
        <div class="row g-3">
            <div class="col-6 col-md-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews?status=all' . ($classFilter ? '&class_id=' . urlencode($classFilter) : ''), ENT_QUOTES, 'UTF-8'); ?>" 
                   class="card border-0 shadow-sm rounded-3 p-3 bg-white text-decoration-none h-100 <?php echo $statusFilter === 'all' ? 'border-primary border-2' : ''; ?>">
                    <span class="text-secondary small fw-semibold text-uppercase">Total FYP Groups</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['total'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">All supervised groups &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews?status=pending_review' . ($classFilter ? '&class_id=' . urlencode($classFilter) : ''), ENT_QUOTES, 'UTF-8'); ?>" 
                   class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-warning text-decoration-none h-100 <?php echo $statusFilter === 'pending_review' ? 'shadow' : ''; ?>">
                    <span class="text-warning small fw-semibold text-uppercase">Pending Review</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['pending_review'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">Requires decision &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews?status=rejected' . ($classFilter ? '&class_id=' . urlencode($classFilter) : ''), ENT_QUOTES, 'UTF-8'); ?>" 
                   class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-danger text-decoration-none h-100 <?php echo $statusFilter === 'rejected' ? 'shadow' : ''; ?>">
                    <span class="text-danger small fw-semibold text-uppercase">Revision Required</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['rejected'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">Awaiting resubmission &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-md-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews?status=approved' . ($classFilter ? '&class_id=' . urlencode($classFilter) : ''), ENT_QUOTES, 'UTF-8'); ?>" 
                   class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-success text-decoration-none h-100 <?php echo $statusFilter === 'approved' ? 'shadow' : ''; ?>">
                    <span class="text-success small fw-semibold text-uppercase">Approved & Completed</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['approved'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">Officially completed &rarr;</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Filters and Search -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body p-3">
                <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-center">
                    <div class="col-12 col-md-4">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Search group, project, or student..." value="<?php echo htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select name="class_id" class="form-select" onchange="this.form.submit()">
                            <option value="">All Academic Classes</option>
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?php echo (int)$cls['id']; ?>" <?php echo (string)$classFilter === (string)$cls['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cls['name'] ?? $cls['class_name'] ?? ('Class #' . $cls['id']), ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <select name="status" class="form-select" onchange="this.form.submit()">
                            <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Documentation Statuses</option>
                            <option value="pending_review" <?php echo $statusFilter === 'pending_review' ? 'selected' : ''; ?>>Pending Review</option>
                            <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Revision Required</option>
                            <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="not_submitted" <?php echo $statusFilter === 'not_submitted' ? 'selected' : ''; ?>>Not Submitted</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                        <?php if ($searchQuery || $classFilter || $statusFilter !== 'all'): ?>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary" title="Clear Filters"><i class="bi bi-x-circle"></i></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Submissions Table -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white py-3 border-0">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="fw-bold mb-0 text-dark">Supervised FYP Documentation Submissions</h5>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="text-muted small">Showing <?php echo count($groups); ?> group(s)</span>
                        <?php echo gt_table_columns_btn('supervisor_thesis_reviews'); ?>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_thesis_reviews">
                    <thead class="table-light text-secondary small text-uppercase">
                        <tr>
                            <th class="ps-3" style="width: 25%;" data-gt-col="project_group">Project & Group</th>
                            <th style="width: 15%;" data-gt-col="class_leader">Class & Leader</th>
                            <th style="width: 12%;" data-gt-col="dev_progress">Dev Progress</th>
                            <th style="width: 12%;" data-gt-col="version">Version</th>
                            <th style="width: 15%;" data-gt-col="submitted_at">Submission Date</th>
                            <th style="width: 11%;" data-gt-col="status">Status</th>
                            <th class="text-end pe-3" style="width: 10%;" data-gt-col="actions">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($groups)): ?>
                            <tr>
                                <td colspan="7" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                                    <i class="bi bi-journal-x fs-1 d-block mb-2 text-secondary opacity-50"></i>
                                    <p class="mb-1 fw-semibold">No FYP documentation submissions found matching your filters.</p>
                                    <p class="small text-muted mb-0">Groups will appear here once projects have active schedules with their Final Documentation task in the final week.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($groups as $row): 
                                $thesisRowStatus = $row['thesis_status'] ?? 'not_submitted';
                                $badgeClass = 'bg-secondary';
                                $statusLabel = 'Not Submitted';
                                if ($thesisRowStatus === 'pending_review') {
                                    $badgeClass = 'bg-warning text-dark';
                                    $statusLabel = 'Pending Review';
                                } elseif ($thesisRowStatus === 'rejected') {
                                    $badgeClass = 'bg-danger text-white';
                                    $statusLabel = 'Revision Required';
                                } elseif ($thesisRowStatus === 'approved') {
                                    $badgeClass = 'bg-success text-white';
                                    $statusLabel = 'Approved';
                                }
                            ?>
                                <tr>
                                    <td class="ps-3" data-gt-col="project_group">
                                        <div class="fw-bold text-dark text-truncate" style="max-width: 280px;" title="<?php echo htmlspecialchars($row['project_title'] ?? $row['group_name'] ?? $row['group_code'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($row['project_title'] ?: ($row['group_name'] ?? $row['group_code']), ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                        <div class="small text-muted">
                                            <span class="badge bg-light text-secondary border me-1"><?php echo htmlspecialchars($row['group_code'] ?? $row['group_name'] ?? 'Group', ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span>Week <?php echo (int)($row['final_week'] ?? $row['duration_weeks'] ?? 1); ?></span>
                                        </div>
                                    </td>
                                    <td data-gt-col="class_leader">
                                        <div class="small fw-semibold text-dark"><?php echo htmlspecialchars($row['class_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted" title="Group Leader">
                                            <i class="bi bi-person-fill text-secondary"></i> <?php echo htmlspecialchars($row['leader_name'] ?? 'Leader Not Assigned', ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td data-gt-col="dev_progress">
                                        <?php 
                                            $devComplete = (int)($row['dev_completed_count'] ?? 0);
                                            $devTotal = (int)($row['dev_total_count'] ?? 0);
                                            $isDevDone = ($devTotal > 0 && $devComplete >= $devTotal);
                                        ?>
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="badge <?php echo $isDevDone ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning border border-warning-subtle'; ?>">
                                                <?php echo $devComplete . ' / ' . $devTotal; ?>
                                            </span>
                                            <?php if ($isDevDone): ?>
                                                <i class="bi bi-check-circle-fill text-success small" title="Development Complete"></i>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted d-block" style="font-size: 0.75rem;">tasks approved</small>
                                    </td>
                                    <td data-gt-col="version">
                                        <?php if (!empty($row['latest_version_no'])): ?>
                                            <span class="badge bg-dark">v<?php echo (int)$row['latest_version_no']; ?></span>
                                            <?php if (!empty($row['version_count']) && (int)$row['version_count'] > 1): ?>
                                                <small class="text-muted d-block" style="font-size: 0.75rem;"><?php echo (int)$row['version_count']; ?> versions</small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="submitted_at">
                                        <?php if (!empty($row['latest_submitted_at'])): ?>
                                            <span class="small text-dark d-block"><?php echo date('M j, Y', strtotime($row['latest_submitted_at'])); ?></span>
                                            <small class="text-muted" style="font-size: 0.75rem;"><?php echo date('h:i A', strtotime($row['latest_submitted_at'])); ?></small>
                                        <?php else: ?>
                                            <span class="text-muted small">Not submitted</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="status">
                                        <span class="badge <?php echo $badgeClass; ?> p-2 px-2 small">
                                            <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="text-end pe-3" data-gt-col="actions">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews/' . (int)($row['group_id'] ?? $row['id'] ?? 0), ENT_QUOTES, 'UTF-8'); ?>" 
                                           class="btn btn-sm <?php echo $status === 'pending_review' ? 'btn-primary' : 'btn-outline-primary'; ?> px-3 shadow-sm">
                                            <i class="bi bi-clipboard-check me-1" aria-hidden="true"></i><?php echo $status === 'pending_review' ? 'Review &rarr;' : 'Details'; ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
