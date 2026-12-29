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
                        <i class="bi bi-shield-lock fs-4 text-primary"></i>
                    </div>
                <?php endif; ?>
                <h3 class="fw-bold text-dark mb-1" style="font-size: 1.4rem; letter-spacing: -0.02em;">Set New Password</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">Choose a strong, secure password for your GradTrack account.</p>
            </div>

            <form action="<?php echo htmlspecialchars($baseUrl . '/reset-password', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="gt-form-compact">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="mb-2 text-start">
                    <label for="password" class="form-label">New Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" placeholder="At least 8 characters" required autofocus style="height: 40px;">
                        <button class="btn btn-outline-secondary toggle-password-btn" type="button" data-target="password" title="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="mb-3 text-start">
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Repeat your new password" required style="height: 40px;">
                        <button class="btn btn-outline-secondary toggle-password-btn" type="button" data-target="confirm_password" title="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem;">
                        <i class="bi bi-check2-circle"></i>
                        <span>Update Password & Log In</span>
                    </button>
                </div>
            </form>

            <div class="text-center pt-2 border-top mt-3" style="font-size: 0.82rem;">
                <?php if ($isLoggedIn): ?>
                    <a href="<?php echo htmlspecialchars($portalFallbackUrl, ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-secondary">
                        Back to Portal
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-secondary">
                        Back to Sign In
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
