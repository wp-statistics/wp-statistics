<?php

namespace WP_Statistics\Service\Admin\Geographic;

use WP_STATISTICS\Helper;
use WP_STATISTICS\Country;
use WP_Statistics\Components\DateRange;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Service\Charts\ChartDataProviderFactory;

class GeographicDataProvider
{
    /**
     * Cities are grouped with their country and region, so cities with the same name in different places stay apart.
     */
    const CITY_GROUP = ['visitor.location', 'visitor.region', 'visitor.city'];

    protected $args;
    protected $visitorsModel;

    public function __construct($args)
    {
        $this->args = $args;

        $this->visitorsModel = new VisitorsModel();
    }

    public function getOverviewData()
    {
        $args = array_merge($this->args, ['per_page' => 5, 'page' => 1]);

        // One "(not set)" row for NULL, empty and unknown locations, the same row as the Countries tab
        $countries     = $this->visitorsModel->getVisitorsGeoData(array_merge($args, ['merge_unknown_country' => true]));
        $cities        = $this->visitorsModel->getVisitorsGeoData(array_merge($args, ['group_by' => self::CITY_GROUP, 'not_null' => 'visitor.city']));
        $globalRegions = $this->visitorsModel->getVisitorsGeoData(array_merge($args, ['group_by' => ['visitor.location', 'visitor.region'], 'not_null' => 'visitor.region', 'per_page' => 1]));
        $states        = $this->visitorsModel->getVisitorsGeoData(array_merge($args, ['country' => 'US', 'continent' => 'North America', 'group_by' => ['region'], 'not_null' => 'visitor.region']));

        $data = [
            'summary'   => [
                'country'   => !empty($countries[0]->country) ? Country::getName($countries[0]->country) : '',
                'region'    => $globalRegions[0]->region ?? '',
                'city'      => $cities[0]->city ?? '',
            ],
            'countries' => $countries,
            // Base of the Top Countries "Share" column: all visitors in the range, not only the five rows
            'countries_visitors' => $this->visitorsModel->countGeoVisitors($this->args),
            'cities'    => $cities,
            'states'    => $states,
        ];


        // Add country region data, if user country is detected
        $userCountry = Helper::getTimezoneCountry();
        if ($userCountry) {
            $data['regions'] = $this->visitorsModel->getVisitorsGeoData(array_merge($args, ['country' => $userCountry, 'group_by' => ['country', 'region'], 'not_null' => 'visitor.region']));
        }

        return $data;
    }

    public function getOverviewChartData()
    {
        $mapData        = ChartDataProviderFactory::mapChart()->getData();
        $europeData     = ChartDataProviderFactory::countryChart(['continent' => 'Europe'])->getData();
        $continentsData = ChartDataProviderFactory::continentChart()->getData();

        return [
            'map_chart_data'        => $mapData,
            'europe_chart_data'     => $europeData,
            'continent_chart_data'  => $continentsData
        ];
    }

    public function getCountriesData()
    {
        return [
            // One "(not set)" row for NULL, empty and unknown locations, grouped in SQL so every page
            // and the row total agree (the same row as the Top Countries widget)
            'countries' => $this->visitorsModel->getVisitorsGeoData(array_merge($this->args, ['merge_unknown_country' => true])),
            'total'     => $this->visitorsModel->countGeoData(array_merge($this->args, ['merge_unknown_country' => true])),
            // Share base: every visitor in the range, so the column adds up to 100% over all rows (incl. "(not set)")
            'visitors'  => $this->visitorsModel->countGeoVisitors($this->args)
        ];
    }

    public function getCitiesData()
    {
        $args = array_merge(
            $this->args,
            [
                'group_by'     => self::CITY_GROUP,
                'not_null'     => 'visitor.city',
                'count_field'  => 'city',
                'count_fields' => self::CITY_GROUP
            ]
        );

        return [
            'cities'   => $this->visitorsModel->getVisitorsGeoData($args),
            'total'    => $this->visitorsModel->countGeoData($args),
            // Share base: visitors with a known city (the same rows as the list)
            'visitors' => $this->visitorsModel->countGeoVisitors($args)
        ];
    }

    public function getEuropeData()
    {
        $args = array_merge(
            $this->args,
            ['continent' => 'Europe']
        );

        return [
            'countries' => $this->visitorsModel->getVisitorsGeoData(array_merge($args, ['merge_unknown_country' => true])),
            'total'     => $this->visitorsModel->countGeoData(array_merge($args, ['merge_unknown_country' => true])),
            // Share base: all visitors from Europe
            'visitors'  => $this->visitorsModel->countGeoVisitors($args)
        ];
    }

