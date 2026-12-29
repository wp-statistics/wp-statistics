<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
$heldSeat = isset($_GET['license_removed']) && $_GET['license_removed'] === 'held'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wps-licnotice wps-licnotice--success wps-licnotice--compact" role="status">
    <span class="wps-licnotice__icon" aria-hidden="true">✓</span>
    <p class="wps-licnotice__text"><?php echo esc_html($heldSeat ? __('License removed from this site. It still uses a seat in your account.', 'wp-statistics') : __('License removed from this site.', 'wp-statistics')); ?></p>
</div>
