<?php if (!defined('ABSPATH')) exit; // Exit if accessed directly ?>
<div class="wps-audit-cards wps-privacy-questions">
    <h2 class="wps-audit-cards__title wps-audit-cards__title--dark">
        <?php esc_html_e('FAQs', 'wp-statistics'); ?>
    </h2>
    <div class="wps-audit-cards__container loading">
        <!-- load faq items using js -->
    </div>
</div>
<div class="wps-privacy-audit__links">
    <h3><?php esc_html_e('Useful Privacy Resources and References', 'wp-statistics'); ?></h3>
    <ul>
        <li>
            <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/avoiding-pii-data-collection/?utm_source=wp-statistics&utm_medium=link&utm_campaign=privacy'); ?>" target="_blank"><?php esc_html_e('Configuring for Maximum Privacy: A Guide to Avoiding PII Data Collection', 'wp-statistics'); ?></a>
        </li>
        <li>
            <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/what-we-collect/?utm_source=wp-statistics&utm_medium=link&utm_campaign=privacy'); ?>" target="_blank"><?php esc_html_e('How WP Statistics handles visitor data', 'wp-statistics'); ?></a>
        </li>
        <li>
            <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/counting-unique-visitors-without-cookies/?utm_source=wp-statistics&utm_medium=link&utm_campaign=privacy'); ?>" target="_blank"><?php esc_html_e('Counting Unique Visitors Without Cookies', 'wp-statistics'); ?></a>
        </li>
        <li>
            <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/compliant-with-wordpress-data-export-and-erasure/?utm_source=wp-statistics&utm_medium=link&utm_campaign=privacy'); ?>" target="_blank"><?php esc_html_e('Compliant with WordPress Data Export and Erasure', 'wp-statistics'); ?></a>
        </li>
        <li>
            <a href="<?php echo esc_url(WP_STATISTICS_SITE_URL . '/resources/wp-consent-level-integration/?utm_source=wp-statistics&utm_medium=link&utm_campaign=privacy'); ?>" target="_blank"><?php esc_html_e('WP Consent Level Integration', 'wp-statistics'); ?></a>
        </li>
    </ul>
</div>