<?php
/**
 * Switch between free and paid traffic (links, so the choice stays in the URL).
 *
 * Args:
 *  - options  (array)  [value => label]. The value goes into `source_channel`.
 *  - current  (string) Value of the chosen option.
 *  - label    (string) Accessible name of the switch.
 *  - total    (int)    Optional. Visitors of the chosen option, shown next to the switch.
 *  - total_label (string) Optional. Text before the total, e.g. "Free search".
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (empty($options) || !is_array($options)) return;

$current = isset($current) ? (string)$current : '';
?>
<div class="wps-channel-switch-row">
    <nav class="wps-channel-switch" aria-label="<?php echo esc_attr(!empty($label) ? $label : __('Traffic type', 'wp-statistics')); ?>">
        <?php foreach ($options as $value => $optionLabel) :
            $isCurrent = (string)$value === $current;
            $url       = add_query_arg(['source_channel' => $value], remove_query_arg(['source_channel', 'pagination-page']));
            ?>
            <a href="<?php echo esc_url($url); ?>" class="wps-channel-switch__item<?php echo $isCurrent ? ' is-current' : ''; ?>"<?php echo $isCurrent ? ' aria-current="page"' : ''; ?>><?php echo esc_html($optionLabel); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (isset($total)) : ?>
        <span class="wps-channel-switch__total">
            <?php if (!empty($total_label)) : ?>
                <span class="wps-channel-switch__total-label"><?php echo esc_html($total_label); ?></span>
            <?php endif; ?>
            <strong><?php echo esc_html(number_format_i18n(intval($total))); ?></strong>
            <?php echo esc_html(_n('visitor', 'visitors', intval($total), 'wp-statistics')); ?>
        </span>
    <?php endif; ?>
</div>
