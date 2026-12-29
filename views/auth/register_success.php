<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="gt-card p-4 p-md-5 text-center my-4">
            <div class="mb-4">
                <div class="d-inline-flex align-items-center justify-content-center bg-info-subtle text-info rounded-circle" style="width: 72px; height: 72px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v.217l7 4.2 7-4.2V4a1 1 0 0 0-1-1zm13 2.383-4.708 2.825L15 11.105zm-.034 6.876-5.64-3.471L8 9.583l-1.326-.795-5.64 3.47A1 1 0 0 0 2 13h12a1 1 0 0 0 .966-.741M1 11.105l4.708-2.897L1 5.383z"/>
                    </svg>
                </div>
            </div>

            <h3 class="fw-bold text-dark mb-2">Check Your Email</h3>
            <p class="text-secondary leading-relaxed mb-4">
                We have queued a verification link to your registered email address:
                <br>
                <strong class="text-dark"><?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>

            <div class="alert alert-light border text-start small mb-4">
                <h6 class="fw-bold mb-1">What happens next?</h6>
                <ol class="mb-0 ps-3">
                    <li>Click the single-use verification link sent to your inbox.</li>
                    <li>Your account status will transition to <strong>Pending Admin Approval</strong>.</li>
                    <?php if (($role ?? 'student') === 'supervisor'): ?>
                        <li>The University FYP Admin verifies your faculty Staff ID and department against authorized records.</li>
                        <li>Once approved, you will gain access to the Supervisor Dashboard.</li>
                    <?php else: ?>
                        <li>The FYP Coordinator verifies your student ID against university enrollment records.</li>
                        <li>Once activated, you can sign in and participate in project groups.</li>
                    <?php endif; ?>
                </ol>
            </div>

            <div class="d-flex flex-column flex-sm-row justify-content-center gap-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/resend-verification?email=' . urlencode($email), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Resend Verification Link
                </a>
                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-gt-primary">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Go to Sign In
                </a>
            </div>
        </div>
    </div>
</div>
