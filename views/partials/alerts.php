<?php
use App\Core\Session;

// Consume one-time flash messages strictly from Session (never read ambient template/loop variables like $status)
$flashError = Session::getFlash('error');
$flashSuccess = Session::getFlash('success');
$flashWarning = Session::getFlash('warning');
$flashInfo = Session::getFlash('info');
$flashFormErrors = Session::getFlash('_form_errors') ?? Session::getFlash('errors') ?? Session::getFlash('_errors');

$flattenFlashValue = static function ($value): ?string {
    if (empty($value)) {
        return null;
    }

    if (is_array($value)) {
        $flat = [];
        array_walk_recursive($value, static function ($item) use (&$flat): void {
            if (is_scalar($item)) {
                $trimmed = trim((string)$item);
                if ($trimmed !== '') {
                    $flat[] = $trimmed;
                }
            }
        });
        $flat = array_values(array_unique($flat));
        $joined = count($flat) > 0 ? implode("\n", $flat) : null;
    } elseif (is_scalar($value)) {
        $trimmed = trim((string)$value);
        $joined = $trimmed !== '' ? $trimmed : null;
    } else {
        $joined = null;
    }

    if ($joined === null) {
        return null;
    }

    // Prevent bare internal enum tokens (e.g. "not_submitted") from appearing as alerts/toasts
    $bareInternalTokens = [
        'not_submitted',
        'pending_review',
        'changes_requested',
        'pending_admin_approval',
        'in_progress',
        'draft',
    ];
    if (in_array(strtolower($joined), $bareInternalTokens, true)) {
        return null;
    }

    return $joined;
};

$msgError = $flattenFlashValue($flashError);
$msgFormErrors = $flattenFlashValue($flashFormErrors);
$msgWarning = $flattenFlashValue($flashWarning);
$msgSuccess = $flattenFlashValue($flashSuccess);
$msgInfo = $flattenFlashValue($flashInfo);

$toastQueue = [];
$bannerAlert = null;

// Multi-item form validation errors stay rendered as a dismissible inline banner until fixed/closed
$combinedError = $msgFormErrors ?? $msgError;
if ($combinedError !== null) {
    $isDetailedValidation = ($msgFormErrors !== null) || str_contains($combinedError, "\n") || strlen($combinedError) > 220;
    if ($isDetailedValidation) {
        $bannerAlert = [
            'type' => 'danger',
            'title' => 'Action Error',
            'icon' => 'bi-exclamation-octagon-fill',
            'message' => $combinedError,
        ];
    } else {
        $toastQueue[] = [
            'type' => 'error',
            'title' => 'Action Error',
            'message' => $combinedError,
        ];
    }
}

if ($msgWarning !== null) {
    if (str_contains($msgWarning, "\n") || strlen($msgWarning) > 220) {
        if ($bannerAlert === null) {
            $bannerAlert = [
                'type' => 'warning',
                'title' => 'Warning',
                'icon' => 'bi-exclamation-triangle-fill',
                'message' => $msgWarning,
            ];
        } else {
            $toastQueue[] = [
                'type' => 'warning',
                'title' => 'Warning',
                'message' => $msgWarning,
            ];
        }
    } else {
        $toastQueue[] = [
            'type' => 'warning',
            'title' => 'Warning',
            'message' => $msgWarning,
        ];
    }
}

if ($msgSuccess !== null) {
    $toastQueue[] = [
        'type' => 'success',
        'title' => 'Success',
        'message' => $msgSuccess,
    ];
}

if ($msgInfo !== null) {
    $toastQueue[] = [
        'type' => 'info',
        'title' => 'Information',
        'message' => $msgInfo,
    ];
}
?>

<?php if (!empty($bannerAlert)): ?>
<div class="gt-alert-banner gt-alert-<?php echo htmlspecialchars($bannerAlert['type'], ENT_QUOTES, 'UTF-8'); ?> shadow-sm border rounded-3 p-3 mb-4 d-flex align-items-start gap-3 position-relative" role="alert">
    <div class="gt-alert-icon-wrapper flex-shrink-0 mt-1">
        <i class="bi <?php echo htmlspecialchars($bannerAlert['icon'], ENT_QUOTES, 'UTF-8'); ?> fs-4"></i>
    </div>
    <div class="flex-grow-1 pe-4 text-start">
        <div class="fw-bold mb-1 gt-alert-title"><?php echo htmlspecialchars($bannerAlert['title'], ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="gt-alert-text small" style="white-space: pre-line; line-height: 1.5;"><?php echo htmlspecialchars($bannerAlert['message'], ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
    <button type="button" class="btn-close ms-auto position-absolute top-0 end-0 mt-3 me-3" data-bs-dismiss="alert" aria-label="Close" onclick="this.closest('.gt-alert-banner').remove()"></button>
</div>
<?php endif; ?>

<?php if (!empty($toastQueue)): ?>
<div id="gtFlashToastPayload" data-gt-toasts="<?php echo htmlspecialchars((string)json_encode($toastQueue, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>" hidden aria-hidden="true"></div>
<?php endif; ?>
