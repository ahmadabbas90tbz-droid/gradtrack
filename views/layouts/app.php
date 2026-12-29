<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($title) ? htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . ' — GradTrack' : 'GradTrack — FYP Management System'; ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Chart.js 4 -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <!-- GradTrack Custom Design System -->
    <link href="<?php echo htmlspecialchars(\App\Core\Config::get('app.url') . '/assets/css/app.css?v=' . time(), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <?php if (\App\Core\Auth::check()): ?>
        <?php $gtColScope = \App\Services\TableColumnService::userScope(); ?>
        <style id="gtColStyles"></style>
        <script>
        (function () {
            try {
                if (!window.localStorage) return;
                var prefix = <?php echo json_encode('gt_cols:v1:' . $gtColScope['envHash'] . ':u_' . (int)$gtColScope['userId'] . ':' . $gtColScope['role'] . ':', JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                var safeRe = /^[a-z0-9_-]{1,64}$/i;
                var css = [];
                for (var i = 0; i < window.localStorage.length; i++) {
                    var k = window.localStorage.key(i);
                    if (!k || k.indexOf(prefix) !== 0) continue;
                    var tableId = k.slice(prefix.length);
                    if (!safeRe.test(tableId)) continue;
                    var raw = window.localStorage.getItem(k);
                    if (!raw) continue;
                    var parsed = JSON.parse(raw);
                    if (!parsed || parsed.v !== 1 || !Array.isArray(parsed.hidden)) continue;
                    for (var j = 0; j < parsed.hidden.length; j++) {
                        var col = String(parsed.hidden[j] || '');
                        if (!safeRe.test(col)) continue;
                        css.push(
                            'table[data-gt-table="' + tableId + '"] [data-gt-col="' + col + '"],' +
                            '[data-gt-mobile-table="' + tableId + '"] [data-gt-col="' + col + '"]{display:none !important;}'
                        );
                    }
                }
                if (css.length) {
                    var styleEl = document.getElementById('gtColStyles');
                    if (styleEl) styleEl.textContent = css.join('\n');
                }
            } catch (e) {}

            try {
                if (!window.localStorage) return;
                var dPrefix = <?php echo json_encode('gt_dash:v1:' . $gtColScope['envHash'] . ':u_' . (int)$gtColScope['userId'] . ':' . $gtColScope['role'] . ':', JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                var dCss = [];
                for (var d = 0; d < window.localStorage.length; d++) {
                    var dk = window.localStorage.key(d);
                    if (!dk || dk.indexOf(dPrefix) !== 0) continue;
                    var dashId = dk.slice(dPrefix.length);
                    if (!safeRe.test(dashId)) continue;
                    var dRaw = window.localStorage.getItem(dk);
                    if (!dRaw) continue;
                    var dParsed = JSON.parse(dRaw);
                    if (!dParsed || dParsed.v !== 1) continue;
                    var dHidden = {};
                    if (Array.isArray(dParsed.hidden)) {
                        for (var dh = 0; dh < dParsed.hidden.length; dh++) {
                            var hWid = String(dParsed.hidden[dh] || '');
                            if (!safeRe.test(hWid)) continue;
                            dHidden[hWid] = true;
                            dCss.push('[data-gt-dashboard="' + dashId + '"] [data-gt-widget="' + hWid + '"]{display:none !important;}');
                        }
                    }
                    if (Array.isArray(dParsed.order)) {
                        for (var di = 0; di < dParsed.order.length; di++) {
                            var oWid = String(dParsed.order[di] || '');
                            if (!safeRe.test(oWid) || dHidden[oWid]) continue;
                            dCss.push('[data-gt-dashboard="' + dashId + '"] [data-gt-widget="' + oWid + '"]{order:' + di + ';}');
                        }
                    }
                }
                if (dCss.length) {
                    var dStyleEl = document.getElementById('gtDashStyles');
                    if (dStyleEl) dStyleEl.textContent = dCss.join('\n');
                }
            } catch (e) {}
        })();
        </script>
        <style id="gtDashStyles"></style>
    <?php endif; ?>
</head>
<body class="<?php 
    if (\App\Core\Auth::check() && empty($isFormOnly)) {
        if (\App\Core\Auth::isStudent()) {
            echo 'gt-student-body';
        } elseif (\App\Core\Auth::isSupervisor()) {
            echo 'gt-supervisor-body';
        } elseif (\App\Core\Auth::isAdmin()) {
            echo 'gt-admin-body';
        }
    }
?>">
    <?php
    $isStudentLayout = (\App\Core\Auth::check() && \App\Core\Auth::isStudent() && empty($isFormOnly) && empty($hideNavbar));
    $isSupervisorLayout = (\App\Core\Auth::check() && \App\Core\Auth::isSupervisor() && empty($isFormOnly) && empty($hideNavbar));
    $isAdminLayout = (\App\Core\Auth::check() && \App\Core\Auth::isAdmin() && empty($isFormOnly) && empty($hideNavbar));
    ?>

    <?php if ($isStudentLayout): ?>
        <!-- Modern Student Panel Layout: Desktop Left Sidebar + Light Header + Responsive Canvas -->
        <div class="gt-student-app-wrapper">
            <!-- Left Sidebar Navigation (Desktop Fixed, Mobile Drawer) -->
            <?php require dirname(__DIR__) . '/partials/student_sidebar.php'; ?>

            <!-- Main Workspace Beside Left Sidebar -->
            <div class="gt-student-main-wrapper">
                <!-- Top Header Bar -->
                <?php require dirname(__DIR__) . '/partials/student_header.php'; ?>

                <!-- Content Area -->
                <main class="gt-student-content-canvas flex-grow-1">
                    <div class="container-fluid px-2 px-sm-3 px-md-4 py-3 py-md-4">
                        <?php require dirname(__DIR__) . '/partials/alerts.php'; ?>
                        <?php echo $content ?? ''; ?>
                    </div>
                </main>
            </div>
        </div>

        <!-- Mobile Bottom Quick Navigation -->
        <?php require dirname(__DIR__) . '/partials/student_bottom_nav.php'; ?>

    <?php elseif ($isSupervisorLayout): ?>
        <!-- Modern Primary Supervisor Panel Layout: Desktop Left Sidebar + Light Header + Responsive Canvas -->
        <div class="gt-supervisor-app-wrapper">
            <!-- Left Sidebar Navigation (Desktop Fixed, Mobile Drawer) -->
            <?php require dirname(__DIR__) . '/partials/supervisor_sidebar.php'; ?>

            <!-- Main Workspace Beside Left Sidebar -->
            <div class="gt-supervisor-main-wrapper">
                <!-- Top Header Bar -->
                <?php require dirname(__DIR__) . '/partials/supervisor_header.php'; ?>

                <!-- Content Area -->
                <main class="gt-supervisor-content-canvas flex-grow-1">
                    <div class="container-fluid px-2 px-sm-3 px-md-4 py-3 py-md-4">
                        <?php require dirname(__DIR__) . '/partials/alerts.php'; ?>
                        <?php echo $content ?? ''; ?>
                    </div>
                </main>
            </div>
        </div>

        <!-- Mobile Bottom Quick Navigation for Supervisors -->
        <?php require dirname(__DIR__) . '/partials/supervisor_bottom_nav.php'; ?>

    <?php elseif ($isAdminLayout): ?>
        <!-- Modern Admin Panel Layout: Desktop Left Sidebar + Light Header + Responsive Canvas -->
        <div class="gt-admin-app-wrapper">
            <!-- Left Sidebar Navigation (Desktop Fixed, Mobile Hidden) -->
            <?php require dirname(__DIR__) . '/partials/admin_sidebar.php'; ?>

            <!-- Main Workspace Beside Left Sidebar -->
            <div class="gt-admin-main-wrapper">
                <!-- Top Header Bar (Desktop White Topbar on md+, Mobile Blue Header on < md) -->
                <div class="d-none d-md-block">
                    <?php require dirname(__DIR__) . '/partials/admin_desktop_header.php'; ?>
                </div>
                <div class="d-md-none">
                    <?php require dirname(__DIR__) . '/partials/admin_header.php'; ?>
                </div>

                <!-- Content Area -->
                <main class="gt-admin-content-canvas flex-grow-1">
                    <div class="container-fluid px-2 px-sm-3 px-md-4 py-3 py-md-4">
                        <?php require dirname(__DIR__) . '/partials/alerts.php'; ?>
                        <?php echo $content ?? ''; ?>
                    </div>
                </main>

                <!-- Desktop Footer (Visible on md and up) -->
                <footer class="d-none d-md-block mt-auto">
                    <div class="container-fluid text-center py-3">
                        <p class="mb-1 fw-semibold text-dark">GradTrack — Final Year Project Management System</p>
                        <p class="mb-0 small text-muted">Official University FYP Administration Portal · All Rights Reserved</p>
                    </div>
                </footer>
            </div>
        </div>

        <!-- Mobile Bottom Quick Navigation (Visible only below md) -->
        <?php require dirname(__DIR__) . '/partials/admin_bottom_nav.php'; ?>

    <?php else: ?>
        <!-- Default Admin / Supervisor / Guest / Form-Only Layout -->
        <?php if (empty($hideNavbar) && empty($hideHeader)): ?>
            <?php require dirname(__DIR__) . '/partials/navbar.php'; ?>
        <?php endif; ?>

        <main class="<?php echo !empty($isFormOnly) ? 'form-only-main d-flex flex-column justify-content-center' : 'py-4 flex-grow-1'; ?>">
            <div class="<?php echo !empty($isFormOnly) ? 'container form-only-container' : 'container'; ?>">
                <?php require dirname(__DIR__) . '/partials/alerts.php'; ?>
                <?php echo $content ?? ''; ?>
            </div>
        </main>

        <?php if (empty($hideFooter)): ?>
        <footer>
            <div class="container text-center">
                <p class="mb-1 fw-semibold text-dark">GradTrack — Final Year Project Management System</p>
                <p class="mb-0 small text-muted">Official University FYP Administration Portal · All Rights Reserved</p>
            </div>
        </footer>
        <?php endif; ?>
    <?php endif; ?>

    <?php require dirname(__DIR__) . '/partials/confirmation_modal.php'; ?>
    <?php if (\App\Core\Auth::check()): ?>
        <?php require dirname(__DIR__) . '/partials/table_column_modal.php'; ?>
        <?php require dirname(__DIR__) . '/partials/dashboard_widget_modal.php'; ?>
    <?php endif; ?>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- GradTrack Custom JS with cache-busting -->
    <script src="<?php echo htmlspecialchars(\App\Core\Config::get('app.url') . '/assets/js/app.js?v=' . time(), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php if (\App\Core\Auth::check()): ?>
        <script src="<?php echo htmlspecialchars(\App\Core\Config::get('app.url') . '/assets/js/table-columns.js?v=' . time(), ENT_QUOTES, 'UTF-8'); ?>"></script>
        <script src="<?php echo htmlspecialchars(\App\Core\Config::get('app.url') . '/assets/js/dashboard-customizer.js?v=' . time(), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php endif; ?>
</body>
</html>
