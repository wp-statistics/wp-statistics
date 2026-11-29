<?php

namespace WP_Statistics\Models;

use WP_Statistics\Utils\Query;
use WP_Statistics\Abstracts\BaseModel;
use WP_Statistics\Components\DateRange;

/**
 * "Channels" on Referrals > Overview: per source channel, its visitors, change versus the
 * previous period (DateRange::getPrevPeriod(), like the other widgets) and its top source.
 *
 * Visitors who did not come from another site or a campaign count as Direct, whatever their stored
 * channel. That is the same rule as "Visitors from other sites" (VisitorsModel::countReferredVisitors()),
 * so the channel rows without Direct add up to the number at the top of the page.
 *
 * Two cheap queries on the visitor table, both bound to a date range on visitor.last_counter
 * (the first column of the date_ip_agent index):
 *  1. This range, grouped by source_channel, source_name and referred flag.
 *  2. The previous period, grouped by source_channel and referred flag.
 */
class ChannelComparisonModel extends BaseModel
{
    /**
     * Channels shown at the bottom of the table, whatever their size.
     */
    const LAST_CHANNELS = ['direct', 'unassigned'];

    /**
     * Channels listed one by one on the Overview card; smaller ones share one row.
     */
    const OVERVIEW_ROWS = 6;

    /**
     * 1 when the visitor came from another site or a campaign, the rule of
     * VisitorsModel::countReferredVisitors() and the "Visitors from other sites" chart.
     */
    const REFERRED_FLAG = "(CASE WHEN (visitor.referred != '') OR (visitor.source_channel IS NOT NULL AND visitor.source_channel != 'direct') THEN 1 ELSE 0 END)";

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
            self::REFERRED_FLAG . ' AS is_referred',
        ])
            ->from('visitor')
            ->whereDate('visitor.last_counter', $args['date'])
            ->groupBy(['visitor.source_channel', 'visitor.source_name', 'is_referred'])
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
            self::REFERRED_FLAG . ' AS is_referred',
        ])
            ->from('visitor')
            ->whereDate('visitor.last_counter', $args['date'])
            ->groupBy(['visitor.source_channel', 'is_referred'])
            ->getAll();

        $result = [];
        foreach ((array)$rows as $row) {
            $key          = self::rowKey($row);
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
     * Channel of a query row: Direct when the visitor did not come from another site or a campaign
     * (is_referred = 0), so Direct is everything the "Visitors from other sites" total leaves out.
     * A row without the flag (older callers) keeps its stored channel.
     *
     * @param object|array $row
     * @return string
     */
    public static function rowKey($row)
    {
        $row = (object)$row;

        if (isset($row->is_referred) && (string)$row->is_referred === '0') {
            return 'direct';
        }

        $key = self::channelKey($row->channel ?? null);

        // A referred visit stored as Direct (it has a referrer): not Direct, its channel is not known
        if ($key === 'direct' && isset($row->is_referred)) {
            return 'unassigned';
        }

        return $key;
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
            $key = self::rowKey($row);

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

    /**
     * The Overview card: Direct apart, the biggest channels one by one and the rest in one row.
     *
     * @param array $rows    buildComparison() output.
     * @param int   $maxRows Channels listed one by one (not known always joins the grouped row).
     * @return array {
     *     @type array    $rows   buildComparison() rows without Direct. A grouped row has channel 'other'
     *                            and `channels` (keys, biggest first) and `top_sources` (strings).
     *     @type int      $total  Visitors of all rows, the "Visitors from other sites" total.
     *     @type array|null $direct The Direct row, null when there is none.
     * }
     */
    public static function buildOverview($rows, $maxRows = self::OVERVIEW_ROWS)
    {
        $direct = null;
        $named  = [];
        $rest   = [];

        foreach ((array)$rows as $row) {
            if ($row['channel'] === 'direct') {
                $direct = $row;
            } elseif ($row['channel'] === 'unassigned') {
                $rest[] = $row;
            } else {
                $named[] = $row;
            }
        }

        // buildComparison() sorts by visitors already; the smallest named channels join "not known"
        $rest  = array_merge(array_slice($named, $maxRows), $rest);
        $named = array_slice($named, 0, $maxRows);

        if (count($rest) === 1) {
            $named[] = $rest[0];
        } elseif (count($rest) > 1) {
            usort($rest, function ($a, $b) {
                return $b['visitors'] <=> $a['visitors'];
            });

            $visitors = array_sum(array_column($rest, 'visitors'));
            $prev     = array_sum(array_column($rest, 'prev_visitors'));

            $named[] = [
                'channel'       => 'other',
                'channels'      => array_column($rest, 'channel'),
                'top_sources'   => array_values(array_filter(array_column($rest, 'top_source'))),
                'visitors'      => $visitors,
                'prev_visitors' => $prev,
                'change'        => $prev > 0 ? round(($visitors - $prev) / $prev * 100, 1) : null,
                'top_source'    => null,
            ];
        }

        return [
            'rows'   => $named,
            'total'  => array_sum(array_column($named, 'visitors')),
            'direct' => $direct,
        ];
    }
}
