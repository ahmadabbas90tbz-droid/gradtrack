<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold text-dark mb-1">Reports Management System</h2>
        <p class="text-secondary small mb-0">Official university FYP reporting center — export verified data to CSV or generate print-ready documentation</p>
    </div>
    <div>
        <?php echo smart_back_button(\App\Services\NavigationService::getRoleDashboardUrl()); ?>
    </div>
</div>

<?php if (empty($categorized)): ?>
    <div class="alert alert-info border shadow-sm p-4 text-center">
        <h5 class="fw-bold">No Reports Available</h5>
        <p class="text-secondary mb-0">No official reporting modules are authorized for your current user role.</p>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($categorized as $categoryName => $reports): ?>
            <div class="col-12">
                <div class="gt-card border shadow-sm bg-white overflow-hidden">
                    <div class="gt-card-header bg-light border-bottom d-flex justify-content-between align-items-center py-3">
                        <span class="fw-bold text-dark fs-6">
                            <i class="bi bi-folder2-open text-primary me-2"></i><?php echo htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <span class="badge bg-secondary rounded-pill"><?php echo count($reports); ?> Reports</span>
                    </div>
                    <div class="p-3">
                        <div class="row g-3">
                            <?php foreach ($reports as $key => $rep): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card h-100 border rounded-3 p-3 hover-shadow transition">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($rep['title'], ENT_QUOTES, 'UTF-8'); ?></h6>
                                        </div>
                                        <p class="text-secondary small mb-3 flex-grow-1"><?php echo htmlspecialchars($rep['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                                        <div class="d-flex gap-2 pt-2 border-top">
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/reports/view?key=' . $key, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-primary flex-grow-1">
                                                <i class="bi bi-eye me-1"></i> View Report
                                            </a>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/reports/export/csv?key=' . $key, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-success" title="Download CSV">
                                                <i class="bi bi-file-earmark-excel"></i> CSV
                                            </a>
                                            <a href="<?php echo htmlspecialchars($baseUrl . '/reports/print?key=' . $key, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Printable / PDF">
                                                <i class="bi bi-printer"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
