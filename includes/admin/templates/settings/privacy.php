<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Option;
use WP_Statistics\Components\View;
use WP_Statistics\Service\Integrations\CookieHoldInstaller;
use WP_Statistics\Service\Integrations\IntegrationHelper;

$isWpConsentApiActive    = IntegrationHelper::getIntegration('wp_consent_api')->isActive();
$compatiblePlugins       = IntegrationHelper::getIntegration('wp_consent_api')->getCompatiblePlugins();
$consentIntegration      = Option::get('consent_integration');
$consentWarning          = IntegrationHelper::getConfigurationWarning();
$cookieHoldInstaller     = new CookieHoldInstaller();
$cookieHoldPromo         = $cookieHoldInstaller->getPromoState();
$showCookieHoldPromo     = $cookieHoldInstaller->shouldShowPromo($cookieHoldPromo);
$showCookieHoldFinish    = $consentIntegration === 'cookiehold'
    && IntegrationHelper::isIntegrationActive('cookiehold')
    && empty($cookieHoldPromo['setup_done'])
    && !empty($cookieHoldPromo['setup_url']);
?>

    <?php if ($showCookieHoldPromo) : ?>
    <script type="text/javascript">
        document.addEventListener('DOMContentLoaded', function () {
            ['anonymize_ips', 'hash_ips'].forEach(function (id) {
                var box = document.getElementById(id);
                var hint = document.querySelector('.wps-cookiehold-ip-hint[data-for="' + id + '"]');
                if (!box || !hint) return;
                box.addEventListener('change', function () {
                    hint.classList.toggle('wps-hide', box.checked);
                });
            });
        });
    </script>
    <?php endif; ?>

    <script type="text/javascript">
        const toggleConsentIntegration = () => {
            const selectElement = document.getElementById('consent_integration');
            const anonymousTracking = document.getElementById('wps-anonymous-tracking');
            const updateVisibility = (element, shouldShow) => {
                element.classList.toggle('wps-hide', !shouldShow);
            };
            switch (selectElement.value) {
                case 'borlabs_cookie':
                    updateVisibility(anonymousTracking, true);
                    break;
                default:
                    updateVisibility(anonymousTracking, false);
                    break;
            }
        };
        jQuery(document).ready(() => {
            jQuery('#consent_integration').on('change', toggleConsentIntegration);
            toggleConsentIntegration(); // Initialize on page load
        });

    </script>
    <h2 class="wps-settings-box__title">
    <span>
        <?php esc_html_e('Privacy & Data Protection', 'wp-statistics'); ?>
     </span>
        <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/data-protection-settings/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings') ?>" target="_blank"><?php esc_html_e('View Guide', 'wp-statistics'); ?></a>
    </h2>
    <div class="postbox">
        <table class="form-table">
            <tbody>
            <tr class="wps-settings-box_head">
                <th scope="row" colspan="2"><h3><?php esc_html_e('Data Protection', 'wp-statistics'); ?></h3></th>
            </tr>

            <tr data-id="anonymize_ip_addresses_tr">
                <th scope="row">
                <span class="wps-setting-label">
                    <span>
                        <?php esc_html_e('Anonymize IP Addresses', 'wp-statistics'); ?>
                        <?php if (\WP_STATISTICS\Option::get('privacy_audit')): ?>
                            <a class="wps-tooltip" title="<?php esc_html_e('Affects visitor privacy. See the Privacy Audit page for details.', 'wp-statistics') ?>"><i class="wps-tooltip-icon privacy"></i></a>
                        <?php endif ?>
                    </span>
                </span>
                </th>
                <td>
                    <input id="anonymize_ips" type="checkbox" value="1" name="wps_anonymize_ips" <?php echo WP_STATISTICS\Option::get('anonymize_ips') == true ? "checked='checked'" : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <label for="anonymize_ips"><?php esc_html_e('Enable', 'wp-statistics'); ?></label>
                    <p class="description"><?php echo __('Masks the last segment of a user\'s IP address for privacy, which helps with GDPR by never storing the full IP. More details can be found at <a href="https://wp-statistics.com/resources/avoiding-pii-data-collection/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings" target="_blank">Avoiding PII Data Collection.</a>', 'wp-statistics');  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped		 ?></p>
                    <?php if ($showCookieHoldPromo) : ?>
                    <p class="description wps-cookiehold-ip-hint wps-hide" data-for="anonymize_ips" style="color:#b86e00;font-weight:600"><?php esc_html_e('You may now need consent. Get CookieHold.', 'wp-statistics'); ?> <a href="#wps-cookiehold-anchor"><?php esc_html_e('See how', 'wp-statistics'); ?></a></p>
                    <?php endif; ?>
                </td>
            </tr>

            <tr data-id="hash_ip_addresses_tr">
                <th scope="row">
                <span class="wps-setting-label">
                    <span>
                        <?php esc_html_e('Hash IP Addresses', 'wp-statistics'); ?>
                        <?php if (\WP_STATISTICS\Option::get('privacy_audit')): ?>
                            <a class="wps-tooltip" title="<?php esc_html_e('Affects visitor privacy. See the Privacy Audit page for details.', 'wp-statistics') ?>"><i class="wps-tooltip-icon privacy"></i></a>
                        <?php endif ?>
                    </span>
                </span>
                </th>
                <td>
                    <input id="hash_ips" type="checkbox" value="1" name="wps_hash_ips" <?php echo WP_STATISTICS\Option::get('hash_ips') == true ? "checked='checked'" : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <label for="hash_ips"><?php esc_html_e('Enable', 'wp-statistics'); ?></label>
                    <p class="description"><?php echo __('Transforms IP addresses into a unique, non-reversible string using a secure algorithm, which helps with data privacy rules. For an in-depth explanation, refer to <a href="https://wp-statistics.com/resources/counting-unique-visitors-without-cookies/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings" target="_blank">Counting Unique Visitors Without Cookies</a>.', 'wp-statistics');  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped		 ?></p>
                    <?php if ($showCookieHoldPromo) : ?>
                    <p class="description wps-cookiehold-ip-hint wps-hide" data-for="hash_ips" style="color:#b86e00;font-weight:600"><?php esc_html_e('You may now need consent. Get CookieHold.', 'wp-statistics'); ?> <a href="#wps-cookiehold-anchor"><?php esc_html_e('See how', 'wp-statistics'); ?></a></p>
                    <?php endif; ?>
                </td>
            </tr>
            </tbody>
        </table>
    </div>
    <div class="postbox">
        <table class="form-table">
            <tbody>
            <tr class="wps-settings-box_head">
                <th scope="row" colspan="2"><h3><?php esc_html_e('Privacy Compliance', 'wp-statistics'); ?></h3></th>
            </tr>

            <tr data-id="privacy_audit_tr">
                <th scope="row">
                    <span class="wps-setting-label"><?php esc_html_e('Privacy Audit', 'wp-statistics'); ?></span>
                </th>

                <td>
                    <input id="privacy_audit" type="checkbox" value="1" name="wps_privacy_audit" <?php checked(WP_STATISTICS\Option::get('privacy_audit')) ?>>
                    <label for="privacy_audit"><?php esc_html_e('Enable', 'wp-statistics'); ?></label>
                    <p class="description"><?php esc_html_e('Checking WP Statistics settings for privacy compliance.', 'wp-statistics'); ?></p>
                </td>
            </tr>

            </tbody>
        </table>
    </div>
    <div class="postbox">
        <table class="form-table">
            <tbody>
            <tr class="wps-settings-box_head">
                <th scope="row" colspan="2"><h3><?php esc_html_e('User Preferences', 'wp-statistics'); ?></h3></th>
            </tr>

            <tr data-id="consent_level_integration_tr">
                <th scope="row">
                    <label for="consent_integration"><?php esc_html_e('Consent Plugin Integration', 'wp-statistics'); ?></label>
                </th>

                <td>
                    <select id="consent_integration" name="wps_consent_integration" <?php disabled(IntegrationHelper::isIntegrationActive('borlabs_cookie') && IntegrationHelper::getIntegration('borlabs_cookie')->isServiceInstalled()) ?>>
                        <option value="" <?php selected($consentIntegration, ''); ?>><?php esc_html_e('None', 'wp-statistics'); ?></option>

                        <?php foreach (IntegrationHelper::getAllIntegrations() as $integration) :
                            $key = $integration->getKey();
                            $name = $integration->getName();
                            $isSelectable = $integration->isSelectable();

                            // Modify WP Consent API option title
                            if ($key === 'wp_consent_api') {
                                $name = esc_html__('Via WP Consent API', 'wp-statistics');
                            }

                            // The saved choice stays selectable, so saving this page never clears it.
                            ?>
                            <option <?php disabled(!$isSelectable && $key !== $consentIntegration) ?> value="<?php echo esc_attr($key); ?>" <?php selected($consentIntegration, $key); ?>><?php echo esc_html($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e("Connect a consent plugin such as CookieHold, WP Consent API or Real Cookie Banner. WP Statistics then tracks only visitors who give consent, following your banner's settings.", 'wp-statistics'); ?></p>

                    <?php if ($showCookieHoldPromo) : ?>
                        <?php // The CookieHold card below already explains the next step, so no extra warning or help lines here. ?>
                    <?php elseif (!empty($consentWarning)) : ?>
                        <p class="description"><b><?php echo '⚠️ ' . esc_html($consentWarning); ?></b> <a target="_blank" href="https://wp-statistics.com/resources/integrating-wp-statistics-with-consent-management-plugins/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings"><?php esc_html_e('See compatible plugins', 'wp-statistics'); ?></a></p>
                    <?php elseif ($isWpConsentApiActive && empty($compatiblePlugins)) : ?>
                        <p class="description">
                            <b><?php echo wp_kses_post(__("⚠️ WP Consent API is active, but no compatible consent plugin is installed. WP Statistics won’t use consent until you add one. <a target='_blank' href='https://wp-statistics.com/resources/integrating-wp-statistics-with-consent-management-plugins/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings'>See compatible plugins</a>.", 'wp-statistics')); ?></b>
                        </p>
                    <?php else : ?>
                        <p class="description"><?php esc_html_e("To use this, install and activate a supported consent plugin.", 'wp-statistics'); ?></p>
                        <p class="description"><?php echo wp_kses_post(__("Need help? Read our <a target='_blank' href='https://wp-statistics.com/resources/integrating-wp-statistics-with-consent-management-plugins/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings'>setup guide</a>.", 'wp-statistics')); ?></p>
                    <?php endif; ?>

                    <span id="wps-cookiehold-anchor"></span>
                    <?php if ($showCookieHoldFinish) : ?>
                        <div class="wps-cookiehold-connected" data-slot="cookiehold-finish-setup">
                            <div class="wps-cookiehold-connected__icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" class="wps-cookiehold-logo" aria-hidden="true">
                                    <rect width="256" height="256" rx="52" fill="#ffe044" />
                                    <g fill="#103d32" transform="translate(128 128) scale(.814) translate(-128 -127)">
                                        <path fill-rule="evenodd" d="M155 19A112 112 0 1 0 237 96C214 98 195 83 199 63C171 67 150 47 155 19Z M96 98A13 13 0 0 1 109 111V133A13 13 0 0 1 83 133V111A13 13 0 0 1 96 98Z M158 98A13 13 0 0 1 171 111V133A13 13 0 0 1 145 133V111A13 13 0 0 1 158 98Z" />
                                    </g>
                                </svg>
                            </div>
                            <div class="wps-cookiehold-connected__body">
                                <div class="wps-cookiehold-connected__title-row">
                                    <span class="wps-cookiehold-connected__title"><?php esc_html_e('CookieHold is connected', 'wp-statistics'); ?></span>
                                    <span class="wps-cookiehold-connected__pill">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        <span><?php esc_html_e('Active', 'wp-statistics'); ?></span>
                                    </span>
                                </div>
                                <p class="wps-cookiehold-connected__desc">
                                    <?php esc_html_e('Open CookieHold to review your banner and detected services.', 'wp-statistics'); ?>
                                </p>
                            </div>
                            <a class="wps-cookiehold-connected__btn" href="<?php echo esc_url($cookieHoldPromo['setup_url']); ?>">
                                <span><?php esc_html_e('Finish setup', 'wp-statistics'); ?></span>
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="wps-cookiehold-arrow" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                            </a>
                        </div>
                    <?php endif; ?>

                    <?php
                    if ($showCookieHoldPromo) {
                        View::load('components/cookiehold-promo-card', [
                            'promo' => $cookieHoldPromo,
                        ]);
                    }
                    ?>
                </td>
            </tr>

            <tr id="wps-anonymous-tracking">
                <th scope="row">
                    <span class="wps-setting-label"><?php esc_html_e('Anonymous Tracking', 'wp-statistics'); ?></span>
                </th>

                <td>
                    <input id="anonymous_tracking" type="checkbox" value="1" name="wps_anonymous_tracking" <?php echo WP_STATISTICS\Option::get('anonymous_tracking', false) == true ? 'checked="checked"' : ''; ?> />
                    <label for="anonymous_tracking"><?php esc_html_e('Enable', 'wp-statistics'); ?></label>
                    <p class="description"><?php esc_html_e('When this option is enabled, WP Statistics masks and hashes IP addresses and keeps no user agent or user ID. Allowed URL parameters, such as utm_ tags, are still stored. With Borlabs Cookie, visits recorded after consent are anonymous; visitors who decline are not counted, because Borlabs Cookie does not load the tracker for them. With CookieYes, visitors who decline are not counted.', 'wp-statistics'); ?></p>
                    <p class="description"><?php echo wp_kses_post(__('<b>Note</b>: This feature is currently in beta and changes what visitor data is collected. Review your configuration against the legal requirements that apply in your jurisdiction.', 'wp-statistics')); ?></p>
                </td>
            </tr>

            <tr data-id="do_not_track_tr">
                <th scope="row">
                    <span class="wps-setting-label"><?php esc_html_e('Do Not Track (DNT)', 'wp-statistics'); ?></span>
                </th>

                <td>
                    <input id="do_not_track" type="checkbox" value="1" name="wps_do_not_track" <?php echo WP_STATISTICS\Option::get('do_not_track') == true ? "checked='checked'" : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <label for="do_not_track"><?php esc_html_e('Enable', 'wp-statistics'); ?></label>
                    <p class="description"><?php esc_html_e("Respects the visitor's browser setting to not track their web activity. Privacy laws like GDPR do not mandate this feature, but activating it demonstrates a commitment to privacy. Be aware that with DNT respected, information from visitors preferring not to be tracked will not be collected.", 'wp-statistics'); ?></p>
                </td>
            </tr>

            </tbody>
        </table>
    </div>
<?php submit_button(esc_html__('Update', 'wp-statistics'), 'wps-button wps-button--primary', 'submit', '', array('id' => 'privacy_submit', 'OnClick' => "var wpsCurrentTab = getElementById('wps_current_tab'); wpsCurrentTab.value='privacy-settings'")); ?>