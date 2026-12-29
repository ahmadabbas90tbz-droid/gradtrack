<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-4">
    <?php echo smart_back_button($baseUrl . '/admin/students', ['class' => 'mb-3']); ?>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
                <?php
                $statusClass = match ($student['status']) {
                    'pending_email_verification' => 'badge-status-pending-verification',
                    'pending_admin_approval' => 'badge-status-pending-approval',
                    'active' => 'badge-status-active',
                    'rejected' => 'badge-status-rejected',
                    'suspended' => 'badge-status-suspended',
                    default => 'bg-secondary text-white'
                };
                ?>
                <span class="badge <?php echo $statusClass; ?> px-2 py-1">
                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $student['status'])), ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
            <p class="text-secondary small mb-0 mt-1">Roll Number: <strong class="text-dark"><?php echo htmlspecialchars($student['roll_no'], ENT_QUOTES, 'UTF-8'); ?></strong> · Registered on <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($student['created_at'])), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>

        <!-- Action Controls -->
        <div class="d-flex gap-2">
            <?php if (in_array($student['status'], ['pending_admin_approval', 'pending_email_verification', 'rejected'], true)): ?>
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $student['id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Confirm verification and manually approve this student account?">
                    <?php echo Csrf::field(); ?>
                    <button type="submit" class="btn btn-success px-3">
                        <i class="bi bi-check-lg me-1"></i> Approve Student
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($student['status'] === 'active'): ?>
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $student['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to suspend this student account? Their session access will be revoked immediately.">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="target_status" value="suspended">
                    <input type="hidden" name="reason" value="Administrative Suspension">
                    <button type="submit" class="btn btn-outline-warning">
                        <i class="bi bi-pause-circle me-1"></i> Suspend Account
                    </button>
                </form>
            <?php elseif ($student['status'] === 'suspended'): ?>
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/students/' . $student['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Reactivate this student account?">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="target_status" value="active">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-play-circle me-1"></i> Reactivate Account
                    </button>
                </form>
                <button type="button" class="btn btn-danger" onclick="openAccountDeletionModal(<?php echo (int)$student['id']; ?>, 'student', '<?php echo htmlspecialchars(addslashes($student['name']), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars(addslashes($student['email']), ENT_QUOTES, 'UTF-8'); ?>')">
                    <i class="bi bi-trash3-fill me-1"></i> Delete Permanently
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($student['status'] === 'suspended' || !empty($student['active_suspension'])): ?>
    <div class="alert alert-danger border-danger shadow-sm mb-4">
        <div class="d-flex align-items-start gap-3">
            <i class="bi bi-exclamation-octagon-fill fs-2 text-danger"></i>
            <div>
                <h5 class="alert-heading fw-bold mb-1">Student Account Suspended</h5>
                <p class="mb-2">This student account is currently suspended and blocked from signing in.</p>
                <?php if (!empty($student['active_suspension'])): ?>
                    <div class="bg-white border border-danger-subtle rounded p-2 text-dark small mb-1">
                        <strong>Suspension Reason:</strong><br>
                        <?php echo nl2br(htmlspecialchars($student['active_suspension']['suspension_reason'], ENT_QUOTES, 'UTF-8')); ?>
                        <div class="text-secondary mt-1 small">
                            Recorded by <strong><?php echo htmlspecialchars($student['active_suspension']['suspended_by_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?></strong> on <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($student['active_suspension']['suspended_at'])), ENT_QUOTES, 'UTF-8'); ?> UTC
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Academic Profile Card -->
    <div class="col-lg-6">
        <div class="gt-card h-100">
            <div class="gt-card-header">
                University Enrollment Identity
            </div>
            <div class="p-4">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-secondary" style="width: 40%;">Official Roll Number:</td>
                        <td><strong class="text-dark"><?php echo htmlspecialchars($student['roll_no'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Full Name:</td>
                        <td><?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Registered Email:</td>
                        <td>
                            <?php echo htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php if ($student['email_verified_at']): ?>
                                <span class="badge bg-success-subtle text-success ms-1 small">Verified</span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning ms-1 small">Unverified</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Academic Department:</td>
                        <td><?php echo htmlspecialchars($student['department_name'] . ' (' . $student['department_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-secondary">Batch / Cohort:</td>
                        <td><?php echo htmlspecialchars($student['cohort_label'] . ' [' . $student['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                    <?php if ($student['verified_by']): ?>
                        <tr>
                            <td class="text-secondary">Verified By:</td>
                            <td><?php echo htmlspecialchars($student['verifier_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars(date('M d, Y', strtotime($student['verified_at'])), ENT_QUOTES, 'UTF-8'); ?>)</td>
                        </tr>
                    <?php endif; ?>
                </table>

                <?php if (!empty($student['verification_note'])): ?>
                    <div class="alert alert-danger mt-3 mb-0 small">
                        <strong>Rejection Feedback:</strong><br>
                        <?php echo nl2br(htmlspecialchars($student['verification_note'], ENT_QUOTES, 'UTF-8')); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Technical Skills Card -->
    <div class="col-lg-6">
        <div class="gt-card h-100">
            <div class="gt-card-header d-flex justify-content-between align-items-center">
                <span>Recorded Technical Skills</span>
                <span class="badge bg-light text-secondary border"><?php echo count($student['skills']); ?> Skills</span>
            </div>
            <div class="p-4">
                <?php if (empty($student['skills'])): ?>
                    <p class="text-muted small">No technical skills recorded.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Skill / Language</th>
                                    <th>Category</th>
                                    <th>Proficiency</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($student['skills'] as $skill): ?>
                                    <tr>
                                        <td class="fw-semibold text-dark"><?php echo htmlspecialchars($skill['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($skill['category'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td>
                                            <?php
                                            $profClass = match ($skill['proficiency']) {
                                                'advanced' => 'bg-success text-white',
                                                'intermediate' => 'bg-primary text-white',
                                                'beginner' => 'bg-secondary text-white',
                                                default => 'bg-light text-dark'
                                            };
                                            ?>
                                            <span class="badge <?php echo $profClass; ?> px-2 py-1">
                                                <?php echo htmlspecialchars(ucfirst($skill['proficiency']), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Suspension History Card -->
    <?php if (!empty($student['suspension_history'])): ?>
        <div class="col-12">
            <div class="gt-card shadow-sm">
                <div class="gt-card-header fw-bold">
                    <i class="bi bi-clock-history me-1 text-danger"></i> Suspension &amp; Reactivation History
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Type</th>
                                <th>Suspension Reason</th>
                                <th>Suspended By</th>
                                <th>Suspended At</th>
                                <th>Current Status</th>
                                <th>Reactivated By / Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($student['suspension_history'] as $sh): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace">
                                            <?php echo htmlspecialchars($sh['suspension_type']); ?>
                                        </span>
                                    </td>
                                    <td class="small">
                                        <?php echo htmlspecialchars($sh['suspension_reason']); ?>
                                    </td>
                                    <td class="small text-secondary">
                                        <?php echo htmlspecialchars($sh['actor_name'] ?? 'System'); ?>
                                    </td>
                                    <td class="small text-muted font-monospace">
                                        <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($sh['suspended_at']))); ?>
                                    </td>
                                    <td>
                                        <?php if ($sh['status'] === 'active'): ?>
                                            <span class="badge bg-danger">Active Suspension</span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Revoked / Lifted</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-secondary">
                                        <?php if (!empty($sh['reactivated_at'])): ?>
                                            <?php echo htmlspecialchars($sh['reactivator_name'] ?? 'Admin'); ?> on <?php echo htmlspecialchars(date('M d, Y', strtotime($sh['reactivated_at']))); ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once GRADTRACK_ROOT . '/views/admin/partials/account_deletion_modal.php'; ?>
