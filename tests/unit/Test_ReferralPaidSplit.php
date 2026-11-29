<?php

use WP_Statistics\Components\View;
use WP_Statistics\Decorators\ReferralDecorator;
use WP_Statistics\Service\Admin\Referrals\Views\TabsView;

/**
 * Referrals: Search Engines starts on free search (paid ads apart), the Type column tells
 * free and paid rows apart, plain labels on referral tables, and the Source Categories hooks
 * the Marketing add-on fills with "Goal reached".
 */
class Test_ReferralPaidSplit extends WP_UnitTestCase
{
    public function test_search_engines_start_on_free_search()
    {
        $this->assertSame('search', TabsView::getSearchChannel(null));
        $this->assertSame('search', TabsView::getSearchChannel(''));
        $this->assertSame('search', TabsView::getSearchChannel('search'));
        $this->assertSame('paid_search', TabsView::getSearchChannel('paid_search'));
        $this->assertSame('', TabsView::getSearchChannel('all'));
        // Anything else (an old link, a social channel) falls back to free search
        $this->assertSame('search', TabsView::getSearchChannel('paid_social'));
    }

    private function row($referred, $channel, $name, $visitors)
    {
        return new ReferralDecorator((object)[
            'referred'       => $referred,
            'source_channel' => $channel,
            'source_name'    => $name,
            'visitors'       => $visitors,
        ]);
    }

    private function renderReferrers($args)
    {
        return View::load('components/tables/referrers', $args, true);
    }

    public function test_type_column_tells_free_and_paid_rows_apart()
    {
        $html = $this->renderReferrers([
            'referrers' => [
                $this->row('facebook.com', 'social', 'Facebook', 97),
                $this->row('facebook.com', 'paid_social', 'Facebook Ads', 77),
            ],
            'total'     => 174,
            'show_type' => true,
        ]);

        $this->assertMatchesRegularExpression('/>\s*Type\s*</', $html);
        $this->assertStringContainsString('wps-traffic-type--organic', $html);
        $this->assertStringContainsString('wps-traffic-type--paid', $html);
        $this->assertSame(1, substr_count($html, '>Paid<'));
        $this->assertSame(1, substr_count($html, '>Organic<'));
    }

    public function test_type_column_is_off_by_default_and_labels_are_plain()
    {
        $html = $this->renderReferrers([
            'referrers' => [$this->row('bing.com', 'search', 'Bing', 147)],
            'total'     => 147,
        ]);

        $this->assertStringNotContainsString('wps-col-type', $html);
        $this->assertStringContainsString('Website', $html);
        $this->assertStringContainsString('Visitors', $html);
        $this->assertStringNotContainsString('Domain Address', $html);
        $this->assertStringNotContainsString('Number of Referrals', $html);
        $this->assertStringNotContainsString('Source Name', $html);
    }

    public function test_top_referrers_card_uses_plain_labels()
    {
        $html = View::load('components/tables/top-referrers', ['data' => [$this->row('bing.com', 'search', 'Bing', 147)]], true);

        $this->assertStringContainsString('Website', $html);
        $this->assertStringContainsString('Visitors', $html);
        $this->assertStringNotContainsString('Domain Address', $html);
    }

    public function test_channel_switch_marks_the_current_option_and_shows_the_total()
    {
        $html = View::load('components/objects/channel-switch', [
            'options'     => ['search' => 'Free search', 'paid_search' => 'Paid ads', 'all' => 'All'],
            'current'     => 'search',
            'total'       => 1273,
            'total_label' => 'Free total',
        ], true);

        $this->assertSame(3, substr_count($html, 'wps-channel-switch__item'));
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/is-current"[^>]*>Free search</', $html);
        $this->assertStringContainsString('source_channel=paid_search', $html);
        $this->assertStringContainsString('1,273', $html);
        $this->assertStringContainsString('Free total', $html);
    }

    public function test_source_categories_table_lets_an_add_on_add_a_column()
    {
        $seen = [];
        add_action('wp_statistics_source_categories_table_head', function () {
            echo '<th>Goal reached</th>';
        });
        add_action('wp_statistics_source_categories_table_cell', function ($channel, $visitors) use (&$seen) {
            $seen[$channel] = $visitors;
            echo '<td>goal-cell</td>';
        }, 10, 2);

        $html = View::load('pages/referrals/source-categories', [
            'data' => [
                'categories' => [$this->row('', 'email', '', 101), $this->row('', 'direct', '', 801)],
                'total'      => 902,
            ],
        ], true);

        $this->assertStringContainsString('<th>Goal reached</th>', $html);
        $this->assertSame(2, substr_count($html, 'goal-cell'));
        $this->assertSame(['email' => 101, 'direct' => 801], $seen);
        $this->assertStringNotContainsString('Number of Referrals', $html);
        $this->assertStringContainsString('Visitors over time', $html);
    }

    public function test_source_categories_shows_locked_goals_card_without_marketing()
    {
        $html = View::load('pages/referrals/source-categories', [
            'data' => ['categories' => [$this->row('', 'email', '', 101)], 'total' => 101],
        ], true);

        // Marketing is not active in the test site
        $this->assertStringContainsString('wps-locked-card', $html);
        $this->assertStringContainsString('Goals per source', $html);
        $this->assertStringContainsString('Unlock with Marketing', $html);
    }
}
