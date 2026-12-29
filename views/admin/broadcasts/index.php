<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');

$totalBroadcasts = count($broadcasts);
$totalRecipients = array_sum(array_column($broadcasts, 'total_recipients'));
$totalDelivered = array_sum(array_column($broadcasts, 'delivered_count'));
$totalRead = array_sum(array_column($broadcasts, 'read_count'));
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-11">
        <!-- Top Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/admin/academics'); ?>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-0">Supervisor Broadcast Oversight</h3>
                <p class="text-secondary small mb-0">Institution-wide audit of official announcements published by faculty Primary Supervisors to FYP Group Leaders.</p>
            </div>
        </div>

        <!-- KPI Strip -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Total Broadcasts</span>
                        <div class="bg-primary-subtle text-primary p-2 rounded-2">
                            <i class="bi bi-megaphone-fill fs-5"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-dark mt-2"><?php echo $totalBroadcasts; ?></div>
                    <div class="text-secondary small mt-1">Across all academic departments</div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Targeted Leaders</span>
                        <div class="bg-info-subtle text-info-emphasis p-2 rounded-2">
                            <i class="bi bi-people-fill fs-5 text-info"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-dark mt-2"><?php echo $totalRecipients; ?></div>
                    <div class="text-secondary small mt-1">Group Leaders total reached</div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Overall Delivered</span>
                        <div class="bg-success-subtle text-success p-2 rounded-2">
                            <i class="bi bi-check2-all fs-5 text-success"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-success mt-2"><?php echo $totalDelivered; ?></div>
                    <div class="text-secondary small mt-1">
                        <?php echo $totalRecipients > 0 ? round(($totalDelivered / $totalRecipients) * 100) . '% delivery rate' : 'N/A'; ?>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Overall Read</span>
                        <div class="bg-primary-subtle text-primary p-2 rounded-2">
                            <i class="bi bi-eye-fill fs-5 text-primary"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-primary mt-2"><?php echo $totalRead; ?></div>
                    <div class="text-secondary small mt-1">
                        <?php echo $totalRecipients > 0 ? round(($totalRead / $totalRecipients) * 100) . '% student read rate' : 'N/A'; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Institutional Broadcasts Table -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4 bg-light border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-shield-lock-fill text-primary fs-5"></i>
                    <span class="fw-bold text-dark">University Announcement Records</span>
                    <span class="badge bg-light text-secondary border ms-1"><?php echo $totalBroadcasts; ?> Total</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php echo gt_table_columns_btn('admin_broadcasts'); ?>
                    <div class="small text-muted">
                        <i class="bi bi-archive-fill text-secondary me-1"></i> Permanent Institutional Retention
                    </div>
                </div>
            </div>

            <?php if (empty($broadcasts)): ?>
                <div class="text-center py-5">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-megaphone fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">No Broadcasts Logged in System</h6>
                    <p class="text-muted small mb-0">When faculty Primary Supervisors dispatch announcements to class Group Leaders, they will be tracked here.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="admin_broadcasts">
                        <thead class="table-light small text-uppercase text-secondary">
                            <tr>
                                <th data-gt-col="sender" class="ps-4">Sender Supervisor</th>
                                <th data-gt-col="subject">Announcement Subject</th>
                                <th data-gt-col="scope">Class Scope</th>
                                <th data-gt-col="sent_at">Date &amp; Time</th>
                                <th data-gt-col="recipients" class="text-center">Recipients</th>
                                <th data-gt-col="delivery_rate">Delivery Rate</th>
                                <th data-gt-col="read_rate">Read Rate</th>
                                <th data-gt-col="actions" class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="border-top-0">
                            <?php foreach ($broadcasts as $bc): ?>
                                <?php
                                $bcId = (int)$bc['id'];
                                $recips = (int)$bc['total_recipients'];
                                $deliv = (int)($bc['delivered_count'] ?? 0);
                                $read = (int)($bc['read_count'] ?? 0);
                                $delivPct = $recips > 0 ? round(($deliv / $recips) * 100) : 0;
                                $readPct = $recips > 0 ? round(($read / $recips) * 100) : 0;
                                ?>
                                <tr>
                                    <td data-gt-col="sender" class="ps-4">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($bc['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($bc['supervisor_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="subject">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($bc['subject'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted text-truncate" style="max-width: 250px;">
                                            <?php echo htmlspecialchars(mb_substr($bc['message'], 0, 75) . '...', ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td data-gt-col="scope">
                                        <?php if ($bc['scope_type'] === 'all_classes'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                All Supervised Classes
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                                                <?php echo htmlspecialchars($bc['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="sent_at" class="small">
                                        <div class="fw-semibold text-dark"><?php echo date('M d, Y', strtotime($bc['created_at'])); ?></div>
                                        <div class="text-muted"><?php echo date('h:i A', strtotime($bc['created_at'])); ?></div>
                                    </td>
                                    <td data-gt-col="recipients" class="text-center">
                                        <span class="badge bg-dark rounded-pill px-3 py-1"><?php echo $recips; ?></span>
                                    </td>
                                    <td data-gt-col="delivery_rate">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 6px; width: 70px;">
                                                <div class="progress-bar bg-success" style="width: <?php echo $delivPct; ?>%"></div>
                                            </div>
                                            <span class="small fw-semibold text-dark"><?php echo $delivPct; ?>%</span>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?php echo $deliv; ?> of <?php echo $recips; ?></div>
                                    </td>
                                    <td data-gt-col="read_rate">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 6px; width: 70px;">
                                                <div class="progress-bar bg-primary" style="width: <?php echo $readPct; ?>%"></div>
                                            </div>
                                            <span class="small fw-semibold text-primary"><?php echo $readPct; ?>%</span>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?php echo $read; ?> of <?php echo $recips; ?></div>
                                    </td>
                                    <td data-gt-col="actions" class="text-end pe-4">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/admin/broadcasts/' . $bcId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3">
                                            <i class="bi bi-journal-text me-1" aria-hidden="true"></i>Audit Details &rarr;
                                        </a>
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
