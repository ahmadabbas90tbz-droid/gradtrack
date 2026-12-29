<?php
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$user = $user ?? Auth::user() ?? [];
$student = $student ?? [];
$group = $group ?? [];
$isSolo = !empty($isSolo);
$isLeader = !empty($isLeader);

$studentName = htmlspecialchars($user['name'] ?? 'Student', ENT_QUOTES, 'UTF-8');
$userInitial = strtoupper(substr($user['name'] ?? 'S', 0, 1));
$emailStr = htmlspecialchars($user['email'] ?? 'student@example.edu', ENT_QUOTES, 'UTF-8');
$rollNoStr = htmlspecialchars($student['roll_no'] ?? ($user['username'] ?? 'N/A'), ENT_QUOTES, 'UTF-8');
$termStr = htmlspecialchars($student['cohort_label'] ?? ($student['department_name'] ?? ($group['class_name'] ?? 'Active Term')), ENT_QUOTES, 'UTF-8');
$roleLabel = $isSolo ? 'Solo Member' : ($isLeader ? 'Group Leader' : 'Group Member');
?>

<div class="gt-mobile-page-container pb-4">
    <!-- Header -->
    <div class="mb-3">
        <h1 class="h4 fw-bold text-dark mb-1">Profile</h1>
        <p class="text-secondary small mb-0">Manage your account, preferences, and session.</p>
    </div>

    <!-- 1. Student Identity Card (Screen 9 Reference) -->
    <div class="gt-mobile-card p-4 mb-3 text-center bg-white">
        <div class="gt-profile-avatar-circle mx-auto mb-2">
            <?php echo $userInitial; ?>
        </div>
        <h2 class="h5 fw-bold text-dark mb-1"><?php echo $studentName; ?></h2>
        <div class="mb-2">
            <span class="badge bg-primary text-white px-2 py-1 small fw-semibold">Student</span>
        </div>
        <div class="small text-secondary fw-semibold">
            <?php echo $termStr; ?> &bull; <?php echo $roleLabel; ?>
        </div>
    </div>

    <!-- 2. Account Information Card -->
    <div class="gt-mobile-card p-3 mb-3 bg-white">
        <div class="fw-bold text-dark mb-3 fs-6">Account Information</div>

        <div class="d-flex flex-column gap-3">
            <div class="d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-secondary">
                        <i class="bi bi-envelope"></i>
                    </div>
                    <span class="gt-info-label mb-0">Email</span>
                </div>
                <div class="gt-info-val fw-semibold text-dark text-truncate" style="max-width: 190px;">
                    <?php echo $emailStr; ?>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-secondary">
                        <i class="bi bi-card-text"></i>
                    </div>
                    <span class="gt-info-label mb-0">Student ID</span>
                </div>
                <div class="gt-info-val font-monospace fw-semibold text-dark">
                    <?php echo $rollNoStr; ?>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-secondary">
                        <i class="bi bi-journal-bookmark"></i>
                    </div>
                    <span class="gt-info-label mb-0">Academic Term</span>
                </div>
                <div class="gt-info-val fw-semibold text-dark">
                    <?php echo $termStr; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Settings Section Card (Screen 9 Reference) -->
    <div class="gt-mobile-card p-0 mb-3 bg-white overflow-hidden">
        <div class="list-group list-group-flush">
            <a href="<?php echo htmlspecialchars($baseUrl . '/change-password', ENT_QUOTES, 'UTF-8'); ?>" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between p-3 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-primary">
                        <i class="bi bi-shield-lock"></i>
                    </div>
                    <span class="fw-semibold text-dark">Change Password</span>
                </div>
                <i class="bi bi-chevron-right text-secondary small"></i>
            </a>

            <a href="<?php echo htmlspecialchars($baseUrl . '/forgot-password', ENT_QUOTES, 'UTF-8'); ?>" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between p-3 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-primary">
                        <i class="bi bi-key"></i>
                    </div>
                    <span class="fw-semibold text-dark">Forgot Password</span>
                </div>
                <i class="bi bi-chevron-right text-secondary small"></i>
            </a>

            <a href="<?php echo htmlspecialchars($baseUrl . '/notifications', ENT_QUOTES, 'UTF-8'); ?>" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between p-3 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-primary">
                        <i class="bi bi-bell"></i>
                    </div>
                    <span class="fw-semibold text-dark">Notifications</span>
                </div>
                <i class="bi bi-chevron-right text-secondary small"></i>
            </a>

            <button type="button" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between p-3 border-0 bg-transparent" data-bs-toggle="modal" data-bs-target="#helpSupportModal">
                <div class="d-flex align-items-center gap-3">
                    <div class="gt-info-icon-sm text-primary">
                        <i class="bi bi-question-circle"></i>
                    </div>
                    <span class="fw-semibold text-dark">Help &amp; Support</span>
                </div>
                <i class="bi bi-chevron-right text-secondary small"></i>
            </button>
        </div>
    </div>

    <!-- 4. Sign Out Button (Red Outline, Red Text & Icon matching Screen 9 Reference) -->
    <div class="mb-4">
        <form action="<?php echo htmlspecialchars($baseUrl . '/logout', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="m-0 p-0">
            <?php echo Csrf::field(); ?>
            <button type="submit" class="btn btn-outline-danger w-100 py-2 fw-semibold d-flex align-items-center justify-content-center gap-2 rounded-3 shadow-sm bg-white" style="border-color: #fca5a5;">
                <i class="bi bi-box-arrow-right"></i>
                <span>Sign Out</span>
            </button>
        </form>
    </div>
</div>

<!-- Help & Support Modal -->
<div class="modal fade" id="helpSupportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h6 class="modal-title fw-bold text-dark">
                    <i class="bi bi-info-circle me-1 text-primary"></i> Help &amp; Academic Support
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 small text-secondary">
                <p>For inquiries regarding Final Year Project guidelines, submissions, or timeline changes, contact your designated Faculty Supervisor or the FYP Academic Committee.</p>
                <div class="p-2 bg-light rounded border mb-2">
                    <div class="fw-bold text-dark">FYP Administration Desk</div>
                    <?php
                    $supportEmail = '';
                    try {
                        $supportEmail = trim((string)\App\Services\SettingsService::get('university_contact_email', ''));
                    } catch (\Throwable $e) {}
                    ?>
                    <div>
                        Email:
                        <?php if ($supportEmail !== ''): ?>
                            <a href="mailto:<?php echo htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8'); ?>" class="text-primary text-decoration-none fw-medium"><?php echo htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php else: ?>
                            <span class="text-muted">Not configured</span>
                        <?php endif; ?>
                    </div>
                    <div>Hours: Monday &ndash; Friday (9:00 AM &ndash; 4:00 PM PKT)</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm gt-icon-util-btn" data-bs-dismiss="modal" title="Close" aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
</div>

