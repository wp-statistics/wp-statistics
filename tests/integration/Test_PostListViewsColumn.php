<?php

use WP_Statistics\Components\DateTime;
use WP_Statistics\Models\HistoricalModel;
use WP_Statistics\Models\ViewsModel;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Service\Admin\Posts\HitColumnHandler;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * The Views column on the Posts/Pages lists loads every listed post's count together:
 * one query per 500 posts, cached 12 hours, same numbers as the old one-query-per-post code.
 */
class Test_PostListViewsColumn extends WP_UnitTestCase
{
    private $postIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        foreach (['visitor', 'pages', 'visitor_relationships', 'historical'] as $table) {
            TableHandler::createTable($table, Manager::getSchemaForTable($table));
        }
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->emptyTables();
        $this->flushHitTransients();

        set_current_screen('edit.php');

        // Post 0: 3 + 4 views today, 5 views 40 days ago, 2 visitors; post 1: 10 views, 1 visitor;
        // post 2: 1 view today plus 100 historical views; posts 3 and 4: nothing.
        for ($i = 0; $i < 5; $i++) {
            $this->postIds[$i] = self::factory()->post->create(['post_date' => gmdate('Y-m-d H:i:s', strtotime('-60 days'))]);
        }

        $today = DateTime::get();
        $old   = gmdate('Y-m-d', strtotime('-40 days'));

        $p0Today = $this->addPage($this->postIds[0], 'post', $today, 3, '/p0/');
        $this->addPage($this->postIds[0], 'post', gmdate('Y-m-d', strtotime('-1 day')), 4, '/p0/?a');
        $p0Old   = $this->addPage($this->postIds[0], 'post', $old, 5, '/p0/?b');
        $p1      = $this->addPage($this->postIds[1], 'post', $today, 10, '/p1/');
        $this->addPage($this->postIds[2], 'post', $today, 1, '/p2/');

        // Same ID as post 1 but another type (a term row): must not be counted for the post.
        $this->addPage($this->postIds[1], 'category', $today, 99, '/category/x/');

        $v1 = $this->addVisitor($today);
        $v2 = $this->addVisitor($old);
        $v3 = $this->addVisitor($today);
        $this->relate($v1, $p0Today);
        $this->relate($v1, $p0Today); // Same visitor twice: counted once.
        $this->relate($v2, $p0Old);
        $this->relate($v3, $p1);

