<?php

use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * "Channels" card on the single content report: VisitorsModel::countEntryPageVisitorsByChannel().
 */
class Test_EntryChannels extends WP_UnitTestCase
{
    private static $tables = ['pages', 'visitor'];

    private $range = ['from' => '2026-05-01', 'to' => '2026-05-31'];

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

    private function addPage($id, $uri, $type = 'post', $date = '2026-05-10')
    {
        global $wpdb;
        $wpdb->insert(DB::table('pages'), ['id' => $id, 'uri' => $uri, 'type' => $type, 'count' => 1, 'date' => $date]);

        return $wpdb->insert_id;
    }

    private function addVisitor($firstPage, $channel, $day = '2026-05-10')
    {
        global $wpdb;
        static $n = 0;
        $n++;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter'   => $day,
            'referred'       => '',
            'agent'          => 'Chrome',
            'platform'       => 'Windows',
            'version'        => '1',
            'ip'             => '10.0.0.' . $n,
            'user_id'        => 0,
            'source_channel' => $channel,
            'first_page'     => $firstPage,
        ]);
    }

    public function test_counts_entrances_per_channel()
    {
        $post  = $this->addPage(100, '/post/');
        $other = $this->addPage(200, '/other/');

        $this->addVisitor($post, 'search');
        $this->addVisitor($post, 'search');
        $this->addVisitor($post, 'social');
        $this->addVisitor($post, null);
        $this->addVisitor($post, 'search', '2026-06-02'); // outside the range
        $this->addVisitor($other, 'email');                // started elsewhere

        $args = ['resource_id' => 100, 'resource_type' => ['post'], 'date' => $this->range];
        $model = new VisitorsModel();

        $this->assertSame(['search' => 2, 'social' => 1, 'unassigned' => 1], $model->countEntryPageVisitorsByChannel($args));
        $this->assertEquals(4, $model->countEntryPageVisitors($args));
    }

    public function test_no_entrances_returns_empty_list()
    {
        $this->addPage(100, '/post/');

        $this->assertSame([], (new VisitorsModel())->countEntryPageVisitorsByChannel(['resource_id' => 100, 'resource_type' => ['post'], 'date' => $this->range]));
    }
}
