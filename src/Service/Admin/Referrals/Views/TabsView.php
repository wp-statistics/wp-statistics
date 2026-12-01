<?php

namespace WP_Statistics\Service\Admin\Referrals\Views;

use Exception;
use WP_Statistics\Components\View;
use WP_STATISTICS\Menus;
use WP_STATISTICS\Admin_Assets;
use WP_STATISTICS\Option;
use WP_Statistics\Service\Admin\ExportImport\ExportTypes;
use WP_Statistics\Utils\Request;
use WP_STATISTICS\Admin_Template;
use WP_Statistics\Abstracts\BaseTabView;
use WP_Statistics\Service\Admin\NoticeHandler\Notice;
use WP_Statistics\Service\Admin\Referrals\ReferralsDataProvider;

class TabsView extends BaseTabView
{
    protected $defaultTab = 'overview';
    protected $tabs = [
        'overview',
        'referred-visitors',
        'referrers',
        'search-engines',
        'campaigns',
        'utm-performance',
        'social-media',
        'source-categories',
        'google-search',
    ];

    public function __construct()
    {
        parent::__construct();

        $sourceChannel = Request::get('source_channel');

        // Search Engines starts on free search only, so paid ads do not look like SEO growth.
        if ($this->isTab('search-engines')) {
            $sourceChannel = self::getSearchChannel($sourceChannel);
        }

        // Social Media too: free social first, so its total matches "Organic social" on the Overview.
        if ($this->isTab('social-media')) {
            $sourceChannel = self::getSocialChannel($sourceChannel);
        }

        $args = [
            'referrer'       => Request::get('referrer'),
            'source_channel' => $sourceChannel,
            'order'          => Request::get('order', 'DESC'),
            'per_page'       => Admin_Template::$item_per_page,
            'page'           => Admin_Template::getCurrentPaged()
        ];

        $this->dataProvider = new ReferralsDataProvider($args);
    }

    /**
     * Channel the Search Engines tab shows: free search by default, paid ads, or both ("all").
     *
     * @param string|null $requested The `source_channel` query value.
     * @return string 'search', 'paid_search', or '' for both.
     */
    public static function getSearchChannel($requested)
    {
        if ($requested === 'paid_search') return 'paid_search';
        if ($requested === 'all') return '';

        return 'search';
    }

    /**
     * Channel the Social Media tab shows: free social by default, paid ads, or both ("all").
     *
     * @param string|null $requested The `source_channel` query value.
     * @return string 'social', 'paid_social', or '' for both.
     */
    public static function getSocialChannel($requested)
    {
        if ($requested === 'paid_social') return 'paid_social';
        if ($requested === 'all') return '';

        return 'social';
    }

    public function getOverviewData()
    {
        wp_localize_script(Admin_Assets::$prefix, 'Wp_Statistics_Referrals_Object', $this->dataProvider->getReferralsOverviewChartData());

        return $this->dataProvider->getReferralsOverview();
    }

    public function getReferredVisitorsData()
    {
        return $this->dataProvider->getReferredVisitors();
    }

    public function getReferrersData()
    {
        return $this->dataProvider->getReferrers();
    }

    public function getSearchEnginesData()
    {
        wp_localize_script(Admin_Assets::$prefix, 'Wp_Statistics_Referrals_Object', $this->dataProvider->getSearchEnginesChartsData());

        $data = $this->dataProvider->getSearchEngineReferrals();

        $data['channel'] = self::getSearchChannel(Request::get('source_channel'));

        return $data;
    }

    public function getSourceCategoriesData()
    {
        wp_localize_script(Admin_Assets::$prefix, 'Wp_Statistics_Referrals_Object', $this->dataProvider->getSourceCategoryChartsData());

        return $this->dataProvider->getSourceCategories();
    }

    public function getSocialMediaData()
    {
        wp_localize_script(Admin_Assets::$prefix, 'Wp_Statistics_Referrals_Object', $this->dataProvider->getSocialMediaChartsData());

        $data = $this->dataProvider->getSocialMediaReferrals();

        $data['channel'] = self::getSocialChannel(Request::get('source_channel'));

        return $data;
    }

