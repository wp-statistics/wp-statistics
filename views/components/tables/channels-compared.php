<?php
/**
 * "Channels compared" card on Referrals > Overview: one row per source channel with its visitors,
 * change against the previous period, views per visitor, share of one-page visits and top source.
 *
 * The Goals column comes from the Marketing add-on through two actions:
 *  - wp_statistics_channels_compared_head          prints the header cell.
 *  - wp_statistics_channels_compared_cell          prints a row cell ($channel, $visitors).
 *  - wp_statistics_channels_compared_after_table   prints anything under the table (the "Add a goal" hint).
 *
 * Args:
 *  - rows (array) ChannelComparisonModel::getChannelComparison() output.
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;
use WP_Statistics\Service\Analytics\Referrals\SourceChannels;

$rows = isset($rows) && is_array($rows) ? $rows : [];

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

$hasGoalsColumn = has_action('wp_statistics_channels_compared_head');
$tools          = '<span class="wps-channels-compared__versus">' . esc_html__('vs previous period', 'wp-statistics') . '</span>';
?>
<div class="wps-card wps-channels-compared">
    <?php View::load('components/objects/card-header', [
        'title'   => __('Channels compared', 'wp-statistics'),
        'tooltip' => __('Each channel in the chosen dates, compared to the previous period.', 'wp-statistics'),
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
                        <th scope="col" class="wps-compare-table__num"><?php esc_html_e('Views / visitor', 'wp-statistics'); ?></th>
                        <th scope="col" class="wps-compare-table__num" title="<?php esc_attr_e('Visitors who left after one page.', 'wp-statistics'); ?>"><?php esc_html_e('One-page', 'wp-statistics'); ?></th>
                        <?php if ($hasGoalsColumn) do_action('wp_statistics_channels_compared_head'); ?>
                        <th scope="col"><?php esc_html_e('Top source', 'wp-statistics'); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row) :
                        $channel = (string)$row['channel'];
                        $style   = SourceChannels::getStyle($channel);
                        $label   = $labels[$channel] ?? SourceChannels::getName($channel);

                        if ($channel === 'direct') {
                            $source = __('no referrer', 'wp-statistics');
                        } else {
                            $source = !empty($row['top_source']) ? $row['top_source'] : '';
                        }
                        ?>
                        <tr>
                            <td class="wps-compare-table__name">
                                <i class="wps-compare-table__dot" style="background:<?php echo esc_attr($style['color']); ?>" aria-hidden="true"></i><?php echo esc_html($label); ?>
                            </td>
                            <td class="wps-compare-table__num"><?php echo esc_html(number_format_i18n($row['visitors'])); ?></td>
                            <td class="wps-compare-table__num">
                                <?php if ($row['change'] === null) : ?>
                                    <span class="wps-change wps-change--new" title="<?php esc_attr_e('No visitors from this channel in the previous period.', 'wp-statistics'); ?>"><?php esc_html_e('New', 'wp-statistics'); ?></span>
                                <?php else : ?>
                                    <?php View::load('components/objects/change-chip', ['change' => $row['change'], 'decimals' => 0]); ?>
                                <?php endif; ?>
                            </td>
                            <td class="wps-compare-table__num"><?php echo esc_html(number_format_i18n($row['views_per_visitor'], 2)); ?></td>
                            <td class="wps-compare-table__num"><?php echo esc_html(number_format_i18n($row['one_page_rate'], 0)); ?>%</td>
                            <?php if ($hasGoalsColumn) do_action('wp_statistics_channels_compared_cell', $channel, intval($row['visitors'])); ?>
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
</div>
