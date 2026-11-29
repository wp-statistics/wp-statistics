<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Menus;
use WP_STATISTICS\Helper;
use WP_Statistics\Utils\Request;

$postType             = Request::get('pt', 'post');
$postTypeNameSingular = Helper::getPostTypeName($postType, true);
$order                = Request::get('order', 'desc');
$orderBy              = Request::get('order_by', 'views');

// Sorting by publish date (from "View newly published") shows the publish date; otherwise the last update
$showPublished = $orderBy === 'date';
$dateField     = $showPublished ? 'date' : 'modified';
$dateFormat    = get_option('date_format', 'Y-m-d');
?>
<div class="inside">
    <?php if (!empty($data)) : ?>
        <div class="o-table-wrapper">
            <table width="100%" class="o-table wps-new-table wps-table-inspect">
                <thead>
                <tr>
                    <th scope="col" class="wps-pd-l">
                        <?php // Not sortable: sorting pages A-Z says nothing about traffic. ?>
                        <?php echo Request::has('pt') ? esc_html($postTypeNameSingular) : esc_html__('Page', 'wp-statistics'); ?>
                    </th>

                    <th scope="col" class="wps-pd-l wps-col-num">
                        <a href="<?php echo esc_url(Helper::getTableColumnSortUrl('visitors')) ?>" class="sort <?php echo $orderBy === 'visitors' ? esc_attr($order) : ''; ?>">
                            <?php esc_html_e('Visitors', 'wp-statistics'); ?>
                        </a>
                    </th>

                    <th scope="col" class="wps-pd-l wps-col-num">
                        <a href="<?php echo esc_url(Helper::getTableColumnSortUrl('views')) ?>" class="sort <?php echo $orderBy === 'views' ? esc_attr($order) : ''; ?>">
                            <?php esc_html_e('Views', 'wp-statistics'); ?>
                        </a>
                    </th>

                    <th scope="col" class="wps-pd-l wps-col-num">
                        <span title="<?php esc_attr_e('Visitors who started their visit on this page.', 'wp-statistics'); ?>"><?php esc_html_e('Entrances', 'wp-statistics'); ?></span>
                    </th>

                    <th scope="col" class="wps-pd-l wps-col-share">
                        <?php esc_html_e('Bounce Rate', 'wp-statistics'); ?>
                    </th>

                    <th scope="col" class="wps-pd-l wps-col-share">
                        <span title="<?php esc_attr_e('Share of views where the visitor left the site from this page.', 'wp-statistics'); ?>"><?php esc_html_e('Exit Rate', 'wp-statistics'); ?></span>
                    </th>

                    <th scope="col" class="wps-pd-l">
                        <a href="<?php echo esc_url(Helper::getTableColumnSortUrl($dateField)) ?>" class="sort <?php echo $orderBy === $dateField ? esc_attr($order) : ''; ?>">
                            <?php echo $showPublished ? esc_html__('Published', 'wp-statistics') : esc_html__('Updated', 'wp-statistics'); ?>
                        </a>
                    </th>
                </tr>
                </thead>

                <tbody>
                <?php foreach ($data as $post) : ?>
                    <?php
                    $categories = '';
                    if (($post->post_type ?? '') === 'product' && taxonomy_exists('product_cat')) {
                        $terms      = get_the_terms($post->post_id, 'product_cat');
                        $categories = is_array($terms) ? implode(', ', wp_list_pluck($terms, 'name')) : '';
                    }
                    $rowDate = $post->{$dateField} ?? ($post->date ?? '');
                    ?>
                    <tr>
                        <td class="wps-pd-l">
                            <span class="wps-title-cell">
                            <a href="<?php echo esc_url(Menus::admin_url('content-analytics', ['type' => 'single', 'post_id' => $post->post_id])) ?>" class="wps-table-ellipsis--name">
                                <?php \WP_Statistics\Components\View::load('components/objects/post-thumb', [
                                    'post_id' => $post->post_id,
                                    'title'   => $post->title,
                                    'size'    => 27,
                                    'class'   => 'wps-pages-image',
                                ]); ?>

                                <span title="<?php echo esc_attr($post->title) ?>"><?php echo esc_html($post->title) ?></span>
                            </a>
                            <?php \WP_Statistics\Components\View::load('components/objects/new-tab-link', ['url' => get_the_permalink($post->post_id)]); ?>
                            </span>
                            <?php if ($categories !== '') : ?>
                                <span class="wps-page-meta wps-page-meta--under-thumb" title="<?php echo esc_attr($categories); ?>"><?php echo esc_html($categories); ?></span>
                            <?php endif; ?>
                        </td>

                        <td class="wps-pd-l wps-col-num">
                            <?php echo esc_html(number_format_i18n($post->visitors)) ?>
                        </td>

                        <td class="wps-pd-l wps-col-num">
                            <?php echo esc_html(number_format_i18n($post->views)) ?>
                        </td>

                        <td class="wps-pd-l wps-col-num">
                            <?php if (!empty($post->entrances)) : ?>
                                <?php echo esc_html(number_format_i18n($post->entrances)) ?>
                            <?php else : ?>
                                <span class="wps-col-empty" title="<?php esc_attr_e('No visitor landed on this page first', 'wp-statistics'); ?>">-</span>
                            <?php endif; ?>
                        </td>

                        <td class="wps-pd-l wps-col-share">
                            <?php if (isset($post->bounce_rate)) : ?>
                                <?php \WP_Statistics\Components\View::load('components/objects/percent-bar', ['value' => $post->bounce_rate, 'variant' => 'rate']); ?>
                            <?php else : ?>
                                <span class="wps-col-empty" title="<?php esc_attr_e('No visitor landed on this page first', 'wp-statistics'); ?>">-</span>
                            <?php endif; ?>
                        </td>

                        <td class="wps-pd-l wps-col-share">
                            <?php if (isset($post->exit_rate)) : ?>
                                <?php \WP_Statistics\Components\View::load('components/objects/percent-bar', ['value' => $post->exit_rate, 'variant' => 'rate']); ?>
                            <?php else : ?>
                                <span class="wps-col-empty">-</span>
                            <?php endif; ?>
                        </td>

                        <td class="wps-pd-l">
                            <?php if ($rowDate) : ?>
                                <span title="<?php echo esc_attr(date_i18n($dateFormat . ' ' . get_option('time_format', 'g:i a'), strtotime($rowDate))); ?>"><?php echo esc_html(date_i18n($dateFormat, strtotime($rowDate))); ?></span>
                            <?php endif; ?>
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

<?php echo isset($pagination) ? $pagination : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
