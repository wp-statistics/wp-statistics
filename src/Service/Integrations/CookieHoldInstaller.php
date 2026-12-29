<?php

namespace WP_Statistics\Service\Integrations;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use Exception;
use WP_STATISTICS\Option;
use WP_STATISTICS\User;
use WP_Statistics\Service\Admin\LicenseManagement\LicenseHelper;
use WP_Statistics\Service\Integrations\Plugins\CookieHold;
use WP_Statistics\Service\Integrations\Plugins\WpConsentApi;

/**
 * Contextual CookieHold status, one-click WordPress.org install/activate flow,
 * and per-user dismissal state for switching from another consent plugin.
 *
 * Security & safety invariants:
 * - Only installs/activates the hard-coded `cookiehold` plugin slug.
 * - Enforces CookieHold's hard floor (WordPress 6.9+, PHP 8.1+).
 * - Enforces WordPress.org Guideline 8 (`https://downloads.wordpress.org`).
 * - Enforces `install_plugins` + `wp_is_file_mod_allowed('install_plugins')` and
 *   `activate_plugins` independently of WP Statistics' `manage` capability.
 * - When another non-importable consent banner is active (e.g. Cookiebot), installs
 *   without activating so visitors never see two banners.
 * - When one of CookieHold's four importable banners is active (Complianz, CookieYes,
 *   Borlabs Cookie, Real Cookie Banner) and no other competing banner is active,
 *   activates CookieHold (which stays paused via `OtherBanners::heldForSetup()`)
 *   without changing `consent_integration`.
 * - When no other consent banner is active, activates CookieHold and sets
 *   `consent_integration` to `cookiehold` in one step.
 */
class CookieHoldInstaller
{
    /** User meta: blog IDs where this user dismissed the CookieHold card. */
    const DISMISSED_META = 'wp_statistics_cookiehold_promo_dismissed';

    const LEARN_MORE_URL = 'https://cookiehold.com/?utm_source=wp-statistics&utm_medium=plugin&utm_campaign=privacy-settings';
    const WP_ORG_URL     = 'https://wordpress.org/plugins/cookiehold/';

    /**
     * Popular WordPress consent banner plugins checked directly so CookieHold
     * never activates live beside another banner even when WP Consent API is off.
     *
     * @var array
     */
    const OTHER_KNOWN_BANNERS = [
        'beautiful-and-responsive-cookie-consent/nsc_bar-cookie-consent.php'  => 'Beautiful Cookie Consent Banner',
        'cookiebot/cookiebot.php'                                             => 'Cookiebot',
        'cookiehub/cookiehub.php'                                             => 'CookieHub',
        'gdpr-cookie-compliance/moove-gdpr.php'                               => 'GDPR Cookie Compliance',
        'pressidium-cookie-consent/pressidium-cookie-consent.php'             => 'Pressidium Cookie Consent',
        'conzent/conzent.php'                                                 => 'Conzent',
        'consent-studio-wordpress-plugin-stable/plugin.php'                   => 'Consent Studio',
        'webtoffee-gdpr-cookie-consent/webtoffee-gdpr-cookie-consent.php'     => 'GDPR Cookie Consent Plugin',
        'clickio-consent/clickioconsent.php'                                  => 'Clickio Consent',
        'consent-manager/consentmanager.php'                                  => 'consentmanager',
        'cookiefirst-gdpr-cookie-consent-banner/cookiefirst-plugin.php'       => 'CookieFirst',
        'trustarc-cookie-consent-manager/trustarc-cmp.php'                    => 'TrustArc Cookie Consent Manager',
        'iubenda-cookie-law-solution/iubenda_cookie_solution.php'             => 'iubenda Cookie Consent',
        'cookie-notice/cookie-notice.php'                                     => 'Cookie Notice',
        'gdpr-cookie-consent/gdpr-cookie-consent.php'                         => 'WP Cookie Consent',
        'uk-cookie-consent/uk-cookie-consent.php'                             => 'Termly',
        'wp-gdpr-compliance/wp-gdpr-compliance.php'                           => 'Cookie Information',
        'cookie-script-com/cookie-script.php'                                 => 'Cookie-Script',
        'osano/osano.php'                                                     => 'Osano',
        'axeptio-sdk-integration/axeptio-wordpress-plugin.php'                => 'Axeptio',
        'usercentrics-consent-management-platform/usercentrics-cmp.php'       => 'Usercentrics',
    ];

