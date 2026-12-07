<?php

namespace WP_Statistics\Components;

use WP_Statistics\Exception\SystemErrorException;

class View
{
    /**
     * Load a view file and pass data to it.
     *
     * @param string|array $view The view path inside views directory
     * @param array $args An associative array of data to pass to the view.
     * @param bool $return Return the template if requested
     * @param string $baseDir The base directory to load the view, defaults to WP_STATISTICS_DIR
     *
     * @throws Exception if the view file cannot be found.
     */
    public static function load($view, $args = [], $return = false, $baseDir = null)
    {
        // Default to WP_STATISTICS_DIR
        $baseDir = empty($baseDir) ? WP_STATISTICS_DIR : $baseDir;

        try {
            $viewList = is_array($view) ? $view : [$view];

            foreach ($viewList as $view) {
                if (!is_string($view) || strpos($view, "\0") !== false) {
                    throw new SystemErrorException(esc_html__('Invalid view name.', 'wp-statistics'));
                }

                $viewPath = "$baseDir/views/$view.php";

                if (!file_exists($viewPath)) {
                    throw new SystemErrorException(sprintf(
                        /* translators: %s: view file path. */
                        esc_html__('View file not found: %s', 'wp-statistics'),
                        esc_html($viewPath)
                    ));
                }

                // The resolved file must stay inside the views directory (blocks "../" path traversal).
                $viewsDir = realpath("$baseDir/views");
                $realPath = realpath($viewPath);

                if (!$viewsDir || !$realPath || strpos($realPath, $viewsDir . DIRECTORY_SEPARATOR) !== 0) {
                    throw new SystemErrorException(esc_html__('Invalid view name.', 'wp-statistics'));
                }

                if (!empty($args)) {
                    extract($args);
                }

                // Return the template if requested
                if ($return) {
                    ob_start();
                    include $viewPath;
                    return ob_get_clean();
                }

                include $viewPath;
            }
        } catch (\Exception $e) {
            \WP_Statistics::log($e->getMessage(), 'error');
        }
    }

}
