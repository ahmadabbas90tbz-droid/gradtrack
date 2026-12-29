<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$pendingReqCount = count($pendingRequests ?? []);
$pendingRecCount = count(array_filter($recommendations ?? [], fn($r) => ($r['status'] ?? '') === 'pending'));
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/admin/approvals'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold text-dark mb-0">Technical Skills &amp; Approval Management</h2>
        <p class="text-secondary small mb-0">Manage global registration skill options, approve student custom skills, and review supervisor recommendations.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addSkillModal">
            <i class="bi bi-plus-circle"></i>
            <span>Add New Skill to Catalog</span>
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-2 g-md-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="gt-card p-3 border-start border-primary border-4 shadow-sm h-100">
            <div class="d-flex justify-content-between align-items-center text-muted small mb-1">
                <span class="text-uppercase fw-semibold">Global Skills</span>
                <i class="bi bi-code-slash text-primary opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-dark d-block mb-1"><?php echo count($catalogSkills ?? []); ?></span>
            <span class="text-secondary small">Active options</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="gt-card p-3 border-start border-warning border-4 shadow-sm h-100">
            <div class="d-flex justify-content-between align-items-center text-muted small mb-1">
                <span class="text-uppercase fw-semibold">Requests</span>
                <i class="bi bi-person-lines-fill text-warning opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-warning d-block mb-1"><?php echo $pendingReqCount; ?></span>
            <span class="text-secondary small">Awaiting approval</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="gt-card p-3 border-start border-info border-4 shadow-sm h-100">
            <div class="d-flex justify-content-between align-items-center text-muted small mb-1">
                <span class="text-uppercase fw-semibold">Supervisor Recs</span>
                <i class="bi bi-lightbulb text-info opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-info d-block mb-1"><?php echo $pendingRecCount; ?></span>
            <span class="text-secondary small">Faculty recs</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="gt-card p-3 border-start border-success border-4 shadow-sm h-100">
            <div class="d-flex justify-content-between align-items-center text-muted small mb-1">
                <span class="text-uppercase fw-semibold">Domains</span>
                <i class="bi bi-tags text-success opacity-50 fs-5"></i>
            </div>
            <span class="fs-3 fw-bold text-success d-block mb-1"><?php echo count($categories ?? []); ?></span>
            <span class="text-secondary small">Categorized</span>
        </div>
    </div>
</div>

<!-- Tabs Navigation -->
<ul class="nav nav-tabs mb-4" id="skillTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active fw-semibold" id="catalog-tab" data-bs-toggle="tab" data-bs-target="#catalogPane" type="button" role="tab">
            <i class="bi bi-collection me-1"></i> Global Catalog (<?php echo count($catalogSkills ?? []); ?>)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold d-flex align-items-center gap-2" id="requests-tab" data-bs-toggle="tab" data-bs-target="#requestsPane" type="button" role="tab">
            <i class="bi bi-person-lines-fill me-1"></i>
            <span>Student Requests</span>
            <?php if ($pendingReqCount > 0): ?>
                <span class="badge bg-danger rounded-pill"><?php echo $pendingReqCount; ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold d-flex align-items-center gap-2" id="recommendations-tab" data-bs-toggle="tab" data-bs-target="#recommendationsPane" type="button" role="tab">
            <i class="bi bi-lightbulb me-1"></i>
            <span>Supervisor Recommendations</span>
            <?php if ($pendingRecCount > 0): ?>
                <span class="badge bg-info rounded-pill text-dark"><?php echo $pendingRecCount; ?></span>
            <?php endif; ?>
        </button>
    </li>
</ul>

