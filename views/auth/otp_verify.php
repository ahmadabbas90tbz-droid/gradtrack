<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
$displayEmail = $email ?? $_SESSION['otp_reset_email'] ?? '';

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
                        <i class="bi bi-key fs-4 text-primary"></i>
                    </div>
                <?php endif; ?>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Verify OTP Code</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">
                    Enter the 6-digit code sent to your email.
                </p>
            </div>

            <!-- Email Display Badge -->
            <div class="py-2 px-3 mb-3 rounded-3 text-center bg-light border">
                <span class="text-muted small d-block" style="font-size: 0.75rem;">Code dispatched to</span>
                <span class="fw-semibold text-dark font-monospace" style="font-size: 0.88rem; word-break: break-all;">
                    <?php echo htmlspecialchars($displayEmail, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>

            <!-- OTP Verification Form -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/forgot-password/otp/verify', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="otpVerifyForm" class="gt-form-compact">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="email" value="<?php echo htmlspecialchars($displayEmail, ENT_QUOTES, 'UTF-8'); ?>">

                <!-- 6-digit OTP Input -->
                <div class="mb-3 text-center">
                    <label for="otp" class="form-label mb-1">Enter 6-Digit Passcode</label>
                    <input type="text" 
                           class="form-control text-center font-monospace fw-bold" 
                           id="otp" 
                           name="otp" 
                           maxlength="6" 
                           pattern="[0-9]{6}" 
                           inputmode="numeric" 
                           autocomplete="one-time-code"
                           placeholder="&bull;&bull;&bull;&bull;&bull;&bull;" 
                           required 
                           autofocus 
                           style="height: 48px; font-size: 1.5rem; letter-spacing: 0.35rem; border-color: #cbd5e1; border-radius: 8px;">
                    <div class="form-text text-muted mt-1" style="font-size: 0.76rem;">
                        <i class="bi bi-clock me-1"></i> Valid for 10 minutes (Max 5 attempts)
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem; box-shadow: 0 2px 4px rgba(2, 132, 199, 0.15);">
                        <i class="bi bi-check-circle"></i>
                        <span>Verify & Continue</span>
                    </button>
                </div>
            </form>

            <!-- Resend OTP Action -->
            <div class="text-center pt-1 mb-2" style="font-size: 0.82rem;">
                <form action="<?php echo htmlspecialchars($baseUrl . '/forgot-password/otp/resend', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="resendForm" class="d-inline">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="email" value="<?php echo htmlspecialchars($displayEmail, ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="text-secondary">Didn't receive email? </span>
                    <button type="submit" id="resendBtn" class="btn btn-link p-0 fw-medium text-decoration-none" style="color: #0284c7; font-size: 0.82rem;"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Resend Code</button>
                    <span id="cooldownTimer" class="text-muted d-none ms-1">(wait <span id="cooldownSeconds">60</span>s)</span>
                </form>
            </div>

            <!-- Card Footer Navigation -->
            <div class="d-flex justify-content-between align-items-center pt-2 border-top" style="font-size: 0.82rem;">
                <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password/otp', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-secondary d-inline-flex align-items-center gap-1">
                    <i class="bi bi-arrow-left"></i>
                    <span>Change Email</span>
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
