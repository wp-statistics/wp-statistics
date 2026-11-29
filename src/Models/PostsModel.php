<?php

namespace WP_Statistics\Models;

use WP_Statistics\Abstracts\BaseModel;
use WP_STATISTICS\Helper;
use WP_Statistics\Service\Admin\Posts\WordCountService;
use WP_Statistics\Utils\Query;

class PostsModel extends BaseModel
{

    public function countPosts($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'                  => '',
            'post_type'             => Helper::getPostTypes(),
            'author_id'             => '',
            'taxonomy'              => '',
            'term'                  => '',
            'filter_by_view_date'   => false,
            'url'                   => '',
            'resource_type'         => Helper::get_list_post_type()
        ]);

        $query = Query::select('COUNT(*)')
            ->from('posts')
            ->where('post_status', '=', 'publish')
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_author', '=', $args['author_id']);

        // Count posts within view date
        if ($args['filter_by_view_date'] == true) {
            // Same page types as getPostsReportData(), so archive rows that share a post ID are not counted
            $viewsQuery = Query::select(['pages.id', 'SUM(pages.count) AS views'])
                ->from('pages')
                ->where('type', 'IN', $args['resource_type'])
                ->where('uri', 'LIKE', "%{$args['url']}%")
                ->whereDate('pages.date', $args['date'])
                ->groupBy('pages.id')
                ->getQuery();

            $query->joinQuery($viewsQuery, ['posts.ID', 'views.id'], 'views');
        } else {
            $query
                ->whereDate('post_date', $args['date']);
        }

        $this->joinTermFilter($query, $args);

        $result = $query->getVar();

        return $result ? $result : 0;
    }

    public function countDailyPosts($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'          => '',
            'post_type'     => '',
            'resource_type' => '',
            'author_id'     => '',
            'taxonomy'      => '',
            'term'          => ''
        ]);

        if ($args['resource_type']) {
            $args['post_type'] = $args['resource_type'];
        }

        $query = Query::select('COUNT(*) as posts, Date(post_date) as date')
            ->from('posts')
            ->where('post_status', '=', 'publish')
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_author', '=', $args['author_id'])
            ->whereDate('post_date', $args['date'])
            ->groupBy('Date(post_date)');

        $this->joinTermFilter($query, $args);

        $result = $query->getAll();

        return $result;
    }

    public function countWords($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'      => '',
            'post_type' => '',
            'author_id' => '',
            'post_id'   => '',
            'taxonomy'  => '',
            'term'      => ''
        ]);

        $wordsCountMetaKey = WordCountService::WORDS_COUNT_META_KEY;

        $query = Query::select('SUM(meta_value)')
            ->from('posts')
            ->join('postmeta', ['posts.ID', 'postmeta.post_id'])
            ->where('post_status', '=', 'publish')
            ->where('post_type', 'IN', $args['post_type'])
            ->where('posts.ID', '=', $args['post_id'])
            ->where('post_author', '=', $args['author_id'])
            ->where('meta_key', '=', $wordsCountMetaKey);

        // Filter by date when no particular post ID has been set
        if (empty($args['post_id'])) {
            $query
                ->whereDate('post_date', $args['date']);
        }

        $this->joinTermFilter($query, $args);

        $result = $query->getVar();

        return $result ? $result : 0;
    }

    public function countComments($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'      => '',
            'post_type' => '',
            'author_id' => '',
            'post_id'   => '',
            'taxonomy'  => '',
            'term'      => ''
        ]);

        $query = Query::select('COUNT(comment_ID)')
            ->from('posts')
            ->join('comments', ['posts.ID', 'comments.comment_post_ID'])
            ->where('post_status', '=', 'publish')
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_author', '=', $args['author_id'])
            ->where('comments.comment_type', '=', 'comment')
            ->where('comments.comment_approved', '=', '1')
            ->where('posts.ID', '=', $args['post_id'])
            ->whereDate('comment_date', $args['date']);

        $this->joinTermFilter($query, $args);

        $result = $query->getVar();

        return $result ? $result : 0;
    }

    public function getPostsReportData($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'          => '',
            'post_type'     => Helper::get_list_post_type(),
            'resource_type' => Helper::get_list_post_type(),
            'order_by'      => 'title',
            'order'         => 'DESC',
            'page'          => 1,
            'per_page'      => 5,
            'author_id'     => '',
            'url'           => ''
        ]);

        $visitorsQuery = Query::select(['pages.id as post_id', 'COUNT(DISTINCT visitor_relationships.visitor_id) AS visitors'])
            ->from('visitor_relationships')
            ->join('pages', ['pages.page_id', 'visitor_relationships.page_id'])
            ->where('type', 'IN', $args['resource_type'])
            ->whereDate('visitor_relationships.date', $args['date'])
            ->groupBy('pages.id')
            ->getQuery();

        $viewsQuery = Query::select(['pages.id', 'SUM(pages.count) AS views'])
            ->from('pages')
            ->where('type', 'IN', $args['resource_type'])
            ->where('uri', 'LIKE', "%{$args['url']}%")
            ->whereDate('pages.date', $args['date'])
            ->groupBy('pages.id')
            ->getQuery();

        $fields = [
            'posts.ID AS post_id',
            'posts.post_author AS author_id',
            'posts.post_title AS title',
            'posts.post_date AS date',
            'posts.post_modified AS modified',
            'posts.post_type AS post_type',
            'COALESCE(pages.views, 0) AS views',
            'COALESCE(visitors.visitors, 0) AS visitors',
        ];

        if (WordCountService::isActive()) {
            $fields[] = "CAST(MAX(CASE WHEN postmeta.meta_key = 'wp_statistics_words_count' THEN postmeta.meta_value ELSE 0 END) AS UNSIGNED) AS words";
        }

        $query = Query::select($fields)
            ->from('posts')
            ->joinQuery($viewsQuery, ['posts.ID', 'pages.id'], 'pages')
            ->joinQuery($visitorsQuery, ['posts.ID', 'visitors.post_id'], 'visitors', 'LEFT')
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_status', '=', 'publish')
            ->where('posts.post_author', '=', $args['author_id'])
            ->groupBy('posts.ID')
            ->orderBy($args['order_by'], $args['order'])
            ->perPage($args['page'], $args['per_page']);

        if (WordCountService::isActive()) {
            $query->join('postmeta', ['posts.ID', 'postmeta.post_id'], [['postmeta.meta_key', '=', 'wp_statistics_words_count']], 'LEFT');
        }

        $result = $query->getAll();

        return $result;
    }

    public function getPostsViewsData($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'          => '',
            'post_type'     => Helper::get_list_post_type(),
            'order_by'      => 'views',
            'order'         => 'DESC',
            'page'          => 1,
            'per_page'      => 5,
            'author_id'     => '',
            'taxonomy'      => '',
            'term'          => '',
            'show_no_views' => false
        ]);

        // Get posts with zero views or not
        $joinType = $args['show_no_views'] ? 'LEFT' : 'INNER';

        // Only count rows of the listed post types; term, author and home rows reuse the same IDs
        $viewsQuery = Query::select(['id', 'SUM(count) AS views'])
            ->from('pages')
            ->where('type', 'IN', $this->getResourceTypes($args['post_type']))
            ->whereDate('date', $args['date'])
            ->groupBy('id')
            ->getQuery();

        $query = Query::select([
            'posts.ID',
            'posts.post_author',
            'posts.post_title',
            'posts.post_date',
            'COALESCE(pages.views, 0) AS views',
        ])
            ->from('posts')
            ->joinQuery($viewsQuery, ['posts.ID', 'pages.id'], 'pages', $joinType)
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_status', '=', 'publish')
            ->where('posts.post_author', '=', $args['author_id'])
            ->groupBy('posts.ID')
            ->orderBy($args['order_by'], $args['order'])
            ->perPage($args['page'], $args['per_page']);

        $this->joinTermFilter($query, $args);

        $result = $query->getAll();

        return $result;
    }

    public function getPostsVisitorsData($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'          => '',
            'resource_type' => Helper::get_list_post_type(),
            'post_type'     => Helper::get_list_post_type(),
            'order_by'      => 'visitors',
            'order'         => 'DESC',
            'page'          => 1,
            'per_page'      => 10,
            'author_id'     => '',
            'event_name'    => '',
            'post_ids'      => []
        ]);

        $visitorsQuery = Query::select(['pages.id as post_id', 'COUNT(DISTINCT visitor_relationships.visitor_id) AS visitors'])
            ->from('visitor_relationships')
            ->join('pages', ['pages.page_id', 'visitor_relationships.page_id'])
            ->where('type', 'IN', $args['resource_type'])
            ->whereDate('visitor_relationships.date', $args['date'])
            ->groupBy('pages.id')
            ->getQuery();

        $query = Query::select([
            'posts.ID AS post_id',
            'posts.post_title AS title',
            'COALESCE(visitors.visitors, 0) AS visitors',
        ])
            ->from('posts')
            ->joinQuery($visitorsQuery, ['posts.ID', 'visitors.post_id'], 'visitors', 'LEFT')
            ->where('posts.ID', 'IN', $args['post_ids'])
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_status', '=', 'publish')
            ->where('posts.post_author', '=', $args['author_id'])
            ->groupBy('posts.ID')
            ->orderBy($args['order_by'], $args['order'])
            ->perPage($args['page'], $args['per_page']);

        if (!empty($args['event_name'])) {
            $query
                ->join('events', ['events.page_id', 'posts.ID'])
                ->where('event_name', 'IN', $args['event_name']);
        }

        return $query->getAll();
    }

    public function getPostsCommentsData($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'      => '',
            'post_type' => Helper::get_list_post_type(),
            'order_by'  => 'comments',
            'order'     => 'DESC',
            'page'      => 1,
            'per_page'  => 5,
            'author_id' => '',
            'taxonomy'  => '',
            'term'      => '',
        ]);

        $query = Query::select([
            'posts.ID',
            'posts.post_author',
            'posts.post_title',
            'COALESCE(COUNT(comment_ID), 0) AS comments',
        ])
            ->from('posts')
            ->join('comments', ['posts.ID', 'comments.comment_post_ID'])
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_status', '=', 'publish')
            ->where('posts.post_author', '=', $args['author_id'])
            ->where('comments.comment_type', '=', 'comment')
            ->where('comments.comment_approved', '=', '1')
            ->whereDate('posts.post_date', $args['date'])
            ->groupBy('posts.ID')
            ->orderBy($args['order_by'], $args['order'])
            ->perPage($args['page'], $args['per_page']);

        $this->joinTermFilter($query, $args);

        $result = $query->getAll();

        return $result;
    }

    public function getPostsWordsData($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'      => '',
            'post_type' => Helper::get_list_post_type(),
            'order_by'  => 'words',
            'order'     => 'DESC',
            'page'      => 1,
            'per_page'  => 5,
            'author_id' => ''
        ]);

        $result = Query::select([
            'posts.ID',
            'posts.post_author',
            'posts.post_title',
            "MAX(CASE WHEN postmeta.meta_key = 'wp_statistics_words_count' THEN postmeta.meta_value ELSE 0 END) AS words",
        ])
            ->from('posts')
            ->join('postmeta', ['posts.ID', 'postmeta.post_id'], [['postmeta.meta_key', '=', 'wp_statistics_words_count']], 'LEFT')
            ->where('post_type', 'IN', $args['post_type'])
            ->where('post_status', '=', 'publish')
            ->where('posts.post_author', '=', $args['author_id'])
            ->whereDate('posts.post_date', $args['date'])
            ->groupBy('posts.ID')
            ->orderBy($args['order_by'], $args['order'])
            ->perPage($args['page'], $args['per_page'])
            ->getAll();

        return $result;
    }

    public function getInitialPostDate($args = [])
    {
        $args = [
            'post_type' => Helper::getPostTypes()
        ];

        $result = Query::select(['MIN(post_date) AS date'])
            ->from('posts')
            ->where('post_type', 'IN', $args['post_type'])
            ->allowCaching()
            ->getVar();

        return $result;
    }

    /**
     * 404 URLs with their views. The same URL with different query strings
     * (UTM tags, tracking ids) is grouped into one row.
     *
     * @param array $args
     * @return array Rows with `uri` (no query string) and `views`.
     */
    public function get404Data($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'          => '',
            'order_by'      => 'views',
            'order'         => 'DESC',
            'page'          => 1,
            'per_page'      => 10,
        ]);

        $result = Query::select(["SUBSTRING_INDEX(uri, '?', 1) AS uri", 'SUM(count) AS views'])
            ->from('pages')
            ->where('type', '=', '404')
            ->whereDate('pages.date', $args['date'])
            ->groupBy("SUBSTRING_INDEX(uri, '?', 1)")
            ->orderBy($args['order_by'], $args['order'])
            ->perPage($args['page'], $args['per_page'])
            ->getAll();

        return $result;
    }

    public function count404Data($args = [])
    {
        $args = $this->parseArgs($args, [
            'date'          => '',
            'page'          => 1,
            'per_page'      => 10,
        ]);

        $result = Query::select(["COUNT(DISTINCT SUBSTRING_INDEX(uri, '?', 1))"])
            ->from('pages')
            ->where('type', '=', '404')
            ->whereDate('pages.date', $args['date'])
            ->getVar();

        return $result;
    }

    /**
     * Where visitors were right before they hit each 404 URL.
     *
     * For every 404 hit, the page viewed just before it in the same visit wins
     * (a broken link on the site). When the 404 was the first page of the visit,
     * the UTM campaign in the URL, then the referring site, is used instead.
     *
     * @param string[] $uris 404 URLs without query string, as returned by get404Data().
     * @param array $args `date` range, `limit` = most recent hits looked at.
     * @return array Keyed by URL: `top` (most common source), `sources` (up to 3), `total` (hits seen).
     *               Each source has `kind` (internal|campaign|site|direct), `label`, `link` and `count`.
     */
    public function get404Sources($uris, $args = [])
    {
        global $wpdb;

        $args = $this->parseArgs($args, [
            'date'  => '',
            'limit' => 2000,
        ]);

        $uris = array_values(array_unique(array_filter(array_map('strval', (array)$uris), 'strlen')));
        if (empty($uris)) {
            return [];
        }

        $pagesTable     = \WP_STATISTICS\DB::table('pages');
        $relTable       = \WP_STATISTICS\DB::table('visitor_relationships');
        $visitorTable   = \WP_STATISTICS\DB::table('visitor');

        // Exact URL, or the same URL followed by a query string (uses the uri index)
        $uriParts  = [];
        $values    = [];
        foreach ($uris as $uri) {
            $uriParts[] = 'p.uri = %s OR p.uri LIKE %s';
            $values[]   = $uri;
            $values[]   = $wpdb->esc_like($uri) . '?%';
        }

        $where = "p.type = '404' AND (" . implode(' OR ', $uriParts) . ')';

        if (is_array($args['date']) && !empty($args['date']['from']) && !empty($args['date']['to'])) {
            $where   .= ' AND p.date BETWEEN %s AND %s';
            $values[] = $args['date']['from'];
            $values[] = $args['date']['to'];
        }

        $values[] = max(1, intval($args['limit']));

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from DB::table()
        $hits = $wpdb->get_results($wpdb->prepare(
            "SELECT p.uri, v.referred, v.source_name,
                (SELECT MAX(r2.ID) FROM {$relTable} r2 WHERE r2.visitor_id = r.visitor_id AND r2.ID < r.ID) AS prev_id
            FROM {$pagesTable} p
            INNER JOIN {$relTable} r ON r.page_id = p.page_id
            LEFT JOIN {$visitorTable} v ON v.ID = r.visitor_id
            WHERE {$where}
            ORDER BY r.ID DESC
            LIMIT %d",
            $values
        ));

        $previous = [];
        $prevIds  = array_filter(array_map('intval', wp_list_pluck((array)$hits, 'prev_id')));
        if (!empty($prevIds)) {
            $prevIds = array_values(array_unique($prevIds));
            $rows    = $wpdb->get_results($wpdb->prepare(
                "SELECT r.ID, p.uri, p.type, p.id FROM {$relTable} r
                INNER JOIN {$pagesTable} p ON p.page_id = r.page_id
                WHERE r.ID IN (" . implode(', ', array_fill(0, count($prevIds), '%d')) . ')',
                $prevIds
            ));

            foreach ((array)$rows as $row) {
                $previous[intval($row->ID)] = $row;
            }
        }
        // phpcs:enable

        $result = [];
        $titles = [];

        foreach ((array)$hits as $hit) {
            $base = strtok($hit->uri, '?');

            if (!empty($hit->prev_id) && isset($previous[intval($hit->prev_id)])) {
                $prev = $previous[intval($hit->prev_id)];
                $key  = 'internal|' . $prev->type . '|' . $prev->id . '|' . $prev->uri;

                if (!isset($titles[$key])) {
                    $titles[$key] = $this->get404SourcePage($prev);
                }

                $source = array_merge(['kind' => 'internal'], $titles[$key]);
            } else {
                $campaign = '';
                $query    = wp_parse_url($hit->uri, PHP_URL_QUERY);
                if ($query) {
                    parse_str($query, $params);
                    $campaign = !empty($params['utm_campaign']) ? sanitize_text_field($params['utm_campaign']) : '';
                }

                $referrer = !empty($hit->referred) ? (string)strtok(preg_replace('#^(https?://)?(www\.)?#i', '', trim($hit->referred)), '/?#') : '';

                if ($campaign !== '') {
                    $source = ['kind' => 'campaign', 'label' => $campaign, 'link' => ''];
                } elseif ($referrer !== '') {
                    $source = ['kind' => 'site', 'label' => $referrer, 'link' => ''];
                } else {
                    $source = ['kind' => 'direct', 'label' => __('Direct', 'wp-statistics'), 'link' => ''];
                }

                $key = $source['kind'] . '|' . $source['label'];
            }

            if (!isset($result[$base])) {
                $result[$base] = ['total' => 0, 'counts' => []];
            }

            $result[$base]['total']++;

            if (!isset($result[$base]['counts'][$key])) {
                $result[$base]['counts'][$key] = array_merge($source, ['count' => 0]);
            }

            $result[$base]['counts'][$key]['count']++;
        }

        foreach ($result as $base => $item) {
            $sources = array_values($item['counts']);
            // Most hits first; on a tie a broken link on the site wins, it is the one you can fix
            $rank = ['internal' => 0, 'campaign' => 1, 'site' => 2, 'direct' => 3];
            usort($sources, function ($a, $b) use ($rank) {
                return [$b['count'], $rank[$a['kind']]] <=> [$a['count'], $rank[$b['kind']]];
            });

            $result[$base] = [
                'top'     => $sources[0],
                'sources' => array_slice($sources, 0, 3),
                'total'   => $item['total'],
            ];
        }

        return $result;
    }

    /**
     * Title and report link for the page a visitor saw before a 404.
     *
     * @param object $page Row with uri, type, id.
     * @return array `label` and `link`.
     */
    private function get404SourcePage($page)
    {
        if ($page->type === '404') {
            return ['label' => $page->uri, 'link' => ''];
        }

        $info  = \WP_STATISTICS\Pages::get_page_info($page->id, $page->type, $page->uri);
        $title = !empty($info['title']) && $info['title'] !== '-' ? wp_strip_all_tags($info['title']) : $page->uri;

        return [
            'label' => $title,
            'link'  => !empty($info['report']) ? $info['report'] : '',
        ];
    }
}
