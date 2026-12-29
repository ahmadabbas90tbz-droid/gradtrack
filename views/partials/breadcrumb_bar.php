<?php
/**
 * Shared responsive breadcrumb bar with integrated Smart Back button.
 *
 * Expected variables:
 * - array  $breadcrumbItems   List of ['label' => string, 'url' => ?string]
 * - string $backFallbackUrl   Logical fallback URL if no contextual previous page exists
 * - array  $breadcrumbOptions Optional display configuration
 */
$breadcrumbItems = $breadcrumbItems ?? [];
$backFallbackUrl = $backFallbackUrl ?? '';
$breadcrumbOptions = $breadcrumbOptions ?? [];

$wrapperClass = trim('gt-breadcrumb-row ' . ($breadcrumbOptions['wrapper_class'] ?? 'mb-3'));
$olClass = trim('breadcrumb gt-breadcrumb-list mb-0 ' . ($breadcrumbOptions['breadcrumb_class'] ?? ''));
$extraActionsHtml = $breadcrumbOptions['extra_actions_html'] ?? '';

$backButtonOptions = [];
if (!empty($breadcrumbOptions['back_label'])) {
    $backButtonOptions['label'] = $breadcrumbOptions['back_label'];
}
if (!empty($breadcrumbOptions['explicit_from'])) {
    $backButtonOptions['explicit_from'] = $breadcrumbOptions['explicit_from'];
}
if (!empty($breadcrumbOptions['back_class'])) {
    $backButtonOptions['class'] = $breadcrumbOptions['back_class'];
}
if (!empty($breadcrumbOptions['aria_label'])) {
    $backButtonOptions['aria_label'] = $breadcrumbOptions['aria_label'];
}

$totalItems = count($breadcrumbItems);

if (\App\Core\Auth::isStudent() || \App\Core\Auth::isSupervisor() || \App\Core\Auth::isAdmin()):
?>
<div class="<?php echo htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="gt-breadcrumb-actions">
        <?php echo smart_back_button($backFallbackUrl, $backButtonOptions); ?>
        <?php if (!empty($extraActionsHtml)): ?>
            <?php echo $extraActionsHtml; ?>
        <?php endif; ?>
    </div>
</div>
<?php
    return;
endif;
?>
<div class="<?php echo htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8'); ?>">
    <nav aria-label="breadcrumb" class="gt-breadcrumb-nav">
        <ol class="<?php echo htmlspecialchars($olClass, ENT_QUOTES, 'UTF-8'); ?>">
            <?php foreach ($breadcrumbItems as $index => $item): ?>
                <?php
                $isLast = ($index === $totalItems - 1);
                $label = (string)($item['label'] ?? '');
                $url = isset($item['url']) && is_string($item['url']) && trim($item['url']) !== '' ? trim($item['url']) : null;
                ?>
                <?php if (!$isLast && $url !== null): ?>
                    <li class="breadcrumb-item"><a href="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></a></li>
                <?php else: ?>
                    <li class="breadcrumb-item active"<?php echo $isLast ? ' aria-current="page"' : ''; ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ol>
    </nav>
    <div class="gt-breadcrumb-actions">
        <?php echo smart_back_button($backFallbackUrl, $backButtonOptions); ?>
        <?php if (!empty($extraActionsHtml)): ?>
            <?php echo $extraActionsHtml; ?>
        <?php endif; ?>
    </div>
</div>

