<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;

?>
<div class="postbox-container wps-postbox-full">
    <div class="meta-box-sortables">
        <div class="postbox mb-8">
            <div class="postbox-header--table-title">
                <h2>
                    <?php esc_html_e('Visitors over time', 'wp-statistics'); ?>
                </h2>
            </div>
            <div class="inside">
                <?php View::load("components/charts/social-media"); ?>
            </div>
        </div>
    </div>
</div>

<div class="postbox-container wps-postbox-full">
    <div class="meta-box-sortables">
        <div class="postbox">
            <?php
            $args = [
                'referrers'  => $data['referrers'],
                'total'      => $data['referrals'] ?? 0,
                'share_label' => __('Share of social media referrals', 'wp-statistics'),
                // Two facebook.com rows look the same without it: one is free, one is paid
                'show_type'   => true,
                'pagination' => $pagination ?? null
            ];
            View::load("components/tables/referrers", $args);
            ?>
        </div>
    </div>
</div>