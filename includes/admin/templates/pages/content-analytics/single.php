<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Admin_Template;
use WP_STATISTICS\Helper;
use WP_Statistics\Utils\Request;
use WP_Statistics\Components\View;
use WP_Statistics\Service\Admin\Posts\WordCountService;

$postId   = Request::get('post_id');
$postType = get_post_type($postId);
?>

<div class="metabox-holder wps-content-analytics">
    <div class="postbox-container" id="wps-postbox-container-1">
        <?php

        $entryShare = isset($data['glance']['entry_page']['share']) ? (float)$data['glance']['entry_page']['share'] : 0;

        $metrics = [
            [
                'label'  => esc_html__('Visitors', 'wp-statistics'),
                'value'  => Helper::formatNumberWithUnit($data['glance']['visitors']['value']),
                'change' => $data['glance']['visitors']['change']
            ],
            [
                'label'  => esc_html__('Views', 'wp-statistics'),
                'value'  => Helper::formatNumberWithUnit($data['glance']['views']['value']),
                'change' => $data['glance']['views']['change']
            ],
            [
                'label'   => esc_html__('Entrances', 'wp-statistics'),
                'value'   => Helper::formatNumberWithUnit($data['glance']['entry_page']['value']),
                'change'  => $data['glance']['entry_page']['change'],
                /* translators: %s: share of visitors, e.g. "44%" */
                'note'    => $data['glance']['entry_page']['value'] ? sprintf(__('%s of visitors', 'wp-statistics'), number_format_i18n($entryShare, (fmod($entryShare, 1.0) == 0.0) ? 0 : 1) . '%') : '',
                'tooltip' => esc_html__('Visits that started on this page.', 'wp-statistics'),
            ],
            [
                'label'       => esc_html__('Bounce Rate', 'wp-statistics'),
                'value'       => $data['glance']['bounce_rate']['value'],
                'change'      => $data['glance']['bounce_rate']['change'],
                'change_unit' => 'pts',
                'polarity'    => 'negative',
                'ring'        => $data['glance']['bounce_rate']['value'] !== '' ? floatval($data['glance']['bounce_rate']['value']) : null,
                'tooltip'     => esc_html__('Share of visits that started on this page and saw no other page. A visit is one visitor on one day. Lower is better.', 'wp-statistics'),
            ],
            [
                'label'       => esc_html__('Exit Rate', 'wp-statistics'),
                'value'       => $data['glance']['exit_rate']['value'],
                'change'      => $data['glance']['exit_rate']['change'],
                'change_unit' => 'pts',
                'polarity'    => 'negative',
                'ring'        => $data['glance']['exit_rate']['value'] !== '' ? floatval($data['glance']['exit_rate']['value']) : null,
                'tooltip'     => esc_html__('Share of visitors of this page whose visit ended here. Lower is better.', 'wp-statistics'),
            ]
        ];

        // Words and comments describe the post, not its traffic: they go next to the card title (not for products)
        $titleMeta = [];
        if ($postType !== 'product') {
            if (WordCountService::isActive() && isset($data['glance']['words']['value'])) {
                $words       = intval($data['glance']['words']['value']);
                /* translators: %s: number of words */
                $titleMeta[] = sprintf(_n('%s word', '%s words', $words, 'wp-statistics'), number_format_i18n($words));
            }

            if (post_type_supports($postType, 'comments')) {
                $comments    = intval($data['glance']['comments']['value']);
                /* translators: %s: number of comments */
                $titleMeta[] = sprintf(_n('%s comment', '%s comments', $comments, 'wp-statistics'), number_format_i18n($comments));
            }
        }

        $metrics = apply_filters('wp_statistics_single_content_analytics_glance_metrics', $metrics, $postId);

        View::load("components/objects/glance-card", ['metrics' => $metrics, 'two_column' => true, 'title_meta' => implode(' · ', $titleMeta)]);

        View::load("components/traffic-summary", ['data' => $data]);

        $operatingSystems = [
            'title'     => esc_html__('Operating Systems', 'wp-statistics'),
            'tooltip'   => esc_html__('Visitors by operating system.', 'wp-statistics'),
            'unique_id' => 'content_operating_systems'
        ];
        View::load("components/charts/horizontal-bar", $operatingSystems);

        $browsers = [
            'title'     => esc_html__('Browsers', 'wp-statistics'),
            'tooltip'   => esc_html__('Visitors by browser.', 'wp-statistics'),
            'unique_id' => 'content_browsers'
        ];
        View::load("components/charts/horizontal-bar", $browsers);

        $deviceModels = [
            'title'     => esc_html__('Device Models', 'wp-statistics'),
            'tooltip'   => esc_html__('Visitors by device model.', 'wp-statistics'),
            'unique_id' => 'content_device_models'
        ];
        View::load("components/charts/horizontal-bar", $deviceModels);

        $deviceUsage = [
            'title'     => esc_html__('Device Usage', 'wp-statistics'),
            'tooltip'   => esc_html__('Visitors by device type.', 'wp-statistics'),
            'unique_id' => 'content_device_usage'
        ];
        View::load("components/charts/horizontal-bar", $deviceUsage);
        ?>
    </div>

    <div class="postbox-container" id="wps-postbox-container-2">
        <?php
        $performance = [
            'title' => esc_html__('Performance', 'wp-statistics'),
            'type'  => 'single'
        ];
        View::load("components/charts/performance", $performance);

        $topCountries = [
            'tooltip' => esc_html__('Countries with the most visitors.', 'wp-statistics'),
            'data'    => $data['visitors_country']
        ];
        View::load("components/tables/top-countries", $topCountries);

        do_action('wp_statistics_single_content_search_console_widgets');

        View::load("components/tables/content-channels", ['data' => $data['entry_channels'] ?? []]);

        $topReferring = [
            'title'   => esc_html__('Sites that sent visitors here', 'wp-statistics'),
            'tooltip' => esc_html__('Other websites whose links brought visitors to this page.', 'wp-statistics'),
            'data'    => $data['referrers']
        ];
        View::load("components/tables/top-referring", $topReferring);

        /**
         * Cards after "Top Referring" on the single content report: how visitors found the post,
         * what they did on it, where they went next (core, Marketing, Data Plus).
         *
         * @param int $postId The post being reported on.
         */
        do_action('wp_statistics_single_content_widgets', $postId);
        ?>
    </div>

</div>