<?php

namespace WP_Statistics\Models;

use WP_STATISTICS\DB;
use WP_Statistics\Abstracts\BaseModel;
use WP_Statistics\Components\DateRange;

/**
 * Goals reached after reading a post: of the visitors who viewed a post, how many later reached a
 * goal page or fired a goal event in the same visit (one visitor row is one visit, one visitor on one day).
 *
 * Three cheap, date-bound queries:
 *  1. Visitors who viewed the post in the range, with their first view of it (pages.id, then visitor_relationships.page_id).
 *  2. Their views of the goal pages in the range (visitor_relationships.visitor_id).
 *  3. Their goal events in the range (events.visitor_id).
 * A goal counts when its last page view or event is at or after the visitor's first view of the post.
 */
class GoalReachModel extends BaseModel
{
    /**
     * @param array $args {
     *     @type int          $resource_id   The post being reported on.
     *     @type array|string $resource_type Post types the post (and goal pages) can have.
     *     @type array|string $date          Date range, defaults to the page's range.
     *     @type array        $pages         Goal pages: [goal key => post ID].
     *     @type array        $events        Goal events: [goal key => event name].
     *     @type int          $max_visitors  Cap on the visitors read in step 1, latest first. Default 5000.
     * }
     * @return array ['readers' => int, 'reached' => int (visitors who reached any goal), 'goals' => [goal key => int]]
     */
    public function getGoalsReachedAfterPost($args = [])
    {
        global $wpdb;

        $args = $this->parseArgs($args, [
            'resource_id'   => '',
            'resource_type' => '',
            'date'          => '',
            'pages'         => [],
            'events'        => [],
            'max_visitors'  => 5000,
        ]);

        $pages  = array_filter(array_map('intval', (array)$args['pages']));
        $events = array_filter(array_map('strval', (array)$args['events']), 'strlen');
        $postId = intval($args['resource_id']);

        $result = ['readers' => 0, 'reached' => 0, 'goals' => array_fill_keys(array_merge(array_keys($pages), array_keys($events)), 0)];

        if ($postId <= 0) {
            return $result;
        }

        $date = is_string($args['date']) ? DateRange::get($args['date']) : $args['date'];
        $from = !empty($date['from']) ? $date['from'] : '';
        $to   = !empty($date['to']) ? $date['to'] : '';
        if (strlen($from) === 10) $from .= ' 00:00:00';
        if (strlen($to) === 10) $to .= ' 23:59:59';

        if ($from === '' || $to === '') {
            return $result;
        }

        $relationships = DB::table('visitor_relationships');
        $pagesTable    = DB::table('pages');
        $eventsTable   = DB::table('events');

        $types   = array_values(array_filter((array)$args['resource_type'], 'strlen'));
        $typeSql = $types ? ' AND p.type IN (' . implode(',', array_fill(0, count($types), '%s')) . ')' : '';

        // Step 1: visitors who viewed the post, and when they first viewed it
        $readers = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT vr.visitor_id, MIN(vr.date) AS first_seen FROM {$relationships} vr INNER JOIN {$pagesTable} p ON p.page_id = vr.page_id WHERE p.id = %d{$typeSql} AND vr.date BETWEEN %s AND %s GROUP BY vr.visitor_id ORDER BY first_seen DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            array_merge([$postId], $types, [$from, $to, max(1, intval($args['max_visitors']))])
        ));

        if (empty($readers)) {
            return $result;
        }

        $firstSeen = [];
        foreach ($readers as $reader) {
            $firstSeen[intval($reader->visitor_id)] = $reader->first_seen;
        }

        $result['readers'] = count($firstSeen);

        // The post is not a goal of itself
        $pages = array_filter($pages, function ($pageId) use ($postId) {
            return $pageId !== $postId;
        });

        if (empty($pages) && empty($events)) {
            return $result;
        }

        $reachedBy = [];
        $mark      = function ($visitorId, $key, $at) use (&$reachedBy, &$result, $firstSeen) {
            if (!isset($firstSeen[$visitorId]) || strcmp($at, $firstSeen[$visitorId]) < 0) {
                return;
            }
            if (!isset($reachedBy[$key][$visitorId])) {
                $reachedBy[$key][$visitorId] = true;
                $result['goals'][$key]++;
            }
            $reachedBy['*'][$visitorId] = true;
        };

        $pageKeys  = [];
        foreach ($pages as $key => $pageId) {
            $pageKeys[$pageId][] = $key;
        }
        $eventKeys = [];
        foreach ($events as $key => $eventName) {
            $eventKeys[$eventName][] = $key;
        }

        foreach (array_chunk(array_keys($firstSeen), 1000) as $chunk) {
            $idSql = implode(',', array_fill(0, count($chunk), '%d'));

            // Step 2: goal pages viewed by those visitors
            if (!empty($pageKeys)) {
                $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    "SELECT vr.visitor_id, p.id AS resource_id, MAX(vr.date) AS reached_at FROM {$relationships} vr INNER JOIN {$pagesTable} p ON p.page_id = vr.page_id WHERE vr.visitor_id IN ({$idSql}) AND p.id IN (" . implode(',', array_fill(0, count($pageKeys), '%d')) . "){$typeSql} AND vr.date BETWEEN %s AND %s GROUP BY vr.visitor_id, p.id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    array_merge($chunk, array_keys($pageKeys), $types, [$from, $to])
                ));

                foreach ($rows as $row) {
                    foreach ($pageKeys[intval($row->resource_id)] ?? [] as $key) {
                        $mark(intval($row->visitor_id), $key, $row->reached_at);
                    }
                }
            }

            // Step 3: goal events fired by those visitors
            if (!empty($eventKeys)) {
                $names = array_map('strval', array_keys($eventKeys));
                $rows  = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    "SELECT visitor_id, event_name, MAX(date) AS reached_at FROM {$eventsTable} WHERE visitor_id IN ({$idSql}) AND event_name IN (" . implode(',', array_fill(0, count($names), '%s')) . ") AND date BETWEEN %s AND %s GROUP BY visitor_id, event_name", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    array_merge($chunk, $names, [$from, $to])
                ));

                foreach ($rows as $row) {
                    foreach ($eventKeys[(string)$row->event_name] ?? [] as $key) {
                        $mark(intval($row->visitor_id), $key, $row->reached_at);
                    }
                }
            }
        }

        $result['reached'] = isset($reachedBy['*']) ? count($reachedBy['*']) : 0;

        return $result;
    }
}
