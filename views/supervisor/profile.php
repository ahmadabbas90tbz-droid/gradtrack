<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = $user ?? Auth::user() ?? [];
$supervisor = $supervisor ?? [];
$roleSummary = $roleSummary ?? ['primary_count' => 0, 'co_supervisor_count' => 0, 'label' => 'Faculty Supervisor'];
$classes = $classes ?? [];

$fullName = (string)($user['name'] ?? 'Supervisor');
$userInitial = strtoupper(substr($fullName, 0, 1));
$email = (string)($user['email'] ?? 'N/A');
$staffCode = (string)($supervisor['staff_code'] ?? 'N/A');
$deptName = (string)($supervisor['department_name'] ?? 'N/A');
$deptCode = (string)($supervisor['department_code'] ?? '');
$deptDisplay = $deptName . ($deptCode !== '' ? ' (' . $deptCode . ')' : '');

$accountStatus = strtolower((string)($user['status'] ?? ''));
$isActiveVerified = ($accountStatus === 'active');
$verifierName = trim((string)($supervisor['verifier_name'] ?? ''));
if ($verifierName === '') {
    $verifierName = $isActiveVerified ? 'University FYP Administrator' : 'Pending Administrator Review';
}

$roleLabel = (string)($roleSummary['label'] ?? 'Faculty Supervisor');
$primaryClassesCount = (int)($roleSummary['primary_count'] ?? 0);
$coSupervisorClassesCount = (int)($roleSummary['co_supervisor_count'] ?? 0);
$totalClassesCount = count($classes);
?>

<div class="pb-4">
    <!-- Top Back Navigation & Page Heading -->
    <div class="mb-3 mb-md-4">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/dashboard'); ?>
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">My Profile &amp; Verification</h1>
                <p class="text-secondary small mb-0">
                    Authenticated faculty account details, institutional department affiliation, and verification status.
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge badge-role-supervisor px-3 py-2 text-uppercase">
                    <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Responsive Two-Column Layout -->
    <div class="row g-3 g-md-4 align-items-start">
        <!-- Left Column: Identity Overview Card -->
        <div class="col-12 col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
                <div class="card-body p-4 text-center">
                    <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary fw-bold shadow-sm"
                         style="width: 76px; height: 76px; font-size: 1.85rem;">
                        <?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <h2 class="h5 fw-bold text-dark mb-1">
                        <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
                    </h2>
                    <div class="text-muted small mb-3 text-break">
                        <?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>
                    </div>

                    <div class="d-flex flex-wrap justify-content-center gap-2 mb-3">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                            <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <?php if ($isActiveVerified): ?>
                            <span class="badge badge-status-active px-2 py-1">
                                <i class="bi bi-patch-check-fill me-1"></i>Active &amp; Verified
                            </span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 text-capitalize">
                                <?php echo htmlspecialchars(str_replace('_', ' ', $accountStatus !== '' ? $accountStatus : 'Pending Verification'), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="row g-2 pt-3 border-top text-start">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border text-center">
                                <div class="small text-secondary" style="font-size: 0.72rem;">Primary Classes</div>
                                <div class="fw-bold text-dark fs-5"><?php echo number_format($primaryClassesCount); ?></div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border text-center">
                                <div class="small text-secondary" style="font-size: 0.72rem;">Co-Supervisor</div>
                                <div class="fw-bold text-dark fs-5"><?php echo number_format($coSupervisorClassesCount); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Profile & Verification Details + Account Security -->
        <div class="col-12 col-lg-8 d-flex flex-column gap-3 gap-md-4">
            <!-- Profile & Verification Card (Preserves all authentic embedded section fields) -->
            <div class="card border-0 shadow-sm rounded-3 bg-white" id="supervisor-profile-card">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-person-badge-fill text-primary"></i>
                        <span>Supervisor Profile &amp; Verification</span>
                    </span>
                    <span class="badge badge-role-supervisor text-uppercase px-2 py-1">Faculty</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="small text-secondary mb-1">Faculty Member</div>
                                <div class="fw-bold text-dark text-break">
                                    <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="small text-secondary mb-1">Staff / Employee ID</div>
                                <div class="fw-bold text-dark font-monospace text-break">
                                    <?php echo htmlspecialchars($staffCode, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="small text-secondary mb-1">Official Email</div>
                                <div class="fw-semibold text-dark text-break">
                                    <?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="small text-secondary mb-1">Academic Department</div>
                                <div class="fw-semibold text-dark text-break">
                                    <?php echo htmlspecialchars($deptDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="small text-secondary mb-1">Supervisory Role &amp; Scope</div>
                                <div class="fw-semibold text-dark">
                                    <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?>
                                    <span class="text-muted small d-block mt-1">
                                        <?php echo number_format($totalClassesCount); ?> Active / Historical Class<?php echo $totalClassesCount === 1 ? '' : 'es'; ?> Assigned
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="small text-secondary mb-1">Account Status</div>
                                <div>
                                    <?php if ($isActiveVerified): ?>
                                        <span class="badge badge-status-active">Active &amp; Verified</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle text-capitalize">
                                            <?php echo htmlspecialchars(str_replace('_', ' ', $accountStatus !== '' ? $accountStatus : 'Pending Verification'), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="p-3 rounded-3 bg-light border d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                                <div>
                                    <div class="small text-secondary mb-1">Verified By Admin</div>
                                    <div class="fw-semibold text-dark">
                                        <?php echo htmlspecialchars($verifierName, ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                </div>
                                <?php if ($isActiveVerified): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 align-self-start align-self-sm-center">
                                        <i class="bi bi-shield-fill-check me-1"></i>Verified Institutional Account
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Account Security & Recovery Links -->
            <div class="card border-0 shadow-sm rounded-3 bg-white">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <span class="fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-shield-lock-fill text-primary"></i>
                        <span>Account Security &amp; Recovery</span>
                    </span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex flex-column flex-sm-row flex-wrap gap-2">
                        <a href="<?php echo htmlspecialchars($baseUrl . '/change-password', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-shield-lock"></i>
                            <span>Change Password</span>
                        </a>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-key"></i>
                            <span>Forgot Password</span>
                        </a>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-light border d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-bell text-primary"></i>
                            <span>Notifications</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

