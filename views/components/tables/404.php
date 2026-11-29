<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Helper;
use WP_STATISTICS\Menus;
use WP_Statistics\Utils\Request;

$order = Request::get('order', 'desc');
?>

    <div class="inside">
        <?php if (!empty($data['data'])) : ?>
            <div class="o-table-wrapper">
                <table width="100%" class="o-table wps-new-table wps-new-table--404">
                    <thead>
                    <tr>
                        <th scope="col" class="wps-pd-l">
                            <?php esc_html_e('URL', 'wp-statistics'); ?>
                        </th>
                        <th scope="col" class="wps-pd-l">
                            <a href="<?php echo esc_url(Helper::getTableColumnSortUrl('views')); ?>" class="sort <?php echo esc_attr($order); ?>">
                                <?php esc_html_e('Views', 'wp-statistics') ?>
                            </a>
                        </th>
                        <th scope="col" class="wps-pd-l wps-col-came-from start">
                            <span title="<?php esc_attr_e('The page visitors saw just before, or the site or campaign that sent them.', 'wp-statistics'); ?>"><?php esc_html_e('Came from', 'wp-statistics'); ?></span>
                        </th>
                    </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($data['data'] as $item) : ?>
                        <tr>
                            <td class="wps-pd-l">
                                <a href="<?php echo esc_url(Menus::admin_url('content-analytics', ['type' => 'single-resource', 'uri' => urlencode($item->uri)])) ?>"><?php echo esc_html($item->uri) ?></a>
                            </td>

                            <td class="wps-pd-l"><?php echo esc_html(number_format_i18n($item->views)) ?></td>

                            <td class="wps-pd-l wps-col-came-from start">
                                <?php \WP_Statistics\Components\View::load('components/objects/came-from', ['source' => $item->came_from ?? null]); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <?php \WP_Statistics\Components\View::load('components/objects/empty-state'); ?>
        <?php endif; ?>
    </div>
<?php
echo isset($pagination) ? $pagination : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>