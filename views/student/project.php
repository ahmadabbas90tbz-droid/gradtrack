<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$group = $group ?? [];
$isSolo = !empty($isSolo);
$isLeader = !empty($isLeader);
$members = $members ?? [];
$proposalStatus = $proposalStatus ?? 'not_submitted';
$projectStage = $projectStage ?? ['level' => 1, 'stage' => 'proposal_pending'];
$currentLevel = (int)($projectStage['level'] ?? 1);

$groupCode = htmlspecialchars($group['group_code'] ?? ($isSolo ? 'SOLO-' . ($user['id'] ?? 0) : 'NO-GROUP'), ENT_QUOTES, 'UTF-8');
$groupName = htmlspecialchars($group['group_name'] ?? ($isSolo ? 'Solo FYP Project' : 'FYP Group Project'), ENT_QUOTES, 'UTF-8');
$projectTitleStr = htmlspecialchars($projectTitle ?? 'Title Pending Approval', ENT_QUOTES, 'UTF-8');
$supervisorNameStr = htmlspecialchars($supervisorName ?? 'Not Assigned', ENT_QUOTES, 'UTF-8');
$coSupStr = !empty($coSupervisors[0]['name']) ? htmlspecialchars($coSupervisors[0]['name'], ENT_QUOTES, 'UTF-8') : 'Not Assigned';
$durationStr = !empty($durationWeeks) && $durationWeeks > 0 && !empty($projectStage['has_configured_timeline']) ? ((int)$durationWeeks . ' Weeks') : 'Not Configured';

$stageLabel = match($currentLevel) {
    2 => 'Level 2: Timeline Setup',
    3 => 'Level 3: Task Management',
    default => 'Level 1: Proposal'
};
?>

