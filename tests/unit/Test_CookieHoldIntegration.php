<?php

namespace WP_Statistics\Tests\Integrations;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use Exception;
use WP_STATISTICS\Option;
use WP_Statistics\Service\Admin\PrivacyAudit\Audits\RecommendConsent;
use WP_Statistics\Service\Integrations\ConsentOnlyTracking;
use WP_Statistics\Service\Integrations\CookieHoldInstaller;
use WP_Statistics\Service\Integrations\IntegrationHelper;
use WP_Statistics\Service\Integrations\Plugins\CookieHold;
use WP_Statistics\Service\Integrations\Plugins\WpConsentApi;
use WP_UnitTestCase;

if (!function_exists('cookiehold_has_consent')) {
    eval('function cookiehold_has_consent($category) { return $category === "statistics" && !empty($GLOBALS["wp_statistics_test_cookiehold_consent"]); }'); // phpcs:ignore Squiz.PHP.Eval.Discouraged
}

class Test_CookieHoldInstallerDouble extends CookieHoldInstaller
{
    public $meetsReqs         = true;
    public $installed         = false;
    public $canInstall        = true;
    public $canActivate       = true;
    public $installCalls      = 0;
    public $activateCalls     = 0;
    public $connectCalls      = 0;
    public $providerOverride  = null;
    public $activeFiles       = [];
    public $bootedAfterActive = true;
    public $installedVersion  = '1.1.0';
    public $downloadedVersion = '1.1.0';

    protected function meetsRequirements()
    {
        return $this->meetsReqs;
    }

    protected function isInstalled()
    {
        return $this->installed || $this->isPluginFileActive(CookieHold::PLUGIN_FILE);
    }

    protected function canInstallPlugins()
    {
        return $this->canInstall;
    }

    protected function canActivatePlugins()
    {
        return $this->canActivate;
    }

    protected function isPluginFileActive($pluginPath)
    {
        return in_array($pluginPath, $this->activeFiles, true);
    }

    protected function detectImportableBanner()
    {
        foreach (CookieHold::IMPORTABLE_BANNERS as $file => $meta) {
            if ($this->isPluginFileActive($file)) {
                return [
                    'file'   => $file,
                    'source' => $meta['source'],
                    'name'   => $meta['name'],
                ];
            }
        }

        return null;
    }

    protected function createProvider()
    {
        if ($this->providerOverride instanceof CookieHold) {
            return $this->providerOverride;
        }

        $activeFiles      = $this->activeFiles;
        $booted           = $this->bootedAfterActive;
        $installedVersion = $this->installed ? $this->installedVersion : null;

        return new class($activeFiles, $booted, $installedVersion) extends CookieHold {
            private $files;
            private $booted;
            private $version;

            public function __construct($files, $booted, $version)
            {
                $this->files   = $files;
                $this->booted  = $booted;
                $this->version = $version;
            }

            public function getInstalledVersion()
            {
                return $this->version;
            }

            public function isActive()
            {
                return in_array(self::PLUGIN_FILE, $this->files, true);
            }

            public function isBooted()
            {
                return $this->booted;
            }

            public function isHeldForSetup()
            {
                if (!$this->isActive() || !$this->isBooted()) {
                    return false;
                }

                if ($this->isSetupDone()) {
                    return false;
                }

                foreach (self::IMPORTABLE_BANNERS as $file => $meta) {
                    if (in_array($file, $this->files, true)) {
                        return true;
                    }
                }

                return false;
            }
        };
    }

    protected function createWpConsentApi()
    {
        $activeFiles = $this->activeFiles;

        return new class($activeFiles) extends WpConsentApi {
            private $files;

            public function __construct($files)
            {
                $this->files = $files;
            }

            public function isActive()
            {
                return in_array($this->getPath(), $this->files, true);
            }

            public function getCompatiblePlugins()
            {
                return [];
            }
        };
    }

    protected function installFromWordPressOrg()
    {
        $this->installCalls++;
        $this->installed        = true;
        $this->installedVersion = $this->downloadedVersion;
    }

    protected function activatePlugin()
    {
        $this->activateCalls++;
        if (!in_array(CookieHold::PLUGIN_FILE, $this->activeFiles, true)) {
            $this->activeFiles[] = CookieHold::PLUGIN_FILE;
        }
    }

