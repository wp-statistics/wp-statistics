<?php

use WP_Statistics\Service\Admin\LicenseManagement\LicenseHelper;
use WP_Statistics\Service\Admin\LicenseManagement\LicenseManagerDataProvider;
use WP_Statistics\Service\Admin\LicenseManagement\LicenseNotice;

/**
 * What a site is told about a saved key the license server refused, and which links go with it.
 */
class Test_LicenseNotices extends WP_UnitTestCase
{
    /** @var array Answers by license key: [HTTP status, body], or a WP_Error. */
    private $answers = [];

    /** @var string[] Keys asked about, in order. */
    private $asked = [];

    public function setUp(): void
    {
        parent::setUp();
        add_filter('pre_http_request', [$this, 'answer'], 10, 3);
    }

    public function tearDown(): void
    {
        remove_filter('pre_http_request', [$this, 'answer'], 10);
        delete_option('wp_statistics_licenses');
        parent::tearDown();
    }

    public function answer($pre, $args, $url)
    {
        if (strpos($url, 'license/status') === false) {
            return $pre;
        }

        parse_str((string)wp_parse_url($url, PHP_URL_QUERY), $query);
        $this->asked[] = $query['license_key'];
        $answer        = $this->answers[$query['license_key']];

        return is_wp_error($answer) ? $answer : [
            'headers'  => [],
            'cookies'  => [],
            'body'     => is_string($answer[1]) ? $answer[1] : wp_json_encode($answer[1]),
            'response' => ['code' => $answer[0], 'message' => ''],
        ];
    }

    private function save(array $keys)
    {
        $licenses = [];

        foreach ($keys as $key => $changes) {
            $licenses[$key] = array_merge([
                'status'      => 'valid',
                'type'        => 'single-site',
                'sku'         => 'premium',
                'max_domains' => 1,
                'valid_until' => gmdate('Y-m-d', time() + 200 * DAY_IN_SECONDS),
                'user'        => null,
                'products'    => ['wp-statistics-data-plus'],
            ], $changes);
        }

        update_option('wp_statistics_licenses', $licenses);
    }

    private function noSeat($upgradeUrl = 'https://shop.example.com/upgrade')
    {
        return [400, [
            'code'        => 1001,
            'message'     => 'Activation limit reached (1 site).',
            'reason'      => 'Activation limit reached (1 site).',
            'support_url' => 'https://shop.example.com/support',
            'manage_url'  => 'https://shop.example.com/licenses/1',
            'upgrade_url' => $upgradeUrl,
        ]];
    }

    private function saved($key)
    {
        return get_option('wp_statistics_licenses')[$key];
    }

    private function labels($notice)
    {
        return wp_list_pluck($notice['buttons'], 'label');
    }

    public function test_a_site_without_a_seat_is_told_and_keeps_its_key()
    {
        $this->save(['KEY-A' => []]);
        $this->answers = ['KEY-A' => $this->noSeat()];

        LicenseHelper::checkLicensesStatus();

        $license = $this->saved('KEY-A');
        $notice  = LicenseNotice::forLicense('KEY-A', $license);

        $this->assertSame('valid', $license['status']);
        $this->assertSame('This site is not active on your license', $notice['title']);
        $this->assertSame(['Upgrade license', 'Manage sites', 'Contact support'], $this->labels($notice));
        $this->assertSame('https://shop.example.com/upgrade', $notice['buttons'][0]['url']);
    }

    public function test_upgrade_is_left_out_when_the_server_sends_no_link()
    {
        $this->save(['KEY-A' => []]);
        $this->answers = ['KEY-A' => $this->noSeat(null)];

        LicenseHelper::checkLicensesStatus();

        $this->assertSame(['Manage sites', 'Contact support'], $this->labels(LicenseNotice::forLicense('KEY-A', $this->saved('KEY-A'))));
    }

    public function test_one_refused_key_does_not_stop_the_next_one()
    {
        $this->save(['KEY-A' => [], 'KEY-B' => []]);
        $this->answers = ['KEY-A' => $this->noSeat(), 'KEY-B' => $this->noSeat()];

        LicenseHelper::checkLicensesStatus();

        $this->assertContains('KEY-B', $this->asked);
    }

