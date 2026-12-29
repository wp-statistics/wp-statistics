<?php

namespace WP_Statistics\Service\Admin\Notification;

use WP_Statistics\Service\Admin\LicenseManagement\LicenseHelper;
use WP_Statistics\Service\Admin\LicenseManagement\LicenseNotice;

class NotificationFactory
{
    /**
     * The visible notifications of this request, and the stored data they came from.
     * The header asks for the dot, the badge and the count on one page, so the filter runs once.
     * Comparing with the stored data keeps it right after a dismiss in the same request.
     */
    private static $visibleNotifications = [];
    private static $visibleSource        = null;

    /**
     * Stored notifications that are inside their dates and match the site's tags, newest first as stored.
     *
     * @return array
     */
    private static function getVisibleNotifications()
    {
        $source = self::getRawNotificationsData()['data'] ?? [];

        if (self::$visibleSource !== $source) {
            self::$visibleNotifications = NotificationProcessor::filterNotificationsByTags($source);
            self::$visibleSource        = $source;
        }

        return self::$visibleNotifications;
    }

    /**
     * Visible notifications in display order: promo cards first, then the local alert, then the rest.
     *
     * @return array
     */
    private static function getDisplayNotifications()
    {
        return self::promoFirst(self::getVisibleNotifications(), self::getLicenseNotification());
    }

    /**
     * Puts promo cards first, then the local alert (license), then the rest in their own order.
     *
     * @param array      $notifications Visible notifications from the server.
     * @param array|null $local         The local alert, if any.
     * @return array
     */
    public static function promoFirst($notifications, $local = null)
    {
        $promos = [];
        $others = [];

        foreach ($notifications as $notification) {
            if (($notification['background_color'] ?? '') === 'promo') {
                $promos[] = $notification;
            } else {
                $others[] = $notification;
            }
        }

        return array_merge($promos, $local ? [$local] : [], $others);
    }

    /**
     * A local notice, not from the server: add-ons that are installed but have no valid license or an expired one.
     * It clears itself once the licenses are fixed, so it has no Dismiss button.
     *
     * @return array|null
     */
    private static function getLicenseNotification()
    {
        // A free site has nothing to say about licenses, and must not ask for the add-on list to find that out.
        if (!LicenseHelper::canManageLicenses() || LicenseHelper::isFreeOnly()) {
            return null;
        }

        $summary = LicenseHelper::getLicenseSummary();

        if (empty($summary['attention'])) {
            return self::getRefusedKeyNotification() ?: self::getExpiringSoonNotification();
        }

        $renewal = null;

        if ($summary['expired'] > 0) {
            /* translators: %d: number of add-ons */
            $title = sprintf(_n('%d add-on has an expired license', '%d add-ons have an expired license', $summary['expired'], 'wp-statistics'), $summary['expired']);
            $text  = __('Renew or enter a new license key to keep getting updates and support.', 'wp-statistics');

            // One expired key: its own renewal link and offer fit here. Several: each key carries its own on the Add-ons page.
            $expiredKeys = LicenseHelper::getLicenses('license_expired');
            $only        = count($expiredKeys) === 1 ? reset($expiredKeys) : null;
            $renewal     = $only ? ($only['renewal'] ?? null) : null;
            if ($only && empty($renewal['renew_url'])) {
                $renewal = ['renew_url' => LicenseHelper::legacyRenewUrl($only)] + (array)$renewal;
            }
            $text        = trim($text . ' ' . LicenseNotice::offerLine($renewal));
        } else {
            /* translators: %d: number of add-ons */
            $title = sprintf(_n('%d add-on has no license yet', '%d add-ons have no license yet', $summary['attention'], 'wp-statistics'), $summary['attention']);
            $text  = __('Enter your license key to unlock updates and support.', 'wp-statistics');
        }

        return [
            'id'               => 'license-alert',
            'title'            => $title,
            'icon'             => wp_json_encode('🔑'),
            'description'      => wp_json_encode($text),
            'primary_button'   => !empty($renewal['renew_url'])
                ? ['title' => __('Renew license', 'wp-statistics'), 'url' => $renewal['renew_url']]
                : ['title' => __('Enter license', 'wp-statistics'), 'url' => admin_url('admin.php?page=wps_plugins_page&tab=add-license')],
            'secondary_button' => !empty($renewal['renew_url'])
                ? ['title' => __('Manage licenses', 'wp-statistics'), 'url' => admin_url('admin.php?page=wps_plugins_page')]
                : ['title' => '', 'url' => ''],
            'background_color' => 'warning',
            'plugin_name'      => 'WP Statistics',
            'activated_at'     => current_time('Y-m-d\TH:i'),
            'dismiss'          => false,
            'local'            => true,
        ];
    }

