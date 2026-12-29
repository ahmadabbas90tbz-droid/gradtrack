<?php
use App\Core\Config;
$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <span class="badge bg-primary text-uppercase"><?php echo htmlspecialchars($report['category'] ?? 'Academic Report', ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="small text-muted font-monospace"><?php echo htmlspecialchars($report['key'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <h2 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="text-secondary small mb-0"><?php echo htmlspecialchars($report['description'], ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo htmlspecialchars($baseUrl . '/reports/export/csv?key=' . $report['key'] . '&' . http_build_query($filters), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-success btn-sm px-3 shadow-sm">
            <i class="bi bi-file-earmark-excel me-1"></i> Export to CSV
        </a>
        <a href="<?php echo htmlspecialchars($baseUrl . '/reports/print?key=' . $report['key'] . '&' . http_build_query($filters), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn btn-outline-dark btn-sm px-3">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </a>
        <?php echo smart_back_button($baseUrl . '/reports'); ?>
    </div>
</div>

<!-- Report Meta & Filters Bar -->
<?php if ($role === 'admin' || $role === 'supervisor'): ?>
    <div class="gt-card p-3 mb-4 bg-light border shadow-sm">
        <form method="GET" action="<?php echo htmlspecialchars($baseUrl . '/reports/view', ENT_QUOTES, 'UTF-8'); ?>" class="row g-2 align-items-end">
            <input type="hidden" name="key" value="<?php echo htmlspecialchars($report['key'], ENT_QUOTES, 'UTF-8'); ?>">
            
            <?php if ($role === 'admin' && !empty($departments)): ?>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label small fw-semibold text-secondary mb-1">Department</label>
                    <select name="department_id" class="form-select form-select-sm">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?php echo (int)$d['id']; ?>" <?php echo ((string)($filters['department_id'] ?? '') === (string)$d['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($d['name'] . ' (' . $d['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if (!empty($sessions)): ?>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label small fw-semibold text-secondary mb-1">Academic Session</label>
                    <select name="academic_session" class="form-select form-select-sm">
                        <option value="">All Sessions</option>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?php echo htmlspecialchars($s['academic_session'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($filters['academic_session'] ?? '') === $s['academic_session']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['academic_session'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-secondary mb-1">From Date</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['date_from'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-secondary mb-1">To Date</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['date_to'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div class="col-md-2 col-sm-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="<?php echo htmlspecialchars($baseUrl . '/reports/view?key=' . $report['key'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset
                </a>
            </div>
        </form>
    </div>
<?php endif; ?>

<!-- KPI Summary Tiles -->
<?php if (!empty($report['kpis'])): ?>
    <div class="row g-3 mb-4">
        <?php foreach ($report['kpis'] as $kpiTitle => $kpiValue): ?>
            <div class="col-sm-6 col-md-3">
                <div class="gt-card p-3 border shadow-sm bg-white text-center">
                    <div class="text-secondary small fw-semibold text-uppercase"><?php echo htmlspecialchars((string)$kpiTitle, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?php echo htmlspecialchars((string)$kpiValue, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Main Data Table -->
<?php
$reportHeaders = array_values($report['headers'] ?? []);
$reportColumns = \App\Services\TableColumnService::dynamicReportColumns($reportHeaders);
$reportKeySlug = preg_replace('/[^a-z0-9_]+/i', '_', strtolower((string)($report['key'] ?? 'default')));
$reportKeySlug = trim((string)$reportKeySlug, '_');
if ($reportKeySlug === '') {
    $reportKeySlug = 'default';
}
$reportTableId = 'report_' . $reportKeySlug;
?>
<div class="gt-card border shadow-sm bg-white overflow-hidden mb-4">
    <div class="gt-card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <span class="fw-bold text-dark">
            <i class="bi bi-table text-primary me-2"></i>Detailed Report Records
        </span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php echo gt_table_columns_btn($reportTableId, $reportColumns, ['context' => ['title' => (string)($report['title'] ?? 'Report Columns')]]); ?>
            <span class="badge bg-secondary rounded-pill"><?php echo count($report['rows']); ?> Records Found</span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table gt-table align-middle mb-0 table-hover" data-gt-table="<?php echo htmlspecialchars($reportTableId, ENT_QUOTES, 'UTF-8'); ?>">
            <thead>
                <tr>
                    <?php foreach ($reportHeaders as $colIdx => $header): ?>
                        <?php $colKey = $reportColumns[$colIdx]['key'] ?? ('col_' . $colIdx); ?>
                        <th data-gt-col="<?php echo htmlspecialchars($colKey, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($header, ENT_QUOTES, 'UTF-8'); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['rows'])): ?>
                    <tr>
                        <td colspan="<?php echo max(1, count($reportHeaders)); ?>" data-gt-empty-colspan="1" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 text-secondary d-block mb-2"></i>
                            No matching records found for the applied reporting filters.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($report['rows'] as $row): ?>
                        <tr>
                            <?php foreach (array_values((array)$row) as $colIdx => $cell): ?>
                                <?php $colKey = $reportColumns[$colIdx]['key'] ?? ('col_' . $colIdx); ?>
                                <td data-gt-col="<?php echo htmlspecialchars($colKey, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php
                                    $cellStr = (string)$cell;
                                    // Highlight badges for states
                                    if (in_array(strtolower($cellStr), ['approved', 'on-time', 'active', 'yes'], true)) {
                                        echo '<span class="badge bg-success-subtle text-success border border-success-subtle">' . htmlspecialchars($cellStr, ENT_QUOTES, 'UTF-8') . '</span>';
                                    } elseif (in_array(strtolower($cellStr), ['rejected', 'late', 'late submission', 'overdue'], true)) {
                                        echo '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">' . htmlspecialchars($cellStr, ENT_QUOTES, 'UTF-8') . '</span>';
                                    } elseif (in_array(strtolower($cellStr), ['submitted', 'pending review', 'pending', 'in progress'], true)) {
                                        echo '<span class="badge bg-warning-subtle text-warning border border-warning-subtle">' . htmlspecialchars($cellStr, ENT_QUOTES, 'UTF-8') . '</span>';
                                    } else {
                                        echo htmlspecialchars($cellStr, ENT_QUOTES, 'UTF-8');
                                    }
                                    ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="p-3 bg-light border-top d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 small text-muted">
        <div>Generated by: <strong class="text-dark"><?php echo htmlspecialchars($report['generated_by'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
        <div>Timestamp: <strong class="text-dark"><?php echo htmlspecialchars($report['generated_at'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
    </div>
</div>
