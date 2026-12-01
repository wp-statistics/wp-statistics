<?php
/**
 * "Top sites" card on Referrals > Overview: the top sites that sent visitors, with an
 * All / Search / Social switch (no reload: the three lists are on the page). Paid rows
 * (Google Ads, Facebook Ads) stay apart and say "(Ads)"; l.facebook.com counts as facebook.com.
 *
 * Args:
 *  - data (array) ReferralsDataProvider::getTopSites() output: ['all' => rows, 'search' => rows, 'social' => rows].
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;
use WP_Statistics\Decorators\ReferralDecorator;
use WP_STATISTICS\Menus;

$data = isset($data) && is_array($data) ? $data : [];

$groups = [
    'all'    => ['label' => __('All', 'wp-statistics'), 'href' => Menus::admin_url('referrals', ['tab' => 'referrers']), 'link' => __('All sites', 'wp-statistics')],
    'search' => ['label' => __('Search', 'wp-statistics'), 'href' => Menus::admin_url('referrals', ['tab' => 'search-engines']), 'link' => __('All search engines', 'wp-statistics')],
    'social' => ['label' => __('Social', 'wp-statistics'), 'href' => Menus::admin_url('referrals', ['tab' => 'social-media']), 'link' => __('All social sites', 'wp-statistics')],
];

ob_start();
?>
<div class="wps-channel-switch wps-top-sites__switch" role="tablist" aria-label="<?php esc_attr_e('Type of site', 'wp-statistics'); ?>">
    <?php foreach ($groups as $key => $group) : ?>
        <button type="button" role="tab" class="wps-channel-switch__item<?php echo $key === 'all' ? ' is-current' : ''; ?>" aria-selected="<?php echo $key === 'all' ? 'true' : 'false'; ?>" aria-controls="wps-top-sites-<?php echo esc_attr($key); ?>" data-href="<?php echo esc_url($group['href']); ?>" data-link="<?php echo esc_attr($group['link']); ?>"><?php echo esc_html($group['label']); ?></button>
    <?php endforeach; ?>
</div>
<?php
$tools = ob_get_clean();
?>
<div class="wps-card wps-top-sites">
    <?php View::load('components/objects/card-header', [
        'title'   => __('Top sites', 'wp-statistics'),
        'tooltip' => __('Sites that sent the most visitors in the chosen dates. Paid clicks (Ads) are listed apart from free ones.', 'wp-statistics'),
        'tools'   => $tools,
        'context' => 'card',
    ]); ?>
    <div class="inside">
        <?php foreach ($groups as $key => $group) :
            $rows = $data[$key] ?? [];
            ?>
            <div id="wps-top-sites-<?php echo esc_attr($key); ?>" class="wps-top-sites__panel" role="tabpanel"<?php echo $key === 'all' ? '' : ' hidden'; ?>>
                <?php if (!empty($rows)) : ?>
                    <div class="o-table-wrapper">
                        <table class="wps-compare-table">
                            <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Site', 'wp-statistics'); ?></th>
                                <th scope="col" class="wps-compare-table__num"><?php esc_html_e('Visitors', 'wp-statistics'); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $item) :
                                /** @var ReferralDecorator $item */
                                $domain  = (string)$item->getRawReferrer();
                                $channel = (string)$item->getRawSourceChannel();
                                /* translators: %s: site, for example "google.com" */
                                $label   = strpos($channel, 'paid_') === 0 ? sprintf(__('%s (Ads)', 'wp-statistics'), $domain) : $domain;
                                $url     = Menus::admin_url('referrals', array_filter(['tab' => 'referred-visitors', 'referrer' => $domain, 'source_channel' => $channel]));
                                ?>
                                <tr>
                                    <td class="wps-compare-table__name">
                                        <?php View::load('components/objects/internal-link', ['url' => $url, 'title' => $label]); ?>
                                    </td>
                                    <td class="wps-compare-table__num"><?php echo esc_html($item->getTotalReferrals()); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <?php View::load('components/objects/empty-state'); ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php View::load('components/objects/card-footer', ['href' => $groups['all']['href'], 'title' => $groups['all']['link']]); ?>
</div>
