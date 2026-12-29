<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3">
    <!-- Header with Actions -->
    <div class="col-12">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/projects'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h2 class="fw-bold text-dark mb-0">FYP Proposal Management & Reviews</h2>
                <p class="text-secondary small mb-0">Review submitted student proposals, download individual group PDFs, or export bulk ZIP archives.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#setDeadlineModal">
                    <i class="bi bi-clock-history"></i>
                    <?php echo !empty($proposalDeadline['has_deadline']) ? 'Manage / Extend Deadline' : 'Set Proposal Deadline'; ?>
                </button>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/download-all', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm d-flex align-items-center gap-1">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-file-earmark-zip" viewBox="0 0 16 16">
                        <path d="M5 10.5a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5m0-2a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5m.5-2.5A.5.5 0 0 0 5 6.5a.5.5 0 0 0 .5.5h2a.5.5 0 0 0 0-1z"/>
                        <path d="M9.293 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V4.707A1 1 0 0 0 13.707 4L10 .293A1 1 0 0 0 9.293 0M9.5 3.5v-2l3 3h-2a1 1 0 0 1-1-1M6.5 7.5A1.5 1.5 0 0 1 8 9a1.5 1.5 0 0 1-1.49 1.5H6.5v1h1a.5.5 0 0 1 0 1h-1a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h1a.5.5 0 0 1 0 1h-1v1.5z"/>
                    </svg>
                    Download All Available (ZIP)
                </a>
            </div>
        </div>
    </div>

    <!-- Supervisor Common Proposal Deadline Banner Card -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="d-flex align-items-start gap-3">
                        <div class="rounded-circle p-3 <?php echo !empty($proposalDeadline['has_deadline']) ? (!empty($proposalDeadline['is_expired']) ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary') : 'bg-warning-subtle text-warning-emphasis'; ?> fs-4">
                            <i class="bi <?php echo !empty($proposalDeadline['has_deadline']) ? 'bi-calendar-check-fill' : 'bi-hourglass-split'; ?>"></i>
                        </div>
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h5 class="fw-bold text-dark mb-0">Common Proposal Submission Deadline</h5>
                                <?php if (!empty($proposalDeadline['has_deadline'])): ?>
                                    <?php if (!empty($proposalDeadline['is_expired'])): ?>
                                        <span class="badge bg-danger px-2 py-1"><i class="bi bi-x-circle me-1"></i>Expired</span>
                                    <?php else: ?>
                                        <span class="badge bg-success px-2 py-1"><i class="bi bi-check-circle me-1"></i>Active</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-exclamation-circle me-1"></i>Not Set</span>
                                <?php endif; ?>
                                <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">Timezone: Asia/Karachi (PKT)</span>
                            </div>
                            
                            <?php if (!empty($proposalDeadline['has_deadline'])): ?>
                                <p class="mb-1 text-dark">
                                    Target Date: <strong class="fs-6 text-primary"><?php echo htmlspecialchars($proposalDeadline['deadline_formatted'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php if (!empty($proposalDeadline['notes'])): ?>
                                        <span class="text-secondary small ms-2 fst-italic">"<?php echo htmlspecialchars($proposalDeadline['notes'], ENT_QUOTES, 'UTF-8'); ?>"</span>
                                    <?php endif; ?>
                                </p>
                            <?php else: ?>
                                <p class="mb-1 text-secondary small">
                                    No common initial deadline has been set. Set a single deadline to automatically cover all your assigned FYP group leaders and solo students.
                                </p>
                            <?php endif; ?>

                            <div class="small text-muted d-flex flex-wrap align-items-center gap-3">
                                <span><i class="bi bi-people-fill me-1 text-secondary"></i>Covered Groups: <strong><?php echo (int)($proposalDeadline['covered_groups_count'] ?? 0); ?></strong> (Group Leaders)</span>
                                <span><i class="bi bi-person-fill me-1 text-secondary"></i>Covered Solo Students: <strong><?php echo (int)($proposalDeadline['covered_solo_count'] ?? 0); ?></strong></span>
                                <span><i class="bi bi-bell-fill me-1 text-secondary"></i>Automated Reminders: <strong>3 days &amp; 1 day before expiration</strong></span>
                            </div>
                        </div>
                    </div>

                    <div class="text-md-end text-nowrap">
                        <button type="button" class="btn <?php echo !empty($proposalDeadline['has_deadline']) ? 'btn-outline-primary' : 'btn-success'; ?> px-3 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#setDeadlineModal">
                            <i class="bi bi-pencil-square me-1"></i>
                            <?php echo !empty($proposalDeadline['has_deadline']) ? 'Update / Extend Deadline' : 'Set Initial Deadline'; ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- KPI Metric Cards -->
    <div class="col-12">
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals?status=all', ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white gt-card-clickable" title="View all supervised FYP groups">
                    <span class="text-secondary small fw-semibold text-uppercase">Total FYP Groups</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['total_groups'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">All supervised teams &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals?status=pending_review', ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-warning gt-card-clickable" title="Filter proposals awaiting review">
                    <span class="text-warning small fw-semibold text-uppercase">Pending Review</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['pending'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">Awaiting approval &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals?status=approved', ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-success gt-card-clickable" title="Filter approved proposals">
                    <span class="text-success small fw-semibold text-uppercase">Approved Proposals</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['approved'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">Officially approved &rarr;</span>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals?status=rejected', ENT_QUOTES, 'UTF-8'); ?>" class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-4 border-danger gt-card-clickable" title="Filter rejected proposals requiring revisions">
                    <span class="text-danger small fw-semibold text-uppercase">Rejected / Revisions</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0"><?php echo (int)($metrics['rejected'] ?? 0); ?></h3>
                    <span class="text-muted small mt-1 d-block">Revision requested &rarr;</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Pending Proposal Change Requests Queue (if any) -->
    <?php if (!empty($pendingChangeRequests)): ?>
        <div class="col-12">
            <div class="card border-warning shadow-sm rounded-3 overflow-hidden bg-white">
                <div class="card-header bg-warning-subtle text-dark border-bottom p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-bell-fill me-1"></i> ACTION REQUIRED</span>
                        <h5 class="fw-bold text-dark mb-0">Pending Proposal Change Requests (<?php echo count($pendingChangeRequests); ?>)</h5>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small text-secondary">Student group leaders requesting revisions to their approved proposals</span>
                        <?php echo gt_table_columns_btn('supervisor_proposal_change_requests', [], ['compact' => true]); ?>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_proposal_change_requests">
                        <thead class="table-light small text-secondary">
                            <tr>
                                <th data-gt-col="class_group">Class &amp; Group / Project</th>
                                <th data-gt-col="leader">Leader / Submitter</th>
                                <th data-gt-col="version_transition">Version Transition</th>
                                <th data-gt-col="reason">Reason for Changes</th>
                                <th data-gt-col="submitted_at">Submitted At</th>
                                <th class="text-end" data-gt-col="actions">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingChangeRequests as $pcr): ?>
                                <tr>
                                    <td data-gt-col="class_group">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($pcr['group_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($pcr['class_name'] . ' (' . $pcr['group_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="leader">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($pcr['leader_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($pcr['leader_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="version_transition">
                                        <span class="badge bg-success-subtle text-success border">v<?php echo (int)$pcr['current_version_no']; ?> (Approved)</span>
                                        <i class="bi bi-arrow-right mx-1 text-muted"></i>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border">v<?php echo (int)$pcr['proposed_version_no']; ?> (Proposed)</span>
                                    </td>
                                    <td class="small" style="max-width: 280px;" data-gt-col="reason">
                                        <div class="text-truncate" title="<?php echo htmlspecialchars($pcr['change_reason'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($pcr['change_reason'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td class="small text-secondary" data-gt-col="submitted_at">
                                        <?php echo date('M d, Y h:i A', strtotime($pcr['created_at'])); ?>
                                    </td>
                                    <td class="text-end" data-gt-col="actions">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/change-requests/' . (int)$pcr['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm text-dark fw-semibold shadow-sm">
                                            <i class="bi bi-layout-split me-1"></i> Review Changes
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Filters & Search Toolbar -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3 p-3 bg-white">
            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-center">
                <div class="col-md-4">
                    <label class="form-label small text-secondary fw-semibold mb-1">Filter by Academic Class</label>
                    <select name="class_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="0">All Authorized Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo ($selectedClassId === (int)$c['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['name'] . ' (' . $c['class_code'] . ' - ' . ucfirst($c['section']) . ')', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label small text-secondary fw-semibold mb-1">Proposal Status</label>
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="all" <?php echo ($selectedStatus === 'all') ? 'selected' : ''; ?>>All Statuses</option>
                        <option value="pending_review" <?php echo ($selectedStatus === 'pending_review') ? 'selected' : ''; ?>>Pending Review</option>
                        <option value="approved" <?php echo ($selectedStatus === 'approved') ? 'selected' : ''; ?>>Approved</option>
                        <option value="rejected" <?php echo ($selectedStatus === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                        <option value="not_submitted" <?php echo ($selectedStatus === 'not_submitted') ? 'selected' : ''; ?>>Not Submitted</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label small text-secondary fw-semibold mb-1">Search Group / Project</label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="search" class="form-control" placeholder="Search title, group name, code..." value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                    </div>
                </div>

                <div class="col-md-1 d-flex align-items-end">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-light btn-sm w-100 text-secondary" title="Reset Filters"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Proposal Roster & Bulk Action Form -->
    <div class="col-12">
        <form id="bulkDownloadForm" action="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/bulk-download', ENT_QUOTES, 'UTF-8'); ?>" method="POST">
            <?php echo Csrf::field(); ?>
            <input type="hidden" name="bulk_action" id="bulkActionInput" value="selected">

            <div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white">
                <!-- Action Bar above Table -->
                <div class="d-flex flex-wrap justify-content-between align-items-center p-3 bg-light border-bottom gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="selectAllCheckbox" title="Select all submitted proposals">
                            <label class="form-check-label small fw-semibold text-secondary" for="selectAllCheckbox">
                                Select All Submitted
                            </label>
                        </div>
                        <span id="selectedCountBadge" class="badge bg-secondary rounded-pill small ms-1" style="display: none;">0 selected</span>
                    </div>

                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <?php echo gt_table_columns_btn('supervisor_proposals_queue'); ?>
                        <button type="submit" id="btnDownloadSelected" class="btn btn-primary btn-sm px-3 shadow-sm d-flex align-items-center gap-1" disabled>
                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" class="bi bi-download" viewBox="0 0 16 16">
                                <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5"/>
                                <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708z"/>
                            </svg>
                            Download Selected (ZIP)
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_proposals_queue">
                        <thead class="table-light small text-secondary text-uppercase">
                            <tr>
                                <th style="width: 40px;" class="text-center" data-gt-col="select">#</th>
                                <th data-gt-col="class_group">Class &amp; Group / Project</th>
                                <th data-gt-col="leader">Leader / Submitter</th>
                                <th data-gt-col="project_title">Project Title & Version</th>
                                <th data-gt-col="submitted_at">Submission Date</th>
                                <th data-gt-col="status">Status</th>
                                <th class="text-end" data-gt-col="actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($proposals)): ?>
                                <tr>
                                    <td colspan="7" data-gt-empty-colspan="1" class="text-center py-5 text-secondary">
                                        <div class="py-3">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" fill="currentColor" class="bi bi-file-earmark-text text-muted mb-2" viewBox="0 0 16 16">
                                                <path d="M5.5 7a.5.5 0 0 0 0 1h5a.5.5 0 0 0 0-1zM5 9.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5m0 2a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5"/>
                                                <path d="M9.293 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V4.707A1 1 0 0 0 13.707 4L10 .293A1 1 0 0 0 9.293 0M9.5 3.5v-2l3 3h-2a1 1 0 0 1-1-1M4 1h5v3.5A1.5 1.5 0 0 0 10.5 6H14v8a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1"/>
                                            </svg>
                                            <p class="mb-0 fw-semibold text-dark">No proposals found matching your criteria</p>
                                            <span class="small text-muted">Try adjusting your filters or search keywords.</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($proposals as $p): ?>
                                    <?php 
                                    $hasSubmitted = !empty($p['current_version_id']);
                                    $status = $p['proposal_status'] ?? 'not_submitted';
                                    $isSolo = !empty($p['is_solo']);
                                    ?>
                                    <tr>
                                        <td class="text-center" data-gt-col="select">
                                            <?php if ($isSolo): ?>
                                                <input type="checkbox" name="solo_ids[]" value="<?php echo (int)$p['proposal_id']; ?>" class="form-check-input group-select-checkbox" <?php echo !$hasSubmitted ? 'disabled' : ''; ?>>
                                            <?php else: ?>
                                                <input type="checkbox" name="group_ids[]" value="<?php echo (int)$p['group_id']; ?>" class="form-check-input group-select-checkbox" <?php echo !$hasSubmitted ? 'disabled' : ''; ?>>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="class_group">
                                            <?php if ($isSolo): ?>
                                                <span class="badge bg-primary text-white mb-1"><i class="bi bi-person-fill me-1"></i>Solo Project</span>
                                                <div class="fw-bold text-dark">
                                                    <?php echo htmlspecialchars($p['group_name'] ?? $p['leader_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="fw-bold text-dark">
                                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$p['group_id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark">
                                                        <?php echo htmlspecialchars($p['group_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </a>
                                                </div>
                                                <span class="badge bg-light text-secondary border small">
                                                    <?php echo htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <div class="small text-muted mt-1">
                                                <?php echo htmlspecialchars($p['class_name'] . ' (' . ucfirst($p['section']) . ')', ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td data-gt-col="leader">
                                            <?php if ($isSolo): ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle small mb-1">Solo Student</span>
                                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($p['leader_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <div class="small text-muted font-monospace"><?php echo htmlspecialchars($p['leader_roll_no'] ?? $p['leader_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <?php else: ?>
                                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($p['leader_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <div class="small text-muted font-monospace"><?php echo htmlspecialchars($p['leader_roll_no'] ?? $p['leader_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="project_title">
                                            <?php if ($hasSubmitted): ?>
                                                <div class="fw-semibold text-dark mb-1">
                                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$p['proposal_id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark fw-bold hover-primary" title="Open full project details &amp; PDF preview">
                                                        <?php echo htmlspecialchars($p['project_title'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </a>
                                                </div>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle small">
                                                    Version v<?php echo (int)$p['version_no']; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic small">No project submitted yet</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="submitted_at">
                                            <?php if (!empty($p['submitted_at'])): ?>
                                                <span class="small text-dark fw-semibold">
                                                    <?php echo htmlspecialchars(date('M d, Y', strtotime($p['submitted_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                                <div class="small text-muted">
                                                    <?php echo htmlspecialchars(date('h:i A', strtotime($p['submitted_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-gt-col="status">
                                            <?php
                                            $statusBadge = match ($status) {
                                                'approved' => '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">✓ Approved</span>',
                                                'rejected' => '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">✕ Rejected</span>',
                                                'pending_review' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">⏳ Pending Review</span>',
                                                default => '<span class="badge bg-light text-secondary border px-2 py-1">Not Submitted</span>'
                                            };
                                            echo $statusBadge;
                                            ?>
                                        </td>
                                        <td class="text-end" data-gt-col="actions">
                                            <div class="btn-group btn-group-sm">
                                                <?php if ($hasSubmitted): ?>
                                                    <!-- View Original Submitted PDF (exact version) -->
                                                    <?php if (!empty($p['file_id']) && !empty($p['current_version_id'])): ?>
                                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/versions/' . (int)$p['current_version_id'] . '/preview', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" data-no-ajax="true" class="btn btn-primary" title="Open submitted PDF (v<?php echo (int)$p['version_no']; ?>) in a new tab">
                                                            <i class="bi bi-file-earmark-pdf me-1"></i> View PDF
                                                        </a>
                                                    <?php else: ?>
                                                        <button type="button" class="btn btn-outline-secondary" disabled title="PDF not available for this proposal version">
                                                            <i class="bi bi-file-earmark-x me-1"></i> PDF not available
                                                        </button>
                                                    <?php endif; ?>

                                                    <!-- Single Download -->
                                                    <?php if ($isSolo): ?>
                                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/versions/' . (int)$p['current_version_id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary" title="Download Solo Student Proposal PDF">
                                                            <i class="bi bi-download"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$p['group_id'] . '/download', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary" title="Download group-named PDF">
                                                            <i class="bi bi-download"></i>
                                                        </a>
                                                    <?php endif; ?>

                                                    <!-- Review Action Button -->
                                                    <?php if ($status === 'pending_review'): ?>
                                                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#reviewModal" 
                                                                data-version-id="<?php echo (int)$p['current_version_id']; ?>"
                                                                data-group-name="<?php echo htmlspecialchars($p['group_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-project-title="<?php echo htmlspecialchars($p['project_title'], ENT_QUOTES, 'UTF-8'); ?>"
                                                                data-version-no="<?php echo (int)$p['version_no']; ?>"
                                                                data-leader-name="<?php echo htmlspecialchars($p['leader_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Review
                                                        </button>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <button class="btn btn-outline-secondary" disabled><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Awaiting Upload</button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Modal for Setting/Updating Supervisor Common Proposal Deadline -->
<div class="modal fade" id="setDeadlineModal" tabindex="-1" aria-labelledby="setDeadlineModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form id="setDeadlineForm" method="POST" action="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/deadline', ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>">
                
                <div class="modal-header border-bottom bg-light">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-event text-primary fs-5"></i>
                        <h5 class="modal-title fw-bold text-dark" id="setDeadlineModalLabel">
                            <?php echo !empty($proposalDeadline['has_deadline']) ? 'Manage / Extend Proposal Deadline' : 'Set Initial Proposal Deadline'; ?>
                        </h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body p-4">
                    <div class="alert alert-info border small py-2 px-3 mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        Setting this deadline defines <strong>one common target</strong> for all your assigned FYP groups (Group Leaders) and Solo Students. Each recipient will receive an immediate email notification and in-app alert.
                    </div>

                    <div class="mb-3">
                        <label for="deadline_at_input" class="form-label fw-bold text-dark">
                            Proposal Submission Deadline <span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local" name="deadline_at" id="deadline_at_input" class="form-control form-control-lg" required min="<?php echo date('Y-m-d\TH:i'); ?>" value="<?php echo htmlspecialchars($proposalDeadline['deadline_input_val'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="form-text small text-secondary">
                            Timezone: <strong>Asia/Karachi (PKT · UTC+05:00)</strong>. Once this deadline passes, initial proposal submissions are closed automatically.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="deadline_notes" class="form-label fw-bold text-dark">
                            Instructions / Notes for Students <span class="text-muted fw-normal">(Optional)</span>
                        </label>
                        <textarea name="notes" id="deadline_notes" rows="3" class="form-control" placeholder="Provide any special instructions, submission guidelines, or deliverables expected with the proposal..."><?php echo htmlspecialchars($proposalDeadline['notes'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>

                    <div class="p-3 bg-light rounded border small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-secondary">Assigned FYP Groups:</span>
                            <strong class="text-dark"><?php echo (int)($proposalDeadline['covered_groups_count'] ?? 0); ?> (Group Leaders)</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-secondary">Assigned Solo Students:</span>
                            <strong class="text-dark"><?php echo (int)($proposalDeadline['covered_solo_count'] ?? 0); ?></strong>
                        </div>
                        <div class="d-flex justify-content-between border-top pt-1 mt-1">
                            <span class="text-secondary">Automated Reminders:</span>
                            <span class="text-primary fw-semibold">Dispatched 3 days &amp; 1 day prior</span>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm">
                        <i class="bi bi-check-circle me-1"></i> Save &amp; Notify Students
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal for Supervisor Proposal Review -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form id="reviewProposalForm" method="POST" action="" data-confirm="Are you sure you want to submit your official proposal review decision?">
                <?php echo Csrf::field(); ?>
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold text-dark" id="reviewModalLabel">Review FYP Proposal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded-3 border mb-3">
                        <div class="small text-secondary mb-1">FYP Group: <strong class="text-dark" id="modalGroupName">—</strong></div>
                        <div class="small text-secondary mb-1">Project Title: <strong class="text-dark" id="modalProjectTitle">—</strong></div>
                        <div class="small text-secondary">Group Leader: <strong class="text-dark" id="modalLeaderName">—</strong> (Version v<span id="modalVersionNo">1</span>)</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark">Decision <span class="text-danger">*</span></label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision" id="decisionApprove" value="approved" checked>
                                <label class="form-check-label fw-semibold text-success" for="decisionApprove">
                                    ✓ Approve Proposal
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="decision" id="decisionReject" value="rejected">
                                <label class="form-check-label fw-semibold text-danger" for="decisionReject">
                                    ✕ Reject Proposal (Request Revision)
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Mandatory Resubmission Deadline (Appears only when Rejected) -->
                    <div class="mb-3 d-none" id="modalResubmissionDeadlineContainer">
                        <div class="p-3 bg-danger-subtle rounded-3 border border-danger-subtle mb-2">
                            <label for="modal_resubmission_deadline" class="form-label fw-bold text-danger-emphasis mb-1">
                                <i class="bi bi-clock-history me-1"></i> Mandatory Resubmission Deadline <span class="text-danger">*</span>
                            </label>
                            <input type="datetime-local" name="resubmission_deadline" id="modal_resubmission_deadline" class="form-control" min="<?php echo date('Y-m-d\TH:i'); ?>">
                            <div class="form-text small text-danger-emphasis mt-1">
                                Specify the future date and time by which the revised proposal must be submitted. This activates a resubmission countdown on the student dashboard and sends an immediate email.
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="feedback_text" class="form-label fw-bold text-dark">
                            Supervisor Feedback <span class="text-danger">*</span>
                        </label>
                        <textarea name="feedback_text" id="feedback_text" rows="4" class="form-control" placeholder="Provide detailed, actionable written feedback. For rejections, clearly outline what needs to be revised..." required minlength="5"></textarea>
                        <div class="form-text small text-secondary">
                            Feedback is strictly emailed to the <strong>Group Leader or Solo Student</strong>. Regular members can view approval/rejection status but cannot see this private text.
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit Review Decision</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Checkbox Select All logic
    const selectAll = document.getElementById('selectAllCheckbox');
    const groupCheckboxes = document.querySelectorAll('.group-select-checkbox');
    const btnDownloadSelected = document.getElementById('btnDownloadSelected');
    const selectedCountBadge = document.getElementById('selectedCountBadge');

    function updateSelectedState() {
        let count = 0;
        groupCheckboxes.forEach(cb => {
            if (cb.checked) count++;
        });

        if (count > 0) {
            btnDownloadSelected.disabled = false;
            selectedCountBadge.style.display = 'inline-block';
            selectedCountBadge.textContent = count + ' selected';
        } else {
            btnDownloadSelected.disabled = true;
            selectedCountBadge.style.display = 'none';
        }

        const enabledCheckboxes = Array.from(groupCheckboxes).filter(cb => !cb.disabled);
        if (enabledCheckboxes.length > 0) {
            selectAll.checked = (count === enabledCheckboxes.length);
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            groupCheckboxes.forEach(cb => {
                if (!cb.disabled) {
                    cb.checked = selectAll.checked;
                }
            });
            updateSelectedState();
        });
    }

    groupCheckboxes.forEach(cb => {
        cb.addEventListener('change', updateSelectedState);
    });

    // 2. Review Modal data population & Decision Toggle
    const reviewModal = document.getElementById('reviewModal');
    const decisionApprove = document.getElementById('decisionApprove');
    const decisionReject = document.getElementById('decisionReject');
    const resubContainer = document.getElementById('modalResubmissionDeadlineContainer');
    const resubInput = document.getElementById('modal_resubmission_deadline');

    function toggleResubmissionDeadline() {
        if (decisionReject && decisionReject.checked) {
            if (resubContainer) resubContainer.classList.remove('d-none');
            if (resubInput) resubInput.setAttribute('required', 'required');
        } else {
            if (resubContainer) resubContainer.classList.add('d-none');
            if (resubInput) {
                resubInput.removeAttribute('required');
                resubInput.value = '';
            }
        }
    }

    if (decisionApprove) decisionApprove.addEventListener('change', toggleResubmissionDeadline);
    if (decisionReject) decisionReject.addEventListener('change', toggleResubmissionDeadline);

    if (reviewModal) {
        reviewModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            const versionId = button.getAttribute('data-version-id');
            const groupName = button.getAttribute('data-group-name');
            const projectTitle = button.getAttribute('data-project-title');
            const versionNo = button.getAttribute('data-version-no');
            const leaderName = button.getAttribute('data-leader-name');

            document.getElementById('modalGroupName').textContent = groupName;
            document.getElementById('modalProjectTitle').textContent = projectTitle;
            document.getElementById('modalLeaderName').textContent = leaderName;
            document.getElementById('modalVersionNo').textContent = versionNo;

            const form = document.getElementById('reviewProposalForm');
            form.action = '<?php echo $baseUrl; ?>/supervisor/proposals/' + versionId + '/review';
            document.getElementById('feedback_text').value = '';
            
            if (decisionApprove) decisionApprove.checked = true;
            toggleResubmissionDeadline();
        });
    }

    const reviewForm = document.getElementById('reviewProposalForm');
    if (reviewForm) {
        reviewForm.addEventListener('submit', function(e) {
            if (decisionReject && decisionReject.checked) {
                if (!resubInput || !resubInput.value) {
                    e.preventDefault();
                    alert('Please specify a mandatory resubmission deadline when rejecting a proposal.');
                    resubInput.focus();
                    return false;
                }
                const selectedDate = new Date(resubInput.value);
                if (selectedDate <= new Date()) {
                    e.preventDefault();
                    alert('The resubmission deadline must be set to a future date and time.');
                    resubInput.focus();
                    return false;
                }
            }
        });
    }
});
</script>
