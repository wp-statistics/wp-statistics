<?php

namespace WP_Statistics\Models;

use WP_Statistics\Components\DateTime;
use WP_Statistics\Utils\Query;
use WP_STATISTICS\Helper;
use WP_Statistics\Utils\Url;

class HistoricalModel
{
    /**
     * Store the current resource ID.
     *
     * @var int|null
     */
    private $resourceId = null;

    /**
     * Store the current resource type.
     *
     * @var string|null
     */
    private $type = null;

    /**
     * Parse and validate the arguments for processing visitors data.
     *
     * This method ensures that the arguments meet the required criteria
     * by checking for the presence of either 'historical' or 'ignore_date'
     * keys. If any additional keys are non-empty, the method returns null.
     *
     * @param array $args Associative array of arguments to parse. Must include
     *                        either 'historical' or 'ignore_date' as a key.
     * @param array $defaults Optional. Default values to merge with the provided arguments.
     *                        Defaults to an empty array.
     *
     * @return array|null Parsed arguments if valid; null otherwise.
     * @todo We have to migrate to the baseModel. we have to add a list of the allowed arguments to prevent passing extra args.
     */
    private function parseVisitorsArgs($args, $defaults = [])
    {
        if (empty($args['historical']) && empty($args['ignore_date'])) {
            return null;
        }

        $args        = wp_parse_args($args, $defaults);
        $allowedArgs = ['ignore_post_type', 'ignore_date', 'historical', 'include_total', 'exclude', 'date_field'];

        foreach ($args as $key => $value) {
            if (in_array($key, $allowedArgs, true)) {
                continue;
            }

            if (!empty($value)) {
                return null;
            }
        }

        return $args;
    }

    /**
     * Parse and cache the arguments for reuse.
     *
     * @param array $args Arguments to be parsed. Must contain either 'historical' or 'ignore_date'.
     * @param array $defaults Optional. Default values to merge with provided arguments.
     *
     * @return array|null Parsed and enhanced arguments, or null if required arguments are missing.
     */
    private function parseViewsArgs($args, $defaults = [])
    {
        if (empty($args['historical']) && empty($args['ignore_date'])) {
            return null;
        }

        $args = wp_parse_args($args, $defaults);

        // A single URL report passes its URI as `query_param`
        if (empty($args['uri']) && !empty($args['query_param']) && is_string($args['query_param'])) {
            $args['uri'] = $args['query_param'];
        }

        $args['resource_id'] = $this->getResourceId($args);
        $args['uri']         = $this->getResourceUri($args);

        if (!empty($args['uri'])) {
            $args['category'] = 'uri';
        }

        return $args;
    }

    /**
     * Get the ID value from a resource array argument.
     *
     * @param array $args {
     *     Arguments containing resource ID.
     *
     * @type int $post_id Optional. Post ID to retrieve.
     * @type int $term Optional. Term ID to retrieve.
     * @type int $author_id Optional. Author ID to retrieve.
     * @type int $resource_id Optional. Resource (post/page/CPT) ID to retrieve; alias of $post_id used by Content Analytics.
     * }
     *
     * @return int|null The ID of the first found resource, or null if no resource ID specified
     */
    public function getResourceId($args)
    {
        if (!empty($args['post_id'])) {
            $this->resourceId = $args['post_id'];
            $this->type       = 'post';

            return $this->resourceId;
        }

        if (!empty($args['term'])) {
            $this->resourceId = $args['term'];
            $this->type       = 'taxonomy';

            return $this->resourceId;
        }

        if (!empty($args['author_id'])) {
            $this->resourceId = $args['author_id'];
            $this->type       = 'author';

            return $this->resourceId;
        }

        // Content Analytics (and ViewsModel::countViews) map `post_id` to
        // `resource_id`, so a single post/page/CPT arrives here as
        // `resource_id` with no `post_id`. Without this branch getResourceId()
        // returns null, the page_id/uri filters in getViews() drop out, and
        // the query collapses to `category = 'visits'` - adding the site-wide
        // historical baseline to every resource's total. (#15137)
        if (!empty($args['resource_id'])) {
            $this->resourceId = $args['resource_id'];
            $this->type       = 'post';

            return $this->resourceId;
        }

        $this->resourceId = null;
        $this->type       = null;

        return null;
    }

    /**
     * Get relative URI for a WordPress resource (post, term, or author).
     *
     * @param array $args {
     *     Arguments for determining the resource URI.
     *
     * @type int $post_id Optional. Post ID to get its URI.
     * @type int $term Optional. Term ID to get its URI.
     * @type string $taxonomy Required if $term is set. The taxonomy name.
     * @type int $author_id Optional. Author ID to get their archive URI.
     * }
     * @return string|null Relative path to the resource, or null if no valid resource specified
     */
    public function getResourceUri($args)
    {
        if (!empty($args['uri'])) {
            return $args['uri'];
        }

        if ($this->type === 'taxonomy') {
            return Helper::getResourcePath($this->resourceId, $args['taxonomy']);
        }

        if ($this->type === 'author') {
            return Helper::getResourcePath($this->resourceId, 'author');
        }

        if ($this->type === 'post') {
            $postType = strtolower(Helper::getPostTypeName(get_post_type($this->resourceId), true));
            return Helper::getResourcePath($this->resourceId, $postType);
        }

        return null;
    }

