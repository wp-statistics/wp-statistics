<?php

namespace WP_Statistics\Service\Admin\LicenseManagement;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Decides what to tell the site about one saved license key, and which links go with it.
 *
 * Every shop link comes from the license server's own answer (renewal, upgrade, manage, support),
 * saved with the key. A link the server did not send is left out; no shop address is built here.
 */
class LicenseNotice
{
    /**
     * Notice for a saved key, or null when there is nothing to say.
     *
     * @param string $licenseKey
     * @param array  $license Saved license data.
     *
     * @return array|null title, text (list of lines), key (masked), buttons (list of label, url, external)
     */
    public static function forLicense($licenseKey, $license)
    {
        $problem = is_array($license['problem'] ?? null) ? $license['problem'] : [];
        $code    = (int)($problem['code'] ?? 0);
        $expired = ($license['status'] ?? '') === 'license_expired';

        if ($code === LicenseHelper::REFUSAL_NO_SEAT) {
            $title   = __('This site is not active on your license', 'wp-statistics');
            $text    = [$problem['reason'] ?? ''];
            $buttons = [
                [__('Upgrade license', 'wp-statistics'), $problem['upgrade_url'] ?? ''],
                [__('Manage sites', 'wp-statistics'), $problem['manage_url'] ?? ''],
            ];
        } elseif ($code === LicenseHelper::REFUSAL_UNKNOWN_KEY) {
            $title   = __('Invalid license key', 'wp-statistics');
            $text    = [];
            $buttons = [self::enterKeyButton()];
        } elseif ($expired) {
            $renewal = is_array($license['renewal'] ?? null) ? $license['renewal'] : [];
            $renew   = ($renewal['renew_url'] ?? '') ?: LicenseHelper::legacyRenewUrl($license);
            $reason  = rtrim($problem['reason'] ?? '', '.');
            $lapsed  = $reason === '' || $reason === 'License has expired' || ($code !== LicenseHelper::REFUSAL_STOPPED && self::isPast($license['valid_until'] ?? null));

            // The server uses one answer for every stopped key. Its own sentence says why, unless it only says the key ran out.
            $title   = $lapsed ? __('Your license has expired', 'wp-statistics') : $reason;
            $text    = [__('Without a valid license, your add-ons stop getting security and compatibility updates.', 'wp-statistics'), self::offerLine($renewal)];
            $buttons = [
                $renew ? [__('Renew license', 'wp-statistics'), $renew] : [__('View license', 'wp-statistics'), $problem['manage_url'] ?? ''],
                self::enterKeyButton(),
            ];
        } else {
            return null;
        }

        $buttons[] = [__('Contact support', 'wp-statistics'), $problem['support_url'] ?? ''];

        return [
            'title'   => $title,
            'text'    => array_values(array_filter($text)),
            'key'     => LicenseHelper::maskKey((string)$licenseKey),
            'buttons' => array_values(array_filter(array_map(function ($button) {
                return $button[1] ? ['label' => $button[0], 'url' => $button[1], 'external' => $button[2] ?? true] : null;
            }, $buttons))),
        ];
    }

    /**
     * One sentence about the renewal discount, or '' when there is none to use now.
     *
     * The price is named only when it is the final one; a price without tax would promise too little.
     *
     * @param array|null $renewal Saved renewal details, see {@see LicenseHelper::normalizeRenewal()}.
     *
     * @return string
     */
    public static function offerLine($renewal)
    {
        $offer = $renewal['offer'] ?? null;

        if (empty($renewal['renew_url']) || empty($offer['discount_value'])) {
            return '';
        }

        $ends = !empty($offer['expires_at']) ? strtotime($offer['expires_at']) : false;

        if ($ends !== false && $ends < time()) {
            return '';
        }

        $price  = $renewal['price'] ?? null;
        $saving = ($offer['discount_type'] ?? '') === 'percentage'
            ? (float)$offer['discount_value'] . '%'
            : self::money($offer['discount_value'], $price['currency'] ?? '');

        if ($saving === '') {
            return '';
        }

        $now  = !empty($price['with_offer']) ? self::money($price['with_offer'], $price['currency'] ?? '') : '';
        $full = !empty($price['full']) ? self::money($price['full'], $price['currency'] ?? '') : '';

        if ($now !== '' && $full !== '' && !empty($price['tax_included'])) {
            return $ends !== false
                /* translators: 1: discount such as 30%, 2: price with the discount, 3: full price, 4: last day of the offer */
                ? sprintf(__('Renew now and save %1$s: %2$s instead of %3$s, until %4$s.', 'wp-statistics'), $saving, $now, $full, wp_date(get_option('date_format'), $ends))
                /* translators: 1: discount such as 30%, 2: price with the discount, 3: full price */
                : sprintf(__('Renew now and save %1$s: %2$s instead of %3$s.', 'wp-statistics'), $saving, $now, $full);
        }

        /* translators: %s: discount such as 30% */
        return sprintf(__('Renew now and save %s.', 'wp-statistics'), $saving);
    }

    /**
     * @param string|float $amount
     * @param string       $currency Three-letter code.
     *
     * @return string '' when the currency is unknown.
     */
    private static function money($amount, $currency)
    {
        $symbols = ['USD' => '$', 'EUR' => '€', 'GBP' => '£'];

        if ($currency === '') {
            return '';
        }

        return isset($symbols[$currency]) ? $symbols[$currency] . $amount : $amount . ' ' . $currency;
    }

    private static function enterKeyButton()
    {
        return [__('Enter a new key', 'wp-statistics'), admin_url('admin.php?page=wps_plugins_page&tab=add-license'), false];
    }

    private static function isPast($date)
    {
        $time = $date ? strtotime($date) : false;

        return $time !== false && $time < time();
    }
}
