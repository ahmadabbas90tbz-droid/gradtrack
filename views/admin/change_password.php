<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url', 'https://gradtrack.alc.onl'), '/');
?>

<div class="row justify-content-center py-4">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card shadow-sm border-0 rounded-3">
            <div class="card-header bg-white border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-primary bg-opacity-10 text-primary p-2 rounded-circle">
                        <i class="bi bi-shield-lock-fill fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">Administrator Password Security</h5>
                        <p class="text-muted small mb-0">Update your access credentials</p>
                    </div>
                </div>
            </div>

            <div class="card-body p-4">
                <?php if (!empty($isForced)): ?>
                    <div class="alert alert-warning border-warning d-flex align-items-start gap-2 mb-4" role="alert">
                        <i class="bi bi-exclamation-triangle-fill fs-5 mt-1 text-warning flex-shrink-0"></i>
                        <div>
                            <span class="fw-bold d-block">Action Required: First Login Password Change</span>
                            <span class="small">You are currently logged in using the default initial installation password. For production security, you must update your password before accessing the admin dashboard.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/change-password', ENT_QUOTES, 'UTF-8'); ?>" class="needs-validation">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(\App\Core\Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="mb-3">
                        <label for="current_password" class="form-label fw-semibold text-secondary small text-uppercase tracking-wider">Current Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-key"></i></span>
                            <input type="password" class="form-control" id="current_password" name="current_password" required placeholder="Enter current password">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label fw-semibold text-secondary small text-uppercase tracking-wider">New Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8" placeholder="Minimum 8 characters">
                        </div>
                        <div class="form-text small text-muted">Use at least 8 characters with a mix of letters, numbers, and symbols.</div>
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label fw-semibold text-secondary small text-uppercase tracking-wider">Confirm New Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-lock-fill"></i></span>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="8" placeholder="Re-type new password">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-2">
                        <?php if (empty($isForced)): ?>
                            <a href="<?php echo htmlspecialchars(smart_back_url($baseUrl . '/admin/dashboard'), ENT_QUOTES, 'UTF-8'); ?>" data-fallback-url="<?php echo htmlspecialchars($baseUrl . '/admin/dashboard', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-3 gt-smart-back-btn">
                                <i class="bi bi-arrow-left me-1"></i> Cancel
                            </a>
                        <?php else: ?>
                            <div></div>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm">
                            <i class="bi bi-shield-check me-1"></i> Update Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
