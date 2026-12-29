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
                    <p class="description"><?php esc_html_e("Enable integration with supported consent management plugins, such as CookieHold, WP Consent API and Real Cookie Banner, to ensure WP Statistics respects user privacy preferences. When enabled, WP Statistics will only track data based on the consent settings provided by your active consent management plugin.", 'wp-statistics'); ?></p>

                    <?php if (!empty($consentWarning)) : ?>
                        <p class="description"><b><?php echo '⚠️ ' . esc_html($consentWarning); ?></b> <a target="_blank" href="https://wp-statistics.com/resources/integrating-wp-statistics-with-consent-management-plugins/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings"><?php esc_html_e('See compatible plugins', 'wp-statistics'); ?></a></p>
                    <?php elseif ($isWpConsentApiActive && empty($compatiblePlugins)) : ?>
                        <p class="description">
                            <b><?php echo wp_kses_post(__("⚠️ WP Consent API is active, but no compatible consent plugin is installed. WP Statistics won’t use consent until you add one. <a target='_blank' href='https://wp-statistics.com/resources/integrating-wp-statistics-with-consent-management-plugins/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings'>See compatible plugins</a>.", 'wp-statistics')); ?></b>
                        </p>
                    <?php else : ?>
                        <p class="description"><?php esc_html_e("Note: To use this feature, you must install and activate one of the supported consent management plugins.", 'wp-statistics'); ?></p>
                        <p class="description"><?php echo wp_kses_post(__("For step-by-step setup, refer to our <a target='_blank' href='https://wp-statistics.com/resources/integrating-wp-statistics-with-consent-management-plugins/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings'>detailed guide</a>.", 'wp-statistics')); ?></p>
                    <?php endif; ?>

                    <?php if ($showCookieHoldFinish) : ?>
                        <div class="wps-cookiehold-notice wps-cookiehold-notice--success">
                            <span class="wps-cookiehold-notice__text">
                                <?php esc_html_e('CookieHold is connected. Open CookieHold to review your banner and detected services.', 'wp-statistics'); ?>
                            </span>
                            <a class="wps-button wps-button--default wps-cookiehold-notice__action" href="<?php echo esc_url($cookieHoldPromo['setup_url']); ?>">
                                <?php esc_html_e('Finish CookieHold setup', 'wp-statistics'); ?>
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