    /**
     * Get the total number of historical visitors.
     *
     * @param array $args {
     *     Optional. An array of arguments for filtering historical visitor data.
     *
     * @type bool $ignore_date Whether to ignore date constraints when counting visitors.
     *                             Default false. When false, returns 0.
     * }
     * @return int Total number of historical visitors.
     */
    public function getVisitors($args)
    {
        $args = $this->parseVisitorsArgs($args);

        if (is_null($args)) {
            return 0;
        }

        $result = Query::select('SUM(`value`) AS `historical_views`')
            ->from('historical')
            ->where('category', '=', 'visitors')
            ->getVar();

        return $result ?? 0;
    }

    /**
     * Get the total number of historical views based on provided arguments.
     *
     * @param array $args {
     *     Arguments for retrieving views.
     *
     * @type string $type Optional. Type of view count to retrieve ('uri' for specific URI views).
     * @type int $post_id Optional. Post ID to get views for.
     * @type string $uri Optional. URI to get views for.
     * @type bool $ignore_date Optional. Whether to ignore date in URI comparison.
     * }
     * @return int Total number of historical views.
     */
    public function getViews($args)
    {
        if ($this->isPostInAllTimeRange($args)) {
            $args['ignore_date'] = true;
            $args['historical']  = true;
        }

        $args = $this->parseViewsArgs($args, [
            'resource_id' => '',
            'uri'         => '',
            'category'    => 'visits',
        ]);

        if (is_null($args)) {
            return 0;
        }

        $result = Query::select('SUM(`value`) AS `historical_views`')
            ->from('historical')
            ->where('page_id', '=', $args['resource_id'])
            ->where('uri', '=', $args['uri'])
            ->where('category', '=', $args['category'])
            ->getVar();

        return $result ?? 0;
    }

    /**
     * Returns the historical views of several posts at once, the same numbers getViews() gives for each post.
     *
     * A post with a URI matches its `uri` row; a post without one falls back to its `visits` rows,
     * exactly like getViews(). One query per 500 posts (plus one for posts without a URI, if any).
     *
     * @param int[] $postIds
     * @param array $uris Optional map of post ID => relative URI. Missing entries use the post's own path.
     * @return array<int, int> Map of post ID => historical views (only posts with views are listed).
     */
    public function getViewsByPosts($postIds, $uris = [])
    {
        $postIds = \WP_Statistics\Abstracts\BaseModel::sanitizeIds($postIds);
        $totals  = [];

        if (empty($postIds)) {
            return $totals;
        }

        $byUri      = [];
        $withoutUri = [];

        foreach ($postIds as $postId) {
            $args = ['post_id' => $postId, 'uri' => isset($uris[$postId]) ? $uris[$postId] : ''];

            $this->getResourceId($args);
            $uri = $this->getResourceUri($args);

            if (empty($uri)) {
                $withoutUri[] = $postId;
            } else {
                // The `uri` column compares without case, so match the same way.
                $byUri[$postId] = $uri;
            }
        }

        foreach (array_chunk($byUri, \WP_Statistics\Abstracts\BaseModel::BATCH_SIZE, true) as $chunk) {
            $rows = Query::select(['page_id', 'uri', 'SUM(`value`) AS `views`'])
                ->from('historical')
                ->where('category', '=', 'uri')
                ->where('page_id', 'IN', array_keys($chunk))
                ->where('uri', 'IN', array_values($chunk))
                ->groupBy(['page_id', 'uri'])
                ->getAll();

            $found = [];
            foreach ((array)$rows as $row) {
                $found[intval($row->page_id)][strtolower($row->uri)] = intval($row->views);
            }

            foreach ($chunk as $postId => $uri) {
                if (isset($found[$postId][strtolower($uri)])) {
                    $totals[$postId] = $found[$postId][strtolower($uri)];
                }
            }
        }

        foreach (array_chunk($withoutUri, \WP_Statistics\Abstracts\BaseModel::BATCH_SIZE) as $chunk) {
            $rows = Query::select(['page_id', 'SUM(`value`) AS `views`'])
                ->from('historical')
                ->where('category', '=', 'visits')
                ->where('page_id', 'IN', $chunk)
                ->groupBy('page_id')
                ->getAll();

            foreach ((array)$rows as $row) {
                $totals[intval($row->page_id)] = intval($row->views);
            }
        }

        return $totals;
    }

    /**
     * Determines whether the given date range represents an "All Time" range for a specific post.
     *
     * @param array $args
     *
     * @return bool True if the date range matches the "All Time" range for the post, false otherwise.
     */
    public function isPostInAllTimeRange($args)
    {
        $id  = $args['resource_id'] ?? $args['post_id'] ?? null;
        $uri = !empty($args['uri']) ? $args['uri'] : ($args['query_param'] ?? null);

        if (empty($id) && empty($uri)) {
            return false;
        }

        if (empty($args['date']['from']) || empty($args['date']['to'])) {
            return false;
        }

        $from = $args['date']['from'];
        $to   = $args['date']['to'];

        $postCreationDate = get_post_time(DateTime::$defaultDateFormat, false, $id) ?: Helper::getInitialPostDate();
        $today            = DateTime::get();

        return ($from <= $postCreationDate && $to === $today);
    }
}
