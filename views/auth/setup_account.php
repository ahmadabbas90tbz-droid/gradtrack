<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
?>

<div class="row justify-content-center m-0">
    <div class="col-12" style="max-width: 460px;">
        <div class="gt-auth-card p-4">
            <!-- Header Branding -->
            <div class="text-center mb-3">
                <div class="mb-2 d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 44px; height: 44px;">
                    <i class="bi bi-person-check-fill fs-4 text-primary"></i>
                </div>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Welcome to GradTrack</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">
                    Complete your faculty supervisor account setup.
                </p>
            </div>

            <!-- Profile Overview Card -->
            <div class="py-2 px-3 mb-3 rounded-3 text-start bg-light border" style="font-size: 0.82rem;">
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-secondary">Email:</span>
                    <strong class="text-dark font-monospace"><?php echo htmlspecialchars($info['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <?php if (!empty($info['department_name'])): ?>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary">Department:</span>
                        <span class="text-dark fw-medium"><?php echo htmlspecialchars($info['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($info['staff_code'])): ?>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary">Employee ID:</span>
                        <code class="text-dark fw-bold"><?php echo htmlspecialchars($info['staff_code'], ENT_QUOTES, 'UTF-8'); ?></code>
                    </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between">
                    <span class="text-secondary">Role:</span>
                    <span class="badge bg-primary text-white">Faculty Supervisor</span>
                </div>
            </div>

            <!-- Setup Form -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/setup-account', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="setupAccountForm" class="gt-form-compact">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">

                <!-- Full Name -->
                <div class="mb-2 text-start">
                    <label for="name" class="form-label">Full Name</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-person text-secondary"></i>
                        </span>
                        <input type="text" class="form-control border-start-0 ps-2" id="name" name="name" value="<?php echo htmlspecialchars($info['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required style="height: 40px;">
                    </div>
                </div>

                <!-- Password -->
                <div class="mb-3 text-start">
                    <label for="password" class="form-label">Create Password</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-lock text-secondary"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="password" name="password" placeholder="Minimum 8 characters" required autofocus style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem; box-shadow: 0 2px 4px rgba(2, 132, 199, 0.15);">
                        <i class="bi bi-check2-circle"></i>
                        <span>Activate & Sign In</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.gt-login-input-group .input-group-text,
.gt-login-input-group .form-control,
.gt-login-input-group .btn {
    border-color: #cbd5e1;
}
.gt-login-input-group:focus-within .input-group-text,
.gt-login-input-group:focus-within .form-control,
.gt-login-input-group:focus-within .btn {
    border-color: #0284c7 !important;
}
</style>
