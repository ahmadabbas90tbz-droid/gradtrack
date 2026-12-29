<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row justify-content-center py-4">
    <div class="col-lg-8">
        <div class="gt-card p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-4 border-bottom pb-4">
                <div class="d-inline-flex align-items-center justify-content-center brand-icon" style="width: 56px; height: 56px; background: #ede9fe; color: #5b21b6; border-radius: 12px; font-size: 1.6rem; font-weight: 800;">
                    S
                </div>
                <div>
                    <span class="badge badge-role-supervisor text-uppercase px-2 py-1 mb-1">Supervisor Portal</span>
                    <h2 class="fw-bold text-dark mb-0">Welcome, <?php echo htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'); ?>!</h2>
                    <p class="text-secondary small mb-0">Faculty Staff Code: <strong class="text-dark"><?php echo htmlspecialchars($supervisor['staff_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></strong></p>
                </div>
            </div>

            <div class="alert alert-info border">
                <h6 class="fw-bold mb-1">Phase 1 Authentication Active</h6>
                <p class="small mb-0">Your supervisor account is authenticated and active. FYP Group Formation, Group Leader appointment, and rule-based weekly task matching modules will unlock in Phase 2.</p>
            </div>

            <div class="card bg-light border-0 p-3 mt-4">
                <h6 class="fw-bold text-dark mb-2">Faculty Scope</h6>
                <div class="small text-secondary">
                    <div><strong>Department:</strong> <?php echo htmlspecialchars($supervisor['department_name'] ?? 'Assigned by Administrator', ENT_QUOTES, 'UTF-8'); ?></div>
                    <div><strong>Account Status:</strong> <span class="badge badge-status-active">Active</span></div>
                </div>
            </div>
        </div>
    </div>
</div>
