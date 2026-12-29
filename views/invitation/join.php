<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
$invitationType = $invitation['invitation_type'] ?? 'student';
$isSupervisorInvite = ($invitationType === 'supervisor');
?>

<div class="row justify-content-center m-0">
    <div class="col-12 col-lg-8 col-xl-7">
        <?php if (empty($invitation) || empty($invitation['is_valid'])): ?>
            <!-- Invalid / Expired / Deactivated Invitation -->
            <div class="gt-auth-card p-4 text-center shadow-sm my-2">
                <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 56px; height: 56px;">
                    <i class="bi bi-shield-x fs-2"></i>
                </div>
                <h3 class="fw-bold text-dark mb-1">Invalid or Expired Invitation</h3>
                <p class="text-secondary small mb-3">
                    <?php echo htmlspecialchars($invitation['invalid_reason'] ?? 'This class invitation link does not exist or is no longer active.', ENT_QUOTES, 'UTF-8'); ?>
                </p>
                <div class="d-flex justify-content-center gap-2">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-4 btn-sm">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Go to Login
                    </a>
                </div>
            </div>
        <?php else: ?>
            <!-- Valid Invitation -->
            <div class="gt-auth-card p-3 p-md-4 my-2 shadow-sm">
                <div class="text-center mb-3">
                    <?php
                    $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                    if ($websiteLogoUrl):
                    ?>
                        <div class="mb-2">
                            <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 48px; max-width: 240px; object-fit: contain;">
                        </div>
                    <?php endif; ?>
                    <?php if ($isSupervisorInvite): ?>
                        <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle px-3 py-1 rounded-pill mb-1">
                            <i class="bi bi-person-badge-fill me-1"></i> Co-Supervisor Invitation
                        </span>
                        <h3 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($invitation['class_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                        <p class="text-secondary small mb-0">Invited by <?php echo htmlspecialchars($invitation['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?> to join as Co-Supervisor.</p>
                    <?php else: ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill mb-1">
                            <i class="bi bi-mortarboard-fill me-1"></i> Student Class Invitation
                        </span>
                        <h3 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($invitation['class_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                        <p class="text-muted small mb-0">Join this academic FYP class on GradTrack.</p>
                    <?php endif; ?>
                </div>

                <!-- Class Details Summary Card -->
                <div class="bg-light border rounded-3 p-2 p-md-3 mb-3">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <span class="text-secondary small d-block">Class Code</span>
                            <span class="fw-bold text-dark font-monospace"><?php echo htmlspecialchars($invitation['class_code'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary small d-block">Primary Supervisor</span>
                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($invitation['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary small d-block">Department</span>
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($invitation['department_name'] . ' (' . $invitation['department_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary small d-block">Batch / Cohort</span>
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($invitation['cohort_label'] . ' [' . $invitation['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary small d-block">Academic Program & Semester</span>
                            <span class="text-dark"><?php echo htmlspecialchars($invitation['academic_program'] . ' — ' . $invitation['semester'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-secondary small d-block">Session & Section</span>
                            <span class="text-dark"><?php echo htmlspecialchars($invitation['academic_session'] . ' (' . $invitation['section'] . ')', ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    </div>
                </div>

                <?php if ($isSupervisorInvite): ?>
                    <!-- CO-SUPERVISOR INVITATION FLOW -->
                    <?php if ($currentUser && $currentUser['role'] === 'supervisor'): ?>
                        <?php if (!empty($isAlreadySupervisor)): ?>
                            <div class="alert alert-success d-flex align-items-center mb-3" role="alert">
                                <i class="bi bi-check-circle-fill fs-3 me-3 text-success"></i>
                                <div>
                                    <div class="fw-bold">Already Associated</div>
                                    <div class="small">You are already assigned as a supervisor for this academic class.</div>
                                </div>
                            </div>
                            <div class="text-center">
                                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $invitation['class_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-4">
                                    <i class="bi bi-speedometer2 me-1"></i> Go to Class Dashboard
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="border rounded-3 p-4 bg-light text-center">
                                <h5 class="fw-bold text-dark mb-2">Accept Co-Supervisor Invitation</h5>
                                <p class="text-secondary small mb-3">
                                    Welcome, <strong><?php echo htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8'); ?></strong>. 
                                    By accepting, you will be added as a Co-Supervisor to <strong><?php echo htmlspecialchars($invitation['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                                    You will be able to form FYP groups, review proposals, and assign weekly tasks alongside the primary supervisor.
                                </p>
                                <form action="<?php echo htmlspecialchars($baseUrl . '/join/' . $token, ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                    <?php echo Csrf::field(); ?>
                                    <button type="submit" class="btn btn-gt-primary px-4 py-2">
                                        <i class="bi bi-person-check-fill me-1"></i> Accept & Join as Co-Supervisor
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    <?php elseif ($currentUser && $currentUser['role'] !== 'supervisor'): ?>
                        <div class="alert alert-warning mb-0">
                            <i class="bi bi-exclamation-circle me-1"></i> You are currently signed in as an <strong><?php echo htmlspecialchars(ucfirst($currentUser['role']), ENT_QUOTES, 'UTF-8'); ?></strong>. This invitation is intended for faculty supervisors. Please switch to an approved supervisor account.
                        </div>
                    <?php else: ?>
                        <!-- Guest User for Supervisor Invite -->
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="card h-100 border-primary shadow-sm text-center p-3">
                                    <div class="card-body d-flex flex-column justify-content-between">
                                        <div>
                                            <div class="fs-1 text-primary mb-2"><i class="bi bi-box-arrow-in-right"></i></div>
                                            <h5 class="card-title fw-bold">Existing Supervisor</h5>
                                            <p class="card-text text-secondary small">Already have an approved supervisor account? Sign in to accept this co-supervisor invitation.</p>
                                        </div>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/login?role=supervisor&redirect=' . urlencode('/join/' . $token), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary mt-3 w-100">
                                            <i class="bi bi-person-badge me-1"></i> Login as Supervisor
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card h-100 border shadow-sm text-center p-3">
                                    <div class="card-body d-flex flex-column justify-content-between">
                                        <div>
                                            <div class="fs-1 text-secondary mb-2"><i class="bi bi-person-plus"></i></div>
                                            <h5 class="card-title fw-bold">New Faculty Member</h5>
                                            <p class="card-text text-secondary small">New supervisor at this university? Register your supervisor profile for Admin verification.</p>
                                        </div>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/register/supervisor?invitation_token=' . urlencode($token), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary mt-3 w-100">
                                            <i class="bi bi-pencil-square me-1"></i> Register as Supervisor
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- STUDENT INVITATION FLOW -->
                    <?php if ($currentUser && $currentUser['role'] === 'student'): ?>
                        <?php if (!empty($existingEnrollment)): ?>
                            <?php if ($existingEnrollment['status'] === 'approved'): ?>
                                <div class="alert alert-success d-flex align-items-center mb-0" role="alert">
                                    <i class="bi bi-check-circle-fill fs-3 me-3 text-success"></i>
                                    <div>
                                        <div class="fw-bold">Active Class Member</div>
                                        <div class="small">You are an approved and actively enrolled member of this class.</div>
                                    </div>
                                </div>
                            <?php elseif ($existingEnrollment['status'] === 'pending'): ?>
                                <div class="alert alert-warning d-flex align-items-center mb-0" role="alert">
                                    <i class="bi bi-clock-history fs-3 me-3 text-warning"></i>
                                    <div>
                                        <div class="fw-bold">Enrollment Request Pending</div>
                                        <div class="small">Your enrollment request for this class has been received and is currently awaiting Admin review. You will receive an in-app notification once decided.</div>
                                    </div>
                                </div>
                            <?php elseif ($existingEnrollment['status'] === 'rejected'): ?>
                                <div class="alert alert-danger mb-4" role="alert">
                                    <div class="fw-bold mb-1"><i class="bi bi-x-circle me-1"></i> Previous Enrollment Request Rejected</div>
                                    <div class="small mb-2">Reason: <?php echo htmlspecialchars($existingEnrollment['admin_note'] ?? 'Not specified', ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted">You may submit an updated request note below to re-apply.</div>
                                </div>

                                <form action="<?php echo htmlspecialchars($baseUrl . '/join/' . $token, ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                    <?php echo Csrf::field(); ?>
                                    <div class="mb-3">
                                        <label for="request_note" class="form-label">Updated Request Note</label>
                                        <textarea class="form-control" id="request_note" name="request_note" rows="2" placeholder="Explain your enrollment eligibility or details for Admin..."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100 py-2">
                                        <i class="bi bi-send-check me-1"></i> Re-Submit Enrollment Request
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <!-- Logged-in Student Has Not Yet Enrolled -->
                            <div class="border rounded-3 p-4 bg-light">
                                <h5 class="fw-bold text-dark mb-2">Submit Class Enrollment Request</h5>
                                <p class="text-secondary small mb-3">
                                    Welcome, <strong><?php echo htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8'); ?></strong>. 
                                    By clicking below, your enrollment request will be submitted for Admin review.
                                </p>
                                <form action="<?php echo htmlspecialchars($baseUrl . '/join/' . $token, ENT_QUOTES, 'UTF-8'); ?>" method="POST">
                                    <?php echo Csrf::field(); ?>
                                    <div class="mb-3">
                                        <label for="request_note" class="form-label">Optional Request Note to Admin</label>
                                        <textarea class="form-control" id="request_note" name="request_note" rows="2" placeholder="e.g., Student ID confirmation or section details..."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100 py-2">
                                        <i class="bi bi-send-check me-1"></i> Request Class Enrollment
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($currentUser && $currentUser['role'] !== 'student'): ?>
                        <div class="alert alert-info mb-0">
                            <i class="bi bi-info-circle me-1"></i> You are currently signed in as an <strong><?php echo htmlspecialchars(ucfirst($currentUser['role']), ENT_QUOTES, 'UTF-8'); ?></strong>. Class invitation links are designed for student enrollment.
                        </div>

                    <?php else: ?>
                        <!-- Guest User for Student Invite: Centered New Student Registration -->
                        <div class="row justify-content-center">
                            <div class="col-12 col-md-10 col-lg-8">
                                <div class="card border-primary shadow-sm text-center p-3 p-md-4">
                                    <div class="card-body d-flex flex-column align-items-center">
                                        <div class="fs-1 text-primary mb-2"><i class="bi bi-pencil-square"></i></div>
                                        <h4 class="card-title fw-bold text-dark mb-2">New Student</h4>
                                        <p class="card-text text-secondary small mb-4" style="max-width: 480px;">
                                            Don't have an account yet? Register your student account and automatically link to this class.
                                        </p>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/register?invitation=' . urlencode($token), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-4 py-2 fw-bold shadow-sm w-100 w-sm-auto" style="max-width: 320px;">
                                            <i class="bi bi-mortarboard me-1"></i> Register &amp; Join Class
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
