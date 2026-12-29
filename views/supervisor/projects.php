<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$totalGroups = count($groups ?? []);
$totalSolo = count($soloProjects ?? []);
$totalProjects = $totalGroups + $totalSolo;
$pendingProposals = (int)($metrics['pending_proposal_reviews'] ?? 0);
$approvedProposals = (int)($metrics['approved_proposals'] ?? 0);
$tasksAwaiting = (int)($metrics['awaiting_review'] ?? 0);
$pendingThesis = (int)($pendingThesisCount ?? 0);
$pendingGroupChanges = (int)($pendingGroupChangesCount ?? 0);
?>

<!-- Header Navigation & Title -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/supervisor/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">Project &amp; Reviews</h1>
            <p class="text-secondary small mb-0">Evaluate FYP proposals, group weekly tasks, and final documentation documentation.</p>
        </div>
        <div>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-file-earmark-check me-1"></i> Review Proposals
            </a>
        </div>
    </div>
</div>

<!-- 1. Project Summary KPI Cards (2-Column Grid on Mobile) -->
<div class="row g-2 g-md-3 mb-4">
    <!-- Card 1: Supervised Projects -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Projects</span>
                    <span class="gt-stat-icon gt-stat-icon-blue">
                        <i class="bi bi-microsoft-teams"></i>
                    </span>
                </div>
                <div class="gt-stat-value"><?php echo number_format($totalProjects); ?></div>
                <div class="gt-stat-meta text-primary text-truncate">
                    <?php echo $totalGroups; ?> Grp &bull; <?php echo $totalSolo; ?> Solo &rarr;
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Pending Proposals -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals?status=pending_review', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Proposals</span>
                    <span class="gt-stat-icon gt-stat-icon-amber">
                        <i class="bi bi-file-earmark-text-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pendingProposals > 0 ? 'text-warning' : ''; ?>">
                    <?php echo number_format($pendingProposals); ?>
                </div>
                <div class="gt-stat-meta <?php echo $pendingProposals > 0 ? 'text-warning fw-semibold' : 'text-secondary'; ?> text-truncate">
                    <?php echo $pendingProposals > 0 ? 'Pending Review &rarr;' : $approvedProposals . ' Approved &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Tasks To Review -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Tasks To Review</span>
                    <span class="gt-stat-icon gt-stat-icon-teal">
                        <i class="bi bi-list-check"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $tasksAwaiting > 0 ? 'text-primary' : ''; ?>">
                    <?php echo number_format($tasksAwaiting); ?>
                </div>
                <div class="gt-stat-meta <?php echo $tasksAwaiting > 0 ? 'text-primary fw-semibold' : 'text-secondary'; ?> text-truncate">
                    <?php echo $tasksAwaiting > 0 ? 'Submissions Waiting &rarr;' : 'Up to Date &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Final Documentation Submissions -->
    <div class="col-6 col-md-3">
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
            <div class="gt-stat-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="gt-stat-label">Documentation Reviews</span>
                    <span class="gt-stat-icon gt-stat-icon-indigo">
                        <i class="bi bi-mortarboard-fill"></i>
                    </span>
                </div>
                <div class="gt-stat-value <?php echo $pendingThesis > 0 ? 'text-danger' : ''; ?>">
                    <?php echo number_format($pendingThesis); ?>
                </div>
                <div class="gt-stat-meta <?php echo $pendingThesis > 0 ? 'text-danger fw-semibold' : 'text-secondary'; ?> text-truncate">
                    <?php echo $pendingThesis > 0 ? 'Needs Evaluation &rarr;' : 'Completed &rarr;'; ?>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- 2. Project Review Modules Grid -->
