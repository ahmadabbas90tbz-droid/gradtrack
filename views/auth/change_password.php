<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;

$user = Auth::user();
$role = $user['role'] ?? 'student';
$dashboardUrl = $baseUrl . '/' . ($role === 'admin' ? 'admin' : ($role === 'supervisor' ? 'supervisor' : 'student')) . '/dashboard';
$cancelFallback = ($role === 'student')
    ? ($baseUrl . '/student/profile')
    : (($role === 'supervisor') ? ($baseUrl . '/supervisor/profile') : $dashboardUrl);
?>

<div class="row justify-content-center m-0">
    <div class="col-12" style="max-width: 460px;">
        <div class="gt-auth-card p-4">
            <!-- Header Branding -->
            <div class="text-center mb-3">
                <div class="mb-2 d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 44px; height: 44px;">
                    <i class="bi bi-shield-lock fs-4 text-primary"></i>
                </div>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Change Account Password</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">
                    Update your security credentials for <strong class="text-dark"><?php echo htmlspecialchars($user['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></strong>
                </p>
            </div>

            <!-- Change Password Form -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/change-password', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="changePasswordForm" class="gt-form-compact">
                <?php echo Csrf::field(); ?>

                <!-- Current Password -->
                <div class="mb-2 text-start">
                    <label for="current_password" class="form-label">Current Password</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-key text-secondary"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="current_password" name="current_password" placeholder="Enter current password" required autofocus style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="current_password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- New Password -->
                <div class="mb-2 text-start">
                    <label for="new_password" class="form-label">New Password</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-lock text-secondary"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="new_password" name="new_password" placeholder="Minimum 8 characters" required style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="new_password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Confirm New Password -->
                <div class="mb-3 text-start">
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-shield-check text-secondary"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="confirm_password" name="confirm_password" placeholder="Re-enter new password" required style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="confirm_password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Security Policy Card -->
                <div class="py-2 px-3 mb-3 rounded-3 text-start bg-light border" style="font-size: 0.78rem; color: #64748b;">
                    <div class="fw-semibold text-dark mb-1"><i class="bi bi-shield-check text-primary me-1"></i> Requirements:</div>
                    <ul class="mb-0 ps-3" style="line-height: 1.4;">
                        <li>Minimum 8 characters with letters & numbers</li>
                        <li>Invalidates all other active browser sessions</li>
                    </ul>
                </div>

                <!-- Action Buttons -->
                <div class="d-flex justify-content-between align-items-center gap-2 pt-1">
                    <a href="<?php echo htmlspecialchars(smart_back_url($cancelFallback), ENT_QUOTES, 'UTF-8'); ?>" data-fallback-url="<?php echo htmlspecialchars($cancelFallback, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-light px-3 py-2 fw-medium border small gt-smart-back-btn" style="border-radius: 7px; font-size: 0.88rem;">
                        <i class="bi bi-arrow-left me-1"></i> Cancel
                    </a>
                    <button type="submit" class="btn btn-primary text-white fw-semibold px-4 py-2 d-inline-flex align-items-center gap-2" style="background-color: #0284c7; border-color: #0284c7; border-radius: 7px; font-size: 0.92rem; box-shadow: 0 2px 4px rgba(2, 132, 199, 0.15);">
                        <i class="bi bi-check2"></i>
                        <span>Update Password</span>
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
