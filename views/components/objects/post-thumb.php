<?php
/**
 * One post picture, the same everywhere (Top Posts lists, Top Pages table, content tabs, the single
 * content header): the featured image in WordPress's 'thumbnail' size, or one neutral default image
 * (light grey square with a page icon, assets/images/post-placeholder.svg) when the post has no image
 * or its file is gone. Only the size and corners change per place, through `class`.
 *
 * Args (either a post, or the prepared data from LeaderboardPresenter::thumb() / contentItems()):
 *  - post_id  (int)    Post ID; the picture is looked up when `thumb` is not given.
 *  - thumb    (string) Image URL, '' for the default image. Optional.
 *  - size     (int)    width/height attributes of the image. Default 40.
 *  - class    (string) Extra classes for the place's size and corners.
 *  - alt      (string) Image alt text. Default '' (decorative: the title sits next to it).
 */

use WP_Statistics\Service\Admin\Leaderboard\LeaderboardPresenter;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!isset($thumb)) {
    $thumb = LeaderboardPresenter::thumb($post_id ?? 0)['thumb'];
}

$size  = !empty($size) ? (int) $size : 40;
$class = trim('wps-post-thumb ' . ($class ?? ''));
$alt   = isset($alt) ? (string) $alt : '';

if (empty($thumb)) {
    $thumb = LeaderboardPresenter::placeholderUrl();
    $class .= ' wps-post-thumb--placeholder';
    $alt   = '';
}
?>
<img class="<?php echo esc_attr($class); ?>" src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($alt); ?>" width="<?php echo esc_attr($size); ?>" height="<?php echo esc_attr($size); ?>" loading="lazy" decoding="async">