<div class="mb-4">
    <h5 class="fw-bold text-dark mb-3">Project Management &amp; Review Modules</h5>
    <div class="row g-2 g-md-3">
        <!-- Proposals Module -->
        <div class="col-12 col-md-6">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-amber">
                    <i class="bi bi-file-earmark-check-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">FYP Proposals</div>
                    <div class="gt-qa-desc text-truncate">Evaluate initial project proposals and revisions</div>
                </div>
                <?php if ($pendingProposals > 0): ?>
                    <span class="badge bg-warning text-dark me-1"><?php echo $pendingProposals; ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- Group Progress & Weekly Tasks -->
        <div class="col-12 col-md-6">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-purple">
                    <i class="bi bi-kanban-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Group Progress &amp; Tasks</div>
                    <div class="gt-qa-desc text-truncate">Review student sprint task submissions &amp; evidence</div>
                </div>
                <?php if ($tasksAwaiting > 0): ?>
                    <span class="badge bg-primary text-white me-1"><?php echo $tasksAwaiting; ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- Documentation Reviews -->
        <div class="col-12 col-md-6">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/thesis-reviews', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-indigo">
                    <i class="bi bi-mortarboard-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Documentation Reviews</div>
                    <div class="gt-qa-desc text-truncate">Final document approval and project defense signoff</div>
                </div>
                <?php if ($pendingThesis > 0): ?>
                    <span class="badge bg-danger text-white me-1"><?php echo $pendingThesis; ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>

        <!-- Group Changes -->
        <div class="col-12 col-md-6">
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/group-changes', ENT_QUOTES, 'UTF-8'); ?>" class="gt-quick-action-card">
                <span class="gt-qa-icon gt-qa-icon-teal">
                    <i class="bi bi-people-fill"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="gt-qa-title text-truncate">Group Change Requests</div>
                    <div class="gt-qa-desc text-truncate">Authorize membership adjustments and group renaming</div>
                </div>
                <?php if ($pendingGroupChanges > 0): ?>
                    <span class="badge bg-warning text-dark me-1"><?php echo $pendingGroupChanges; ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-right gt-qa-arrow"></i>
            </a>
        </div>
    </div>
</div>

<!-- 3. Supervised Projects Roster -->
<div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0">Supervised FYP Projects</h5>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="small text-primary fw-semibold text-decoration-none">
            View All Tasks &rarr;
        </a>
    </div>

    <?php if (empty($groups) && empty($soloProjects)): ?>
        <div class="card border-0 shadow-sm rounded-3 p-4 text-center bg-white">
            <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3 mx-auto" style="width: 56px; height: 56px;">
                <i class="bi bi-microsoft-teams fs-3"></i>
            </div>
            <h6 class="fw-bold text-dark mb-1">No FYP Groups Assigned</h6>
            <p class="text-secondary small mb-0">You currently do not have any supervised FYP groups or solo students.</p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($groups as $g): ?>
                <?php
                    $pStatus = $g['proposal_status'] ?? 'pending';
                    $statusBadge = match($pStatus) {
                        'approved' => 'badge bg-success-subtle text-success border border-success-subtle',
                        'rejected' => 'badge bg-danger-subtle text-danger border border-danger-subtle',
                        'submitted', 'pending_review' => 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                        default => 'badge bg-secondary-subtle text-secondary border'
                    };
                ?>
                <div class="col-12 col-md-6">
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 h-100">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h6 class="fw-bold text-dark mb-1">
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$g['id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark">
                                        <?php echo htmlspecialchars($g['name'] ?? 'FYP Group', ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </h6>
                                <div class="small text-secondary">
                                    <span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($g['group_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="ms-1">&bull; <?php echo htmlspecialchars($g['class_name'] ?? ''); ?></span>
                                </div>
                            </div>
                            <span class="<?php echo $statusBadge; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $pStatus)); ?>
                            </span>
                        </div>
                        <div class="small text-secondary mb-3">
                            <i class="bi bi-person-fill text-muted me-1"></i> Leader: <strong><?php echo htmlspecialchars($g['leader_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span class="mx-1">&bull;</span>
                            <i class="bi bi-people text-muted me-1"></i> <strong><?php echo (int)($g['members_count'] ?? 1); ?></strong> Members
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top small">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/' . (int)$g['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-primary fw-semibold">
                                <i class="bi bi-file-earmark-text me-1"></i> Proposal
                            </a>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/groups/' . (int)$g['id'] . '/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm py-1 px-2 fw-semibold">
                                <i class="bi bi-list-check me-1" aria-hidden="true"></i>View Tasks &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

