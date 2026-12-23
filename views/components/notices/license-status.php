<?php
/**
 * One notice for a saved license key the server refused: no free seat, expired or stopped, or unknown.
 *
 * Args:
 *  - notice (array) See LicenseNotice::forLicense().
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly
?>
<div class="wps-licnotice wps-licnotice--danger" role="alert">
    <span class="wps-licnotice__icon" aria-hidden="true">!</span>
    <div class="wps-licnotice__body">
        <h2 class="wps-licnotice__title"><?php echo esc_html($notice['title']); ?></h2>
        <?php foreach ($notice['text'] as $line) : ?>
            <p class="wps-licnotice__text"><?php echo esc_html($line); ?></p>
        <?php endforeach; ?>
        <ul class="wps-licnotice__list wps-licnotice__list--keys">
            <li><code><?php echo esc_html('…' . substr($notice['key'], -4)); ?></code></li>
        </ul>
        <div class="wps-licnotice__actions">
            <?php foreach ($notice['buttons'] as $index => $button) : ?>
                <a class="<?php echo $index === 0 ? 'wps-licnotice__button' : 'wps-licnotice__link'; ?>" href="<?php echo esc_url($button['url']); ?>"<?php echo $button['external'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html($button['label']); ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
