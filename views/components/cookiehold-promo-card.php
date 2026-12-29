<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Service\Admin\CookieHoldAjaxHandler;
use WP_Statistics\Service\Integrations\CookieHoldInstaller;

/**
 * Contextual CookieHold setup / switch card and confirmation modal for Settings -> Privacy.
 *
 * @var array $promo State array from CookieHoldInstaller::getPromoState().
 */

$wpOrgUrl         = !empty($promo['wp_org_url']) ? $promo['wp_org_url'] : CookieHoldInstaller::WP_ORG_URL;
$learnMoreUrl     = !empty($promo['learn_more_url']) ? $promo['learn_more_url'] : CookieHoldInstaller::LEARN_MORE_URL;
$hasOtherBanner   = !empty($promo['has_other_banner']);
$canImportSafely  = !empty($promo['import_source']) && !empty($promo['can_activate_beside_banner']);
$status           = isset($promo['status']) ? (string) $promo['status'] : 'not_installed';
$isActivatingOnly = $status === 'inactive';
$isPausedForSetup = $status === 'paused_for_setup';
$canInstall       = !empty($promo['can_install']);
$canActivate      = !empty($promo['can_activate']);
$bannerName       = !empty($promo['active_banner_name'])
    ? (string) $promo['active_banner_name']
    : __('your current consent plugin', 'wp-statistics');

if ($isPausedForSetup) {
    $canOneClick = false;
} elseif (!$hasOtherBanner) {
    $canOneClick = $isActivatingOnly ? $canActivate : ($canInstall && $canActivate);
} elseif ($canImportSafely) {
    $canOneClick = $isActivatingOnly ? $canActivate : ($canInstall && $canActivate);
} else {
    // Non-importable banner, or CookieHold with previously completed setup:
    // only offer download when not yet installed (never activate live beside another banner).
    $canOneClick = $status === 'not_installed' && $canInstall;
}

$title = $hasOtherBanner
    ? __('Switch to CookieHold', 'wp-statistics')
    : __('CookieHold: GDPR & CCPA consent', 'wp-statistics');

if (!$hasOtherBanner) {
    $description = __('Need a cookie banner? Our free consent plugin is built by VeronaLabs to work natively with WP Statistics.', 'wp-statistics');
} elseif ($canImportSafely) {
    $description = sprintf(
        /* translators: %s: active consent plugin name, e.g. "Complianz". */
        __('Our free consent plugin works natively with WP Statistics and can import your %s setup in one step. Your current banner stays active until you finish importing.', 'wp-statistics'),
        $bannerName
    );
} else {
    $description = __('Our free consent plugin connects directly to WP Statistics with no WP Consent API bridge needed.', 'wp-statistics');
}

if ($canImportSafely) {
    $highlights = [
        sprintf(
            /* translators: %s: active consent plugin name, e.g. "Complianz". */
            __('Import your %s setup in one step', 'wp-statistics'),
            $bannerName
        ),
        __('No double banners during migration', 'wp-statistics'),
        __('Direct WP Statistics integration', 'wp-statistics'),
    ];
} elseif ($hasOtherBanner) {
    $highlights = [
        __('Direct WP Statistics integration', 'wp-statistics'),
        __('No WP Consent API bridge required', 'wp-statistics'),
        __('Free on WordPress.org · no visitor limits', 'wp-statistics'),
    ];
} else {
    $highlights = [
        __('Direct WP Statistics integration', 'wp-statistics'),
        __('Blocks trackers & keeps proof logs', 'wp-statistics'),
        __('Free on WordPress.org · no visitor limits', 'wp-statistics'),
    ];
}

