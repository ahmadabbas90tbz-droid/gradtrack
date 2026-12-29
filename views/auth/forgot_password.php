<?php
use App\Core\Auth;
use App\Core\Config;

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
    <div class="col-12" style="max-width: 660px;">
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
                        <i class="bi bi-shield-lock fs-4 text-primary"></i>
                    </div>
                <?php endif; ?>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Account Password Recovery</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.84rem;">
                    Select your preferred password recovery method below to regain access.
                </p>
            </div>

            <!-- Two Recovery Options Side-by-Side on Desktop -->
            <div class="row g-3 mb-3">
                <!-- Option 1: Email OTP Reset -->
                <div class="col-md-6">
                    <div class="h-100 p-3 rounded-3 border bg-light d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="badge bg-primary text-white px-2 py-1" style="font-size: 0.72rem;">Instant OTP</span>
                                <i class="bi bi-envelope-check text-primary fs-5"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1" style="font-size: 0.95rem;">Reset via Email OTP</h6>
                            <p class="text-secondary small mb-3" style="font-size: 0.8rem; line-height: 1.4;">
                                Receive a secure 6-digit one-time passcode at your registered email to immediately set a new password.
                            </p>
                        </div>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password/otp', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-primary w-100 fw-semibold d-inline-flex align-items-center justify-content-center gap-1" style="background-color: #0284c7; border-color: #0284c7; border-radius: 6px;">
                            <span>Continue with OTP</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </div>

                <!-- Option 2: Request Admin Assistance -->
                <div class="col-md-6">
                    <div class="h-100 p-3 rounded-3 border bg-light d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="badge bg-secondary text-white px-2 py-1" style="font-size: 0.72rem;">Assisted</span>
                                <i class="bi bi-headset text-secondary fs-5"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1" style="font-size: 0.95rem;">Request Admin Help</h6>
                            <p class="text-secondary small mb-3" style="font-size: 0.8rem; line-height: 1.4;">
                                Submit a request directly to university FYP administrators if you cannot access your inbox or receive OTPs.
                            </p>
                        </div>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password/admin-assistance', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-secondary w-100 fw-semibold d-inline-flex align-items-center justify-content-center gap-1" style="border-radius: 6px;">
                            <span>Request Admin Help</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Back to Login / Portal Navigation -->
            <div class="text-center pt-2 border-top">
                <?php if ($isLoggedIn): ?>
                    <a href="<?php echo htmlspecialchars(smart_back_url($portalFallbackUrl), ENT_QUOTES, 'UTF-8'); ?>" data-fallback-url="<?php echo htmlspecialchars($portalFallbackUrl, ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none small text-secondary d-inline-flex align-items-center gap-1 gt-smart-back-btn" style="font-size: 0.82rem;">
                        <i class="bi bi-arrow-left"></i>
                        <span>Back to Portal</span>
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none small text-secondary d-inline-flex align-items-center gap-1" style="font-size: 0.82rem;">
                        <i class="bi bi-arrow-left"></i>
                        <span>Return to Sign In</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
