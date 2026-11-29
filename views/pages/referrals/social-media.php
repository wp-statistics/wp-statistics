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
                <?php
                // Free social first, like Search Engines: paid ads apart, so the total matches "Organic social".
                $channel = $data['channel'] ?? 'social';
                $totals  = [
                    'social'      => __('Free total', 'wp-statistics'),
                    'paid_social' => __('Paid total', 'wp-statistics'),
                    ''            => __('Total', 'wp-statistics'),
                ];
                View::load('components/objects/channel-switch', [
                    'options'     => [
                        'social'      => __('Free social', 'wp-statistics'),
                        'paid_social' => __('Paid ads', 'wp-statistics'),
                        'all'         => __('All', 'wp-statistics'),
                    ],
                    'current'     => $channel === '' ? 'all' : $channel,
                    'label'       => __('Social traffic type', 'wp-statistics'),
                    'total'       => $data['referrals'] ?? 0,
                    'total_label' => $totals[$channel] ?? '',
                ]);
                ?>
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
                // On "All", rows of the same site differ by type (Facebook free and Facebook Ads)
                'show_type'   => empty($data['channel']),
                'pagination' => $pagination ?? null
            ];
            View::load("components/tables/referrers", $args);
            ?>
        </div>
    </div>
</div>