if (!$hasOtherBanner) {
    $primaryButtonLabel = $isActivatingOnly
        ? __('Activate & connect CookieHold', 'wp-statistics')
        : __('Install & connect CookieHold', 'wp-statistics');
    $confirmDialogTitle = $isActivatingOnly
        ? __('Activate and connect CookieHold?', 'wp-statistics')
        : __('Install and connect CookieHold?', 'wp-statistics');
    $confirmDialogSteps = [
        $isActivatingOnly
            ? __('Activate the CookieHold plugin already installed on this site.', 'wp-statistics')
            : __('Download and activate the free CookieHold plugin from WordPress.org.', 'wp-statistics'),
        __('Set Consent Plugin Integration to CookieHold so WP Statistics follows visitors\' CookieHold choices.', 'wp-statistics'),
        __('You can review your banner in CookieHold or deactivate it anytime from Plugins.', 'wp-statistics'),
    ];
    $confirmButtonLabel = $isActivatingOnly
        ? __('Activate & connect', 'wp-statistics')
        : __('Install & connect', 'wp-statistics');
} elseif ($canImportSafely) {
    $primaryButtonLabel = $isActivatingOnly
        ? __('Activate & import setup', 'wp-statistics')
        : __('Install CookieHold & import setup', 'wp-statistics');
    $confirmDialogTitle = $isActivatingOnly
        /* translators: %s: active consent plugin name, e.g. "Complianz". */
        ? sprintf(__('Activate CookieHold to import from %s?', 'wp-statistics'), $bannerName)
        /* translators: %s: active consent plugin name, e.g. "Complianz". */
        : sprintf(__('Install CookieHold to import from %s?', 'wp-statistics'), $bannerName);
    $confirmDialogSteps = [
        $isActivatingOnly
            ? __('Activate CookieHold on this site.', 'wp-statistics')
            : __('Download and activate the free CookieHold plugin from WordPress.org.', 'wp-statistics'),
        sprintf(
            /* translators: %s: active consent plugin name, e.g. "Complianz". */
            __('CookieHold stays paused on visitor pages while %s is active, so visitors won\'t see two banners.', 'wp-statistics'),
            $bannerName
        ),
        sprintf(
            /* translators: 1: active consent plugin name, e.g. "Complianz"; 2: active consent plugin name. */
            __('Open CookieHold next to import your %1$s settings and deactivate %2$s when ready.', 'wp-statistics'),
            $bannerName,
            $bannerName
        ),
    ];
    $confirmButtonLabel = $isActivatingOnly
        ? __('Activate & prepare import', 'wp-statistics')
        : __('Install & prepare import', 'wp-statistics');
} else {
    $primaryButtonLabel = __('Install CookieHold', 'wp-statistics');
    $confirmDialogTitle = __('Install CookieHold from WordPress.org?', 'wp-statistics');
    $confirmDialogSteps = [
        __('Download the free CookieHold plugin from WordPress.org without activating it.', 'wp-statistics'),
        sprintf(
            /* translators: %s: active consent plugin name, e.g. "Cookiebot". */
            __('%s stays active and unchanged until you are ready to switch.', 'wp-statistics'),
            $bannerName
        ),
        sprintf(
            /* translators: %s: active consent plugin name, e.g. "Cookiebot". */
            __('After installation, deactivate %s on the Plugins page before activating CookieHold.', 'wp-statistics'),
            $bannerName
        ),
    ];
    $confirmButtonLabel = __('Install CookieHold', 'wp-statistics');
}

$workingButtonLabel = $isActivatingOnly
    ? __('Activating CookieHold...', 'wp-statistics')
    : __('Installing CookieHold...', 'wp-statistics');

$showInstalledNextStep = $hasOtherBanner && !$canImportSafely && $status === 'inactive';
$showImportLink        = $isPausedForSetup && $canImportSafely;
$showFinishSetupLink   = $isPausedForSetup && !$canImportSafely;
$nonce                 = wp_create_nonce(CookieHoldAjaxHandler::NONCE_ACTION);
$ajaxUrl               = admin_url('admin-ajax.php');
$modalId               = 'wps-cookiehold-install-modal';

$logoSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" class="wps-cookiehold-logo" aria-hidden="true">'
    . '<rect width="256" height="256" rx="52" fill="#ffe044" />'
    . '<g fill="#103d32" transform="translate(128 128) scale(.814) translate(-128 -127)">'
    . '<path fill-rule="evenodd" d="M155 19A112 112 0 1 0 237 96C214 98 195 83 199 63C171 67 150 47 155 19Z M96 98A13 13 0 0 1 109 111V133A13 13 0 0 1 83 133V111A13 13 0 0 1 96 98Z M158 98A13 13 0 0 1 171 111V133A13 13 0 0 1 145 133V111A13 13 0 0 1 158 98Z" />'
    . '</g></svg>';

$checkSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" class="wps-cookiehold-check" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';

$externalSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="wps-cookiehold-ext" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>';
?>

