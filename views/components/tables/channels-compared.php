<?php
/**
 * "Channels" card on Referrals > Overview: one row per source channel with its visitors, change
 * against the previous period and top source. Direct is not a row: it is one line under the table,
 * so the rows add up to "Visitors from other sites" at the top of the page. Small channels and
 * "Not known" share one row.
 *
 * The Goals column comes from the Marketing add-on through three actions:
 *  - wp_statistics_channels_compared_head          prints the header cell.
 *  - wp_statistics_channels_compared_cell          prints a row cell ($channel, $visitors). $channel is
 *                                                  an array of channel keys for the grouped row.
 *  - wp_statistics_channels_compared_after_table   prints anything under the table (the "Add a goal" hint).
 *
 * Args:
 *  - data (array) ChannelComparisonModel::buildOverview() output.
 *  - rows (array) Or ChannelComparisonModel::getChannelComparison() output, grouped here.
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;
use WP_Statistics\Models\ChannelComparisonModel;
use WP_Statistics\Service\Analytics\Referrals\SourceChannels;
use WP_STATISTICS\Menus;

if (!isset($data) || !is_array($data)) {
    $data = ChannelComparisonModel::buildOverview(isset($rows) && is_array($rows) ? $rows : []);
}

$rows   = $data['rows'] ?? [];
$total  = intval($data['total'] ?? 0);
$direct = intval($data['direct']['visitors'] ?? 0);

// Plain names, sentence case. Channels not listed use the stored channel name.
$labels = [
    'search'              => __('Organic search', 'wp-statistics'),
    'social'              => __('Organic social', 'wp-statistics'),
    'video'               => __('Video', 'wp-statistics'),
    'paid_search'         => __('Paid search', 'wp-statistics'),
    'paid_social'         => __('Paid social', 'wp-statistics'),
    'paid_video'          => __('Paid video', 'wp-statistics'),
    'paid_shopping'       => __('Paid shopping', 'wp-statistics'),
    'paid_other'          => __('Other paid', 'wp-statistics'),
    'ai_assistants'       => __('AI assistants', 'wp-statistics'),
    'email'               => __('Email', 'wp-statistics'),
    'sms'                 => __('SMS', 'wp-statistics'),
    'referral'            => __('Other sites', 'wp-statistics'),
    'direct'              => __('Direct', 'wp-statistics'),
    'unassigned'          => __('Not known', 'wp-statistics'),
];
$labelOf = function ($channel) use ($labels) {
    return $labels[$channel] ?? SourceChannels::getName($channel);
};

$hasGoalsColumn = has_action('wp_statistics_channels_compared_head');
$tools          = '<span class="wps-channels-compared__versus">' . esc_html__('vs previous period', 'wp-statistics') . '</span>';

/* translators: 1: visitors from other sites, 2: Direct visitors */
$footerText = sprintf(__('Adds up to %1$s. Direct (typed or bookmarked): %2$s, not counted here.', 'wp-statistics'), number_format_i18n($total), number_format_i18n($direct));
?>
<div class="wps-card wps-channels-compared">
    <?php View::load('components/objects/card-header', [
        'title'   => __('Channels', 'wp-statistics'),
        'tooltip' => __('Where visitors from other sites came from in the chosen dates, compared to the previous period. Direct visits are not counted.', 'wp-statistics'),
        'tools'   => $tools,
        'context' => 'card',
    ]); ?>
    <div class="inside">
        <?php if (!empty($rows)) : ?>
            <div class="o-table-wrapper">
                <table class="wps-compare-table">
                    <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Channel', 'wp-statistics'); ?></th>
                        <th scope="col" class="wps-compare-table__num"><?php esc_html_e('Visitors', 'wp-statistics'); ?></th>
                        <th scope="col" class="wps-compare-table__num"><?php esc_html_e('Change', 'wp-statistics'); ?></th>
                        <?php if ($hasGoalsColumn) do_action('wp_statistics_channels_compared_head'); ?>
                        <th scope="col"><?php esc_html_e('Top source', 'wp-statistics'); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row) :
                        $channel = (string)$row['channel'];

                        if ($channel === 'other') {
                            $keys   = (array)($row['channels'] ?? []);
                            $label  = implode(', ', array_map($labelOf, $keys));
                            $style  = ['color' => '#A9AAAE'];
                            $source = implode(', ', array_slice((array)($row['top_sources'] ?? []), 0, 2));
                            $goalKey = $keys;
                        } else {
                            $label   = $labelOf($channel);
                            $style   = SourceChannels::getStyle($channel);
                            $source  = !empty($row['top_source']) ? $row['top_source'] : '';
                            $goalKey = $channel;
                        }
                        ?>
                        <tr>
                            <td class="wps-compare-table__name">
                                <span class="wps-compare-table__ellipsis" title="<?php echo esc_attr($label); ?>"><i class="wps-compare-table__dot" style="background:<?php echo esc_attr($style['color']); ?>" aria-hidden="true"></i><?php echo esc_html($label); ?></span>
                            </td>
                            <td class="wps-compare-table__num"><?php echo esc_html(number_format_i18n($row['visitors'])); ?></td>
                            <td class="wps-compare-table__num">
                                <?php if ($row['change'] === null) : ?>
                                    <span class="wps-change wps-change--new" title="<?php esc_attr_e('No visitors from this channel in the previous period.', 'wp-statistics'); ?>"><?php esc_html_e('New', 'wp-statistics'); ?></span>
                                <?php else : ?>
                                    <?php View::load('components/objects/change-chip', ['change' => $row['change'], 'decimals' => 0]); ?>
                                <?php endif; ?>
                            </td>
                            <?php if ($hasGoalsColumn) do_action('wp_statistics_channels_compared_cell', $goalKey, intval($row['visitors'])); ?>
                            <td class="wps-compare-table__source">
                                <?php if ($source !== '') : ?>
                                    <span class="wps-compare-table__ellipsis" title="<?php echo esc_attr($source); ?>"><?php echo esc_html($source); ?></span>
                                <?php else : ?>
                                    <span class="wps-compare-table__none">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php do_action('wp_statistics_channels_compared_after_table'); ?>
        <?php else : ?>
            <?php View::load('components/objects/empty-state'); ?>
        <?php endif; ?>
    </div>
    <?php View::load('components/objects/card-footer', [
        'range' => $footerText,
        'href'  => Menus::admin_url('referrals', ['tab' => 'source-categories']),
        'title' => __('All channels', 'wp-statistics'),
    ]); ?>
</div>
