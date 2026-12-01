<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_STATISTICS\Admin_Template;
use WP_Statistics\Components\View;
use WP_Statistics\Decorators\VisitorDecorator;
use WP_STATISTICS\Menus;

?>
    <div class="inside">
        <?php if (!empty($data)) : ?>
            <div class="o-table-wrapper">
                <table width="100%" class="o-table wps-new-table">
                    <thead>
                    <tr>
                        <th scope="col" class="wps-pd-l wps-visitor-table__visitor">
                            <?php esc_html_e('Visitor', 'wp-statistics'); ?>
                        </th>
                        <th scope="col" class="wps-pd-l">
                            <span class="wps-order"><?php esc_html_e('View Time', 'wp-statistics'); ?></span>
                        </th>
                        <th scope="col" class="wps-pd-l">
                            <?php esc_html_e('Referrer', 'wp-statistics'); ?>
                        </th>
                        <th scope="col" class="wps-pd-l">
                            <?php esc_html_e('Total Views', 'wp-statistics'); ?>
                        </th>
                        <th scope="col" class="wps-pd-l">
                            <?php esc_html_e('Page', 'wp-statistics'); ?>
                        </th>
                    </tr>
                    </thead>

                    <tbody>
                    <?php VisitorDecorator::primeOnlineStatus($data); ?>
                    <?php foreach ($data as $visitor) : ?>
                        <?php /** @var VisitorDecorator $visitor */ ?>
                        <tr>
                            <td class="wps-pd-l wps-visitor-table__visitor">
                                <?php View::load("components/visitor-information", ['visitor' => $visitor]); ?>
                            </td>

                            <td class="wps-pd-l">
                                <?php echo esc_html($visitor->getLastView()); ?>
                            </td>

                            <td class="wps-pd-l">
                                <?php
                                View::load("components/objects/referrer-link", [
                                    'label' => $visitor->getReferral()->getSourceChannel(),
                                    'url'   => $visitor->getReferral()->getReferrer(),
                                    'title' => $visitor->getReferral()->getReferrerLabel(),
                                    'source_name' => $visitor->getReferral()->getSourceNameWithoutReferrer()
                                ]);
                                ?>
                            </td>

                            <td class="wps-pd-l">
                                <a aria-label="<?php esc_html_e('Hits', 'wp-statistics'); ?>" href="<?php echo esc_url(Menus::admin_url('visitors', ['type' => 'single-visitor', 'visitor_id' => $visitor->getId()])) ?>">
                                    <?php echo esc_html($visitor->getHits()) ?>
                                </a>
                            </td>

                            <td class="wps-pd-l">
                                <?php
                                $page = $visitor->getLastPage();

                                if (!empty($page)) :
                                    View::load("components/objects/internal-link", [
                                        'url'   => $page['report'],
                                        'title' => $page['title'],
                                    ]);
                                else :
                                    echo Admin_Template::UnknownColumn(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                endif;
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <?php \WP_Statistics\Components\View::load('components/objects/empty-state'); ?>
        <?php endif; ?>
    </div>
<?php echo $pagination ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>