        global $wpdb;
        $wpdb->insert(DB::table('historical'), [
            'category' => 'uri',
            'page_id'  => $this->postIds[2],
            'uri'      => wp_make_link_relative(get_permalink($this->postIds[2])),
            'value'    => 100,
        ]);
    }

    public function tearDown(): void
    {
        global $wp_query;
        $wp_query = new WP_Query();

        remove_all_filters('wp_statistics_mini_chart_metric');
        $this->emptyTables();
        $this->flushHitTransients();
        set_current_screen('front');
        parent::tearDown();
    }

    private function emptyTables()
    {
        global $wpdb;

        foreach (['visitor', 'pages', 'visitor_relationships', 'historical'] as $table) {
            $wpdb->query('DELETE FROM `' . DB::table($table) . '`');
        }
    }

    private function flushHitTransients()
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%wp\\_statistics\\_cache\\_%'");
        wp_cache_flush();
    }

    private function addPage($id, $type, $date, $count, $uri)
    {
        global $wpdb;
        $wpdb->insert(DB::table('pages'), ['uri' => $uri, 'type' => $type, 'date' => $date, 'count' => $count, 'id' => $id]);

        return $wpdb->insert_id;
    }

    private function addVisitor($date)
    {
        global $wpdb;
        static $n = 0;
        $n++;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter' => $date,
            'referred'     => '',
            'agent'        => 'Chrome',
            'platform'     => 'Windows',
            'version'      => '1',
            'ip'           => '203.0.113.' . ($n % 250),
            'user_id'      => 0,
            'hits'         => 1,
        ]);

        return $wpdb->insert_id;
    }

    private function relate($visitorId, $pageId)
    {
        global $wpdb;
        $wpdb->insert(DB::table('visitor_relationships'), ['visitor_id' => $visitorId, 'page_id' => $pageId, 'date' => current_time('mysql')]);
    }

    /** Puts the five posts in the main query, like the Posts screen does. */
    private function fakeListQuery($ids = null)
    {
        global $wp_query;

        $wp_query        = new WP_Query();
        $wp_query->posts = array_map('get_post', $ids === null ? $this->postIds : $ids);
    }

    /** Runs $callback and returns the stats queries (pages / visitor / historical) it sent. */
    private function captureStatsQueries($callback)
    {
        $queries = [];
        $tables  = [DB::table('pages'), DB::table('visitor'), DB::table('historical')];
        $filter  = function ($query) use (&$queries, $tables) {
            foreach ($tables as $table) {
                if (preg_match('/^\s*SELECT\b.*\bFROM\s+`?' . preg_quote($table, '/') . '`?\s/is', $query)) {
                    $queries[] = $query;
                    break;
                }
            }
            return $query;
        };

        add_filter('query', $filter);
        $callback();
        remove_filter('query', $filter);

        return $queries;
    }

    /** Renders the column for every post and returns the shown numbers. */
    private function renderColumn($handler, $ids = null)
    {
        $numbers = [];
        foreach ($ids === null ? $this->postIds : $ids as $id) {
            ob_start();
            $handler->renderHitColumn('wp-statistics-post-hits', $id);
            $html = ob_get_clean();

            $this->assertMatchesRegularExpression('#<a href="[^"]*post_id=' . $id . '[^"]*"[^>]*>[\d,]+</a>#', $html);
            preg_match('#>([\d,]+)</a></div>#', $html, $m);
            $numbers[] = intval(str_replace(',', '', $m[1]));
        }

        return $numbers;
    }

    /** Enables the date-range count display, as the Mini Chart add-on settings would. */
    private function useDateRange($handler, $days = 14)
    {
        update_option('wpstatistics_mini_chart_settings', ['count_display' => 'date_range', 'date_range' => $days]);

        $helperProp = new ReflectionProperty(HitColumnHandler::class, 'miniChartHelper');
        $helperProp->setAccessible(true);
        $helper = $helperProp->getValue($handler);

        $activeProp = new ReflectionProperty(get_class($helper), 'isMiniChartActive');
        $activeProp->setAccessible(true);
        $activeProp->setValue($helper, true);
    }

    /** Old code path: one count per post. */
    private function oldCounts($metric, $dateRange = null)
    {
        $args = ['resource_type' => 'post', 'ignore_date' => true];
        if ($dateRange) {
            $args['date'] = $dateRange;
        }

        $counts = [];
        foreach ($this->postIds as $id) {
            if ($metric === 'visitors') {
                $counts[] = (new VisitorsModel())->countVisitors(array_merge($args, ['resource_id' => $id]));
            } elseif ($dateRange) {
                $counts[] = (new ViewsModel())->countViewsFromPagesOnly(array_merge($args, ['post_id' => $id]));
            } else {
                $uri      = wp_make_link_relative(get_permalink($id));
                $counts[] = (new ViewsModel())->countViewsFromPagesOnly(array_merge($args, ['post_id' => $id, 'uri' => $uri, 'historical' => true]));
            }
        }

        return $counts;
    }

    public function test_total_views_match_old_numbers_in_one_query_per_table()
    {
        $this->fakeListQuery();
        $handler = new HitColumnHandler();
        $numbers = null;

        $queries = $this->captureStatsQueries(function () use ($handler, &$numbers) {
            $numbers = $this->renderColumn($handler);
        });

        // Post 0: 3 + 4 + 5, post 1: 10 (not the 99 category row), post 2: 1 + 100 historical, posts 3/4: 0.
        $this->assertSame([12, 10, 101, 0, 0], $numbers);
        $this->assertSame($this->oldCounts('views'), $numbers);
        $this->assertCount(2, $queries, 'One pages query and one historical query for the whole page.');
    }

    public function test_date_range_views_match_old_numbers()
    {
        $this->fakeListQuery();
        $handler = new HitColumnHandler();
        $this->useDateRange($handler, 14);

        $numbers = $this->renderColumn($handler);

        // The 40-day-old row is outside the 14-day range; historical views still count, as before.
        $this->assertSame([7, 10, 101, 0, 0], $numbers);

        $range = ['from' => \WP_STATISTICS\TimeZone::getTimeAgo(14), 'to' => gmdate('Y-m-d')];
        $this->assertSame($this->oldCounts('views', $range), $numbers);
    }

    public function test_visitors_metric_matches_old_numbers_in_one_query()
    {
        add_filter('wp_statistics_mini_chart_metric', function () {
            return 'visitors';
        });

        $this->fakeListQuery();
        $handler = new HitColumnHandler();
        $numbers = null;

        $queries = $this->captureStatsQueries(function () use ($handler, &$numbers) {
            $numbers = $this->renderColumn($handler);
        });

        $this->assertSame([2, 1, 0, 0, 0], $numbers);
        $this->assertSame($this->oldCounts('visitors'), $numbers);
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('GROUP BY pages.id', $queries[0]);
    }

    public function test_second_page_load_uses_the_cache_and_keeps_zeros()
    {
        $this->fakeListQuery();
        $this->renderColumn(new HitColumnHandler());

        $numbers = null;
        $queries = $this->captureStatsQueries(function () use (&$numbers) {
            $numbers = $this->renderColumn(new HitColumnHandler());
        });

        $this->assertCount(0, $queries, 'A cached page must not query the stats tables.');
        $this->assertSame([12, 10, 101, 0, 0], $numbers);
    }

    public function test_metric_change_does_not_reuse_the_views_cache()
    {
        $this->fakeListQuery();
        $this->renderColumn(new HitColumnHandler());

        add_filter('wp_statistics_mini_chart_metric', function () {
            return 'visitors';
        });

        $this->assertSame([2, 1, 0, 0, 0], $this->renderColumn(new HitColumnHandler()));
    }

    public function test_one_transient_per_page_not_per_post()
    {
        global $wpdb;

        // Warm up unrelated plugin transients with a one-post list first.
        $this->fakeListQuery([$this->postIds[4]]);
        $this->renderColumn(new HitColumnHandler(), [$this->postIds[4]]);

        $this->fakeListQuery();
        $before = intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wp\\_statistics\\_cache\\_%'"));

        $this->renderColumn(new HitColumnHandler());

        $after = intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wp\\_statistics\\_cache\\_%'"));

        if (wp_using_ext_object_cache()) {
            $this->assertSame($before, $after, 'With an object cache, nothing is written to wp_options.');
        } else {
            $this->assertSame($before + 1, $after, 'Five posts are cached in one transient.');
        }
    }

    public function test_big_page_is_split_into_groups_of_500()
    {
        // 1,200 IDs (the five real posts plus deleted or never-existing ones): 3 pages queries.
        $ids = $this->postIds;
        for ($i = 1; count($ids) < 1200; $i++) {
            $ids[] = 900000 + $i;
        }

        $model   = new ViewsModel();
        $totals  = null;
        $queries = $this->captureStatsQueries(function () use ($model, $ids, &$totals) {
            $totals = $model->countViewsFromPagesOnlyByPosts(['post_ids' => $ids, 'resource_type' => 'post', 'ignore_date' => true]);
        });

        $pagesQueries = array_filter($queries, function ($q) {
            return stripos($q, DB::table('pages') . ' ') !== false;
        });

        $this->assertCount(3, $pagesQueries);
        $this->assertCount(1200, $totals);
        $this->assertSame(12, $totals[$this->postIds[0]]);
        $this->assertSame(0, $totals[900001], 'A deleted post shows 0.');
    }

    public function test_batch_methods_skip_queries_for_empty_ids()
    {
        $queries = $this->captureStatsQueries(function () {
            $this->assertSame([], (new ViewsModel())->countViewsFromPagesOnlyByPosts(['post_ids' => [0, '', null], 'ignore_date' => true]));
            $this->assertSame([], (new VisitorsModel())->countVisitorsByResources(['resource_ids' => []]));
            $this->assertSame([], (new HistoricalModel())->getViewsByPosts([-1, 0]));
        });

        $this->assertCount(0, $queries);
    }

    public function test_post_outside_the_list_is_loaded_on_its_own()
    {
        // No list query (e.g. a third-party screen calling the column): still the right number.
        $handler = new HitColumnHandler();

        ob_start();
        $handler->renderHitColumn('wp-statistics-post-hits', $this->postIds[1]);
        $html = ob_get_clean();

        $this->assertStringContainsString('>10</a>', $html);
    }

    public function test_sorting_by_the_column_is_unchanged()
    {
        $handler = new HitColumnHandler();
        $query   = new WP_Query();
        $query->query_vars = ['orderby' => 'hits', 'order' => 'asc'];

        $clauses = $handler->handlePostOrderByHits(['fields' => 'wp_posts.*', 'orderby' => ''], $query);

        $this->assertStringContainsString('post_hits_sortable', $clauses['fields']);
        $this->assertSame(' COALESCE(`post_hits_sortable`, 0) ASC', $clauses['orderby']);
    }
}
