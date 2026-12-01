<?php
/**
 * Referrals > Overview: five cards, one story.
 *  1. Visitors from other sites (chart, totals and change)    Core
 *  2. Channels (Direct as one line under the table)            Core, Goals column from Marketing
 *  3. Top sites (All / Search / Social)                        Core
 *  4. Campaigns (top 4; locked card without Marketing)         Marketing
 *  5. Pages they landed on                                     Data Plus
 *
 * The chart and Channels use one rule (another site or a campaign, not Direct), so their totals agree.
 * Every card follows the date picker.
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;
use WP_STATISTICS\Menus;

// Cards that add-ons print: an empty string when the add-on is off
$renderAction = function ($hook) {
    ob_start();
    do_action($hook);
    return trim(ob_get_clean());
};

$campaignsCard = has_action('wp_statistics_referrals_overview_campaigns_widget') ? $renderAction('wp_statistics_referrals_overview_campaigns_widget') : '';
$pagesCard     = $renderAction('wp_statistics_referrals_overview_entry_pages_widget');
?>

<div class="metabox-holder wps-referral-overview wps-referral-overview--grid">
    <div class="wps-referral-overview__card wps-referral-overview__card--full">
        <?php
        View::load("components/charts/top-referrer", [
            'title'         => esc_html__('Visitors from other sites', 'wp-statistics'),
            'tooltip'       => esc_html__('Visitors who came from another site, a search engine, social media, an AI assistant or a campaign, and their views. Direct visits (typed or bookmarked) are not counted.', 'wp-statistics'),
            'tools'         => '<span class="wps-channels-compared__versus">' . esc_html__('Not counting Direct visits', 'wp-statistics') . '</span>',
            'unique_id'     => 'referralVisitorChart',
            'legend_change' => true,
            'footer_title'  => esc_html__('See referred visitors', 'wp-statistics'),
            'footer_link'   => Menus::admin_url('referrals', ['tab' => 'referred-visitors']),
            'footer_range'  => esc_html__('Want each visit one by one?', 'wp-statistics'),
        ]);
        ?>
    </div>

    <div class="wps-referral-overview__card wps-referral-overview__card--full">
        <?php View::load('components/tables/channels-compared', ['data' => $data['channels'] ?? []]); ?>
    </div>

    <div class="wps-referral-overview__card">
        <?php View::load('components/tables/top-sites', ['data' => $data['top_sites'] ?? []]); ?>
    </div>

    <div class="wps-referral-overview__card">
        <?php
        if ($campaignsCard !== '') {
            echo $campaignsCard; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by the add-on's template
        } else {
            View::load('components/lock-sections/locked-card', [
                'title'   => __('Campaigns', 'wp-statistics'),
                'text'    => __('See which campaigns (links with UTM tags) bring visitors and goals.', 'wp-statistics'),
                'addon'   => 'wp-statistics-marketing',
                'surface' => 'referrals-overview-campaigns',
                'label'   => __('Unlock with Marketing', 'wp-statistics'),
            ]);
        }
        ?>
    </div>

    <?php if ($pagesCard !== '') : ?>
        <div class="wps-referral-overview__card wps-referral-overview__card--full">
            <?php echo $pagesCard; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by the add-on's template ?>
        </div>
    <?php endif; ?>
</div>
