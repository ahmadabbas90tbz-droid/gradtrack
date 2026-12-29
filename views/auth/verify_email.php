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
            <?php if ($success): ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-success-subtle text-success rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0zm-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Email Address Verified!</h3>
                <p class="text-secondary leading-relaxed mb-4">
                    <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <div class="alert alert-info border text-start small mb-4">
                    <strong>Next Step:</strong> Your institutional credentials (student roll number or faculty staff ID) and department are now undergoing review by the University FYP Admin. Once verified against official university records, your account will be activated and you will have full access.
                </div>

                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-gt-primary px-4">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Proceed to Sign In
                </a>

            <?php else: ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-danger-subtle text-danger rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767L8.982 1.566zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5zm.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Verification Failed</h3>
                <p class="text-secondary leading-relaxed mb-4">
                    <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <div class="d-flex justify-content-center gap-2">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/resend-verification', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary">
                        <i class="bi bi-envelope me-1" aria-hidden="true"></i>Request New Link
                    </a>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Login
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