    public function getUsData()
    {
        $args = array_merge(
            $this->args,
            [
                'country'     => 'US',
                'continent'   => 'North America',
                'group_by'    => ['region'],
                'count_field' => 'region',
                'not_null'    => 'visitor.region'
            ]
        );

        return [
            'states'   => $this->visitorsModel->getVisitorsGeoData($args),
            'total'    => $this->visitorsModel->countGeoData($args),
            // Share base: US visitors with a known state (the same rows as the list)
            'visitors' => $this->visitorsModel->countGeoVisitors($args)
        ];
    }

    public function getRegionsData()
    {
        $countryCode = Helper::getTimezoneCountry();

        $args = array_merge(
            $this->args,
            [
                'country'     => $countryCode,
                'group_by'    => ['country', 'region'],
                'count_field' => 'region',
                'not_null'    => 'visitor.region'
            ]
        );

        return [
            'regions' => $this->visitorsModel->getVisitorsGeoData($args),
            'total'   => $this->visitorsModel->countGeoData($args)
        ];
    }

    public function getSingleCountryData()
    {
        $geoData = $this->visitorsModel->getVisitorsGeoData($this->args);
        $stats   = reset($geoData);

        $prevGeoData = $this->visitorsModel->getVisitorsGeoData(array_merge($this->args, ['date' => DateRange::getPrevPeriod()]));
        $prevStats   = reset($prevGeoData);

        $visitors     = !empty($stats) ? $stats->visitors : 0;
        $prevVisitors = !empty($prevStats) ? $prevStats->visitors : 0;

        $views     = !empty($stats) ? $stats->views : 0;
        $prevViews = !empty($prevStats) ? $prevStats->views : 0;

        $regions = $this->visitorsModel->getVisitorsGeoData(array_merge(
            $this->args,
            [
                'group_by'    => ['region'],
                'count_field' => 'region',
                'not_null'    => 'visitor.region',
                'per_page'    => 20
            ]
        ));

        $cities = $this->visitorsModel->getVisitorsGeoData(array_merge(
            $this->args,
            [
                'group_by'    => self::CITY_GROUP,
                'count_field' => 'city',
                'not_null'    => 'visitor.city',
                'per_page'    => 10,
                'page'        => !empty($this->args['cities_page']) ? $this->args['cities_page'] : 1
            ]
        ));

        $citiesTotal = $this->visitorsModel->countGeoData(array_merge(
            $this->args,
            [
                'group_by'     => self::CITY_GROUP,
                'count_field'  => 'city',
                'count_fields' => self::CITY_GROUP,
                'not_null'     => 'visitor.city',
            ]
        ));

        $referrers = $this->visitorsModel->getReferrers($this->args);

        return [
            'glance'     => [
                'visitors' => [
                    'value'  => $visitors,
                    'change' => Helper::calculatePercentageChange($prevVisitors, $visitors)
                ],
                'views'    => [
                    'value'  => $views,
                    'change' => Helper::calculatePercentageChange($prevViews, $views)
                ],
                'region' => [
                    'value' => !empty($regions) ? $regions[0]->region : ''
                ],
                'city' => [
                    'value' => !empty($cities) ? $cities[0]->city : ''
                ],
                'referrer' => [
                    'value' => !empty($referrers) ? $referrers[0]->referred : ''
                ]
            ],
            'regions'   => $regions,
            'cities'    => [
                'data'  => $cities,
                'total' => $citiesTotal
            ],
            'referrers' => $referrers
        ];
    }

    public function getSingleCountryChartsData()
    {
        $platformDataProvider       = ChartDataProviderFactory::platformCharts($this->args);
        $searchEngineDataProvider   = ChartDataProviderFactory::searchEngineChart($this->args);
        $trafficTrendsDataProvider  = ChartDataProviderFactory::trafficChart($this->args);

        return [
            'search_engine_chart_data'  => $searchEngineDataProvider->getData(),
            'os_chart_data'             => $platformDataProvider->getOsData(),
            'browser_chart_data'        => $platformDataProvider->getBrowserData(),
            'device_chart_data'         => $platformDataProvider->getDeviceData(),
            'model_chart_data'          => $platformDataProvider->getModelData(),
            'traffic_chart_data'        => $trafficTrendsDataProvider->getData()
        ];
    }
}