    protected function enableConsentIntegration()
    {
        $this->connectCalls++;
        parent::enableConsentIntegration();
    }
}

class Test_CookieHoldIntegration extends WP_UnitTestCase
{
    const COOKIEHOLD  = 'cookiehold/cookiehold.php';
    const COMPLIANZ   = 'complianz-gdpr/complianz-gpdr.php';
    const COOKIEBOT   = 'cookiebot/cookiebot.php';
    const CONSENT_API = 'wp-consent-api/wp-consent-api.php';

    private $previousPlugins;
    private $previousOptions;
    private $adminUserId;

    public function setUp(): void
    {
        parent::setUp();
        $this->previousPlugins = get_option('active_plugins', []);
        $this->previousOptions = Option::getOptions();
        $this->adminUserId     = self::factory()->user->create(['role' => 'administrator']);

        delete_option('cookiehold_setup');
        delete_option('cookiehold_design');
        delete_option('cookiehold_services');
        unset($GLOBALS['wp_statistics_test_cookiehold_consent']);
        Option::update('consent_integration', '');
        Option::update('display_notifications', true);
        wp_set_current_user($this->adminUserId);
    }

    public function tearDown(): void
    {
        delete_option('cookiehold_setup');
        delete_option('cookiehold_design');
        delete_option('cookiehold_services');
        delete_user_meta($this->adminUserId, CookieHoldInstaller::DISMISSED_META);
        unset($GLOBALS['wp_statistics_test_cookiehold_consent']);
        remove_all_filters('wp_get_consent_type');
        remove_all_filters('wp_consent_api_registered_' . self::COOKIEHOLD);
        remove_all_filters('wp_statistics_hide_addon_prompts');
        remove_all_filters('wp_statistics_show_cookiehold_promo');
        update_option('active_plugins', $this->previousPlugins);
        Option::save_options($this->previousOptions);
        wp_set_current_user(0);

        parent::tearDown();
    }

    public function test_cookiehold_is_registered_in_integration_helper()
    {
        $integration = IntegrationHelper::getIntegration('cookiehold');

        $this->assertInstanceOf(CookieHold::class, $integration);
        $this->assertSame('CookieHold', $integration->getName());
        $this->assertSame([], $integration->getJsHandles());
    }

    public function test_has_consent_reads_cookiehold_has_consent()
    {
        $integration = new CookieHold();

        $GLOBALS['wp_statistics_test_cookiehold_consent'] = false;
        $this->assertFalse($integration->hasConsent());

        $GLOBALS['wp_statistics_test_cookiehold_consent'] = true;
        $this->assertTrue($integration->hasConsent());
    }

    public function test_requirements_enforce_wp_69_and_php_81()
    {
        $this->assertTrue(CookieHold::meetsRequirements('6.9', '8.1.0'));
        $this->assertTrue(CookieHold::meetsRequirements('7.2', '8.5.4'));
        $this->assertFalse(CookieHold::meetsRequirements('6.8.3', '8.3.0'));
        $this->assertFalse(CookieHold::meetsRequirements('6.9', '8.0.30'));
    }

    public function test_available_when_active_booted_and_not_held_for_setup()
    {
        update_option('active_plugins', [self::COOKIEHOLD]);

        $integration = new CookieHold();

        $this->assertTrue($integration->isActive());
        $this->assertTrue($integration->isBooted());
        $this->assertFalse($integration->isHeldForSetup());
        $this->assertTrue($integration->isAvailable());
        $this->assertTrue($integration->isSelectable());
        $this->assertTrue($integration->showNotice());
        $this->assertSame('', $integration->getConfigurationWarning());
    }

    public function test_held_for_setup_beside_importable_banner_stays_unavailable_and_hidden()
    {
        update_option('active_plugins', [self::COOKIEHOLD, self::COMPLIANZ]);

        $integration = new CookieHold();

        $this->assertTrue($integration->isHeldForSetup());
        $this->assertFalse($integration->isAvailable());
        $this->assertFalse($integration->isSelectable());
        $this->assertFalse($integration->showNotice());
        $this->assertStringContainsString('paused while you finish importing', $integration->getConfigurationWarning());
    }

