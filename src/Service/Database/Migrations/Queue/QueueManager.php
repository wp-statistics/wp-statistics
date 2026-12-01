<?php

namespace WP_Statistics\Service\Database\Migrations\Queue;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use WP_Statistics\Abstracts\BaseMigrationManager;
use WP_STATISTICS\Option;
use WP_Statistics\Service\Admin\NoticeHandler\Notice;
use WP_Statistics\Service\Database\DatabaseHelper;
use WP_Statistics\Utils\Request;

/**
 * Queue Migration Manager
 *
 * Manages the background execution of database migrations using WordPress queue system.
 * This class provides a comprehensive queue migration system with automatic execution,
 * user notifications, and proper security handling.
 */
class QueueManager extends BaseMigrationManager
{
    /**
     * The action slug used for manually triggering the queue migration.
     *
     * This constant defines the WordPress admin action that users can trigger
     * to manually start the queue-based migration process.
     *
     * @var string
     */
    private const MIGRATION_ACTION = 'run_queue_background_process';

    /**
     * The nonce name used to secure the manual migration action.
     *
     * This constant defines the nonce field name used to secure the manual
     * migration action against CSRF attacks.
     *
     * @var string
     */
    private const MIGRATION_NONCE = 'run_queue_background_process_nonce';

    /**
     * Class constructor.
     *
     * Initializes the migration handling system and attaches necessary WordPress hooks.
     * Sets up notices for both completed migrations and pending migration requirements.
     * Only attaches migration-related hooks if migrations are needed or completed.
     */
    public function __construct()
    {
        add_action('current_screen', [$this, 'handleDoneNotice']);
        add_action('current_screen', [$this, 'handleNotice']);
        add_action('admin_post_' . self::MIGRATION_ACTION, [$this, 'handleQueueMigration']);
    }

    /**
     * Displays a success notice when the database migration process is completed.
     *
     * This method checks if the migration process has been completed and displays
     * a success notice to inform the user. It also cleans up the completion status
     * from the options to prevent the notice from showing repeatedly.
     *
     * @return void
     */
    public function handleDoneNotice()
    {
        if (!$this->isValidContext() || QueueFactory::isMigrationCompleted()) {
            return;
        }

        $status = Option::getOptionGroup('queue_background_process', 'status', null);

        if ($status !== 'done') {
            return;
        }

        $message = sprintf(
            '
                <p>
                    <strong>%1$s</strong>
                    —
                    %2$s
                </p>
            ',
            esc_html__('Update complete', 'wp-statistics'),
            esc_html__('thanks for staying up to date!', 'wp-statistics')
        );

        Notice::addFlashNotice($message, 'success', false);
        Option::saveOptionGroup('status', null, 'queue_background_process');
    }

    /**
     * Displays an admin notice with a start button for queue migration.
     *
     * This method checks if queue migration is needed and displays an admin notice
     * with a start button to allow users to manually trigger the migration process.
     * The notice includes information about the number of steps to be processed.
     *
     * @return void
     */
    public function handleNotice()
    {
        if (
            !$this->isValidContext() ||
            QueueFactory::isMigrationCompleted() ||
            !QueueFactory::needsMigration()
        ) {
            return;
        }

        $isMigrated = QueueFactory::isDatabaseMigrated();

        if (!$isMigrated) {
            return;
        }

        $migrationUrl = add_query_arg(
            [
                'action'       => self::MIGRATION_ACTION,
                'nonce'        => wp_create_nonce(self::MIGRATION_NONCE),
                'current_page' => DatabaseHelper::getCurrentAdminUrl()
            ],
            admin_url('admin-post.php')
        );

        $message = sprintf(
            '<div id="wp-statistics-queue-process-notice">
                <p><strong>%1$s:</strong> %2$s</p>
                <p><a href="%3$s" id="start-queue-migration-btn" class="button-primary">%4$s</a></p>
            </div>',
            esc_html__('WP Statistics needs a quick update', 'wp-statistics'),
            __('Run this brief update to keep your stats accurate.', 'wp-statistics'),
            esc_url($migrationUrl),
            esc_html__('Update Now', 'wp-statistics')
        );

        Notice::addNotice($message, 'start_queue_background_process', 'warning', false);
    }

    /**
     * Handles the request to start the queue migration process.
     *
     * This method processes the admin POST request to start queue migration.
     * It validates the request action, verifies the nonce for security,
     * executes all pending migrations, marks the process as completed,
     * and handles the redirect back to the original page.
     *
     * @return bool|void False if the request is invalid, void otherwise
     */
    public function handleQueueMigration()
    {
        check_admin_referer(self::MIGRATION_NONCE, 'nonce');

        if (!Request::compare('action', self::MIGRATION_ACTION)) {
            return false;
        }

        $this->verifyMigrationPermission();

        if (!QueueFactory::needsMigration()) {
            return false;
        }

        $this->executeAllMigrations();

        Option::saveOptionGroup('status', 'done', 'queue_background_process');

        $this->handleRedirect();
    }

    /**
     * Executes all pending queue-based migration steps.
     *
     * This method retrieves all pending migration steps from the QueueFactory
     * and executes them sequentially. Each step is processed individually
     * to ensure proper completion and error handling.
     *
     * @return void
     */
    private function executeAllMigrations()
    {
        $pendingSteps = QueueFactory::getPendingMigrationSteps();

        foreach ($pendingSteps as $step) {
            QueueFactory::executeMigrationStep($step);
        }
    }

    /**
     * Handles the redirect after processing queue migrations.
     *
     * This method redirects the user back to the original page after
     * the migration process is completed. It attempts to use the current_page
     * parameter from the request, falling back to the home URL if not available.
     *
     * @return void This method always exits after redirect
     */
    private function handleRedirect()
    {
        // The nonce is verified in handleQueueMigration() before this runs.
        $redirectUrl = '';

        if (isset($_POST['current_page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $redirectUrl = sanitize_text_field(wp_unslash($_POST['current_page'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        } elseif (isset($_GET['current_page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $redirectUrl = sanitize_text_field(wp_unslash($_GET['current_page'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        if (empty($redirectUrl)) {
            $redirectUrl = home_url();
        }

        wp_safe_redirect(esc_url_raw($redirectUrl), 302, 'WP Statistics');
        exit;
    }
}

