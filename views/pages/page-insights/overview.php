<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Menus;
use WP_Statistics\Components\View;

?>

<div class="wps-postbox-two-col wps-postbox-two-col--equal">
    <!-- Top Pages-->
    <div class="postbox">
        <?php
        View::load("components/objects/card-header", [
            'title' => esc_html__('Top Pages', 'wp-statistics'),
        ]);
        ?>
        <div class="inside">
            <?php if (!empty($data['top'])) : ?>
                <div class="o-table-wrapper">
                    <table width="100%" class="o-table wps-new-table wps-table-inspect">
                        <thead>
                        <tr>
                            <th class="wps-pd-l">
                                <?php esc_html_e('Page', 'wp-statistics'); ?>
                            </th>
                            <th class="wps-pd-l wps-col-num">
                                <?php esc_html_e('Visitors', 'wp-statistics'); ?>
                            </th>
                            <th class="wps-pd-l wps-col-num">
                                <span class="wps-order"><?php esc_html_e('Views', 'wp-statistics'); ?></span>
                            </th>
                            <th class="wps-pd-l wps-col-share">
                                <?php esc_html_e('Bounce Rate', 'wp-statistics'); ?>
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($data['top'] as $item) : ?>
                            <tr>
                                <td class="wps-pd-l">
                                    <span class="wps-title-cell">
                                        <a class="wps-table-ellipsis--name" href="<?php echo esc_url(Menus::admin_url('content-analytics', ['type' => 'single', 'post_id' => $item->post_id])) ?>">
                                            <span title="<?php echo esc_attr($item->title); ?>"><?php echo esc_html($item->title); ?></span>
                                        </a>
                                        <?php View::load('components/objects/new-tab-link', ['url' => get_permalink($item->post_id)]); ?>
                                    </span>
                                </td>
                                <td class="wps-pd-l wps-col-num">
                                    <?php echo esc_html(number_format_i18n($item->visitors)) ?>
                                </td>
                                <td class="wps-pd-l wps-col-num">
                                    <?php echo esc_html(number_format_i18n($item->views)) ?>
                                </td>
                                <td class="wps-pd-l wps-col-share">
                                    <?php if (isset($item->bounce_rate)) : ?>
                                        <?php View::load('components/objects/percent-bar', ['value' => $item->bounce_rate, 'variant' => 'rate']); ?>
                                    <?php else : ?>
                                        <span class="wps-col-empty" title="<?php esc_attr_e('No visitor landed on this page first', 'wp-statistics'); ?>">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <?php View::load('components/objects/empty-state'); ?>
            <?php endif; ?>
        </div>
        <?php
        View::load("components/objects/card-footer", [
            'href'  => Menus::admin_url('pages', ['tab' => 'top']),
            'title' => esc_html__('View Top Pages', 'wp-statistics'),
        ]);
        ?>
    </div>


    <!-- Newly published -->
    <div class="postbox">
        <?php
        View::load("components/objects/card-header", [
            'title'   => esc_html__('Newly published', 'wp-statistics'),
            'tooltip' => esc_html__('Your newest published content that got views in the selected dates.', 'wp-statistics'),
        ]);
        ?>
        <div class="inside">
            <?php if ($data['recent']) : ?>
                <div class="o-table-wrapper">
                    <table width="100%" class="o-table wps-new-table wps-table-inspect">
                        <thead>
                        <tr>
                            <th class="wps-pd-l">
                                <?php esc_html_e('Page', 'wp-statistics'); ?>
                            </th>
                            <th class="wps-pd-l wps-col-num">
                                <?php esc_html_e('Published', 'wp-statistics'); ?>
                            </th>
                            <th class="wps-pd-l wps-col-num">
                                <?php esc_html_e('Views', 'wp-statistics'); ?>
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($data['recent'] as $item) : ?>
                            <?php $publishedAt = get_post_time('U', true, $item->post_id); ?>
                            <tr>
                                <td class="wps-pd-l">
                                    <span class="wps-title-cell">
                                        <a class="wps-table-ellipsis--name" href="<?php echo esc_url(Menus::admin_url('content-analytics', ['type' => 'single', 'post_id' => $item->post_id])) ?>">
                                            <span title="<?php echo esc_attr($item->title); ?>"><?php echo esc_html($item->title); ?></span>
                                        </a>
                                        <?php View::load('components/objects/new-tab-link', ['url' => get_permalink($item->post_id)]); ?>
                                    </span>
                                </td>
                                <?php // One line per row, like the other cards: the age gets its own column, the exact date on hover. ?>
                                <td class="wps-pd-l wps-col-num wps-col-published"<?php if ($publishedAt) : ?> title="<?php echo esc_attr(date_i18n(get_option('date_format', 'Y-m-d'), $publishedAt)); ?>"<?php endif; ?>>
                                    <?php
                                    /* translators: %s: time since publishing, e.g. "2 days" */
                                    echo $publishedAt ? esc_html(sprintf(__('%s ago', 'wp-statistics'), human_time_diff($publishedAt, time()))) : '-';
                                    ?>
                                </td>
                                <td class="wps-pd-l wps-col-num">
                                    <?php echo esc_html(number_format_i18n($item->views)) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <?php View::load('components/objects/empty-state'); ?>
            <?php endif; ?>
        </div>
        <?php
        View::load("components/objects/card-footer", [
            'href'  => add_query_arg(['tab' => 'top', 'order_by' => 'date', 'order' => 'desc'], Menus::admin_url('pages')),
            'title' => esc_html__('View newly published', 'wp-statistics'),
        ]);
        ?>
    </div>

    <!-- Top Entry Pages-->
    <?php do_action('wp_statistics_pages_overview_entry_pages_widget'); ?>

    <!-- Top Exit Pages -->
    <?php do_action('wp_statistics_pages_overview_exit_pages_widget'); ?>

    <!--  Top 404 Pages  -->
    <div class="postbox">
        <?php
        View::load("components/objects/card-header", [
            'title' => esc_html__('Top 404 Pages', 'wp-statistics'),
        ]);
        ?>
        <div class="inside">
            <?php if (!empty($data['404'])) : ?>
                <div class="o-table-wrapper">
                    <table width="100%" class="o-table wps-new-table wps-table-inspect">
                        <thead>
                        <tr>
                            <th class="wps-pd-l">
                                <?php esc_html_e('URL', 'wp-statistics'); ?>
                            </th>
                            <th class="wps-pd-l wps-col-num">
                                <span class="wps-order"><?php esc_html_e('Views', 'wp-statistics'); ?></span>
                            </th>
                            <th class="wps-pd-l wps-col-came-from start">
                                <span title="<?php esc_attr_e('The page visitors saw just before, or the site or campaign that sent them.', 'wp-statistics'); ?>"><?php esc_html_e('Came from', 'wp-statistics'); ?></span>
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($data['404'] as $item) : ?>
                            <tr>
                                <td class="wps-pd-l">
                                        <span class="wps-table-ellipsis--name">
                                            <span title="<?php echo esc_html($item->uri) ?>"><?php echo esc_html($item->uri) ?></span>
                                        </span>
                                </td>

                                <td class="wps-pd-l wps-col-num"><?php echo esc_html(number_format_i18n($item->views)) ?></td>
                                <td class="wps-pd-l wps-col-came-from start">
                                    <?php View::load('components/objects/came-from', ['source' => $item->came_from ?? null]); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <?php View::load('components/objects/empty-state'); ?>
            <?php endif; ?>
        </div>
        <?php
        View::load("components/objects/card-footer", [
            'href'  => add_query_arg(['tab' => '404'], Menus::admin_url('pages')),
            'title' => esc_html__('View 404 Pages', 'wp-statistics'),
        ]);
        ?>
    </div>


    <!-- Top Author Pages -->
    <div class="postbox">
        <?php
        View::load("components/objects/card-header", [
            'title' => esc_html__('Top Author Pages', 'wp-statistics'),
        ]);
        ?>
        <div class="inside">
            <?php if (!empty($data['author'])) : ?>
                <div class="o-table-wrapper">
                    <table width="100%" class="o-table wps-new-table wps-table-inspect">
                        <thead>
                        <tr>
                            <th class="wps-pd-l">
                                <?php esc_html_e('Author', 'wp-statistics'); ?>
                            </th>
                            <th class="wps-pd-l wps-col-num">
                                <span class="wps-order"><?php esc_html_e('Author page views', 'wp-statistics'); ?></span>
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($data['author'] as $author) : ?>
                            <tr>
                                <td class="wps-pd-l">
                                    <span class="wps-title-cell">
                                        <a class="wps-table-ellipsis--name" href="<?php echo esc_url(Menus::admin_url('author-analytics', ['type' => 'single-author', 'author_id' => $author->id])) ?>">
                                            <span title="<?php echo esc_attr($author->name) ?>"><?php echo esc_html($author->name) ?></span>
                                        </a>
                                        <?php View::load('components/objects/new-tab-link', ['url' => get_author_posts_url($author->id), 'label' => __('Open author page in a new tab', 'wp-statistics')]); ?>
                                    </span>
                                </td>
                                <td class="wps-pd-l wps-col-num"><?php echo esc_html(number_format_i18n($author->page_views)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <?php View::load('components/objects/empty-state'); ?>
            <?php endif; ?>
        </div>
        <?php
        View::load("components/objects/card-footer", [
            'href'  => add_query_arg(['tab' => 'author'], Menus::admin_url('pages')),
            'title' => esc_html__('View Author Pages', 'wp-statistics'),
        ]);
        ?>
    </div>
</div>