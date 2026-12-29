<?php
use App\Core\Auth;
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');

$totalBroadcasts = count($broadcasts);
$totalRecipients = array_sum(array_column($broadcasts, 'total_recipients'));
$totalDelivered = array_sum(array_column($broadcasts, 'delivered_count'));
$totalRead = array_sum(array_column($broadcasts, 'read_count'));
$totalPending = array_sum(array_column($broadcasts, 'pending_count'));
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-11">
        <!-- Top Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/communication'); ?>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-0">Supervisor Broadcasts &amp; Announcements</h3>
                <p class="text-secondary small mb-0">Compose and dispatch official one-way announcements to Group Leaders, Group Members, and Solo Students across your authorized classes.</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm fw-semibold">
                    <i class="bi bi-camera-video me-1"></i> Meetings
                </a>
                <?php if ($is_primary_supervisor): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                        <i class="bi bi-megaphone-fill me-1"></i> Create New Announcement
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$is_primary_supervisor): ?>
            <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center gap-3 mb-4">
                <i class="bi bi-exclamation-triangle-fill fs-3 text-warning"></i>
                <div>
                    <strong>Announcement Authorization Notice:</strong>
                    Announcement publishing is reserved for active Primary Supervisors and Co-Supervisors explicitly granted the <em>Publish Announcements</em> permission on their classes.
                </div>
            </div>
        <?php endif; ?>

        <!-- KPI Metrics Strip -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon blue flex-shrink-0">
                        <i class="bi bi-megaphone-fill fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value"><?php echo $totalBroadcasts; ?></div>
                        <div class="metric-label text-truncate">Announcements Sent</div>
                        <small class="text-muted d-block mt-1 text-truncate">Normal &amp; meeting notices</small>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon purple flex-shrink-0">
                        <i class="bi bi-people-fill fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value"><?php echo $totalRecipients; ?></div>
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
                        <div class="metric-value text-success"><?php echo $totalDelivered; ?></div>
                        <div class="metric-label text-truncate">Delivered</div>
                        <small class="text-muted d-block mt-1 text-truncate">
                            <?php echo $totalRecipients > 0 ? round(($totalDelivered / $totalRecipients) * 100) . '% delivery rate' : 'No deliveries yet'; ?>
                        </small>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="metric-card border shadow-sm h-100">
                    <div class="metric-icon amber flex-shrink-0">
                        <i class="bi bi-eye-fill fs-4"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="metric-value text-primary"><?php echo $totalRead; ?></div>
                        <div class="metric-label text-truncate">Read / Seen</div>
                        <small class="text-muted d-block mt-1 text-truncate">
                            <?php echo $totalRecipients > 0 ? round(($totalRead / $totalRecipients) * 100) . '% read rate' : 'No reads yet'; ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Broadcast History Card -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden mb-4">
            <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-primary fs-5"></i>
                    <span class="fw-bold text-dark">Announcement History</span>
                    <span class="badge bg-light text-secondary border ms-1"><?php echo $totalBroadcasts; ?> Total</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="small text-muted">
                        <i class="bi bi-shield-check text-success me-1"></i> Delivery &amp; Read Status Tracked Live
                    </span>
                    <?php echo gt_table_columns_btn('supervisor_broadcasts', [], ['compact' => true]); ?>
                </div>
            </div>

            <?php if (empty($broadcasts)): ?>
                <div class="text-center py-5">
                    <div class="d-inline-flex align-items-center justify-content-center bg-light text-muted rounded-circle mb-3" style="width: 64px; height: 64px;">
                        <i class="bi bi-megaphone fs-2"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">No Announcements Dispatched Yet</h6>
                    <p class="text-muted small mb-3">When you publish announcements to your classes, groups, or Solo Students, detailed delivery and read receipts will appear here.</p>
                    <?php if ($is_primary_supervisor): ?>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3">
                            <i class="bi bi-megaphone-fill me-1"></i> Compose First Announcement
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_broadcasts">
                        <thead class="table-light small text-uppercase text-secondary">
                            <tr>
                                <th class="ps-4" data-gt-col="subject">Announcement Subject</th>
                                <th data-gt-col="scope">Audience Scope</th>
                                <th data-gt-col="sent_at">Sent Date &amp; Time</th>
                                <th class="text-center" data-gt-col="recipients">Recipients</th>
                                <th data-gt-col="delivery_status">Delivery Status</th>
                                <th data-gt-col="read_seen">Read / Seen</th>
                                <th class="text-end pe-4" data-gt-col="actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="border-top-0">
                            <?php foreach ($broadcasts as $bc): ?>
                                <?php
                                $bcId = (int)$bc['id'];
                                $recips = (int)$bc['total_recipients'];
                                $deliv = (int)($bc['delivered_count'] ?? 0);
                                $read = (int)($bc['read_count'] ?? 0);
                                $pend = (int)($bc['pending_count'] ?? 0);
                                $isMeetingNotice = (($bc['announcement_type'] ?? 'normal') === 'meeting' && !empty($bc['meeting_id']));

                                $delivPercent = $recips > 0 ? round(($deliv / $recips) * 100) : 0;
                                $readPercent = $recips > 0 ? round(($read / $recips) * 100) : 0;
                                ?>
                                <tr>
                                    <td class="ps-4" data-gt-col="subject">
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <span class="fw-bold text-dark"><?php echo htmlspecialchars($bc['subject'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php if ($isMeetingNotice): ?>
                                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                                    <i class="bi bi-camera-video me-1"></i> Meeting
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-muted small text-truncate" style="max-width: 320px;">
                                            <?php echo htmlspecialchars(mb_substr($bc['message'], 0, 90) . (mb_strlen($bc['message']) > 90 ? '...' : ''), ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td data-gt-col="scope">
                                        <?php if ($bc['scope_type'] === 'all_classes'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                <i class="bi bi-globe me-1"></i> All Assigned Classes
                                            </span>
                                        <?php elseif ($bc['scope_type'] === 'selected_groups'): ?>
                                            <span class="badge bg-indigo-subtle text-indigo border border-indigo-subtle">
                                                <i class="bi bi-people me-1"></i> Selected Groups
                                            </span>
                                        <?php elseif ($bc['scope_type'] === 'selected_solo'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                <i class="bi bi-person me-1"></i> Selected Solo Students
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                                                <i class="bi bi-mortarboard me-1"></i> <?php echo htmlspecialchars($bc['class_name'] ?? 'Specific Class', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-gt-col="sent_at">
                                        <div class="small fw-semibold text-dark">
                                            <?php echo date('M d, Y', strtotime($bc['created_at'])); ?>
                                        </div>
                                        <div class="text-muted small">
                                            <?php echo date('h:i A', strtotime($bc['created_at'])); ?>
                                        </div>
                                    </td>
                                    <td class="text-center" data-gt-col="recipients">
                                        <span class="badge bg-dark rounded-pill px-3 py-1"><?php echo $recips; ?></span>
                                    </td>
                                    <td data-gt-col="delivery_status">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 6px; width: 80px;">
                                                <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $delivPercent; ?>%" aria-valuenow="<?php echo $delivPercent; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <span class="small fw-semibold text-dark"><?php echo $deliv; ?>/<?php echo $recips; ?></span>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            <?php if ($pend > 0): ?>
                                                <span class="text-warning fw-semibold"><?php echo $pend; ?> pending delivery</span>
                                            <?php else: ?>
                                                <span class="text-success"><i class="bi bi-check2"></i> All delivered</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-gt-col="read_seen">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 6px; width: 80px;">
                                                <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $readPercent; ?>%" aria-valuenow="<?php echo $readPercent; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <span class="small fw-semibold text-primary"><?php echo $read; ?>/<?php echo $recips; ?></span>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            <?php echo $readPercent; ?>% opened
                                        </div>
                                    </td>
                                    <td class="text-end pe-4" data-gt-col="actions">
                                        <div class="d-inline-flex gap-1">
                                            <?php if ($isMeetingNotice): ?>
                                                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . (int)$bc['meeting_id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm">
                                                    <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Meeting
                                                </a>
                                            <?php endif; ?>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts/' . $bcId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm">
                                                <i class="bi bi-eye me-1" aria-hidden="true"></i>View Details &rarr;
                                            </a>
                                        </div>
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
