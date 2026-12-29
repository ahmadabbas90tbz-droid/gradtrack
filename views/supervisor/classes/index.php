<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-2">
    <?php echo smart_back_button($baseUrl . '/supervisor/academics'); ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold text-dark mb-0">My Academic Classes</h2>
        <p class="text-secondary small mb-0">Manage your authorized academic classes, invitation links, enrolled students, and FYP groups.</p>
    </div>
    <div>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-3 shadow-sm">
            <i class="bi bi-plus-circle me-1"></i> Create New Class
        </a>
    </div>
</div>

<!-- Search & Filters -->
<div class="gt-card p-3 mb-4 shadow-sm">
    <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" method="GET" class="row g-2 align-items-center">
        <div class="col-md-7">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" class="form-control border-start-0" placeholder="Search by class name, class code, session, or program..." value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="active" <?php echo ($filters['status'] === 'active') ? 'selected' : ''; ?>>Active Only</option>
                <option value="archived" <?php echo ($filters['status'] === 'archived') ? 'selected' : ''; ?>>Archived Only</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
            <?php if (!empty($filters['search']) || !empty($filters['status'])): ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary" title="Reset Filters"><i class="bi bi-x-lg"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Classes Grid / Table -->
<?php if (empty($classes)): ?>
    <div class="gt-card p-5 text-center shadow-sm">
        <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 72px; height: 72px;">
            <i class="bi bi-folder-x fs-1 text-secondary"></i>
        </div>
        <h4 class="fw-bold text-dark mb-1">No Academic Classes Found</h4>
        <p class="text-secondary small mb-4">You have not created any classes matching the current filters. Create a class within your authorized academic cohort scope to start inviting students.</p>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-4">
            <i class="bi bi-plus-circle me-1"></i> Create Your First Class
        </a>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($classes as $c): ?>
            <div class="col-md-6 col-lg-4">
                <div class="gt-card h-100 shadow-sm border d-flex flex-column justify-content-between p-4">
                    <div>
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge font-monospace bg-light text-dark border px-2 py-1">
                                <?php echo htmlspecialchars($c['class_code'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <div>
                                <?php if (!empty($c['is_primary'])): ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 me-1"><i class="bi bi-star-fill me-1"></i>Primary Supervisor</span>
                                <?php elseif (($c['user_class_role'] ?? 'primary') === 'co_supervisor'): ?>
                                    <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle px-2 py-1 me-1"><i class="bi bi-person-badge me-1"></i>Co-Supervisor</span>
                                <?php endif; ?>
                                <?php if ($c['status'] === 'active'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">Archived</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <h5 class="fw-bold text-dark mb-1">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $c['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-dark hover-primary">
                                <?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        </h5>
                        <p class="text-muted small mb-2">
                            <?php echo htmlspecialchars($c['academic_program'] . ' — ' . $c['semester'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>

                        <div class="bg-light rounded p-2 mb-3 small text-secondary">
                            <div><strong>Dept:</strong> <?php echo htmlspecialchars($c['department_name'] . ' (' . $c['department_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                            <div><strong>Cohort:</strong> <?php echo htmlspecialchars($c['cohort_label'] . ' [' . $c['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?></div>
                            <div><strong>Session &amp; Sec:</strong> <?php echo htmlspecialchars($c['academic_session'] . ' — ' . $c['section'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php if (empty($c['is_primary']) && !empty($c['primary_supervisor_name'])): ?>
                                <div class="mt-1 pt-1 border-top border-secondary-subtle">
                                    <strong class="text-dark">Primary Supervisor:</strong> 
                                    <span class="text-primary fw-semibold"><?php echo htmlspecialchars($c['primary_supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="badge bg-success-subtle text-success ms-1">Active Assignment</span>
                                </div>
                            <?php elseif (!empty($c['is_primary'])): ?>
                                <div class="mt-1 pt-1 border-top border-secondary-subtle">
                                    <strong class="text-dark">Co-Supervisors:</strong> 
                                    <?php if (!empty($c['co_supervisors'])): ?>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <?php foreach ($c['co_supervisors'] as $csup): ?>
                                                <?php if (($csup['status'] ?? '') === 'suspended'): ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1" title="Suspended Co-Supervisor">
                                                        <i class="bi bi-pause-circle me-1"></i><?php echo htmlspecialchars($csup['name'], ENT_QUOTES, 'UTF-8'); ?> (Suspended)
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-white text-dark border px-2 py-1" title="Assigned Co-Supervisor">
                                                        <i class="bi bi-person-check text-success me-1"></i><?php echo htmlspecialchars($csup['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">None assigned</span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex justify-content-between text-center border-top border-bottom py-2 mb-3">
                            <div>
                                <span class="d-block fw-bold text-primary fs-5"><?php echo (int)($c['enrolled_students_count'] ?? $c['enrolled_count'] ?? 0); ?></span>
                                <span class="text-secondary small">Students</span>
                            </div>
                            <div class="border-start"></div>
                            <div>
                                <span class="d-block fw-bold text-dark fs-5"><?php echo (int)$c['groups_count']; ?></span>
                                <span class="text-secondary small">FYP Groups</span>
                            </div>
                            <div class="border-start"></div>
                            <div>
                                <span class="d-block fw-bold text-warning fs-5"><?php echo (int)($c['pending_enrollments_count'] ?? 0); ?></span>
                                <span class="text-secondary small">Pending</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $c['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm flex-grow-1">
                            <i class="bi bi-speedometer2 me-1"></i> Class Dashboard
                        </a>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $c['id'] . '/edit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Edit Class">
                            <i class="bi bi-pencil"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
