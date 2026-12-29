<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;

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
                    <div class="mb-2 d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 44px; height: 44px;">
                        <i class="bi bi-shield-check fs-4 text-primary"></i>
                    </div>
                <?php endif; ?>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Reset via Email OTP</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">
                    Enter your registered email address to receive a 6-digit one-time passcode.
                </p>
            </div>

            <!-- Informational Notice -->
            <div class="alert alert-info py-2 px-3 mb-3 d-flex align-items-start gap-2 border-0 rounded-3" style="background-color: #f0fdf4; border: 1px solid #bbf7d0 !important; color: #166534; font-size: 0.8rem;">
                <i class="bi bi-info-circle-fill mt-1 flex-shrink-0" style="color: #16a34a;"></i>
                <div>
                    Your OTP normally arrives within 10–30 seconds. Please check your inbox and spam folder.
                </div>
            </div>

            <!-- OTP Request Form -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/forgot-password/otp', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="otpRequestForm" class="gt-form-compact">
                <?php echo Csrf::field(); ?>

                <!-- Registered Email Input -->
                <div class="mb-3 text-start">
                    <label for="email" class="form-label">Registered Email Address</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-envelope text-secondary"></i>
                        </span>
                        <input type="email" class="form-control border-start-0 ps-2" id="email" name="email" value="<?php echo htmlspecialchars($old_email ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="yourname@university.edu.pk" required autofocus style="border-radius: 0 7px 7px 0; height: 40px;">
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem; box-shadow: 0 2px 4px rgba(2, 132, 199, 0.15);">
                        <i class="bi bi-send"></i>
                        <span>Send 6-Digit OTP</span>
                    </button>
                </div>
            </form>

            <!-- Card Footer Navigation -->
            <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-3" style="font-size: 0.82rem;">
                <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-secondary d-inline-flex align-items-center gap-1">
                    <i class="bi bi-arrow-left"></i>
                    <span>All Options</span>
                </a>
                <?php if ($isLoggedIn): ?>
                    <a href="<?php echo htmlspecialchars($portalFallbackUrl, ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none fw-medium" style="color: #0284c7;">
                        Back to Portal
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none fw-medium" style="color: #0284c7;">
                        Sign In
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
.gt-login-input-group .input-group-text,
.gt-login-input-group .form-control {
    border-color: #cbd5e1;
}
.gt-login-input-group:focus-within .input-group-text,
.gt-login-input-group:focus-within .form-control {
    border-color: #0284c7 !important;
}
</style>
