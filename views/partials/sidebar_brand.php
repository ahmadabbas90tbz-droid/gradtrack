<?php
/**
 * Shared Premium Sidebar Branding Lockup
 * Expected variables: $baseUrl, $brandHref, $brandTitle, $closeBtnId
 */
$brandHref = $brandHref ?? ($baseUrl . '/dashboard');
$brandTitle = $brandTitle ?? 'GradTrack — FYP Management System';
$closeBtnId = $closeBtnId ?? 'gtSidebarCloseBtn';
$defaultLogoSvgUrl = rtrim((string)$baseUrl, '/') . '/assets/images/gradtrack-sidebar-logo.svg';

$fetchedLogoUrl = null;
if (class_exists(\App\Services\SettingsService::class)) {
    try {
        $fetchedLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
    } catch (\Throwable $e) {
        $fetchedLogoUrl = null;
    }
}
$hasAdminLogo = !empty($fetchedLogoUrl);
$brandLogoUrl = $hasAdminLogo ? (string)$fetchedLogoUrl : $defaultLogoSvgUrl;
$brandLogoClass = $hasAdminLogo ? 'gt-sidebar-brand-custom-logo' : 'gt-sidebar-brand-svg';
?>
<div class="gt-sidebar-brand-container">
    <a href="<?php echo htmlspecialchars($brandHref, ENT_QUOTES, 'UTF-8'); ?>"
       class="gt-sidebar-brand"
       title="<?php echo htmlspecialchars($brandTitle, ENT_QUOTES, 'UTF-8'); ?>">
        <span class="gt-sidebar-logo-wrap">
            <img src="<?php echo htmlspecialchars($brandLogoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                 alt=""
                 class="<?php echo $brandLogoClass; ?>"
                 width="56"
                 height="56"
                 loading="eager"
                 decoding="async"
                 onerror="if(this.dataset.fallbackApplied!=='1'){this.dataset.fallbackApplied='1';this.src='<?php echo htmlspecialchars($defaultLogoSvgUrl, ENT_QUOTES, 'UTF-8'); ?>';this.className='gt-sidebar-brand-svg';}">
        </span>
        <span class="gt-sidebar-brand-divider" aria-hidden="true"></span>
        <span class="gt-sidebar-brand-copy">
            <span class="gt-sidebar-wordmark">
                <span class="gt-wordmark-grad">Grad</span><span class="gt-wordmark-track">Track</span>
            </span>
            <span class="gt-sidebar-subtitle">FYP Management System</span>
        </span>
    </a>
    <?php if (!empty($desktopCollapseBtnId)): ?>
        <button type="button"
                class="gt-sidebar-collapse-btn d-none d-lg-inline-flex"
                id="<?php echo htmlspecialchars($desktopCollapseBtnId, ENT_QUOTES, 'UTF-8'); ?>"
                title="Hide Sidebar"
                aria-label="Hide Sidebar">
            <i class="bi bi-layout-sidebar" aria-hidden="true"></i>
        </button>
    <?php endif; ?>
    <button type="button"
            class="gt-sidebar-close-btn d-lg-none"
            id="<?php echo htmlspecialchars($closeBtnId, ENT_QUOTES, 'UTF-8'); ?>"
            aria-label="Close Sidebar">
        <i class="bi bi-x-lg"></i>
    </button>
</div>