    /**
     * @dataProvider silentServers
     */
    public function test_a_server_that_gives_no_answer_changes_nothing($answer)
    {
        $this->save(['KEY-A' => []]);
        $before        = $this->saved('KEY-A');
        $this->answers = ['KEY-A' => $answer];

        LicenseHelper::checkLicensesStatus();

        $this->assertSame($before, $this->saved('KEY-A'));
        $this->assertNull(LicenseNotice::forLicense('KEY-A', $this->saved('KEY-A')));
    }

    public function silentServers()
    {
        return [
            'timeout'      => [new WP_Error('http_request_failed', 'timed out')],
            'server error' => [[500, '<html>Server error</html>']],
            'rate limited' => [[429, ['code' => 'rate_limited', 'message' => 'Too many requests.']]],
            'firewall'     => [[403, '<html>Blocked</html>']],
        ];
    }

    public function test_an_expired_key_beside_a_refused_one_still_gets_its_notice()
    {
        $this->save([
            'KEY-A' => ['problem' => ['code' => LicenseHelper::REFUSAL_NO_SEAT, 'reason' => 'Activation limit reached (1 site).']],
            'KEY-B' => ['status' => 'license_expired'],
        ]);

        $this->assertCount(2, (new LicenseManagerDataProvider())->getLicenseNotices());
    }

    public function test_an_expired_key_is_silent_while_a_working_key_covers_it()
    {
        $this->save(['KEY-A' => [], 'KEY-B' => ['status' => 'license_expired']]);

        $this->assertSame([], (new LicenseManagerDataProvider())->getLicenseNotices());
    }

    public function test_a_stopped_key_shows_the_servers_reason_not_expired()
    {
        $license = ['status' => 'license_expired', 'valid_until' => gmdate('Y-m-d', time() + 90 * DAY_IN_SECONDS), 'problem' => ['code' => LicenseHelper::REFUSAL_STOPPED, 'reason' => 'License is suspended.']];

        $this->assertSame('License is suspended', LicenseNotice::forLicense('KEY-A', $license)['title']);
    }

    public function test_the_offer_names_the_price_only_when_it_is_final_and_still_open()
    {
        $renewal = [
            'renew_url' => 'https://shop.example.com/renew',
            'offer'     => ['discount_type' => 'percentage', 'discount_value' => '30', 'expires_at' => null],
            'price'     => ['full' => '59.00', 'with_offer' => '41.30', 'currency' => 'USD', 'tax_included' => true],
        ];

        $this->assertSame('Renew now and save 30%: $41.30 instead of $59.00.', LicenseNotice::offerLine($renewal));

        $renewal['price']['tax_included'] = false;
        $this->assertSame('Renew now and save 30%.', LicenseNotice::offerLine($renewal));

        $renewal['offer']['expires_at'] = gmdate('c', time() - DAY_IN_SECONDS);
        $this->assertSame('', LicenseNotice::offerLine($renewal));
        $this->assertSame('', LicenseNotice::offerLine(null));
    }

    public function test_a_suspension_stays_a_suspension_after_the_date_passes()
    {
        $license = ['status' => 'license_expired', 'valid_until' => gmdate('Y-m-d', time() - 10 * DAY_IN_SECONDS), 'problem' => ['code' => LicenseHelper::REFUSAL_STOPPED, 'reason' => 'License is suspended.']];

        $this->assertSame('License is suspended', LicenseNotice::forLicense('KEY-A', $license)['title']);
    }

    public function test_a_missing_currency_gives_the_discount_only_sentence()
    {
        $renewal = [
            'renew_url' => 'https://shop.example.com/renew',
            'offer'     => ['discount_type' => 'percentage', 'discount_value' => '30', 'expires_at' => null],
            'price'     => ['full' => '59.00', 'with_offer' => '41.30', 'currency' => '', 'tax_included' => true],
        ];

        $this->assertSame('Renew now and save 30%.', LicenseNotice::offerLine($renewal));
    }

    public function test_an_old_expired_key_without_server_details_keeps_a_renew_button()
    {
        $notice = LicenseNotice::forLicense('KEY-A', ['status' => 'license_expired']);

        $this->assertContains('Renew license', array_column($notice['buttons'], 'label'));
    }
}
