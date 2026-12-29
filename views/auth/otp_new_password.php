<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
$token = $token ?? $_SESSION['otp_reset_verified_token'] ?? '';

$isLoggedIn = Auth::check();
$authRole = Auth::role();
$portalFallbackUrl = $baseUrl . ($authRole === 'supervisor' ? '/supervisor/profile' : ($authRole === 'student' ? '/student/profile' : ($authRole === 'admin' ? '/admin/dashboard' : '/dashboard')));
?>

<div class="row justify-content-center m-0">
    <div class="col-12" style="max-width: 420px;">
        <div class="gt-auth-card p-4">
            <!-- Header Branding -->
            <div class="text-center mb-3">
                <?php
                $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                if ($websiteLogoUrl):
                ?>
                    <div class="mb-2 d-inline-block">
                        <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 48px; max-width: 240px; object-fit: contain;">
                    </div>
                <?php else: ?>
                    <div class="mb-2 d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success" style="width: 44px; height: 44px;">
                        <i class="bi bi-shield-lock-fill fs-4 text-success"></i>
                    </div>
                <?php endif; ?>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Create New Password</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">
                    Identity verified. Choose your new account password.
                </p>
            </div>

            <!-- Set New Password Form -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/forgot-password/otp/reset', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="newPasswordForm" class="gt-form-compact">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">

                <!-- New Password -->
                <div class="mb-2 text-start">
                    <label for="password" class="form-label">New Password</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-lock text-secondary"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="password" name="password" placeholder="At least 8 characters" required autofocus style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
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
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="confirm_password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Password Policy Notice -->
                <div class="py-2 px-3 mb-3 rounded-3 text-start bg-light border" style="font-size: 0.78rem; color: #64748b;">
                    <div class="fw-semibold text-dark mb-1"><i class="bi bi-shield-check text-primary me-1"></i> Requirements:</div>
                    <ul class="mb-0 ps-3" style="line-height: 1.4;">
                        <li>At least 8 characters long</li>
                        <li>Include both uppercase letters and numbers</li>
                    </ul>
                </div>

                <!-- Submit Button -->
                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem; box-shadow: 0 2px 4px rgba(2, 132, 199, 0.15);">
                        <i class="bi bi-check2-circle"></i>
                        <span>Save Password & Sign In</span>
                    </button>
                </div>
            </form>

            <!-- Card Footer Navigation -->
            <div class="text-center pt-2 border-top mt-2">
                <?php if ($isLoggedIn): ?>
                    <a href="<?php echo htmlspecialchars($portalFallbackUrl, ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none small text-secondary" style="font-size: 0.82rem;">
                        Cancel and Return to Portal
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none small text-secondary" style="font-size: 0.82rem;">
                        Cancel and Return to Sign In
                    </a>
                <?php endif; ?>
            </div>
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
