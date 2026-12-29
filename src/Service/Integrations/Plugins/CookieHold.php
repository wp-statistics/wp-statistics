<?php

namespace WP_Statistics\Service\Integrations\Plugins;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

class CookieHold extends AbstractIntegration
{
    const PLUGIN_SLUG       = 'cookiehold';
    const PLUGIN_FILE       = 'cookiehold/cookiehold.php';
    const MIN_WP            = '6.9';
    const MIN_PHP           = '8.1';
    const MIN_PAUSE_VERSION = '1.1.0';

    /**
     * CookieHold's built-in importer sources keyed by plugin file, matching
     * `CookieHold\Import\OtherBanners::PLUGINS` + `SOURCES`.
     *
     * @var array
     */
    const IMPORTABLE_BANNERS = [
        'complianz-gdpr/complianz-gpdr.php'                 => ['source' => 'complianz', 'name' => 'Complianz'],
        'complianz-gdpr-premium/complianz-gpdr-premium.php' => ['source' => 'complianz', 'name' => 'Complianz'],
        'cookie-law-info/cookie-law-info.php'               => ['source' => 'cookieyes', 'name' => 'CookieYes'],
        'borlabs-cookie/borlabs-cookie.php'                 => ['source' => 'borlabs', 'name' => 'Borlabs Cookie'],
        'real-cookie-banner/index.php'                      => ['source' => 'realcookiebanner', 'name' => 'Real Cookie Banner'],
        'real-cookie-banner-pro/index.php'                  => ['source' => 'realcookiebanner', 'name' => 'Real Cookie Banner'],
    ];

    protected $key  = 'cookiehold';
    protected $path = self::PLUGIN_FILE;

    /**
     * Returns the name of the integration.
     *
     * @return string
     */
    public function getName()
    {
        return esc_html__('CookieHold', 'wp-statistics');
    }

    /**
     * Whether the CookieHold plugin file is active, even if paused on old WP/PHP or during setup.
     *
     * @return bool
     */
    public function isActive()
    {
        return self::isPluginFileActive($this->getPath());
    }

    /**
     * Whether CookieHold actually booted on this request. On WP < 6.9 or PHP < 8.1
     * CookieHold pauses itself with an admin notice and never loads its runtime or
     * `cookiehold_has_consent()`.
     *
     * @return bool
     */
    public function isBooted()
    {
        return function_exists('cookiehold_has_consent') || did_action('cookiehold_loaded') > 0;
    }

    /**
     * Whether CookieHold's first-run setup has completed (`cookiehold_setup`).
     *
     * @return bool
     */
    public function isSetupDone()
    {
        $setup = get_option('cookiehold_setup', []);
        if (!is_array($setup)) {
            return false;
        }

        $via = isset($setup['via']) ? $setup['via'] : null;

        return isset($setup['done']) && $setup['done'] === true && $via !== 'exited';
    }

    /**
     * Whether activating CookieHold will mark setup complete via
     * `CookieHold\Admin\SetupState::adoptSetUpSite()` (legacy `cookiehold_design`
     * or non-empty `cookiehold_services` stored without `cookiehold_setup`).
     *
     * @return bool
     */
    public function willAdoptSetupOnActivation()
    {
        if (get_option('cookiehold_setup', null) !== null) {
            return false;
        }

        $services = get_option('cookiehold_services', []);

        return (is_array($services) && !empty($services))
            || get_option('cookiehold_design', null) !== null;
    }

    /**
     * Whether CookieHold is staying quiet on visitor pages while the owner migrates
     * from another active banner plugin (`cookiehold_is_paused()` /
     * `CookieHold\Import\OtherBanners::heldForSetup()`).
     *
     * @return bool
     */
    public function isHeldForSetup()
    {
        if (!$this->isActive() || !$this->isBooted()) {
            return false;
        }

        $paused = $this->queryCookieHoldPaused();
        if ($paused !== null) {
            return $paused;
        }

        $version = $this->getInstalledVersion();
        if ($version !== null && version_compare($version, self::MIN_PAUSE_VERSION, '<')) {
            return false;
        }

        return !$this->isSetupDone() && self::activeImportableBanner() !== null;
    }

    /**
     * Returns the installed CookieHold plugin version when readable (from the
     * runtime constant or plugin header), or null when unavailable.
     *
     * @return string|null
     */
    public function getInstalledVersion()
    {
        if (defined('COOKIEHOLD_VERSION') && is_string(COOKIEHOLD_VERSION) && COOKIEHOLD_VERSION !== '') {
            return COOKIEHOLD_VERSION;
        }

        if (defined('WP_PLUGIN_DIR') && function_exists('get_file_data')) {
            $pluginFile = WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE;
            if (is_file($pluginFile)) {
                $data = get_file_data($pluginFile, ['Version' => 'Version']);
                if (!empty($data['Version']) && is_string($data['Version'])) {
                    return trim($data['Version']);
                }
            }
        }

        return null;
    }

