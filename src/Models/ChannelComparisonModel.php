<?php

namespace WP_Statistics\Models;

use WP_Statistics\Utils\Query;
use WP_Statistics\Abstracts\BaseModel;
use WP_Statistics\Components\DateRange;

/**
 * "Channels compared" on Referrals > Overview: per source channel, its visitors, change versus the
 * previous period (DateRange::getPrevPeriod(), like the other widgets), views per visitor, share of
 * one-page visits and its top source.
 *
 * Two cheap queries on the visitor table, both bound to a date range on visitor.last_counter
 * (the first column of the date_ip_agent index):
 *  1. This range, grouped by source_channel and source_name.
 *  2. The previous period, grouped by source_channel.
 */
class ChannelComparisonModel extends BaseModel
{
    /**
     * Channels shown at the bottom of the table, whatever their size.
     */
    const LAST_CHANNELS = ['direct', 'unassigned'];

    /**
     * @param array $args {
     *     @type array|string $date Date range, defaults to the page's range.
     * }
     * @return array List of rows, see buildComparison().
     */
    public function getChannelComparison($args = [])
    {
        $args = $this->parseArgs($args, ['date' => '']);

        $date = is_string($args['date']) ? DateRange::get($args['date']) : $args['date'];

        $rows = $this->getChannelSourceRows(['date' => $date]);
        $prev = $this->getChannelVisitors(['date' => self::getPrevRange($date)]);

        return self::buildComparison($rows, $prev);
    }

    /**
     * Visitors, views and one-page visits per channel and source name.
     *
     * @param array $args date.
     * @return array Objects with channel, source_name, visitors, views, one_page.
     */
    public function getChannelSourceRows($args = [])
    {
        $args = $this->parseArgs($args, ['date' => '']);

        $rows = Query::select([
            'visitor.source_channel AS channel',
            'visitor.source_name AS source_name',
            'COUNT(visitor.ID) AS visitors',
            'SUM(visitor.hits) AS views',
            'SUM(CASE WHEN visitor.hits = 1 THEN 1 ELSE 0 END) AS one_page',
        ])
            ->from('visitor')
            ->whereDate('visitor.last_counter', $args['date'])
            ->groupBy(['visitor.source_channel', 'visitor.source_name'])
            ->getAll();

        return $rows ? $rows : [];
    }

    /**
     * Visitors per channel, for the previous-period compare.
     *
     * @param array $args date.
     * @return array [channel key => visitors]. Rows without a channel use 'unassigned'.
     */
    public function getChannelVisitors($args = [])
    {
        $args = $this->parseArgs($args, ['date' => '']);

        $rows = Query::select([
            'visitor.source_channel AS channel',
            'COUNT(visitor.ID) AS visitors',
        ])
            ->from('visitor')
            ->whereDate('visitor.last_counter', $args['date'])
            ->groupBy('visitor.source_channel')
            ->getAll();

        $result = [];
        foreach ((array)$rows as $row) {
            $key          = self::channelKey($row->channel);
            $result[$key] = ($result[$key] ?? 0) + intval($row->visitors);
        }

        return $result;
    }

    /**
     * The previous period: the same number of days right before the range, the same helper the
     * other widgets use (DateRange::getPrevPeriod()).
     *
     * @param array $date ['from' => 'Y-m-d', 'to' => 'Y-m-d']
     * @return array
     */
    public static function getPrevRange($date)
    {
        $from = !empty($date['from']) ? substr($date['from'], 0, 10) : '';
        $to   = !empty($date['to']) ? substr($date['to'], 0, 10) : '';

        if ($from === '' || $to === '') {
            return [];
        }

        return DateRange::getPrevPeriod(['from' => $from, 'to' => $to]);
    }

    /**
     * @param string|null $channel
     * @return string
     */
    public static function channelKey($channel)
    {
        return is_string($channel) && $channel !== '' ? $channel : 'unassigned';
    }

    /**
     * Folds the per-source rows into one row per channel.
     *
     * @param array $rows getChannelSourceRows() output.
     * @param array $prev getChannelVisitors() output for the previous period.
     * @return array Rows sorted by visitors, Direct and unassigned last. Each row:
     *  channel, visitors, views, one_page, views_per_visitor (float), one_page_rate (float, 0-100),
     *  prev_visitors (int), change (float|null, null when the previous period had none), top_source (string|null).
     */
    public static function buildComparison($rows, $prev = [])
    {
        $channels = [];

        foreach ((array)$rows as $row) {
            $row = (object)$row;
            $key = self::channelKey($row->channel ?? null);

            if (!isset($channels[$key])) {
                $channels[$key] = ['channel' => $key, 'visitors' => 0, 'views' => 0, 'one_page' => 0, 'sources' => []];
            }

            $visitors = intval($row->visitors ?? 0);

            $channels[$key]['visitors'] += $visitors;
            $channels[$key]['views']    += intval($row->views ?? 0);
            $channels[$key]['one_page'] += intval($row->one_page ?? 0);

            $source = isset($row->source_name) ? trim((string)$row->source_name) : '';
            if ($source !== '') {
                $channels[$key]['sources'][$source] = ($channels[$key]['sources'][$source] ?? 0) + $visitors;
            }
        }

        $result = [];
        foreach ($channels as $key => $channel) {
            if ($channel['visitors'] <= 0) continue;

            $topSource = null;
            if (!empty($channel['sources'])) {
                arsort($channel['sources']);
                $topSource = (string)array_key_first($channel['sources']);
            }

            $prevVisitors = intval($prev[$key] ?? 0);

            $result[] = [
                'channel'           => $key,
                'visitors'          => $channel['visitors'],
                'views'             => $channel['views'],
                'one_page'          => $channel['one_page'],
                'views_per_visitor' => round($channel['views'] / $channel['visitors'], 2),
                'one_page_rate'     => round($channel['one_page'] / $channel['visitors'] * 100, 1),
                'prev_visitors'     => $prevVisitors,
                'change'            => $prevVisitors > 0 ? round(($channel['visitors'] - $prevVisitors) / $prevVisitors * 100, 1) : null,
                'top_source'        => $topSource,
            ];
        }

        usort($result, function ($a, $b) {
            $aLast = array_search($a['channel'], self::LAST_CHANNELS, true);
            $bLast = array_search($b['channel'], self::LAST_CHANNELS, true);

            if ($aLast !== false || $bLast !== false) {
                if ($aLast === false) return -1;
                if ($bLast === false) return 1;
                return $aLast <=> $bLast;
            }

            return $b['visitors'] <=> $a['visitors'];
        });

        return $result;
    }
}
