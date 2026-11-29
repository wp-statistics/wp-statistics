<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;

?>
<div class="postbox-container wps-postbox-full">
    <div class="meta-box-sortables">
        <div class="postbox mb-8">
            <div class="postbox-header--table-title">
                <h2>
                    <?php esc_html_e('Traffic Trends', 'wp-statistics'); ?>
                </h2>
            </div>
            <div class="inside">
                <?php View::load("components/charts/traffic-trends", ['chart_id' => 'trafficTrendsChart']); ?>
            </div>
        </div>
    </div>
</div>

<div class="postbox-container wps-postbox-full">
    <div class="meta-box-sortables">
        <div class="postbox">
            <div class="postbox-header--table-title">
                <h2>
                    <?php esc_html_e('Latest Views', 'wp-statistics'); ?>
                    <span class="wps-tooltip" title="<?php esc_attr_e('One row each time a visitor opens a new page. Reloading the same page again adds a view to the chart but no new row, so the chart can show more views than this list.', 'wp-statistics'); ?>"><i class="wps-tooltip-icon info"></i></span>
                </h2>
            </div>
            <?php
            $args = [
                'data'       => $data['data'],
                'pagination' => $pagination ?? null
            ];
            View::load("components/tables/views", $args);
            ?>
        </div>
    </div>
</div>