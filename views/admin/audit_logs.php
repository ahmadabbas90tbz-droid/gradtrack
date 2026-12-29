<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">Institutional Audit Log Dashboard</h2>
        <p class="text-secondary small mb-0">Immutable system ledger recording authentication events, supervisory actions, status updates, and administrative changes</p>
    </div>
    <div class="d-flex gap-2">
        <?php echo smart_back_button($baseUrl . '/admin/dashboard'); ?>
    </div>
</div>

<!-- Search & Multi-Filter Bar -->
<div class="gt-card p-3 mb-4 bg-light border shadow-sm">
    <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/admin/audit-logs', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-end">
        <div class="col-md-3 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Keyword Search</label>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Action, email, name, summary..." value="<?php echo htmlspecialchars($filters['search'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="col-md-2 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">Activity Type</label>
            <select name="action" class="form-select form-select-sm">
                <option value="">All Activities</option>
                <?php foreach ($activityTypes as $act): ?>
                    <option value="<?php echo htmlspecialchars($act['action'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($filters['action'] ?? '') === $act['action']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(ucwords(str_replace(['_', '.'], ' ', $act['action'])), ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">User Role</label>
            <select name="role" class="form-select form-select-sm">
                <option value="">All Roles</option>
                <option value="admin" <?php echo (($filters['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Administrator</option>
                <option value="supervisor" <?php echo (($filters['role'] ?? '') === 'supervisor') ? 'selected' : ''; ?>>Faculty Supervisor</option>
                <option value="student" <?php echo (($filters['role'] ?? '') === 'student') ? 'selected' : ''; ?>>Student</option>
            </select>
        </div>
        <div class="col-md-2 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">From Date</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['date_from'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="col-md-2 col-sm-6">
            <label class="form-label small fw-semibold text-secondary mb-1">To Date</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['date_to'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="col-md-1 col-sm-6 d-flex gap-1">
            <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Apply Filters">
                <i class="bi bi-funnel"></i>
            </button>
            <a href="<?php echo htmlspecialchars($baseUrl . '/admin/audit-logs', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
                <i class="bi bi-arrow-counterclockwise"></i>
            </a>
        </div>
    </form>
</div>

<!-- Audit Log Table -->
<div class="gt-card border shadow-sm bg-white overflow-hidden mb-4">
    <div class="gt-card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 bg-white">
        <span class="fw-bold text-dark">
            <i class="bi bi-shield-check text-primary me-2"></i>System Activity Records (Read-Only)
        </span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php echo gt_table_columns_btn('admin_audit_logs'); ?>
            <span class="badge bg-secondary rounded-pill">Total: <?php echo number_format($total); ?> Events</span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table gt-table align-middle mb-0 table-hover" data-gt-table="admin_audit_logs">
            <thead>
                <tr>
                    <th data-gt-col="event_id" style="width: 80px;">Event ID</th>
                    <th data-gt-col="timestamp">Timestamp</th>
                    <th data-gt-col="actor">Actor / User</th>
                    <th data-gt-col="role">Role</th>
                    <th data-gt-col="action">Action</th>
                    <th data-gt-col="subject">Subject</th>
                    <th data-gt-col="ip_address">IP Address</th>
                    <th data-gt-col="details" class="text-end">Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="8" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                            <i class="bi bi-shield-slash fs-2 text-secondary d-block mb-2"></i>
                            No audit log records found matching your search and filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td data-gt-col="event_id" class="font-monospace text-muted small">#<?php echo (int)$log['id']; ?></td>
                            <td data-gt-col="timestamp" class="small text-nowrap">
                                <div><?php echo htmlspecialchars(date('M d, Y', strtotime($log['created_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                                <small class="text-muted font-monospace"><?php echo htmlspecialchars(date('H:i:s', strtotime($log['created_at'])), ENT_QUOTES, 'UTF-8'); ?></small>
                            </td>
                            <td data-gt-col="actor">
                                <?php if (!empty($log['actor_name'])): ?>
                                    <div class="fw-semibold text-dark small"><?php echo htmlspecialchars($log['actor_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <small class="text-muted"><?php echo htmlspecialchars($log['actor_email'], ENT_QUOTES, 'UTF-8'); ?></small>
                                <?php else: ?>
                                    <span class="text-muted fst-italic small">System / Guest</span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="role">
                                <?php if (!empty($log['actor_role'])): ?>
                                    <span class="badge badge-role-<?php echo htmlspecialchars($log['actor_role'], ENT_QUOTES, 'UTF-8'); ?> text-uppercase" style="font-size: 0.7rem;">
                                        <?php echo htmlspecialchars($log['actor_role'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border" style="font-size: 0.7rem;">GUEST</span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="action">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace small">
                                    <?php echo htmlspecialchars($log['action'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td data-gt-col="subject">
                                <span class="small text-dark font-monospace"><?php echo htmlspecialchars($log['subject_type']); ?></span>
                                <?php if (!empty($log['subject_id'])): ?>
                                    <span class="badge bg-light text-secondary border small">#<?php echo (int)$log['subject_id']; ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-gt-col="ip_address" class="font-monospace small text-muted"><?php echo htmlspecialchars($log['ip_address'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td data-gt-col="details" class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-inspect" data-id="<?php echo (int)$log['id']; ?>" data-action="<?php echo htmlspecialchars($log['action'], ENT_QUOTES, 'UTF-8'); ?>" data-summary="<?php echo htmlspecialchars(json_encode($log['safe_summary'], JSON_PRETTY_PRINT), ENT_QUOTES, 'UTF-8'); ?>">
                                    <i class="bi bi-eye"></i> View
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="p-3 bg-light border-top d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span class="small text-muted">
                Showing page <strong><?php echo $page; ?></strong> of <strong><?php echo $totalPages; ?></strong> (<?php echo number_format($total); ?> total logs)
            </span>
            <ul class="pagination pagination-sm mb-0">
                <?php
                $queryParams = $filters;
                $prevPage = max(1, $page - 1);
                $nextPage = min($totalPages, $page + 1);
                $queryParams['page'] = $prevPage;
                $prevUrl = $baseUrl . '/admin/audit-logs?' . http_build_query($queryParams);
                $queryParams['page'] = $nextPage;
                $nextUrl = $baseUrl . '/admin/audit-logs?' . http_build_query($queryParams);
                ?>
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo htmlspecialchars($prevUrl, ENT_QUOTES, 'UTF-8'); ?>">&laquo; Previous</a>
                </li>
                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <?php
                    $queryParams['page'] = $p;
                    $pUrl = $baseUrl . '/admin/audit-logs?' . http_build_query($queryParams);
                    ?>
                    <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                        <a class="page-link" href="<?php echo htmlspecialchars($pUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $p; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8'); ?>">Next &raquo;</a>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>

<!-- Modal for Inspecting JSON Changes -->
<div class="modal fade" id="modalAuditDetail" tabindex="-1" aria-labelledby="modalAuditDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="modalAuditDetailLabel">Audit Event Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <span class="small text-secondary fw-semibold">Action:</span>
                    <span class="badge bg-primary ms-1" id="modalAuditAction"></span>
                </div>
                <label class="form-label small fw-semibold text-secondary">Sanitized Change Payload (JSON):</label>
                <pre class="bg-dark text-light p-3 rounded-3 small font-monospace overflow-auto" style="max-height: 360px;" id="modalAuditJson"></pre>
                <div class="small text-muted mt-2">
                    <i class="bi bi-shield-lock-fill text-success me-1"></i>
                    All passwords, authentication tokens, and private server secrets are masked and strictly protected.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modalAuditDetail');
    if (!modalEl) return;
    const modal = new bootstrap.Modal(modalEl);

    document.querySelectorAll('.btn-inspect').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const action = this.getAttribute('data-action');
            const summary = this.getAttribute('data-summary');

            document.getElementById('modalAuditDetailLabel').textContent = 'Audit Event #' + id;
            document.getElementById('modalAuditAction').textContent = action;
            document.getElementById('modalAuditJson').textContent = summary;

            modal.show();
        });
    });
});
</script>
