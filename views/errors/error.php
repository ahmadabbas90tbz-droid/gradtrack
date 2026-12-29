<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Error ' . $status, ENT_QUOTES, 'UTF-8') ?> — GradTrack</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .error-card {
            max-width: 580px;
            width: 100%;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
            border: 1px solid #e2e8f0;
            padding: 40px;
            text-align: center;
        }
        .error-icon {
            font-size: 64px;
            line-height: 1;
            margin-bottom: 20px;
        }
        .status-badge {
            font-size: 0.85rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: 9999px;
            display: inline-block;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <div class="error-card">
        <?php if ($status === 403): ?>
            <div class="error-icon text-warning"><i class="bi bi-shield-lock"></i></div>
            <span class="status-badge bg-warning-subtle text-warning-emphasis">HTTP 403 Forbidden</span>
            <h2 class="h4 fw-bold mb-3"><?= htmlspecialchars($heading ?? 'Access Denied', ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-muted mb-4"><?= htmlspecialchars($message ?? 'You do not have authorization to view this protected resource or perform this action.', ENT_QUOTES, 'UTF-8') ?></p>
        <?php elseif ($status === 404): ?>
            <div class="error-icon text-primary"><i class="bi bi-compass"></i></div>
            <span class="status-badge bg-primary-subtle text-primary">HTTP 404 Not Found</span>
            <h2 class="h4 fw-bold mb-3"><?= htmlspecialchars($heading ?? 'Page Not Found', ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-muted mb-4"><?= htmlspecialchars($message ?? 'The page, file, or academic resource you requested could not be found.', ENT_QUOTES, 'UTF-8') ?></p>
        <?php elseif ($status === 405): ?>
            <div class="error-icon text-secondary"><i class="bi bi-slash-circle"></i></div>
            <span class="status-badge bg-secondary-subtle text-secondary">HTTP 405 Method Not Allowed</span>
            <h2 class="h4 fw-bold mb-3"><?= htmlspecialchars($heading ?? 'Method Not Allowed', ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-muted mb-4"><?= htmlspecialchars($message ?? 'The requested HTTP method is not permitted on this resource.', ENT_QUOTES, 'UTF-8') ?></p>
        <?php else: ?>
            <div class="error-icon text-danger"><i class="bi bi-exclamation-triangle"></i></div>
            <span class="status-badge bg-danger-subtle text-danger">HTTP <?= (int)$status ?> Server Error</span>
            <h2 class="h4 fw-bold mb-3"><?= htmlspecialchars($heading ?? 'An Unexpected Error Occurred', ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-muted mb-4"><?= htmlspecialchars($message ?? 'The university system encountered an unexpected condition while processing your request. Our administrative team has been notified.', ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if (!empty($debugDetails) && !empty($showDebug)): ?>
            <div class="text-start bg-light p-3 rounded border mb-4 font-monospace" style="font-size: 0.8rem; max-height: 200px; overflow-y: auto;">
                <strong>Debug Info:</strong><br>
                <?= nl2br(htmlspecialchars($debugDetails, ENT_QUOTES, 'UTF-8')) ?>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-center gap-2">
            <button onclick="window.history.back()" class="btn btn-outline-secondary px-4">
                <i class="bi bi-arrow-left me-1"></i> Go Back
            </button>
            <a href="<?= htmlspecialchars(\App\Core\Config::get('app.url', '/gradtrack-localhost/public') . '/dashboard', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary px-4">
                <i class="bi bi-house me-1"></i> Dashboard
            </a>
        </div>
        <hr class="my-4">
        <div class="text-muted small">
            GradTrack FYP Management System &middot; Official University Academic Portal
        </div>
    </div>
</body>
</html>
