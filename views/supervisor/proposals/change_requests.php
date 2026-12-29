<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row g-4 py-3 justify-content-center">
    <div class="col-12 col-xl-11">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/proposals'); ?>
        </div>
        <div class="mb-3">
            <h2 class="fw-bold text-dark mb-0">Pending Proposal Change Requests</h2>
            <p class="text-secondary small mb-0">Review student amendment requests for approved proposals.</p>
        </div>

        <div class="card border-0 shadow-sm rounded-3 bg-white overflow-hidden">
            <div class="card-header bg-warning-subtle text-dark border-bottom p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="fw-bold mb-0">Requests Awaiting Review (<?php echo count($changeRequests); ?>)</h5>
                <?php echo gt_table_columns_btn('supervisor_proposal_change_requests', [], ['compact' => true]); ?>
            </div>

            <?php if (empty($changeRequests)): ?>
                <div class="p-5 text-center text-muted">
                    <i class="bi bi-check2-circle fs-1 text-success d-block mb-2"></i>
                    <h5 class="fw-bold text-dark">No Pending Change Requests</h5>
                    <p class="small mb-0">None of your supervised FYP groups currently have pending proposal change requests.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-gt-table="supervisor_proposal_change_requests">
                        <thead class="table-light small text-secondary">
                            <tr>
                                <th data-gt-col="class_group">Class &amp; Group</th>
                                <th data-gt-col="leader">Group Leader</th>
                                <th data-gt-col="version_transition">Version Shift</th>
                                <th data-gt-col="reason">Reason for Changes</th>
                                <th data-gt-col="submitted_at">Submitted At</th>
                                <th class="text-end" data-gt-col="actions">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($changeRequests as $pcr): ?>
                                <tr>
                                    <td data-gt-col="class_group">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($pcr['group_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($pcr['class_name'] . ' (' . $pcr['group_code'] . ')', ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="leader">
                                        <div class="fw-semibold text-dark"><?php echo htmlspecialchars($pcr['leader_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="small text-muted"><?php echo htmlspecialchars($pcr['leader_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </td>
                                    <td data-gt-col="version_transition">
                                        <span class="badge bg-success-subtle text-success border">v<?php echo (int)$pcr['current_version_no']; ?> (Approved)</span>
                                        <i class="bi bi-arrow-right mx-1 text-muted"></i>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border">v<?php echo (int)$pcr['proposed_version_no']; ?> (Proposed)</span>
                                    </td>
                                    <td class="small" style="max-width: 300px;" data-gt-col="reason">
                                        <div class="text-truncate" title="<?php echo htmlspecialchars($pcr['change_reason'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($pcr['change_reason'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>
                                    <td class="small text-secondary" data-gt-col="submitted_at">
                                        <?php echo date('M d, Y h:i A', strtotime($pcr['created_at'])); ?>
                                    </td>
                                    <td class="text-end" data-gt-col="actions">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/proposals/change-requests/' . (int)$pcr['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-warning btn-sm text-dark fw-semibold shadow-sm">
                                            <i class="bi bi-layout-split me-1"></i> Review Changes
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
