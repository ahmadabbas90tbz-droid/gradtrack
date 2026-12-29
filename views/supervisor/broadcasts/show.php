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
$isMeetingNotice = (($broadcast['announcement_type'] ?? 'normal') === 'meeting' && !empty($broadcast['meeting_id']));
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-11">
        <!-- Top Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/broadcasts'); ?>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($broadcast['subject'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <?php if ($isMeetingNotice): ?>
                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Meeting Announcement</span>
                    <?php endif; ?>
                </div>
                <p class="text-secondary small mb-0">Dispatched on <?php echo date('F d, Y · h:i A', strtotime($broadcast['created_at'])); ?></p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if ($isMeetingNotice): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . (int)$broadcast['meeting_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm px-3 shadow-sm">
                        <i class="bi bi-camera-video me-1"></i> Open Meeting
                    </a>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-megaphone-fill me-1"></i> New Announcement
                </a>
            </div>
        </div>
        <!-- KPI Metric Cards -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon blue flex-shrink-0">
                        <i class="bi bi-people-fill fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value"><?php echo $recips; ?></div>
                        <div class="metric-label text-truncate">Total Recipients</div>
                        <small class="text-muted d-block mt-1 text-truncate">Targeted FYP Students</small>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon green flex-shrink-0">
                        <i class="bi bi-check2-all fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value text-success"><?php echo $deliv; ?></div>
                        <div class="metric-label text-truncate">Delivered</div>
                        <small class="text-muted d-block mt-1 text-truncate"><?php echo $delivPercent; ?>% confirmed</small>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon amber flex-shrink-0">
                        <i class="bi bi-eye-fill fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value text-primary"><?php echo $read; ?></div>
                        <div class="metric-label text-truncate">Read / Seen</div>
                        <small class="text-muted d-block mt-1 text-truncate"><?php echo $readPercent; ?>% opened</small>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon purple flex-shrink-0">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value <?php echo $pend > 0 ? 'text-warning' : 'text-muted'; ?>"><?php echo $pend; ?></div>
                        <div class="metric-label text-truncate">Pending Delivery</div>
                        <small class="text-muted d-block mt-1 text-truncate">Awaiting browser sync</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Announcement Details Card -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4 bg-light border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-text-fill text-primary fs-5"></i>
                    <span class="fw-bold text-dark">Announcement Content</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($broadcast['scope_type'] === 'all_classes'): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            <i class="bi bi-globe me-1"></i> Scope: All Supervised Classes
                        </span>
                    <?php elseif ($broadcast['scope_type'] === 'selected_groups'): ?>
                        <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle">
                            <i class="bi bi-people me-1"></i> Scope: Selected Groups
                        </span>
                    <?php elseif ($broadcast['scope_type'] === 'selected_solo'): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                            <i class="bi bi-person me-1"></i> Scope: Selected Solo Students
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                            <i class="bi bi-mortarboard me-1"></i> Class: <?php echo htmlspecialchars($broadcast['class_name'] ?? 'Specific Class', ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    <?php endif; ?>
                    <span class="badge bg-light text-muted border">
                        <i class="bi bi-shield-lock me-1"></i> One-Way Announcement
                    </span>
                </div>
            </div>

            <div class="p-4">
                <div class="mb-3">
                    <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($broadcast['subject'], ENT_QUOTES, 'UTF-8'); ?></h5>
                    <div class="small text-muted">
                        Published by <strong><?php echo htmlspecialchars($broadcast['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong> &bull; <?php echo date('M d, Y · h:i A', strtotime($broadcast['created_at'])); ?>
                    </div>
                </div>

                <div class="p-3 rounded-3 bg-light border text-dark" style="white-space: pre-line; line-height: 1.7; font-size: 0.98rem;">
                    <?php echo htmlspecialchars($broadcast['message'], ENT_QUOTES, 'UTF-8'); ?>
                </div>

                <!-- Delivery Progress Bar -->
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center small text-muted mb-2">
                        <span><strong>Delivery Status Overview:</strong> <?php echo $deliv; ?> of <?php echo $recips; ?> Delivered &bull; <?php echo $read; ?> Opened</span>
                        <span><?php echo $readPercent; ?>% Read Rate</span>
                    </div>
                    <div class="progress" style="height: 10px;">
                        <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $readPercent; ?>%" title="Read / Opened" aria-valuenow="<?php echo $readPercent; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo max(0, $delivPercent - $readPercent); ?>%" title="Delivered (Unopened)" aria-valuenow="<?php echo max(0, $delivPercent - $readPercent); ?>" aria-valuemin="0" aria-valuemax="100"></div>
                        <div class="progress-bar bg-warning" role="progressbar" style="width: <?php echo max(0, 100 - $delivPercent); ?>%" title="Pending Delivery" aria-valuenow="<?php echo max(0, 100 - $delivPercent); ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <div class="d-flex justify-content-center gap-4 mt-2 small text-muted" style="font-size: 0.8rem;">
                        <span><span class="badge bg-primary rounded-circle p-1 me-1"> </span> Read / Seen (<?php echo $read; ?>)</span>
                        <span><span class="badge bg-success rounded-circle p-1 me-1"> </span> Delivered (<?php echo $deliv - $read; ?>)</span>
                        <span><span class="badge bg-warning rounded-circle p-1 me-1"> </span> Pending (<?php echo $pend; ?>)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recipient Delivery & Read Log -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4 bg-light border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-people-fill text-primary fs-5"></i>
                    <span class="fw-bold text-dark">Recipient Delivery &amp; Read Acknowledgements</span>
                    <span class="badge bg-light text-secondary border ms-1"><?php echo count($recipientList); ?> Students</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="small text-muted">
                        <i class="bi bi-clock-history me-1"></i> Timestamps recorded in real-time
                    </div>
                    <?php echo gt_table_columns_btn('supervisor_broadcast_recipients', [], ['compact' => true]); ?>
                </div>
            </div>

            <?php if (empty($recipientList)): ?>
                <div class="text-center py-4 text-muted">
                    No recipient records found for this announcement.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_broadcast_recipients">
                        <thead class="table-light small text-uppercase text-secondary">
                            <tr>
                                <th class="ps-4" data-gt-col="leader">Student &amp; Role</th>
                                <th data-gt-col="fyp_group">Group / Solo Project</th>
                                <th data-gt-col="class">Class</th>
                                <th data-gt-col="status">Status</th>
                                <th data-gt-col="delivered_at">Delivered At</th>
                                <th data-gt-col="read_at">Read / Seen At</th>
                            </tr>
                        </thead>
                        <tbody class="border-top-0">
                            <?php foreach ($recipientList as $recip): ?>
                                <?php $rRole = $recip['role_label'] ?? 'Student'; ?>
                                <tr>
                                    <td class="ps-4" data-gt-col="leader">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($recip['student_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="badge bg-light text-secondary border" style="font-size:0.7rem;"><?php echo htmlspecialchars($rRole, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($recip['roll_no'] ?: $rRole, ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($recip['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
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
                                    <td class="small" data-gt-col="delivered_at">
                                        <?php if (!empty($recip['delivered_at'])): ?>
                                            <div class="fw-semibold text-dark"><?php echo date('M d, Y', strtotime($recip['delivered_at'])); ?></div>
                                            <div class="text-muted"><?php echo date('h:i:s A', strtotime($recip['delivered_at'])); ?></div>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Pending fetch</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small" data-gt-col="read_at">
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
