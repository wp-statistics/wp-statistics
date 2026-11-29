<?php
/**
 * "Channels" card on the single content report: how the visits that started on this post found it,
 * grouped into a few plain channels (search, social, AI assistants, email, paid, direct ...).
 *
 * Args:
 *  - data (array) [source_channel key => visitors], from VisitorsModel::countEntryPageVisitorsByChannel().
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;
use WP_Statistics\Service\Analytics\Referrals\SourceChannels;

$data = isset($data) && is_array($data) ? $data : [];

// Plain groups, each drawn with the style of its main channel. Channels not listed fall into "Other".
$groups = [
    'search'        => ['label' => __('Search', 'wp-statistics'), 'style' => 'search', 'keys' => ['search']],
    'direct'        => ['label' => __('Direct', 'wp-statistics'), 'style' => 'direct', 'keys' => ['direct']],
    'social'        => ['label' => __('Social', 'wp-statistics'), 'style' => 'social', 'keys' => ['social', 'video']],
    'ai_assistants' => ['label' => __('AI assistants', 'wp-statistics'), 'style' => 'ai_assistants', 'keys' => ['ai_assistants']],
    'email'         => ['label' => __('Email', 'wp-statistics'), 'style' => 'email', 'keys' => ['email', 'sms', 'mobile_notification']],
    'paid'          => ['label' => __('Paid', 'wp-statistics'), 'style' => 'paid_other', 'keys' => ['paid_search', 'paid_social', 'paid_video', 'paid_shopping', 'paid_other', 'display', 'affiliates']],
    'referral'      => ['label' => __('Other sites', 'wp-statistics'), 'style' => 'referral', 'keys' => ['referral', 'shopping', 'audio']],
    'unassigned'    => ['label' => __('Not known', 'wp-statistics'), 'style' => 'unassigned', 'keys' => ['unassigned']],
];

$keyToGroup = [];
foreach ($groups as $groupKey => $group) {
    foreach ($group['keys'] as $channel) {
        $keyToGroup[$channel] = $groupKey;
    }
}

$counts = array_fill_keys(array_keys($groups), 0);
foreach ($data as $channel => $visitors) {
    $groupKey           = $keyToGroup[$channel] ?? 'referral';
    $counts[$groupKey] += intval($visitors);
}

$counts = array_filter($counts);
arsort($counts);
$total  = array_sum($counts);

$items = [];
foreach ($counts as $groupKey => $visitors) {
    $style   = SourceChannels::getStyle($groups[$groupKey]['style']);
    $items[] = [
        'label' => $groups[$groupKey]['label'],
        'count' => $visitors,
        'icon'  => ['svg' => $style['icon'], 'color' => $style['color']],
    ];
}
?>
<div class="wps-card wps-content-channels">
    <div class="wps-card__title">
        <h2>
            <?php esc_html_e('Channels', 'wp-statistics'); ?>
            <span class="wps-tooltip" title="<?php esc_attr_e('How visitors found this page: visits that started here, by where they came from.', 'wp-statistics'); ?>"><i class="wps-tooltip-icon info"></i></span>
        </h2>
    </div>
    <div class="inside">
        <?php if ($total > 0) : ?>
            <p class="wps-content-channels__summary">
                <?php
                /* translators: %s: number of visits, e.g. "431" */
                printf(esc_html(_n('%s visit started on this page', '%s visits started on this page', $total, 'wp-statistics')), '<strong>' . esc_html(number_format_i18n($total)) . '</strong>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
                ?>
            </p>
            <?php View::load('components/objects/share-list', ['items' => $items, 'total' => $total, 'class' => 'wps-share-list--channels']); ?>
        <?php else : ?>
            <?php View::load('components/objects/empty-state'); ?>
        <?php endif; ?>
    </div>
</div>
