<?php

use WP_Statistics\Components\View;
use WP_Statistics\Service\Admin\Leaderboard\LeaderboardPresenter;

/**
 * One post picture everywhere: Top Contents, the Top Pages table, the content tabs and the single
 * content header use components/objects/post-thumb, so a post without a featured image gets the
 * same neutral default image (assets/images/post-placeholder.svg) in every place: no colours, no initials.
 */
class Test_PostThumb extends WP_UnitTestCase
{
    private function imageAttachment($postId)
    {
        $attachmentId = self::factory()->attachment->create_object([
            'file'           => '2026/11/cover.jpg',
            'post_parent'    => $postId,
            'post_mime_type' => 'image/jpeg',
            'post_title'     => 'Cover',
        ]);

        wp_update_attachment_metadata($attachmentId, [
            'width'  => 800,
            'height' => 600,
            'file'   => '2026/11/cover.jpg',
            'sizes'  => [
                'thumbnail' => ['file' => 'cover-150x150.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg'],
            ],
        ]);

        return $attachmentId;
    }

    private function placeholderImg($class, $size)
    {
        return '<img class="' . $class . ' wps-post-thumb--placeholder" src="' . esc_url(LeaderboardPresenter::placeholderUrl()) . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy" decoding="async">';
    }

    public function test_thumb_data_is_the_thumbnail_size_or_empty()
    {
        $withImage = self::factory()->post->create(['post_title' => 'Quick Dinners']);
        $noImage   = self::factory()->post->create(['post_title' => 'Slow Evenings']);
        set_post_thumbnail($withImage, $this->imageAttachment($withImage));

        $this->assertStringEndsWith('/2026/11/cover-150x150.jpg', LeaderboardPresenter::thumb($withImage)['thumb']);
        $this->assertSame(['thumb' => ''], LeaderboardPresenter::thumb($noImage), 'No initials or colour any more');
        $this->assertStringEndsWith('assets/images/post-placeholder.svg', LeaderboardPresenter::placeholderUrl());
        $this->assertFileExists(WP_STATISTICS_DIR . 'assets/images/post-placeholder.svg');
    }

    public function test_top_pages_table_and_top_contents_use_the_same_default_image()
    {
        $postId = self::factory()->post->create(['post_title' => 'Slow Evenings']);

        $html = View::load('components/tables/top-report', [
            'data'       => [(object) [
                'post_id'     => $postId,
                'title'       => 'Slow Evenings',
                'visitors'    => 3,
                'views'       => 5,
                'words'       => 100,
                'bounce_rate' => 0,
                'date'        => '2026-11-01 10:00:00',
            ]],
            'pagination' => '',
        ], true);

        $this->assertStringContainsString($this->placeholderImg('wps-post-thumb wps-pages-image', 27), $html);
        $this->assertStringNotContainsString('wps-post-thumb--tile', $html, 'No initials tile');
        $this->assertStringNotContainsString('background-color', $html, 'No random colour');

        // The Top Contents list draws the same default image for the same post.
        $items = LeaderboardPresenter::contentItems([(object) ['ID' => $postId, 'post_title' => 'Slow Evenings', 'views' => 5]], 'views', function () {
            return '';
        });
        $list = View::load('components/content-rank-list', [
            'id'    => 'test-rank',
            'title' => 'Top Contents',
            'lists' => [['key' => 'views', 'label' => 'Most viewed', 'items' => $items]],
        ], true);
        $this->assertStringContainsString($this->placeholderImg('wps-post-thumb wps-rank-list__thumb', 40), $list);
        $this->assertStringNotContainsString('>SE<', $list);
    }

    public function test_top_pages_table_shows_the_thumbnail_size_image()
    {
        $postId = self::factory()->post->create(['post_title' => 'Quick Dinners']);
        set_post_thumbnail($postId, $this->imageAttachment($postId));

        $html = View::load('components/objects/post-thumb', ['post_id' => $postId, 'size' => 27, 'class' => 'wps-pages-image'], true);

        $this->assertMatchesRegularExpression('#<img class="wps-post-thumb wps-pages-image" src="[^"]+cover-150x150\.jpg" alt="" width="27" height="27" loading="lazy" decoding="async">#', $html);
        $this->assertStringNotContainsString('placeholder', $html);
    }

    public function test_default_image_is_decorative()
    {
        $html = View::load('components/objects/post-thumb', ['thumb' => '', 'alt' => 'Slow Evenings thumbnail', 'class' => 'x'], true);

        $this->assertStringContainsString($this->placeholderImg('wps-post-thumb x', 40), $html);
    }
}
