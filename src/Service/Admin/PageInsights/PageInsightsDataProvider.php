<?php

namespace WP_Statistics\Service\Admin\PageInsights;

use WP_STATISTICS\Helper;
use WP_Statistics\Models\PostsModel;
use WP_Statistics\Models\TaxonomyModel;
use WP_Statistics\Models\AuthorsModel;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Utils\Request;

class PageInsightsDataProvider
{
    protected $args;
    protected $postsModel;
    protected $taxonomyModel;
    protected $authorsModel;

    public function __construct($args)
    {
        $this->args = $args;

        $this->postsModel       = new PostsModel();
        $this->authorsModel     = new AuthorsModel();
        $this->taxonomyModel    = new TaxonomyModel();
    }

    public function getOverviewData()
    {
        $topData        = $this->postsModel->getPostsReportData(['order_by' => 'views', 'per_page' => 5]);
        $topData        = $this->attachBounceRates($topData);
        $recentData     = $this->postsModel->getPostsReportData(['order_by' => 'date', 'per_page' => 5]);
        $notFoundData   = $this->attach404Sources($this->postsModel->get404Data(['per_page' => 5]));
        // No author page viewed in the dates: empty card (no list of authors with 0 views)
        $authorsData    = $this->authorsModel->countAuthorPageViews() > 0 ? $this->authorsModel->getAuthorsPagesData(['order_by' => 'page_views', 'per_page' => 5]) : [];

        return [
            'top'       => $topData,
            'recent'    => $recentData,
            '404'       => $notFoundData,
            'author'    => $authorsData
        ];
    }

    public function getTopData()
    {
        // Same sort as the Top Pages card on the Overview tab
        $args = wp_parse_args($this->args, [
            'order_by'            => 'views',
            'order'               => 'DESC',
            'filter_by_view_date' => true
        ]);

        unset($args['taxonomy']);

        if (! empty($args['url'])) {
            global $wpdb;

            // The query is prepared later, so only LIKE wildcards need escaping here
            $decodedUrl  = rawurldecode(wp_unslash($args['url']));
            $args['url'] = $wpdb->esc_like($decodedUrl);
        }

        $posts  = $this->postsModel->getPostsReportData($args);
        $posts  = $this->attachBounceRates($posts, $args, ['bounce_rate', 'exits']);
        $total  = $this->postsModel->countPosts($args);

        return [
            'posts'   => $posts,
            'total'   => $total
        ];
    }

    /**
     * Adds `bounce_rate` (float, or null when nobody landed on the page) to post rows
     * from PostsModel::getPostsReportData(). Only the rows on screen are queried.
     * With 'exits' in $fields it also adds `entrances`, `exits` and `exit_rate`
     * (exits / visitors, or null without visitors: the same rate as the Exit Pages tab and the single report).
     *
     * @param array $posts
     * @param array $args
     * @param array $fields
     * @return array
     */
    protected function attachBounceRates($posts, $args = [], $fields = ['bounce_rate'])
    {
        if (empty($posts) || !is_array($posts)) {
            return $posts;
        }

        $resources = [];
        foreach ($posts as $post) {
            $resources[] = ['id' => $post->post_id, 'uri' => '', 'type' => ''];
        }

        $engagement = (new VisitorsModel())->getPagesEngagement([
            'date'      => $args['date'] ?? '',
            'resources' => $resources,
            'id_types'  => !empty($args['post_type']) ? $args['post_type'] : Helper::get_list_post_type(),
            'fields'    => $fields,
        ]);

        $withExits = in_array('exits', $fields, true);

        foreach ($posts as $post) {
            $key               = VisitorsModel::pageEngagementKey($post->post_id);
            $post->bounce_rate = isset($engagement[$key]) ? $engagement[$key]['bounce_rate'] : null;

            if ($withExits) {
                $visitors        = intval($post->visitors ?? 0);
                $post->entrances = isset($engagement[$key]) ? $engagement[$key]['entrances'] : 0;
                $post->exits     = $engagement[$key]['exits'] ?? 0;
                $post->exit_rate = $visitors > 0 ? round(min($post->exits, $visitors) / $visitors * 100, 1) : null;
            }
        }

        return $posts;
    }

    /**
     * Adds `came_from` (see PostsModel::get404Sources(), or null) to 404 rows.
     *
     * @param array $rows
     * @return array
     */
    protected function attach404Sources($rows)
    {
        if (empty($rows) || !is_array($rows)) {
            return $rows;
        }

        $sources = $this->postsModel->get404Sources(wp_list_pluck($rows, 'uri'), ['date' => $this->args['date'] ?? '']);

        foreach ($rows as $row) {
            $row->came_from = $sources[$row->uri] ?? null;
        }

        return $rows;
    }

    public function getCategoryData()
    {
        $args = wp_parse_args($this->args, [
            'taxonomy'          => 'category',
            'order_by'          => 'views',
            'order'             => 'DESC',
            // "Published" counts posts published in the chosen dates, like the Author Pages tab
            'posts_in_range'    => true
        ]);

        return [
            'categories'  => $this->taxonomyModel->getTaxonomiesData($args),
            'total'       => $this->taxonomyModel->countTerms($args)
        ];
    }

    public function getAuthorsData()
    {
        $args = wp_parse_args($this->args, [
            'order_by' => 'page_views',
            'order'    => 'DESC'
        ]);

        // No author page viewed in the dates: the empty message, like the other tabs
        if ($this->authorsModel->countAuthorPageViews($this->args) === 0) {
            return [
                'authors' => [],
                'total'   => 0
            ];
        }

        $authors = $this->authorsModel->getAuthorsPagesData($args);
        $total   = $this->authorsModel->countAuthors(array_merge($this->args, ['ignore_date' => true]));

        return [
            'authors' => $authors,
            'total'   => $total
        ];
    }

    public function get404Data()
    {
        return [
            'data'  => $this->attach404Sources($this->postsModel->get404Data($this->args)),
            'total' => $this->postsModel->count404Data($this->args)
        ];
    }
}
