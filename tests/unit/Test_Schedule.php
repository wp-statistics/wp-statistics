<?php

namespace WP_Statistics\Tests;

use WP_STATISTICS\Option;
use WP_STATISTICS\Schedule;
use WP_Statistics\Service\Admin\WebsitePerformance\WebsitePerformanceDataProvider;
use WP_UnitTestCase;

class Test_Schedule extends WP_UnitTestCase
{
    private const REPORT_HOOK = 'wp_statistics_report_hook';

    private const SCHEDULE_HOOKS = [
        'wp_statistics_dbmaint_hook',
        'wp_statistics_referrals_db_hook',
        self::REPORT_HOOK,
        'wp_statistics_licenses_hook',
        'wp_statistics_geoip_hook',
        'wp_statistics_check_licenses_status',
    ];

    private $originalTimeReport;

    public function setUp(): void
    {
        parent::setUp();

        $this->originalTimeReport = Option::get('time_report');
    }

    public function tearDown(): void
    {
        foreach (self::SCHEDULE_HOOKS as $hook) {
            wp_clear_scheduled_hook($hook);
        }

        Option::update('time_report', $this->originalTimeReport);

        parent::tearDown();
    }

    public function test_monthly_reports_follow_the_site_calendar()
    {
        // Pick a site whose local date differs from UTC whatever time CI runs.
        $timezone = (int) gmdate('G') < 12 ? 'Etc/GMT+12' : 'Pacific/Kiritimati';
        $original = get_option('timezone_string');
        update_option('timezone_string', $timezone);

        try {
            $start = current_datetime()->modify('first day of this month');
            $last  = $start->modify('-1 month');
            $from  = $last->format('Y-m-d');
            $to    = $start->modify('-1 day')->format('Y-m-d');
            $schedules = Schedule::getSchedules();

            foreach (['monthly', 'random_monthly'] as $key) {
                $this->assertSame($from, $schedules[$key]['start']);
                $this->assertSame($to, $schedules[$key]['end']);
            }

            $report = new WebsitePerformanceDataProvider($from, $to);
            $this->assertSame(['from' => $from, 'to' => $to], $report->getCurrentPeriod());
            $this->assertSame([
                'from' => $last->modify('-1 month')->format('Y-m-d'),
                'to'   => $last->modify('-1 day')->format('Y-m-d'),
            ], $report->getPreviousPeriod());
        } finally {
            update_option('timezone_string', $original);
        }
    }

    public function test_custom_report_starting_on_month_boundary_keeps_its_end_date()
    {
        $start = current_datetime()->modify('first day of previous month');
        $from  = $start->format('Y-m-d');
        $to    = $start->modify('+14 days')->format('Y-m-d');

        $report = new WebsitePerformanceDataProvider($from, $to);
        $this->assertSame(['from' => $from, 'to' => $to], $report->getCurrentPeriod());
        $this->assertSame([
            'from' => $start->modify('-15 days')->format('Y-m-d'),
            'to'   => $start->modify('-1 day')->format('Y-m-d'),
        ], $report->getPreviousPeriod());

        $report->setArgs($from, $from);
        $this->assertSame(['from' => $from, 'to' => $from], $report->getCurrentPeriod());

        $report->setArgs($from);
        $this->assertSame($start->modify('last day of this month')->format('Y-m-d'), $report->getCurrentPeriod()['to']);
    }

    public function test_report_event_is_rescheduled_when_frequency_changes()
    {
        Option::update('time_report', 'weekly');
        wp_clear_scheduled_hook(self::REPORT_HOOK);

        $this->assertTrue(wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::REPORT_HOOK));
        $this->assertSame('daily', wp_get_schedule(self::REPORT_HOOK));

        Schedule::get_instance()->maybe_schedule_hooks();

        $this->assertSame('weekly', wp_get_schedule(self::REPORT_HOOK));
    }
}