    /**
     * Whether promotional elements for CookieHold are allowed on this site.
     * Respects white-label, disabled add-on prompts, and notification preferences.
     *
     * @return bool
     */
    public function isPromoAllowed()
    {
        if (!User::Access('manage')) {
            return false;
        }

        if (LicenseHelper::areAddonPromptsHidden()) {
            return false;
        }

        if (!Option::get('display_notifications', false)) {
            return false;
        }

        /**
         * Filters whether contextual CookieHold suggestions may be shown.
         *
         * @param bool $allowed
         */
        return (bool) apply_filters('wp_statistics_show_cookiehold_promo', true);
    }

    /**
     * Whether the CookieHold promo card should render right now.
     *
     * @param array|null $state Optional precomputed state from getPromoState().
     * @return bool
     */
    public function shouldShowPromo($state = null)
    {
        if (!$this->isPromoAllowed()) {
            return false;
        }

        $promo = is_array($state) ? $state : $this->getPromoState();

        return !empty($promo['eligible']) && empty($promo['dismissed']);
    }

    /**
     * Build read-only promotion and setup metadata for Settings -> Privacy and Privacy Audit.
     *
     * @return array
     */
    public function getPromoState()
    {
        $meetsRequirements       = $this->meetsRequirements();
        $provider                = $this->createProvider();
        $status                  = $this->resolveStatus($provider);
        $setupDone               = $provider->isSetupDone();
        $importable              = $this->detectImportableBanner();
        $otherBanners            = $this->otherActiveBanners();
        $hasOtherBanner          = $importable !== null || !empty($otherBanners);
        $canActivateBesideBanner = $this->canSafelyPauseForImport($provider, $importable, $otherBanners);
        $importSource            = $importable !== null ? $importable['source'] : null;
        $activeBannerName        = $importable !== null
            ? $importable['name']
            : (!empty($otherBanners) ? implode(', ', array_values(array_unique($otherBanners))) : null);

        $setupUrl = $importSource !== null
            ? admin_url('admin.php?page=cookiehold#setup/import/' . $importSource . '/dashboard')
            : admin_url('admin.php?page=cookiehold#setup');

        $alreadyActiveNotPaused = $provider->isActive() && !$provider->isHeldForSetup();

        return [
            'eligible'                   => $meetsRequirements && $status !== 'active' && !$alreadyActiveNotPaused,
            'status'                     => $status,
            'setup_done'                 => $setupDone,
            'can_install'                => $this->canInstallPlugins(),
            'can_activate'               => $this->canActivatePlugins(),
            'has_other_banner'           => $hasOtherBanner,
            'can_activate_beside_banner' => $canActivateBesideBanner,
            'import_source'              => $importSource,
            'active_banner_name'         => $activeBannerName,
            'dismissed'                  => $this->isDismissed(),
            'setup_url'                  => $setupUrl,
            'plugins_url'                => admin_url('plugins.php'),
            'learn_more_url'             => self::LEARN_MORE_URL,
            'wp_org_url'                 => self::WP_ORG_URL,
        ];
    }

