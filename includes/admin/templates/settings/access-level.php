<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\User;

global $wp_roles;
?>
    <h2 class="wps-settings-box__title">
        <span><?php esc_html_e('Roles & Permissions', 'wp-statistics'); ?></span>
        <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/access-control-settings/?utm_source=wp-statistics&utm_medium=link&utm_campaign=settings') ?>" target="_blank"><?php esc_html_e('View Guide', 'wp-statistics'); ?></a>
    </h2>

    <div class="postbox">
        <table class="form-table">
            <tbody>
            <tr class="wps-settings-box_head">
                <th scope="row" colspan="2">
                    <h3><?php esc_html_e('Roles & Permissions', 'wp-statistics'); ?></h3>
                </th>
            </tr>
            <?php

            //Get List Of Capability
            foreach ($wp_roles->roles as $role) {
                $cap_list = $role['capabilities'];
                foreach ($cap_list as $key => $cap) {

                    //remove level_ from List
                    if (substr($key, 0, 6) != 'level_') {
                        $all_caps[$key] = 1;
                    }
                }
            }

            ksort($all_caps);
            $read_cap    = WP_STATISTICS\Option::get('read_capability', 'manage_options');
            $option_list = '';
            foreach ($all_caps as $key => $cap) {
                if ($key == $read_cap) {
                    $selected = " SELECTED";
                } else {
                    $selected = "";
                }

                $disabled = '';

                if (!User::checkUserCapability($key)) {
                    $disabled = 'disabled';
                }

                $option_list .= sprintf(
                    '<option value="%1$s" %2$s %3$s>%4$s</option>',
                    esc_attr($key),
                    $selected,
                    esc_attr($disabled),
                    esc_attr($key)
                );
            }
            ?>
            <tr data-id="minimum_role_to_view_statistics_tr">
                <th scope="row">
                    <label for="wps_read_capability"><?php esc_html_e('Minimum Role to View Statistics', 'wp-statistics') ?></label>
                </th>
                <td>
                    <select dir="ltr" id="wps_read_capability" name="wps_read_capability"><?php echo $option_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                        ?></select>
                    <p class="description"><?php esc_html_e('Select the least privileged user role allowed to view WP Statistics. Note that higher roles will also have this permission.', 'wp-statistics') ?></p>
                </td>
            </tr>

            <?php
            $manage_cap = WP_STATISTICS\Option::get('manage_capability', 'manage_options');
            foreach ($all_caps as $key => $cap) {
                if ($key == $manage_cap) {
                    $selected = " SELECTED";
                } else {
                    $selected = "";
                }

                $disabled = '';

                if (!User::checkUserCapability($key)) {
                    $disabled = 'disabled';
                }

                $option_list .= sprintf(
                    '<option value="%1$s" %2$s %3$s>%4$s</option>',
                    esc_attr($key),
                    $selected,
                    esc_attr($disabled),
                    esc_attr($key)
                );
            }
            ?>
            <tr data-id="minimum_role_to_manage_settings_tr">
                <th scope="row">
                    <label for="wps_manage_capability"><?php esc_html_e('Minimum Role to Manage Settings', 'wp-statistics') ?></label>
                </th>
                <td>
                    <select dir="ltr" id="wps_manage_capability" name="wps_manage_capability"><?php echo $option_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                        ?></select>
                    <p class="description"><?php esc_html_e('Select the least privileged user role allowed to change WP Statistics settings. This should typically be reserved for trusted roles.', 'wp-statistics') ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row" colspan="2">
                    <p class="description"><?php /* translators: %s: string value */ echo sprintf(__('For a deeper understanding of user roles and capabilities in WordPress, you can refer to the <a target="_blank" href="%s">WordPress Roles and Capabilities</a> page.', 'wp-statistics'), 'https://wordpress.org/support/article/roles-and-capabilities/');  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped	 ?></p>
                    <p class="description"><b><?php esc_html_e('Hints on Capabilities:', 'wp-statistics'); ?></b></p>
                    <div style="font-weight: normal; line-height: 25px">
                        <ul>
                            <?php
                            $wps_capability_hints = [
                                /* translators: %s: capability name wrapped in a code tag. */
                                ['manage_network', __('%s corresponds to the Super Admin role in a network setup.', 'wp-statistics')],
                                /* translators: %s: capability name wrapped in a code tag. */
                                ['manage_options', __('%s is typically an Administrator capability.', 'wp-statistics')],
                                /* translators: %s: capability name wrapped in a code tag. */
                                ['edit_others_posts', __('%s is usually associated with the Editor role.', 'wp-statistics')],
                                /* translators: %s: capability name wrapped in a code tag. */
                                ['publish_posts', __('%s is a capability given to Authors.', 'wp-statistics')],
                            ];
                            foreach ($wps_capability_hints as $wps_capability_hint) {
                                echo '<li>' . wp_kses(sprintf($wps_capability_hint[1], '<code>' . esc_html($wps_capability_hint[0]) . '</code>'), ['code' => []]) . '</li>';
                            }
                            ?>
                            <li><?php esc_html_e('... and so on. Remember, capabilities define what a user role can do, and roles are a collection of these capabilities.', 'wp-statistics'); ?></li>
                        </ul>
                    </div>
                    <p class="description"><?php /* translators: %s: string value */ echo sprintf(__('If your needs go beyond the default capabilities and roles, or you wish for a more granular control, consider using the <a href="%s" target="_blank">Capability Manager Enhanced</a> plugin for a robust solution.', 'wp-statistics'), 'https://wordpress.org/plugins/capability-manager-enhanced/');  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped	 ?></p>
                </th>
            </tr>

            </tbody>
        </table>
    </div>

<?php submit_button(__('Update', 'wp-statistics'), 'wps-button wps-button--primary', 'submit', '', array('id' => 'access_submit', 'OnClick' => "var wpsCurrentTab = getElementById('wps_current_tab'); wpsCurrentTab.value='access-settings'")); ?>