    public function render()
    {
        try {
            $data     = $this->getTabData();
            $template = $this->getCurrentTab();

            $args = [
                'title'       => esc_html__('Referrals', 'wp-statistics'),
                'pageName'    => Menus::get_page_slug('referrals'),
                'custom_get'  => [
                    'tab'          => $this->getCurrentTab(),
                    'order_by'     => Request::get('order_by'),
                    'order'        => Request::get('order'),
                    'referrer'     => Request::get('referrer'),
                    'pid'          => Request::get('pid'),
                    'utm_source'   => Request::get('utm_source'),
                    'utm_medium'   => Request::get('utm_medium'),
                    'utm_campaign' => Request::get('utm_campaign'),
                    'utm_param'    => Request::get('utm_param')
                ],
                'filters'     => ['source-channels'],
                'DateRang'    => Admin_Template::DateRange(),
                'hasDateRang' => true,
                'data'        => $data,
                'pagination'  => Admin_Template::paginate_links([
                    'total' => $data['total'] ?? 0,
                    'echo'  => false
                ]),
                'tabs'        => [
                    [
                        'id'    => 'overview',
                        'link'  => Menus::admin_url('referrals', ['tab' => 'overview']),
                        'title' => esc_html__('Overview', 'wp-statistics'),
                        'class' => $this->isTab('overview') ? 'current' : '',
                        'export'=> [ExportTypes::CSV_METRICS, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'    => 'referred-visitors',
                        'link'  => Menus::admin_url('referrals', ['tab' => 'referred-visitors']),
                        'title' => esc_html__('Referred Visitors', 'wp-statistics'),
                        'class' => $this->isTab('referred-visitors') ? 'current' : '',
                        'export'=> [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'    => 'referrers',
                        'link'  => Menus::admin_url('referrals', ['tab' => 'referrers']),
                        'title' => esc_html__('Referrers', 'wp-statistics'),
                        'class' => $this->isTab('referrers') ? 'current' : '',
                        'export'=> [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'    => 'search-engines',
                        'link'  => Menus::admin_url('referrals', ['tab' => 'search-engines']),
                        'title' => esc_html__('Search Engines', 'wp-statistics'),
                        'class' => $this->isTab('search-engines') ? 'current' : '',
                        'export'=> [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'    => 'social-media',
                        'link'  => Menus::admin_url('referrals', ['tab' => 'social-media']),
                        'title' => esc_html__('Social Media', 'wp-statistics'),
                        'class' => $this->isTab('social-media') ? 'current' : '',
                        'export'=> [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'    => 'source-categories',
                        'link'  => Menus::admin_url('referrals', ['tab' => 'source-categories']),
                        'title' => esc_html__('Source Categories', 'wp-statistics'),
                        'class' => $this->isTab('source-categories') ? 'current' : '',
                        'export'=> [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'           => 'campaigns',
                        'link'         => Menus::admin_url('referrals', ['tab' => 'campaigns']),
                        'title'        => esc_html__('Campaigns', 'wp-statistics'),
                        'class'        => $this->isTab('campaigns') ? 'current' : '',
                        'locked'       => true,
                        'tooltip'      => esc_html__('This report needs the Marketing add-on.', 'wp-statistics'),
                        'lockedTarget' => 'wp-statistics-marketing',
                        'export'       => [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'           => 'utm-performance',
                        'link'         => Menus::admin_url('referrals', ['tab' => 'utm-performance']),
                        'title'        => esc_html__('UTM Performance', 'wp-statistics'),
                        'class'        => $this->isTab('utm-performance') ? 'current' : '',
                        'locked'       => true,
                        'tooltip'      => esc_html__('This report needs the Marketing add-on.', 'wp-statistics'),
                        'lockedTarget' => 'wp-statistics-marketing',
                        'export'       => [ExportTypes::CSV_TABLE, ExportTypes::PDF_PAGE]
                    ],
                    [
                        'id'                 => 'google-search',
                        'link'               => Menus::admin_url('referrals', ['tab' => 'google-search']),
                        'title'              => esc_html__('Google Search', 'wp-statistics'),
                        'class'              => $this->isTab('google-search') ? 'current' : '',
                        'lastUpdated'        => true,
                        'lastUpdatedTooltip' => esc_html__('Search Console data updates once a day. Numbers are from the time shown.', 'wp-statistics'),
                        'locked'             => true,
                        'hidden'             => !Option::getByAddon('gsc_report', 'marketing', '1') && !Option::getByAddon('site', 'marketing'),
                        'tooltip'            => esc_html__('This report needs the Marketing add-on.', 'wp-statistics'),
                        'lockedTarget'       => 'wp-statistics-marketing',
                        'export'             => [ExportTypes::PDF_PAGE]
                    ]
                ]
            ];

            // Remove filters in overview tab
            if ($this->isTab('overview')) {
                $args['filters'] = [];
            }

            // Add referrer filter if tab is referred visitors
            if ($this->isTab('referred-visitors')) {
                array_unshift($args['filters'], 'referrer');
            }

            // Add UTM filter if tab is UTM performance
            if ($this->isTab(['utm-performance'])) {
                array_unshift($args['filters'], 'utm');
            }

            // Add UTM filter if tab is campaigns
            if ($this->isTab(['campaigns'])) {
                array_unshift($args['filters'], 'campaigns');
            }

            // Remove source channels filter if tab is source categories or utm-performance or campaigns
            if ($this->isTab(['source-categories', 'utm-performance', 'campaigns', 'google-search', 'referrers', 'overview'])) {
                $args['filters'] = array_values(array_diff($args['filters'], ['source-channels']));
            }

            // Search engines: the Free search / Paid ads / All switch above the chart replaces the channel filter
            if ($this->isTab('search-engines')) {
                $args['filters'] = [];
            }

            // Social media: the Free social / Paid ads / All switch above the chart replaces the channel filter
            if ($this->isTab('social-media')) {
                $args['filters'] = [];
            }

            Admin_Template::get_template(['layout/header', 'layout/tabbed-page-header'], $args);
            View::load("pages/referrals/$template", $args);
            do_action("wp_statistics_{$this->getCurrentPage()}_{$this->getCurrentTab()}_template", $args);
            Admin_Template::get_template(['layout/postbox.hide', 'layout/footer'], $args);
        } catch (Exception $e) {
            Notice::renderNotice($e->getMessage(), $e->getCode(), 'error');
        }
    }
}