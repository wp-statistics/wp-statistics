<?php
/**
 * "Came from" cell for a 404 URL: where most visitors were right before they hit it.
 *
 * Args:
 *  - source (array|null) One item from PostsModel::get404Sources(): `top`, `sources`, `total`.
 *
 * Example:
 *  View::load('components/objects/came-from', ['source' => $item->came_from]);
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;

if (empty($source['top'])) : ?>
    <span class="wps-col-empty" title="<?php esc_attr_e('No visit data for this URL in the selected dates', 'wp-statistics'); ?>">-</span>
    <?php
    return;
endif;

$kindLabels = [
    'internal' => __('inside link', 'wp-statistics'),
    'campaign' => __('campaign', 'wp-statistics'),
    'site'     => '',
    'direct'   => '',
];

$top   = $source['top'];
$total = intval($source['total']);

// Tooltip: the top 3 sources with their counts
$lines = [];
if ($total > 1) {
    /* translators: 1: visits from the top source, 2: all visits to the URL */
    $lines[] = sprintf(__('%1$s of %2$s visits came from here', 'wp-statistics'), number_format_i18n($top['count']), number_format_i18n($total));
}
foreach ((array)$source['sources'] as $item) {
    $kind    = $kindLabels[$item['kind']] ?? '';
    $lines[] = $item['label'] . ($kind ? ' (' . $kind . ')' : '') . ': ' . number_format_i18n($item['count']);
}
?>
<span class="wps-came-from" title="<?php echo esc_attr(implode("\n", $lines)); ?>">
    <span class="wps-came-from__main">
        <?php if (!empty($top['link'])) : ?>
            <a class="wps-came-from__label" href="<?php echo esc_url($top['link']); ?>" title="<?php echo esc_attr($top['label']); ?>"><?php echo esc_html($top['label']); ?></a>
        <?php else : ?>
            <span class="wps-came-from__label" title="<?php echo esc_attr($top['label']); ?>"><?php echo esc_html($top['label']); ?></span>
        <?php endif; ?>
        <?php if (!empty($kindLabels[$top['kind']])) : ?>
            <?php View::load('components/objects/pill', ['text' => $kindLabels[$top['kind']], 'variant' => 'tag']); ?>
        <?php endif; ?>
    </span>
    <?php if ($total > 1) : ?>
        <?php // One line like the other rows: the share is in the hover text and for screen readers. ?>
        <span class="screen-reader-text"><?php
            /* translators: 1: visits from this source, 2: all visits to the URL */
            echo esc_html(sprintf(__('%1$s of %2$s visits', 'wp-statistics'), number_format_i18n($top['count']), number_format_i18n($total)));
            ?></span>
    <?php endif; ?>
</span>