<div class="gt-mobile-page-container pb-4">
    <!-- Mobile Header Back Row -->
    <div class="d-flex align-items-center gap-2 mb-3">
        <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/student/dashboard'), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-light border rounded-circle p-2 d-inline-flex align-items-center justify-content-center text-dark gt-smart-back-btn" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/student/dashboard', ENT_QUOTES, 'UTF-8'); ?>" style="width: 36px; height: 36px;" aria-label="Back to Dashboard">
            <i class="bi bi-arrow-left"></i>
        </a>
        <h1 class="h5 fw-bold text-dark mb-0">My Project</h1>
    </div>

    <!-- Page Title & Description -->
    <div class="mb-3">
        <h2 class="h4 fw-bold text-dark mb-1">My Project</h2>
        <p class="text-secondary small mb-0">View your project details, members, and current status.</p>
    </div>

    <!-- 1. Folder Summary Card -->
    <div class="gt-mobile-card p-3 mb-3 bg-white">
        <div class="d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-folder-fill fs-3"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0 fs-6"><?php echo $groupName; ?></div>
                    <div class="small font-monospace text-secondary"><?php echo $groupCode; ?></div>
                </div>
            </div>
            <div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 small fw-semibold">
                    <?php echo $stageLabel; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- 2. Project Information Card -->
    <div class="gt-mobile-card p-3 mb-3 bg-white">
        <div class="fw-bold text-dark mb-3 fs-6">Project Information</div>
        
        <div class="d-flex flex-column gap-3">
            <!-- Project Title -->
            <div class="d-flex align-items-start gap-3">
                <div class="gt-info-icon-sm text-secondary">
                    <i class="bi bi-file-earmark-text"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="gt-info-label">Project Title</div>
                    <div class="gt-info-val fw-semibold text-dark"><?php echo $projectTitleStr; ?></div>
                </div>
            </div>

            <!-- Project Type -->
            <div class="d-flex align-items-start gap-3">
                <div class="gt-info-icon-sm text-secondary">
                    <i class="bi bi-layers"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="gt-info-label">Project Type</div>
                    <div class="gt-info-val fw-semibold text-dark"><?php echo $isSolo ? 'Solo Project' : 'Group Project'; ?></div>
                </div>
            </div>

            <!-- Group Members -->
            <div class="d-flex align-items-center gap-3">
                <div class="gt-info-icon-sm text-secondary">
                    <i class="bi bi-people"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="gt-info-label">Group Members</div>
                    <div class="gt-info-val fw-semibold text-dark">
                        <?php if ($isSolo): ?>
                            1 Member (Solo)
                        <?php else: ?>
                            <?php echo count($members); ?> Members
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!$isSolo && !empty($members)): ?>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none text-secondary p-0" data-bs-toggle="modal" data-bs-target="#projectMembersModal" aria-label="View members">
                        <i class="bi bi-chevron-right fs-6"></i>
                    </button>
                <?php endif; ?>
            </div>

            <!-- Supervisor -->
            <div class="d-flex align-items-start gap-3">
                <div class="gt-info-icon-sm text-secondary">
                    <i class="bi bi-person"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="gt-info-label">Supervisor</div>
                    <div class="gt-info-val fw-semibold text-dark"><?php echo $supervisorNameStr; ?></div>
                </div>
            </div>

            <!-- Co-Supervisor -->
            <div class="d-flex align-items-start gap-3">
                <div class="gt-info-icon-sm text-secondary">
                    <i class="bi bi-person-badge"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="gt-info-label">Co-Supervisor</div>
                    <div class="gt-info-val fw-semibold text-dark"><?php echo $coSupStr; ?></div>
                </div>
            </div>

            <!-- Duration -->
            <div class="d-flex align-items-start gap-3">
                <div class="gt-info-icon-sm text-secondary">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="gt-info-label">Duration</div>
                    <div class="gt-info-val fw-semibold text-dark"><?php echo $durationStr; ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Project Subpage Navigation Hub -->
    <div class="fw-bold text-dark mb-2 fs-6">Project Modules</div>
    <div class="d-flex flex-column gap-2">
        <!-- Tasks Link -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-check2-square fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">Tasks</div>
                    <div class="small text-secondary">View, complete, and manage your assigned tasks</div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>

    <!-- 3. Proposal Section (Merged into My Project; editable for Solo/Leader, read-only status for Group Members) -->
    <?php
    $propBadgeClass = match ($proposalStatus) {
        'approved' => 'bg-success-subtle text-success border-success-subtle',
        'pending_review', 'submitted', 'under_review' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
        'rejected', 'revision_required' => 'bg-danger-subtle text-danger border-danger-subtle',
        default => 'bg-secondary-subtle text-secondary border-secondary-subtle',
    };
    $propStatusText = match ($proposalStatus) {
        'approved' => 'Approved',
        'pending_review', 'submitted', 'under_review' => 'Under Review',
        'rejected', 'revision_required' => 'Revision Required',
        'draft' => 'Draft',
        default => 'Not Submitted',
    };
    $canManageProposal = ($isLeader || $isSolo);
    ?>
    <?php if ($canManageProposal): ?>
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/proposal', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <div class="gt-mobile-icon-box bg-light-blue text-primary flex-shrink-0">
                    <i class="bi bi-file-earmark-text fs-5"></i>
                </div>
                <div class="min-w-0">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span class="fw-bold text-dark">Proposal</span>
                        <span class="badge border <?php echo $propBadgeClass; ?>" style="font-size: 0.7rem;"><?php echo htmlspecialchars($propStatusText, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="small text-secondary text-truncate">
                        <?php echo $proposalStatus === 'approved' ? 'View your approved proposal details and PDF.' : 'Submit, upload PDF, or track your supervisor review.'; ?>
                    </div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary flex-shrink-0"></i>
        </a>
    <?php else: ?>
        <div class="gt-mobile-card p-3 bg-white d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <div class="gt-mobile-icon-box bg-light-blue text-primary flex-shrink-0">
                    <i class="bi bi-file-earmark-text fs-5"></i>
                </div>
                <div class="min-w-0">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span class="fw-bold text-dark">Proposal</span>
                        <span class="badge border <?php echo $propBadgeClass; ?>" style="font-size: 0.7rem;"><?php echo htmlspecialchars($propStatusText, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="small text-secondary">Proposal submission is managed by your Group Leader.</div>
                </div>
            </div>
        </div>
    <?php endif; ?>

        <?php if ($isLeader || $isSolo): ?>
        <!-- Leader / Solo Project Task Management -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/tasks/manage', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-kanban fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">Project Task Management</div>
                    <div class="small text-secondary"><?php echo $isSolo ? 'Configure timeline and manage solo tasks' : 'Create, assign, and track team member tasks'; ?></div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
        <?php endif; ?>

        <?php if ($isLeader): ?>
        <!-- Leader Weekly Reports Inbox -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports/inbox', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-inbox fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">Weekly Reports Inbox</div>
                    <div class="small text-secondary">Review submitted weekly progress reports from team members</div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
        <?php endif; ?>

        <!-- Submissions Link -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/submissions', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-file-earmark-arrow-up fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">Submissions</div>
                    <div class="small text-secondary">Upload and manage your task submissions</div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>

        <!-- Reports & Analytics Link -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/reports', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-bar-chart-line fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">Project Reports &amp; Analytics</div>
                    <div class="small text-secondary">Track your project progress, reports, and key insights</div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>

        <!-- Proposal Link -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/dashboard#proposal-workspace', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-file-earmark-medical fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">FYP Proposal Workspace</div>
                    <div class="small text-secondary">Status: <strong class="text-capitalize"><?php echo str_replace('_', ' ', $proposalStatus); ?></strong></div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>

        <!-- Final Documentation Link -->
        <a href="<?php echo htmlspecialchars($baseUrl . '/student/thesis', ENT_QUOTES, 'UTF-8'); ?>" class="gt-mobile-nav-card text-decoration-none bg-white p-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <div class="gt-mobile-icon-box bg-light-blue text-primary">
                    <i class="bi bi-mortarboard fs-5"></i>
                </div>
                <div>
                    <div class="fw-bold text-dark mb-0">Final Documentation &amp; Deliverables</div>
                    <div class="small text-secondary">Upload and manage final academic documentation</div>
                </div>
            </div>
            <i class="bi bi-chevron-right text-secondary"></i>
        </a>
    </div>
</div>

<!-- Group Members Modal -->
<?php if (!empty($members)): ?>
<div class="modal fade" id="projectMembersModal" tabindex="-1" aria-labelledby="projectMembersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark" id="projectMembersModalLabel">
                    <i class="bi bi-people me-2 text-primary"></i> Group Members
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="list-group list-group-flush">
                    <?php foreach ($members as $m): ?>
                        <div class="list-group-item px-0 py-2 d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-2">
                                <div class="gt-user-avatar-circle" style="width: 34px; height: 34px; font-size: 0.85rem;">
                                    <?php echo strtoupper(substr($m['name'] ?? 'M', 0, 1)); ?>
                                </div>
                                <div>
                                    <div class="fw-semibold text-dark mb-0"><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($m['roll_no'] ?? ($m['email'] ?? '')); ?></div>
                                </div>
                            </div>
                            <?php if (!empty($m['is_leader'])): ?>
                                <span class="badge bg-primary text-white">Group Leader</span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border">Member</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

