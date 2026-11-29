<?php

namespace WP_Statistics\Service\Admin\Referrals;

use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Models\ChannelComparisonModel;
use WP_Statistics\Service\Charts\ChartDataProviderFactory;

class ReferralsDataProvider
{
    /**
     * Grouping of the Search Engines and Social Media tables.
     *
     * Same as the charts above them, these tables also count visits that come without a
     * referrer but have a source (paid clicks recognised by their landing URL, such as
     * Microsoft Ads or OpenAI Ads). Those visits have no domain, so they are grouped by
     * source name; a visit with a domain stays grouped by domain and channel as before.
     */
    const REFERRER_AND_SOURCE_GROUP = [
        'visitor.referred',
        'visitor.source_channel',
        "(CASE WHEN visitor.referred IS NULL OR visitor.referred = '' THEN visitor.source_name ELSE '' END)"
    ];

    protected $args;
    private $visitorsModel;
    private $overviewChartData;


    public function __construct($args)
    {
        $this->args = $args;

        $this->visitorsModel = new VisitorsModel();
    }

    /**
     * Referrals > Overview: the cards under the chart. Every query is bound to the page range.
     *
     * "Visitors from other sites" (the chart) and "Channels" use one rule: a visitor came from another
     * site or a campaign, not Direct. So the Channels rows add up to the chart total, and Direct is one
     * line under the table.
     *
     * @return array
     */
    public function getReferralsOverview()
    {
        $date = $this->args['date'] ?? '';

        return [
            'channels'  => ChannelComparisonModel::buildOverview((new ChannelComparisonModel())->getChannelComparison(['date' => $date])),
            'top_sites' => $this->getTopSites(),
        ];
    }

    /**
     * "Top sites" card: the top 5 sites for All, Search and Social. Paid rows (Google Ads, Facebook Ads)
     * stay apart from the free ones, and l.facebook.com counts as facebook.com.
     *
     * @param int $limit
     * @return array ['all' => rows, 'search' => rows, 'social' => rows]
     */
    public function getTopSites($limit = 5)
    {
        $groups = [
            'all'    => '',
            'search' => ['search', 'paid_search'],
            'social' => ['social', 'paid_social'],
        ];

        $result = [];
        foreach ($groups as $key => $channels) {
            $result[$key] = $this->visitorsModel->getReferrers([
                'date'           => $this->args['date'] ?? '',
                'source_channel' => $channels,
                'decorate'       => true,
                'group_sites'    => true,
                'group_by'       => ['visitor.referred', 'visitor.source_channel'],
                'per_page'       => $limit,
                'page'           => 1,
            ]);
        }

        return $result;
    }

    /**
     * Data of the "Visitors from other sites" chart, read by assets/dev/javascript/pages/referrals.js.
     *
     * @return array
     */
    public function getReferralsOverviewChartData()
    {
        if (!empty($this->overviewChartData)) return $this->overviewChartData;

        $this->overviewChartData = [
            'traffic_chart_data' => ChartDataProviderFactory::trafficChart(array_merge($this->args, ['referred_visitors' => true]))->getData(),
        ];

        return $this->overviewChartData;
    }

    public function getReferredVisitors()
    {
        return [
            'visitors' => $this->visitorsModel->getReferredVisitors(array_merge(['order_by' => VisitorsModel::LATEST_ORDER_BY], $this->args)),
            'total'    => $this->visitorsModel->countReferredVisitors($this->args)
        ];
    }

    public function getReferrers()
    {
        return [
            'referrers' => $this->visitorsModel->getReferrers(array_merge($this->args, [
                'decorate'    => true,
                'group_sites' => true,
                'group_by'    => ['visitor.referred', 'visitor.source_channel']
            ])),
            'total'     => $this->visitorsModel->countReferrers(array_merge($this->args, [
                'group_sites' => true,
                'group_by'    => ['visitor.referred', 'visitor.source_channel']
            ])),
            // Share base: all referrals in the range (every row, not only this page)
            'referrals' => intval($this->visitorsModel->countReferrers(array_merge($this->args, [
                'sum_visitors' => true
            ])))
        ];
    }

    public function getSourceCategories()
    {
        $sourceCategories = $this->visitorsModel->getReferrers(array_merge($this->args, [
            'group_by' => ['visitor.source_channel'],
            'decorate' => true,
            'not_null' => false
        ]));

        $total = 0;
        foreach ($sourceCategories as $sourceCategory) {
            $total += $sourceCategory->getTotalReferrals(true);
        }

        return [
            'categories' => $sourceCategories,
            'total'      => $total
        ];
    }

    public function getSearchEngineReferrals()
    {
        $args = wp_parse_args(array_filter($this->args), [
            'source_channel' => ['search', 'paid_search'],
        ]);

        return [
            'referrers' => $this->visitorsModel->getReferrers(array_merge($args, [
                'decorate'    => true,
                'not_null'    => false,
                'group_sites' => true,
                'group_by'    => self::REFERRER_AND_SOURCE_GROUP
            ])),
            'total'     => $this->visitorsModel->countReferrers(array_merge($args, [
                'not_null'    => false,
                'group_sites' => true,
                'group_by'    => self::REFERRER_AND_SOURCE_GROUP
            ])),
            // Share base: all referrals of these channels, the same total the chart above the table shows
            'referrals' => intval($this->visitorsModel->countReferrers(array_merge($args, [
                'not_null'     => false,
                'sum_visitors' => true
            ])))
        ];
    }

    public function getSocialMediaReferrals()
    {
        $args = wp_parse_args(array_filter($this->args), [
            'source_channel' => ['social', 'paid_social']
        ]);

        return [
            'referrers' => $this->visitorsModel->getReferrers(array_merge($args, [
                'decorate'    => true,
                'not_null'    => false,
                'group_sites' => true,
                'group_by'    => self::REFERRER_AND_SOURCE_GROUP
            ])),
            'total'     => $this->visitorsModel->countReferrers(array_merge($args, [
                'not_null'    => false,
                'group_sites' => true,
                'group_by'    => self::REFERRER_AND_SOURCE_GROUP
            ])),
            // Share base: all referrals of these channels, the same total the chart above the table shows
            'referrals' => intval($this->visitorsModel->countReferrers(array_merge($args, [
                'not_null'     => false,
                'sum_visitors' => true
            ])))
        ];
    }

    public function getSearchEnginesChartsData()
    {
        $searchEngineChart = ChartDataProviderFactory::searchEngineChart($this->args);

        return [
            'search_engine_chart_data' => $searchEngineChart->getData()
        ];
    }

    public function getSocialMediaChartsData()
    {
        $socialMediaChart = ChartDataProviderFactory::socialMediaChart($this->args);

        return [
            'social_media_chart_data' => $socialMediaChart->getData()
        ];
    }

    public function getSourceCategoryChartsData()
    {
        $searchEngineChart = ChartDataProviderFactory::sourceCategoryChart($this->args);

        return [
            'source_category_chart_data' => $searchEngineChart->getData()
        ];
    }
}