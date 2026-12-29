<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Menus;
use WP_Statistics\Service\Admin\CookieHoldAjaxHandler;

/**
 * Compact contextual CookieHold suggestion card for Privacy Audit -> Consent item.
 * Note: keep straight ASCII quotes only (enforced by Test_PrivacyAuditConsent).
 *
 * @var array $promo State array from CookieHoldInstaller::getPromoState().
 */

$hasOtherBanner  = !empty($promo['has_other_banner']);
$canImportSafely = !empty($promo['import_source']) && !empty($promo['can_activate_beside_banner']);
$bannerName      = !empty($promo['active_banner_name'])
    ? (string) $promo['active_banner_name']
    : __('consent plugin', 'wp-statistics');

$title = $hasOtherBanner
    ? __('Switch to CookieHold', 'wp-statistics')
    : __('Need a consent plugin? Try CookieHold', 'wp-statistics');

if ($hasOtherBanner && $canImportSafely) {
    $description = sprintf(
        /* translators: %s: active consent plugin name, e.g. "Complianz". */
        __('CookieHold is our free GDPR & CCPA consent plugin built to work natively with WP Statistics, and it can import your %s setup in one step.', 'wp-statistics'),
        $bannerName
    );
} elseif ($hasOtherBanner) {
    $description = __('CookieHold is our free GDPR & CCPA consent plugin built by VeronaLabs to connect directly to WP Statistics.', 'wp-statistics');
} else {
    $description = __('CookieHold is our free GDPR & CCPA consent plugin built by VeronaLabs to work natively with WP Statistics.', 'wp-statistics');
}

$ctaLabel    = $hasOtherBanner
    ? __('Switch to CookieHold', 'wp-statistics')
    : __('Set up CookieHold', 'wp-statistics');
$settingsUrl = Menus::admin_url('settings', ['tab' => 'privacy-settings']) . '#consent_integration';
$nonce       = wp_create_nonce(CookieHoldAjaxHandler::NONCE_ACTION);
$ajaxUrl     = admin_url('admin-ajax.php');

$logoSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" class="wps-cookiehold-logo" aria-hidden="true">'
    . '<rect width="256" height="256" rx="52" fill="#ffe044" />'
    . '<g fill="#103d32" transform="translate(128 128) scale(.814) translate(-128 -127)">'
    . '<path fill-rule="evenodd" d="M155 19A112 112 0 1 0 237 96C214 98 195 83 199 63C171 67 150 47 155 19Z M96 98A13 13 0 0 1 109 111V133A13 13 0 0 1 83 133V111A13 13 0 0 1 96 98Z M158 98A13 13 0 0 1 171 111V133A13 13 0 0 1 145 133V111A13 13 0 0 1 158 98Z" />'
    . '</g></svg>';
?>

<div
    class="wps-cookiehold-promo wps-cookiehold-promo--compact"
    data-slot="cookiehold-audit-promo"
    data-ajax-url="<?php echo esc_url($ajaxUrl); ?>"
    data-nonce="<?php echo esc_attr($nonce); ?>"
>
    <div class="wps-cookiehold-promo__inner">
        <div class="wps-cookiehold-promo__header">
            <div class="wps-cookiehold-promo__icon wps-cookiehold-promo__icon--sm">
                <?php echo $logoSvg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
            </div>
            <div class="wps-cookiehold-promo__body">
                <div class="wps-cookiehold-promo__title-row">
                    <span class="wps-cookiehold-promo__title"><?php echo esc_html($title); ?><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" role="img" aria-label="<?php esc_attr_e('Verified: official WP Statistics integration', 'wp-statistics'); ?>" style="vertical-align:-4px;margin-left:6px"><path fill="#1a6fe0" d="M23 12l-2.44-2.79.34-3.69-3.61-.82-1.89-3.2L12 2.96 8.6 1.5 6.71 4.69 3.1 5.5l.34 3.7L1 12l2.44 2.79-.34 3.7 3.61.82L8.6 22.5l3.4-1.47 3.4 1.46 1.89-3.19 3.61-.82-.34-3.69L23 12zm-12.91 4.72l-3.8-3.81 1.48-1.48 2.32 2.33 5.85-5.87 1.48 1.48-7.33 7.35z"/></svg></span>
                    <span class="wps-cookiehold-promo__badge"><?php esc_html_e('Free on WordPress.org', 'wp-statistics'); ?></span>
                </div>
                <p class="wps-cookiehold-promo__desc"><?php echo esc_html($description); ?></p>
                <div class="wps-cookiehold-promo__actions">
                    <a class="wps-button wps-button--default wps-cookiehold-promo__btn" href="<?php echo esc_url($settingsUrl); ?>">
                        <?php echo esc_html($ctaLabel); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
