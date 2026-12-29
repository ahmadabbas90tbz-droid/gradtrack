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
        <div class="gt-auth-card p-4">
            <!-- Header Branding -->
            <div class="text-center mb-3">
                <div class="mb-2 d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 44px; height: 44px;">
                    <i class="bi bi-envelope-paper fs-4 text-primary"></i>
                </div>
                <h3 class="fw-bold mb-1 text-dark" style="font-size: 1.4rem; letter-spacing: -0.02em;">Resend Verification</h3>
                <p class="text-secondary small mb-0" style="font-size: 0.82rem;">
                    Enter your email to receive a fresh verification link.
                </p>
            </div>

            <form action="<?php echo htmlspecialchars($baseUrl . '/resend-verification', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="gt-form-compact">
                <?php echo Csrf::field(); ?>

                <div class="mb-3 text-start">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($email ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="example@gmail.com" required autofocus style="height: 40px;">
                </div>

                <div class="d-grid mb-2">
                    <button type="submit" class="btn btn-primary text-white fw-semibold d-flex align-items-center justify-content-center gap-2" style="background-color: #0284c7; border-color: #0284c7; height: 42px; border-radius: 7px; font-size: 0.92rem;">
                        <i class="bi bi-send"></i>
                        <span>Send Verification Link</span>
                    </button>
                </div>
            </form>

            <div class="text-center pt-2 border-top mt-3" style="font-size: 0.82rem;">
                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none text-secondary">
                    Back to Sign In
                </a>
            </div>
        </div>
    </div>
</div>