    public function test_completed_setup_is_not_held_beside_importable_banner()
    {
        update_option('active_plugins', [self::COOKIEHOLD, self::COMPLIANZ]);
        update_option('cookiehold_setup', ['done' => true, 'via' => 'import']);

        $integration = new CookieHold();

        $this->assertTrue($integration->isSetupDone());
        $this->assertFalse($integration->isHeldForSetup());
        $this->assertTrue($integration->isAvailable());
    }

    public function test_held_for_setup_defers_to_cookiehold_is_paused_helper_when_available()
    {
        update_option('active_plugins', [self::COOKIEHOLD, self::COOKIEBOT]);

        $paused = new class extends CookieHold {
            protected function queryCookieHoldPaused()
            {
                return true;
            }
        };

        $this->assertTrue($paused->isHeldForSetup());
        $this->assertFalse($paused->isAvailable());
        $this->assertStringContainsString('paused while you finish importing', $paused->getConfigurationWarning());

        update_option('active_plugins', [self::COOKIEHOLD, self::COMPLIANZ]);

        $live = new class extends CookieHold {
            protected function queryCookieHoldPaused()
            {
                return false;
            }
        };

        $this->assertFalse($live->isHeldForSetup());
        $this->assertTrue($live->isAvailable());
    }

    public function test_exited_setup_is_not_treated_as_done()
    {
        update_option('cookiehold_setup', ['done' => true, 'via' => 'exited']);

        $this->assertFalse((new CookieHold())->isSetupDone());
    }

    public function test_will_adopt_setup_on_activation_detects_legacy_options()
    {
        $integration = new CookieHold();
        $this->assertFalse($integration->willAdoptSetupOnActivation());

        update_option('cookiehold_design', ['theme' => 'light']);
        $this->assertTrue($integration->willAdoptSetupOnActivation());

        update_option('cookiehold_setup', ['done' => false]);
        $this->assertFalse($integration->willAdoptSetupOnActivation());
    }

    public function test_wp_consent_api_ignores_cookiehold_while_held_for_setup()
    {
        update_option('active_plugins', [self::CONSENT_API, self::COOKIEHOLD, self::COMPLIANZ]);
        add_filter('wp_consent_api_registered_' . self::COOKIEHOLD, '__return_true');
        add_filter('wp_get_consent_type', function () {
            return 'optin';
        });

        $compatible = (new WpConsentApi())->getCompatiblePlugins();

        $this->assertArrayNotHasKey(self::COOKIEHOLD, $compatible);
        $this->assertArrayHasKey(self::COMPLIANZ, $compatible);
    }

    public function test_detection_notice_shows_for_available_cookiehold()
    {
        update_option('active_plugins', [self::COOKIEHOLD]);
        Option::update('consent_integration', '');

        $notices = IntegrationHelper::getDetectionNotice();
        $keys    = array_column($notices, 'key');

        $this->assertContains('cookiehold', $keys);
    }

    public function test_consent_only_tracking_and_privacy_audit_support_cookiehold()
    {
        update_option('active_plugins', [self::COOKIEHOLD]);
        Option::update('hash_ips', true);
        Option::update('anonymize_ips', true);
        Option::update('store_ua', false);
        Option::update('visitors_log', false);
        Option::update('consent_integration', 'cookiehold');

        $info = ConsentOnlyTracking::getInfo();
        $this->assertNotNull($info);
        $this->assertSame('CookieHold', $info['plugin']);
        $this->assertSame('recommended', RecommendConsent::getStatus());
        $this->assertTrue(RecommendConsent::isAskingVisitors());
    }

    public function test_download_url_validation_enforces_wordpress_org_https()
    {
        $this->assertTrue(CookieHoldInstaller::isWordPressOrgDownloadUrl('https://downloads.wordpress.org/plugin/cookiehold.1.0.0.zip'));
        $this->assertFalse(CookieHoldInstaller::isWordPressOrgDownloadUrl('http://downloads.wordpress.org/plugin/cookiehold.1.0.0.zip'));
        $this->assertFalse(CookieHoldInstaller::isWordPressOrgDownloadUrl('https://downloads.wordpress.org.evil.example/cookiehold.zip'));
        $this->assertFalse(CookieHoldInstaller::isWordPressOrgDownloadUrl('https://cookiehold.com/cookiehold.zip'));
        $this->assertFalse(CookieHoldInstaller::isWordPressOrgDownloadUrl(''));
    }