    /**
     * Whether the installed CookieHold version supports migration pausing
     * (`cookiehold_is_paused()` or CookieHold 1.1.0+ `OtherBanners::heldForSetup()`).
     *
     * @return bool
     */
    public function supportsMigrationPause()
    {
        if (function_exists('cookiehold_is_paused')) {
            return true;
        }

        $version = $this->getInstalledVersion();

        return $version !== null && version_compare($version, self::MIN_PAUSE_VERSION, '>=');
    }

    /**
     * Queries CookieHold's promised pause helper when available, or returns null
     * so older CookieHold versions fall back to reading CookieHold's setup option.
     *
     * @return bool|null
     */
    protected function queryCookieHoldPaused()
    {
        if (function_exists('cookiehold_is_paused')) {
            return (bool) cookiehold_is_paused();
        }

        return null;
    }

    /**
     * Connected when CookieHold is active, booted (not paused on old WP/PHP), and
     * serving visitors (not paused for migration alongside another banner).
     *
     * @return bool
     */
    public function isAvailable()
    {
        return $this->isActive() && $this->isBooted() && !$this->isHeldForSetup();
    }

    /**
     * Selectable only when CookieHold is active, booted, and serving visitors.
     *
     * @return bool
     */
    public function isSelectable()
    {
        return $this->isAvailable();
    }

    /**
     * Show detection notice only when CookieHold is active, booted, and serving visitors.
     *
     * @return bool
     */
    public function showNotice()
    {
        return $this->isAvailable();
    }

    /**
     * Returns a warning when CookieHold is selected but cannot read consent right now.
     *
     * @return string
     */
    public function getConfigurationWarning()
    {
        if ($this->isAvailable()) {
            return '';
        }

        if ($this->isActive() && !$this->isBooted()) {
            return esc_html__('Consent integration is set to CookieHold, but CookieHold requires WordPress 6.9 or newer and PHP 8.1 or newer. WP Statistics records visits anonymously until it works again or you change the setting.', 'wp-statistics');
        }

        if ($this->isHeldForSetup()) {
            return esc_html__('Consent integration is set to CookieHold, but CookieHold is paused while you finish importing from another cookie banner. WP Statistics records visits anonymously until CookieHold finishes setup or you change the setting.', 'wp-statistics');
        }

        return parent::getConfigurationWarning();
    }

    /**
     * CookieHold needs no registration hook.
     *
     * @return void
     */
    public function register()
    {
    }

    /**
     * Checks visitor consent for statistics via CookieHold's promised PHP function (ADR 0068).
     *
     * @return bool
     */
    public function hasConsent()
    {
        if (function_exists('cookiehold_has_consent')) {
            return (bool) cookiehold_has_consent('statistics');
        }

        return false;
    }

    /**
     * CookieHold's head guard runs inline before enqueued scripts and our tracker
     * listens for its promised JS API/events, so no handle dependency is needed.
     *
     * @return array
     */
    public function getJsHandles()
    {
        return [];
    }

    /**
     * Whether this WordPress + PHP environment meets CookieHold's hard floor.
     *
     * @param string|null $wpVersion
     * @param string|null $phpVersion
     * @return bool
     */
    public static function meetsRequirements($wpVersion = null, $phpVersion = null)
    {
        $wp  = $wpVersion !== null ? (string) $wpVersion : (string) get_bloginfo('version');
        $php = $phpVersion !== null ? (string) $phpVersion : PHP_VERSION;

        return version_compare($wp, self::MIN_WP, '>=') && version_compare($php, self::MIN_PHP, '>=');
    }

    /**
     * The first active consent banner plugin that CookieHold can import directly,
     * or null when none of those four is active.
     *
     * @return array|null
     */
    public static function activeImportableBanner()
    {
        foreach (self::IMPORTABLE_BANNERS as $file => $meta) {
            if (self::isPluginFileActive($file)) {
                return [
                    'file'   => $file,
                    'source' => $meta['source'],
                    'name'   => $meta['name'],
                ];
            }
        }

        return null;
    }

    /**
     * Checks whether a plugin file is active on single site or multisite without
     * requiring wp-admin/includes/plugin.php to be loaded on frontend requests.
     *
     * @param string $pluginPath
     * @return bool
     */
    public static function isPluginFileActive($pluginPath)
    {
        if (!is_string($pluginPath) || $pluginPath === '') {
            return false;
        }

        if (function_exists('is_plugin_active')) {
            return is_plugin_active($pluginPath);
        }

        $active = (array) get_option('active_plugins', []);
        if (in_array($pluginPath, $active, true)) {
            return true;
        }

        if (is_multisite()) {
            $network = (array) get_site_option('active_sitewide_plugins', []);
            return isset($network[$pluginPath]);
        }

        return false;
    }
}
