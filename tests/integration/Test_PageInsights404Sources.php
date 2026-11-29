<?php

use WP_Statistics\Components\DateTime;
use WP_Statistics\Models\PostsModel;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * Page Insights: 404 rows grouped without query strings, where 404 visitors came from
 * (PostsModel::get404Data(), get404Sources()) and exits per page (VisitorsModel::getPagesEngagement()).
 */
class Test_PageInsights404Sources extends WP_UnitTestCase
{
    private static $tables = ['visitor', 'pages', 'visitor_relationships'];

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

    private function range()
    {
        return ['from' => DateTime::get('-7 days'), 'to' => DateTime::get()];
    }

    private function addPage($id, $uri, $type, $count = 1)
    {
        global $wpdb;

        $wpdb->insert(DB::table('pages'), [
            'id'    => $id,
            'uri'   => $uri,
            'type'  => $type,
            'count' => $count,
            'date'  => DateTime::get(),
        ]);

        return $wpdb->insert_id;
    }

    /**
     * A visitor who saw the given page rows in this order.
     */
    private function addVisitor(array $pageIds, $referred = '')
    {
        global $wpdb;

        static $n = 0;
        $n++;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter'   => DateTime::get(),
            'referred'       => $referred,
            'agent'          => 'Chrome',
            'platform'       => 'Windows',
            'version'        => (string)$n,
            'ip'             => '198.51.100.' . $n,
            'user_id'        => 0,
            'hits'           => count($pageIds),
            'first_page'     => $pageIds[0],
            'last_page'      => end($pageIds),
            'source_channel' => $referred ? 'referral' : 'direct',
        ]);
        $visitorId = $wpdb->insert_id;

        foreach ($pageIds as $i => $pageId) {
            $wpdb->insert(DB::table('visitor_relationships'), [
                'visitor_id' => $visitorId,
                'page_id'    => $pageId,
                'date'       => DateTime::get() . ' 10:0' . $i . ':00',
            ]);
        }

        return $visitorId;
    }

    public function test_404_rows_with_query_strings_join_their_plain_url()
    {
        $this->addPage(0, '/old-pricing/', '404', 14);
        $this->addPage(0, '/old-pricing/?utm_source=newsletter&utm_campaign=autumn', '404', 1);
        $this->addPage(0, '/gone/', '404', 3);

        $model = new PostsModel();
        $rows  = $model->get404Data(['date' => $this->range()]);

        $this->assertCount(2, $rows);
        $this->assertSame('/old-pricing/', $rows[0]->uri);
        $this->assertEquals(15, $rows[0]->views);
        $this->assertSame('/gone/', $rows[1]->uri);
        $this->assertEquals(2, $model->count404Data(['date' => $this->range()]));
    }

    public function test_404_sources_prefer_the_page_before_then_campaign_then_site()
    {
        $postId  = self::factory()->post->create(['post_title' => 'Pricing']);
        $pricing = $this->addPage($postId, '/pricing/', 'post');
        $plain   = $this->addPage(0, '/old-pricing/', '404', 3);
        $tagged  = $this->addPage(0, '/old-pricing/?utm_campaign=autumn', '404', 1);
        $gone    = $this->addPage(0, '/gone/', '404', 2);

        $this->addVisitor([$pricing, $plain], 'google.com');   // broken link on Pricing
        $this->addVisitor([$pricing, $plain]);                 // broken link on Pricing
        $this->addVisitor([$plain], 'https://www.example.org/post'); // outside site
        $this->addVisitor([$tagged], 'mail.example.com');      // campaign wins over the referrer
        $this->addVisitor([$gone]);                            // typed in

        $sources = (new PostsModel())->get404Sources(['/old-pricing/', '/gone/'], ['date' => $this->range()]);

        $old = $sources['/old-pricing/'];
        $this->assertSame(4, $old['total']);
        $this->assertSame('internal', $old['top']['kind']);
        $this->assertSame('Pricing', $old['top']['label']);
        $this->assertSame(2, $old['top']['count']);
        $this->assertStringContainsString('post_id=' . $postId, $old['top']['link']);

        $kinds = wp_list_pluck($old['sources'], 'label', 'kind');
        $this->assertSame('autumn', $kinds['campaign']);
        $this->assertSame('example.org', $kinds['site']);

        $this->assertSame('direct', $sources['/gone/']['top']['kind']);
        $this->assertSame(1, $sources['/gone/']['total']);
    }

    public function test_404_sources_is_empty_without_urls()
    {
        $this->assertSame([], (new PostsModel())->get404Sources([], ['date' => $this->range()]));
    }

    public function test_exits_count_visitors_who_left_from_the_page()
    {
        $a = $this->addPage(20, '/a/', 'post', 3);
        $b = $this->addPage(21, '/b/', 'post', 2);

        $this->addVisitor([$a]);       // enters and leaves on /a/
        $this->addVisitor([$a, $b]);   // leaves on /b/
        $this->addVisitor([$b, $a]);   // leaves on /a/

        $result = (new VisitorsModel())->getPagesEngagement([
            'date'      => $this->range(),
            'resources' => [['id' => 20], ['id' => 21]],
            'fields'    => ['bounce_rate', 'exits'],
        ]);

        $this->assertSame(2, $result[VisitorsModel::pageEngagementKey(20)]['exits']);
        $this->assertSame(2, $result[VisitorsModel::pageEngagementKey(20)]['entrances']);
        $this->assertSame(1, $result[VisitorsModel::pageEngagementKey(21)]['exits']);
    }
}
