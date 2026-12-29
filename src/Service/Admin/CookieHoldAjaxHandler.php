<?php

namespace WP_Statistics\Service\Admin;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use Exception;
use WP_STATISTICS\User;
use WP_Statistics\Components\Ajax;
use WP_Statistics\Service\Integrations\CookieHoldInstaller;
use WP_Statistics\Utils\Request;

class CookieHoldAjaxHandler
{
    const NONCE_ACTION = 'wp_statistics_cookiehold_promo';

    /**
     * Register admin-only AJAX endpoints for CookieHold installation and dismissal.
     *
     * @return void
     */
    public function init()
    {
        if (!is_admin()) {
            return;
        }

        Ajax::register('install_cookiehold', [$this, 'installCookieHold'], false);
        Ajax::register('dismiss_cookiehold_promo', [$this, 'dismissCookieHoldPromo'], false);
    }

    /**
     * Install and/or activate CookieHold safely from WordPress.org.
     *
     * @return void
     */
    public function installCookieHold()
    {
        if (!Request::isFrom('ajax') || !User::Access('manage')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'wp-statistics')], 403);
        }

        check_ajax_referer(self::NONCE_ACTION, 'wps_nonce');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            wp_send_json_error(['message' => __('Use POST to install CookieHold.', 'wp-statistics')], 405);
        }

        try {
            $installer = new CookieHoldInstaller();
            wp_send_json_success($installer->installAndConnect());
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Dismiss the contextual CookieHold promo card for the current user on this site.
     *
     * @return void
     */
    public function dismissCookieHoldPromo()
    {
        if (!Request::isFrom('ajax') || !User::Access('manage')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'wp-statistics')], 403);
        }

        check_ajax_referer(self::NONCE_ACTION, 'wps_nonce');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            wp_send_json_error(['message' => __('Use POST to dismiss this notice.', 'wp-statistics')], 405);
        }

        $installer = new CookieHoldInstaller();
        $installer->dismissPromo();

        wp_send_json_success(['dismissed' => true]);
    }
}