<!-- Tab Content -->
<div class="tab-content" id="skillTabsContent">
    <!-- TAB 1: Global Catalog -->
    <div class="tab-pane fade show active" id="catalogPane" role="tabpanel">
        <div class="gt-card shadow-sm p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <div class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 480px;">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="catalogSearch" placeholder="Filter skills by name or category...">
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <select class="form-select form-select-sm" id="catalogCategoryFilter" style="width: 200px;">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo gt_table_columns_btn('admin_skills_catalog'); ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="catalogTable" data-gt-table="admin_skills_catalog">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="id" style="width: 60px;">ID</th>
                            <th data-gt-col="skill_name">Skill Name</th>
                            <th data-gt-col="category">Category</th>
                            <th data-gt-col="status">Status</th>
                            <th data-gt-col="created_date">Created Date</th>
                            <th data-gt-col="actions" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($catalogSkills)): ?>
                            <tr>
                                <td colspan="6" data-gt-empty-colspan="1" class="text-center py-4 text-muted">No skills in catalog. Click <strong>Add New Skill</strong> to get started.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($catalogSkills as $sk): ?>
                                <tr class="catalog-row" data-name="<?php echo htmlspecialchars(strtolower($sk['name']), ENT_QUOTES, 'UTF-8'); ?>" data-category="<?php echo htmlspecialchars(strtolower($sk['category']), ENT_QUOTES, 'UTF-8'); ?>">
                                    <td data-gt-col="id" class="text-muted small">#<?php echo (int)$sk['id']; ?></td>
                                    <td data-gt-col="skill_name">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($sk['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="category">
                                        <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">
                                            <?php echo htmlspecialchars($sk['category'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="status">
                                        <?php if ((int)$sk['is_active'] === 1): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-pause-circle me-1"></i>Disabled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="created_date" class="text-muted small">
                                        <?php echo htmlspecialchars(substr($sk['created_at'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td data-gt-col="actions" class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/' . (int)$sk['id'] . '/toggle', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                                <?php echo Csrf::field(); ?>
                                                <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.75rem;" title="<?php echo (int)$sk['is_active'] === 1 ? 'Disable Skill' : 'Enable Skill'; ?>">
                                                    <i class="bi <?php echo (int)$sk['is_active'] === 1 ? 'bi-toggle-off' : 'bi-toggle-on'; ?> me-1" aria-hidden="true"></i><?php echo (int)$sk['is_active'] === 1 ? 'Disable' : 'Enable'; ?>
                                                </button>
                                            </form>
                                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/' . (int)$sk['id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Remove <?php echo htmlspecialchars(addslashes($sk['name']), ENT_QUOTES, 'UTF-8'); ?> from registration catalog?">
                                                <?php echo Csrf::field(); ?>
                                                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.75rem;" title="Delete Skill">
                                                    <i class="bi bi-trash3"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: Student Requests -->
    <div class="tab-pane fade" id="requestsPane" role="tabpanel">
        <div class="gt-card shadow-sm p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-1">Student Custom Skill Requests</h5>
                    <p class="text-secondary small mb-0">Review skills requested by students during registration or profile updates. Approving a skill adds it permanently to the global catalog and assigns it to the student.</p>
                </div>
                <?php echo gt_table_columns_btn('admin_skill_requests'); ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="admin_skill_requests">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="student">Student</th>
                            <th data-gt-col="roll_class">Roll / Class</th>
                            <th data-gt-col="requested_skill">Requested Skill</th>
                            <th data-gt-col="category">Category</th>
                            <th data-gt-col="proficiency">Proficiency</th>
                            <th data-gt-col="status">Status</th>
                            <th data-gt-col="submitted">Submitted</th>
                            <th data-gt-col="actions" class="text-end">Review Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($allRequests)): ?>
                            <tr>
                                <td colspan="8" data-gt-empty-colspan="1" class="text-center py-4 text-muted">No student custom skill requests submitted.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($allRequests as $req): ?>
                                <?php
                                    $reqStatus = $req['status'] ?? 'pending';
                                    $statusBadge = match($reqStatus) {
                                        'approved' => 'bg-success-subtle text-success border border-success-subtle',
                                        'rejected' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                        default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                    };
                                ?>
                                <tr>
                                    <td data-gt-col="student">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($req['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="text-muted small"><?php echo htmlspecialchars($req['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="roll_class">
                                        <div class="small fw-semibold"><?php echo htmlspecialchars($req['roll_no'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="requested_skill">
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                                            <?php echo htmlspecialchars($req['skill_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="category">
                                        <span class="badge bg-light text-secondary border">
                                            <?php echo htmlspecialchars($req['category'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="proficiency">
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                            <?php echo ucfirst(htmlspecialchars($req['proficiency'], ENT_QUOTES, 'UTF-8')); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="status">
                                        <span class="badge <?php echo $statusBadge; ?>">
                                            <?php echo ucfirst($reqStatus); ?>
                                        </span>
                                        <?php if (!empty($req['admin_notes']) && $reqStatus === 'rejected'): ?>
                                            <div class="text-danger small mt-1" style="font-size: 0.72rem;">Reason: <?php echo htmlspecialchars($req['admin_notes'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="submitted" class="text-muted small">
                                        <?php echo htmlspecialchars(substr($req['created_at'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td data-gt-col="actions" class="text-end">
                                        <?php if ($reqStatus === 'pending'): ?>
                                            <div class="d-inline-flex gap-1">
                                                <button type="button" class="btn btn-success btn-sm py-0 px-2" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#approveReqModal_<?php echo (int)$req['id']; ?>">
                                                    <i class="bi bi-check-lg me-1"></i>Approve
                                                </button>
                                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#rejectReqModal_<?php echo (int)$req['id']; ?>">
                                                    <i class="bi bi-x-lg me-1"></i>Reject
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">Reviewed</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: Supervisor Recommendations -->
    <div class="tab-pane fade" id="recommendationsPane" role="tabpanel">
        <div class="gt-card shadow-sm p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-1">Supervisor Skill Recommendations</h5>
                    <p class="text-secondary small mb-0">Skills recommended by faculty supervisors for permanent inclusion in the global student technical skills catalog.</p>
                </div>
                <?php echo gt_table_columns_btn('admin_skill_recommendations'); ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-gt-table="admin_skill_recommendations">
                    <thead class="table-light">
                        <tr>
                            <th data-gt-col="supervisor">Supervisor</th>
                            <th data-gt-col="recommended_skill">Recommended Skill</th>
                            <th data-gt-col="category">Category</th>
                            <th data-gt-col="student_reference">Student Reference</th>
                            <th data-gt-col="note">Supervisor Note</th>
                            <th data-gt-col="status">Status</th>
                            <th data-gt-col="submitted">Submitted</th>
                            <th data-gt-col="actions" class="text-end">Review Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recommendations)): ?>
                            <tr>
                                <td colspan="8" data-gt-empty-colspan="1" class="text-center py-4 text-muted">No supervisor skill recommendations submitted yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recommendations as $rec): ?>
                                <?php
                                    $recStatus = $rec['status'] ?? 'pending';
                                    $statusBadge = match($recStatus) {
                                        'approved' => 'bg-success-subtle text-success border border-success-subtle',
                                        'rejected' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                        default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                    };
                                ?>
                                <tr>
                                    <td data-gt-col="supervisor">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($rec['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="text-muted small"><?php echo htmlspecialchars($rec['supervisor_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="recommended_skill">
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                                            <?php echo htmlspecialchars($rec['skill_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="category">
                                        <span class="badge bg-light text-secondary border">
                                            <?php echo htmlspecialchars($rec['category'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-gt-col="student_reference">
                                        <?php echo !empty($rec['student_name']) ? htmlspecialchars($rec['student_name'], ENT_QUOTES, 'UTF-8') : '<span class="text-muted">General</span>'; ?>
                                    </td>
                                    <td data-gt-col="note" class="small text-secondary">
                                        <?php echo !empty($rec['recommendation_note']) ? htmlspecialchars($rec['recommendation_note'], ENT_QUOTES, 'UTF-8') : '—'; ?>
                                    </td>
                                    <td data-gt-col="status">
                                        <span class="badge <?php echo $statusBadge; ?>">
                                            <?php echo ucfirst($recStatus); ?>
                                        </span>
                                        <?php if (!empty($rec['admin_notes']) && $recStatus === 'rejected'): ?>
                                            <div class="text-danger small mt-1" style="font-size: 0.72rem;">Reason: <?php echo htmlspecialchars($rec['admin_notes'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="submitted" class="text-muted small">
                                        <?php echo htmlspecialchars(substr($rec['created_at'], 0, 10), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td data-gt-col="actions" class="text-end">
                                        <?php if ($recStatus === 'pending'): ?>
                                            <div class="d-inline-flex gap-1">
                                                <button type="button" class="btn btn-success btn-sm py-0 px-2" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#approveRecModal_<?php echo (int)$rec['id']; ?>">
                                                    <i class="bi bi-check-lg me-1"></i>Approve
                                                </button>
                                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#rejectRecModal_<?php echo (int)$rec['id']; ?>">
                                                    <i class="bi bi-x-lg me-1"></i>Reject
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">Reviewed</span>
                                        <?php endif; ?>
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

<!-- Modal: Add New Skill -->
<div class="modal fade" id="addSkillModal" tabindex="-1" aria-labelledby="addSkillModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/add', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
            <?php echo Csrf::field(); ?>
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="addSkillModalLabel">
                    <i class="bi bi-plus-circle text-primary"></i>
                    <span>Add Skill to Global Catalog</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Skill Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="name" placeholder="e.g. Flutter, PyTorch, Docker, Kubernetes" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Skill Category <span class="text-danger">*</span></label>
                    <select class="form-select" name="category" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-medium">
                    <i class="bi bi-check-lg me-1"></i> Add Skill
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Approval/Rejection Modals for Student Requests -->
<?php if (!empty($allRequests)): ?>
    <?php foreach ($allRequests as $req): ?>
        <?php if (($req['status'] ?? '') === 'pending'): ?>
            <!-- Approve Request Modal -->
            <div class="modal fade" id="approveReqModal_<?php echo (int)$req['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/requests/' . (int)$req['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
                        <?php echo Csrf::field(); ?>
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold text-success d-flex align-items-center gap-2">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Approve Custom Skill Request</span>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-secondary mb-3">
                                Approving this request will add <strong><?php echo htmlspecialchars($req['skill_name'], ENT_QUOTES, 'UTF-8'); ?></strong> to the global registration catalog and assign it to <strong><?php echo htmlspecialchars($req['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong> with <strong><?php echo ucfirst(htmlspecialchars($req['proficiency'], ENT_QUOTES, 'UTF-8')); ?></strong> proficiency.
                            </p>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-dark">Confirm or Change Category</label>
                                <select class="form-select form-select-sm" name="category">
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $cat === ($req['category'] ?? '') ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                            <button type="submit" class="btn btn-success btn-sm px-3 fw-medium">
                                <i class="bi bi-check-lg me-1"></i> Confirm &amp; Approve
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Reject Request Modal -->
            <div class="modal fade" id="rejectReqModal_<?php echo (int)$req['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/requests/' . (int)$req['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
                        <?php echo Csrf::field(); ?>
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold text-danger d-flex align-items-center gap-2">
                                <i class="bi bi-x-circle-fill"></i>
                                <span>Reject Custom Skill Request</span>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-secondary mb-3">
                                You are rejecting the custom skill request for <strong><?php echo htmlspecialchars($req['skill_name'], ENT_QUOTES, 'UTF-8'); ?></strong> requested by <strong><?php echo htmlspecialchars($req['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                            </p>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-dark">Optional Rejection Reason</label>
                                <textarea class="form-control form-control-sm" name="reason" rows="3" placeholder="Provide feedback to the student (e.g. Skill is already listed as React.js, or not applicable to FYP curriculum)..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                            <button type="submit" class="btn btn-danger btn-sm px-3 fw-medium">
                                <i class="bi bi-x-lg me-1"></i> Reject Request
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Approval/Rejection Modals for Supervisor Recommendations -->
<?php if (!empty($recommendations)): ?>
    <?php foreach ($recommendations as $rec): ?>
        <?php if (($rec['status'] ?? '') === 'pending'): ?>
            <!-- Approve Recommendation Modal -->
            <div class="modal fade" id="approveRecModal_<?php echo (int)$rec['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/recommendations/' . (int)$rec['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
                        <?php echo Csrf::field(); ?>
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold text-success d-flex align-items-center gap-2">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Approve Faculty Skill Recommendation</span>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-secondary mb-3">
                                Recommended by <strong><?php echo htmlspecialchars($rec['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>:
                                <br>
                                Skill: <strong><?php echo htmlspecialchars($rec['skill_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </p>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-dark">Assign Domain Category</label>
                                <select class="form-select form-select-sm" name="category">
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $cat === ($rec['category'] ?? '') ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                            <button type="submit" class="btn btn-success btn-sm px-3 fw-medium">
                                <i class="bi bi-check-lg me-1"></i> Approve &amp; Catalog
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Reject Recommendation Modal -->
            <div class="modal fade" id="rejectRecModal_<?php echo (int)$rec['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/skills/recommendations/' . (int)$rec['id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
                        <?php echo Csrf::field(); ?>
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold text-danger d-flex align-items-center gap-2">
                                <i class="bi bi-x-circle-fill"></i>
                                <span>Reject Skill Recommendation</span>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-secondary mb-3">
                                Reject recommendation for <strong><?php echo htmlspecialchars($rec['skill_name'], ENT_QUOTES, 'UTF-8'); ?></strong> from <strong><?php echo htmlspecialchars($rec['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                            </p>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-dark">Rejection Note / Feedback</label>
                                <textarea class="form-control form-control-sm" name="reason" rows="3" placeholder="Reason for not adding to catalog..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                            <button type="submit" class="btn btn-danger btn-sm px-3 fw-medium">
                                <i class="bi bi-x-lg me-1"></i> Reject
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('catalogSearch');
    const categoryFilter = document.getElementById('catalogCategoryFilter');
    const rows = document.querySelectorAll('.catalog-row');

    function filterCatalog() {
        const query = (searchInput.value || '').trim().toLowerCase();
        const cat = (categoryFilter.value || '').trim().toLowerCase();

        rows.forEach(row => {
            const rowName = row.getAttribute('data-name') || '';
            const rowCat = row.getAttribute('data-category') || '';

            const matchQuery = !query || rowName.includes(query) || rowCat.includes(query);
            const matchCat = !cat || rowCat === cat;

            row.style.display = (matchQuery && matchCat) ? '' : 'none';
        });
    }

    if (searchInput) searchInput.addEventListener('input', filterCatalog);
    if (categoryFilter) categoryFilter.addEventListener('change', filterCatalog);

    // Deep link tab selection via URL hash
    if (window.location.hash === '#requestsTab') {
        const reqTabBtn = document.getElementById('requests-tab');
        if (reqTabBtn && window.bootstrap && bootstrap.Tab) {
            bootstrap.Tab.getOrCreateInstance(reqTabBtn).show();
        }
    } else if (window.location.hash === '#recommendationsTab') {
        const recTabBtn = document.getElementById('recommendations-tab');
        if (recTabBtn && window.bootstrap && bootstrap.Tab) {
            bootstrap.Tab.getOrCreateInstance(recTabBtn).show();
        }
    }
});
</script>

