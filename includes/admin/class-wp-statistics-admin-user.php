<?php

namespace WP_STATISTICS;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\DateRange;
use WP_Statistics\Models\VisitorsModel;
use WP_Statistics\Traits\TransientCacheTrait;

class Admin_User
{
    use TransientCacheTrait;

    /**
     * Views per user for the users on the current list page, loaded in one query.
     *
     * @var array<int, int>
     */
    private $viewsCache = [];

    /**
     * constructor.
     */
    public function __construct()
    {

        // Add Views Column in All Admin User Wp_List_Table
        if (User::Access('read') and Option::get('enable_user_column')) {
            add_filter('manage_users_columns', array($this, 'add_column_user_table'));
            add_filter('manage_users_custom_column', array($this, 'modify_user_table_row'), 10, 3);
            add_filter('manage_users_sortable_columns', array($this, 'sort_by_custom_field'));
            add_action('pre_user_query', array($this, 'modify_pre_user_query'));
        }

        // Reset User_id as User is deleted.
        add_action('delete_user', array($this, 'modify_delete_user'));
    }

    /**
     * Add Views Link
     *
     * @param $column
     * @return mixed
     */
    public function add_column_user_table($column)
    {
        $column['visits'] = __("Views", "wp-statistics");
        return $column;
    }

    /**
     * Modify Users Row
     *
     * @param $val
     * @param $column_name
     * @param $user_id
     * @return mixed
     */
    public function modify_user_table_row($val, $column_name, $user_id)
    {
        switch ($column_name) {
            case 'visits' :
                $count = $this->getUserViews($user_id);
                return '<a href="' . esc_url(Menus::admin_url('visitors', array_merge(['user_id' => $user_id], DateRange::get('total')))) . '" class="wps-text-muted" target="_blank">' . number_format_i18n($count) . '</a>';
            default:
        }
        return $val;
    }

    /**
     * Returns a user's total views, loading every user on the current list page in one query.
     *
     * @param int $userId
     * @return int
     */
    public function getUserViews($userId)
    {
        $userId = intval($userId);

        if (!array_key_exists($userId, $this->viewsCache)) {
            $this->primeUserViews(array_merge([$userId], $this->getListTableUserIds()));
        }

        return isset($this->viewsCache[$userId]) ? $this->viewsCache[$userId] : 0;
    }

    /**
     * Loads the total views of the given users: cached users come from a 12-hour transient,
     * the rest are loaded in one query and then cached.
     *
     * @param int[] $userIds
     * @return void
     */
    public function primeUserViews($userIds)
    {
        $userIds = array_diff(array_map('intval', (array)$userIds), array_keys($this->viewsCache));

        // Read users cached in the last 12 hours first; only the rest go to the database.
        $missing = [];
        foreach (array_unique($userIds) as $userId) {
            $cached = $this->getCachedResult('user_views_' . $userId);

            if ($cached === false) {
                $missing[] = $userId;
            } else {
                $this->viewsCache[$userId] = intval($cached);
            }
        }

        if (empty($missing)) {
            return;
        }

        $visitorsModel = new VisitorsModel();
        foreach ($visitorsModel->getVisitorHitsByUsers($missing) as $userId => $views) {
            $this->viewsCache[$userId] = $views;
            $this->setCachedResult('user_views_' . $userId, $views, 12 * HOUR_IN_SECONDS);
        }
    }

    /**
     * IDs of the users shown on the current Users screen page.
     *
     * @return int[]
     */
    private function getListTableUserIds()
    {
        global $wp_list_table;

        if (!is_object($wp_list_table) || empty($wp_list_table->items) || !is_array($wp_list_table->items)) {
            return [];
        }

        $ids = [];
        foreach ($wp_list_table->items as $key => $item) {
            if (is_object($item) && isset($item->ID)) {
                $ids[] = intval($item->ID);
            } elseif (is_numeric($key)) {
                $ids[] = intval($key);
            }
        }

        return $ids;
    }

    /**
     * Sort By Users Visit
     *
     * @param $columns
     * @return mixed
     */
    function sort_by_custom_field($columns)
    {
        $columns['visits'] = 'visit';
        return $columns;
    }

    /**
     * Pre User Query Join by visitors
     *
     * @param $user_query
     */
    public function modify_pre_user_query($user_query)
    {
        global $wpdb;

        // Check in Admin
        if (!is_admin()) {
            return;
        }

        // If order-by.
        if (isset($user_query->query_vars['orderby']) and isset($user_query->query_vars['order']) and $user_query->query_vars['orderby'] == 'visit') {
            // Get global Variable
            $order = $user_query->query_vars['order'];

            // Select Field
            $user_query->query_fields .= ", (select Count(*) from " . DB::table("visitor") . " where {$wpdb->users}.ID = " . DB::table("visitor") . ".user_id) as user_visit ";

            // And order by it.
            $user_query->query_orderby = " ORDER BY user_visit $order";
        }

        return $user_query;
    }

    /**
     * Remove User from Visitors Table when user is deleted.
     *
     * @param $user_id
     */
    public function modify_delete_user($user_id)
    {
        global $wpdb;
        $wpdb->update(DB::table("visitor"), array('user_id' => 0), array('user_id' => $user_id), array('%d'), array('%d'));
    }

}

new Admin_User;