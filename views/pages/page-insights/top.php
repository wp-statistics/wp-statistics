<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Components\View;

?>

<div class="postbox-container wps-postbox-full">
    <div class="metabox-holder">
        <div class="meta-box-sortables">
            <div class="postbox">
                <?php // No type tabs here: the "Post Type" filter in the page header already does this (owner: tabs felt like a second tab bar). ?>
                <?php
                View::load("components/tables/top-report", [
                    'data'       => $data['posts'],
                    'pagination' => $pagination
                ]);
                ?>
            </div>
        </div>
    </div>
</div>
