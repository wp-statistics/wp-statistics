<?php

use WP_Statistics\Models\ViewsModel;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * Search Terms tab, "Opened next" and "Left after": ViewsModel::getSearchTermsJourney().
 */
class Test_SearchTermsJourney extends WP_UnitTestCase
{
    private static $tables = ['pages', 'visitor_relationships'];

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

    private function journey($uris)
    {
        return (new ViewsModel())->getSearchTermsJourney(['uris' => $uris, 'date' => $this->range]);
    }

    public function test_opened_next_and_left_after_per_term()
    {
        $install    = $this->addPage(0, '?s=install', 'search');
        $installCap = $this->addPage(0, '?s=Install', 'search', '2026-05-11'); // same term, other case, other day
        $pricing    = $this->addPage(0, '?s=pricing', 'search');
        $guide      = $this->addPage(200, '/install-guide/', 'page');
        $faq        = $this->addPage(300, '/faq/', 'page');
        $outside    = $this->addPage(0, '?s=install', 'search', '2026-06-02');

        // 1: install -> guide
        $this->addView(1, $install, '2026-05-10 10:00:00');
        $this->addView(1, $guide, '2026-05-10 10:01:00');
        // 2: Install -> reload -> guide (reload is skipped)
        $this->addView(2, $installCap, '2026-05-11 10:00:00');
        $this->addView(2, $installCap, '2026-05-11 10:00:20');
        $this->addView(2, $guide, '2026-05-11 10:01:00');
        // 3: install -> faq
        $this->addView(3, $install, '2026-05-10 11:00:00');
        $this->addView(3, $faq, '2026-05-10 11:01:00');
        // 4: install, then nothing: left
        $this->addView(4, $install, '2026-05-10 12:00:00');
        // 5: install -> pricing search (searched again), pricing then left
        $this->addView(5, $install, '2026-05-10 13:00:00');
        $this->addView(5, $pricing, '2026-05-10 13:01:00');
        // 6: outside the range
        $this->addView(6, $outside, '2026-06-02 10:00:00');

        $result = $this->journey(['?s=install', '?s=pricing']);

        $this->assertSame(['?s=install', '?s=pricing'], array_keys($result));

        // A reload counts as its own search view (visitor 2 has two), and both lead to the guide
        $this->assertSame(6, $result['?s=install']['views']);
        $this->assertSame(1, $result['?s=install']['left']);
        $this->assertSame($guide, $result['?s=install']['next']->page_id);
        $this->assertSame(2, $result['?s=install']['next']->visitors);

        $this->assertSame(1, $result['?s=pricing']['views']);
        $this->assertSame(1, $result['?s=pricing']['left']);
        $this->assertSame(100.0, $result['?s=pricing']['left_rate']);
        $this->assertNull($result['?s=pricing']['next']);
    }

    public function test_empty_input_or_no_views()
    {
        $this->addPage(0, '?s=install', 'search');

        $this->assertSame([], $this->journey([]));
        $this->assertSame([], $this->journey(['?s=install']));
    }
}
