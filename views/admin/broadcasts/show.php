<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');

$recips = (int)$broadcast['total_recipients'];
$deliv = (int)($broadcast['delivered_count'] ?? 0);
$read = (int)($broadcast['read_count'] ?? 0);
$pend = (int)($broadcast['pending_count'] ?? 0);

$delivPercent = $recips > 0 ? round(($deliv / $recips) * 100) : 0;
$readPercent = $recips > 0 ? round(($read / $recips) * 100) : 0;
$recipientList = $broadcast['recipients'] ?? [];
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-11">
        <!-- Top Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/admin/broadcasts'); ?>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($broadcast['subject'], ENT_QUOTES, 'UTF-8'); ?></h3>
                <p class="text-secondary small mb-0">Supervisor: <?php echo htmlspecialchars($broadcast['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?> &bull; Sent on <?php echo date('F d, Y · h:i A', strtotime($broadcast['created_at'])); ?></p>
            </div>
        </div>

        <!-- Metric Cards -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Total Recipients</span>
                        <div class="bg-primary-subtle text-primary p-2 rounded-2">
                            <i class="bi bi-people-fill fs-5"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-dark mt-2"><?php echo $recips; ?></div>
                    <div class="text-secondary small mt-1">Designated Group Leaders</div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Delivered</span>
                        <div class="bg-success-subtle text-success p-2 rounded-2">
                            <i class="bi bi-check2-all fs-5 text-success"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-success mt-2"><?php echo $deliv; ?></div>
                    <div class="text-secondary small mt-1"><?php echo $delivPercent; ?>% delivery confirmation</div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Read / Seen</span>
                        <div class="bg-primary-subtle text-primary p-2 rounded-2">
                            <i class="bi bi-eye-fill fs-5 text-primary"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold text-primary mt-2"><?php echo $read; ?></div>
                    <div class="text-secondary small mt-1"><?php echo $readPercent; ?>% read confirmation</div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card bg-white border rounded-3 p-3 shadow-sm h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small fw-semibold text-uppercase">Pending Delivery</span>
                        <div class="bg-warning-subtle text-warning p-2 rounded-2">
                            <i class="bi bi-hourglass-split fs-5 text-warning"></i>
                        </div>
                    </div>
                    <div class="fs-3 fw-bold <?php echo $pend > 0 ? 'text-warning' : 'text-muted'; ?> mt-2"><?php echo $pend; ?></div>
                    <div class="text-secondary small mt-1">Pending recipient sync</div>
                </div>
            </div>
        </div>

        <!-- Announcement Content Card -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4 bg-light border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-megaphone-fill text-primary fs-5"></i>
                    <span class="fw-bold text-dark">Announcement Content</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($broadcast['scope_type'] === 'all_classes'): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            Scope: All Supervised Classes
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                            Class: <?php echo htmlspecialchars($broadcast['class_name'] ?? 'Specific Class', ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    <?php endif; ?>
                    <span class="badge bg-light text-muted border">Institutional Record</span>
                </div>
            </div>

            <div class="p-4">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <div class="small text-muted">Primary Supervisor</div>
                        <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($broadcast['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="small text-muted"><?php echo htmlspecialchars($broadcast['supervisor_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="col-md-6 mt-3 mt-md-0">
                        <div class="small text-muted">Dispatched Timestamp</div>
                        <div class="fw-bold text-dark fs-6"><?php echo date('M d, Y · h:i:s A', strtotime($broadcast['created_at'])); ?></div>
                        <div class="small text-muted">Scope: <?php echo $broadcast['scope_type'] === 'all_classes' ? 'All Supervised Classes' : htmlspecialchars($broadcast['class_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>

                <div class="p-3 rounded-3 bg-light border text-dark" style="white-space: pre-line; line-height: 1.7; font-size: 0.98rem;">
                    <?php echo htmlspecialchars($broadcast['message'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        </div>

        <!-- Recipient Delivery & Read Log -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4 bg-light border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-people-fill text-primary fs-5"></i>
                    <span class="fw-bold text-dark">Recipient Delivery &amp; Read Acknowledgements</span>
                    <span class="badge bg-light text-secondary border ms-1"><?php echo count($recipientList); ?> Leaders</span>
                </div>
                <?php echo gt_table_columns_btn('admin_broadcast_recipients'); ?>
            </div>

            <?php if (empty($recipientList)): ?>
                <div class="text-center py-4 text-muted">
                    No recipient records logged for this announcement.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="admin_broadcast_recipients">
                        <thead class="table-light small text-uppercase text-secondary">
                            <tr>
                                <th data-gt-col="leader" class="ps-4">Group Leader</th>
                                <th data-gt-col="fyp_group">FYP Group</th>
                                <th data-gt-col="class">Class</th>
                                <th data-gt-col="status">Status</th>
                                <th data-gt-col="delivered_at">Delivered At</th>
                                <th data-gt-col="read_at">Read / Seen At</th>
                            </tr>
                        </thead>
                        <tbody class="border-top-0">
                            <?php foreach ($recipientList as $recip): ?>
                                <tr>
                                    <td data-gt-col="leader" class="ps-4">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($recip['student_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($recip['roll_no'] ?: 'Leader', ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($recip['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="fyp_group">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($recip['group_code'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if (!empty($recip['group_title'])): ?>
                                            <div class="small text-muted text-truncate" style="max-width: 220px;"><?php echo htmlspecialchars($recip['group_title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="class">
                                        <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($recip['class_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td data-gt-col="status">
                                        <?php if ($recip['status'] === 'read'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                                                <i class="bi bi-eye-fill me-1"></i> Read / Seen
                                            </span>
                                        <?php elseif ($recip['status'] === 'delivered'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                <i class="bi bi-check2-all me-1"></i> Delivered
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                                <i class="bi bi-hourglass-split me-1"></i> Sent (Pending)
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="delivered_at" class="small">
                                        <?php if (!empty($recip['delivered_at'])): ?>
                                            <div class="fw-semibold text-dark"><?php echo date('M d, Y', strtotime($recip['delivered_at'])); ?></div>
                                            <div class="text-muted"><?php echo date('h:i:s A', strtotime($recip['delivered_at'])); ?></div>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Pending fetch</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="read_at" class="small">
                                        <?php if (!empty($recip['read_at'])): ?>
                                            <div class="fw-semibold text-primary"><?php echo date('M d, Y', strtotime($recip['read_at'])); ?></div>
                                            <div class="text-muted"><?php echo date('h:i:s A', strtotime($recip['read_at'])); ?></div>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Not read yet</span>
                                        <?php endif; ?>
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
