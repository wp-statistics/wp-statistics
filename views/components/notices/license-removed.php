<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
?>
<div class="wps-licnotice wps-licnotice--success wps-licnotice--compact" role="status">
    <span class="wps-licnotice__icon" aria-hidden="true">✓</span>
    <p class="wps-licnotice__text"><?php echo esc_html(get_transient(\WP_Statistics\Service\Admin\LicenseManagement\Plugin\PluginActions::REMOVED_KEY_HELD_SEAT) ? __('License removed from this site. It still uses a seat in your account.', 'wp-statistics') : __('License removed from this site.', 'wp-statistics')); ?></p>
</div>
