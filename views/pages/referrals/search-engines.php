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
                // Free search first: paid ads mixed into the total make SEO look like it is growing.
                $channel = $data['channel'] ?? 'search';
                $totals  = [
                    'search'      => __('Free total', 'wp-statistics'),
                    'paid_search' => __('Paid total', 'wp-statistics'),
                    ''            => __('Total', 'wp-statistics'),
                ];
                View::load('components/objects/channel-switch', [
                    'options'     => [
                        'search'      => __('Free search', 'wp-statistics'),
                        'paid_search' => __('Paid ads', 'wp-statistics'),
                        'all'         => __('All', 'wp-statistics'),
                    ],
                    'current'     => $channel === '' ? 'all' : $channel,
                    'label'       => __('Search traffic type', 'wp-statistics'),
                    'total'       => $data['referrals'] ?? 0,
                    'total_label' => $totals[$channel] ?? '',
                ]);
                ?>
                <?php View::load("components/charts/income-visitor-chart"); ?>
            </div>
        </div>
    </div>
</div>

<div class="postbox-container wps-postbox-full">
    <div class="meta-box-sortables">
        <div class="postbox">
            <?php
                $args = [
                    'referrers'     => $data['referrers'],
                    'total'      => $data['referrals'] ?? 0,
                    'share_label' => __('Share of search engine referrals', 'wp-statistics'),
                    // On "All", rows of the same engine differ by type (Google free and Google Ads)
                    'show_type'   => empty($data['channel']),
                    'pagination'    => $pagination ?? null
                ];
                View::load("components/tables/referrers", $args);
            ?>
        </div>
    </div>
</div>