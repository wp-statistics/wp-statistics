<?php

use WP_Statistics\Components\DateRange;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_Statistics\Service\Debugger\Provider\VisitorProvider;
use WP_STATISTICS\DB;

/**
 * Tracker Debugger "Recent Tracking Activity" lists the newest visitors,
 * whatever date range is saved for the Visitors report.
 */
class Test_DebuggerLatestVisitors extends WP_UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        TableHandler::createTable('visitor', Manager::getSchemaForTable('visitor'));
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->emptyTable();
        add_filter('wp_statistics_query_allow_caching', '__return_false');
    }

    public function tearDown(): void
    {
        $this->emptyTable();
        parent::tearDown();
    }

    private function emptyTable()
    {
        global $wpdb;
        $wpdb->query('DELETE FROM `' . DB::table('visitor') . '`');
    }

    private function addVisitor($day, $n)
    {
        global $wpdb;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter' => $day,
            'last_view'    => $day . ' 12:00:00',
            'referred'     => '',
            'agent'        => 'Chrome',
            'platform'     => 'Mac',
            'version'      => '1',
            'ip'           => '10.2.0.' . $n,
            'location'     => 'NL',
            'hits'         => 1,
            'honeypot'     => 0,
        ]);

        return (int)$wpdb->insert_id;
    }

    public function test_newest_visitors_are_listed_when_the_saved_date_range_is_in_the_past()
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        // A past range is saved, like the one left in the Visitors report.
        DateRange::store(['from' => '2025-12-12', 'to' => '2026-12-11']);

        $old    = $this->addVisitor('2026-12-01', 1);
        $recent = $this->addVisitor(gmdate('Y-m-d'), 2);

        $ids = array_map(function ($visitor) {
            return (int)$visitor->getId();
        }, (new VisitorProvider())->getLatestVisitors());

        $this->assertSame([$recent, $old], $ids);
    }
}
