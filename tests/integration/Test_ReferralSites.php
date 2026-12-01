<?php

use WP_Statistics\Components\View;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Service\Admin\Referrals\ReferralsDataProvider;
use WP_Statistics\Service\Admin\Referrals\Views\TabsView;
use WP_Statistics\Service\Charts\ChartDataProviderFactory;
use WP_Statistics\Service\Database\Managers\TableHandler;
use WP_Statistics\Service\Database\Schema\Manager;
use WP_STATISTICS\DB;

/**
 * Referrals > Overview "Top sites" and the referral tabs: one row per site (facebook.com,
 * l.facebook.com and https://m.facebook.com/ are one site), paid apart from free, and the
 * Social Media tab starts on free social so its total matches "Organic social".
 */
class Test_ReferralSites extends WP_UnitTestCase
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

    private function add($referred, $channel, $name, $count = 1, $day = '2026-05-10')
    {
        global $wpdb;
        static $n = 0;

        for ($i = 0; $i < $count; $i++) {
            $n++;
            $wpdb->insert(DB::table('visitor'), [
                'last_counter'   => $day,
                'referred'       => $referred,
                'agent'          => 'Chrome',
                'platform'       => 'Mac',
                'version'        => '1',
                'ip'             => '10.3.' . intval($n / 250) . '.' . ($n % 250),
                'location'       => 'US',
                'hits'           => 1,
                'honeypot'       => 0,
                'source_channel' => $channel,
                'source_name'    => $name,
            ]);
        }
    }

    private function seed()
    {
        $this->add('facebook.com', 'social', 'Facebook', 9);
        $this->add('l.facebook.com', 'social', 'Facebook', 5);
        $this->add('https://l.facebook.com/', 'social', 'Facebook', 1);
        $this->add('l.facebook.com', 'paid_social', 'Facebook Ads', 10);
        $this->add('linkedin.com', 'social', 'LinkedIn', 12);
        $this->add('google.com', 'search', 'Google', 8);
        $this->add('google.com', 'paid_search', 'Google Ads', 3);
        $this->add('', 'direct', 'Direct', 4);
        // Outside the range
        $this->add('linkedin.com', 'social', 'LinkedIn', 20, '2026-06-02');
    }

    private function rows($rows)
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = $row->getRawReferrer() . '/' . $row->getRawSourceChannel() . '=' . $row->getTotalReferrals(true);
        }

        return $result;
    }

    public function test_site_key_folds_link_and_mobile_hosts()
    {
        $this->assertSame('facebook.com', VisitorsModel::siteKey('l.facebook.com'));
        $this->assertSame('facebook.com', VisitorsModel::siteKey('https://l.facebook.com/'));
        $this->assertSame('facebook.com', VisitorsModel::siteKey('lm.facebook.com'));
        $this->assertSame('facebook.com', VisitorsModel::siteKey('m.facebook.com'));
        $this->assertSame('facebook.com', VisitorsModel::siteKey('http://www.Facebook.com'));
        $this->assertSame('instagram.com', VisitorsModel::siteKey('l.instagram.com'));
        $this->assertSame('google.co.uk', VisitorsModel::siteKey('google.co.uk'));
        $this->assertSame('m.com', VisitorsModel::siteKey('m.com'), 'A two-part host stays as it is');
        $this->assertSame('', VisitorsModel::siteKey(''));

        // The SQL twin gives the same answer
        global $wpdb;
        foreach (['l.facebook.com', 'https://l.facebook.com/', 'lm.facebook.com', 'http://www.Facebook.com', 'm.com', 'google.co.uk'] as $referrer) {
            $sql = str_replace('visitor.referred', '%s', VisitorsModel::siteKeySql());
            $sql = preg_replace('/%s/', $wpdb->prepare('%s', $referrer), $sql);
            $this->assertSame(VisitorsModel::siteKey($referrer), $wpdb->get_var("SELECT {$sql}"), $referrer); // phpcs:ignore
        }
    }

    public function test_top_sites_merge_hosts_and_keep_paid_apart()
    {
        $this->seed();

        $sites = (new ReferralsDataProvider(['date' => $this->range]))->getTopSites();

        $this->assertSame(['facebook.com/social=15', 'linkedin.com/social=12', 'facebook.com/paid_social=10', 'google.com/search=8', 'google.com/paid_search=3'], $this->rows($sites['all']));
        $this->assertSame(['google.com/search=8', 'google.com/paid_search=3'], $this->rows($sites['search']));
        $this->assertSame(['facebook.com/social=15', 'linkedin.com/social=12', 'facebook.com/paid_social=10'], $this->rows($sites['social']));
    }

    public function test_site_link_counts_the_same_visitors()
    {
        $this->seed();

        $model = new VisitorsModel();
        $this->assertSame(15, intval($model->countReferredVisitors(['date' => $this->range, 'referrer' => 'facebook.com', 'source_channel' => 'social'])));
        $this->assertCount(15, $model->getReferredVisitors(['date' => $this->range, 'referrer' => 'facebook.com', 'source_channel' => 'social', 'decorate' => false]));
        $this->assertSame(25, intval($model->countReferredVisitors(['date' => $this->range, 'referrer' => 'l.facebook.com'])), 'Any host of the site matches the whole site');
    }

    public function test_top_source_category_domain_counts_the_whole_site()
    {
        $this->seed();

        $rows = ChartDataProviderFactory::topSourceCategories(['date' => $this->range])->getData();
        $by   = array_column($rows, 'domain', 'key');

        $this->assertSame('facebook.com', $by['social'], 'facebook.com (9) and l.facebook.com (6) beat linkedin.com (12)');
    }

    public function test_social_media_tab_starts_on_free_social()
    {
        $this->assertSame('social', TabsView::getSocialChannel(null));
        $this->assertSame('social', TabsView::getSocialChannel('paid_search'));
        $this->assertSame('paid_social', TabsView::getSocialChannel('paid_social'));
        $this->assertSame('', TabsView::getSocialChannel('all'));

        $this->seed();

        $free = (new ReferralsDataProvider(['date' => $this->range, 'source_channel' => 'social']))->getSocialMediaReferrals();
        $this->assertSame(27, $free['referrals'], 'Same as Organic social in Channels');
        $this->assertSame(['facebook.com/social=15', 'linkedin.com/social=12'], $this->rows($free['referrers']));

        $all = (new ReferralsDataProvider(['date' => $this->range]))->getSocialMediaReferrals();
        $this->assertSame(37, $all['referrals']);
    }

    public function test_top_sites_card_switch_and_ads_label()
    {
        $this->seed();

        $html = View::load('components/tables/top-sites', ['data' => (new ReferralsDataProvider(['date' => $this->range]))->getTopSites()], true);

        $this->assertMatchesRegularExpression('/>\\s*Top sites\\s*</', $html);
        $this->assertSame(3, substr_count($html, 'role="tab"'));
        $this->assertSame(2, substr_count($html, 'role="tabpanel" hidden'), 'Search and Social start hidden');
        $this->assertStringContainsString('facebook.com (Ads)', $html);
        $this->assertStringContainsString('referrer=facebook.com&#038;source_channel=social', $html);
        $this->assertStringNotContainsString('l.facebook.com', $html);
    }
}