    /**
     * Install and/or activate CookieHold safely based on whether another consent banner is active.
     *
     * @return array
     * @throws Exception On requirement, permission, download, or activation failure.
     */
    public function installAndConnect()
    {
        if (!$this->meetsRequirements()) {
            throw new Exception(
                __('CookieHold requires WordPress 6.9 or newer and PHP 8.1 or newer.', 'wp-statistics')
            );
        }

        $provider         = $this->createProvider();
        $importable       = $this->detectImportableBanner();
        $otherBanners     = $this->otherActiveBanners();
        $hasOtherBanner   = $importable !== null || !empty($otherBanners);
        $activeBannerName = $importable !== null
            ? $importable['name']
            : (!empty($otherBanners) ? implode(', ', array_values(array_unique($otherBanners))) : '');

        $canPauseForImport = $this->canSafelyPauseForImport($provider, $importable, $otherBanners);
        $shouldActivate    = !$hasOtherBanner || $canPauseForImport;
        $shouldAutoConnect = !$hasOtherBanner;

        if (!$this->isInstalled()) {
            if (!$this->canInstallPlugins()) {
                throw new Exception(
                    __('You do not have permission to install plugins on this site.', 'wp-statistics')
                );
            }

            $this->installFromWordPressOrg();

            // Re-verify the downloaded package supports migration pausing before
            // activating it beside another active consent banner.
            if ($hasOtherBanner && $canPauseForImport && !$this->createProvider()->supportsMigrationPause()) {
                $canPauseForImport = false;
                $shouldActivate    = false;
            }
        }

        if ($shouldActivate && !$provider->isActive()) {
            if (!$this->canActivatePlugins()) {
                throw new Exception(
                    __('CookieHold was installed, but you do not have permission to activate plugins.', 'wp-statistics')
                );
            }

            $this->activatePlugin();
        }

        if ($shouldAutoConnect) {
            $activatedProvider = $this->createProvider();
            if ($activatedProvider->isHeldForSetup()) {
                return [
                    'outcome'   => 'ready_to_import',
                    'message'   => __('CookieHold is ready. Open CookieHold to finish importing your consent banner setup.', 'wp-statistics'),
                    'setup_url' => admin_url('admin.php?page=cookiehold#setup'),
                ];
            }

            if (!$activatedProvider->isAvailable()) {
                throw new Exception(
                    __('CookieHold was activated, but could not start on this site. Check the Plugins page for notices.', 'wp-statistics')
                );
            }

            $this->enableConsentIntegration();
        }

        if ($shouldAutoConnect) {
            return [
                'outcome'   => 'connected',
                'message'   => __('CookieHold is active and connected to WP Statistics.', 'wp-statistics'),
                'setup_url' => admin_url('admin.php?page=cookiehold#setup'),
            ];
        }

        if ($canPauseForImport && $importable !== null) {
            return [
                'outcome'   => 'ready_to_import',
                'message'   => sprintf(
                    /* translators: 1: active consent plugin name, e.g. "Complianz"; 2: active consent plugin name. */
                    __('CookieHold is ready. Open CookieHold to import your %1$s setup, then deactivate %2$s.', 'wp-statistics'),
                    $importable['name'],
                    $importable['name']
                ),
                'setup_url' => admin_url('admin.php?page=cookiehold#setup/import/' . $importable['source'] . '/dashboard'),
            ];
        }

        return [
            'outcome'   => 'installed_only',
            'message'   => sprintf(
                /* translators: %s: active consent plugin name(s), e.g. "Cookiebot". */
                __('CookieHold is installed. Deactivate %s on the Plugins page, then activate CookieHold.', 'wp-statistics'),
                $activeBannerName !== '' ? $activeBannerName : __('your current consent plugin', 'wp-statistics')
            ),
            'setup_url' => admin_url('plugins.php'),
        ];
    }

    /**
     * Dismiss the CookieHold card for the current user on the current site.
     *
     * @return void
     */
    public function dismissPromo()
    {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return;
        }

        $blogId    = (int) get_current_blog_id();
        $dismissed = $this->dismissedBlogs($userId);

