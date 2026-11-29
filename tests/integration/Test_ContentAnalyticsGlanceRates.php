<?php

use WP_Statistics\Components\DateTime;
use WP_Statistics\Service\Admin\ContentAnalytics\ContentAnalyticsDataProvider;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * Bounce Rate and Exit Rate on the single content report: no visits means no rate ("-", no badge).
 */
class Test_ContentAnalyticsGlanceRates extends WP_UnitTestCase
{
    private static $tables = ['visitor', 'pages', 'visitor_relationships', 'historical'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        foreach (self::$tables as $table) {
            TableHandler::createTable($table, Manager::getSchemaForTable($table));
        }
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->emptyTables();
    }

    public function tearDown(): void
    {
        $this->emptyTables();
        parent::tearDown();
    }

    private function emptyTables()
    {
        global $wpdb;

        foreach (self::$tables as $table) {
            $wpdb->query('DELETE FROM `' . DB::table($table) . '`');
        }
    }

    private function addVisit($postId, $date)
    {
        global $wpdb;

        static $n = 0;
        $n++;

        $wpdb->insert(DB::table('pages'), ['id' => $postId, 'uri' => '/p-' . $postId . '/', 'type' => 'post', 'count' => 1, 'date' => $date]);
        $pageId = $wpdb->insert_id;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter'   => $date,
            'referred'       => '',
            'agent'          => 'Chrome',
            'platform'       => 'Windows',
            'version'        => (string)$n,
            'ip'             => '198.51.100.' . $n,
            'user_id'        => 0,
            'hits'           => 1,
            'first_page'     => $pageId,
            'last_page'      => $pageId,
            'source_channel' => 'direct',
        ]);

        $wpdb->insert(DB::table('visitor_relationships'), ['visitor_id' => $wpdb->insert_id, 'page_id' => $pageId, 'date' => $date . ' 10:00:00']);
    }

    private function glance($postId, $from, $to)
    {
        return (new ContentAnalyticsDataProvider(['post_id' => $postId, 'date' => ['from' => $from, 'to' => $to]]))->getSinglePostData()['glance'];
    }

    public function test_no_visits_show_no_rate_and_no_badge()
    {
        $postId = self::factory()->post->create();

        // A visit in the previous period only: the rates used to show "0%" and "down 100 pts"
        $this->addVisit($postId, DateTime::get('-10 days'));

        $glance = $this->glance($postId, DateTime::get('-6 days'), DateTime::get());

        $this->assertSame('', $glance['bounce_rate']['value']);
        $this->assertNull($glance['bounce_rate']['change']);
        $this->assertSame('', $glance['exit_rate']['value']);
        $this->assertNull($glance['exit_rate']['change']);
    }

    public function test_visits_show_the_rate_and_no_badge_without_a_previous_period()
    {
        $postId = self::factory()->post->create();
        $this->addVisit($postId, DateTime::get());

        $glance = $this->glance($postId, DateTime::get('-6 days'), DateTime::get());

        $this->assertSame('100%', $glance['bounce_rate']['value']);
        $this->assertSame('100%', $glance['exit_rate']['value']);
        $this->assertNull($glance['exit_rate']['change']);
    }
}
