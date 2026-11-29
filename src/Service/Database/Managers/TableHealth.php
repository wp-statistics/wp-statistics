<?php

namespace WP_Statistics\Service\Database\Managers;

use WP_STATISTICS\DB;

/**
 * Detects and repairs damaged (crashed) MyISAM or Aria tables.
 *
 * InnoDB tables never report "crashed" and do not support REPAIR TABLE,
 * so they are never repaired here.
 */
class TableHealth
{
    /**
     * Error fragments MySQL and MariaDB use for a damaged MyISAM or Aria table.
     *
     * @var string[]
     */
    private static $crashPatterns = [
        'is marked as crashed',
        'should be repaired',
        'incorrect key file',
        'incorrect file format',
        "can't open file",
        'got error 126',
        'got error 127',
        'got error 130',
        'got error 134',
        'got error 144',
        'got error 145',
    ];

    /**
     * Whether a database error message means the table is damaged (crashed).
     *
     * @param string $dbError
     * @return bool
     */
    public static function isCrashError($dbError)
    {
        $dbError = strtolower((string)$dbError);

        foreach (self::$crashPatterns as $pattern) {
            if ($dbError !== '' && strpos($dbError, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Runs REPAIR TABLE and then CHECK TABLE on a damaged table.
     *
     * @param string $tableName Short table name, e.g. "visitor_relationships".
     * @return array{success: bool, message: string} The message is the database's own text.
     */
    public static function repair($tableName)
    {
        global $wpdb;

        $fullName = DB::table($tableName);
        $engine   = $wpdb->get_var($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            $fullName
        ));

        if (is_string($engine) && strtolower($engine) === 'innodb') {
            return ['success' => false, 'message' => sprintf('Table %s uses InnoDB, which cannot be repaired with REPAIR TABLE.', $fullName)];
        }

        $result = self::run('REPAIR TABLE', $fullName);

        return $result['success'] ? self::run('CHECK TABLE', $fullName) : $result;
    }

    /**
     * Runs REPAIR TABLE or CHECK TABLE and reads its result rows (Msg_type, Msg_text).
     *
     * @param string $statement
     * @param string $fullName
     * @return array{success: bool, message: string}
     */
    private static function run($statement, $fullName)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- statement and table name are internal
        $rows = $wpdb->get_results("{$statement} `{$fullName}`", ARRAY_A);

        if (!empty($wpdb->last_error) || empty($rows)) {
            return ['success' => false, 'message' => $wpdb->last_error ?: sprintf('%s returned no result.', $statement)];
        }

        $last   = end($rows);
        $errors = [];

        foreach ($rows as $row) {
            if (strtolower($row['Msg_type'] ?? '') === 'error') {
                $errors[] = $row['Msg_text'] ?? '';
            }
        }

        if (empty($errors) && strtolower($last['Msg_type'] ?? '') === 'status' && strtolower($last['Msg_text'] ?? '') === 'ok') {
            return ['success' => true, 'message' => 'OK'];
        }

        return ['success' => false, 'message' => $errors ? implode(' ', $errors) : ($last['Msg_text'] ?? $statement . ' failed.')];
    }
}