        if (!in_array($blogId, $dismissed, true)) {
            $dismissed[] = $blogId;
            update_user_meta($userId, self::DISMISSED_META, $dismissed);
        }
    }

    /**
     * Whether the current user dismissed the CookieHold card on the current site.
     *
     * @return bool
     */
    public function isDismissed()
    {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return false;
        }

        return in_array((int) get_current_blog_id(), $this->dismissedBlogs($userId), true);
    }

    /**
     * @param int $userId
     * @return int[]
     */
    private function dismissedBlogs($userId)
    {
        $raw = get_user_meta($userId, self::DISMISSED_META, true);

        return is_array($raw) ? array_values(array_map('intval', $raw)) : [];
    }

    /**
     * @param CookieHold $provider
     * @return string 'not_installed'|'inactive'|'paused_for_setup'|'active'
     */
    private function resolveStatus(CookieHold $provider)
    {
        if ($provider->isAvailable()) {
            return 'active';
        }

        if ($provider->isHeldForSetup()) {
            return 'paused_for_setup';
        }

        return $this->isInstalled() ? 'inactive' : 'not_installed';
    }

    /**
     * CookieHold only pauses itself on visitor pages (`OtherBanners::heldForSetup()`)
     * when setup is NOT done AND one of its four importable banners is active.
     *
     * @param CookieHold $provider
     * @param array|null $importable
     * @param array      $otherBanners Canonical ID => display name.
     * @return bool
     */
    private function canSafelyPauseForImport(CookieHold $provider, $importable, array $otherBanners)
    {
        if ($importable === null || $provider->isSetupDone() || $provider->willAdoptSetupOnActivation()) {
            return false;
        }

        // An already-installed CookieHold copy is reused without upgrading; only
        // CookieHold 1.1.0+ implements migration pausing (OtherBanners::heldForSetup()).
        if ($this->isInstalled() && !$provider->supportsMigrationPause()) {
            return false;
        }

        $extraBanners = array_diff_key($otherBanners, [$importable['source'] => true]);

        return empty($extraBanners);
    }

    /**
     * Active consent banner plugins other than CookieHold itself, keyed by canonical
     * banner identity => display name.
     *
     * @return array
     */
    protected function otherActiveBanners()
    {
        $banners = [];

        // Check CookieHold's four importable banners directly (free & Pro).
        foreach (CookieHold::IMPORTABLE_BANNERS as $pluginFile => $meta) {
            if ($this->isPluginFileActive($pluginFile) && !isset($banners[$meta['source']])) {
                $banners[$meta['source']] = $meta['name'];
            }
        }

        // Check active WP Consent API registered banners (excluding CookieHold itself).
        $wpConsentApi = $this->createWpConsentApi();
        if ($wpConsentApi->isActive()) {
            foreach ($wpConsentApi->getCompatiblePlugins() as $pluginFile => $bannerName) {
                if ($pluginFile === CookieHold::PLUGIN_FILE) {
                    continue;
                }
                $id = isset(CookieHold::IMPORTABLE_BANNERS[$pluginFile])
                    ? CookieHold::IMPORTABLE_BANNERS[$pluginFile]['source']
                    : $pluginFile;
                if (!isset($banners[$id])) {
                    $banners[$id] = wp_specialchars_decode($bannerName, ENT_QUOTES);
                }
            }
        }

        /**
         * Filters additional known consent banner plugins (`plugin_file => display_name`)
         * that CookieHold should never auto-activate beside.
         *
         * @param array $knownBanners Plugin file => display name.
         */
        $knownBanners = apply_filters('wp_statistics_known_consent_banners', self::OTHER_KNOWN_BANNERS);
        if (is_array($knownBanners)) {
            foreach ($knownBanners as $pluginFile => $bannerName) {
                if (!is_string($pluginFile) || !is_string($bannerName)) {
                    continue;
                }
                if ($pluginFile === CookieHold::PLUGIN_FILE) {
                    continue;
                }
                if ($this->isPluginFileActive($pluginFile)) {
                    $id = isset(CookieHold::IMPORTABLE_BANNERS[$pluginFile])
                        ? CookieHold::IMPORTABLE_BANNERS[$pluginFile]['source']
                        : $pluginFile;
                    if (!isset($banners[$id])) {
                        $banners[$id] = wp_specialchars_decode($bannerName, ENT_QUOTES);
                    }
                }
            }
        }

        return $banners;
    }

    /**
     * @param string $pluginPath
     * @return bool
     */
    protected function isPluginFileActive($pluginPath)
    {
        return CookieHold::isPluginFileActive($pluginPath);
    }

    /**
     * @return CookieHold
     */
    protected function createProvider()
    {
        return new CookieHold();
    }

    /**
     * @return WpConsentApi
     */
    protected function createWpConsentApi()
    {
        return new WpConsentApi();
    }

    /**
     * @return bool
     */
    protected function meetsRequirements()
    {
        return CookieHold::meetsRequirements();
    }

    /**
     * @return array|null
     */
    protected function detectImportableBanner()
    {
        return CookieHold::activeImportableBanner();
    }

    /**
     * @return bool
     */
    protected function isInstalled()
    {
        if ($this->createProvider()->isActive()) {
            return true;
        }

        return defined('WP_PLUGIN_DIR') && is_file(WP_PLUGIN_DIR . '/' . CookieHold::PLUGIN_FILE);
    }

    /**
     * @return bool
     */
    protected function canInstallPlugins()
    {
        return current_user_can('install_plugins')
            && (!function_exists('wp_is_file_mod_allowed') || wp_is_file_mod_allowed('install_plugins'));
    }

    /**
     * @return bool
     */
    protected function canActivatePlugins()
    {
        return current_user_can('activate_plugins');
    }

    /**
     * Download and unpack CookieHold from WordPress.org (`slug: cookiehold`).
     *
     * @return void
     * @throws Exception When the WordPress.org lookup or installation fails.
     */
    protected function installFromWordPressOrg()
    {
        $obLevel = ob_get_level();
        ob_start();

        try {
            require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/plugin.php';

            $api = plugins_api('plugin_information', [
                'slug'   => CookieHold::PLUGIN_SLUG,
                'fields' => [
                    'sections'          => false,
                    'short_description' => false,
                    'banners'           => false,
                    'icons'             => false,
                ],
            ]);

            if (is_wp_error($api) || !is_object($api) || empty($api->download_link) || !is_string($api->download_link)) {
                throw new Exception(
                    __('Could not download CookieHold from WordPress.org. Install it from Plugins > Add New instead.', 'wp-statistics')
                );
            }

            if (!self::isWordPressOrgDownloadUrl($api->download_link)) {
                throw new Exception(
                    __('Refused to install CookieHold because the download link did not point to WordPress.org.', 'wp-statistics')
                );
            }

            $skin     = new \WP_Ajax_Upgrader_Skin();
            $upgrader = new \Plugin_Upgrader($skin);
            $result   = $upgrader->install($api->download_link);

            if (is_wp_error($result)) {
                throw new Exception($result->get_error_message());
            }

            if ($result !== true) {
                $errors  = $skin->get_errors();
                $message = $errors->has_errors()
                    ? $errors->get_error_message()
                    : __('Could not install CookieHold. Check filesystem permissions or install it from Plugins > Add New.', 'wp-statistics');

                throw new Exception($message);
            }

            wp_clean_plugins_cache(false);
        } finally {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
        }
    }

    /**
     * Activate the installed CookieHold plugin.
     *
     * @return void
     * @throws Exception When WordPress refuses activation.
     */
    protected function activatePlugin()
    {
        $obLevel = ob_get_level();
        ob_start();

        try {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';

            $activated = activate_plugin(CookieHold::PLUGIN_FILE);
            if (is_wp_error($activated)) {
                throw new Exception($activated->get_error_message());
            }
        } finally {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
        }
    }

    /**
     * Select CookieHold as the active Consent Plugin Integration.
     *
     * @return void
     */
    protected function enableConsentIntegration()
    {
        Option::update('consent_integration', CookieHold::PLUGIN_SLUG);
    }

    /**
     * Enforce WordPress.org Guideline 8: only download packages served over HTTPS
     * from downloads.wordpress.org.
     *
     * @param string $url
     * @return bool
     */
    public static function isWordPressOrgDownloadUrl($url)
    {
        if (!is_string($url) || $url === '') {
            return false;
        }

        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        $host   = wp_parse_url($url, PHP_URL_HOST);

        return is_string($scheme)
            && strtolower($scheme) === 'https'
            && is_string($host)
            && strtolower($host) === 'downloads.wordpress.org';
    }
}
