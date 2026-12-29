<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
?>

<div class="row justify-content-center py-4">
    <div class="col-md-8 col-lg-6">
        <div class="gt-card p-4 p-md-5 text-center my-3">
            <?php if ($status === 'pending_email_verification'): ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-warning-subtle text-warning rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v.217l7 4.2 7-4.2V4a1 1 0 0 0-1-1zm13 2.383-4.708 2.825L15 11.105zm-.034 6.876-5.64-3.471L8 9.583l-1.326-.795-5.64 3.47A1 1 0 0 0 2 13h12a1 1 0 0 0 .966-.741M1 11.105l4.708-2.897L1 5.383z"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Email Verification Required</h3>
                <p class="text-secondary leading-relaxed mb-4">
                    Your account cannot be accessed until you verify your registered email address. Please check your inbox for the verification link.
                </p>

                <div class="d-flex justify-content-center gap-2">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/resend-verification?email=' . urlencode($email), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-gt-primary">
                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Resend Verification Link
                    </a>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Login
                    </a>
                </div>

            <?php elseif ($status === 'pending_admin_approval'): ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-info-subtle text-info rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71z"/>
                            <path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Awaiting Admin Approval</h3>
                <p class="text-secondary leading-relaxed mb-4">
                    Hello <?php echo htmlspecialchars($name ?: 'Student', ENT_QUOTES, 'UTF-8'); ?>! Your email has been verified. Your registration is currently in the Admin verification queue.
                </p>

                <div class="alert alert-light border text-start small mb-4">
                    <p class="mb-1"><strong>Enrollment Check:</strong> The FYP Coordinator is verifying your university roll number and department enrollment before activating your account.</p>
                    <p class="mb-0 text-muted">You will be able to log in as soon as the Admin approves your account.</p>
                </div>

                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary px-4">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Check Again Later / Back to Sign In
                </a>

            <?php elseif ($status === 'rejected'): ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-danger-subtle text-danger rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/>
                            <path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Registration Not Approved</h3>
                <p class="text-secondary leading-relaxed mb-3">
                    Your student registration request was reviewed and rejected by the FYP Coordinator.
                </p>

                <?php if (!empty($reason)): ?>
                    <div class="alert alert-danger text-start small mb-4">
                        <strong class="d-block mb-1">Coordinator Written Reason:</strong>
                        <div class="bg-white p-2 rounded border border-danger-subtle">
                            <?php echo nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <p class="small text-muted mb-4">
                    If you believe this decision was made in error, please visit your academic department's FYP committee in person.
                </p>

                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary px-4">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Return to Sign In
                </a>

            <?php elseif ($status === 'suspended'): ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-secondary-subtle text-secondary rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M5.5 5.5A.5.5 0 0 1 6 6v4a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m5 0a.5.5 0 0 1 .5.5v4a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5"/>
                            <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Account Suspended</h3>
                <p class="text-secondary leading-relaxed mb-4">
                    Your account has been temporarily suspended by the FYP Coordinator. You cannot access FYP group or project activities at this time.
                </p>

                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary px-4">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Return to Sign In
                </a>

            <?php elseif ($status === 'offboarded'): ?>
                <div class="mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-dark-subtle text-dark rounded-circle" style="width: 72px; height: 72px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6m2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 8c0 1-1 1-1 1H3s-1 0-1-1 1-4 6-4 6 3 6 4m-1-.004c-.001-.246-.154-.986-.832-1.664C11.516 10.68 10.289 10 8 10s-3.516.68-4.168 1.332c-.678.678-.83 1.418-.832 1.664z"/>
                        </svg>
                    </div>
                </div>

                <h3 class="fw-bold text-dark mb-2">Account Offboarded</h3>
                <p class="text-secondary leading-relaxed mb-4">
                    This faculty account has concluded its appointment at the university and is officially offboarded. All historical academic records, evaluations, and project archives remain preserved under institutional policy.
                </p>

                <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary px-4">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Return to Sign In
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
