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
    <div class="col-12" style="max-width: 420px;">
        <div class="gt-auth-card p-4 p-sm-4">
            <!-- Header Branding -->
            <div class="text-center mb-3">
                <?php
                $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                if ($websiteLogoUrl):
                ?>
                    <div class="mb-2 d-inline-block">
                        <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 48px; max-width: 240px; width: auto; height: auto; object-fit: contain;">
                    </div>
                    <h2 class="visually-hidden">GradTrack</h2>
                    <p class="text-secondary small mb-0" style="font-size: 0.85rem;">Final Year Project Management System</p>
                <?php else: ?>
                    <div class="mb-2 d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white" style="width: 40px; height: 40px; background: linear-gradient(135deg, #0284c7, #0369a1) !important;">
                        <span class="fw-bold fs-5">G</span>
                    </div>
                    <h3 class="fw-bold mb-0 text-dark" style="font-size: 1.45rem; letter-spacing: -0.02em;">GradTrack</h3>
                    <p class="text-secondary small mb-0" style="font-size: 0.82rem;">FYP Administration & Management</p>
                <?php endif; ?>
            </div>

            <!-- Unified Login Form (Auto-checks Admin, Supervisor, or Student) -->
            <form action="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="loginForm" class="gt-form-compact">
                <?php echo Csrf::field(); ?>

                <!-- Email Address or Username -->
                <div class="mb-2 text-start">
                    <label for="login" class="form-label">Email Address or Username</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-person text-secondary"></i>
                        </span>
                        <input type="text" class="form-control border-start-0 ps-2" id="login" name="login" value="<?php echo htmlspecialchars($old_login ?? $old_email ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter email or username" required autofocus style="border-radius: 0 7px 7px 0; height: 40px;">
                    </div>
                </div>

                <!-- Password -->
                <div class="mb-2 text-start">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group gt-login-input-group">
                        <span class="input-group-text bg-white border-end-0 pe-1">
                            <i class="bi bi-lock text-secondary"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 border-end-0 px-2" id="password" name="password" placeholder="Enter password" required style="height: 40px;">
                        <button class="btn btn-white bg-white border-start-0 text-muted toggle-password-btn" type="button" data-target="password" style="border-radius: 0 7px 7px 0; padding-right: 12px;" title="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Remember Me & Forgot Password -->
                <div class="d-flex justify-content-between align-items-center mb-3 pt-1">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" style="cursor: pointer;">
                        <label class="form-check-label ms-1 small text-secondary" for="remember" style="cursor: pointer; font-size: 0.82rem;">
                            Remember me
                        </label>
                    </div>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password', ENT_QUOTES, 'UTF-8'); ?>" class="small text-decoration-none fw-medium" style="color: #0284c7; font-size: 0.82rem;">
                        Forgot Password?
                    </a>
                </div>

                <!-- Primary Action: Sign In -->
                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem; box-shadow: 0 2px 4px rgba(2, 132, 199, 0.15);">
                        <i class="bi bi-box-arrow-in-right"></i>
                        <span>Sign In</span>
                    </button>
                </div>
            </form>

            <!-- Card Footer -->
            <div class="text-center pt-2 border-top mt-3">
                <p class="mb-0 text-muted" style="font-size: 0.78rem;">
                    &copy; GradTrack &middot; University FYP Management Portal
                </p>
            </div>
        </div>
    </div>
</div>

<style>
.gt-login-input-group .input-group-text,
.gt-login-input-group .form-control,
.gt-login-input-group .btn {
    border-color: #cbd5e1;
    transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
}
.gt-login-input-group:focus-within .input-group-text,
.gt-login-input-group:focus-within .form-control,
.gt-login-input-group:focus-within .btn {
    border-color: #0284c7 !important;
}
.gt-login-input-group .form-control:focus {
    box-shadow: none;
}
</style>