    public function test_installer_connects_automatically_when_no_other_banner_is_active()
    {
        $installer = new Test_CookieHoldInstallerDouble();

        $result = $installer->installAndConnect();

        $this->assertSame('connected', $result['outcome']);
        $this->assertSame(1, $installer->installCalls);
        $this->assertSame(1, $installer->activateCalls);
        $this->assertSame(1, $installer->connectCalls);
        $this->assertSame('cookiehold', Option::get('consent_integration'));
    }

    public function test_installer_activates_in_paused_import_mode_beside_importable_banner()
    {
        $installer              = new Test_CookieHoldInstallerDouble();
        $installer->activeFiles = [self::COMPLIANZ];
        Option::update('consent_integration', 'wp_consent_api');

        $result = $installer->installAndConnect();

        $this->assertSame('ready_to_import', $result['outcome']);
        $this->assertStringContainsString('#setup/import/complianz/dashboard', $result['setup_url']);
        $this->assertSame(1, $installer->installCalls);
        $this->assertSame(1, $installer->activateCalls);
        $this->assertSame(0, $installer->connectCalls);
        $this->assertSame('wp_consent_api', Option::get('consent_integration'));
    }

    public function test_installer_never_activates_beside_non_importable_banner()
    {
        $installer              = new Test_CookieHoldInstallerDouble();
        $installer->activeFiles = [self::COOKIEBOT];

        $result = $installer->installAndConnect();

        $this->assertSame('installed_only', $result['outcome']);
        $this->assertStringContainsString('Cookiebot', $result['message']);
        $this->assertSame(1, $installer->installCalls);
        $this->assertSame(0, $installer->activateCalls);
        $this->assertSame(0, $installer->connectCalls);
    }

    public function test_installer_never_activates_beside_importable_banner_when_setup_already_done()
    {
        update_option('cookiehold_setup', ['done' => true, 'via' => 'wizard']);
        $installer              = new Test_CookieHoldInstallerDouble();
        $installer->activeFiles = [self::COMPLIANZ];

        $result = $installer->installAndConnect();

        $this->assertSame('installed_only', $result['outcome']);
        $this->assertSame(1, $installer->installCalls);
        $this->assertSame(0, $installer->activateCalls);
    }

    public function test_installer_never_activates_when_multiple_banners_are_active()
    {
        $installer              = new Test_CookieHoldInstallerDouble();
        $installer->activeFiles = [self::COMPLIANZ, self::COOKIEBOT];

        $result = $installer->installAndConnect();

        $this->assertSame('installed_only', $result['outcome']);
        $this->assertSame(1, $installer->installCalls);
        $this->assertSame(0, $installer->activateCalls);
    }

    public function test_installer_refuses_when_requirements_or_permissions_are_missing()
    {
        $installer            = new Test_CookieHoldInstallerDouble();
        $installer->meetsReqs = false;

        try {
            $installer->installAndConnect();
            $this->fail('Expected exception when requirements are not met.');
        } catch (Exception $e) {
            $this->assertStringContainsString('WordPress 6.9', $e->getMessage());
        }

        $installer             = new Test_CookieHoldInstallerDouble();
        $installer->canInstall = false;

        try {
            $installer->installAndConnect();
            $this->fail('Expected exception when install_plugins capability is missing.');
        } catch (Exception $e) {
            $this->assertStringContainsString('permission to install plugins', $e->getMessage());
        }
    }

    public function test_promo_gate_respects_white_label_notifications_and_dismissal()
    {
        $installer = new Test_CookieHoldInstallerDouble();

        $this->assertTrue($installer->shouldShowPromo());

        add_filter('wp_statistics_hide_addon_prompts', '__return_true');
        $this->assertFalse($installer->shouldShowPromo());
        remove_all_filters('wp_statistics_hide_addon_prompts');

        Option::update('display_notifications', false);
        $this->assertFalse($installer->shouldShowPromo());
        Option::update('display_notifications', true);

        $installer->dismissPromo();
        $this->assertTrue($installer->isDismissed());
        $this->assertFalse($installer->shouldShowPromo());
    }