<section
    class="wps-cookiehold-promo"
    data-slot="cookiehold-promo-card"
    data-ajax-url="<?php echo esc_url($ajaxUrl); ?>"
    data-nonce="<?php echo esc_attr($nonce); ?>"
    data-wp-org-url="<?php echo esc_url($wpOrgUrl); ?>"
    data-label-open-import="<?php echo esc_attr__('Open CookieHold import', 'wp-statistics'); ?>"
    data-label-open-plugins="<?php echo esc_attr__('Open Plugins', 'wp-statistics'); ?>"
    data-label-generic-error="<?php echo esc_attr__('Could not install CookieHold right now. You can install it from Plugins > Add New.', 'wp-statistics'); ?>"
    aria-label="<?php esc_attr_e('CookieHold consent plugin', 'wp-statistics'); ?>"
>
    <div class="wps-cookiehold-promo__inner">
        <div class="wps-cookiehold-promo__header">
            <div class="wps-cookiehold-promo__icon">
                <?php echo $logoSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
            </div>
            <div class="wps-cookiehold-promo__body">
                <div class="wps-cookiehold-promo__title-row">
                    <span class="wps-cookiehold-promo__title"><?php echo esc_html($title); ?><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" role="img" aria-label="<?php esc_attr_e('Verified: official WP Statistics integration', 'wp-statistics'); ?>" style="vertical-align:-4px;margin-left:6px"><path fill="#1a6fe0" d="M23 12l-2.44-2.79.34-3.69-3.61-.82-1.89-3.2L12 2.96 8.6 1.5 6.71 4.69 3.1 5.5l.34 3.7L1 12l2.44 2.79-.34 3.7 3.61.82L8.6 22.5l3.4-1.47 3.4 1.46 1.89-3.19 3.61-.82-.34-3.69L23 12zm-12.91 4.72l-3.8-3.81 1.48-1.48 2.32 2.33 5.85-5.87 1.48 1.48-7.33 7.35z"/></svg></span>
                    <span class="wps-cookiehold-promo__badge"><?php esc_html_e('Free on WordPress.org', 'wp-statistics'); ?></span>
                </div>
                <p class="wps-cookiehold-promo__desc"><?php echo esc_html($description); ?></p>
            </div>
        </div>

        <ul class="wps-cookiehold-promo__highlights">
            <?php foreach ($highlights as $item) : ?>
                <li class="wps-cookiehold-promo__highlight">
                    <?php echo $checkSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
                    <span><?php echo esc_html($item); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="wps-cookiehold-notice wps-cookiehold-notice--success js-wps-cookiehold-result" role="status" hidden>
            <span class="wps-cookiehold-notice__icon" aria-hidden="true">
                <?php echo $checkSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
            </span>
            <span class="wps-cookiehold-notice__text js-wps-cookiehold-result-message"></span>
        </div>

        <?php if ($showInstalledNextStep) : ?>
            <div class="wps-cookiehold-notice wps-cookiehold-notice--neutral js-wps-cookiehold-installed-note">
                <span class="wps-cookiehold-notice__text">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: %s: active consent plugin name(s), e.g. "Cookiebot". */
                        __('CookieHold is installed. Deactivate %s on the Plugins page, then activate CookieHold.', 'wp-statistics'),
                        $bannerName
                    ));
                    ?>
                </span>
            </div>
        <?php endif; ?>

        <div class="wps-cookiehold-promo__actions">
            <?php if ($showImportLink) : ?>
                <a class="wps-button wps-button--primary wps-cookiehold-promo__btn js-wps-cookiehold-primary" href="<?php echo esc_url($promo['setup_url']); ?>">
                    <?php esc_html_e('Open CookieHold import', 'wp-statistics'); ?>
                </a>
            <?php elseif ($showFinishSetupLink) : ?>
                <a class="wps-button wps-button--primary wps-cookiehold-promo__btn js-wps-cookiehold-primary" href="<?php echo esc_url($promo['setup_url']); ?>">
                    <?php esc_html_e('Finish CookieHold setup', 'wp-statistics'); ?>
                </a>
            <?php elseif ($showInstalledNextStep) : ?>
                <a class="wps-button wps-button--default wps-cookiehold-promo__btn js-wps-cookiehold-primary" href="<?php echo esc_url($promo['plugins_url']); ?>">
                    <?php esc_html_e('Open Plugins', 'wp-statistics'); ?>
                </a>
            <?php elseif ($canOneClick) : ?>
                <button
                    type="button"
                    class="wps-button wps-button--primary wps-cookiehold-promo__btn js-wps-cookiehold-open-modal js-wps-cookiehold-primary"
                    data-modal-id="<?php echo esc_attr($modalId); ?>"
                >
                    <?php echo esc_html($primaryButtonLabel); ?>
                </button>
            <?php else : ?>
                <a class="wps-button wps-button--default wps-cookiehold-promo__btn" href="<?php echo esc_url($wpOrgUrl); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('View CookieHold on WordPress.org', 'wp-statistics'); ?>
                </a>
            <?php endif; ?>

            <?php if ($canOneClick || $showImportLink || $showFinishSetupLink || $showInstalledNextStep) : ?>
                <a class="wps-button wps-button--default wps-cookiehold-promo__btn" href="<?php echo esc_url($learnMoreUrl); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Learn more', 'wp-statistics'); ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($canOneClick) : ?>
    <div
        id="<?php echo esc_attr($modalId); ?>"
        class="wps-modal wps-modal--confirmation wps-cookiehold-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="wps-cookiehold-modal-title"
        data-ajax-url="<?php echo esc_url($ajaxUrl); ?>"
        data-nonce="<?php echo esc_attr($nonce); ?>"
        data-label-default="<?php echo esc_attr($confirmButtonLabel); ?>"
        data-label-working="<?php echo esc_attr($workingButtonLabel); ?>"
        data-label-generic-error="<?php echo esc_attr__('Could not install CookieHold right now. You can install it from Plugins > Add New.', 'wp-statistics'); ?>"
    >
        <div class="wps-modal__overlay js-wps-cookiehold-close-modal"></div>
        <div class="wps-modal__content">
            <button
                type="button"
                class="wps-modal__close js-wps-cookiehold-close-modal"
                aria-label="<?php esc_attr_e('Close modal', 'wp-statistics'); ?>"
            ></button>

            <div class="wps-cookiehold-modal__head">
                <div class="wps-cookiehold-modal__title-row">
                    <div class="wps-cookiehold-modal__icon">
                        <?php echo $logoSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
                    </div>
                    <h2 id="wps-cookiehold-modal-title" class="wps-cookiehold-modal__title">
                        <?php echo esc_html($confirmDialogTitle); ?>
                    </h2>
                </div>
                <p class="wps-cookiehold-modal__subtitle">
                    <?php esc_html_e('CookieHold is an optional free WordPress plugin by VeronaLabs, hosted on WordPress.org.', 'wp-statistics'); ?>
                </p>
            </div>

            <ul class="wps-cookiehold-modal__steps">
                <?php foreach ($confirmDialogSteps as $step) : ?>
                    <li class="wps-cookiehold-modal__step">
                        <span class="wps-cookiehold-modal__step-icon" aria-hidden="true">
                            <?php echo $checkSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
                        </span>
                        <span class="wps-cookiehold-modal__step-text"><?php echo esc_html($step); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <p class="wps-cookiehold-modal__meta">
                <span><?php esc_html_e('Plugin directory page:', 'wp-statistics'); ?></span>
                <a href="<?php echo esc_url($wpOrgUrl); ?>" target="_blank" rel="noopener noreferrer">
                    <span>wordpress.org/plugins/cookiehold</span>
                    <?php echo $externalSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
                </a>
            </p>

            <div class="wps-alert wps-alert__danger wps-cookiehold-modal__error js-wps-cookiehold-error" role="alert" hidden>
                <span class="js-wps-cookiehold-error-text"></span>
                <a href="<?php echo esc_url($wpOrgUrl); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('View on WordPress.org', 'wp-statistics'); ?>
                </a>
            </div>

            <div class="wps-modal__footer wps-cookiehold-modal__footer">
                <button
                    type="button"
                    class="wps-modal__button wps-modal__button--secondary wps-modal__button--cancel wps-cookiehold-modal__btn js-wps-cookiehold-close-modal"
                >
                    <?php esc_html_e('Cancel', 'wp-statistics'); ?>
                </button>
                <button
                    type="button"
                    class="wps-modal__button wps-modal__button--primary wps-cookiehold-modal__confirm wps-cookiehold-modal__btn js-wps-cookiehold-confirm"
                >
                    <?php echo esc_html($confirmButtonLabel); ?>
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>
