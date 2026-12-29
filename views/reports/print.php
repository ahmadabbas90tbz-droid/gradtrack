<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($report['title'] . ' — GradTrack Official Academic Report', ENT_QUOTES, 'UTF-8'); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
            color: #1e293b;
            background-color: #ffffff;
            font-size: 0.9rem;
            margin: 0;
            padding: 24px;
        }
        .report-header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 16px;
            margin-bottom: 24px;
        }
        .report-title {
            font-size: 1.6rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 4px;
        }
        .report-meta {
            font-size: 0.85rem;
            color: #475569;
        }
        .kpi-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 12px;
            text-align: center;
            background-color: #f8fafc;
        }
        .kpi-title {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
        }
        .kpi-val {
            font-size: 1.4rem;
            font-weight: 800;
            color: #0f172a;
            margin-top: 4px;
        }
        .table-print {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }
        .table-print th {
            background-color: #f1f5f9 !important;
            color: #0f172a;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            text-align: left;
        }
        .table-print td {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
        }
        .table-print tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .badge-status {
            display: inline-block;
            padding: 2px 6px;
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: 4px;
            border: 1px solid #cbd5e1;
        }
        .footer-sig {
            margin-top: 48px;
            padding-top: 24px;
            border-top: 1px dashed #cbd5e1;
        }
        @media print {
            body {
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .table-print th {
                background-color: #e2e8f0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .kpi-box {
                background-color: #f1f5f9 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

<!-- Floating Action Bar for Web View -->
<div class="no-print d-flex justify-content-between align-items-center bg-dark text-white p-3 rounded mb-4 shadow">
    <div>
        <strong>Official Printable Academic Report</strong> — Ready for PDF generation via browser Print dialog (Ctrl+P).
    </div>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-primary btn-sm px-4 fw-bold"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print / Save as PDF</button>
        <button onclick="window.close()" class="btn btn-outline-light btn-sm px-3"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Close Window</button>
    </div>
</div>

<!-- Official Institutional Header -->
<div class="report-header d-flex justify-content-between align-items-end">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <span class="fw-bold text-uppercase tracking-wider text-primary small">
                <?php echo htmlspecialchars($settings['university_name'] ?? 'National University of Technology & Sciences', ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span class="text-muted">·</span>
            <span class="badge bg-dark text-uppercase"><?php echo htmlspecialchars($settings['university_short_name'] ?? 'GradTrack', ENT_QUOTES, 'UTF-8'); ?> FYP Portal</span>
        </div>
        <h1 class="report-title"><?php echo htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
        <div class="report-meta">
            <?php echo htmlspecialchars($report['description'], ENT_QUOTES, 'UTF-8'); ?>
        </div>
    </div>
    <div class="text-end" style="min-width: 220px;">
        <div class="report-meta">
            <div><strong>Academic Year:</strong> <?php echo htmlspecialchars($settings['academic_year_display'] ?? '2025-2026', ENT_QUOTES, 'UTF-8'); ?></div>
            <div><strong>Generated At:</strong> <?php echo htmlspecialchars($report['generated_at'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div><strong>Generated By:</strong> <?php echo htmlspecialchars($report['generated_by'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div><strong>Report Ref:</strong> <?php echo htmlspecialchars($report['key'], ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
    </div>
</div>

<!-- Summary KPIs -->
<?php if (!empty($report['kpis'])): ?>
    <div class="row g-2 mb-4">
        <?php foreach ($report['kpis'] as $kpiTitle => $kpiValue): ?>
            <div class="col">
                <div class="kpi-box">
                    <div class="kpi-title"><?php echo htmlspecialchars((string)$kpiTitle, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="kpi-val"><?php echo htmlspecialchars((string)$kpiValue, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Main Data Table -->
<table class="table-print mb-4">
    <thead>
        <tr>
            <?php foreach ($report['headers'] as $header): ?>
                <th><?php echo htmlspecialchars($header, ENT_QUOTES, 'UTF-8'); ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($report['rows'])): ?>
            <tr>
                <td colspan="<?php echo max(1, count($report['headers'])); ?>" class="text-center py-4 text-muted">
                    No records found for the applied report parameters.
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($report['rows'] as $row): ?>
                <tr>
                    <?php foreach ((array)$row as $cell): ?>
                        <td><?php echo htmlspecialchars((string)$cell, ENT_QUOTES, 'UTF-8'); ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<!-- Institutional Signatures & Verification -->
<div class="footer-sig">
    <div class="row text-center">
        <div class="col-4">
            <div class="border-bottom pb-4 mb-2" style="border-color: #94a3b8 !important;"></div>
            <strong class="small d-block">Report Generated By</strong>
            <span class="small text-muted"><?php echo htmlspecialchars($report['generated_by'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="col-4">
            <div class="border-bottom pb-4 mb-2" style="border-color: #94a3b8 !important;"></div>
            <strong class="small d-block">Department Head / FYP Coordinator</strong>
            <span class="small text-muted">Academic Verification Stamp</span>
        </div>
        <div class="col-4">
            <div class="border-bottom pb-4 mb-2" style="border-color: #94a3b8 !important;"></div>
            <strong class="small d-block">Dean of Academic Affairs</strong>
            <span class="small text-muted">Institutional Endorsement</span>
        </div>
    </div>
    <div class="text-center text-muted small mt-4">
        GradTrack FYP Administration System · Single University Portal · Confidential Document
    </div>
</div>

</body>
</html>
