<?php

use WP_Statistics\Models\GoalReachModel;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * "Goals after this page" card: GoalReachModel::getGoalsReachedAfterPost().
 */
class Test_GoalReach extends WP_UnitTestCase
{
    private static $tables = ['pages', 'visitor_relationships', 'events'];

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

    private function addView($visitorId, $pageId, $date)
    {
        global $wpdb;
        $wpdb->insert(DB::table('visitor_relationships'), ['visitor_id' => $visitorId, 'page_id' => $pageId, 'date' => $date]);
    }

    private function addEvent($visitorId, $name, $date)
    {
        global $wpdb;
        $wpdb->insert(DB::table('events'), ['visitor_id' => $visitorId, 'event_name' => $name, 'event_data' => '{}', 'date' => $date]);
    }

    private function reach($args = [])
    {
        return (new GoalReachModel())->getGoalsReachedAfterPost(array_merge([
            'resource_id'   => 100,
            'resource_type' => ['post', 'page'],
            'date'          => $this->range,
            'pages'         => ['thanks' => 300],
            'events'        => ['signup' => 'newsletter'],
        ], $args));
    }

    public function test_counts_goals_reached_after_the_post_in_the_same_visit()
    {
        $post   = $this->addPage(100, '/post/');
        $thanks = $this->addPage(300, '/thanks/', 'page');
        $other  = $this->addPage(200, '/other/');

        // 1: post -> thank-you page
        $this->addView(1, $post, '2026-05-10 10:00:00');
        $this->addView(1, $thanks, '2026-05-10 10:05:00');
        // 2: thank-you page before the post only: not reached after
        $this->addView(2, $thanks, '2026-05-10 11:00:00');
        $this->addView(2, $post, '2026-05-10 11:05:00');
        // 3: post, then the newsletter event and the thank-you page twice: counted once per goal
        $this->addView(3, $post, '2026-05-10 12:00:00');
        $this->addEvent(3, 'newsletter', '2026-05-10 12:01:00');
        $this->addView(3, $thanks, '2026-05-10 12:02:00');
        $this->addView(3, $thanks, '2026-05-10 12:03:00');
        // 4: post, then another page only
        $this->addView(4, $post, '2026-05-10 13:00:00');
        $this->addView(4, $other, '2026-05-10 13:01:00');
        // 5: reached the goal but never viewed the post
        $this->addView(5, $thanks, '2026-05-10 14:00:00');
        $this->addEvent(5, 'newsletter', '2026-05-10 14:01:00');
        // 6: outside the date range
        $this->addView(6, $post, '2026-06-02 10:00:00');
        $this->addView(6, $thanks, '2026-06-02 10:01:00');
        // 7: an event that is not a goal
        $this->addView(7, $post, '2026-05-10 15:00:00');
        $this->addEvent(7, 'click', '2026-05-10 15:01:00');

        $result = $this->reach();

        $this->assertSame(5, $result['readers']);
        $this->assertSame(2, $result['reached']);
        $this->assertSame(['thanks' => 2, 'signup' => 1], $result['goals']);
    }

    public function test_the_post_is_not_a_goal_of_itself()
    {
        $post = $this->addPage(100, '/post/');
        $this->addView(1, $post, '2026-05-10 10:00:00');
        $this->addView(1, $post, '2026-05-10 10:05:00');

        $result = $this->reach(['pages' => ['self' => 100], 'events' => []]);

        $this->assertSame(1, $result['readers']);
        $this->assertSame(0, $result['reached']);
        $this->assertSame(['self' => 0], $result['goals']);
    }

    public function test_no_readers_or_no_post_returns_zeros()
    {
        $this->addPage(100, '/post/');

        $this->assertSame(['readers' => 0, 'reached' => 0, 'goals' => ['thanks' => 0, 'signup' => 0]], $this->reach());
        $this->assertSame(0, $this->reach(['resource_id' => 0])['readers']);
    }
}
