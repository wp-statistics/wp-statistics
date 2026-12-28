<?php

use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\AdminBar;
use WP_STATISTICS\DB;
use WP_STATISTICS\TimeZone;

/**
 * The toolbar only needs visitor counts, not every visitor row.
 */
class Test_AdminBarVisitorCounts extends WP_UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        foreach (['visitor', 'historical'] as $table) {
            TableHandler::createTable($table, Manager::getSchemaForTable($table));
        }
    }

    public function test_daily_visitor_counts_use_aggregate_queries()
    {
        global $wpdb;

        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $table = DB::table('visitor');

        $wpdb->query('DELETE FROM `' . $table . '`');
        $today     = TimeZone::getCurrentDate('Y-m-d');
        $yesterday = TimeZone::getTimeAgo(1, 'Y-m-d');
        $older     = TimeZone::getTimeAgo(2, 'Y-m-d');

        foreach ([$today, $today, $yesterday, $older] as $i => $date) {
            $this->assertSame(1, $wpdb->insert($table, [
                'last_counter' => $date,
                'referred'     => '',
                'agent'        => 'Chrome',
                'ip'           => '203.0.113.' . ($i + 1),
                'user_id'      => 0,
                'hits'         => 1,
            ]));
        }

        // The toolbar and its filter must both retain the same counts.
        $queries = [];
        $data    = [];
        $captureQuery = function ($sql) use (&$queries, $table) {
            if (preg_match('/^SELECT (?:\*|count\(last_counter\)) FROM `' . preg_quote($table, '/') . '` WHERE `last_counter` = /i', $sql)) {
                $queries[] = $sql;
            }

            return $sql;
        };
        $captureData = function ($nodes, $values) use (&$data) {
            $data = $values;
            return $nodes;
        };

        add_filter('wp_statistics_show_admin_bar', '__return_true');
        add_filter('wp_statistics_query_allow_caching', '__return_false');
        add_filter('query', $captureQuery);
        add_filter('wp_statistics_admin_bar', $captureData, 10, 2);

        $adminBar = new AdminBar();
        $bar      = new WP_Admin_Bar();

        try {
            $adminBar->admin_bar($bar);
        } finally {
            remove_action('admin_bar_menu', [$adminBar, 'admin_bar'], 69);
            remove_filter('wp_statistics_show_admin_bar', '__return_true');
            remove_filter('wp_statistics_query_allow_caching', '__return_false');
            remove_filter('query', $captureQuery);
            remove_filter('wp_statistics_admin_bar', $captureData, 10);
        }

        $this->assertSame('2', $data['today_visitors']);
        $this->assertSame('1', $data['yesterday_visitors']);

        $node = $bar->get_node('wp-statistics-menu-visitors-today');
        $this->assertStringContainsString('wp-statistics-menu-visitors-today__count">2</div>', $node->title);
        $this->assertStringContainsString(sprintf(__('was %s last day', 'wp-statistics'), '1'), $node->title);

        $this->assertSame([
            "SELECT count(last_counter) FROM `$table` WHERE `last_counter` = '$today'",
            "SELECT count(last_counter) FROM `$table` WHERE `last_counter` = '$yesterday'",
        ], $queries);
    }
}
