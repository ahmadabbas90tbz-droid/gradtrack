<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$totalCoSupervisors = count($coSupervisors ?? []);
$uniqueClasses = count(array_unique(array_column($coSupervisors ?? [], 'class_id')));
$totalPrimaryClasses = isset($primaryClassesCount)
    ? (int)$primaryClassesCount
    : count(array_filter($classes ?? [], static fn($c) => !empty($c['is_primary'])));
$hasPrimaryOwnership = ($totalPrimaryClasses > 0);
$roleBadgeText = $roleSummary['label'] ?? ($hasPrimaryOwnership ? 'Primary Supervisor' : 'Co-Supervisor');
?>

<!-- Header Navigation & Title -->
<div class="mb-3">
    <div class="mb-2">
        <?php echo smart_back_button($baseUrl . '/supervisor/dashboard'); ?>
    </div>
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">Co-Supervisor Management</h1>
            <p class="text-secondary small mb-0">Collaborate with faculty peers and configure class-specific access permissions.</p>
        </div>
        <div>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm text-nowrap">
                <i class="bi bi-collection me-1"></i> Manage Classes
            </a>
        </div>
    </div>
</div>

<!-- 1. Summary KPI Cards (2-Column Grid on Mobile) -->
<div class="row g-2 g-md-3 mb-4" id="co-supervisors">
    <!-- Card 1: Assigned Co-Supervisors -->
    <div class="col-6 col-md-3">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Co-Supervisors</span>
                <span class="gt-stat-icon gt-stat-icon-indigo">
                    <i class="bi bi-person-badge-fill"></i>
                </span>
            </div>
            <div class="gt-stat-value"><?php echo number_format($totalCoSupervisors); ?></div>
            <div class="gt-stat-meta text-primary text-truncate">Faculty Colleagues</div>
        </div>
    </div>

    <!-- Card 2: Shared Classes -->
    <div class="col-6 col-md-3">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Shared Classes</span>
                <span class="gt-stat-icon gt-stat-icon-teal">
                    <i class="bi bi-collection-fill"></i>
                </span>
            </div>
            <div class="gt-stat-value"><?php echo number_format($uniqueClasses); ?></div>
            <div class="gt-stat-meta text-secondary text-truncate">With Collaborators</div>
        </div>
    </div>

    <!-- Card 3: Primary Classes -->
    <div class="col-6 col-md-3">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Primary Classes</span>
                <span class="gt-stat-icon gt-stat-icon-blue">
                    <i class="bi bi-mortarboard-fill"></i>
                </span>
            </div>
            <div class="gt-stat-value"><?php echo number_format($totalPrimaryClasses); ?></div>
            <div class="gt-stat-meta text-secondary text-truncate">Owned as Primary</div>
        </div>
    </div>

    <!-- Card 4: Authority Status -->
    <div class="col-6 col-md-3">
        <div class="gt-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="gt-stat-label">Your Role</span>
                <span class="gt-stat-icon gt-stat-icon-amber">
                    <i class="bi bi-shield-check"></i>
                </span>
            </div>
            <?php if ($hasPrimaryOwnership): ?>
                <div class="gt-stat-value text-success" style="font-size: 1.25rem;">Owner</div>
                <div class="gt-stat-meta text-secondary text-truncate"><?php echo htmlspecialchars($roleBadgeText, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php else: ?>
                <div class="gt-stat-value text-indigo" style="font-size: 1.25rem;">Restricted</div>
                <div class="gt-stat-meta text-secondary text-truncate"><?php echo htmlspecialchars($roleBadgeText, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 2. Management Information Notice -->
<div class="alert alert-info border-0 shadow-sm rounded-3 d-flex align-items-start gap-3 mb-4">
    <i class="bi bi-info-circle-fill fs-5 text-primary flex-shrink-0 mt-1"></i>
    <div class="small">
        <?php if ($hasPrimaryOwnership): ?>
            <strong>Class-Based Ownership Control:</strong> Co-Supervisor management is strictly scoped per class. Only the classes where you are designated as <strong>Primary Supervisor</strong> appear below for inviting, removing, suspending, or configuring Co-Supervisors.
        <?php else: ?>
            <strong>Per-Class Ownership Restriction:</strong> Co-Supervisor management authority is granted per class only to a class's designated <strong>Primary Supervisor</strong>. You currently do not own any classes as Primary Supervisor. If you are authorized to create a new class, you will serve as its Primary Supervisor and can manage Co-Supervisors for that class.
        <?php endif; ?>
    </div>
</div>

<!-- 3. Assigned Co-Supervisors Roster -->
<div class="mb-4" id="co-supervisor-permissions">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0">Assigned Faculty Co-Supervisors</h5>
        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="small text-primary fw-semibold text-decoration-none">
            Manage via Classes &rarr;
        </a>
    </div>

    <?php if (empty($coSupervisors)): ?>
        <div class="card border-0 shadow-sm rounded-3 p-4 text-center bg-white">
            <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3 mx-auto" style="width: 56px; height: 56px;">
                <i class="bi bi-person-badge fs-3"></i>
            </div>
            <?php if ($hasPrimaryOwnership): ?>
                <h6 class="fw-bold text-dark mb-1">No Co-Supervisors Assigned Yet</h6>
                <p class="text-secondary small mb-3">You haven't assigned any secondary supervisors to your owned academic classes. You can invite colleagues from any Class Details page where you are Primary Supervisor.</p>
            <?php else: ?>
                <h6 class="fw-bold text-dark mb-1">No Primary-Owned Classes Available</h6>
                <p class="text-secondary small mb-3">As a Co-Supervisor on another supervisor's class, you cannot manage Co-Supervisors for that class. Classes you create as Primary Supervisor will support Co-Supervisor management here.</p>
            <?php endif; ?>
            <div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-collection me-1"></i> Go to My Classes
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($coSupervisors as $cs): ?>
                <?php
                    $initial = strtoupper(substr($cs['supervisor_name'] ?? 'F', 0, 1));
                    $classUrl = $baseUrl . '/supervisor/classes/' . (int)$cs['class_id'];
                ?>
                <div class="col-12 col-md-6">
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="d-flex align-items-center gap-3">
                                <div class="d-inline-flex align-items-center justify-content-center bg-indigo-subtle text-indigo rounded-circle fw-bold flex-shrink-0" style="width: 44px; height: 44px; font-size: 1rem;">
                                    <?php echo htmlspecialchars($initial, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div class="min-w-0">
                                    <h6 class="fw-bold text-dark mb-0 text-truncate"><?php echo htmlspecialchars($cs['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></h6>
                                    <div class="small text-muted text-truncate"><?php echo htmlspecialchars($cs['supervisor_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                Active
                            </span>
                        </div>
                        <div class="pt-2 mt-2 border-top small text-secondary">
                            <div class="mb-2">
                                <i class="bi bi-collection me-1 text-primary"></i> Class: <strong><?php echo htmlspecialchars($cs['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="badge bg-light text-dark border font-monospace ms-1"><?php echo htmlspecialchars($cs['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="d-flex justify-content-end">
                                <a href="<?php echo htmlspecialchars($classUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm py-1 px-3 fw-semibold">
                                    <i class="bi bi-sliders me-1"></i> Permissions &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