    /**
     * A card for a saved key the server refused: no free seat for this site, or a key it does not know.
     * It clears itself with the next good answer, so it has no Dismiss button.
     *
     * @return array|null
     */
    private static function getRefusedKeyNotification()
    {
        if (LicenseHelper::areAddonPromptsHidden()) {
            return null;
        }

        foreach (LicenseHelper::getLicenses('valid') as $key => $license) {
            $notice = LicenseNotice::forLicense($key, $license);

            if (!$notice) {
                continue;
            }

            return [
                'id'               => 'license-refused',
                'title'            => $notice['title'],
                'icon'             => wp_json_encode('🔑'),
                'description'      => wp_json_encode(implode(' ', $notice['text'])),
                'primary_button'   => ['title' => __('Manage licenses', 'wp-statistics'), 'url' => admin_url('admin.php?page=wps_plugins_page')],
                'secondary_button' => ['title' => '', 'url' => ''],
                'background_color' => 'warning',
                'plugin_name'      => 'WP Statistics',
                'activated_at'     => current_time('Y-m-d\TH:i'),
                'dismiss'          => false,
                'local'            => true,
            ];
        }

        return null;
    }

    /**
     * A quiet card for the key that runs out first, inside the store's reminder window.
     * A key that renews by itself needs nothing, so it never shows one.
     * It clears itself once the key is renewed, so it has no Dismiss button.
     *
     * @return array|null
     */
    private static function getExpiringSoonNotification()
    {
        $days     = null;
        $renewUrl = '';
        $offer    = '';

        foreach (LicenseHelper::getLicenses('valid') as $license) {
            $left = LicenseHelper::daysUntilExpiry($license);

            if (LicenseHelper::expiresSoon($license) && ($days === null || $left < $days)) {
                $days     = $left;
                $renewUrl = ($license['renewal']['renew_url'] ?? '') ?: LicenseHelper::legacyRenewUrl($license);
                $offer    = LicenseNotice::offerLine($license['renewal'] ?? null);
            }
        }

        if ($days === null) {
            return null;
        }

        /* translators: %d: number of days */
        $title = $days === 0 ? __('A license expires today', 'wp-statistics') : sprintf(_n('A license expires in %d day', 'A license expires in %d days', $days, 'wp-statistics'), $days);

        return [
            'id'               => 'license-soon',
            'title'            => $title,
            'icon'             => wp_json_encode('⏳'),
            'description'      => wp_json_encode(trim(__('Renew to keep updates and support.', 'wp-statistics') . ' ' . $offer)),
            'primary_button'   => $renewUrl
                ? ['title' => __('Renew license', 'wp-statistics'), 'url' => $renewUrl]
                : ['title' => __('Manage licenses', 'wp-statistics'), 'url' => admin_url('admin.php?page=wps_plugins_page')],
            'secondary_button' => $renewUrl
                ? ['title' => __('Manage licenses', 'wp-statistics'), 'url' => admin_url('admin.php?page=wps_plugins_page')]
                : ['title' => '', 'url' => ''],
            'background_color' => 'warning',
            'plugin_name'      => 'WP Statistics',
            'activated_at'     => current_time('Y-m-d\TH:i'),
            'dismiss'          => false,
            'local'            => true,
        ];
    }

    /**
     * Retrieves the raw notification data from WordPress options.
     *
     * @return array The raw notification data stored in the database.
     */
    public static function getRawNotificationsData()
    {
        return get_option('wp_statistics_notifications', []);
    }

    /**
     * Retrieves all notifications after processing and filtering.
     *
     * @return array Processed and decorated notifications.
     */
    public static function getAllNotifications()
    {
        return NotificationProcessor::decorateNotifications(self::getDisplayNotifications());
    }

    /**
     * Checks if there are updated notifications.
     *
     * @return bool
     */
    public static function hasUpdatedNotifications()
    {
        $notifications = self::getDisplayNotifications();

        foreach ($notifications as $notification) {
            if (empty($notification['dismiss'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the bell badge of the newest unread notification that has one, or null.
     *
     * @return array|null ['text' => string, 'urgent' => bool]
     */
    public static function getBellBadge()
    {
        $notifications = self::getVisibleNotifications();

        foreach ($notifications as $notification) {
            if (empty($notification['dismiss']) && !empty($notification['extra_data']['badge'])) {
                return [
                    'text'   => (string)$notification['extra_data']['badge'],
                    'urgent' => ($notification['background_color'] ?? '') === 'danger',
                ];
            }
        }

        return null;
    }

    /**
     * Returns the count of new notifications, or false if no new notifications exist.
     *
     * @return int False if no new notifications exist, or the count of new notifications.
     */
    public static function getNewNotificationCount()
    {
        $notifications = self::getDisplayNotifications();

        $count = 0;

        foreach ($notifications as $notification) {
            if (empty($notification['dismiss'])) {
                $count++;
            }
        }

        return $count;
    }
}