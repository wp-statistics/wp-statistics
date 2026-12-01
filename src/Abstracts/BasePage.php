<?php

namespace WP_Statistics\Abstracts;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use Exception;
use WP_Statistics\Components\DateTime;
use WP_STATISTICS\Menus;
use WP_Statistics\Components\Singleton;
use WP_Statistics\Service\Admin\NoticeHandler\Notice;
use WP_Statistics\Utils\Request;

/**
 * Base class for the admin pages of WP Statistics.
 *
 * A page is initialized only when it is the one being viewed. Child classes set $pageSlug
 * and implement render().
 */
abstract class BasePage extends Singleton
{
    protected $pageSlug;

    /**
     * Initializes the page when it is the one currently being viewed.
     *
     * @return void
     */
    public function __construct()
    {
        if (Menus::in_page($this->pageSlug)) {
            $this->init();
        }
    }

    /**
     * Runs when the page is viewed. Override it to register page specific hooks.
     *
     * @return void
     */
    protected function init()
    {
    }

    /**
     * Hides the Screen Options tab on this page.
     *
     * @return void
     */
    protected function disableScreenOption()
    {
        add_filter('screen_options_show_screen', '__return_false');
    }

    /**
     * Returns the slug of this page.
     *
     * @return string Page slug.
     */
    public function getPageSlug()
    {
        return $this->pageSlug;
    }

    /**
     * Outputs the page content. Override it in the page class.
     *
     * @return void
     */
    public function render()
    {
    }

    /**
     * Validates the given date range.
     *
     * @throws Exception
     */
    public function validateDateRange()
    {
        $from = Request::get('from');
        $to   = Request::get('to');

        // If date range is empty no validation is needed
        if (empty($from) && empty($to)) return;

        // Check if `from` or `to` is empty, throw error
        if (empty($from) || empty($to)) {
            throw new Exception(esc_html__('Invalid date: provided date range is not valid.', 'wp-statistics'));
        }

        // Check if `from` and `to` are not valid dates, throw error
        if (!DateTime::isValidDate($from) || !DateTime::isValidDate($to)) {
            throw new Exception(esc_html__('Invalid date: provided date range is not in the right format.', 'wp-statistics'));
        }

        // If starting date is greater than ending date, throw error
        if (strtotime($from) > strtotime($to)) {
            throw new Exception(esc_html__('Invalid date: starting date is greater than ending date.', 'wp-statistics'));
        }
    }

    /**
     * Validates the date range and renders the page, showing an error notice on failure.
     *
     * @return void
     */
    public function view()
    {
        try {
            $this->validateDateRange();
            $this->render();
        } catch (Exception $e) {
            Notice::renderNotice($e->getMessage(), $e->getCode(), 'error');
        }
    }
}