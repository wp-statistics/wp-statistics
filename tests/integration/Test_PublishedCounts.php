<?php

use WP_Statistics\Components\DateTime;
use WP_Statistics\Models\AuthorsModel;
use WP_Statistics\Service\Admin\PageInsights\PageInsightsDataProvider;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * "Published" means the same everywhere: posts published in the chosen dates, with or without views.
 * Author page lists are empty when no author page was viewed.
 */
class Test_PublishedCounts extends WP_UnitTestCase
{
    private static $tables = ['pages'];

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

    /**
     * A minute ago, in the site time zone. A fixed time like 09:00 is in the future when the tests
     * run earlier in the day, and WordPress then saves the post as scheduled, not published.
     */
    private function justNow()
    {
        return wp_date('Y-m-d H:i:s', time() - MINUTE_IN_SECONDS);
    }

    private function addViews($id, $count, $type = 'post', $date = null)
    {
        global $wpdb;

        $wpdb->insert(DB::table('pages'), [
            'uri'   => '/?' . $type . '=' . $id,
            'type'  => $type,
            'date'  => $date ?: DateTime::get(),
            'count' => $count,
            'id'    => $id,
        ]);
    }

    private function post($author, $date, $args = [])
    {
        return self::factory()->post->create(array_merge([
            'post_author' => $author,
            'post_date'   => $date,
            'post_status' => 'publish',
        ], $args));
    }

    public function test_views_per_published_chart_counts_posts_without_views()
    {
        $anna  = self::factory()->user->create(['role' => 'author', 'display_name' => 'Anna']);
        $today = $this->justNow();

        $viewed = $this->post($anna, $today);
        $this->post($anna, $today); // no views
        $this->post($anna, $today); // no views
        $this->addViews($viewed, 12);

        $rows = (new AuthorsModel())->getAuthorsByViewsPerPost(['date' => $this->range(), 'post_type' => ['post']]);

        $this->assertCount(1, $rows);
        $this->assertSame(3, intval($rows[0]->total_posts));
        $this->assertSame(12, intval($rows[0]->total_views));
    }

    public function test_category_published_follows_the_dates_and_keeps_viewed_categories()
    {
        $anna = self::factory()->user->create(['role' => 'author']);
        $news = self::factory()->category->create(['name' => 'News']);
        $old  = self::factory()->category->create(['name' => 'Old']);

        $this->post($anna, $this->justNow(), ['post_category' => [$news]]);
        $this->post($anna, '2020-01-15 10:00:00', ['post_category' => [$news]]);
        $this->post($anna, '2020-01-15 10:00:00', ['post_category' => [$old]]);
        $this->addViews($old, 4, 'category');

        $data  = (new PageInsightsDataProvider(['date' => $this->range(), 'per_page' => 50, 'page' => 1]))->getCategoryData();
        $terms = [];
        foreach ($data['categories']['category'] as $row) {
            $terms[$row['term_name']] = [intval($row['views']), intval($row['posts_count'])];
        }

        $this->assertSame([0, 1], $terms['News'], 'only the post published in the dates');
        $this->assertSame([4, 0], $terms['Old'], 'viewed, nothing new published: still listed');
    }

    public function test_author_lists_are_empty_without_author_page_views()
    {
        $anna = self::factory()->user->create(['role' => 'author']);
        $this->post($anna, $this->justNow());

        $provider = new PageInsightsDataProvider(['date' => $this->range()]);
        $this->assertSame([], $provider->getAuthorsData()['authors']);
        $this->assertSame(0, $provider->getAuthorsData()['total']);

        $this->addViews($anna, 3, 'author');

        $authors = (new PageInsightsDataProvider(['date' => $this->range()]))->getAuthorsData()['authors'];
        $this->assertNotEmpty($authors);
        $this->assertSame(3, intval($authors[0]->page_views));
    }
}
