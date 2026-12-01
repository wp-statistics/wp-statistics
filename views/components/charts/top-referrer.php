<?php
/**
 * Line chart card with its legend (totals of this range and of the previous period).
 *
 * Args:
 *  - title         (string) Card title.
 *  - unique_id     (string) Canvas id, the key the page script draws into.
 *  - tooltip       (string) Optional info tooltip next to the title.
 *  - tools         (string) Optional HTML on the right of the title (already escaped).
 *  - legend_change (bool)   Optional. Show the change against the previous period next to each total.
 *  - footer_title  (string) Optional footer link text.
 *  - footer_link   (string) Optional footer link.
 *  - footer_range  (string) Optional plain text on the left of the footer.
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;
?>
<div class="wps-card"<?php echo !empty($legend_change) ? ' data-legend-change="1"' : ''; ?>>
    <?php View::load('components/objects/card-header', ['title' => $title, 'tooltip' => $tooltip ?? '', 'tools' => $tools ?? '', 'context' => 'card']); ?>
    <div class="o-wrap wps-p-0">
        <div class="wps-postbox-chart wps-p-0">
            <div class="wps-postbox-chart--data c-chart__wps-skeleton--legend">
                <div class="wps-postbox-chart--items"></div>
                <div class="wps-postbox-chart--info">
                    <div class="wps-postbox-chart--previousPeriod">
                        <?php esc_html_e('Previous period', 'wp-statistics') ?>
                    </div>
                    <?php View::load("components/objects/chart-time-range"); ?>
                </div>
            </div>
            <div class="wps-postbox-chart--container c-chart__wps-skeleton">
                <canvas id="<?php echo esc_html($unique_id); ?>" aria-label="<?php echo esc_html($title); ?> chart" role="img">
            </div>
        </div>
    </div>
    <?php if (isset($footer_title)) : ?>
        <?php View::load('components/objects/card-footer', ['href' => $footer_link, 'title' => $footer_title, 'range' => $footer_range ?? '']); ?>
    <?php endif; ?>
</div>
