<?php

use WP_Statistics\Models\ChannelComparisonModel;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * "Channels compared" on Referrals > Overview: ChannelComparisonModel.
 */
class Test_ChannelComparison extends WP_UnitTestCase
{
    private $range = ['from' => '2026-05-01', 'to' => '2026-05-31'];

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

    private function addVisitor($channel, $source, $hits, $day = '2026-05-10')
    {
        global $wpdb;
        static $n = 0;
        $n++;

        $wpdb->insert(DB::table('visitor'), [
            'last_counter'   => $day,
            'referred'       => $channel === 'direct' ? '' : 'https://example' . $n . '.com',
            'agent'          => 'Chrome',
            'platform'       => 'Mac',
            'version'        => '1',
            'ip'             => '10.1.0.' . $n,
            'location'       => 'US',
            'hits'           => $hits,
            'honeypot'       => 0,
            'source_channel' => $channel,
            'source_name'    => $source,
        ]);
    }

    private function byChannel($rows)
    {
        $result = [];
        foreach ($rows as $row) {
            $result[$row['channel']] = $row;
        }

        return $result;
    }

    public function test_totals_change_and_top_source_per_channel()
    {
        // This range: search 3 (Google 2, Bing 1), direct 2, AI 1, one row without a channel
        $this->addVisitor('search', 'Google', 1);
        $this->addVisitor('search', 'Google', 3);
        $this->addVisitor('search', 'Bing', 2);
        $this->addVisitor('direct', 'Direct', 1);
        $this->addVisitor('direct', 'Direct', 1);
        $this->addVisitor('ai_assistants', 'ChatGPT', 4);
        $this->addVisitor(null, null, 1);

        // Previous period (the 31 days before: Mar 31 - Apr 30): search 2, direct 4
        $this->addVisitor('search', 'Google', 1, '2026-03-31');
        $this->addVisitor('search', 'Google', 1, '2026-04-30');
        for ($i = 0; $i < 4; $i++) $this->addVisitor('direct', 'Direct', 1, '2026-04-15');

        // Outside both ranges, including the same dates last year: ignored
        $this->addVisitor('search', 'Google', 1, '2026-06-02');
        $this->addVisitor('search', 'Google', 1, '2026-03-30');
        $this->addVisitor('ai_assistants', 'ChatGPT', 1, '2025-05-10');
        $this->addVisitor('direct', 'Direct', 1, '2025-05-10');

        $rows = (new ChannelComparisonModel())->getChannelComparison(['date' => $this->range]);
        $by   = $this->byChannel($rows);

        $this->assertSame(['search', 'ai_assistants', 'direct', 'unassigned'], array_column($rows, 'channel'), 'Biggest first, Direct and not known last');

        $this->assertSame(3, $by['search']['visitors']);
        $this->assertSame(6, $by['search']['views']);
        $this->assertSame(2.0, $by['search']['views_per_visitor']);
        $this->assertSame(33.3, $by['search']['one_page_rate']);
        $this->assertSame(50.0, $by['search']['change']);
        $this->assertSame('Google', $by['search']['top_source']);

        $this->assertSame(-50.0, $by['direct']['change']);
        $this->assertSame(100.0, $by['direct']['one_page_rate']);

        $this->assertNull($by['ai_assistants']['change'], 'No visitors in the previous period: "New" (last year does not count)');
        $this->assertSame(0, $by['ai_assistants']['prev_visitors']);

        $this->assertSame(1, $by['unassigned']['visitors']);
        $this->assertNull($by['unassigned']['top_source']);
    }

    public function test_empty_range_gives_no_rows()
    {
        $this->addVisitor('search', 'Google', 1, '2026-04-10');

        $this->assertSame([], (new ChannelComparisonModel())->getChannelComparison(['date' => $this->range]));
    }

    public function test_prev_range_is_the_previous_period()
    {
        $this->assertSame(['from' => '2026-03-31', 'to' => '2026-04-30'], ChannelComparisonModel::getPrevRange($this->range));
        $this->assertSame(['from' => '2026-04-24', 'to' => '2026-04-30'], ChannelComparisonModel::getPrevRange(['from' => '2026-05-01', 'to' => '2026-05-07']));
        $this->assertSame(\WP_Statistics\Components\DateRange::getPrevPeriod(['from' => '2026-01-01', 'to' => '2026-12-31']), ChannelComparisonModel::getPrevRange(['from' => '2026-01-01 00:00:00', 'to' => '2026-12-31 23:59:59']));
        $this->assertSame([], ChannelComparisonModel::getPrevRange([]));
    }

    public function test_card_says_previous_period()
    {
        $html = \WP_Statistics\Components\View::load('components/tables/channels-compared', ['rows' => [
            ['channel' => 'search', 'visitors' => 3, 'views' => 6, 'one_page' => 1, 'views_per_visitor' => 2.0, 'one_page_rate' => 33.3, 'prev_visitors' => 2, 'change' => 50.0, 'top_source' => 'Google'],
            ['channel' => 'email', 'visitors' => 1, 'views' => 1, 'one_page' => 1, 'views_per_visitor' => 1.0, 'one_page_rate' => 100.0, 'prev_visitors' => 0, 'change' => null, 'top_source' => null],
        ]], true);

        $this->assertStringContainsString('vs previous period', $html);
        $this->assertStringContainsString('Up 50% compared to the previous period', $html);
        $this->assertStringContainsString('No visitors from this channel in the previous period.', $html);
        $this->assertStringNotContainsString('last year', $html);
    }
}
