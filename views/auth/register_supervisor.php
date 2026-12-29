<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;

// Detect whether user arrived via co-supervisor invitation workflow
$isCoSupervisorInviteWorkflow = !empty($invitationToken) || !empty($invitation);
?>

<div class="row justify-content-center m-0">
    <div class="col-12 col-lg-8 col-xl-7">
        <?php if (!empty($invitationToken) && empty($invitation)): ?>
            <!-- Co-Supervisor Invitation Barrier / Error Screen (Invalid / Expired / Unresolved Department) -->
            <div class="gt-auth-card p-4 text-center shadow-sm my-2">
                <?php
                $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                if ($websiteLogoUrl):
                ?>
                    <div class="mb-3">
                        <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 48px; max-width: 240px; object-fit: contain;">
                    </div>
                <?php endif; ?>
                <span class="badge badge-role-supervisor text-uppercase px-3 py-1 mb-2">Faculty Portal</span>
                <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3 d-block mx-auto" style="width: 64px; height: 64px;">
                    <i class="bi bi-shield-x fs-1"></i>
                </div>
                <h3 class="fw-bold text-dark mb-2">Co-Supervisor Invitation Notice</h3>
                <div class="alert alert-danger border-danger shadow-sm text-start mb-4 mx-auto" style="max-width: 560px;">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-exclamation-triangle-fill fs-4 me-3 text-danger flex-shrink-0"></i>
                        <div>
                            <div class="fw-bold mb-1">Registration Cannot Proceed</div>
                            <div class="small">
                                <?php echo htmlspecialchars($invitationError ?? 'The provided co-supervisor invitation link is invalid, expired, or has already been revoked.', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    </div>
                </div>
                <p class="text-secondary small mb-4 mx-auto" style="max-width: 520px;">
                    Co-Supervisor registration requires a valid, active class invitation link issued by a Primary Supervisor. If you believe this is an error, please request an updated invitation link from your Primary Supervisor or contact the University FYP Administration.
                </p>
                <div class="d-flex flex-wrap justify-content-center gap-3">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login?role=supervisor', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-4 shadow-sm">
                        <i class="bi bi-person-badge me-1"></i> Login as Supervisor
                    </a>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-3">
                        <i class="bi bi-house me-1"></i> Return to Home
                    </a>
                </div>
            </div>
        <?php else: ?>
            <!-- Co-Supervisor or Primary Supervisor Registration Form -->
            <div class="gt-auth-card p-3 p-md-4 my-2 shadow-sm">
                <!-- Account Type Switcher Tabs (Strictly REMOVED for Co-Supervisor Invitation Workflow; preserved only for normal supervisor registration) -->
                <?php if (!$isCoSupervisorInviteWorkflow): ?>
                    <div class="d-flex justify-content-center mb-3">
                        <div class="btn-group p-1 bg-light rounded-pill border" role="group" aria-label="Account Type Selection">
                            <a href="<?php echo htmlspecialchars($baseUrl . '/register', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm rounded-pill px-3 text-secondary">
                                <i class="bi bi-mortarboard me-1"></i> Student Registration
                            </a>
                            <a href="<?php echo htmlspecialchars($baseUrl . '/register/supervisor', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold shadow-sm">
                                <i class="bi bi-person-badge me-1"></i> Supervisor Registration
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="text-center mb-3">
                    <?php
                    $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                    if ($websiteLogoUrl):
                    ?>
                        <div class="mb-2">
                            <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 48px; max-width: 240px; object-fit: contain;">
                        </div>
                    <?php endif; ?>
                    <span class="badge badge-role-supervisor text-uppercase px-3 py-1 mb-1">Faculty Portal</span>
                    <h3 class="fw-bold text-dark mb-1">
                        <?php echo !empty($invitation) ? 'Co-Supervisor Registration' : 'Supervisor Registration'; ?>
                    </h3>
                    <p class="text-secondary small mb-0">
                        <?php echo !empty($invitation) 
                            ? 'Register as an authorized Co-Supervisor for your invited FYP academic class. Credentials will be verified by the University FYP Admin.'
                            : 'Register as an authorized Project Supervisor on GradTrack. Credentials will be verified by the University FYP Admin.'; ?>
                    </p>
                </div>

                <?php if (!empty($invitation)): ?>
                    <div class="alert alert-info border-primary shadow-sm mb-4">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-people-fill fs-3 text-primary me-3"></i>
                            <div>
                                <h6 class="fw-bold mb-1 text-primary">Class-Linked Co-Supervisor Invitation</h6>
                                <div class="small text-dark">
                                    You are registering as Co-Supervisor for <strong><?php echo htmlspecialchars($invitation['class_name'] ?? 'FYP Class', ENT_QUOTES, 'UTF-8'); ?></strong> (<code><?php echo htmlspecialchars($invitation['class_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></code>)
                                    invited by <strong><?php echo htmlspecialchars($invitation['supervisor_name'] ?? $invitation['creator_name'] ?? 'Primary Supervisor', ENT_QUOTES, 'UTF-8'); ?></strong>.
                                    Upon Admin verification and approval, you will automatically receive equal functional access to this class.
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <form action="<?php echo htmlspecialchars($baseUrl . '/register/supervisor', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="supervisorRegisterForm">
                    <?php echo Csrf::field(); ?>
                    <?php if (!empty($invitation)): ?>
                        <input type="hidden" name="invitation_token" value="<?php echo htmlspecialchars($invitation['token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php endif; ?>

                    <!-- SECTION 1: Faculty Identification -->
                    <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">1. Faculty Identity & Department</h5>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="name" class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?php echo isset($errors['name']) ? 'is-invalid' : ''; ?>" id="name" name="name" value="<?php echo htmlspecialchars($old['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., Dr. Asim Khan" required autocomplete="name">
                            <?php if (isset($errors['name'])): ?>
                                <div class="invalid-feedback"><?php echo htmlspecialchars($errors['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="staff_code" class="form-label">Staff / Faculty Employee ID <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?php echo isset($errors['staff_code']) ? 'is-invalid' : ''; ?>" id="staff_code" name="staff_code" value="<?php echo htmlspecialchars($old['staff_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., EMP-CS-108" required>
                            <div class="form-text">Official university employee identifier.</div>
                            <?php if (isset($errors['staff_code'])): ?>
                                <div class="invalid-feedback"><?php echo htmlspecialchars($errors['staff_code'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label for="email" class="form-label">Official University Email Address <span class="text-danger">*</span></label>
                            <input type="email" class="form-control <?php echo isset($errors['email']) ? 'is-invalid' : ''; ?>" id="email" name="email" value="<?php echo htmlspecialchars($old['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="faculty.name@university.edu.pk" required autocomplete="email">
                            <div class="form-text">A secure, single-use email verification link will be dispatched here.</div>
                            <?php if (isset($errors['email'])): ?>
                                <div class="invalid-feedback"><?php echo htmlspecialchars($errors['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label for="department_id" class="form-label fw-semibold text-dark">Academic Department <span class="text-danger">*</span></label>
                            <?php if (!empty($invitation)): ?>
                                <?php
                                    $assignedDeptName = $invitation['department_name'] ?? 'Assigned Academic Department';
                                    if (!empty($invitation['department_code'])) {
                                        $assignedDeptName .= ' (' . $invitation['department_code'] . ')';
                                    }
                                ?>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-primary border-end-0">
                                        <i class="bi bi-building-lock"></i>
                                    </span>
                                    <input type="text" class="form-control bg-light text-dark fw-semibold border-start-0" id="department_id_display" value="<?php echo htmlspecialchars($assignedDeptName, ENT_QUOTES, 'UTF-8'); ?>" readonly style="cursor: not-allowed;" aria-readonly="true">
                                    <span class="input-group-text bg-light text-success border-start-0">
                                        <i class="bi bi-lock-fill" title="Department locked to Primary Supervisor's department"></i>
                                    </span>
                                </div>
                                <input type="hidden" name="department_id" id="department_id" value="<?php echo (int)($invitation['department_id'] ?? 0); ?>">
                                <div class="form-text text-primary small d-flex align-items-center gap-1 mt-1">
                                    <i class="bi bi-info-circle-fill"></i>
                                    <span>Automatically assigned based on the inviting Primary Supervisor's department.</span>
                                </div>
                            <?php else: ?>
                                <select class="form-select <?php echo isset($errors['department_id']) ? 'is-invalid' : ''; ?>" id="department_id" name="department_id" required>
                                    <option value="">-- Choose Academic Department --</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo (int)$dept['id']; ?>" <?php echo (isset($old['department_id']) && (int)$old['department_id'] === (int)$dept['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($dept['name'] . (!empty($dept['code']) ? ' (' . $dept['code'] . ')' : ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['department_id'])): ?>
                                    <div class="invalid-feedback"><?php echo htmlspecialchars($errors['department_id'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- SECTION 2: Account Security -->
                    <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">2. Account Credentials</h5>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>" id="password" name="password" minlength="8" placeholder="Minimum 8 characters" required autocomplete="new-password">
                                <button class="btn btn-outline-secondary toggle-password-btn" type="button" data-target="password" title="Show password" aria-label="Toggle password visibility">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <?php if (isset($errors['password'])): ?>
                                    <div class="invalid-feedback"><?php echo htmlspecialchars($errors['password'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control <?php echo isset($errors['confirm_password']) ? 'is-invalid' : ''; ?>" id="confirm_password" name="confirm_password" minlength="8" placeholder="Re-type password" required autocomplete="new-password">
                                <button class="btn btn-outline-secondary toggle-password-btn" type="button" data-target="confirm_password" title="Show password" aria-label="Toggle confirm password visibility">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <?php if (isset($errors['confirm_password'])): ?>
                                    <div class="invalid-feedback"><?php echo htmlspecialchars($errors['confirm_password'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Important Notice -->
                    <div class="alert alert-light border small text-secondary mb-4">
                        <strong class="text-dark">Faculty Verification Notice:</strong> Newly registered Supervisor accounts start in <code>pending_email_verification</code> status. Upon link confirmation, accounts transition to <code>pending_admin_approval</code>. The University Admin will verify your Staff ID against faculty records before granting dashboard access.
                    </div>

                    <!-- Submit Button -->
                    <div class="d-grid mb-3">
                        <button type="submit" class="btn btn-gt-primary btn-lg fw-bold shadow-sm" id="submitBtn">
                            <?php echo !empty($invitation) ? 'Register as Co-Supervisor' : 'Register as Supervisor'; ?>
                        </button>
                    </div>

                    <div class="text-center small text-secondary">
                        Already have an approved account? <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="fw-semibold text-decoration-none">Sign In</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Client-side quick validation
    var form = document.getElementById('supervisorRegisterForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            var pwd = document.getElementById('password').value;
            var confirmPwd = document.getElementById('confirm_password').value;

            if (pwd.length < 8) {
                e.preventDefault();
                if (typeof window.showGradTrackToast === 'function') {
                    window.showGradTrackToast('Password must be at least 8 characters long.', 'warning');
                } else {
                    alert('Password must be at least 8 characters long.');
                }
                return false;
            }

            if (pwd !== confirmPwd) {
                e.preventDefault();
                if (typeof window.showGradTrackToast === 'function') {
                    window.showGradTrackToast('Password confirmation does not match.', 'info');
                } else {
                    alert('Password confirmation does not match.');
                }
                return false;
            }
        });
    }
});
</script>
