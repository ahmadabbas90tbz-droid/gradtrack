<?php
use App\Core\Config;
use App\Core\Csrf;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">University System Settings</h2>
        <p class="text-secondary small mb-0">Configure institutional metadata, academic calendar defaults, and inspect operational automated cycle rules</p>
    </div>
    <div class="d-flex gap-2">
        <?php echo smart_back_button($baseUrl . '/admin/dashboard'); ?>
    </div>
</div>

<div class="row g-4">
    <!-- General Institutional Settings Form -->
    <div class="col-lg-7">
        <div class="gt-card border shadow-sm bg-white p-4">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-4">
                <div>
                    <h5 class="fw-bold text-dark mb-1">General Institutional Settings</h5>
                    <p class="text-secondary small mb-0">Official identity and contact information for GradTrack FYP Administration</p>
                </div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">Single University</span>
            </div>

            <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings', ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Csrf::field(); ?>

                <div class="mb-3">
                    <label class="form-label fw-bold small text-dark">University Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="university_name" class="form-control" value="<?php echo htmlspecialchars(old('university_name', $settings['university_name'] ?? 'National University of Technology & Sciences'), ENT_QUOTES, 'UTF-8'); ?>" required>
                    <div class="form-text small">Used on all official academic reports, headers, and export documents.</div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">University Short Name / Acronym <span class="text-danger">*</span></label>
                        <input type="text" name="university_short_name" class="form-control" value="<?php echo htmlspecialchars(old('university_short_name', $settings['university_short_name'] ?? 'NUTS'), ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Default Academic Year <span class="text-danger">*</span></label>
                        <input type="text" name="academic_year_display" class="form-control" value="<?php echo htmlspecialchars(old('academic_year_display', $settings['academic_year_display'] ?? '2025-2026'), ENT_QUOTES, 'UTF-8'); ?>" required placeholder="e.g. 2025-2026">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Official Contact Email <span class="text-danger">*</span></label>
                        <input type="email" name="university_contact_email" class="form-control" value="<?php echo htmlspecialchars(old('university_contact_email', $settings['university_contact_email'] ?? 'fyp-office@university.edu.pk'), ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Official Contact Phone</label>
                        <input type="text" name="university_contact_phone" class="form-control" value="<?php echo htmlspecialchars(old('university_contact_phone', $settings['university_contact_phone'] ?? '+92 51 9260000'), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Default Academic Session</label>
                        <input type="text" name="default_academic_session" class="form-control" value="<?php echo htmlspecialchars(old('default_academic_session', $settings['default_academic_session'] ?? 'Fall 2025'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. Fall 2025">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Institutional Logo Path</label>
                        <input type="text" name="university_logo" class="form-control" value="<?php echo htmlspecialchars(old('university_logo', $settings['university_logo'] ?? '/assets/img/logo.png'), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="form-text small text-muted">To customize the official logo image in the header navbar and authentication screens, upload your logo in the <a href="#website-branding" class="text-primary fw-semibold">Website Branding section below</a>.</div>
                    </div>
                </div>

                <div class="row g-3 mb-4 pt-3 border-top">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Min FYP Group Size</label>
                        <input type="number" name="group_size_min" class="form-control" value="<?php echo (int)old('group_size_min', $settings['group_size_min'] ?? 2); ?>" min="1" max="10">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Max FYP Group Size</label>
                        <input type="number" name="group_size_max" class="form-control" value="<?php echo (int)old('group_size_max', $settings['group_size_max'] ?? 4); ?>" min="1" max="10">
                    </div>
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                        <i class="bi bi-save me-1"></i> Save System Settings
                    </button>
                </div>
            </form>
        </div>

        <!-- Outgoing Mail & SMTP Configuration Card -->
        <div class="gt-card border shadow-sm bg-white p-4 mt-4" id="mail-settings">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-4">
                <div>
                    <h5 class="fw-bold text-dark mb-1">
                        <i class="bi bi-envelope-at-fill text-primary me-2"></i>Outgoing Mail &amp; SMTP Configuration
                    </h5>
                    <p class="text-secondary small mb-0">
                        Emails are automatically sent from this account. Updates are synchronized directly into your server's <code>.env</code> file.
                    </p>
                </div>
                <?php 
                $hasSmtpConfigured = !empty($settings['mail_username']) && !empty($settings['mail_password']);
                ?>
                <span class="badge <?php echo $hasSmtpConfigured ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning border border-warning-subtle'; ?> px-3 py-2">
                    <i class="bi <?php echo $hasSmtpConfigured ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'; ?> me-1"></i>
                    <?php echo $hasSmtpConfigured ? 'SMTP Configured' : 'SMTP Not Configured'; ?>
                </span>
            </div>

            <!-- Provider Presets -->
            <div class="mb-4 p-3 bg-light rounded border">
                <label class="form-label fw-bold small text-dark d-block mb-2">Quick Provider Presets</label>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm px-3 fw-semibold" id="presetGmail">
                        <i class="bi bi-google me-1"></i> Google Gmail
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm px-3 fw-semibold" id="presetOutlook">
                        <i class="bi bi-microsoft me-1"></i> Outlook / Office 365
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" id="presetCpanel">
                        <i class="bi bi-hdd-network me-1"></i> cPanel / Custom Domain
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" id="presetSendGrid">
                        <i class="bi bi-send-fill me-1"></i> SendGrid (SMTP)
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" id="presetBrevo">
                        <i class="bi bi-envelope-paper-fill me-1"></i> Brevo (SMTP)
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" id="presetLocal">
                        <i class="bi bi-laptop me-1"></i> Localhost (Mailpit / 1025)
                    </button>
                </div>
                <div class="small text-muted mt-2" id="presetHint">
                    <i class="bi bi-info-circle me-1"></i> Select a preset above to automatically populate recommended host, port, and encryption.
                </div>
            </div>

            <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/mail', ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="mail_mailer" value="smtp">

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Outgoing Email Address / Username <span class="text-danger">*</span></label>
                        <input type="email" name="mail_username" id="mail_username" class="form-control" value="<?php echo htmlspecialchars(old('mail_username', $settings['mail_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. your-project@gmail.com" required>
                        <div class="form-text small">Your full email address used to log into the SMTP server.</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">Email Password / App Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <?php $hasSavedPw = !empty($settings['mail_password']) || !empty($_ENV['MAIL_PASSWORD']); ?>
                            <input type="password" name="mail_password" id="mail_password" class="form-control" value="<?php echo htmlspecialchars($settings['mail_password'] ?? ($_ENV['MAIL_PASSWORD'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo $hasSavedPw ? 'Leave blank to keep saved password' : 'Enter password or App Password'; ?>" <?php echo $hasSavedPw ? '' : 'required'; ?>>
                            <button class="btn btn-outline-secondary toggle-password-btn" type="button" id="toggleMailPassword" data-target="mail_password" title="Show password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div class="form-text small" id="passwordHelpText">
                            <i class="bi bi-info-circle text-primary me-1"></i> For Gmail, you <strong>must</strong> use a 16-letter <a href="https://myaccount.google.com/apppasswords" target="_blank" class="fw-bold text-decoration-underline text-primary">Google App Password</a> (not your personal login password).
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-5">
                        <label class="form-label fw-bold small text-dark">SMTP Server Host <span class="text-danger">*</span></label>
                        <input type="text" name="mail_host" id="mail_host" class="form-control" value="<?php echo htmlspecialchars(old('mail_host', $settings['mail_host'] ?? 'smtp.gmail.com'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. smtp.gmail.com" required>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label fw-bold small text-dark">SMTP Port <span class="text-danger">*</span></label>
                        <input type="number" name="mail_port" id="mail_port" class="form-control" value="<?php echo (int)old('mail_port', $settings['mail_port'] ?? 587); ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label fw-bold small text-dark">Encryption Protocol</label>
                        <?php $enc = old('mail_encryption', $settings['mail_encryption'] ?? 'tls'); ?>
                        <select name="mail_encryption" id="mail_encryption" class="form-select">
                            <option value="tls" <?php echo ($enc === 'tls') ? 'selected' : ''; ?>>TLS (Port 587 - Recommended)</option>
                            <option value="ssl" <?php echo ($enc === 'ssl') ? 'selected' : ''; ?>>SSL (Port 465)</option>
                            <option value="null" <?php echo empty($enc) || $enc === 'null' ? 'selected' : ''; ?>>None / Plain (Port 25 or 1025)</option>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">From Sender Address</label>
                        <input type="email" name="mail_from_address" id="mail_from_address" class="form-control" value="<?php echo htmlspecialchars(old('mail_from_address', $settings['mail_from_address'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Defaults to Username if blank">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-bold small text-dark">From Sender Display Name</label>
                        <input type="text" name="mail_from_name" id="mail_from_name" class="form-control" value="<?php echo htmlspecialchars(old('mail_from_name', $settings['mail_from_name'] ?? 'GradTrack FYP System'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. GradTrack FYP System">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <span class="small text-muted">
                        <i class="bi bi-shield-lock me-1"></i> Credentials are encrypted in transit and saved directly to the server's <code>.env</code> file.
                    </span>
                    <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i> Save Mail Settings &amp; Sync .env
                    </button>
                </div>
            </form>

            <!-- Test Connection Section -->
            <div class="mt-4 pt-3 border-top bg-light p-3 rounded">
                <h6 class="fw-bold text-dark mb-1">
                    <i class="bi bi-send-check text-success me-1"></i> Test Outgoing Mail Connection
                </h6>
                <p class="text-secondary small mb-3">
                    Verify that your email credentials connect and deliver messages successfully.
                </p>
                <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/test-email', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-center">
                    <?php echo Csrf::field(); ?>
                    <div class="col-sm-8">
                        <?php 
                            $defaultRecipient = '';
                            if (!empty($adminUser['email']) && !str_ends_with($adminUser['email'], '@gradtrack.edu.pk')) {
                                $defaultRecipient = $adminUser['email'];
                            }
                        ?>
                        <input type="email" name="test_recipient_email" class="form-control form-control-sm" placeholder="Enter your real personal email (e.g. yourname@gmail.com)" value="<?php echo htmlspecialchars($defaultRecipient, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <button type="submit" class="btn btn-outline-success btn-sm w-100 fw-bold">
                            <i class="bi bi-send me-1"></i> Send Test Email
                        </button>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="form-text small text-muted">
                            <i class="bi bi-info-circle text-primary me-1"></i>
                            <strong>Tip:</strong> Enter a real inbox you can access right now (such as your personal Gmail or Outlook). If sending to the sender address (<code>gradtrack.fyp@gmail.com</code>), check your <strong>Sent</strong> or <strong>Spam</strong> folder, as Gmail filters self-sent emails away from the primary inbox.
                        </div>
                    </div>
                </form>
            </div>

            <!-- Outbox Queue & Delivery Status Section -->
            <div class="mt-4 pt-3 border-top">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold text-dark mb-0">
                        <i class="bi bi-inbox-fill text-primary me-1"></i> Notification Outbox Queue
                    </h6>
                    <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/process-outbox', ENT_QUOTES, 'UTF-8'); ?>" class="m-0">
                        <?php echo Csrf::field(); ?>
                        <button type="submit" class="btn btn-primary btn-sm fw-bold">
                            <i class="bi bi-arrow-repeat me-1"></i> Process Outbox Now
                        </button>
                    </form>
                </div>
                <p class="text-secondary small mb-3">
                    Status of automated email dispatches (approvals, task notifications, reminders). On hosting environments without CLI cron, click <strong>Process Outbox Now</strong> or configure an external web cron service.
                </p>

                <!-- Queue Counts -->
                <div class="row g-2 mb-3">
                    <div class="col-3">
                        <div class="bg-light p-2 rounded text-center border">
                            <div class="text-secondary small">Queued</div>
                            <span class="badge bg-warning text-dark fs-6 fw-bold"><?php echo (int)($outboxStats['queued_count'] ?? 0); ?></span>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="bg-light p-2 rounded text-center border">
                            <div class="text-secondary small">Processing</div>
                            <span class="badge bg-info text-dark fs-6 fw-bold"><?php echo (int)($outboxStats['processing_count'] ?? 0); ?></span>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="bg-light p-2 rounded text-center border">
                            <div class="text-secondary small">Sent</div>
                            <span class="badge bg-success fs-6 fw-bold"><?php echo (int)($outboxStats['sent_count'] ?? 0); ?></span>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="bg-light p-2 rounded text-center border">
                            <div class="text-secondary small">Failed</div>
                            <span class="badge bg-danger fs-6 fw-bold"><?php echo (int)($outboxStats['failed_count'] ?? 0); ?></span>
                        </div>
                    </div>
                </div>

                <?php if (!empty($recentEmails)): ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Recipient</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th>Sent / Created</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentEmails as $re): ?>
                            <tr>
                                <td class="font-monospace text-truncate" style="max-width: 130px;" title="<?php echo htmlspecialchars($re['recipient_email'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($re['recipient_email'], ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td class="text-truncate" style="max-width: 150px;" title="<?php echo htmlspecialchars($re['subject'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($re['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if (!empty($re['last_error'])): ?>
                                        <div class="text-danger small fst-italic text-truncate" style="max-width: 150px;" title="<?php echo htmlspecialchars($re['last_error'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-exclamation-circle me-1"></i><?php echo htmlspecialchars($re['last_error'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($re['status'] === 'sent'): ?>
                                        <span class="badge bg-success-subtle text-success">Sent</span>
                                    <?php elseif ($re['status'] === 'queued'): ?>
                                        <span class="badge bg-warning-subtle text-warning">Queued</span>
                                    <?php elseif ($re['status'] === 'processing'): ?>
                                        <span class="badge bg-info-subtle text-info">Processing</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger" title="<?php echo htmlspecialchars($re['last_error'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">Failed (<?php echo (int)$re['attempt_count']; ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted small">
                                    <?php echo htmlspecialchars($re['sent_at'] ? date('M j, H:i', strtotime($re['sent_at'])) : date('M j, H:i', strtotime($re['created_at'])), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <?php if ($re['status'] === 'failed'): ?>
                                        <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/retry-email/' . $re['id'], ENT_QUOTES, 'UTF-8'); ?>" class="d-inline">
                                            <?php echo Csrf::field(); ?>
                                            <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2" title="Retry sending this email">
                                                <i class="bi bi-arrow-repeat"></i> Retry
                                            </button>
                                        </form>
                                    <?php elseif ($re['status'] === 'queued'): ?>
                                        <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/cancel-email/' . $re['id'], ENT_QUOTES, 'UTF-8'); ?>" class="d-inline" data-confirm="Cancel this queued notification?">
                                            <?php echo Csrf::field(); ?>
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Cancel this queued notification">
                                                <i class="bi bi-x-circle"></i> Cancel
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <!-- Automated Background Cron Setup Guide -->
                <div class="mt-4 pt-3 border-top bg-light p-3 rounded">
                    <h6 class="fw-bold text-dark mb-1">
                        <i class="bi bi-clock-history text-primary me-1"></i> Automated Background Dispatch (Cron Setup)
                    </h6>
                    <p class="text-secondary small mb-2">
                        Emails are queued in real time so web pages respond instantly. To automatically dispatch queued emails every 1&ndash;5 minutes in the background, set up one of the following:
                    </p>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-dark mb-1">Option A: Web Cron URL (Direct File Endpoint &mdash; cron-job.org / cPanel)</label>
                        <div class="input-group input-group-sm mb-1">
                            <input type="text" class="form-control font-monospace" id="webCronUrl" readonly value="<?php echo htmlspecialchars($baseUrl . '/cron.php?token=' . ($cronToken ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('webCronUrl').value); window.showGradTrackToast('Direct Web Cron URL copied to clipboard!', 'success');">
                                <i class="bi bi-clipboard me-1"></i> Copy URL
                            </button>
                        </div>
                        <div class="form-text small text-muted">Protected with your private institutional token. You can configure <a href="https://cron-job.org" target="_blank" class="text-decoration-underline">cron-job.org</a> or your host's cPanel to GET this URL every 5 minutes.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-dark mb-1">Option B: Routed REST Endpoint (Rewritten Application URL)</label>
                        <div class="input-group input-group-sm mb-1">
                            <input type="text" class="form-control font-monospace" id="webCronApiUrl" readonly value="<?php echo htmlspecialchars($baseUrl . '/api/cron/process-emails?token=' . ($cronToken ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('webCronApiUrl').value); window.showGradTrackToast('Routed Web Cron API URL copied to clipboard!', 'success');">
                                <i class="bi bi-clipboard me-1"></i> Copy URL
                            </button>
                        </div>
                        <div class="form-text small text-muted">Alternative endpoint routed through the application kernel. Accepts token via query parameter or <code>X-Cron-Token</code> HTTP header.</div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-bold small text-dark mb-1">Option C: CLI Crontab Command (Linux VPS or Dedicated Server)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control font-monospace" id="cliCronCmd" readonly value="* * * * * php <?php echo htmlspecialchars(defined('GRADTRACK_ROOT') ? GRADTRACK_ROOT : dirname(__DIR__, 2)); ?>/public/cron.php >/dev/null 2>&1">
                            <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('cliCronCmd').value); window.showGradTrackToast('Crontab line copied to clipboard!', 'success');">
                                <i class="bi bi-clipboard me-1"></i> Copy Command
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Website Branding & System Rules -->
    <div class="col-lg-5">
        <!-- Website Branding Card -->
        <div class="gt-card border shadow-sm bg-white p-4 mb-4" id="website-branding">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-1">
                        <i class="bi bi-palette2 text-primary me-2"></i>Website Branding
                    </h5>
                    <p class="text-secondary small mb-0">Manage the official GradTrack website logo across public and authenticated pages</p>
                </div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">Branding</span>
            </div>

            <!-- Informative Message -->
            <div class="alert alert-info border small mb-3">
                <i class="bi bi-info-circle-fill me-1"></i>
                Upload a logo to customize GradTrack branding. The uploaded logo will automatically appear on supported website pages.
            </div>

            <?php
            $currentLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
            $currentLogoPath = \App\Services\SettingsService::getWebsiteLogoPath();
            $isCustomLogo = !empty($currentLogoUrl);
            $defaultLogoSvgUrl = rtrim((string)$baseUrl, '/') . '/assets/images/gradtrack-sidebar-logo.svg';
            ?>

            <!-- Current Logo Preview Section -->
            <div class="mb-4">
                <label class="form-label fw-bold small text-dark d-block">Current Logo Preview</label>
                <div class="p-3 rounded border text-center d-flex flex-column align-items-center justify-content-center" style="background-color: #f8fafc; min-height: 120px;">
                    <?php if ($isCustomLogo): ?>
                        <div class="mb-2 p-2 bg-white rounded border shadow-xs d-inline-flex align-items-center justify-content-center" style="max-width: 100%;">
                            <img src="<?php echo htmlspecialchars($currentLogoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="Current Website Logo"
                                 id="currentLogoImg"
                                 style="max-height: 70px; max-width: 100%; width: auto; height: auto; object-fit: contain;"
                                 onerror="if(this.dataset.fallbackApplied!=='1'){this.dataset.fallbackApplied='1';this.src='<?php echo htmlspecialchars($defaultLogoSvgUrl, ENT_QUOTES, 'UTF-8'); ?>';}">
                        </div>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <i class="bi bi-check-circle-fill me-1"></i> Custom Logo Active
                            </span>
                            <span class="text-muted small font-monospace"><?php echo htmlspecialchars(basename($currentLogoPath), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php else: ?>
                        <div class="mb-2 p-2 bg-white rounded border shadow-xs d-inline-flex align-items-center justify-content-center gap-2 px-3" style="min-height: 54px;">
                            <span class="brand-icon d-inline-flex align-items-center justify-content-center text-white fw-bold rounded" style="background: linear-gradient(135deg, #1a56db 0%, #1e40af 100%); width: 36px; height: 36px; font-size: 1.25rem;">G</span>
                            <span class="fw-bold text-dark fs-5" style="letter-spacing: -0.02em;">GradTrack</span>
                        </div>
                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                            <i class="bi bi-shield-check me-1"></i> Default System Branding Active
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Upload New Logo Form -->
            <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/logo', ENT_QUOTES, 'UTF-8'); ?>" enctype="multipart/form-data" id="logoUploadForm">
                <?php echo Csrf::field(); ?>

                <div class="mb-3">
                    <label for="website_logo" class="form-label fw-bold small text-dark">
                        Upload New Logo
                    </label>
                    <input type="file" name="website_logo" id="website_logo" class="form-control" accept="image/png,image/jpeg,image/webp" required>
                    <div class="form-text small mt-1 text-muted">
                        Supported formats: <strong>PNG, JPG / JPEG, WebP</strong>. Maximum size: <strong>2 MB</strong>.
                    </div>
                    <div class="form-text small text-primary">
                        <i class="bi bi-aspect-ratio me-1"></i> <strong>Recommended: 400 &times; 120 pixels</strong> (proportions automatically preserved).
                    </div>
                </div>

                <!-- Live Client-side Preview Box (Hidden until file selected) -->
                <div id="newLogoPreviewContainer" class="mb-3 p-3 rounded border text-center bg-white" style="display: none;">
                    <div class="text-secondary small fw-semibold mb-2">Selected File Preview</div>
                    <div class="p-2 bg-light rounded border d-inline-flex align-items-center justify-content-center mb-2" style="max-width: 100%;">
                        <img id="newLogoPreviewImg" src="" alt="Selected Logo Preview" style="max-height: 70px; max-width: 100%; width: auto; height: auto; object-fit: contain;">
                    </div>
                    <div id="newLogoFileInfo" class="small text-muted font-monospace"></div>
                </div>

                <!-- Form Action Buttons -->
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold shadow-sm" id="btnSaveLogo">
                        <i class="bi bi-upload me-1"></i> Save Logo
                    </button>

                    <?php if ($isCustomLogo): ?>
                        <form method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/logo/restore', ENT_QUOTES, 'UTF-8'); ?>" class="d-inline" data-confirm="Are you sure you want to restore the default GradTrack logo? The current custom logo will be unlinked.">
                            <?php echo Csrf::field(); ?>
                            <button type="submit" class="btn btn-outline-danger btn-sm px-3 fw-bold" id="btnRestoreLogo">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Restore Default Logo
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Established Notification Rules -->
        <div class="gt-card border shadow-sm bg-white p-4 mb-4">
            <h5 class="fw-bold text-dark mb-1">Automated FYP Cycle &amp; Schedule Rules</h5>
            <p class="text-secondary small mb-3">Established operational cycle constraints governed by the background scheduler</p>

            <ul class="list-group list-group-flush small">
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span class="text-secondary fw-semibold">Weekly Cycle</span>
                    <span class="badge bg-primary-subtle text-primary font-monospace">Tuesday 00:00 &rarr; Monday 23:59:59</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span class="text-secondary fw-semibold">Saturday Reminder Dispatch</span>
                    <span class="badge bg-warning-subtle text-warning font-monospace">Saturday 18:00 (6:00 PM PKT)</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span class="text-secondary fw-semibold">Standard Weekly Deadline</span>
                    <span class="badge bg-danger-subtle text-danger font-monospace">Monday 23:59:59 PKT</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span class="text-secondary fw-semibold">Institutional Timezone</span>
                    <span class="badge bg-dark font-monospace"><?php echo htmlspecialchars($settings['system_timezone'] ?? 'Asia/Karachi', ENT_QUOTES, 'UTF-8'); ?></span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span class="text-secondary fw-semibold">Proposal PDF File Limit</span>
                    <span class="badge bg-secondary font-monospace"><?php echo (int)($settings['proposal_max_size_mb'] ?? 10); ?> MB</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span class="text-secondary fw-semibold">Evidence File Limit</span>
                    <span class="badge bg-secondary font-monospace"><?php echo (int)($settings['evidence_max_size_mb'] ?? 15); ?> MB</span>
                </li>
            </ul>

            <div class="alert alert-info border small mt-3 mb-0">
                <i class="bi bi-info-circle-fill me-1"></i>
                Scheduler rules ensure strict academic compliance and prompt reminder delivery without disrupting system dispatch daemons.
            </div>
        </div>

        <!-- Academic Structure Overview -->
        <div class="gt-card border shadow-sm bg-white p-4">
            <h5 class="fw-bold text-dark mb-1">Academic Infrastructure</h5>
            <p class="text-secondary small mb-3">Live catalog of active academic departments and cohorts</p>

            <div class="mb-3">
                <strong class="small text-secondary text-uppercase d-block mb-1">Registered Departments (<?php echo count($departments); ?>)</strong>
                <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($departments as $dept): ?>
                        <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($dept['name'] . ' (' . $dept['code'] . ')', ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="mb-3">
                <strong class="small text-secondary text-uppercase d-block mb-1">Active Batches / Cohorts (<?php echo count($cohorts); ?>)</strong>
                <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($cohorts as $coh): ?>
                        <span class="badge bg-light text-primary border"><?php echo htmlspecialchars($coh['label'] . ' - ' . $coh['academic_year'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <strong class="small text-secondary text-uppercase d-block mb-1">Active Academic Classes</strong>
                <span class="badge bg-success-subtle text-success border border-success-subtle fs-6 px-3 py-1">
                    <?php echo $activeClassesCount; ?> Classes In Progress
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Chat Retention & Automatic Message Deletion Settings Section -->
<div class="gt-card border shadow-sm bg-white p-4 mt-4" id="chat-retention-settings">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 border-bottom pb-3 mb-4">
        <div>
            <h5 class="fw-bold text-dark mb-1">
                <i class="bi bi-clock-history text-primary me-2"></i> Chat Retention &amp; Automatic Message Deletion
            </h5>
            <p class="text-secondary small mb-0">
                Configure automated lifecycle retention policies for Student Group Chats and Supervisor Direct Messaging.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if (!empty($chatRetentionSettings['enabled'])): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                    <i class="bi bi-shield-check me-1"></i> Policy Active
                </span>
            <?php else: ?>
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-2">
                    <i class="bi bi-shield-slash me-1"></i> Auto-Deletion Disabled
                </span>
            <?php endif; ?>

            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/chat-retention/cleanup', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to run the chat retention cleanup immediately? All messages and attachments older than the configured durations will be permanently deleted.">
                <?php echo Csrf::field(); ?>
                <button type="submit" class="btn btn-outline-danger btn-sm px-3 fw-bold shadow-sm">
                    <i class="bi bi-trash3 me-1"></i> Run Expired Chat Cleanup Now
                </button>
            </form>
        </div>
    </div>

    <!-- Prominent Scope Notice (Required by Part 9) -->
    <div class="alert alert-info border-info d-flex align-items-center gap-3 mb-4">
        <i class="bi bi-info-circle-fill text-info fs-4 flex-shrink-0"></i>
        <div class="small">
            <strong>Important Policy Notice:</strong> Chat retention applies to both active and completed FYP projects. Messages and eligible attachments older than the configured duration will be permanently removed during scheduled cleanup.
        </div>
    </div>

    <!-- Main Retention Form -->
    <form id="chatRetentionForm" method="POST" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/chat-retention', ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo Csrf::field(); ?>

        <!-- Master Enable/Disable Toggle -->
        <div class="p-3 bg-light rounded border mb-4">
            <div class="form-check form-switch d-flex align-items-center gap-3 ps-0 mb-0">
                <input class="form-check-input ms-0 flex-shrink-0" type="checkbox" role="switch" id="chat_retention_enabled_toggle" name="chat_retention_enabled" value="1" style="width: 2.75rem; height: 1.5rem; cursor: pointer;" <?php echo !empty($chatRetentionSettings['enabled']) ? 'checked' : ''; ?>>
                <div>
                    <label class="form-check-label fw-bold text-dark mb-0" for="chat_retention_enabled_toggle" style="cursor: pointer;">
                        Enable Automatic Chat Deletion
                    </label>
                    <div class="text-secondary small mt-0">
                        When disabled, messages are retained indefinitely regardless of age. When enabled, messages and unreferenced attachments older than the specified retention periods will be permanently deleted during daily scheduled Web Cron maintenance.
                    </div>
                </div>
            </div>
        </div>

        <!-- 2 Duration Select Columns -->
        <div class="row g-4 mb-4">
            <!-- Setting 1: Group Chat Retention -->
            <div class="col-md-6">
                <div class="p-3 rounded border bg-light h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="p-2 rounded bg-primary-subtle text-primary">
                                <i class="bi bi-people-fill"></i>
                            </span>
                            <div>
                                <label class="form-label fw-bold text-dark mb-0" for="chat_retention_group_days">
                                    Student Group Chat Retention
                                </label>
                                <div class="text-muted small">Shared messages between FYP student members</div>
                            </div>
                        </div>
                        <select name="chat_retention_group_days" id="chat_retention_group_days" class="form-select mt-2">
                            <?php 
                            $durations = [
                                '7' => '7 Days',
                                '15' => '15 Days',
                                '30' => '30 Days',
                                '60' => '60 Days',
                                '90' => '90 Days',
                                '180' => '180 Days (~6 Months)',
                                '365' => '365 Days (1 Year)',
                                'never' => 'Never Auto Delete',
                            ];
                            $currGroup = $chatRetentionSettings['group_days'];
                            foreach ($durations as $val => $lbl):
                            ?>
                                <option value="<?php echo $val; ?>" <?php echo ($currGroup === $val) ? 'selected' : ''; ?>>
                                    <?php echo $lbl; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-text small mt-2">
                        <i class="bi bi-clock me-1"></i> Each message's timer begins on its individual send date. Applies to active &amp; completed groups.
                    </div>
                </div>
            </div>

            <!-- Setting 2: Supervisor Chat Retention -->
            <div class="col-md-6">
                <div class="p-3 rounded border bg-light h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="p-2 rounded bg-info-subtle text-info">
                                <i class="bi bi-person-badge-fill"></i>
                            </span>
                            <div>
                                <label class="form-label fw-bold text-dark mb-0" for="chat_retention_supervisor_days">
                                    Supervisor Chat Retention
                                </label>
                                <div class="text-muted small">Group Leader &harr; Primary Supervisor channel</div>
                            </div>
                        </div>
                        <select name="chat_retention_supervisor_days" id="chat_retention_supervisor_days" class="form-select mt-2">
                            <?php 
                            $currSup = $chatRetentionSettings['supervisor_days'];
                            foreach ($durations as $val => $lbl):
                            ?>
                                <option value="<?php echo $val; ?>" <?php echo ($currSup === $val) ? 'selected' : ''; ?>>
                                    <?php echo $lbl; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-text small mt-2">
                        <i class="bi bi-shield-check me-1"></i> Preserves authorized supervisor relationships, user accounts, and newer conversations.
                    </div>
                </div>
            </div>
        </div>

        <!-- Live Preview Box (Required by Part 1 & Part 8) -->
        <div class="p-3 rounded border bg-white mb-4 shadow-sm" id="chatRetentionPreviewBox">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-secondary-subtle text-dark border px-2 py-1">
                        <i class="bi bi-search me-1"></i> Impact Preview
                    </span>
                    <strong class="text-dark small">Projected Messages Eligible for Removal Under Selected Duration</strong>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="btnRefreshChatPreview" style="font-size: 0.75rem;">
                    <i class="bi bi-arrow-repeat me-1"></i> Recalculate
                </button>
            </div>

            <div class="row g-3 text-center">
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-light border">
                        <div class="text-muted small text-uppercase" style="font-size: 0.7rem;">Expired Group Messages</div>
                        <div class="fs-4 fw-bold text-primary mt-1" id="previewGroupCount">
                            <?php echo (int)($chatRetentionPreview['expired_group_messages'] ?? 0); ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-light border">
                        <div class="text-muted small text-uppercase" style="font-size: 0.7rem;">Expired Supervisor Messages</div>
                        <div class="fs-4 fw-bold text-info mt-1" id="previewSupervisorCount">
                            <?php echo (int)($chatRetentionPreview['expired_supervisor_messages'] ?? 0); ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-light border">
                        <div class="text-muted small text-uppercase" style="font-size: 0.7rem;">Affected Attachments</div>
                        <div class="fs-4 fw-bold text-warning-emphasis mt-1" id="previewAttachmentCount">
                            <?php echo (int)($chatRetentionPreview['affected_attachments'] ?? 0); ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded bg-light border">
                        <div class="text-muted small text-uppercase" style="font-size: 0.7rem;">Oldest Eligible Message</div>
                        <div class="fs-6 fw-bold text-dark mt-2 text-truncate" id="previewOldestDate" title="<?php echo htmlspecialchars($chatRetentionPreview['oldest_eligible_date_formatted'] ?? 'None', ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($chatRetentionPreview['oldest_eligible_date_formatted'] ?? 'None', ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-2 text-muted small fst-italic text-center" style="font-size: 0.75rem;">
                <i class="bi bi-lock me-1"></i> Preview counts only eligible records by creation date. Confidential message contents are never rendered. Academic submissions, proposals, and documentation PDFs are strictly preserved.
            </div>
        </div>

        <!-- Form Actions -->
        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-primary px-4 fw-bold shadow-sm" id="btnOpenSaveRetentionModal">
                <i class="bi bi-save me-1"></i> Save Retention Settings
            </button>
        </div>
    </form>

    <!-- Operational Status & Last Cleanup KPI -->
    <div class="mt-4 pt-4 border-top">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="p-3 rounded border bg-light">
                    <div class="text-secondary small fw-semibold text-uppercase">Last Cleanup Execution</div>
                    <div class="d-flex align-items-center gap-2 mt-1">
                        <div class="fw-bold text-dark">
                            <?php if (!empty($chatRetentionSettings['last_run_at'])): ?>
                                <?php 
                                $dt = new DateTime($chatRetentionSettings['last_run_at'], new DateTimeZone('UTC'));
                                $dt->setTimezone(new DateTimeZone(\App\Services\ChatRetentionService::TIMEZONE));
                                echo htmlspecialchars($dt->format('M d, Y h:i A') . ' PKT', ENT_QUOTES, 'UTF-8');
                                ?>
                            <?php else: ?>
                                <span class="text-muted fst-italic">Never executed</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($chatRetentionSettings['last_run_status'])): ?>
                            <span class="badge <?php echo ($chatRetentionSettings['last_run_status'] === 'success') ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'; ?> font-monospace" style="font-size: 0.7rem;">
                                <?php echo strtoupper(htmlspecialchars($chatRetentionSettings['last_run_status'], ENT_QUOTES, 'UTF-8')); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($chatRetentionSettings['last_run_summary'])): ?>
                        <div class="small text-muted mt-1"><?php echo htmlspecialchars($chatRetentionSettings['last_run_summary'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-md-6">
                <div class="p-3 rounded border bg-light">
                    <div class="text-secondary small fw-semibold text-uppercase">Automated Web Cron Schedule</div>
                    <div class="fw-bold text-dark mt-1">
                        <i class="bi bi-arrow-repeat text-primary me-1"></i> Daily Scheduled Background Run
                    </div>
                    <div class="small text-muted mt-1">
                        Runs automatically once daily via external Web Cron scheduler calling:
                        <code class="d-inline-block font-monospace text-dark mt-1">GET /api/cron/cleanup-chat?token=YOUR_CRON_TOKEN</code>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Cleanup History Table (Required by Part 8) -->
    <div class="mt-4">
        <h6 class="fw-bold text-dark mb-3">
            <i class="bi bi-journal-text me-1"></i> Cleanup Execution History
        </h6>
        <div class="table-responsive">
            <table class="table gt-table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Execution Date</th>
                        <th>Triggered By</th>
                        <th class="text-center">Group Chat Msgs</th>
                        <th class="text-center">Supervisor Msgs</th>
                        <th class="text-center">Attachments</th>
                        <th>Status</th>
                        <th>Duration</th>
                        <th>Diagnostics / Error Summary</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($chatCleanupHistory)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted small">
                                No cleanup execution history recorded yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($chatCleanupHistory as $log): ?>
                            <tr>
                                <td class="small fw-semibold text-dark">
                                    <?php echo htmlspecialchars($log['executed_at_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td>
                                    <?php if ($log['executed_by'] === 'admin'): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                            <i class="bi bi-person-fill me-1"></i> Admin (<?php echo htmlspecialchars($log['admin_name'] ?? 'Admin #' . $log['admin_user_id'], ENT_QUOTES, 'UTF-8'); ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                            <i class="bi bi-cpu-fill me-1"></i> Automated Scheduler
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-monospace small">
                                    <?php echo (int)$log['group_messages_deleted']; ?>
                                </td>
                                <td class="text-center font-monospace small">
                                    <?php echo (int)$log['supervisor_messages_deleted']; ?>
                                </td>
                                <td class="text-center font-monospace small">
                                    <?php echo (int)$log['attachments_deleted']; ?>
                                </td>
                                <td>
                                    <?php if ($log['status'] === 'success'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                            <i class="bi bi-check-circle-fill me-1"></i> Success
                                        </span>
                                    <?php elseif ($log['status'] === 'partial'): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                            <i class="bi bi-exclamation-triangle-fill me-1"></i> Partial
                                        </span>
                                    <?php elseif ($log['status'] === 'skipped'): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                            <i class="bi bi-dash-circle me-1"></i> Skipped
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                            <i class="bi bi-x-circle-fill me-1"></i> Failed
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="small font-monospace text-muted">
                                    <?php echo number_format($log['duration_seconds'], 2); ?>s
                                </td>
                                <td class="small text-secondary" style="max-width: 250px;">
                                    <?php if (!empty($log['error_summary'])): ?>
                                        <span class="text-danger small d-inline-block text-truncate" style="max-width: 240px;" title="<?php echo htmlspecialchars($log['error_summary'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-exclamation-triangle me-1"></i> <?php echo htmlspecialchars($log['error_summary'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">&mdash; Clean &mdash;</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Email Outbox & Queue Management Section -->
<div class="gt-card border shadow-sm bg-white p-4 mt-4" id="email-outbox">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 border-bottom pb-3 mb-4">
        <div>
            <h5 class="fw-bold text-dark mb-1">
                <i class="bi bi-inbox-fill text-primary me-2"></i> Email Outbox &amp; Delivery Queue Monitor
            </h5>
            <p class="text-secondary small mb-0">
                Track asynchronous notification delivery, inspect queue statuses, retry transient network failures, and review provider acceptance.
            </p>
        </div>
        <div class="d-flex gap-2">
            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/process-outbox', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                <?php echo Csrf::field(); ?>
                <input type="hidden" name="limit" value="30">
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold shadow-sm">
                    <i class="bi bi-arrow-repeat me-1"></i> Process Queue Now
                </button>
            </form>
        </div>
    </div>

    <!-- Outbox KPI Stat Cards -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="p-3 rounded border bg-light">
                <div class="text-secondary small fw-semibold text-uppercase">Queued for Delivery</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?php echo (int)($outboxStats['queued_count'] ?? 0); ?></div>
                <div class="small text-muted">Awaiting worker or web cron</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="p-3 rounded border bg-light">
                <div class="text-secondary small fw-semibold text-uppercase">Currently Processing</div>
                <div class="fs-4 fw-bold text-info mt-1"><?php echo (int)($outboxStats['processing_count'] ?? 0); ?></div>
                <div class="small text-muted">Active socket/API request</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="p-3 rounded border bg-light">
                <div class="text-secondary small fw-semibold text-uppercase">Sent / Provider Accepted</div>
                <div class="fs-4 fw-bold text-success mt-1"><?php echo (int)($outboxStats['sent_count'] ?? 0); ?></div>
                <div class="small text-muted">Successfully delivered</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="p-3 rounded border bg-light">
                <div class="text-secondary small fw-semibold text-uppercase">Delivery Failures</div>
                <div class="fs-4 fw-bold text-danger mt-1"><?php echo (int)($outboxStats['failed_count'] ?? 0); ?></div>
                <div class="small text-muted">Exceeded maximum retries</div>
            </div>
        </div>
    </div>

    <!-- Outbox Emails Table -->
    <div class="table-responsive">
        <table class="table gt-table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Job ID &amp; Event</th>
                    <th>Recipient</th>
                    <th>Subject</th>
                    <th>Status</th>
                    <th>Attempts</th>
                    <th>Diagnostic Log</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentEmails)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted small">
                            No emails currently in the outbox queue.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentEmails as $em): ?>
                        <tr>
                            <td>
                                <strong class="text-dark font-monospace">#<?php echo (int)$em['id']; ?></strong>
                                <span class="badge bg-light text-secondary border font-monospace d-block mt-1" style="font-size: 0.72rem;"><?php echo htmlspecialchars($em['event_type'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark"><?php echo htmlspecialchars($em['recipient_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;">Created <?php echo date('M d, H:i', strtotime($em['created_at'])); ?> UTC</div>
                            </td>
                            <td class="small text-secondary" style="max-width: 200px;">
                                <div class="text-truncate" title="<?php echo htmlspecialchars($em['subject'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($em['subject'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($em['status'] === 'sent'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                        <i class="bi bi-check-circle-fill me-1"></i> Sent / Accepted
                                    </span>
                                <?php elseif ($em['status'] === 'processing'): ?>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1">
                                        <i class="bi bi-arrow-repeat me-1"></i> Processing
                                    </span>
                                <?php elseif ($em['status'] === 'failed'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                        <i class="bi bi-x-circle-fill me-1"></i> Failed
                                    </span>
                                <?php elseif ($em['status'] === 'queued' && (int)$em['attempt_count'] > 0): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1" title="Transient network issue &mdash; auto backoff scheduled">
                                        <i class="bi bi-clock-history me-1"></i> Retry Scheduled
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                        <i class="bi bi-hourglass me-1"></i> Queued
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="font-monospace small text-center">
                                <?php echo (int)$em['attempt_count']; ?>
                            </td>
                            <td class="small text-secondary" style="max-width: 220px;">
                                <?php if (!empty($em['last_error'])): ?>
                                    <span class="text-danger small d-inline-block text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($em['last_error'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bi bi-exclamation-triangle me-1"></i> <?php echo htmlspecialchars($em['last_error'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php elseif ($em['status'] === 'sent'): ?>
                                    <span class="text-success small"><i class="bi bi-check2"></i> Delivered via <?php echo htmlspecialchars($em['transport_used'] ?? 'transport', ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <?php if ($em['status'] === 'failed' || ($em['status'] === 'queued' && (int)$em['attempt_count'] > 0)): ?>
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/retry-email/' . (int)$em['id'], ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                            <?php echo Csrf::field(); ?>
                                            <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2" title="Retry Email Now" style="font-size: 0.75rem;">
                                                <i class="bi bi-arrow-clockwise"></i> Retry
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($em['status'] === 'queued' || $em['status'] === 'processing'): ?>
                                        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/settings/cancel-email/' . (int)$em['id'], ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Cancel this queued email?">
                                            <?php echo Csrf::field(); ?>
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Cancel Delivery" style="font-size: 0.75rem;">
                                                <i class="bi bi-x"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Dynamic Department Management Section -->
<div class="gt-card border shadow-sm bg-white p-4 mt-4" id="department-management">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 border-bottom pb-3 mb-4">
        <div>
            <h5 class="fw-bold text-dark mb-1">
                <i class="bi bi-diagram-3-fill text-primary me-2"></i> Dynamic Department Management
            </h5>
            <p class="text-secondary small mb-0">
                Manage university academic departments, oversee faculty and student associations, and configure system availability.
            </p>
        </div>
        <button type="button" class="btn btn-primary btn-sm px-3 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#addDepartmentModal">
            <i class="bi bi-plus-lg me-1"></i> Add New Department
        </button>
    </div>

    <!-- Search & Filter Bar -->
    <div class="row g-2 align-items-center mb-3">
        <div class="col-md-6">
            <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/admin/settings#department-management', ENT_QUOTES, 'UTF-8'); ?>" class="d-flex gap-2">
                <input type="text" name="dept_search" class="form-control form-control-sm" placeholder="Search departments by name or code..." value="<?php echo htmlspecialchars($deptSearch ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <button type="submit" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                <?php if (!empty($deptSearch)): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/admin/settings#department-management', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear</a>
                <?php endif; ?>
            </form>
        </div>
        <div class="col-md-6 text-md-end text-muted small">
            Showing <?php echo count($departmentList); ?> department(s)
        </div>
    </div>

    <!-- Departments Table -->
    <div class="table-responsive">
        <table class="table gt-table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Department Name &amp; Code</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Associated Records</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($departmentList)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted small">
                            No academic departments found matching your criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($departmentList as $dept): ?>
                        <tr>
                            <td>
                                <strong class="text-dark d-block"><?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php if (!empty($dept['code'])): ?>
                                    <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($dept['code'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">No code</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-secondary" style="max-width: 250px;">
                                <?php echo !empty($dept['description']) ? htmlspecialchars($dept['description'], ENT_QUOTES, 'UTF-8') : '<span class="text-muted">—</span>'; ?>
                            </td>
                            <td>
                                <?php if ($dept['status'] === 'active'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                        <i class="bi bi-check-circle-fill me-1"></i> Active
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                        <i class="bi bi-dash-circle me-1"></i> Inactive
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 small">
                                    <span class="badge bg-light text-dark border" title="Faculty Supervisors">
                                        <i class="bi bi-person-workspace text-primary me-1"></i><?php echo (int)$dept['supervisors_count']; ?> Sup
                                    </span>
                                    <span class="badge bg-light text-dark border" title="Enrolled Students">
                                        <i class="bi bi-mortarboard-fill text-success me-1"></i><?php echo (int)$dept['students_count']; ?> Stu
                                    </span>
                                    <span class="badge bg-light text-dark border" title="FYP Classes">
                                        <i class="bi bi-book-half text-info me-1"></i><?php echo (int)$dept['classes_count']; ?> Class
                                    </span>
                                    <span class="badge bg-light text-dark border" title="Cohorts">
                                        <i class="bi bi-collection-fill text-warning me-1"></i><?php echo (int)$dept['cohorts_count']; ?> Cohort
                                    </span>
                                </div>
                            </td>
                            <td class="text-end text-nowrap">
                                <!-- Edit Button -->
                                <button type="button" class="btn btn-sm btn-outline-primary px-2" data-bs-toggle="modal" data-bs-target="#editDeptModal<?php echo $dept['id']; ?>" title="Edit department">
                                    <i class="bi bi-pencil me-1"></i> Edit
                                </button>

                                <!-- Toggle Active/Inactive Status -->
                                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/departments/' . $dept['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                    <?php echo Csrf::field(); ?>
                                    <?php if ($dept['status'] === 'active'): ?>
                                        <button type="submit" class="btn btn-sm btn-outline-warning px-2" title="Deactivate department" data-confirm="<?php echo htmlspecialchars('Deactivate ' . ($dept['name'] ?? '') . '? It will no longer appear in new registration or class dropdowns.', ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-pause-circle me-1"></i> Deactivate
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-sm btn-outline-success px-2" title="Activate department">
                                            <i class="bi bi-play-circle me-1"></i> Activate
                                        </button>
                                    <?php endif; ?>
                                </form>

                                <!-- Delete Department -->
                                <?php if ((int)$dept['total_associations'] > 0): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary px-2" data-bs-toggle="modal" data-bs-target="#deptBlockedModal<?php echo $dept['id']; ?>" title="Cannot delete: associated records exist">
                                        <i class="bi bi-lock-fill me-1"></i> Delete
                                    </button>
                                <?php else: ?>
                                    <form action="<?php echo htmlspecialchars($baseUrl . '/admin/departments/' . $dept['id'] . '/delete', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="<?php echo htmlspecialchars('Permanently delete department \'' . ($dept['name'] ?? '') . '\'? This action cannot be undone.', ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo Csrf::field(); ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger px-2" title="Permanently delete department">
                                            <i class="bi bi-trash3 me-1"></i> Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Add New Department -->
<div class="modal fade" id="addDepartmentModal" tabindex="-1" aria-labelledby="addDepartmentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form action="<?php echo htmlspecialchars($baseUrl . '/admin/departments', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content">
            <?php echo Csrf::field(); ?>
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="addDepartmentModalLabel">
                    <i class="bi bi-building-add me-1"></i> Add New Academic Department
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-bold small text-dark">Department Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Department of Software Engineering" required>
                    <div class="form-text small">Must be unique across the university.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small text-dark">Department Code / Acronym</label>
                    <input type="text" name="code" class="form-control font-monospace" placeholder="e.g. SE">
                    <div class="form-text small">Optional short code (e.g. CS, EE, SE). Must be unique if provided.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small text-dark">Description</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Optional notes or details regarding this department..."></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold small text-dark">Initial Status <span class="text-danger">*</span></label>
                    <select name="status" class="form-select">
                        <option value="active" selected>Active (Available for registration &amp; class creation)</option>
                        <option value="inactive">Inactive (Hidden from dropdowns)</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold">
                    <i class="bi bi-check-circle me-1"></i> Create Department
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Department Edit & Dependency Modals -->
<?php if (!empty($departmentList)): ?>
    <?php foreach ($departmentList as $dept): ?>
        <!-- Edit Modal -->
        <div class="modal fade" id="editDeptModal<?php echo $dept['id']; ?>" tabindex="-1" aria-labelledby="editDeptModalLabel<?php echo $dept['id']; ?>" aria-hidden="true">
            <div class="modal-dialog">
                <form action="<?php echo htmlspecialchars($baseUrl . '/admin/departments/' . $dept['id'] . '/update', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content">
                    <?php echo Csrf::field(); ?>
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="editDeptModalLabel<?php echo $dept['id']; ?>">
                            <i class="bi bi-pencil-square me-1 text-primary"></i> Edit Academic Department
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-dark">Department Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-dark">Department Code / Acronym</label>
                            <input type="text" name="code" class="form-control font-monospace" value="<?php echo htmlspecialchars($dept['code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-dark">Description</label>
                            <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($dept['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-dark">Status <span class="text-danger">*</span></label>
                            <select name="status" class="form-select">
                                <option value="active" <?php echo ($dept['status'] === 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($dept['status'] === 'inactive') ? 'selected' : ''; ?>>Inactive (Hidden from dropdowns)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                        <button type="submit" class="btn btn-primary fw-bold">
                            <i class="bi bi-save me-1"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Blocked Deletion Info Modal -->
        <?php if ((int)$dept['total_associations'] > 0): ?>
            <div class="modal fade" id="deptBlockedModal<?php echo $dept['id']; ?>" tabindex="-1" aria-labelledby="deptBlockedModalLabel<?php echo $dept['id']; ?>" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content border-warning">
                        <div class="modal-header bg-warning-subtle text-dark">
                            <h5 class="modal-title fw-bold" id="deptBlockedModalLabel<?php echo $dept['id']; ?>">
                                <i class="bi bi-shield-exclamation me-1 text-warning-emphasis"></i> Department Deletion Prevented
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning mb-3">
                                <strong>Cannot Delete &ldquo;<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>&rdquo;</strong>
                                <p class="mb-0 small mt-1">This department has active academic dependencies and cannot be deleted.</p>
                            </div>
                            <p class="small text-secondary mb-2">The following institutional records are associated with this department:</p>
                            <ul class="small text-secondary mb-3">
                                <li><strong><?php echo (int)$dept['supervisors_count']; ?></strong> Faculty Supervisor(s)</li>
                                <li><strong><?php echo (int)$dept['students_count']; ?></strong> Enrolled Student(s)</li>
                                <li><strong><?php echo (int)$dept['classes_count']; ?></strong> FYP Class(es)</li>
                                <li><strong><?php echo (int)$dept['cohorts_count']; ?></strong> Academic Cohort(s)</li>
                            </ul>
                            <div class="bg-light p-3 rounded border small text-dark">
                                <i class="bi bi-lightbulb-fill text-primary me-1"></i>
                                <strong>Recommended Action:</strong> If this department is no longer accepting new students or classes, use the <strong>Deactivate</strong> option instead of deleting it. Deactivating keeps historical records intact while removing it from all active dropdown menus.
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
                            <form action="<?php echo htmlspecialchars($baseUrl . '/admin/departments/' . $dept['id'] . '/toggle-status', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline">
                                <?php echo Csrf::field(); ?>
                                <?php if ($dept['status'] === 'active'): ?>
                                    <button type="submit" class="btn btn-warning">
                                        <i class="bi bi-pause-circle me-1"></i> Deactivate Department Instead
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const presetGmail = document.getElementById('presetGmail');
    const presetOutlook = document.getElementById('presetOutlook');
    const presetCpanel = document.getElementById('presetCpanel');
    const presetSendGrid = document.getElementById('presetSendGrid');
    const presetBrevo = document.getElementById('presetBrevo');
    const presetLocal = document.getElementById('presetLocal');
    const mailHost = document.getElementById('mail_host');
    const mailPort = document.getElementById('mail_port');
    const mailEncryption = document.getElementById('mail_encryption');
    const presetHint = document.getElementById('presetHint');
    const togglePass = document.getElementById('toggleMailPassword');
    const mailPass = document.getElementById('mail_password');
    const passwordHelp = document.getElementById('passwordHelpText');

    if (presetGmail) {
        presetGmail.addEventListener('click', function() {
            if (mailHost) mailHost.value = 'smtp.gmail.com';
            if (mailPort) mailPort.value = '587';
            if (mailEncryption) mailEncryption.value = 'tls';
            if (passwordHelp) passwordHelp.innerHTML = 'For Gmail: Enable 2-Step Verification in Google Account &rarr; Generate a 16-character <strong>App Password</strong>.';
            if (presetHint) presetHint.innerHTML = '<span class="text-primary fw-semibold"><i class="bi bi-check-circle me-1"></i> Google Gmail preset applied.</span> Use your full Gmail address and 16-character App Password.';
        });
    }

    if (presetOutlook) {
        presetOutlook.addEventListener('click', function() {
            if (mailHost) mailHost.value = 'smtp.office365.com';
            if (mailPort) mailPort.value = '587';
            if (mailEncryption) mailEncryption.value = 'tls';
            if (passwordHelp) passwordHelp.innerHTML = 'Enter your standard Outlook or Microsoft 365 account password.';
            if (presetHint) presetHint.innerHTML = '<span class="text-primary fw-semibold"><i class="bi bi-check-circle me-1"></i> Microsoft Outlook preset applied.</span> Enter your Microsoft 365 or Outlook email and password.';
        });
    }

    if (presetCpanel) {
        presetCpanel.addEventListener('click', function() {
            const domain = window.location.hostname.replace(/^www\./, '');
            if (mailHost) mailHost.value = 'mail.' + domain;
            if (mailPort) mailPort.value = '465';
            if (mailEncryption) mailEncryption.value = 'ssl';
            if (passwordHelp) passwordHelp.innerHTML = 'Enter the password for your cPanel email account.';
            if (presetHint) presetHint.innerHTML = '<span class="text-primary fw-semibold"><i class="bi bi-check-circle me-1"></i> cPanel / Custom Domain preset applied.</span> Enter your cPanel email address and password.';
        });
    }

    if (presetSendGrid) {
        presetSendGrid.addEventListener('click', function() {
            if (mailHost) mailHost.value = 'smtp.sendgrid.net';
            if (mailPort) mailPort.value = '587';
            if (mailEncryption) mailEncryption.value = 'tls';
            const userField = document.getElementById('mail_username');
            if (userField && !userField.value) userField.value = 'apikey';
            if (passwordHelp) passwordHelp.innerHTML = 'For SendGrid: Username is always <code>apikey</code> and Password is your SendGrid API Key (starts with <code>SG.</code>).';
            if (presetHint) presetHint.innerHTML = '<span class="text-primary fw-semibold"><i class="bi bi-check-circle me-1"></i> SendGrid preset applied.</span> Set Username to <code>apikey</code> and enter your SendGrid API key as password.';
        });
    }

    if (presetBrevo) {
        presetBrevo.addEventListener('click', function() {
            if (mailHost) mailHost.value = 'smtp-relay.brevo.com';
            if (mailPort) mailPort.value = '587';
            if (mailEncryption) mailEncryption.value = 'tls';
            if (passwordHelp) passwordHelp.innerHTML = 'For Brevo: Enter your Brevo account email as Username and your Brevo SMTP Master Key as Password.';
            if (presetHint) presetHint.innerHTML = '<span class="text-primary fw-semibold"><i class="bi bi-check-circle me-1"></i> Brevo preset applied.</span> Enter your Brevo account email and SMTP key.';
        });
    }

    if (presetLocal) {
        presetLocal.addEventListener('click', function() {
            if (mailHost) mailHost.value = '127.0.0.1';
            if (mailPort) mailPort.value = '1025';
            if (mailEncryption) mailEncryption.value = 'null';
            if (passwordHelp) passwordHelp.innerHTML = 'No password needed for local test capture servers.';
            if (presetHint) presetHint.innerHTML = '<span class="text-primary fw-semibold"><i class="bi bi-check-circle me-1"></i> Localhost preset applied.</span> Works with local test mailers (Mailpit, Papercut, MailHog).';
        });
    }

    // -------------------------------------------------------------------------
    // Chat Retention & Message Deletion Live Preview and Confirmation Handlers
    // -------------------------------------------------------------------------
    const chatEnabledToggle = document.getElementById('chat_retention_enabled_toggle');
    const chatGroupDays = document.getElementById('chat_retention_group_days');
    const chatSupervisorDays = document.getElementById('chat_retention_supervisor_days');
    const btnRefreshChatPreview = document.getElementById('btnRefreshChatPreview');
    const previewGroupCount = document.getElementById('previewGroupCount');
    const previewSupervisorCount = document.getElementById('previewSupervisorCount');
    const previewAttachmentCount = document.getElementById('previewAttachmentCount');
    const previewOldestDate = document.getElementById('previewOldestDate');
    const btnOpenSaveRetentionModal = document.getElementById('btnOpenSaveRetentionModal');
    const btnSubmitRetentionForm = document.getElementById('btnSubmitRetentionForm');
    const chatRetentionForm = document.getElementById('chatRetentionForm');
    const modalConfirmEnabledStatus = document.getElementById('modalConfirmEnabledStatus');
    const modalConfirmGroupDays = document.getElementById('modalConfirmGroupDays');
    const modalConfirmSupervisorDays = document.getElementById('modalConfirmSupervisorDays');
    const modalConfirmEligibleCount = document.getElementById('modalConfirmEligibleCount');

    let cachedEligibleCount = <?php echo (int)($chatRetentionPreview['total_expired_messages'] ?? 0); ?>;
    let previewDebounceTimer = null;

    function fetchRetentionPreview() {
        if (!chatGroupDays || !chatSupervisorDays) return;

        const csrfTokenEl = document.querySelector('#chatRetentionForm input[name="csrf_token"]');
        const csrfToken = csrfTokenEl ? csrfTokenEl.value : '';

        const postData = {
            group_days: chatGroupDays.value,
            supervisor_days: chatSupervisorDays.value,
            enabled: (chatEnabledToggle && chatEnabledToggle.checked) ? 1 : 0
        };

        if (btnRefreshChatPreview) {
            btnRefreshChatPreview.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Calculating...';
            btnRefreshChatPreview.disabled = true;
        }

        fetch('<?php echo $baseUrl; ?>/admin/settings/chat-retention/preview', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(postData)
        })
        .then(response => response.json())
        .then(data => {
            if (data && data.success && data.preview) {
                const p = data.preview;
                if (previewGroupCount) previewGroupCount.textContent = p.expired_group_messages ?? 0;
                if (previewSupervisorCount) previewSupervisorCount.textContent = p.expired_supervisor_messages ?? 0;
                if (previewAttachmentCount) previewAttachmentCount.textContent = p.affected_attachments ?? 0;
                if (previewOldestDate) {
                    const dateText = p.oldest_eligible_date_formatted || 'None';
                    previewOldestDate.textContent = dateText;
                    previewOldestDate.setAttribute('title', dateText);
                }
                cachedEligibleCount = (p.expired_group_messages || 0) + (p.expired_supervisor_messages || 0);
            }
        })
        .catch(err => {
            console.error('Error fetching chat retention preview:', err);
        })
        .finally(() => {
            if (btnRefreshChatPreview) {
                btnRefreshChatPreview.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i> Recalculate';
                btnRefreshChatPreview.disabled = false;
            }
        });
    }

    function debouncedPreview() {
        clearTimeout(previewDebounceTimer);
        previewDebounceTimer = setTimeout(fetchRetentionPreview, 350);
    }

    if (chatGroupDays) chatGroupDays.addEventListener('change', debouncedPreview);
    if (chatSupervisorDays) chatSupervisorDays.addEventListener('change', debouncedPreview);
    if (chatEnabledToggle) chatEnabledToggle.addEventListener('change', debouncedPreview);
    if (btnRefreshChatPreview) btnRefreshChatPreview.addEventListener('click', fetchRetentionPreview);

    if (btnOpenSaveRetentionModal) {
        btnOpenSaveRetentionModal.addEventListener('click', async function() {
            const isEnabled = chatEnabledToggle && chatEnabledToggle.checked;
            const msg = isEnabled
                ? 'Are you sure you want to update the automated chat retention policy? Messages older than the selected retention durations will be permanently deleted during scheduled maintenance.'
                : 'Are you sure you want to save the chat retention settings? Auto-deletion is currently disabled.';
            const confirmed = await window.showGradTrackConfirm({
                title: 'Update Retention Policy',
                message: msg,
                confirmText: 'Save Policy',
                type: isEnabled ? 'warning' : 'primary'
            });
            if (confirmed) {
                if (chatRetentionForm) {
                    btnOpenSaveRetentionModal.disabled = true;
                    btnOpenSaveRetentionModal.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...';
                    chatRetentionForm.submit();
                }
            }
        });
    }

    // Website Branding: Live Logo File Preview & Header Navbar Synchronization
    const websiteLogoInput = document.getElementById('website_logo');
    const newLogoPreviewContainer = document.getElementById('newLogoPreviewContainer');
    const newLogoPreviewImg = document.getElementById('newLogoPreviewImg');
    const newLogoFileInfo = document.getElementById('newLogoFileInfo');
    const mainNavbarBrand = document.getElementById('mainNavbarBrand');
    const logoUploadForm = document.getElementById('logoUploadForm');
    const btnSaveLogo = document.getElementById('btnSaveLogo');
    let originalNavbarBrandHtml = mainNavbarBrand ? mainNavbarBrand.innerHTML : '';

    if (websiteLogoInput) {
        websiteLogoInput.addEventListener('change', function() {
            const file = this.files && this.files[0];
            if (!file) {
                if (newLogoPreviewContainer) newLogoPreviewContainer.style.display = 'none';
                if (mainNavbarBrand && originalNavbarBrandHtml) {
                    mainNavbarBrand.innerHTML = originalNavbarBrandHtml;
                }
                return;
            }

            // Client-side format validation
            const validTypes = ['image/png', 'image/jpeg', 'image/webp'];
            if (!validTypes.includes(file.type)) {
                window.showGradTrackToast('Please select a valid image file (PNG, JPG/JPEG, or WebP).', 'warning');
                this.value = '';
                if (newLogoPreviewContainer) newLogoPreviewContainer.style.display = 'none';
                if (mainNavbarBrand && originalNavbarBrandHtml) {
                    mainNavbarBrand.innerHTML = originalNavbarBrandHtml;
                }
                return;
            }

            // Client-side size validation (2 MB)
            if (file.size > 2 * 1024 * 1024) {
                window.showGradTrackToast('The selected file exceeds the 2 MB maximum size limit.', 'error');
                this.value = '';
                if (newLogoPreviewContainer) newLogoPreviewContainer.style.display = 'none';
                if (mainNavbarBrand && originalNavbarBrandHtml) {
                    mainNavbarBrand.innerHTML = originalNavbarBrandHtml;
                }
                return;
            }

            const reader = new FileReader();
            reader.onload = function(evt) {
                if (newLogoPreviewImg) newLogoPreviewImg.src = evt.target.result;
                if (newLogoFileInfo) {
                    const sizeKb = (file.size / 1024).toFixed(1);
                    newLogoFileInfo.textContent = `${file.name} (${sizeKb} KB)`;
                }
                if (newLogoPreviewContainer) newLogoPreviewContainer.style.display = 'block';

                // Immediately update header navbar brand: show ONLY the chosen image with ZERO name "GradTrack" in header
                if (mainNavbarBrand) {
                    mainNavbarBrand.innerHTML = '<img src="' + evt.target.result + '" alt="Website Logo" class="brand-logo-img" style="height: 38px; max-height: 38px; width: auto; max-width: 220px; object-fit: contain; display: block;">';
                }
            };
            reader.readAsDataURL(file);
        });
    }

    // AJAX Logo Form Submission with Immediate Feedback
    if (logoUploadForm && btnSaveLogo) {
        logoUploadForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const file = websiteLogoInput && websiteLogoInput.files && websiteLogoInput.files[0];
            if (!file) {
                window.showGradTrackToast('Please select a logo image first.', 'warning');
                return;
            }

            btnSaveLogo.disabled = true;
            btnSaveLogo.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving Logo...';

            const formData = new FormData(logoUploadForm);

            fetch(logoUploadForm.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(res => res.json().catch(() => null))
            .then(data => {
                if (data && data.success) {
                    // Update header navbar brand with saved URL
                    const logoUrl = data.logo_url || (newLogoPreviewImg ? newLogoPreviewImg.src : '');
                    if (mainNavbarBrand && logoUrl) {
                        mainNavbarBrand.innerHTML = '<img src="' + logoUrl + '" alt="Website Logo" class="brand-logo-img" style="height: 38px; max-height: 38px; width: auto; max-width: 220px; object-fit: contain; display: block;">';
                        originalNavbarBrandHtml = mainNavbarBrand.innerHTML;
                    }

                    // Reload page to refresh all server previews and CSRF tokens cleanly
                    window.location.reload();
                } else {
                    const errMsg = (data && data.message) ? data.message : 'Failed to save logo. Please try again.';
                    window.showGradTrackToast(errMsg, 'info');
                    btnSaveLogo.disabled = false;
                    btnSaveLogo.innerHTML = '<i class="bi bi-upload me-1"></i> Save Logo';
                }
            })
            .catch(err => {
                console.warn('AJAX upload error, falling back to standard submit:', err);
                // Fallback to standard form submission
                logoUploadForm.submit();
            });
        });
    }
});
</script>
