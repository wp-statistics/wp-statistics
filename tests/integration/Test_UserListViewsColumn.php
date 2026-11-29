<?php

use WP_Statistics\Components\DateTime;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\Admin_User;
use WP_STATISTICS\DB;

/**
 * The Views column on the Users screen loads every listed user's total in one query (#1275).
 */
class Test_UserListViewsColumn extends WP_UnitTestCase
{
    private $userIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        TableHandler::createTable('visitor', Manager::getSchemaForTable('visitor'));

        if (!class_exists(Admin_User::class)) {
            require_once WP_STATISTICS_DIR . 'includes/admin/class-wp-statistics-admin-user.php';
        }
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->emptyTable();

        // Five users: user 0 has 3 + 4 views, user 1 has 10, user 2 has 1, users 3 and 4 have none.
        for ($i = 0; $i < 5; $i++) {
            $this->userIds[$i] = self::factory()->user->create();
            $this->forgetViews($this->userIds[$i]);
        }

        $this->addVisitor($this->userIds[0], 3);
        $this->addVisitor($this->userIds[0], 4);
        $this->addVisitor($this->userIds[1], 10);
        $this->addVisitor($this->userIds[2], 1);
        $this->addVisitor(0, 50); // Anonymous visitor, must not leak into any user.
    }

    public function tearDown(): void
    {
        global $wp_list_table;
        $wp_list_table = null;

        $this->emptyTable();
        parent::tearDown();
    }

    /** Same key the column uses: TransientCacheTrait, input "user_views_" + md5 of the sorted group IDs. */
    private function groupKey($userIds)
    {
        sort($userIds);
        return 'wp_statistics_cache_' . substr(md5('user_views_' . md5(implode(',', $userIds))), 0, 10);
    }

    private function forgetViews($userId)
    {
        delete_transient($this->groupKey([$userId]));
        delete_transient($this->groupKey($this->userIds));
    }

    private function emptyTable()
    {
        global $wpdb;
        $wpdb->query('DELETE FROM `' . DB::table('visitor') . '`');
    }

    private function addVisitor($userId, $hits)
    {
        global $wpdb;

        static $n = 0;
        $n++;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter' => DateTime::get(),
            'referred'     => '',
            'agent'        => 'Chrome',
            'platform'     => 'Windows',
            'version'      => '1',
            'ip'           => '198.51.100.' . ($n % 250),
            'user_id'      => $userId,
            'hits'         => $hits,
        ]);
    }

    /**
     * Runs $callback and returns the visitor SUM(hits) queries it sent.
     */
    private function captureHitQueries($callback)
    {
        $queries = [];
        $filter  = function ($query) use (&$queries) {
            if (stripos($query, 'SUM(visitor.hits)') !== false) {
                $queries[] = $query;
            }
            return $query;
        };

        add_filter('query', $filter);
        $callback();
        remove_filter('query', $filter);

        return $queries;
    }

    private function fakeListTable()
    {
        global $wp_list_table;

        $items = [];
        foreach ($this->userIds as $id) {
            $items[$id] = get_userdata($id);
        }

        $wp_list_table        = new stdClass();
        $wp_list_table->items = $items;
    }

    public function test_model_returns_totals_for_all_users_in_one_query()
    {
        $model  = new VisitorsModel();
        $totals = null;

        $queries = $this->captureHitQueries(function () use ($model, &$totals) {
            $totals = $model->getVisitorHitsByUsers($this->userIds);
        });

        $this->assertCount(1, $queries);
        $this->assertStringContainsString('GROUP BY', $queries[0]);
        $this->assertSame([
            $this->userIds[0] => 7,
            $this->userIds[1] => 10,
            $this->userIds[2] => 1,
            $this->userIds[3] => 0,
            $this->userIds[4] => 0,
        ], $totals);
    }

    public function test_model_skips_query_for_empty_ids()
    {
        $model   = new VisitorsModel();
        $queries = $this->captureHitQueries(function () use ($model) {
            $this->assertSame([], $model->getVisitorHitsByUsers([0, '', null]));
        });

        $this->assertCount(0, $queries);
    }

    public function test_column_runs_one_query_for_every_user_on_the_page()
    {
        $this->fakeListTable();

        $adminUser = new Admin_User();
        $output    = [];

        $queries = $this->captureHitQueries(function () use ($adminUser, &$output) {
            foreach ($this->userIds as $id) {
                $output[$id] = $adminUser->modify_user_table_row('', 'visits', $id);
            }
        });

        $this->assertCount(1, $queries, 'Views column must load all listed users in one query.');

        $expected = [7, 10, 1, 0, 0];
        foreach ($this->userIds as $i => $id) {
            $this->assertStringContainsString('>' . number_format_i18n($expected[$i]) . '</a>', $output[$id]);
            $this->assertStringContainsString('user_id=' . $id, $output[$id]);
        }
    }

    public function test_second_render_uses_one_cached_group()
    {
        $this->fakeListTable();

        // First page load fills one transient for the whole page.
        $first = new Admin_User();
        foreach ($this->userIds as $id) {
            $first->modify_user_table_row('', 'visits', $id);
        }

        $cached = get_transient($this->groupKey($this->userIds));
        $this->assertIsArray($cached);
        $this->assertSame(7, $cached[$this->userIds[0]]);
        $this->assertSame(0, $cached[$this->userIds[4]], 'A user without views is cached as 0.');

        // Second page load (new request object): the page is cached, so no query.
        $second  = new Admin_User();
        $queries = $this->captureHitQueries(function () use ($second) {
            foreach ($this->userIds as $id) {
                $second->modify_user_table_row('', 'visits', $id);
            }
        });
        $this->assertCount(0, $queries, 'A cached page must not query the visitor table.');
        $this->assertSame(10, $second->getUserViews($this->userIds[1]));

        // The cache expires: the whole page is loaded again in one query.
        delete_transient($this->groupKey($this->userIds));

        $third   = new Admin_User();
        $views   = [];
        $queries = $this->captureHitQueries(function () use ($third, &$views) {
            foreach ($this->userIds as $id) {
                $views[] = $third->getUserViews($id);
            }
        });
        $this->assertCount(1, $queries);
        $this->assertSame([7, 10, 1, 0, 0], $views);
    }

    public function test_one_transient_per_page_not_per_user()
    {
        global $wpdb;

        // Warm up unrelated plugin transients with a single user first.
        (new Admin_User())->modify_user_table_row('', 'visits', $this->userIds[0]);

        $this->fakeListTable();
        $count  = function () use ($wpdb) {
            return intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wp\\_statistics\\_cache\\_%'"));
        };
        $before = $count();

        $adminUser = new Admin_User();
        foreach ($this->userIds as $id) {
            $adminUser->modify_user_table_row('', 'visits', $id);
        }

        $this->assertSame(wp_using_ext_object_cache() ? $before : $before + 1, $count());
    }

    public function test_big_page_is_split_into_groups_of_500()
    {
        // 1,200 IDs (five real users plus deleted ones): three queries.
        $ids = $this->userIds;
        for ($i = 1; count($ids) < 1200; $i++) {
            $ids[] = 900000 + $i;
        }

        $model   = new VisitorsModel();
        $totals  = null;
        $queries = $this->captureHitQueries(function () use ($model, $ids, &$totals) {
            $totals = $model->getVisitorHitsByUsers($ids);
        });

        $this->assertCount(3, $queries);
        $this->assertCount(1200, $totals);
        $this->assertSame(10, $totals[$this->userIds[1]]);
        $this->assertSame(0, $totals[900001], 'A deleted user shows 0.');
    }

    public function test_column_without_list_table_still_shows_correct_number()
    {
        $adminUser = new Admin_User();

        $this->assertSame(7, $adminUser->getUserViews($this->userIds[0]));
        $this->assertSame(0, $adminUser->getUserViews($this->userIds[3]));
    }

    public function test_other_columns_are_left_alone()
    {
        $adminUser = new Admin_User();

        $queries = $this->captureHitQueries(function () use ($adminUser) {
            $this->assertSame('keep', $adminUser->modify_user_table_row('keep', 'email', $this->userIds[0]));
        });

        $this->assertCount(0, $queries);
    }
}