    public function test_paused_for_setup_via_helper_renders_finish_setup_and_never_reinstalls()
    {
        $promo = [
            'eligible'                   => true,
            'status'                     => 'paused_for_setup',
            'setup_done'                 => false,
            'can_install'                => true,
            'can_activate'               => true,
            'has_other_banner'           => true,
            'can_activate_beside_banner' => false,
            'import_source'              => null,
            'active_banner_name'         => 'Cookiebot',
            'dismissed'                  => false,
            'setup_url'                  => admin_url('admin.php?page=cookiehold#setup'),
            'plugins_url'                => admin_url('plugins.php'),
            'learn_more_url'             => CookieHoldInstaller::LEARN_MORE_URL,
            'wp_org_url'                 => CookieHoldInstaller::WP_ORG_URL,
        ];

        ob_start();
        include WP_STATISTICS_DIR . 'views/components/cookiehold-promo-card.php';
        $html = ob_get_clean();

        $this->assertStringContainsString('Finish CookieHold setup', $html);
        $this->assertStringNotContainsString('View CookieHold on WordPress.org', $html);
        $this->assertStringNotContainsString('wps-cookiehold-install-modal', $html);
    }

    public function test_installer_returns_ready_to_import_when_cookiehold_pauses_itself_on_activation()
    {
        $installer = new Test_CookieHoldInstallerDouble();
        $installer->providerOverride = new class extends CookieHold {
            public function isActive()
            {
                return true;
            }

            public function isBooted()
            {
                return true;
            }

            public function isHeldForSetup()
            {
                return true;
            }
        };

        $result = $installer->installAndConnect();

        $this->assertSame('ready_to_import', $result['outcome']);
        $this->assertSame(0, $installer->connectCalls);
        $this->assertSame('', Option::get('consent_integration'));
    }

    public function test_cookiehold_100_is_not_treated_as_held_for_setup()
    {
        update_option('active_plugins', [self::COOKIEHOLD, self::COMPLIANZ]);

        $v100 = new class extends CookieHold {
            public function getInstalledVersion()
            {
                return '1.0.0';
            }
        };

        $this->assertFalse($v100->supportsMigrationPause());
        $this->assertFalse($v100->isHeldForSetup());
        $this->assertTrue($v100->isAvailable());

        $v110 = new class extends CookieHold {
            public function getInstalledVersion()
            {
                return '1.1.0';
            }
        };

        $this->assertTrue($v110->supportsMigrationPause());
        $this->assertTrue($v110->isHeldForSetup());
        $this->assertFalse($v110->isAvailable());
    }

    public function test_installer_does_not_activate_existing_cookiehold_100_beside_importable_banner()
    {
        $installer                   = new Test_CookieHoldInstallerDouble();
        $installer->installed        = true;
        $installer->installedVersion = '1.0.0';
        $installer->activeFiles      = [self::COMPLIANZ];

        $promo = $installer->getPromoState();
        $this->assertSame('inactive', $promo['status']);
        $this->assertFalse($promo['can_activate_beside_banner']);

        $result = $installer->installAndConnect();
        $this->assertSame('installed_only', $result['outcome']);
        $this->assertSame(0, $installer->installCalls);
        $this->assertSame(0, $installer->activateCalls);
        $this->assertSame(0, $installer->connectCalls);
    }

    public function test_installer_activates_existing_cookiehold_110_beside_importable_banner()
    {
        $installer                   = new Test_CookieHoldInstallerDouble();
        $installer->installed        = true;
        $installer->installedVersion = '1.1.0';
        $installer->activeFiles      = [self::COMPLIANZ];

        $promo = $installer->getPromoState();
        $this->assertSame('inactive', $promo['status']);
        $this->assertTrue($promo['can_activate_beside_banner']);

        $result = $installer->installAndConnect();
        $this->assertSame('ready_to_import', $result['outcome']);
        $this->assertSame(0, $installer->installCalls);
        $this->assertSame(1, $installer->activateCalls);
        $this->assertSame(0, $installer->connectCalls);
    }

    public function test_installer_skips_activation_when_downloaded_package_lacks_pause_support()
    {
        $installer                    = new Test_CookieHoldInstallerDouble();
        $installer->installed         = false;
        $installer->downloadedVersion = '1.0.0';
        $installer->activeFiles       = [self::COMPLIANZ];

        $result = $installer->installAndConnect();
        $this->assertSame('installed_only', $result['outcome']);
        $this->assertSame(1, $installer->installCalls);
        $this->assertSame(0, $installer->activateCalls);
        $this->assertSame(0, $installer->connectCalls);
    }
}
